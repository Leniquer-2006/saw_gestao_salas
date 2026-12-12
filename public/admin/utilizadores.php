<?php

declare(strict_types=1);

require __DIR__ . '/../../includes/inicio.php';
require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/admin_menu.php';
iniciar_sessao();
$adminId = exigir_papel('admin');

$acoesValidas = ['bloquear', 'desbloquear', 'promover', 'despromover'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();
    $alvo = (int)post_texto('id');
    $acao = post_texto('acao');

    $st = db()->prepare('SELECT id, email, papel, ativo FROM utilizadores WHERE id = ?');
    $st->execute([$alvo]);
    $u = $st->fetch();

    if ($alvo === $adminId) {
        definir_flash('error', 'Não pode alterar a sua própria conta.');
    } elseif (!in_array($acao, $acoesValidas, true)) {
        definir_flash('error', 'Ação inválida.');
    } elseif ($u === false) {
        definir_flash('error', 'Utilizador inválido.');
    } elseif ($acao === 'bloquear' || $acao === 'desbloquear') {
        // Só se bloqueiam utentes: um administrador nunca fica trancado fora por esta via
        if ($u['papel'] !== 'utente') {
            definir_flash('error', 'Só é possível bloquear utentes.');
        } else {
            $ativo = $acao === 'desbloquear' ? 1 : 0;
            db()->prepare('UPDATE utilizadores SET ativo = ? WHERE id = ?')->execute([$ativo, $alvo]);
            if ($ativo === 0) {
                remember_revogar_todos($alvo);
            }
            registar_evento(
                $ativo === 1 ? 'utilizador_desbloqueado' : 'utilizador_bloqueado',
                $adminId,
                (string)$u['email'],
                'alvo id=' . $alvo
            );
            definir_flash('success', $ativo === 1 ? 'Utilizador desbloqueado.' : 'Utilizador bloqueado.');
        }
    } else {
        // promover / despromover: operação sensível -> reautenticação com a password do administrador
        $st = db()->prepare(
            "SELECT COUNT(*) FROM logs
             WHERE evento = 'reautenticacao_falhada' AND utilizador_id = ?
               AND criado_em > DATE_SUB(NOW(), INTERVAL ? MINUTE)"
        );
        $st->execute([$adminId, (int)cfg('login.bloqueio_min', 15)]);
        $falhas = (int)$st->fetchColumn();

        $st = db()->prepare('SELECT password_hash FROM utilizadores WHERE id = ?');
        $st->execute([$adminId]);
        $hashAdmin = (string)$st->fetchColumn();
        $pw = post_texto('password_admin');

        $nAdmins = (int)db()->query(
            "SELECT COUNT(*) FROM utilizadores WHERE papel = 'admin' AND ativo = 1"
        )->fetchColumn();

        if ($falhas >= (int)cfg('login.max_falhas', 5)) {
            definir_flash('error', 'Demasiadas tentativas. Tente novamente mais tarde.');
        } elseif (strlen($pw) > 128 || !password_verify($pw, $hashAdmin)) {
            registar_evento('reautenticacao_falhada', $adminId, (string)$u['email'], 'tentativa de ' . $acao);
            definir_flash('error', 'Password incorreta.');
        } elseif ($acao === 'promover' && ($u['papel'] !== 'utente' || (int)$u['ativo'] !== 1)) {
            definir_flash('error', 'Só é possível promover utentes com a conta ativa.');
        } elseif ($acao === 'despromover' && $u['papel'] !== 'admin') {
            definir_flash('error', 'Este utilizador não é administrador.');
        } elseif ($acao === 'despromover' && $nAdmins <= 1) {
            definir_flash('error', 'Tem de existir pelo menos um administrador ativo.');
        } else {
            $novo = $acao === 'promover' ? 'admin' : 'utente';     // texto fixo, nunca vem do formulário
            db()->prepare('UPDATE utilizadores SET papel = ? WHERE id = ?')->execute([$novo, $alvo]);
            remember_revogar_todos($alvo);
            registar_evento(
                'papel_alterado',
                $adminId,
                (string)$u['email'],
                $u['papel'] . ' -> ' . $novo . ' (alvo id=' . $alvo . ')'
            );
            definir_flash('success', $novo === 'admin' ? 'Utilizador promovido a administrador.' : 'Utilizador passou a utente.');
        }
    }
    header('Location: /admin/utilizadores.php');
    exit;
}

$utilizadores = db()->query(
    'SELECT id, nome, email, papel, ativo, criado_em FROM utilizadores ORDER BY id'
)->fetchAll();

// Requisições a partir de hoje, agrupadas por utilizador (uma só consulta)
$porUtilizador = [];
$linhas = db()->query(
    'SELECT r.utilizador_id, s.nome AS sala, r.data, r.hora_inicio
     FROM requisicoes r JOIN salas s ON s.id = r.sala_id
     WHERE r.data >= CURDATE()
     ORDER BY r.data, r.hora_inicio'
)->fetchAll();
foreach ($linhas as $r) {
    $porUtilizador[(int)$r['utilizador_id']][] = $r;
}

render_header('Utilizadores', 'admin');
?>
<section class="page-section">
    <div class="container">
        <article class="card">
            <h1 class="card-title"><span class="text-accent">Utilizadores</span></h1>

            <?php render_flash(); ?>
            <?php render_admin_menu('utilizadores'); ?>

            <table class="table">
                <tr>
                    <th>ID</th>
                    <th>Nome</th>
                    <th>Email</th>
                    <th>Tipo</th>
                    <th>Estado</th>
                    <th>Registado em</th>
                    <th>Salas requisitadas</th>
                    <th>Ações</th>
                </tr>
                <?php foreach ($utilizadores as $u): ?>
                    <?php $uid = (int)$u['id'];
                    $reservas = $porUtilizador[$uid] ?? []; ?>
                    <tr>
                        <td><?= $uid ?></td>
                        <td><?= e((string)$u['nome']) ?></td>
                        <td><?= e((string)$u['email']) ?></td>
                        <td><?= e((string)$u['papel']) ?></td>
                        <td><?= (int)$u['ativo'] === 1 ? 'Ativo' : 'Bloqueado' ?></td>
                        <td><?= e((string)$u['criado_em']) ?></td>
                        <td>
                            <?php if (!$reservas): ?>
                                —
                            <?php else: ?>
                                <details>
                                    <summary><?= count($reservas) ?> requisição(ões)</summary>
                                    <ul>
                                        <?php foreach ($reservas as $r): ?>
                                            <li><?= e((string)$r['sala']) ?> — <?= e((string)$r['data']) ?>
                                                às <?= e(substr((string)$r['hora_inicio'], 0, 5)) ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                </details>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($uid === $adminId): ?>
                                (a sua conta)
                            <?php elseif ($u['papel'] === 'utente'): ?>
                                <form method="post">
                                    <?= csrf_campo() ?>
                                    <input type="hidden" name="id" value="<?= $uid ?>">
                                    <input type="hidden" name="acao" value="<?= (int)$u['ativo'] === 1 ? 'bloquear' : 'desbloquear' ?>">
                                    <button type="submit" class="btn btn-secondary btn-sm">
                                        <?= (int)$u['ativo'] === 1 ? 'Bloquear' : 'Desbloquear' ?>
                                    </button>
                                </form>
                                <?php if ((int)$u['ativo'] === 1): ?>
                                    <form method="post">
                                        <?= csrf_campo() ?>
                                        <input type="hidden" name="id" value="<?= $uid ?>">
                                        <input type="hidden" name="acao" value="promover">
                                        <input type="password" name="password_admin" class="form-control"
                                            required maxlength="128" autocomplete="current-password"
                                            placeholder="A sua password">
                                        <button type="submit" class="btn btn-primary btn-sm">Tornar administrador</button>
                                    </form>
                                <?php endif; ?>
                            <?php else: ?>
                                <form method="post">
                                    <?= csrf_campo() ?>
                                    <input type="hidden" name="id" value="<?= $uid ?>">
                                    <input type="hidden" name="acao" value="despromover">
                                    <input type="password" name="password_admin" class="form-control"
                                        required maxlength="128" autocomplete="current-password"
                                        placeholder="A sua password">
                                    <button type="submit" class="btn btn-secondary btn-sm">Passar a utente</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </article>
    </div>
</section>
<?php
render_footer();

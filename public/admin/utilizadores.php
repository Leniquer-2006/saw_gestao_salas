<?php

declare(strict_types=1);

require __DIR__ . '/../../includes/inicio.php';
require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/admin_menu.php';
iniciar_sessao();
$adminId = exigir_papel('admin');

// Bloquear / desbloquear
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();
    $alvo = (int)post_texto('id');
    $acao = post_texto('acao');

    if ($alvo === $adminId) {
        definir_flash('error', 'Não pode bloquear a sua própria conta.');
    } elseif (!in_array($acao, ['bloquear', 'desbloquear'], true)) {
        definir_flash('error', 'Ação inválida.');
    } else {
        $st = db()->prepare('SELECT id, email, papel FROM utilizadores WHERE id = ?');
        $st->execute([$alvo]);
        $u = $st->fetch();

        if ($u === false || $u['papel'] !== 'utente') {
            definir_flash('error', 'Utilizador inválido.');
        } else {
            $ativo = $acao === 'desbloquear' ? 1 : 0;
            db()->prepare('UPDATE utilizadores SET ativo = ? WHERE id = ?')->execute([$ativo, $alvo]);
            if ($ativo === 0) {
                remember_revogar_todos($alvo);       // deixa de poder entrar por "Remember me"
            }
            registar_evento(
                $ativo === 1 ? 'utilizador_desbloqueado' : 'utilizador_bloqueado',
                $adminId,
                (string)$u['email'],
                'alvo id=' . $alvo
            );
            definir_flash('success', $ativo === 1 ? 'Utilizador desbloqueado.' : 'Utilizador bloqueado.');
        }
    }
    header('Location: /admin/utilizadores.php');
    exit;
}

$utilizadores = db()->query(
    'SELECT id, nome, email, papel, ativo, criado_em FROM utilizadores ORDER BY id'
)->fetchAll();

// Requisições a partir de hoje, agrupadas por utilizador (uma só consulta, sem repetir por utilizador)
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
                    <th>Ação</th>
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
                            <?php if ($u['papel'] === 'utente' && $uid !== $adminId): ?>
                                <form method="post">
                                    <?= csrf_campo() ?>
                                    <input type="hidden" name="id" value="<?= $uid ?>">
                                    <input type="hidden" name="acao" value="<?= (int)$u['ativo'] === 1 ? 'bloquear' : 'desbloquear' ?>">
                                    <button type="submit" class="btn btn-primary">
                                        <?= (int)$u['ativo'] === 1 ? 'Bloquear' : 'Desbloquear' ?>
                                    </button>
                                </form>
                            <?php else: ?>
                                —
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

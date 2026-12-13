<?php

declare(strict_types=1);

require __DIR__ . '/../../includes/inicio.php';
require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/admin_menu.php';
require_once __DIR__ . '/../../includes/upload.php';
iniciar_sessao();
$adminId = exigir_papel('admin');      // sem sessão: login; utente: 403 e registo nos logs

$st = db()->prepare('SELECT nome, email, password_hash, papel, foto, criado_em FROM utilizadores WHERE id = ?');
$st->execute([$adminId]);
$admin = $st->fetch();

if ($admin === false) {
    mostrar_erro(403);
}

$erros = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();
    $acao = post_texto('acao');

    if ($acao === 'dados') {
        $nome = trim(post_texto('nome'));
        $email = mb_strtolower(trim(post_texto('email')));

        if (!validar_texto($nome, 2, 100)) {
            $erros[] = 'O nome deve ter entre 2 e 100 caracteres.';
        }
        if (!validar_email($email)) {
            $erros[] = 'Indique um endereço de email válido.';
        }

        if (!$erros) {
            $dup = db()->prepare('SELECT id FROM utilizadores WHERE email = ? AND id <> ? LIMIT 1');
            $dup->execute([$email, $adminId]);
            if ($dup->fetch()) {
                $erros[] = 'Esse email já está associado a outra conta.';
            }
        }

        if (!$erros) {
            try {
                db()->prepare('UPDATE utilizadores SET nome = ?, email = ? WHERE id = ?')
                    ->execute([$nome, $email, $adminId]);
            } catch (PDOException $ex) {
                if ($ex->getCode() !== '23000') {
                    throw $ex;
                }
                $erros[] = 'Esse email já está associado a outra conta.';
            }

            if (!$erros) {
                registar_evento('perfil_admin_atualizado', $adminId, $email, 'Dados pessoais atualizados');
                definir_flash('success', 'Dados pessoais atualizados com sucesso.');
                header('Location: /admin/index.php');
                exit;
            }
        }

        $admin['nome'] = $nome;
        $admin['email'] = $email;
    } elseif ($acao === 'avatar') {
        $res = processar_upload_avatar('avatar');
        if (!$res['ok'] || $res['ficheiro'] === null) {
            $erros[] = (string)($res['erro'] ?? 'Não foi possível atualizar a foto.');
        } else {
            $fotoAntiga = $admin['foto'] !== null ? (string)$admin['foto'] : null;
            db()->prepare('UPDATE utilizadores SET foto = ? WHERE id = ?')
                ->execute([$res['ficheiro'], $adminId]);
            apagar_avatar($fotoAntiga);

            registar_evento('avatar_admin_atualizado', $adminId, null, 'Avatar atualizado');
            definir_flash('success', 'Foto de perfil atualizada com sucesso.');
            header('Location: /admin/index.php');
            exit;
        }
    } elseif ($acao === 'password') {
        $atual = post_texto('password_atual');
        $nova = post_texto('nova_password');
        $confirmar = post_texto('confirmar_password');

        if (!password_verify($atual, (string)$admin['password_hash'])) {
            $erros[] = 'A password atual está incorreta.';
        } elseif ($falhas = requisitos_password($nova)) {
            $erros[] = 'A nova password precisa de: ' . implode(', ', $falhas) . '.';
        } elseif (!hash_equals($nova, $confirmar)) {
            $erros[] = 'A confirmação da nova password não coincide.';
        }

        if (!$erros) {
            db()->prepare('UPDATE utilizadores SET password_hash = ? WHERE id = ?')
                ->execute([gerar_hash_password($nova), $adminId]);
            remember_revogar_todos($adminId);
            session_regenerate_id(true);

            registar_evento('password_admin_alterada', $adminId, null, 'Password alterada pelo administrador');
            definir_flash('success', 'Password alterada com sucesso.');
            header('Location: /admin/index.php');
            exit;
        }
    } else {
        $erros[] = 'Ação inválida.';
    }
}

$total = static fn(string $sql): ?int => executar_seguro(
    static fn(): int => (int)db()->query($sql)->fetchColumn(),
    null,
    'admin_resumo'
);
$nUtilizadores = $total('SELECT COUNT(*) FROM utilizadores');
$nBloqueados   = $total('SELECT COUNT(*) FROM utilizadores WHERE ativo = 0');
$nSalas        = $total('SELECT COUNT(*) FROM salas');
$nReservas     = $total('SELECT COUNT(*) FROM requisicoes WHERE data >= CURDATE()');
$nFalhas       = $total("SELECT COUNT(*) FROM logs WHERE evento = 'login_falhado' AND criado_em > DATE_SUB(NOW(), INTERVAL 24 HOUR)");

render_header('Administração', 'admin');
?>
<section class="page-section">
    <div class="container">
        <article class="card">
            <h1 class="card-title">Perfil do <span class="text-accent">Administrador</span></h1>

            <?php render_flash(); ?>
            <?php render_admin_menu('perfil'); ?>

            <table class="table">
                <tr>
                    <th>Nome</th>
                    <td><?= e((string)$admin['nome']) ?></td>
                </tr>
                <tr>
                    <th>Email</th>
                    <td><?= e((string)$admin['email']) ?></td>
                </tr>
                <tr>
                    <th>Tipo de conta</th>
                    <td><?= e((string)$admin['papel']) ?></td>
                </tr>
                <tr>
                    <th>Registado em</th>
                    <td><?= e((string)$admin['criado_em']) ?></td>
                </tr>
            </table>

            <?php if ($erros): ?>
                <div class="alert alert-error" role="alert">
                    <ul class="error-list">
                        <?php foreach ($erros as $erro): ?>
                            <li><?= e($erro) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="profile-grid">
                <article class="card">
                    <h2 class="card-title">Foto de Perfil</h2>
                    <div class="avatar-box">
                        <img src="/user/avatar.php?v=<?= urlencode((string)($admin['foto'] ?? 'default')) ?>"
                             alt="Avatar de <?= e((string)$admin['nome']) ?>"
                             class="avatar-preview">
                        <p class="form-hint">JPEG, PNG ou WebP; máximo de 2 MB.</p>
                    </div>
                    <form method="post" action="/admin/index.php" enctype="multipart/form-data" class="form-stack">
                        <?= csrf_campo() ?>
                        <input type="hidden" name="acao" value="avatar">
                        <div class="form-group">
                            <label for="avatar">Escolher nova imagem</label>
                            <input type="file" id="avatar" name="avatar" accept="image/jpeg,image/png,image/webp"
                                   class="form-control" required>
                        </div>
                        <button type="submit" class="btn btn-primary">Guardar Foto</button>
                    </form>
                </article>

                <article class="card">
                    <h2 class="card-title">Dados Pessoais</h2>
                    <form method="post" action="/admin/index.php" class="form-stack">
                        <?= csrf_campo() ?>
                        <input type="hidden" name="acao" value="dados">
                        <div class="form-group">
                            <label for="nome">Nome completo</label>
                            <input type="text" id="nome" name="nome" class="form-control"
                                   value="<?= e((string)$admin['nome']) ?>" minlength="2" maxlength="100" required>
                        </div>
                        <div class="form-group">
                            <label for="email">Email</label>
                            <input type="email" id="email" name="email" class="form-control"
                                   value="<?= e((string)$admin['email']) ?>" maxlength="255" required>
                        </div>
                        <button type="submit" class="btn btn-primary">Guardar Alterações</button>
                    </form>
                </article>

                <article class="card">
                    <h2 class="card-title">Alterar Palavra-passe</h2>
                    <form method="post" action="/admin/index.php" class="form-stack" autocomplete="off">
                        <?= csrf_campo() ?>
                        <input type="hidden" name="acao" value="password">
                        <div class="form-group">
                            <label for="password_atual">Palavra-passe atual</label>
                            <input type="password" id="password_atual" name="password_atual"
                                   class="form-control" required autocomplete="current-password">
                        </div>
                        <div class="form-group">
                            <label for="nova_password">Nova palavra-passe</label>
                            <input type="password" id="nova_password" name="nova_password"
                                   class="form-control" minlength="<?= (int)cfg('password.min_comprimento', 10) ?>"
                                   maxlength="72" required autocomplete="new-password">
                        </div>
                        <div class="form-group">
                            <label for="confirmar_password">Confirmar nova palavra-passe</label>
                            <input type="password" id="confirmar_password" name="confirmar_password"
                                   class="form-control" minlength="<?= (int)cfg('password.min_comprimento', 10) ?>"
                                   maxlength="72" required autocomplete="new-password">
                        </div>
                        <button type="submit" class="btn btn-secondary">Atualizar Palavra-passe</button>
                    </form>
                </article>
            </div>

            <h2>Resumo</h2>
            <ul>
                <li>Utilizadores: <?= $nUtilizadores ?? 'n/d' ?> (bloqueados: <?= $nBloqueados ?? 'n/d' ?>)</li>
                <li>Salas: <?= $nSalas ?? 'n/d' ?></li>
                <li>Requisições a partir de hoje: <?= $nReservas ?? 'n/d' ?></li>
                <li>Logins falhados nas últimas 24 horas: <?= $nFalhas ?? 'n/d' ?></li>
            </ul>
        </article>
    </div>
</section>
<?php
render_footer();

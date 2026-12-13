<?php
declare(strict_types=1);

require __DIR__ . '/../../includes/inicio.php';
require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/upload.php';

// Proteção IDOR: o ID vem exclusivamente da sessão, ignorando qualquer ?id= na URL.
// Dados pessoais são áreas exclusivas de utentes.
$utilizadorId = exigir_papel('utente');

$stmt = db()->prepare(
    'SELECT id, nome, email, password_hash, papel, foto, dois_fatores, criado_em
     FROM utilizadores WHERE id = ? LIMIT 1'
);
$stmt->execute([$utilizadorId]);
$utilizador = $stmt->fetch();

if (!$utilizador) {
    mostrar_erro(403);
}

$erros = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();
    $acao = (string)($_POST['acao'] ?? '');

    if ($acao === 'dados') {
        $nome = trim((string)($_POST['nome'] ?? ''));
        $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));

        if (!validar_texto($nome, 2, 100)) {
            $erros[] = 'O nome deve ter entre 2 e 100 caracteres.';
        }
        if (!validar_email($email)) {
            $erros[] = 'Indique um endereço de email válido.';
        }

        if (empty($erros)) {
            $dup = db()->prepare('SELECT id FROM utilizadores WHERE email = ? AND id <> ? LIMIT 1');
            $dup->execute([$email, $utilizadorId]);
            if ($dup->fetch()) {
                $erros[] = 'Esse email já está associado a outra conta.';
            }
        }

        if (empty($erros)) {
            $upd = db()->prepare('UPDATE utilizadores SET nome = ?, email = ? WHERE id = ?');
            $upd->execute([$nome, $email, $utilizadorId]);
            $_SESSION['nome'] = $nome;

            registar_evento('perfil_atualizado', $utilizadorId, $email, 'Dados pessoais atualizados');
            definir_flash('success', 'Dados pessoais atualizados com sucesso.');
            header('Location: /user/perfil.php');
            exit;
        }
    } elseif ($acao === 'avatar') {
        $res = processar_upload_avatar('avatar');
        if (!$res['ok'] || $res['ficheiro'] === null) {
            $erros[] = (string)($res['erro'] ?? 'Não foi possível atualizar a foto.');
        } else {
            $fotoAntiga = $utilizador['foto'] !== null ? (string)$utilizador['foto'] : null;
            $upd = db()->prepare('UPDATE utilizadores SET foto = ? WHERE id = ?');
            $upd->execute([$res['ficheiro'], $utilizadorId]);
            apagar_avatar($fotoAntiga);

            registar_evento('avatar_atualizado', $utilizadorId, null, 'Avatar atualizado');
            definir_flash('success', 'Foto de perfil atualizada com sucesso.');
            header('Location: /user/perfil.php');
            exit;
        }
    } elseif ($acao === 'password') {
        $atual = (string)($_POST['password_atual'] ?? '');
        $nova = (string)($_POST['nova_password'] ?? '');
        $confirmar = (string)($_POST['confirmar_password'] ?? '');

        if (!password_verify($atual, (string)$utilizador['password_hash'])) {
            $erros[] = 'A password atual está incorreta.';
        } elseif ($falhas = requisitos_password($nova)) {
            $erros[] = 'A password precisa de: ' . implode(', ', $falhas) . '.';
        } elseif (!hash_equals($nova, $confirmar)) {
            $erros[] = 'A confirmação da nova password não coincide.';
        }

        if (empty($erros)) {
            $custo = (int)cfg('password.custo_hash', 12);
            $hash = password_hash($nova, PASSWORD_BCRYPT, ['cost' => $custo]);
            $upd = db()->prepare('UPDATE utilizadores SET password_hash = ? WHERE id = ?');
            $upd->execute([$hash, $utilizadorId]);
            remember_revogar_todos($utilizadorId);
            session_regenerate_id(true);

            registar_evento('password_alterada', $utilizadorId, null, 'Password alterada pelo utilizador');
            definir_flash('success', 'Password alterada com sucesso.');
            header('Location: /user/perfil.php');
            exit;
        }
    } elseif ($acao === 'dois_fatores') {
        $estado = post_texto('dois_fatores');
        $passwordAtual = post_texto('password_atual_2fa');

        if (!in_array($estado, ['0', '1'], true)) {
            $erros[] = 'Opção de verificação em dois fatores inválida.';
        } elseif (!password_verify($passwordAtual, (string)$utilizador['password_hash'])) {
            $erros[] = 'A password atual está incorreta.';
        } else {
            $ativado = (int)$estado;
            db()->prepare('UPDATE utilizadores SET dois_fatores = ? WHERE id = ? AND papel = ?')
                ->execute([$ativado, $utilizadorId, 'utente']);
            if ($ativado === 1) {
                remember_revogar_todos($utilizadorId);
            }

            registar_evento(
                $ativado === 1 ? '2fa_utente_ativado' : '2fa_utente_desativado',
                $utilizadorId
            );
            definir_flash(
                'success',
                $ativado === 1
                    ? 'Verificação em dois fatores ativada. Será pedida no próximo login.'
                    : 'Verificação em dois fatores desativada. A alteração aplica-se no próximo login.'
            );
            header('Location: /user/perfil.php');
            exit;
        }
    }
}

render_header('O Meu Perfil', 'perfil');
?>

<section class="page-section">
    <div class="container">
        <div class="page-header">
            <h1 class="section-title">O Meu <span class="text-accent">Perfil</span></h1>
            <p class="section-subtitle">Gerencie os seus dados pessoais, foto de perfil e palavra-passe.</p>
        </div>

        <?php render_flash(); ?>

        <?php if (!empty($erros)): ?>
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
                    <img src="/user/avatar.php?v=<?= urlencode((string)($utilizador['foto'] ?? 'default')) ?>"
                         alt="Avatar de <?= e((string)$utilizador['nome']) ?>"
                         class="avatar-preview">
                    <div>
                        <p class="room-meta">Conta: <strong><?= e((string)$utilizador['papel']) ?></strong></p>
                        <p class="form-hint">Formatos permitidos: JPEG, PNG ou WebP (máx. 2 MB).</p>
                    </div>
                </div>

                <form method="post" action="/user/perfil.php" enctype="multipart/form-data" class="form-stack">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="acao" value="avatar">
                    <div class="form-group">
                        <label for="avatar">Escolher nova imagem</label>
                        <input type="file" id="avatar" name="avatar" accept="image/jpeg,image/png,image/webp" class="form-control" required>
                    </div>
                    <button type="submit" class="btn btn-primary">Guardar Foto</button>
                </form>
            </article>

            <article class="card">
                <h2 class="card-title">Dados Pessoais</h2>
                <form method="post" action="/user/perfil.php" class="form-stack">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="acao" value="dados">

                    <div class="form-group">
                        <label for="nome">Nome completo</label>
                        <input type="text" id="nome" name="nome" class="form-control"
                               value="<?= e((string)$utilizador['nome']) ?>"
                               minlength="2" maxlength="100" required>
                    </div>

                    <div class="form-group">
                        <label for="email">Email</label>
                        <input type="email" id="email" name="email" class="form-control"
                               value="<?= e((string)$utilizador['email']) ?>"
                               maxlength="255" required>
                    </div>

                    <button type="submit" class="btn btn-primary">Guardar Alterações</button>
                </form>
            </article>

            <article class="card">
                <h2 class="card-title">Alterar Palavra-passe</h2>
                <form method="post" action="/user/perfil.php" class="form-stack">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="acao" value="password">

                    <div class="form-group">
                        <label for="password_atual">Palavra-passe atual</label>
                        <input type="password" id="password_atual" name="password_atual" class="form-control" required>
                    </div>

                    <div class="form-group">
                        <label for="nova_password">Nova palavra-passe</label>
                        <input type="password" id="nova_password" name="nova_password" class="form-control"
                               minlength="<?= (int)cfg('password.min_comprimento', 10) ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="confirmar_password">Confirmar nova palavra-passe</label>
                        <input type="password" id="confirmar_password" name="confirmar_password" class="form-control"
                               minlength="<?= (int)cfg('password.min_comprimento', 10) ?>" required>
                    </div>

                    <button type="submit" class="btn btn-secondary">Atualizar Palavra-passe</button>
                </form>
            </article>

            <article class="card">
                <h2 class="card-title">Verificação em Dois Fatores</h2>
                <p class="form-hint">
                    Quando ativada, será pedido um código no próximo login. Em desenvolvimento, o código fica em
                    <code>logs/emails.log</code>; não é enviado um email real.
                </p>
                <form method="post" action="/user/perfil.php" class="form-stack">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="acao" value="dois_fatores">
                    <div class="form-group">
                        <label for="dois_fatores">Estado</label>
                        <select id="dois_fatores" name="dois_fatores" class="form-control">
                            <option value="0" <?= (int)$utilizador['dois_fatores'] === 0 ? ' selected' : '' ?>>Desativada</option>
                            <option value="1" <?= (int)$utilizador['dois_fatores'] === 1 ? ' selected' : '' ?>>Ativada</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="password_atual_2fa">Confirme a sua palavra-passe</label>
                        <input type="password" id="password_atual_2fa" name="password_atual_2fa"
                               class="form-control" required autocomplete="current-password">
                    </div>
                    <button type="submit" class="btn btn-secondary">Guardar preferência</button>
                </form>
            </article>
        </div>
    </div>
</section>

<?php
render_footer();
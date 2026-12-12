<?php

declare(strict_types=1);

require __DIR__ . '/../includes/inicio.php';
require_once __DIR__ . '/../includes/layout.php';
iniciar_sessao();

if (($u = utilizador_atual()) !== null) {
    header('Location: ' . destino_apos_login($u));
    exit;
}

$erro = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();

    $email    = mb_strtolower(trim(post_texto('email')));
    $password = post_texto('password');
    $lembrar  = post_texto('lembrar') === '1';

    if (login_bloqueado($email)) {
        registar_evento('login_bloqueado', null, $email, 'demasiadas tentativas');
        http_response_code(429);
        $erro = 'Demasiadas tentativas falhadas. Tente novamente dentro de '
            . (int)cfg('login.bloqueio_min', 15) . ' minutos.';
    } else {
        $utilizador = autenticar($email, $password);

        if ($utilizador === null) {
            registar_evento('login_falhado', null, $email, 'credenciais inválidas');
            // Mensagem genérica: não revela se foi o email ou a password
            $erro = 'Autenticação inválida: email ou password incorretos.';
        } else {
            $id = (int)$utilizador['id'];

            if (exige_2fa($utilizador)) {
                // Password certa, mas ainda NÃO há sessão: falta o código enviado por email
                if (iniciar_desafio_2fa($utilizador, $lembrar)) {
                    registar_evento('login_2fa_pedido', $id, $email);
                    header('Location: /verificar_2fa.php');
                    exit;
                }
                $erro = 'Demasiadas falhas de verificação. Tente novamente dentro de '
                    . (int)cfg('login.bloqueio_min', 15) . ' minutos.';
            } else {
                abrir_sessao_utilizador($id);          // muda o ID da sessão e o token CSRF
                if ($lembrar && $utilizador['papel'] !== 'admin') {
                    remember_emitir($id);              // administradores nunca têm "Remember me"
                }
                registar_evento('login_ok', $id, $email, $lembrar ? 'com remember me' : '');
                header('Location: ' . destino_apos_login($utilizador));
                exit;
            }
        }
    }
}
render_header('Entrar', 'login');
?>
<section class="page-section">
    <div class="container auth-wrap">
        <article class="card auth-card">
            <h1 class="card-title">Iniciar <span class="text-accent">Sessão</span></h1>

            <?php render_flash(); ?>

            <?php if ($erro !== ''): ?>
                <div class="alert alert-error" role="alert"><?= e($erro) ?></div>
            <?php endif; ?>

            <form method="post" class="form-stack">
                <?= csrf_campo() ?>
                <div class="form-group">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" class="form-control"
                        value="<?= e($email) ?>" required maxlength="255" autocomplete="username">
                </div>

                <div class="form-group">
                    <label for="password">Palavra-passe</label>
                    <input type="password" id="password" name="password" class="form-control"
                        required maxlength="128" autocomplete="current-password">
                </div>

                <div class="form-group">
                    <label>
                        <input type="checkbox" name="lembrar" value="1">
                        Manter sessão iniciada neste dispositivo
                    </label>
                </div>

                <button type="submit" class="btn btn-primary">Entrar</button>
            </form>

            <p class="auth-footer">
                <a href="/esqueci_password.php" class="text-accent">Esqueci-me da password</a><br>
                Ainda não tem conta? <a href="/registo.php" class="text-accent">Criar conta</a>
            </p>
        </article>
    </div>
</section>
<?php
render_footer();

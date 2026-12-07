<?php

declare(strict_types=1);

require __DIR__ . '/../includes/inicio.php';
require_once __DIR__ . '/../includes/layout.php';
iniciar_sessao();

if (($u = utilizador_atual()) !== null) {
    header('Location: ' . destino_apos_login($u));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();
    $email = mb_strtolower(trim(post_texto('email')));

    if (recuperacao_limite_atingido()) {
        registar_evento('recuperacao_bloqueada', null, $email, 'demasiados pedidos');
        definir_flash('error', 'Demasiados pedidos. Tente novamente dentro de '
            . (int)cfg('login.bloqueio_min', 15) . ' minutos.');
    } else {
        if (validar_email($email)) {
            recuperacao_pedir($email);
        }
        // A resposta é igual exista ou não o email: não permite descobrir quem tem conta
        definir_flash('success', 'Se o email estiver registado, foram enviadas instruções para repor a password.');
    }
    header('Location: /esqueci_password.php');
    exit;
}

render_header('Recuperar password', 'login');
?>
<section class="page-section">
    <div class="container auth-wrap">
        <article class="card auth-card">
            <h1 class="card-title">Recuperar <span class="text-accent">Password</span></h1>

            <?php render_flash(); ?>

            <p>Indique o email da sua conta. Se existir, enviamos um link válido durante
                <?= (int)cfg('recuperacao.validade_min', 15) ?> minutos.</p>

            <form method="post" class="form-stack">
                <?= csrf_campo() ?>
                <div class="form-group">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" class="form-control"
                        required maxlength="255" autocomplete="username">
                </div>

                <button type="submit" class="btn btn-primary">Enviar instruções</button>
            </form>

            <p class="auth-footer">
                <a href="/login.php" class="text-accent">Voltar ao login</a>
            </p>
        </article>
    </div>
</section>
<?php
render_footer();

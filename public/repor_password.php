<?php

declare(strict_types=1);

require __DIR__ . '/../includes/inicio.php';
require_once __DIR__ . '/../includes/layout.php';
header('Referrer-Policy: no-referrer');     // o token vai no endereço: não o passar a outros sites
iniciar_sessao();

$token = $_GET['token'] ?? post_texto('token');
if (!is_string($token)) {
    $token = '';
}

$erros = [];
$pedido = recuperacao_validar_token($token);

if ($pedido === null) {
    registar_evento('recuperacao_token_invalido', null, null, 'token inválido, usado ou expirado');
    http_response_code(400);
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();
    $password  = post_texto('password');
    $confirmar = post_texto('confirmar');

    $falhas = requisitos_password($password);
    if ($falhas) {
        $erros[] = 'A password precisa de: ' . implode(', ', $falhas) . '.';
    }
    if ($password !== $confirmar) {
        $erros[] = 'As passwords não coincidem.';
    }

    if (!$erros) {
        recuperacao_concluir((int)$pedido['utilizador_id'], $password);
        definir_flash('success', 'Password alterada. Já pode iniciar sessão.');
        header('Location: /login.php');
        exit;
    }
}

render_header('Repor password', 'login');
?>
<section class="page-section">
    <div class="container auth-wrap">
        <article class="card auth-card">
            <h1 class="card-title">Repor <span class="text-accent">Password</span></h1>

            <?php render_flash(); ?>

            <?php if ($pedido === null): ?>
                <div class="alert alert-error" role="alert">
                    Este link é inválido, já foi usado ou expirou.
                </div>
                <p class="auth-footer">
                    <a href="/esqueci_password.php" class="text-accent">Pedir um novo link</a>
                </p>
            <?php else: ?>
                <?php if ($erros): ?>
                    <div class="alert alert-error" role="alert">
                        <ul>
                            <?php foreach ($erros as $m): ?><li><?= e($m) ?></li><?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="post" class="form-stack" autocomplete="off">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="token" value="<?= e($token) ?>">
                    <div class="form-group">
                        <label for="password">Nova password</label>
                        <input type="password" id="password" name="password" class="form-control"
                            required maxlength="72" autocomplete="new-password">
                    </div>
                    <div class="form-group">
                        <label for="confirmar">Confirmar password</label>
                        <input type="password" id="confirmar" name="confirmar" class="form-control"
                            required maxlength="72" autocomplete="new-password">
                    </div>
                    <p><small>Mínimo 10 caracteres, com maiúscula, minúscula, número e símbolo.</small></p>
                    <button type="submit" class="btn btn-primary">Guardar nova password</button>
                </form>
            <?php endif; ?>
        </article>
    </div>
</section>
<?php
render_footer();

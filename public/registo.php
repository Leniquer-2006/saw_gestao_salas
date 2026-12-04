<?php
declare(strict_types=1);

require __DIR__ . '/../includes/inicio.php';
require_once __DIR__ . '/../includes/layout.php';
iniciar_sessao();

if (($u = utilizador_atual()) !== null) {
    header('Location: ' . destino_apos_login($u));
    exit;
}

$h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$erros = [];
$nome = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();

    $nome      = trim(post_texto('nome'));
    $email     = mb_strtolower(trim(post_texto('email')));
    $password  = post_texto('password');
    $confirmar = post_texto('confirmar');

    if (!validar_texto($nome, 2, 100)) {
        $erros[] = 'O nome deve ter entre 2 e 100 caracteres.';
    }
    if (!validar_email($email)) {
        $erros[] = 'Email inválido.';
    }
    $falhas = requisitos_password($password);
    if ($falhas) {
        $erros[] = 'A password precisa de: ' . implode(', ', $falhas) . '.';
    }
    if ($password !== $confirmar) {
        $erros[] = 'As passwords não coincidem.';
    }

    if (!$erros) {
        try {
            // O papel NÃO vem do formulário: fica sempre 'utente' (valor por omissão da tabela)
            $st = db()->prepare('INSERT INTO utilizadores (nome, email, password_hash) VALUES (?, ?, ?)');
            $st->execute([$nome, $email, gerar_hash_password($password)]);
            registar_evento('registo_ok', (int)db()->lastInsertId(), $email);
            definir_flash('success', 'Conta criada. Já pode iniciar sessão.');
            header('Location: /login.php');
            exit;
        } catch (PDOException $ex) {
            if ($ex->getCode() !== '23000') {      // 23000 = violação de UNIQUE (email repetido)
                throw $ex;
            }
            registar_evento('registo_duplicado', null, $email, 'email já registado');
            $erros[] = 'Não foi possível criar a conta com estes dados.';
        }
    }
}
render_header('Criar Conta', 'registo');
?>
<section class="page-section">
    <div class="container auth-wrap">
        <article class="card auth-card">
            <h1 class="card-title">Criar <span class="text-accent">Conta</span></h1>

            <?php render_flash(); ?>

            <?php if ($erros): ?>
                <div class="alert alert-error" role="alert">
                    <ul class="error-list">
                        <?php foreach ($erros as $erroItem): ?>
                            <li><?= e($erroItem) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="post" autocomplete="off" class="form-stack">
                <?= csrf_campo() ?>
                <div class="form-group">
                    <label for="nome">Nome completo</label>
                    <input type="text" id="nome" name="nome" class="form-control"
                           value="<?= e($nome) ?>" required maxlength="100">
                </div>

                <div class="form-group">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" class="form-control"
                           value="<?= e($email) ?>" required maxlength="255">
                </div>

                <div class="form-group">
                    <label for="password">Palavra-passe</label>
                    <input type="password" id="password" name="password" class="form-control"
                           required maxlength="72" autocomplete="new-password">
                    <span class="form-hint">Mínimo 10 caracteres, com maiúscula, minúscula, número e símbolo.</span>
                </div>

                <div class="form-group">
                    <label for="confirmar">Confirmar palavra-passe</label>
                    <input type="password" id="confirmar" name="confirmar" class="form-control"
                           required maxlength="72" autocomplete="new-password">
                </div>

                <button type="submit" class="btn btn-primary">Registar</button>
            </form>

            <p class="auth-footer">
                Já tem conta? <a href="/login.php" class="text-accent">Iniciar sessão</a>
            </p>
        </article>
    </div>
</section>
<?php
render_footer();
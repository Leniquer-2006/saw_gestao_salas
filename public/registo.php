<?php
declare(strict_types=1);

require __DIR__ . '/../includes/inicio.php';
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
$flash = obter_flash();
?>
<!DOCTYPE html>
<html lang="pt">
<head><meta charset="utf-8"><title>Registo</title></head>
<body>
<!-- TROCAR pelo cabeçalho do layout do Membro B -->
<h1>Criar conta</h1>

<?php if ($flash): ?><p><?= $h($flash['mensagem']) ?></p><?php endif; ?>
<?php if ($erros): ?>
  <ul><?php foreach ($erros as $e): ?><li><?= $h($e) ?></li><?php endforeach; ?></ul>
<?php endif; ?>

<form method="post" autocomplete="off">
  <?= csrf_campo() ?>
  <label>Nome <input type="text" name="nome" value="<?= $h($nome) ?>" required maxlength="100"></label><br>
  <label>Email <input type="email" name="email" value="<?= $h($email) ?>" required maxlength="255"></label><br>
  <label>Password <input type="password" name="password" required maxlength="72" autocomplete="new-password"></label><br>
  <label>Confirmar password <input type="password" name="confirmar" required maxlength="72" autocomplete="new-password"></label><br>
  <small>Mínimo 10 caracteres, com maiúscula, minúscula, número e símbolo.</small><br>
  <button type="submit">Registar</button>
</form>
<p><a href="/login.php">Já tenho conta</a></p>
<!-- TROCAR pelo rodapé do layout do Membro B -->
</body>
</html>
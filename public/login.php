<?php
declare(strict_types=1);

require __DIR__ . '/../includes/inicio.php';
iniciar_sessao();

if (($u = utilizador_atual()) !== null) {
    header('Location: ' . destino_apos_login($u));
    exit;
}

$h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$erro = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();

    $email    = mb_strtolower(trim(post_texto('email')));
    $password = post_texto('password');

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
            abrir_sessao_utilizador((int)$utilizador['id']);   // muda o ID da sessão e o token CSRF
            registar_evento('login_ok', (int)$utilizador['id'], $email);
            header('Location: ' . destino_apos_login($utilizador));
            exit;
        }
    }
}
$flash = obter_flash();
?>
<!DOCTYPE html>
<html lang="pt">
<head><meta charset="utf-8"><title>Entrar</title></head>
<body>
<!-- TROCAR pelo cabeçalho do layout do Membro B -->
<h1>Iniciar sessão</h1>

<?php if ($flash): ?><p><?= $h($flash['mensagem']) ?></p><?php endif; ?>
<?php if ($erro !== ''): ?><p><?= $h($erro) ?></p><?php endif; ?>

<form method="post">
  <?= csrf_campo() ?>
  <label>Email <input type="email" name="email" value="<?= $h($email) ?>" required maxlength="255" autocomplete="username"></label><br>
  <label>Password <input type="password" name="password" required maxlength="128" autocomplete="current-password"></label><br>
  <button type="submit">Entrar</button>
</form>
<p><a href="/registo.php">Criar conta</a></p>
<!-- TROCAR pelo rodapé do layout do Membro B -->
</body>
</html>
<?php

declare(strict_types=1);

require __DIR__ . '/../includes/inicio.php';
iniciar_sessao();

// Só por POST + CSRF: um link (GET) permitiria a um site alheio terminar a sessão da vítima
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /login.php');
    exit;
}
exigir_csrf();

$id = utilizador_atual_id();
if ($id !== null) {
    remember_revogar_todos($id);      // o logout também invalida o "Remember me"
    registar_evento('logout', $id);
}
remember_apagar_cookie();
terminar_sessao();

iniciar_sessao();                      // sessão nova só para a mensagem
definir_flash('success', 'Sessão terminada.');
header('Location: /login.php');
exit;

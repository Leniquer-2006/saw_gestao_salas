<?php
declare(strict_types=1);

/**
 * Proteção CSRF, partilhada com o Membro B.
 * Nomes e chaves combinados: csrf_token(), csrf_campo(), verificar_csrf(), exigir_csrf();
 * chave de sessão e campo do formulário: "csrf_token".
 */

function csrf_token(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        throw new RuntimeException('Chame iniciar_sessao() primeiro.');
    }
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_campo(): string
{
    $token = htmlspecialchars(csrf_token(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return '<input type="hidden" name="csrf_token" value="' . $token . '">';
}

/**
 * Aceita qualquer tipo: um valor que não seja texto (ex.: csrf_token[]=1) é simplesmente inválido.
 */
function verificar_csrf(mixed $token): bool
{
    if (!is_string($token) || $token === '') {
        return false;
    }
    $esperado = $_SESSION['csrf_token'] ?? '';
    if (!is_string($esperado) || $esperado === '') {
        return false;
    }
    return hash_equals($esperado, $token);   // comparação em tempo constante
}

/**
 * Chamar no início de TODA a página que recebe um POST.
 */
function exigir_csrf(): void
{
    if (!verificar_csrf($_POST['csrf_token'] ?? null)) {
        registar_evento('csrf_invalido', utilizador_atual_id(), null, 'Pedido bloqueado por token CSRF inválido');
        mostrar_erro(403);
    }
}
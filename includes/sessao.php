<?php
declare(strict_types=1);

/**
 * Sessão segura: cookie HttpOnly/Secure/SameSite, modo estrito
 * e expiração por inatividade (parametrizada em config.php).
 */
function iniciar_sessao(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443);

    // Tempo máximo de inatividade, em segundos (vem do config.php)
    $limite = max(1, (int)cfg('sessao.inatividade_min', 30)) * 60;

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', (string)$limite);

    session_name((string)cfg('sessao.nome', 'SALASSESS'));
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();

    // Expirar por inatividade: esvazia a sessão e muda o ID (apagando o antigo)
    if (isset($_SESSION['ultimo_acesso']) && time() - (int)$_SESSION['ultimo_acesso'] > $limite) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['ultimo_acesso'] = time();
}

function terminar_sessao(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }

    $_SESSION = [];

    // Apagar a cookie com os mesmos parâmetros da original
    $cookieApagada = true;
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        $cookieApagada = setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $params['path'],
            'domain'   => $params['domain'],
            'secure'   => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }

    // A sessão no servidor é destruída SEMPRE, mesmo que a cookie falhe
    $destruida = session_destroy();

    if (!$destruida || !$cookieApagada) {
        throw new RuntimeException('Não foi possível terminar a sessão por completo.');
    }
}
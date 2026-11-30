<?php
declare(strict_types=1);

/**
 * Ponto de entrada comum: todas as páginas começam por
 *   require __DIR__ . '/../includes/inicio.php';
 */
require_once __DIR__ . '/cfg.php';
require_once __DIR__ . '/erros.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/validacao.php';

date_default_timezone_set((string)cfg('app.fuso', 'Europe/Lisbon'));
mb_internal_encoding('UTF-8');
ob_start();
iniciar_tratamento_erros();
enviar_cabecalhos_seguranca();
iniciar_sessao_segura();

/**
 * Envia cabeçalhos HTTP de segurança (CSP, XSS, Clickjacking, Sniffing).
 */
function enviar_cabecalhos_seguranca(): void
{
    if (headers_sent()) {
        return;
    }

    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
    header(
        "Content-Security-Policy: default-src 'self'; "
        . "img-src 'self' data:; "
        . "style-src 'self'; "
        . "script-src 'self'; "
        . "object-src 'none'; "
        . "base-uri 'self'; "
        . "frame-ancestors 'none'; "
        . "form-action 'self'"
    );
}

/**
 * Inicia a sessão PHP com cookies seguros e controlo de inatividade.
 */
function iniciar_sessao_segura(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443);

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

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

    $inatividadeSeg = max(60, (int)cfg('sessao.inatividade_min', 30) * 60);
    $agora = time();

    if (isset($_SESSION['ultima_atividade']) && ($agora - (int)$_SESSION['ultima_atividade']) > $inatividadeSeg) {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                $agora - 42000,
                $params['path'],
                $params['domain'],
                (bool)$params['secure'],
                (bool)$params['httponly']
            );
        }
        session_destroy();
        session_start();
        session_regenerate_id(true);
    }

    $_SESSION['ultima_atividade'] = $agora;
}

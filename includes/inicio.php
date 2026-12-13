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
require_once __DIR__ . '/sessao.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/remember.php';
require_once __DIR__ . '/recuperacao.php';
require_once __DIR__ . '/seguro.php';
require_once __DIR__ . '/dois_fatores.php';
REQUIRE_ONCE __DIR__ . '/comentarios.php';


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
    iniciar_sessao();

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

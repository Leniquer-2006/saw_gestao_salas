<?php

declare(strict_types=1);

/**
 * "Remember me": cookie com selector + validator (nunca a password).
 *  - selector (24 hex): identifica a linha em tokens_remember;
 *  - validator (64 hex): segredo; na BD só fica o seu hash SHA-256;
 *  - cada utilização gasta o token e emite outro (rotação);
 *  - selector certo + validator errado = possível roubo: apaga todos os tokens do utilizador.
 */

const REMEMBER_COOKIE = 'salas_remember';

function cookie_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443);
}

function remember_definir_cookie(string $valor, int $expira): void
{
    setcookie(REMEMBER_COOKIE, $valor, [
        'expires'  => $expira,
        'path'     => '/',
        'secure'   => cookie_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function remember_apagar_cookie(): void
{
    remember_definir_cookie('', time() - 3600);
    unset($_COOKIE[REMEMBER_COOKIE]);
}

/** Cria um token novo para o utilizador e envia a cookie. */
function remember_emitir(int $utilizadorId): void
{
    $dias      = max(1, (int)cfg('remember.dias', 30));
    $selector  = bin2hex(random_bytes(12));
    $validator = bin2hex(random_bytes(32));

    db()->prepare(
        'INSERT INTO tokens_remember (utilizador_id, selector, validator_hash, expira_em)
         VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL ? DAY))'
    )->execute([$utilizadorId, $selector, hash('sha256', $validator), $dias]);

    remember_definir_cookie($selector . ':' . $validator, time() + $dias * 86400);
}

function remember_revogar_todos(int $utilizadorId): void
{
    db()->prepare('DELETE FROM tokens_remember WHERE utilizador_id = ?')->execute([$utilizadorId]);
}

/**
 * Se não há sessão mas há uma cookie válida, abre a sessão.
 * Devolve o ID do utilizador, ou 0 se não houve login automático.
 */
function remember_login_automatico(): int
{
    $cookie = $_COOKIE[REMEMBER_COOKIE] ?? null;
    if (!is_string($cookie) || $cookie === '') {
        return 0;
    }
    if (!preg_match('/^([a-f0-9]{24}):([a-f0-9]{64})$/', $cookie, $m)) {
        remember_apagar_cookie();
        return 0;
    }
    [, $selector, $validator] = $m;

    $st = db()->prepare(
        'SELECT t.id, t.utilizador_id, t.validator_hash, u.ativo, u.papel, u.dois_fatores
         FROM tokens_remember t
         JOIN utilizadores u ON u.id = t.utilizador_id
         WHERE t.selector = ? AND t.expira_em > NOW()'
    );
    $st->execute([$selector]);
    $t = $st->fetch();

    if ($t === false) {
        remember_apagar_cookie();
        return 0;
    }

    $uid = (int)$t['utilizador_id'];

    if (!hash_equals((string)$t['validator_hash'], hash('sha256', $validator))) {
        remember_revogar_todos($uid);
        registar_evento('remember_roubo_suspeito', $uid, null, 'validator inválido para um selector existente');
        remember_apagar_cookie();
        return 0;
    }

    // Uso único: o token é gasto aqui e substituído por outro
    db()->prepare('DELETE FROM tokens_remember WHERE id = ?')->execute([$t['id']]);

    if ((int)$t['ativo'] !== 1 || $t['papel'] === 'admin' || (int)$t['dois_fatores'] === 1) {
        remember_revogar_todos($uid);
        remember_apagar_cookie();
        return 0;
    }

    session_regenerate_id(true);
    $_SESSION['utilizador_id'] = $uid;
    unset($_SESSION['csrf_token']);
    remember_emitir($uid);
    registar_evento('remember_login', $uid, null, '');
    return $uid;
}

<?php

declare(strict_types=1);

/**
 * Verificação em dois passos (2FA) por email.
 *  - depois da password certa NÃO se abre sessão: envia-se um código de 6 dígitos;
 *  - na BD só fica o hash do código; vale validade_min minutos, uma só vez, com máximo de tentativas;
 *  - o envio é simulado: o "email" é escrito em logs/emails.log.
 */

/** Este utilizador tem de passar pelo 2FA? Administradores sempre; utentes se o ativaram. */
function exige_2fa(array $u): bool
{
    if ($u['papel'] === 'admin' && (bool)cfg('2fa.obrigatorio_admin', true)) {
        return true;
    }
    return (int)($u['dois_fatores'] ?? 0) === 1;
}

/** m***@exemplo.pt: mostra onde foi enviado o código sem revelar o email todo. */
function mascarar_email(string $email): string
{
    [$local, $dominio] = array_pad(explode('@', $email, 2), 2, '');
    return mb_substr($local, 0, 1) . '***@' . $dominio;
}

function codigo_2fa_hash(int $uid, string $codigo): string
{
    return hash('sha256', $uid . ':' . $codigo);
}

/** Demasiadas falhas de código nesta conta? Trava quem repete o login para obter códigos novos. */
function dois_fatores_bloqueado(int $uid): bool
{
    $max = (int)cfg('2fa.max_falhas_conta', 10);
    $min = (int)cfg('login.bloqueio_min', 15);
    $st = db()->prepare(
        "SELECT COUNT(*) FROM logs
         WHERE evento = '2fa_falhado' AND utilizador_id = ?
           AND criado_em > DATE_SUB(NOW(), INTERVAL ? MINUTE)"
    );
    $st->execute([$uid, $min]);
    return (int)$st->fetchColumn() >= $max;
}

function email_codigo_simulado(string $para, string $nome, string $codigo, int $minutos): void
{
    $nome  = preg_replace('/[\r\n]+/', ' ', $nome) ?? '';
    $corpo = '=== ' . date('Y-m-d H:i:s') . " ===\n"
        . "Para: $para\n"
        . "Assunto: Código de verificação\n\n"
        . "Olá $nome,\n\n"
        . "O seu código de verificação é: $codigo\n"
        . "É válido durante $minutos minutos e só pode ser usado uma vez.\n"
        . "Se não tentou entrar, altere a sua password.\n\n";
    @file_put_contents(cfg('caminhos.logs') . '/emails.log', $corpo, FILE_APPEND | LOCK_EX);
}

/** Gera e "envia" um código novo (anulando os anteriores). Devolve false se o pedido for demasiado rápido. */
function enviar_codigo_2fa(int $uid, string $nome, string $email): bool
{
    $espera = max(10, (int)cfg('2fa.reenvio_segundos', 60));
    $st = db()->prepare(
        'SELECT COUNT(*) FROM codigos_2fa
         WHERE utilizador_id = ? AND criado_em > DATE_SUB(NOW(), INTERVAL ? SECOND)'
    );
    $st->execute([$uid, $espera]);
    if ((int)$st->fetchColumn() > 0) {
        return false;
    }

    $minutos = max(1, (int)cfg('2fa.validade_min', 10));

    db()->prepare('UPDATE codigos_2fa SET usado = 1 WHERE utilizador_id = ? AND usado = 0')->execute([$uid]);
    db()->exec("DELETE FROM codigos_2fa WHERE criado_em < DATE_SUB(NOW(), INTERVAL 1 DAY)");

    $codigo = sprintf('%06d', random_int(0, 999999));
    db()->prepare(
        'INSERT INTO codigos_2fa (utilizador_id, codigo_hash, expira_em)
         VALUES (?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE))'
    )->execute([$uid, codigo_2fa_hash($uid, $codigo), $minutos]);

    email_codigo_simulado($email, $nome, $codigo, $minutos);
    registar_evento('2fa_codigo_enviado', $uid, $email, '');
    return true;
}

/**
 * Password certa: guarda o "desafio" na sessão (sem abrir sessão autenticada) e envia o código.
 * Devolve false se a conta estiver bloqueada por demasiadas falhas de código.
 */
function iniciar_desafio_2fa(array $u, bool $lembrar): bool
{
    $uid = (int)$u['id'];
    if (dois_fatores_bloqueado($uid)) {
        registar_evento('2fa_bloqueado', $uid, (string)$u['email'], 'demasiadas falhas de código');
        return false;
    }

    if (session_status() !== PHP_SESSION_ACTIVE) {
        iniciar_sessao();
    }
    session_regenerate_id(true);
    $_SESSION['2fa_pendente'] = ['uid' => $uid, 'lembrar' => $lembrar, 'inicio' => time()];

    enviar_codigo_2fa($uid, (string)$u['nome'], (string)$u['email']);
    return true;
}

/** O desafio pendente desta sessão, ou null se não existir ou tiver expirado. */
function desafio_2fa_pendente(): ?array
{
    $p = $_SESSION['2fa_pendente'] ?? null;
    if (!is_array($p) || !isset($p['uid'], $p['inicio'])) {
        return null;
    }
    $maximo = max(1, (int)cfg('2fa.validade_min', 10)) * 60;
    if (time() - (int)$p['inicio'] > $maximo) {
        unset($_SESSION['2fa_pendente']);
        return null;
    }
    return $p;
}

function cancelar_desafio_2fa(): void
{
    unset($_SESSION['2fa_pendente']);
}

/**
 * Verifica o código. Devolve: 'ok' | 'invalido' | 'expirado' | 'esgotado' | 'bloqueado'.
 */
function verificar_codigo_2fa(int $uid, string $codigo): string
{
    if (dois_fatores_bloqueado($uid)) {
        return 'bloqueado';
    }

    $st = db()->prepare(
        'SELECT id, codigo_hash FROM codigos_2fa
         WHERE utilizador_id = ? AND usado = 0 AND expira_em > NOW()
         ORDER BY id DESC LIMIT 1'
    );
    $st->execute([$uid]);
    $c = $st->fetch();
    if ($c === false) {
        return 'expirado';
    }

    $max = max(1, (int)cfg('2fa.max_tentativas', 5));

    // Gasta uma tentativa ANTES de comparar, de forma atómica: pedidos em paralelo não dão tentativas extra
    $st = db()->prepare(
        'UPDATE codigos_2fa SET tentativas = tentativas + 1
         WHERE id = ? AND usado = 0 AND tentativas < ?'
    );
    $st->execute([$c['id'], $max]);
    if ($st->rowCount() === 0) {
        return 'esgotado';
    }

    $certo = preg_match('/^\d{6}$/', $codigo) === 1
        && hash_equals((string)$c['codigo_hash'], codigo_2fa_hash($uid, $codigo));

    if ($certo) {
        $st = db()->prepare('UPDATE codigos_2fa SET usado = 1 WHERE id = ? AND usado = 0');
        $st->execute([$c['id']]);
        return $st->rowCount() === 1 ? 'ok' : 'invalido';
    }

    // Se esta foi a última tentativa, o código fica inutilizado
    $st = db()->prepare('SELECT tentativas FROM codigos_2fa WHERE id = ?');
    $st->execute([$c['id']]);
    if ((int)$st->fetchColumn() >= $max) {
        db()->prepare('UPDATE codigos_2fa SET usado = 1 WHERE id = ?')->execute([$c['id']]);
        return 'esgotado';
    }
    return 'invalido';
}

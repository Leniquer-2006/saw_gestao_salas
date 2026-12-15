<?php
declare(strict_types=1);

/**
 * "Forgot me": recuperação de conta com token de uso único e expiração.
 *  - o token (64 hex) só existe no "email"; na BD fica o seu hash SHA-256;
 *  - válido durante recuperacao.validade_min minutos e uma só vez;
 *  - o envio é simulado: o email é escrito em logs/emails.log.
 */ 

function recuperacao_email_simulado(string $para, string $nome, string $link, int $minutos): void
{
    $nome  = preg_replace('/[\r\n]+/', ' ', $nome) ?? '';   // o nome não pode partir o formato do log
    $corpo = '=== ' . date('Y-m-d H:i:s') . " ===\n"
        . "Para: $para\n"
        . "Assunto: Recuperação de password\n\n"
        . "Olá $nome,\n\n"
        . "Recebemos um pedido para repor a sua password.\n"
        . "Use o link abaixo (válido durante $minutos minutos e uma só vez):\n\n"
        . "$link\n\n"
        . "Se não fez este pedido, ignore esta mensagem.\n\n";
    @file_put_contents(cfg('caminhos.logs') . '/emails.log', $corpo, FILE_APPEND | LOCK_EX);
}

/** Limite de pedidos por IP (mesmos valores do login). */
function recuperacao_limite_atingido(): bool
{
    $max = (int)cfg('login.max_falhas', 5);
    $min = (int)cfg('login.bloqueio_min', 15);
    $ip  = substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);

    $st = db()->prepare(
        "SELECT COUNT(*) FROM logs
         WHERE evento IN ('recuperacao_pedida', 'recuperacao_email_desconhecido')
           AND ip = ? AND criado_em > DATE_SUB(NOW(), INTERVAL ? MINUTE)"
    );
    $st->execute([$ip, $min]);
    return (int)$st->fetchColumn() >= $max;
}

/**
 * Regista o pedido. Quem chama mostra SEMPRE a mesma mensagem, exista ou não o email.
 * Devolve true se foi gerado um token.
 */
function recuperacao_pedir(string $email): bool
{
    $st = db()->prepare('SELECT id, nome, email FROM utilizadores WHERE email = ? AND ativo = 1');
    $st->execute([$email]);
    $u = $st->fetch();

    if ($u === false) {
        registar_evento('recuperacao_email_desconhecido', null, $email, 'email inexistente ou conta bloqueada');
        return false;
    }

    $minutos = max(1, (int)cfg('recuperacao.validade_min', 15));

    // Só um pedido ativo por utilizador
    db()->prepare('DELETE FROM tokens_recuperacao WHERE utilizador_id = ?')->execute([$u['id']]);

    $token = bin2hex(random_bytes(32));
    db()->prepare(
        'INSERT INTO tokens_recuperacao (utilizador_id, token_hash, expira_em)
         VALUES (?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE))'
    )->execute([$u['id'], hash('sha256', $token), $minutos]);

    // O endereço vem da configuração, nunca do cabeçalho Host do pedido
    $link = rtrim((string)cfg('app.base_url', 'https://salas'), '/') . '/repor_password.php?token=' . $token;
    recuperacao_email_simulado((string)$u['email'], (string)$u['nome'], $link, $minutos);
    registar_evento('recuperacao_pedida', (int)$u['id'], $email, '');
    return true;
}

/** Devolve o pedido (id, utilizador_id) se o token existir, não tiver sido usado e não tiver expirado. */
function recuperacao_validar_token(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    $st = db()->prepare(
        'SELECT id, utilizador_id FROM tokens_recuperacao
         WHERE token_hash = ? AND usado = 0 AND expira_em > NOW()'
    );
    $st->execute([hash('sha256', $token)]);
    $r = $st->fetch();
    return $r === false ? null : $r;
}

/** Guarda a nova password, gasta os tokens e termina todas as sessões "Remember me". */
function recuperacao_concluir(int $utilizadorId, string $novaPassword): void
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE utilizadores SET password_hash = ? WHERE id = ?')
            ->execute([gerar_hash_password($novaPassword), $utilizadorId]);
        $pdo->prepare('UPDATE tokens_recuperacao SET usado = 1 WHERE utilizador_id = ?')
            ->execute([$utilizadorId]);
        $pdo->prepare('DELETE FROM tokens_remember WHERE utilizador_id = ?')
            ->execute([$utilizadorId]);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    registar_evento('password_reposta', $utilizadorId, null, '');
}
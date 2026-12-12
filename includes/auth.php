<?php

declare(strict_types=1);

/**
 * Autenticação e controlo de acesso por papel (RBAC).
 * A sessão só guarda o ID do utilizador. O utilizador e o papel são lidos da BASE DE DADOS
 * em cada pedido: se um administrador bloquear ou despromover alguém, o efeito é imediato.
 */

/**
 * Devolve o utilizador autenticado (ou null). Se o utilizador já não existir ou estiver
 * bloqueado, a sessão é terminada.
 */
function utilizador_atual(bool $recarregar = false): ?array
{
    static $cache = null;
    static $carregado = false;

    if ($carregado && !$recarregar) {
        return $cache;
    }
    $carregado = true;
    $cache = null;

    if (session_status() !== PHP_SESSION_ACTIVE) {
        iniciar_sessao();
    }

    $id = (int)($_SESSION['utilizador_id'] ?? 0);
    if ($id <= 0) {
        $id = remember_login_automatico();   // "Remember me": uma cookie válida abre a sessão
        if ($id <= 0) {
            return null;
        }
    }

    $st = db()->prepare('SELECT id, nome, email, papel, foto, ativo FROM utilizadores WHERE id = ?');
    $st->execute([$id]);
    $u = $st->fetch();

    if ($u === false || (int)$u['ativo'] !== 1) {
        registar_evento('sessao_invalidada', $id, null, 'Utilizador inexistente ou bloqueado');
        terminar_sessao();
        return null;
    }

    $_SESSION['papel'] = $u['papel'];   // cópia só para compatibilidade; a fonte de verdade é a BD
    $cache = $u;
    return $cache;
}

function utilizador_atual_id(): ?int
{
    $u = utilizador_atual();
    return $u === null ? null : (int)$u['id'];
}

/**
 * Páginas só para utilizadores autenticados. Sem sessão válida, vai para o login.
 */
function exigir_autenticacao(): int
{
    $id = utilizador_atual_id();
    if ($id === null) {
        header('Location: /login.php');
        exit;
    }
    return $id;
}

/**
 * Páginas só para um papel ('utente' ou 'admin'). Papel errado: 403 e registo na tabela logs.
 */
function exigir_papel(string $papel): int
{
    $u = utilizador_atual();
    if ($u === null) {
        header('Location: /login.php');
        exit;
    }
    if ($u['papel'] !== $papel) {
        registar_evento('acesso_negado_papel', (int)$u['id'], null, 'Tentativa de acesso a área ' . $papel);
        mostrar_erro(403);
    }
    return (int)$u['id'];
}

/**
 * Chamar quando as credenciais já foram verificadas.
 * Muda o ID da sessão (contra fixação) e apaga o token CSRF anterior ao login.
 */
function abrir_sessao_utilizador(int $utilizadorId): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        iniciar_sessao();
    }
    session_regenerate_id(true);
    $_SESSION['utilizador_id'] = $utilizadorId;
    unset($_SESSION['csrf_token'], $_SESSION['papel']);
    utilizador_atual(true);
}

// ============================================================
// Leitura segura de parâmetros
// ============================================================

/** Lê um campo POST como texto. Se vier outro tipo (ex.: campo[]=1), devolve ''. */
function post_texto(string $campo): string
{
    $v = $_POST[$campo] ?? '';
    return is_string($v) ? $v : '';
}

/** Lê um parâmetro GET como texto. Se vier outro tipo (ex.: data[]=1), devolve o valor por omissão. */
function get_texto(string $campo, string $padrao = ''): string
{
    $v = $_GET[$campo] ?? $padrao;
    return is_string($v) ? $v : $padrao;
}

// ============================================================
// Passwords, registo e login
// ============================================================

// Hash falso: gasta o mesmo tempo quando o email não existe (impede enumerar contas por tempo de resposta)
const HASH_FALSO = '$2y$12$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZabcde';

/** Devolve a lista de requisitos de password que NÃO foram cumpridos (vazia = password forte). */
function requisitos_password(string $p): array
{
    $falhas = [];
    $min = (int)cfg('password.min_comprimento', 10);
    if (mb_strlen($p) < $min)             $falhas[] = "pelo menos $min caracteres";
    if (strlen($p) > 72)                  $falhas[] = 'no máximo 72 bytes (limite do bcrypt)';
    if (!preg_match('/[a-z]/', $p))       $falhas[] = 'uma letra minúscula';
    if (!preg_match('/[A-Z]/', $p))       $falhas[] = 'uma letra maiúscula';
    if (!preg_match('/\d/', $p))          $falhas[] = 'um número';
    if (!preg_match('/[^a-zA-Z\d]/', $p)) $falhas[] = 'um símbolo (ex.: ! ? # @)';
    return $falhas;
}

/** bcrypt com sal aleatório incluído no próprio hash. O custo vem do config.php. */
function gerar_hash_password(string $p): string
{
    return password_hash($p, PASSWORD_DEFAULT, ['cost' => (int)cfg('password.custo_hash', 12)]);
}

/**
 * Verifica email + password. Devolve o utilizador (sem o hash) ou null.
 * Mesma falha para "email não existe", "password errada" e "conta bloqueada".
 */
function autenticar(string $email, string $password): ?array
{
    $st = db()->prepare(
        'SELECT id, nome, email, password_hash, papel, ativo, dois_fatores FROM utilizadores WHERE email = ?'
    );
    $st->execute([mb_strtolower(trim($email))]);
    $u = $st->fetch();

    $hash = $u !== false ? (string)$u['password_hash'] : HASH_FALSO;
    $ok   = strlen($password) <= 128 && password_verify($password, $hash);

    if ($u === false || !$ok || (int)$u['ativo'] !== 1) {
        return null;
    }

    // Se o custo do hash mudou no config.php, atualiza o hash guardado
    $custo = (int)cfg('password.custo_hash', 12);
    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT, ['cost' => $custo])) {
        db()->prepare('UPDATE utilizadores SET password_hash = ? WHERE id = ?')
            ->execute([gerar_hash_password($password), $u['id']]);
    }

    unset($u['password_hash']);
    return $u;
}

/**
 * Limite de tentativas contra força bruta, contado na tabela logs:
 *  - por conta + IP: max_falhas em bloqueio_min minutos;
 *  - por IP (qualquer conta): 4x esse valor, para travar quem experimenta muitos emails.
 */
function login_bloqueado(string $email): bool
{
    $max = (int)cfg('login.max_falhas', 5);
    $min = (int)cfg('login.bloqueio_min', 15);
    $ip  = substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
    $id  = mb_substr(mb_strtolower(trim($email)), 0, 100);

    $st = db()->prepare(
        "SELECT COUNT(*) FROM logs
         WHERE evento = 'login_falhado' AND ip = ? AND identificador = ?
           AND criado_em > DATE_SUB(NOW(), INTERVAL ? MINUTE)"
    );
    $st->execute([$ip, $id, $min]);
    if ((int)$st->fetchColumn() >= $max) {
        return true;
    }

    $st = db()->prepare(
        "SELECT COUNT(*) FROM logs
         WHERE evento = 'login_falhado' AND ip = ?
           AND criado_em > DATE_SUB(NOW(), INTERVAL ? MINUTE)"
    );
    $st->execute([$ip, $min]);
    return (int)$st->fetchColumn() >= $max * 4;
}

/** Para onde vai cada papel depois do login. */
function destino_apos_login(array $u): string
{
    return $u['papel'] === 'admin' ? '/admin/index.php' : '/index.php';
}

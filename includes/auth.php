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
        return null;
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
 * Chamar quando as credenciais já foram verificadas (Parte 4, login).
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
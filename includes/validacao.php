<?php
declare(strict_types=1);

/**
 * Validação no servidor, proteção CSRF, mensagens flash,
 * auditoria em BD (tabela logs) e controlo de sessão/RBAC.
 */

function csrf_token(): string
{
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

function verificar_csrf(?string $token): bool
{
    if (!is_string($token) || $token === '' || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals((string)$_SESSION['csrf_token'], $token);
}

function exigir_csrf(): void
{
    $token = $_POST['csrf_token'] ?? null;
    if (!verificar_csrf(is_string($token) ? $token : null)) {
        registar_evento('csrf_invalido', utilizador_atual_id(), null, 'Pedido bloqueado por token CSRF inválido');
        mostrar_erro(403);
    }
}

function definir_flash(string $tipo, string $mensagem): void
{
    $_SESSION['flash'] = [
        'tipo'     => $tipo === 'success' ? 'success' : 'error',
        'mensagem' => $mensagem,
    ];
}

function obter_flash(): ?array
{
    if (!isset($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function validar_texto(string $valor, int $min, int $max): bool
{
    $len = mb_strlen(trim($valor));
    return $len >= $min && $len <= $max;
}

function validar_email(string $email): bool
{
    $email = trim($email);
    return mb_strlen($email) <= 255 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function validar_password(string $password): bool
{
    $min = (int)cfg('password.min_comprimento', 10);
    return mb_strlen($password) >= $min && mb_strlen($password) <= 128;
}

/**
 * Devolve a lista de blocos horários de 1h permitidos (ex.: '08:00:00' .. '19:00:00').
 *
 * @return array<int, string>
 */
function horas_permitidas(): array
{
    $abertura = (int)cfg('reservas.hora_abertura', 8);
    $fecho = (int)cfg('reservas.hora_fecho', 20);
    $horas = [];
    for ($h = $abertura; $h < $fecho; $h++) {
        $horas[] = sprintf('%02d:00:00', $h);
    }
    return $horas;
}

/**
 * Valida se a data tem formato YYYY-MM-DD e está entre hoje e dias_antecedencia_max.
 */
function validar_data_reserva(string $data): bool
{
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $data);
    if ($dt === false || $dt->format('Y-m-d') !== $data) {
        return false;
    }

    $hoje = new DateTimeImmutable('today');
    $maxDias = max(1, (int)cfg('reservas.dias_antecedencia_max', 30));
    $limite = $hoje->modify('+' . $maxDias . ' days');

    return $dt >= $hoje && $dt <= $limite;
}

/**
 * Valida se a hora pertence aos blocos permitidos e, se for hoje, ainda não passou.
 */
function validar_hora_reserva(string $data, string $hora): bool
{
    if (!in_array($hora, horas_permitidas(), true)) {
        return false;
    }

    $agora = new DateTimeImmutable('now');
    if ($data === $agora->format('Y-m-d')) {
        $bloco = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $data . ' ' . $hora);
        if ($bloco === false || $bloco <= $agora) {
            return false;
        }
    }

    return true;
}

/**
 * Regista um evento de auditoria na tabela logs (nunca interrompe o fluxo se falhar).
 */
function registar_evento(string $evento, ?int $utilizadorId = null, ?string $identificador = null, string $detalhe = ''): void
{
    try {
        $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
        $stmt = db()->prepare(
            'INSERT INTO logs (evento, utilizador_id, identificador, ip, detalhe) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            mb_substr($evento, 0, 50),
            $utilizadorId,
            $identificador !== null ? mb_substr($identificador, 0, 100) : null,
            $ip,
            mb_substr(preg_replace('/[\r\n]+/', ' ', $detalhe) ?? '', 0, 255),
        ]);
    } catch (Throwable $ex) {
        registar_erro('LOG_BD', $ex->getMessage());
    }
}

/**
 * Devolve o ID do utilizador autenticado a partir da sessão (proteção IDOR).
 */
function utilizador_atual_id(): ?int
{
    if (empty($_SESSION['utilizador_id'])) {
        return null;
    }
    $id = (int)$_SESSION['utilizador_id'];
    return $id > 0 ? $id : null;
}

/**
 * Garante que o utilizador está autenticado; caso contrário redireciona para o login.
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
 * Garante que o utilizador tem o papel exigido (RBAC).
 */
function exigir_papel(string $papel): int
{
    $id = exigir_autenticacao();
    if (($_SESSION['papel'] ?? '') !== $papel) {
        registar_evento('acesso_negado_papel', $id, null, 'Tentativa de acesso a área ' . $papel);
        mostrar_erro(403);
    }
    return $id;
}

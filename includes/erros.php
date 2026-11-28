<?php
declare(strict_types=1);

/**
 * Tratamento central de erros:
 *  - nada de detalhes técnicos no ecrã (display_errors desligado);
 *  - tudo é registado em logs/erros.log com uma referência;
 *  - o utilizador vê uma página genérica com essa referência.
 */

function iniciar_tratamento_erros(): void
{
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', cfg('caminhos.logs') . '/erros.log');
    ini_set('zend.exception_ignore_args', '1');   // as stack traces não levam argumentos (passwords)

    // Avisos e notices viram exceções, para nunca passarem despercebidos
    set_error_handler(function (int $nivel, string $msg, string $ficheiro, int $linha): bool {
        if (!(error_reporting() & $nivel)) {
            return false;
        }
        if ($nivel & (E_DEPRECATED | E_USER_DEPRECATED)) {
            registar_erro('AVISO', "$msg em $ficheiro:$linha");
            return true;
        }
        throw new ErrorException($msg, 0, $nivel, $ficheiro, $linha);
    });

    // Exceções que ninguém apanhou
    set_exception_handler(function (Throwable $e): void {
        $ref = registar_erro(get_class($e), $e->getMessage() . ' em ' . $e->getFile() . ':' . $e->getLine());
        mostrar_erro(500, $ref);
    });

    // Erros fatais (que não passam pelos handlers acima)
    register_shutdown_function(function (): void {
        $e = error_get_last();
        if ($e !== null && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
            $ref = registar_erro('FATAL', $e['message'] . ' em ' . $e['file'] . ':' . $e['line']);
            mostrar_erro(500, $ref);
        }
    });
}

function registar_erro(string $tipo, string $detalhe): string
{
    $ref   = strtoupper(bin2hex(random_bytes(4)));
    $linha = sprintf(
        '[%s] ref=%s ip=%s uri=%s %s: %s',
        date('Y-m-d H:i:s'),
        $ref,
        $_SERVER['REMOTE_ADDR'] ?? '-',
        $_SERVER['REQUEST_URI'] ?? '-',
        $tipo,
        $detalhe
    );
    // Uma entrada = uma linha (evita "log injection" com quebras de linha)
    $linha = preg_replace('/[\r\n]+/', ' ', $linha) . "\n";
    @file_put_contents(cfg('caminhos.logs') . '/erros.log', $linha, FILE_APPEND | LOCK_EX);
    return $ref;
}

function mostrar_erro(int $codigo, ?string $ref = null): never
{
    $mensagens = [
        403 => ['Acesso negado', 'Não tem permissão para aceder a esta página.'],
        404 => ['Página não encontrada', 'O endereço que pediu não existe.'],
        500 => ['Erro interno', 'Ocorreu um problema inesperado. Já foi registado e vamos analisá-lo.'],
    ];
    [$titulo, $texto] = $mensagens[$codigo] ?? $mensagens[500];

    while (ob_get_level() > 0) {
        ob_end_clean();          // deita fora HTML a meio, para não ficar uma página partida
    }
    if (!headers_sent()) {
        http_response_code($codigo);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
    }

    $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    echo '<!DOCTYPE html><html lang="pt"><head><meta charset="utf-8">'
       . '<meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<title>' . $e($titulo) . '</title>'
       . '<style>body{font-family:system-ui,sans-serif;background:#f4f5f7;color:#1c1e21;display:flex;'
       . 'min-height:100vh;align-items:center;justify-content:center;margin:0}'
       . '.caixa{background:#fff;padding:32px 40px;border-radius:8px;max-width:480px;text-align:center}'
       . 'h1{margin:0 0 8px;font-size:3rem;color:#1f3a5f}h2{margin:0 0 12px}'
       . 'small{color:#6b7280}</style></head><body><div class="caixa">'
       . '<h1>' . $codigo . '</h1><h2>' . $e($titulo) . '</h2><p>' . $e($texto) . '</p>'
       . '<p><a href="/">Voltar ao início</a></p>'
       . ($ref !== null ? '<small>Referência: ' . $e($ref) . '</small>' : '')
       . '</div></body></html>';
    exit;
}

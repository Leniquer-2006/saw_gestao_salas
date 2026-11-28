<?php
declare(strict_types=1);

/**
 * Lê um valor da configuração central (config/config.php).
 * Usa "pontos" para entrar nos grupos: cfg('bd.host'), cfg('login.max_falhas').
 */
function cfg(string $chave, mixed $padrao = null): mixed
{
    static $config = null;
    if ($config === null) {
        $config = require __DIR__ . '/../config/config.php';
    }
    $valor = $config;
    foreach (explode('.', $chave) as $parte) {
        if (!is_array($valor) || !array_key_exists($parte, $valor)) {
            return $padrao;
        }
        $valor = $valor[$parte];
    }
    return $valor;
}

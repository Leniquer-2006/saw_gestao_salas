<?php
declare(strict_types=1);

/**
 * Ligação à base de dados com PDO.
 *  - ERRMODE_EXCEPTION: erros SQL viram exceções (tratadas em erros.php);
 *  - EMULATE_PREPARES = false: as consultas são mesmo preparadas no servidor,
 *    com os dados separados do SQL (defesa contra SQL Injection).
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', cfg('bd.host'), cfg('bd.nome'));
    try {
        $pdo = new PDO($dsn, (string)cfg('bd.utilizador'), (string)cfg('bd.password'), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $ex) {
        // Mensagem nova e sem a exceção original, para a password nunca ir parar a um log
        throw new RuntimeException('Falha na ligação à base de dados: ' . $ex->getMessage());
    }
    return $pdo;
}

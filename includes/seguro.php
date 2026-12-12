<?php

declare(strict_types=1);

/**
 * Executa uma operação NÃO crítica. Se falhar, o erro é registado (com referência, em logs/erros.log)
 * e devolve-se um valor por omissão, para a página continuar a funcionar sem esse bloco.
 * Nunca usar em operações que têm de ter sucesso (login, reservas, alterações de dados).
 */
function executar_seguro(callable $operacao, mixed $porOmissao = null, string $contexto = ''): mixed
{
    try {
        return $operacao();
    } catch (Throwable $ex) {
        registar_erro(
            'RECUPERADO' . ($contexto !== '' ? ':' . $contexto : ''),
            $ex->getMessage() . ' em ' . $ex->getFile() . ':' . $ex->getLine()
        );
        return $porOmissao;
    }
}

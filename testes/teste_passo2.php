<?php
// FICHEIRO DE TESTE: apagar depois de validar o passo 2.
require __DIR__ . '/../includes/inicio.php';

if (isset($_GET['erro'])) {
    throw new Exception('Teste de erro: password=segredo123 não deve aparecer no ecrã');
}
if (isset($_GET['aviso'])) {
    echo $variavel_que_nao_existe;   // gera um aviso, que é convertido em exceção
}

$n = db()->query('SELECT COUNT(*) FROM utilizadores')->fetchColumn();
echo 'Ligacao OK. Utilizadores: ' . (int)$n;

<?php

declare(strict_types=1);

/**
 * Dados iniciais: 1 administrador, 6 utentes, 8 salas e algumas requisições.
 *   C:\xampp\php\php.exe sql\seed.php 'PASSWORD_DO_ADMIN' 'PASSWORD_DOS_UTENTES'
 * As passwords não ficam escritas em nenhum ficheiro e têm de cumprir os requisitos de força.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../includes/inicio.php';

$pwAdmin  = $argv[1] ?? '';
$pwUtente = $argv[2] ?? '';

foreach (['do administrador' => $pwAdmin, 'dos utentes' => $pwUtente] as $quem => $pw) {
    $falhas = requisitos_password($pw);
    if ($falhas) {
        fwrite(STDERR, "A password $quem precisa de: " . implode(', ', $falhas) . ".\n");
        fwrite(STDERR, "Uso: php sql\\seed.php 'PASSWORD_DO_ADMIN' 'PASSWORD_DOS_UTENTES'\n");
        exit(1);
    }
}

function dia_util(int $diasAFrente): string
{
    $d = (new DateTimeImmutable('today'))->modify('+' . $diasAFrente . ' days');
    while ((int)$d->format('N') >= 6) {          // saltar sábado e domingo
        $d = $d->modify('+1 day');
    }
    return $d->format('Y-m-d');
}

function garantir_utilizador(string $nome, string $email, string $password, string $papel): int
{
    $st = db()->prepare('SELECT id FROM utilizadores WHERE email = ?');
    $st->execute([$email]);
    $id = $st->fetchColumn();
    if ($id !== false) {
        echo "  (já existe) $email\n";
        return (int)$id;
    }
    db()->prepare('INSERT INTO utilizadores (nome, email, password_hash, papel) VALUES (?, ?, ?, ?)')
        ->execute([$nome, $email, gerar_hash_password($password), $papel]);
    echo "  criado: $email ($papel)\n";
    return (int)db()->lastInsertId();
}

echo "Utilizadores:\n";
garantir_utilizador('Carla Magalhães', 'carla.magalhaes@exemplo.pt', $pwAdmin, 'admin');

$utentes = [
    ['Mariana Costa',   'mariana.costa@exemplo.pt'],
    ['Rui Fernandes',   'rui.fernandes@exemplo.pt'],
    ['Beatriz Almeida', 'beatriz.almeida@exemplo.pt'],
    ['Tiago Ribeiro',   'tiago.ribeiro@exemplo.pt'],
    ['Inês Carvalho',   'ines.carvalho@exemplo.pt'],
    ['Duarte Pinto',    'duarte.pinto@exemplo.pt'],
];
$idsUtentes = [];
foreach ($utentes as [$nome, $email]) {
    $idsUtentes[] = garantir_utilizador($nome, $email, $pwUtente, 'utente');
}

echo "Salas:\n";
$salas = [
    ['Sala A1.01',                       40,  'Edifício A, piso 1', 'Sala de aulas teóricas com projetor e quadro interativo', 'disponivel'],
    ['Sala A1.02',                       35,  'Edifício A, piso 1', 'Sala de aulas teóricas com projetor',                     'disponivel'],
    ['Laboratório de Informática 2.03',  25,  'Edifício B, piso 2', '25 postos de trabalho com Windows e Linux',               'disponivel'],
    ['Laboratório de Redes 2.05',        20,  'Edifício B, piso 2', 'Equipamento de redes e bancadas de montagem',             'disponivel'],
    ['Sala de Reuniões Sul',             12,  'Edifício C, piso 0', 'Mesa de reuniões, ecrã e videoconferência',               'disponivel'],
    ['Auditório Principal',             120,  'Edifício C, piso 0', 'Auditório com sistema de som e palco',                    'disponivel'],
    ['Sala de Formação 3.01',            30,  'Edifício B, piso 3', 'Em remodelação, abre no próximo semestre',                'brevemente'],
    ['Sala de Videoconferência 0.04',    10,  'Edifício C, piso 0', 'Equipamento em manutenção',                               'indisponivel'],
];
$stSala = db()->prepare(
    'INSERT IGNORE INTO salas (nome, capacidade, localizacao, descricao, estado) VALUES (?, ?, ?, ?, ?)'
);
foreach ($salas as $s) {
    $stSala->execute($s);
    echo ($stSala->rowCount() > 0 ? '  criada: ' : '  (já existe) ') . $s[0] . "\n";
}

echo "Requisições:\n";
$idSala = static function (string $nome): int {
    $st = db()->prepare('SELECT id FROM salas WHERE nome = ?');
    $st->execute([$nome]);
    return (int)$st->fetchColumn();
};

// [índice do utente, sala, dias à frente, hora]
$reservas = [
    [0, 'Sala A1.01',                      1, '09:00:00'],
    [0, 'Laboratório de Informática 2.03', 2, '14:00:00'],
    [1, 'Sala A1.01',                      1, '10:00:00'],
    [1, 'Sala de Reuniões Sul',            3, '11:00:00'],
    [2, 'Auditório Principal',             2, '15:00:00'],
    [3, 'Laboratório de Redes 2.05',       1, '09:00:00'],
    [3, 'Laboratório de Redes 2.05',       1, '10:00:00'],
    [4, 'Sala A1.02',                      4, '16:00:00'],
    [5, 'Sala de Reuniões Sul',            3, '14:00:00'],
];
$stRes = db()->prepare(
    'INSERT IGNORE INTO requisicoes (utilizador_id, sala_id, data, hora_inicio) VALUES (?, ?, ?, ?)'
);
foreach ($reservas as [$i, $sala, $dias, $hora]) {
    $stRes->execute([$idsUtentes[$i], $idSala($sala), dia_util($dias), $hora]);
    echo ($stRes->rowCount() > 0 ? '  criada: ' : '  (já existe) ') . "$sala, " . dia_util($dias) . ' às ' . substr($hora, 0, 5) . "\n";
}

echo "\nConcluído. Admin: carla.magalhaes@exemplo.pt; utentes: os restantes @exemplo.pt.\n";

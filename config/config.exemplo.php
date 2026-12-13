<?php
// Copiar para config.php e preencher. Este ficheiro fica FORA de public (nunca é servido pelo Apache).
return [
    'app' => [
        'nome'     => 'Gestão de Salas',
        'base_url' => 'https://salas',      // usado nos links dos emails; nunca o cabeçalho Host
        'ambiente' => 'dev',                // 'dev' ou 'prod'
        'fuso'     => 'Europe/Lisbon',
    ],
    'bd' => [
        'host'       => 'localhost',
        'nome'       => 'gestao_salas',
        'utilizador' => 'salas_app',
        'password'   => 'A_PASSWORD_DO_SALAS_APP',
    ],
    'caminhos' => [
        'logs'    => dirname(__DIR__) . '/logs',
        'uploads' => dirname(__DIR__) . '/public/uploads',
    ],
    'sessao' => [
        'nome'            => 'SALASSESS',
        'inatividade_min' => 30,
    ],
    'login' => [
        'max_falhas'   => 5,
        'bloqueio_min' => 15,
    ],
    'remember'    => ['dias' => 30],
    'recuperacao' => ['validade_min' => 15],
    'password'    => ['min_comprimento' => 10, 'custo_hash' => 12],
    'reservas' => [
        'hora_abertura'         => 8,    // primeiro bloco: 08:00
        'hora_fecho'            => 20,   // último bloco: 19:00-20:00
        'dias_antecedencia_max' => 30,
    ],
    'upload' => [
        'max_bytes' => 2097152,          // 2 MB
        'tipos'     => ['image/jpeg', 'image/png', 'image/webp'],
    ],

    'comentarios' => ['max_por_hora' => 5],
];

<?php

declare(strict_types=1);

/**
 * Sub-menu das páginas de administração. Usa e() do layout.php, por isso carregar o layout primeiro.
 */
function render_admin_menu(string $ativa): void
{
    $itens = [
        'perfil'       => ['/admin/index.php',        'Perfil'],
        'utilizadores' => ['/admin/utilizadores.php', 'Utilizadores'],
        'salas'        => ['/admin/salas.php',        'Gestão de Salas'],
        'ocupacao'     => ['/admin/ocupacao.php',     'Ocupação'],
        'utilizacao'   => ['/admin/utilizacao.php',   'Utilização'],
        'logs'         => ['/admin/logs.php',         'Registos'],
        'comentarios'  => ['/admin/comentarios.php',  'Comentários'],
    ];

    $partes = [];
    foreach ($itens as $chave => [$url, $rotulo]) {
        $partes[] = $chave === $ativa
            ? '<strong>' . e($rotulo) . '</strong>'
            : '<a href="' . e($url) . '" class="text-accent">' . e($rotulo) . '</a>';
    }
    echo '<div class="admin-menu" aria-label="Navegação administrativa">', implode('', $partes), '</div>';
}

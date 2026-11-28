<?php
declare(strict_types=1);

/**
 * Ponto de entrada comum: todas as páginas começam por
 *   require __DIR__ . '/../includes/inicio.php';
 */
require_once __DIR__ . '/cfg.php';
require_once __DIR__ . '/erros.php';
require_once __DIR__ . '/db.php';

date_default_timezone_set((string)cfg('app.fuso', 'Europe/Lisbon'));
mb_internal_encoding('UTF-8');
ob_start();
iniciar_tratamento_erros();

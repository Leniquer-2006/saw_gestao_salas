<?php

declare(strict_types=1);

require __DIR__ . '/../../includes/inicio.php';
require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/admin_menu.php';
iniciar_sessao();
exigir_papel('admin');

// Lista branca vinda da própria BD: só se filtra por eventos que existem
$eventos = db()->query('SELECT DISTINCT evento FROM logs ORDER BY evento')->fetchAll(PDO::FETCH_COLUMN);
$filtro  = $_GET['evento'] ?? '';
if (!is_string($filtro) || !in_array($filtro, $eventos, true)) {
    $filtro = '';
}

if ($filtro !== '') {
    $st = db()->prepare(
        'SELECT criado_em, evento, utilizador_id, identificador, ip, detalhe
         FROM logs WHERE evento = ? ORDER BY id DESC LIMIT 200'
    );
    $st->execute([$filtro]);
} else {
    $st = db()->query(
        'SELECT criado_em, evento, utilizador_id, identificador, ip, detalhe
         FROM logs ORDER BY id DESC LIMIT 200'
    );
}
$registos = $st->fetchAll();

render_header('Registos', 'admin');
?>
<section class="page-section">
    <div class="container">
        <article class="card">
            <h1 class="card-title">Registos de <span class="text-accent">Segurança</span></h1>

            <?php render_flash(); ?>
            <?php render_admin_menu('logs'); ?>

            <form method="get" class="form-stack">
                <div class="form-group">
                    <label for="evento">Evento</label>
                    <select id="evento" name="evento" class="form-control">
                        <option value="">(todos)</option>
                        <?php foreach ($eventos as $ev): ?>
                            <option value="<?= e((string)$ev) ?>" <?= $filtro === $ev ? ' selected' : '' ?>><?= e((string)$ev) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary">Filtrar</button>
            </form>

            <p>Últimos <?= count($registos) ?> registos.</p>
            <table class="table">
                <tr>
                    <th>Data</th>
                    <th>Evento</th>
                    <th>Utilizador</th>
                    <th>Identificador</th>
                    <th>IP</th>
                    <th>Detalhe</th>
                </tr>
                <?php foreach ($registos as $r): ?>
                    <tr>
                        <td><?= e((string)$r['criado_em']) ?></td>
                        <td><?= e((string)$r['evento']) ?></td>
                        <td><?= e((string)($r['utilizador_id'] ?? '')) ?></td>
                        <td><?= e((string)($r['identificador'] ?? '')) ?></td>
                        <td><?= e((string)$r['ip']) ?></td>
                        <td><?= e((string)($r['detalhe'] ?? '')) ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </article>
    </div>
</section>
<?php
render_footer();

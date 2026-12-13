<?php

declare(strict_types=1);

require __DIR__ . '/../../includes/inicio.php';
require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/admin_menu.php';
iniciar_sessao();
exigir_papel('admin');

// 1. Data pedida: só o formato exato AAAA-MM-DD; qualquer outra coisa volta a hoje
$aviso  = '';
$pedida = $_GET['data'] ?? null;
$dt     = is_string($pedida) ? DateTimeImmutable::createFromFormat('!Y-m-d', $pedida) : false;
if ($dt === false || $dt->format('Y-m-d') !== $pedida) {
    if ($pedida !== null) {
        $aviso = 'Data inválida; a mostrar hoje.';
    }
    $dt = new DateTimeImmutable('today');
}
$dataStr  = $dt->format('Y-m-d');
$anterior = $dt->modify('-1 day')->format('Y-m-d');
$seguinte = $dt->modify('+1 day')->format('Y-m-d');

// 2. Colunas (horas) e linhas (salas)
$horas = horas_permitidas();
$salas = db()->query('SELECT id, nome, estado FROM salas ORDER BY nome')->fetchAll();

// 3. Todas as requisições do dia numa só consulta, organizadas por sala e hora
$st = db()->prepare(
    'SELECT r.sala_id, r.hora_inicio, u.nome
     FROM requisicoes r JOIN utilizadores u ON u.id = r.utilizador_id
     WHERE r.data = ?'
);
$st->execute([$dataStr]);
$mapa  = [];
$total = 0;
foreach ($st->fetchAll() as $r) {
    $mapa[(int)$r['sala_id']][(string)$r['hora_inicio']] = (string)$r['nome'];
    $total++;
}

render_header('Ocupação', 'admin');
?>
<section class="page-section">
    <div class="container">
        <article class="card">
            <h1 class="card-title">Ocupação de <span class="text-accent">Salas</span></h1>

            <?php render_flash(); ?>
            <?php render_admin_menu('ocupacao'); ?>

            <?php if ($aviso !== ''): ?>
                <div class="alert alert-error" role="alert"><?= e($aviso) ?></div>
            <?php endif; ?>

            <form method="get" class="occupancy-filter">
                <div class="occupancy-date">
                    <label for="data">Dia</label>
                    <input type="date" id="data" name="data" class="form-control" value="<?= e($dataStr) ?>">
                </div>
                <button type="submit" class="btn btn-primary">Ver</button>
                <a href="/admin/ocupacao.php?data=<?= e($anterior) ?>" class="text-accent">« dia anterior</a>
                <a href="/admin/ocupacao.php?data=<?= e($seguinte) ?>" class="text-accent">dia seguinte »</a>
            </form>

            <p><?= $total ?> requisição(ões) em <?= e($dataStr) ?>.</p>

            <div class="occupancy-table-wrap">
                <table class="table occupancy-table">
                    <tr>
                        <th>Sala</th>
                        <?php foreach ($horas as $hora): ?>
                            <th><?= e(substr($hora, 0, 5)) ?></th>
                        <?php endforeach; ?>
                    </tr>
                    <?php foreach ($salas as $s): ?>
                        <tr>
                            <td class="occupancy-room"><?= e((string)$s['nome']) ?></td>
                            <?php foreach ($horas as $hora): ?>
                                <?php
                                $ocupante = $mapa[(int)$s['id']][$hora] ?? null;
                                if ($ocupante !== null) {
                                    $classe = 'ocupado';
                                    $texto  = $ocupante;
                                } elseif ($s['estado'] !== 'disponivel') {
                                    $classe = 'indisponivel';
                                    $texto  = '(' . $s['estado'] . ')';
                                } else {
                                    $classe = 'livre';
                                    $texto  = 'livre';
                                }
                                ?>
                                <td class="<?= e($classe) ?>"><?= e($texto) ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        </article>
    </div>
</section>
<?php
render_footer();

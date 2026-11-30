<?php
declare(strict_types=1);

require __DIR__ . '/../../includes/inicio.php';
require_once __DIR__ . '/../../includes/layout.php';

$utilizadorId = exigir_autenticacao();

$hoje = (new DateTimeImmutable('today'))->format('Y-m-d');
$maxDias = max(1, (int)cfg('reservas.dias_antecedencia_max', 30));
$dataMax = (new DateTimeImmutable('today'))->modify('+' . $maxDias . ' days')->format('Y-m-d');

$dataSelecionada = trim((string)($_GET['data'] ?? $hoje));
$erroData = null;

if (!validar_data_reserva($dataSelecionada)) {
    if (isset($_GET['data'])) {
        $erroData = "Data inválida. Escolha um dia entre {$hoje} e {$dataMax}.";
    }
    $dataSelecionada = $hoje;
}

$salas = db()->query(
    "SELECT id, nome, capacidade, localizacao, descricao
     FROM salas
     WHERE estado = 'disponivel'
     ORDER BY nome ASC"
)->fetchAll();

$stmtReq = db()->prepare(
    'SELECT sala_id, hora_inicio, utilizador_id FROM requisicoes WHERE data = ?'
);
$stmtReq->execute([$dataSelecionada]);

$ocupadas = [];
foreach ($stmtReq->fetchAll() as $req) {
    $ocupadas[(int)$req['sala_id']][(string)$req['hora_inicio']] = (int)$req['utilizador_id'];
}

$horas = horas_permitidas();

render_header('Disponibilidade de Salas', 'salas');
?>

<section class="page-section">
    <div class="container">
        <div class="page-header page-header-flex">
            <div>
                <h1 class="section-title">Disponibilidade de <span class="text-accent">Salas</span></h1>
                <p class="section-subtitle">
                    Consulte a grelha horária em blocos de 1 hora e clique num horário livre para reservar.
                </p>
            </div>

            <form method="get" action="/user/salas.php" class="filter-bar">
                <label for="data" class="filter-label">Data:</label>
                <input type="date"
                       id="data"
                       name="data"
                       class="form-control filter-date"
                       value="<?= e($dataSelecionada) ?>"
                       min="<?= e($hoje) ?>"
                       max="<?= e($dataMax) ?>"
                       required>
                <button type="submit" class="btn btn-primary">Ver Dia</button>
            </form>
        </div>

        <?php render_flash(); ?>

        <?php if ($erroData !== null): ?>
            <div class="alert alert-error" role="alert"><?= e($erroData) ?></div>
        <?php endif; ?>

        <?php if (empty($salas)): ?>
            <div class="empty-state">
                <p>Não existem salas disponíveis para reserva neste momento.</p>
            </div>
        <?php else: ?>
            <div class="schedule-legend">
                <span class="legend-item"><span class="legend-dot legend-free"></span> Livre</span>
                <span class="legend-item"><span class="legend-dot legend-mine"></span> A minha reserva</span>
                <span class="legend-item"><span class="legend-dot legend-busy"></span> Ocupada</span>
                <span class="legend-item"><span class="legend-dot legend-past"></span> Horário expirado</span>
            </div>

            <div class="schedule-table-wrap">
                <table class="schedule-table">
                    <thead>
                        <tr>
                            <th>Hora</th>
                            <?php foreach ($salas as $sala): ?>
                                <th>
                                    <div class="th-room-name"><?= e((string)$sala['nome']) ?></div>
                                    <div class="th-room-meta">
                                        <?= (int)$sala['capacidade'] ?> lug. &middot; <?= e((string)$sala['localizacao']) ?>
                                    </div>
                                </th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($horas as $hora): ?>
                            <?php
                            $horaCurta = substr($hora, 0, 5);
                            $horaFim = sprintf('%02d:00', ((int)substr($hora, 0, 2)) + 1);
                            $blocoFuturo = validar_hora_reserva($dataSelecionada, $hora);
                            ?>
                            <tr>
                                <td class="td-hour">
                                    <strong><?= e($horaCurta) ?></strong>
                                    <span><?= e($horaFim) ?></span>
                                </td>
                                <?php foreach ($salas as $sala): ?>
                                    <?php
                                    $salaId = (int)$sala['id'];
                                    $donoId = $ocupadas[$salaId][$hora] ?? null;
                                    ?>
                                    <td>
                                        <?php if ($donoId === $utilizadorId): ?>
                                            <a href="/user/requisicoes.php" class="slot-badge slot-mine" title="Ver nas minhas requisições">
                                                A minha reserva
                                            </a>
                                        <?php elseif ($donoId !== null): ?>
                                            <span class="slot-badge slot-busy">Ocupada</span>
                                        <?php elseif (!$blocoFuturo): ?>
                                            <span class="slot-badge slot-past">Expirado</span>
                                        <?php else: ?>
                                            <form method="post" action="/user/requisitar.php" class="slot-form">
                                                <?= csrf_campo() ?>
                                                <input type="hidden" name="sala_id" value="<?= $salaId ?>">
                                                <input type="hidden" name="data" value="<?= e($dataSelecionada) ?>">
                                                <input type="hidden" name="hora_inicio" value="<?= e($hora) ?>">
                                                <button type="submit" class="slot-btn">Reservar</button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php
render_footer();

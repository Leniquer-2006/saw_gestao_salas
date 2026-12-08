<?php
declare(strict_types=1);

require __DIR__ . '/../../includes/inicio.php';
require_once __DIR__ . '/../../includes/layout.php';

// Apenas utentes podem consultar e agendar salas.
$utilizadorId = exigir_papel('utente');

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
                <span class="legend-item"><span class="legend-dot legend-free"></span> Livre (clique para reservar)</span>
                <span class="legend-item"><span class="legend-dot legend-mine"></span> A minha reserva</span>
                <span class="legend-item"><span class="legend-dot legend-busy"></span> Ocupada (&times;)</span>
                <span class="legend-item"><span class="legend-dot legend-past"></span> Horário expirado</span>
            </div>

            <div class="user-rooms-list">
                <?php foreach ($salas as $sala): ?>
                    <?php $salaId = (int)$sala['id']; ?>
                    <article class="card user-room-card">
                        <div class="user-room-head">
                            <div>
                                <h2 class="user-room-title"><?= e((string)$sala['nome']) ?></h2>
                                <p class="room-meta">
                                    <span><?= e((string)$sala['localizacao']) ?></span>
                                    <?php if ((string)$sala['descricao'] !== ''): ?>
                                        <span>&middot; <?= e((string)$sala['descricao']) ?></span>
                                    <?php endif; ?>
                                </p>
                            </div>
                            <span class="room-capacity"><?= (int)$sala['capacidade'] ?> lugares</span>
                        </div>

                        <div class="slots-grid">
                            <?php foreach ($horas as $hora): ?>
                                <?php
                                $horaCurta = substr($hora, 0, 5);
                                $horaFim = sprintf('%02d:00', ((int)substr($hora, 0, 2)) + 1);
                                $blocoFuturo = validar_hora_reserva($dataSelecionada, $hora);
                                $donoId = $ocupadas[$salaId][$hora] ?? null;
                                $intervalo = "{$horaCurta}–{$horaFim}";
                                ?>

                                <?php if ($donoId === $utilizadorId): ?>
                                    <a href="/user/requisicoes.php"
                                       class="slot-chip is-mine"
                                       title="A minha reserva (<?= e($intervalo) ?>)">
                                        <span class="slot-icon">&#9733;</span>
                                        <span><?= e($horaCurta) ?></span>
                                    </a>
                                <?php elseif ($donoId !== null): ?>
                                    <span class="slot-chip is-busy"
                                          title="Ocupada (<?= e($intervalo) ?>)">
                                        <span class="slot-icon">&times;</span>
                                        <span><?= e($horaCurta) ?></span>
                                    </span>
                                <?php elseif (!$blocoFuturo): ?>
                                    <span class="slot-chip is-past"
                                          title="Horário expirado (<?= e($intervalo) ?>)">
                                        <span><?= e($horaCurta) ?></span>
                                    </span>
                                <?php else: ?>
                                    <form method="post" action="/user/requisitar.php" class="slot-form">
                                        <?= csrf_campo() ?>
                                        <input type="hidden" name="sala_id" value="<?= $salaId ?>">
                                        <input type="hidden" name="data" value="<?= e($dataSelecionada) ?>">
                                        <input type="hidden" name="hora_inicio" value="<?= e($hora) ?>">
                                        <button type="submit"
                                                class="slot-chip is-free"
                                                title="Livre (<?= e($intervalo) ?>) — Clique para reservar">
                                            <span class="slot-icon">&#10003;</span>
                                            <span><?= e($horaCurta) ?></span>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php
render_footer();

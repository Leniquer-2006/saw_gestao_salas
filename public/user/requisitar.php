<?php

declare(strict_types=1);

require __DIR__ . '/../../includes/inicio.php';
require_once __DIR__ . '/../../includes/layout.php';

// Apenas utentes podem criar reservas.
$utilizadorId = exigir_papel('utente');

$hoje = (new DateTimeImmutable('today'))->format('Y-m-d');
$maxDias = max(1, (int)cfg('reservas.dias_antecedencia_max', 30));
$dataMax = (new DateTimeImmutable('today'))->modify('+' . $maxDias . ' days')->format('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();

    $salaId = (int)($_POST['sala_id'] ?? 0);
    $data = trim((string)($_POST['data'] ?? ''));
    $horaInicio = trim((string)($_POST['hora_inicio'] ?? ''));

    // Normaliza HH:MM para HH:MM:00 se necessário
    if (preg_match('/^\d{2}:\d{2}$/', $horaInicio) === 1) {
        $horaInicio .= ':00';
    }

    $redirectDia = validar_data_reserva($data) ? $data : $hoje;

    if ($salaId <= 0) {
        definir_flash('error', 'Sala inválida.');
        header('Location: /user/salas.php?data=' . urlencode($redirectDia));
        exit;
    }

    if (!validar_data_reserva($data)) {
        definir_flash('error', "Data inválida. Escolha um dia entre {$hoje} e {$dataMax}.");
        header('Location: /user/salas.php');
        exit;
    }

    if (!validar_hora_reserva($data, $horaInicio)) {
        definir_flash('error', 'Horário inválido ou já expirado.');
        header('Location: /user/salas.php?data=' . urlencode($data));
        exit;
    }

    $pdo = db();

    try {
        $pdo->beginTransaction();

        // Garante que a sala existe e está disponível no momento da reserva
        $stmtSala = $pdo->prepare(
            "SELECT id, nome FROM salas WHERE id = ? AND estado = 'disponivel' FOR UPDATE"
        );
        $stmtSala->execute([$salaId]);
        $sala = $stmtSala->fetch();

        if (!$sala) {
            $pdo->rollBack();
            definir_flash('error', 'A sala selecionada não está disponível para reserva.');
            header('Location: /user/salas.php?data=' . urlencode($data));
            exit;
        }

        // O índice UNIQUE (sala_id, data, hora_inicio) impede race conditions atomicamente
        $stmtIns = $pdo->prepare(
            'INSERT INTO requisicoes (utilizador_id, sala_id, data, hora_inicio) VALUES (?, ?, ?, ?)'
        );
        $stmtIns->execute([$utilizadorId, $salaId, $data, $horaInicio]);

        $pdo->commit();

        $horaCurta = substr($horaInicio, 0, 5);
        registar_evento('reserva_criada', $utilizadorId, (string)$salaId, "{$data} {$horaCurta}");
        definir_flash('success', "Reserva confirmada: {$sala['nome']} no dia {$data} às {$horaCurta}.");
        header('Location: /user/requisicoes.php');
        exit;
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $codigoSql = (string)($ex->errorInfo[1] ?? '');
        if ($ex->getCode() === '23000' || $codigoSql === '1062') {
            registar_evento('reserva_conflito', $utilizadorId, (string)$salaId, "{$data} {$horaInicio}");
            definir_flash('error', 'Esta sala já foi reservada para esse dia e horário.');
            header('Location: /user/salas.php?data=' . urlencode($data));
            exit;
        }

        throw $ex;
    }
}

// Pedido GET: mostra formulário manual de requisição
$salas = db()->query(
    "SELECT id, nome, capacidade, localizacao FROM salas WHERE estado = 'disponivel' ORDER BY nome ASC"
)->fetchAll();

$horas = horas_permitidas();

render_header('Requisitar Sala', 'salas');
?>

<section class="page-section">
    <div class="container">
        <div class="page-header">
            <h1 class="section-title">Requisitar <span class="text-accent">Sala</span></h1>
            <p class="section-subtitle">Escolha a sala, a data e o bloco horário de 1 hora que pretende reservar.</p>
        </div>

        <?php render_flash(); ?>

        <?php if (empty($salas)): ?>
            <div class="empty-state">
                <p>Não existem salas disponíveis para reserva neste momento.</p>
            </div>
        <?php else: ?>
            <article class="card booking-card">
                <form method="post" action="/user/requisitar.php" class="form-stack">
                    <?= csrf_campo() ?>

                    <div class="form-group">
                        <label for="sala_id">Sala</label>
                        <select id="sala_id" name="sala_id" class="form-control" required>
                            <option value="">Selecione uma sala...</option>
                            <?php foreach ($salas as $sala): ?>
                                <option value="<?= (int)$sala['id'] ?>">
                                    <?= e((string)$sala['nome']) ?> (<?= (int)$sala['capacidade'] ?> lugares &middot; <?= e((string)$sala['localizacao']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="data">Data</label>
                        <input type="date" id="data" name="data" class="form-control filter-date"
                            value="<?= e($hoje) ?>" min="<?= e($hoje) ?>" max="<?= e($dataMax) ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="hora_inicio">Horário (blocos de 1 hora)</label>
                        <select id="hora_inicio" name="hora_inicio" class="form-control" required>
                            <?php foreach ($horas as $hora): ?>
                                <?php
                                $inicio = substr($hora, 0, 5);
                                $fim = sprintf('%02d:00', ((int)substr($hora, 0, 2)) + 1);
                                ?>
                                <option value="<?= e($hora) ?>"><?= e($inicio) ?> – <?= e($fim) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="hero-actions">
                        <button type="submit" class="btn btn-primary">Confirmar Reserva</button>
                        <a href="/user/salas.php" class="btn btn-outline">Ver Grelha Horária</a>
                    </div>
                </form>
            </article>
        <?php endif; ?>
    </div>
</section>

<?php
render_footer();

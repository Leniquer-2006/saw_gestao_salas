<?php

declare(strict_types=1);

require __DIR__ . '/../../includes/inicio.php';
require_once __DIR__ . '/../../includes/layout.php';

// Reservas são uma área exclusiva de utentes.
$utilizadorId = exigir_papel('utente');
$agora = new DateTimeImmutable('now');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();

    $requisicaoId = (int)($_POST['requisicao_id'] ?? 0);
    if ($requisicaoId <= 0) {
        definir_flash('error', 'Requisição inválida.');
        header('Location: /user/requisicoes.php');
        exit;
    }

    // Proteção IDOR: garante que a requisição pertence ao utilizador autenticado
    $stmt = db()->prepare(
        'SELECT id, sala_id, data, hora_inicio FROM requisicoes WHERE id = ? AND utilizador_id = ? LIMIT 1'
    );
    $stmt->execute([$requisicaoId, $utilizadorId]);
    $req = $stmt->fetch();

    if (!$req) {
        registar_evento('cancelamento_negado', $utilizadorId, (string)$requisicaoId, 'Tentativa de cancelar reserva alheia ou inexistente');
        definir_flash('error', 'Não foi possível cancelar a requisição selecionada.');
        header('Location: /user/requisicoes.php');
        exit;
    }

    $inicioBloco = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', (string)$req['data'] . ' ' . (string)$req['hora_inicio']);
    if ($inicioBloco === false || $inicioBloco <= $agora) {
        definir_flash('error', 'Não é possível cancelar uma reserva que já decorreu ou está a decorrer.');
        header('Location: /user/requisicoes.php');
        exit;
    }

    $del = db()->prepare('DELETE FROM requisicoes WHERE id = ? AND utilizador_id = ?');
    $del->execute([$requisicaoId, $utilizadorId]);

    $horaCurta = substr((string)$req['hora_inicio'], 0, 5);
    registar_evento('reserva_cancelada', $utilizadorId, (string)$requisicaoId, "{$req['data']} {$horaCurta}");
    definir_flash('success', "Reserva de {$req['data']} às {$horaCurta} cancelada com sucesso.");
    header('Location: /user/requisicoes.php');
    exit;
}

$stmtLista = db()->prepare(
    'SELECT r.id, r.data, r.hora_inicio, r.criado_em,
            s.nome AS sala_nome, s.localizacao, s.capacidade
     FROM requisicoes r
     INNER JOIN salas s ON s.id = r.sala_id
     WHERE r.utilizador_id = ?
     ORDER BY r.data DESC, r.hora_inicio DESC'
);
$stmtLista->execute([$utilizadorId]);
$requisicoes = $stmtLista->fetchAll();

render_header('As Minhas Requisições', 'requisicoes');
?>

<section class="page-section">
    <div class="container">
        <div class="page-header page-header-flex">
            <div>
                <h1 class="section-title">As Minhas <span class="text-accent">Requisições</span></h1>
                <p class="section-subtitle">Consulte o histórico das suas reservas e cancele marcações futuras.</p>
            </div>
            <a href="/user/salas.php" class="btn btn-primary">Nova Reserva</a>
        </div>

        <?php render_flash(); ?>

        <?php if (empty($requisicoes)): ?>
            <div class="empty-state">
                <p>Ainda não efetuou nenhuma requisição de sala.</p>
            </div>
        <?php else: ?>
            <div class="schedule-table-wrap">
                <table class="schedule-table data-table">
                    <thead>
                        <tr>
                            <th>Sala</th>
                            <th>Localização</th>
                            <th>Data</th>
                            <th>Horário</th>
                            <th>Estado</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($requisicoes as $req): ?>
                            <?php
                            $horaCurta = substr((string)$req['hora_inicio'], 0, 5);
                            $horaFim = sprintf('%02d:00', ((int)substr((string)$req['hora_inicio'], 0, 2)) + 1);
                            $inicioBloco = DateTimeImmutable::createFromFormat(
                                '!Y-m-d H:i:s',
                                (string)$req['data'] . ' ' . (string)$req['hora_inicio']
                            );
                            $podeCancelar = $inicioBloco !== false && $inicioBloco > $agora;
                            $podeComentar = $inicioBloco !== false && $inicioBloco <= $agora;
                            ?>
                            <tr>
                                <td><strong><?= e((string)$req['sala_nome']) ?></strong></td>
                                <td><?= e((string)$req['localizacao']) ?></td>
                                <td><?= e((string)$req['data']) ?></td>
                                <td><?= e($horaCurta) ?> – <?= e($horaFim) ?></td>
                                <td>
                                    <?php if ($podeCancelar): ?>
                                        <span class="status-pill status-upcoming">Agendada</span>
                                    <?php else: ?>
                                        <span class="status-pill status-done">Concluída</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($podeCancelar): ?>
                                        <form method="post" action="/user/requisicoes.php" class="slot-form">
                                            <?= csrf_campo() ?>
                                            <input type="hidden" name="requisicao_id" value="<?= (int)$req['id'] ?>">
                                            <button type="submit" class="btn btn-danger btn-sm">Cancelar</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($podeComentar): ?>
                                        <a href="/user/comentar.php?requisicao=<?= (int)$req['id'] ?>"
                                           class="btn btn-secondary btn-sm">Comentar / ver comentário</a>
                                    <?php elseif (!$podeCancelar): ?>
                                        <span class="form-hint">—</span>
                                    <?php endif; ?>
                                </td>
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

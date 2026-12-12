<?php

declare(strict_types=1);

require __DIR__ . '/../../includes/inicio.php';
require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/admin_menu.php';
iniciar_sessao();
exigir_papel('admin');

$estados = ['disponivel' => 'Disponível', 'indisponivel' => 'Indisponível', 'brevemente' => 'Brevemente'];

// 1. Filtros: tudo validado no servidor
$lerData = static function (string $s): ?DateTimeImmutable {
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $s);
    return ($d !== false && $d->format('Y-m-d') === $s) ? $d : null;
};

$hoje  = new DateTimeImmutable('today');
$aviso = '';
$de    = $lerData(get_texto('de'));
$ate   = $lerData(get_texto('ate'));
if ($de === null || $ate === null || $de > $ate || $de->diff($ate)->days > 366) {
    if (isset($_GET['de']) || isset($_GET['ate'])) {
        $aviso = 'Período inválido (formato AAAA-MM-DD, até 366 dias); a mostrar os últimos 30 dias e os próximos 30.';
    }
    $de  = $hoje->modify('-30 days');
    $ate = $hoje->modify('+30 days');
}
$deStr  = $de->format('Y-m-d');
$ateStr = $ate->format('Y-m-d');

$listaSalas = db()->query('SELECT id, nome FROM salas ORDER BY nome')->fetchAll();
$idsValidos = array_map(static fn(array $s): int => (int)$s['id'], $listaSalas);
$salaId = (int)get_texto('sala', '0');
if (!in_array($salaId, $idsValidos, true)) {
    $salaId = 0;
}
$estado = get_texto('estado');
if (!array_key_exists($estado, $estados)) {
    $estado = '';
}

// Condições montadas só com texto fixo; os valores vão sempre em parâmetros
$condicoes = [];
$extra     = [];
if ($salaId > 0) {
    $condicoes[] = 's.id = ?';
    $extra[]     = $salaId;
}
if ($estado !== '') {
    $condicoes[] = 's.estado = ?';
    $extra[]     = $estado;
}
$filtroWhere = $condicoes ? ' WHERE ' . implode(' AND ', $condicoes) : '';
$filtroAnd   = $condicoes ? ' AND ' . implode(' AND ', $condicoes) : '';

// 2. Capacidade do período: horas por dia x dias úteis
$horasPorDia = count(horas_permitidas());
$diasUteis   = 0;
for ($d = $de; $d <= $ate; $d = $d->modify('+1 day')) {
    if ((int)$d->format('N') <= 5) {
        $diasUteis++;
    }
}
$capacidadeHoras = $horasPorDia * $diasUteis;

// 3. Consultas (blocos não críticos: se falharem, a página continua)
$linhas = executar_seguro(static function () use ($filtroWhere, $deStr, $ateStr, $extra): array {
    $st = db()->prepare(
        'SELECT s.id, s.nome, s.estado, s.capacidade,
                COUNT(r.id) AS reservas, COUNT(DISTINCT r.utilizador_id) AS utilizadores
         FROM salas s
         LEFT JOIN requisicoes r ON r.sala_id = s.id AND r.data BETWEEN ? AND ?'
            . $filtroWhere .
            ' GROUP BY s.id, s.nome, s.estado, s.capacidade
          ORDER BY reservas DESC, s.nome'
    );
    $st->execute(array_merge([$deStr, $ateStr], $extra));
    return $st->fetchAll();
}, null, 'utilizacao_salas');

$picos = executar_seguro(static function () use ($filtroAnd, $deStr, $ateStr, $extra): array {
    $st = db()->prepare(
        'SELECT HOUR(r.hora_inicio) AS hora, COUNT(*) AS n
         FROM requisicoes r JOIN salas s ON s.id = r.sala_id
         WHERE r.data BETWEEN ? AND ?'
            . $filtroAnd .
            ' GROUP BY HOUR(r.hora_inicio) ORDER BY n DESC, hora LIMIT 5'
    );
    $st->execute(array_merge([$deStr, $ateStr], $extra));
    return $st->fetchAll();
}, null, 'utilizacao_picos');

$totalReservas = 0;
foreach ($linhas ?? [] as $l) {
    $totalReservas += (int)$l['reservas'];
}

render_header('Utilização', 'admin');
?>
<section class="page-section">
    <div class="container">
        <article class="card">
            <h1 class="card-title">Utilização das <span class="text-accent">Salas</span></h1>

            <?php render_flash(); ?>
            <?php render_admin_menu('utilizacao'); ?>

            <?php if ($aviso !== ''): ?>
                <div class="alert alert-error" role="alert"><?= e($aviso) ?></div>
            <?php endif; ?>

            <form method="get" class="form-stack">
                <div class="form-group">
                    <label for="de">De</label>
                    <input type="date" id="de" name="de" class="form-control" value="<?= e($deStr) ?>">
                </div>
                <div class="form-group">
                    <label for="ate">Até</label>
                    <input type="date" id="ate" name="ate" class="form-control" value="<?= e($ateStr) ?>">
                </div>
                <div class="form-group">
                    <label for="sala">Sala</label>
                    <select id="sala" name="sala" class="form-control">
                        <option value="0">(todas)</option>
                        <?php foreach ($listaSalas as $s): ?>
                            <option value="<?= (int)$s['id'] ?>" <?= $salaId === (int)$s['id'] ? ' selected' : '' ?>><?= e((string)$s['nome']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="estado">Estado</label>
                    <select id="estado" name="estado" class="form-control">
                        <option value="">(todos)</option>
                        <?php foreach ($estados as $valor => $rotulo): ?>
                            <option value="<?= e($valor) ?>" <?= $estado === $valor ? ' selected' : '' ?>><?= e($rotulo) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary">Filtrar</button>
                <a href="/admin/utilizacao.php" class="text-accent">Limpar</a>
            </form>

            <p>Período: <?= e($deStr) ?> a <?= e($ateStr) ?> (<?= $diasUteis ?> dias úteis).
                Total de requisições: <strong><?= $totalReservas ?></strong>.</p>

            <?php if ($linhas === null): ?>
                <div class="alert alert-error" role="alert">
                    Não foi possível calcular as estatísticas agora. O erro foi registado.
                </div>
            <?php else: ?>
                <table class="table">
                    <tr>
                        <th>Sala</th>
                        <th>Estado</th>
                        <th>Capacidade</th>
                        <th>Requisições</th>
                        <th>Utilizadores</th>
                        <th>Ocupação</th>
                    </tr>
                    <?php foreach ($linhas as $l): ?>
                        <?php
                        $taxa = $capacidadeHoras > 0 ? round((int)$l['reservas'] / $capacidadeHoras * 100, 1) : 0.0;
                        ?>
                        <tr>
                            <td><?= e((string)$l['nome']) ?></td>
                            <td><?= e($estados[$l['estado']] ?? (string)$l['estado']) ?></td>
                            <td><?= (int)$l['capacidade'] ?> lug.</td>
                            <td><?= (int)$l['reservas'] ?></td>
                            <td><?= (int)$l['utilizadores'] ?></td>
                            <td><?= e(number_format($taxa, 1, ',', '')) ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                </table>
                <p><small>Ocupação = requisições ÷ (<?= $horasPorDia ?> horas por dia × <?= $diasUteis ?> dias úteis).
                        Cada requisição ocupa um bloco de 1 hora.</small></p>
            <?php endif; ?>

            <h2>Horas mais procuradas</h2>
            <?php if ($picos === null): ?>
                <div class="alert alert-error" role="alert">Não foi possível calcular as horas de pico.</div>
            <?php elseif (!$picos): ?>
                <p>Sem requisições neste período.</p>
            <?php else: ?>
                <table class="table">
                    <tr>
                        <th>Hora</th>
                        <th>Requisições</th>
                    </tr>
                    <?php foreach ($picos as $p): ?>
                        <tr>
                            <td><?= e(sprintf('%02d:00', (int)$p['hora'])) ?></td>
                            <td><?= (int)$p['n'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            <?php endif; ?>
        </article>
    </div>
</section>
<?php
render_footer();

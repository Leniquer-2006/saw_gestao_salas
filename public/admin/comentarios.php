<?php

declare(strict_types=1);

require __DIR__ . '/../../includes/inicio.php';
require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/admin_menu.php';
require_once __DIR__ . '/../../includes/comentarios.php';
iniciar_sessao();
$adminId = exigir_papel('admin');

// Responder e mudar o estado
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();
    $id       = (int)post_texto('id');
    $estadoN  = post_texto('estado');
    $resposta = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', post_texto('resposta')) ?? '');

    $st = db()->prepare('SELECT id FROM comentarios WHERE id = ?');
    $st->execute([$id]);

    if ($st->fetchColumn() === false) {
        definir_flash('error', 'Comentário inválido.');
    } elseif (!array_key_exists($estadoN, ESTADOS_COMENTARIO)) {
        definir_flash('error', 'Estado inválido.');
    } elseif (mb_strlen($resposta) > 1000) {
        definir_flash('error', 'A resposta pode ter no máximo 1000 caracteres.');
    } elseif ($estadoN === 'resolvido' && mb_strlen($resposta) < 5) {
        definir_flash('error', 'Para marcar como resolvido, escreva uma resposta ao utente.');
    } else {
        db()->prepare(
            'UPDATE comentarios
             SET estado = ?, resposta_admin = ?, respondido_por = ?, atualizado_em = NOW()
             WHERE id = ?'
        )->execute([$estadoN, $resposta === '' ? null : $resposta, $adminId, $id]);
        registar_evento('comentario_atualizado', $adminId, null, 'id=' . $id . ' estado=' . $estadoN);
        definir_flash('success', 'Comentário atualizado.');
    }
    header('Location: /admin/comentarios.php');
    exit;
}

// Filtros validados no servidor (listas brancas)
$estadoF = get_texto('estado');
if (!array_key_exists($estadoF, ESTADOS_COMENTARIO)) {
    $estadoF = '';
}
$tipoF = get_texto('tipo');
if (!array_key_exists($tipoF, TIPOS_COMENTARIO)) {
    $tipoF = '';
}
$listaSalas = db()->query('SELECT id, nome FROM salas ORDER BY nome')->fetchAll();
$idsValidos = array_map(static fn(array $s): int => (int)$s['id'], $listaSalas);
$salaF = (int)get_texto('sala', '0');
if (!in_array($salaF, $idsValidos, true)) {
    $salaF = 0;
}

$condicoes = [];
$params    = [];
if ($estadoF !== '') {
    $condicoes[] = 'c.estado = ?';
    $params[] = $estadoF;
}
if ($tipoF !== '') {
    $condicoes[] = 'c.tipo = ?';
    $params[] = $tipoF;
}
if ($salaF > 0) {
    $condicoes[] = 'c.sala_id = ?';
    $params[] = $salaF;
}
$where = $condicoes ? ' WHERE ' . implode(' AND ', $condicoes) : '';

$comentarios = executar_seguro(static function () use ($where, $params): array {
    $st = db()->prepare(
        'SELECT c.id, c.tipo, c.nota, c.texto, c.estado, c.resposta_admin, c.criado_em,
                c.sala_id, s.nome AS sala_nome, u.nome AS utilizador_nome, r.data, r.hora_inicio
         FROM comentarios c
         JOIN salas s ON s.id = c.sala_id
         JOIN utilizadores u ON u.id = c.utilizador_id
         JOIN requisicoes r ON r.id = c.requisicao_id'
            . $where .
            " ORDER BY FIELD(c.estado, 'aberto', 'em_analise', 'resolvido'), c.id DESC LIMIT 100"
    );
    $st->execute($params);
    return $st->fetchAll();
}, null, 'admin_comentarios');

render_header('Comentários', 'admin');
?>
<section class="page-section">
    <div class="container">
        <article class="card">
            <h1 class="card-title"><span class="text-accent">Comentários</span></h1>

            <?php render_flash(); ?>
            <?php render_admin_menu('comentarios'); ?>

            <form method="get" class="form-stack">
                <div class="form-group">
                    <label for="estado">Estado</label>
                    <select id="estado" name="estado" class="form-control">
                        <option value="">(todos)</option>
                        <?php foreach (ESTADOS_COMENTARIO as $v => $r): ?>
                            <option value="<?= e($v) ?>" <?= $estadoF === $v ? ' selected' : '' ?>><?= e($r) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="tipo">Tipo</label>
                    <select id="tipo" name="tipo" class="form-control">
                        <option value="">(todos)</option>
                        <?php foreach (TIPOS_COMENTARIO as $v => $r): ?>
                            <option value="<?= e($v) ?>" <?= $tipoF === $v ? ' selected' : '' ?>><?= e($r) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="sala">Sala</label>
                    <select id="sala" name="sala" class="form-control">
                        <option value="0">(todas)</option>
                        <?php foreach ($listaSalas as $s): ?>
                            <option value="<?= (int)$s['id'] ?>" <?= $salaF === (int)$s['id'] ? ' selected' : '' ?>><?= e((string)$s['nome']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary">Filtrar</button>
                <a href="/admin/comentarios.php" class="text-accent">Limpar</a>
            </form>

            <?php if ($comentarios === null): ?>
                <div class="alert alert-error" role="alert">
                    Não foi possível carregar os comentários agora. O erro foi registado.
                </div>
            <?php elseif (!$comentarios): ?>
                <p>Não há comentários para estes filtros.</p>
            <?php else: ?>
                <?php foreach ($comentarios as $c): ?>
                    <div class="card">
                        <p><strong><?= e((string)$c['sala_nome']) ?></strong>
                            · <?= e((string)$c['utilizador_nome']) ?>
                            · requisição de <?= e((string)$c['data']) ?> às <?= e(substr((string)$c['hora_inicio'], 0, 5)) ?></p>
                        <p><?= e(TIPOS_COMENTARIO[$c['tipo']] ?? (string)$c['tipo']) ?>
                            <?php if ($c['nota'] !== null): ?>· Nota <?= (int)$c['nota'] ?>/5<?php endif; ?>
                            · Estado: <strong><?= e(ESTADOS_COMENTARIO[$c['estado']] ?? (string)$c['estado']) ?></strong>
                            · <?= e((string)$c['criado_em']) ?></p>
                        <p><?= nl2br(e((string)$c['texto'])) ?></p>

                        <?php if ($c['tipo'] === 'avaria'): ?>
                            <p><a href="/admin/salas.php?editar=<?= (int)$c['sala_id'] ?>" class="text-accent">
                                    Abrir a sala (para a marcar como indisponível, se for preciso)</a></p>
                        <?php endif; ?>

                        <form method="post" class="form-stack">
                            <?= csrf_campo() ?>
                            <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                            <div class="form-group">
                                <label for="estado-<?= (int)$c['id'] ?>">Estado</label>
                                <select id="estado-<?= (int)$c['id'] ?>" name="estado" class="form-control">
                                    <?php foreach (ESTADOS_COMENTARIO as $v => $r): ?>
                                        <option value="<?= e($v) ?>" <?= $c['estado'] === $v ? ' selected' : '' ?>><?= e($r) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="resposta-<?= (int)$c['id'] ?>">Resposta ao utente</label>
                                <textarea id="resposta-<?= (int)$c['id'] ?>" name="resposta" class="form-control"
                                    rows="3" maxlength="1000"><?= e((string)($c['resposta_admin'] ?? '')) ?></textarea>
                            </div>
                            <button type="submit" class="btn btn-primary btn-sm">Guardar</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </article>
    </div>
</section>
<?php
render_footer();

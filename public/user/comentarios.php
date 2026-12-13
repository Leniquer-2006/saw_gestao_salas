<?php

declare(strict_types=1);

require __DIR__ . '/../../includes/inicio.php';
require_once __DIR__ . '/../../includes/layout.php';
iniciar_sessao();
$uid = exigir_autenticacao();

// Só os comentários do próprio utilizador (o ID vem da sessão)
$st = db()->prepare(
    'SELECT c.id, c.tipo, c.nota, c.texto, c.estado, c.resposta_admin, c.criado_em,
            s.nome AS sala_nome, r.data, r.hora_inicio
     FROM comentarios c
     JOIN salas s ON s.id = c.sala_id
     JOIN requisicoes r ON r.id = c.requisicao_id
     WHERE c.utilizador_id = ?
     ORDER BY c.id DESC LIMIT 100'
);
$st->execute([$uid]);
$comentarios = $st->fetchAll();

render_header('Os meus comentários', 'requisicoes');
?>
<section class="page-section">
    <div class="container">
        <article class="card">
            <h1 class="card-title">Os meus <span class="text-accent">Comentários</span></h1>

            <?php render_flash(); ?>

            <?php if (!$comentarios): ?>
                <p>Ainda não fez nenhum comentário. Pode comentar uma sala depois de a usar, em
                    <a href="/user/requisicoes.php" class="text-accent">As minhas requisições</a>.
                </p>
            <?php else: ?>
                <?php foreach ($comentarios as $c): ?>
                    <div class="card">
                        <p><strong><?= e((string)$c['sala_nome']) ?></strong>
                            · <?= e((string)$c['data']) ?> às <?= e(substr((string)$c['hora_inicio'], 0, 5)) ?></p>
                        <p><?= e(TIPOS_COMENTARIO[$c['tipo']] ?? (string)$c['tipo']) ?>
                            <?php if ($c['nota'] !== null): ?>· Nota <?= (int)$c['nota'] ?>/5<?php endif; ?>
                            · Estado: <strong><?= e(ESTADOS_COMENTARIO[$c['estado']] ?? (string)$c['estado']) ?></strong></p>
                        <p><?= nl2br(e((string)$c['texto'])) ?></p>
                        <?php if ($c['resposta_admin'] !== null): ?>
                            <div class="alert alert-success" role="status">
                                <strong>Resposta da administração:</strong><br>
                                <?= nl2br(e((string)$c['resposta_admin'])) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </article>
    </div>
</section>
<?php
render_footer();

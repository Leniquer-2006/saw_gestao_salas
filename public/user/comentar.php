<?php

declare(strict_types=1);

require __DIR__ . '/../../includes/inicio.php';
require_once __DIR__ . '/../../includes/layout.php';
iniciar_sessao();
$uid = exigir_autenticacao();          // o ID do utilizador vem SEMPRE da sessão

$reqId = (int)($_SERVER['REQUEST_METHOD'] === 'POST' ? post_texto('requisicao_id') : get_texto('requisicao'));
$req   = $reqId > 0 ? requisicao_do_utente($reqId, $uid) : null;
if ($req === null) {
    // Não existe ou é de outro utente: a resposta é a mesma (404), e fica registada
    registar_evento('comentario_nao_permitido', $uid, null, 'requisicao id=' . $reqId);
    mostrar_erro(404);
}

$jaComentada = $req['comentario_id'] !== null;
$jaComecou   = (int)$req['ja_comecou'] === 1;

$existente = null;
if ($jaComentada) {
    $st = db()->prepare(
        'SELECT tipo, nota, texto, estado, resposta_admin, criado_em
         FROM comentarios WHERE id = ? AND utilizador_id = ?'
    );
    $st->execute([(int)$req['comentario_id'], $uid]);
    $existente = $st->fetch() ?: null;
}

$erros = [];
$f = ['tipo' => 'avaliacao', 'nota' => '', 'texto' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$jaComentada) {
    exigir_csrf();

    $f['tipo']  = post_texto('tipo');
    $f['nota']  = trim(post_texto('nota'));
    // Remove caracteres de controlo (mantém as quebras de linha)
    $f['texto'] = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', post_texto('texto')) ?? '');

    if (!array_key_exists($f['tipo'], TIPOS_COMENTARIO)) {
        $erros[] = 'Tipo inválido.';
    }
    $nota = null;
    if ($f['nota'] !== '') {
        $n = filter_var($f['nota'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
        if ($n === false) {
            $erros[] = 'A nota deve ser um número de 1 a 5.';
        } else {
            $nota = $n;
        }
    }
    $tamanho = mb_strlen($f['texto']);
    if ($tamanho < 5 || $tamanho > 1000) {
        $erros[] = 'O comentário deve ter entre 5 e 1000 caracteres.';
    }

    if (!$erros) {
        $resultado = criar_comentario($uid, $reqId, $f['tipo'], $nota, $f['texto']);
        if ($resultado === 'ok') {
            definir_flash('success', 'Comentário enviado. Obrigado!');
            header('Location: /user/comentarios.php');
            exit;
        }
        $erros[] = match ($resultado) {
            'ainda_nao' => 'Só pode comentar depois de a requisição ter começado.',
            'ja_existe' => 'Esta requisição já tem um comentário.',
            'limite'    => 'Atingiu o limite de comentários por hora. Tente mais tarde.',
            default     => 'Não foi possível guardar o comentário.',
        };
    }
}

render_header('Comentar', 'requisicoes');
?>
<section class="page-section">
    <div class="container">
        <article class="card">
            <h1 class="card-title">Comentar <span class="text-accent">Sala</span></h1>

            <?php render_flash(); ?>

            <p><strong><?= e((string)$req['sala_nome']) ?></strong> (<?= e((string)$req['localizacao']) ?>)<br>
                Requisição de <?= e((string)$req['data']) ?> às <?= e(substr((string)$req['hora_inicio'], 0, 5)) ?></p>

            <?php if ($jaComentada && $existente !== null): ?>
                <h2>O seu comentário</h2>
                <p><strong><?= e(TIPOS_COMENTARIO[$existente['tipo']] ?? (string)$existente['tipo']) ?></strong>
                    <?php if ($existente['nota'] !== null): ?>· Nota <?= (int)$existente['nota'] ?>/5<?php endif; ?>
                    · <?= e((string)$existente['criado_em']) ?></p>
                <p><?= nl2br(e((string)$existente['texto'])) ?></p>
                <p>Estado: <strong><?= e(ESTADOS_COMENTARIO[$existente['estado']] ?? (string)$existente['estado']) ?></strong></p>
                <?php if ($existente['resposta_admin'] !== null): ?>
                    <div class="alert alert-success" role="status">
                        <strong>Resposta da administração:</strong><br>
                        <?= nl2br(e((string)$existente['resposta_admin'])) ?>
                    </div>
                <?php endif; ?>
                <p><a href="/user/comentarios.php" class="text-accent">Ver todos os meus comentários</a></p>

            <?php elseif (!$jaComecou): ?>
                <div class="alert alert-error" role="alert">
                    Só pode comentar depois de a requisição ter começado.
                </div>
                <p><a href="/user/requisicoes.php" class="text-accent">Voltar às requisições</a></p>

            <?php else: ?>
                <?php if ($erros): ?>
                    <div class="alert alert-error" role="alert">
                        <ul><?php foreach ($erros as $m): ?><li><?= e($m) ?></li><?php endforeach; ?></ul>
                    </div>
                <?php endif; ?>

                <form method="post" class="form-stack">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="requisicao_id" value="<?= (int)$req['id'] ?>">

                    <div class="form-group">
                        <label for="tipo">Tipo</label>
                        <select id="tipo" name="tipo" class="form-control">
                            <?php foreach (TIPOS_COMENTARIO as $valor => $rotulo): ?>
                                <option value="<?= e($valor) ?>" <?= $f['tipo'] === $valor ? ' selected' : '' ?>><?= e($rotulo) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="nota">Nota (opcional)</label>
                        <select id="nota" name="nota" class="form-control">
                            <option value="">Sem nota</option>
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <option value="<?= $i ?>" <?= $f['nota'] === (string)$i ? ' selected' : '' ?>><?= $i ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="texto">O que achou? Há algum material avariado?</label>
                        <textarea id="texto" name="texto" class="form-control" rows="5"
                            minlength="5" maxlength="1000" required><?= e($f['texto']) ?></textarea>
                    </div>

                    <button type="submit" class="btn btn-primary">Enviar comentário</button>
                </form>
            <?php endif; ?>
        </article>
    </div>
</section>
<?php
render_footer();

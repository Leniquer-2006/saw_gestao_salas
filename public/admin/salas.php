<?php

declare(strict_types=1);

require __DIR__ . '/../../includes/inicio.php';
require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/admin_menu.php';
iniciar_sessao();
$adminId = exigir_papel('admin');

$estados = ['disponivel' => 'Disponível', 'indisponivel' => 'Indisponível', 'brevemente' => 'Brevemente'];
$erros = [];
$f = ['id' => 0, 'nome' => '', 'capacidade' => '', 'localizacao' => '', 'descricao' => '', 'estado' => 'disponivel'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();
    $acao = post_texto('acao');
    $id   = (int)post_texto('id');

    if ($acao === 'apagar') {
        if (post_texto('confirmo') !== '1') {
            definir_flash('error', 'Marque a caixa de confirmação para apagar.');
        } else {
            $st = db()->prepare('SELECT COUNT(*) FROM requisicoes WHERE sala_id = ? AND data >= CURDATE()');
            $st->execute([$id]);
            if ((int)$st->fetchColumn() > 0) {
                definir_flash('error', 'A sala tem requisições futuras. Marque-a como indisponível em vez de a apagar.');
            } else {
                db()->prepare('DELETE FROM salas WHERE id = ?')->execute([$id]);
                registar_evento('sala_apagada', $adminId, null, 'sala id=' . $id);
                definir_flash('success', 'Sala apagada.');
            }
        }
        header('Location: /admin/salas.php');
        exit;
    }

    if ($acao === 'criar' || $acao === 'atualizar') {
        $f = [
            'id'          => $id,
            'nome'        => trim(post_texto('nome')),
            'capacidade'  => trim(post_texto('capacidade')),
            'localizacao' => trim(post_texto('localizacao')),
            'descricao'   => trim(post_texto('descricao')),
            'estado'      => post_texto('estado'),
        ];

        if (!validar_texto($f['nome'], 2, 100)) {
            $erros[] = 'O nome deve ter entre 2 e 100 caracteres.';
        }
        $cap = filter_var($f['capacidade'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
        if ($cap === false) {
            $erros[] = 'A capacidade deve ser um número entre 1 e 1000.';
        }
        if (!validar_texto($f['localizacao'], 2, 100)) {
            $erros[] = 'A localização deve ter entre 2 e 100 caracteres.';
        }
        if (mb_strlen($f['descricao']) > 255) {
            $erros[] = 'A descrição pode ter no máximo 255 caracteres.';
        }
        if (!array_key_exists($f['estado'], $estados)) {
            $erros[] = 'Estado inválido.';
        }
        if ($acao === 'atualizar' && $id <= 0) {
            $erros[] = 'Sala inválida.';
        }

        if (!$erros) {
            try {
                if ($acao === 'criar') {
                    db()->prepare(
                        'INSERT INTO salas (nome, capacidade, localizacao, descricao, estado) VALUES (?, ?, ?, ?, ?)'
                    )->execute([$f['nome'], $cap, $f['localizacao'], $f['descricao'], $f['estado']]);
                    registar_evento('sala_criada', $adminId, null, $f['nome']);
                    definir_flash('success', 'Sala criada.');
                } else {
                    db()->prepare(
                        'UPDATE salas SET nome = ?, capacidade = ?, localizacao = ?, descricao = ?, estado = ? WHERE id = ?'
                    )->execute([$f['nome'], $cap, $f['localizacao'], $f['descricao'], $f['estado'], $id]);
                    registar_evento('sala_atualizada', $adminId, null, 'sala id=' . $id . ' estado=' . $f['estado']);
                    definir_flash('success', 'Sala atualizada.');
                }
                header('Location: /admin/salas.php');
                exit;
            } catch (PDOException $ex) {
                if ($ex->getCode() !== '23000') {      // 23000 = nome repetido (UNIQUE)
                    throw $ex;
                }
                $erros[] = 'Já existe uma sala com esse nome.';
            }
        }
    }
} elseif (isset($_GET['editar'])) {
    $st = db()->prepare('SELECT id, nome, capacidade, localizacao, descricao, estado FROM salas WHERE id = ?');
    $st->execute([(int)$_GET['editar']]);
    $r = $st->fetch();
    if ($r !== false) {
        $f = $r;
    }
}

$salas = db()->query(
    'SELECT s.id, s.nome, s.capacidade, s.localizacao, s.estado,
            (SELECT COUNT(*) FROM requisicoes r WHERE r.sala_id = s.id AND r.data >= CURDATE()) AS futuras
     FROM salas s ORDER BY s.nome'
)->fetchAll();

$editar = (int)$f['id'] > 0;
render_header('Salas', 'admin');
?>
<section class="page-section">
    <div class="container">
        <div class="page-header">
            <h1 class="section-title">Gestão de <span class="text-accent">Salas</span></h1>
            <p class="section-subtitle">Crie, edite ou altere a disponibilidade das salas da instituição.</p>
        </div>

        <?php render_flash(); ?>
        <?php render_admin_menu('salas'); ?>

        <?php if ($erros): ?>
            <div class="alert alert-error" role="alert">
                <ul class="error-list"><?php foreach ($erros as $m): ?><li><?= e($m) ?></li><?php endforeach; ?></ul>
            </div>
        <?php endif; ?>

        <div class="admin-split">
            <article class="card admin-form-card">
                <h2 class="card-title"><?= $editar ? 'Editar Sala' : 'Nova Sala' ?></h2>
                <form method="post" class="form-stack">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="acao" value="<?= $editar ? 'atualizar' : 'criar' ?>">
                    <input type="hidden" name="id" value="<?= (int)$f['id'] ?>">

                    <div class="form-group">
                        <label for="nome">Nome</label>
                        <input type="text" id="nome" name="nome" class="form-control"
                            value="<?= e((string)$f['nome']) ?>" required maxlength="100" placeholder="Ex.: Sala B102">
                    </div>
                    <div class="form-group">
                        <label for="capacidade">Capacidade</label>
                        <input type="number" id="capacidade" name="capacidade" class="form-control"
                            value="<?= e((string)$f['capacidade']) ?>" required min="1" max="1000" placeholder="Ex.: 30">
                    </div>
                    <div class="form-group">
                        <label for="localizacao">Localização</label>
                        <input type="text" id="localizacao" name="localizacao" class="form-control"
                            value="<?= e((string)$f['localizacao']) ?>" required maxlength="100" placeholder="Ex.: Edifício B, Piso 1">
                    </div>
                    <div class="form-group">
                        <label for="descricao">Descrição</label>
                        <input type="text" id="descricao" name="descricao" class="form-control"
                            value="<?= e((string)$f['descricao']) ?>" maxlength="255" placeholder="Projetor, quadro interativo...">
                    </div>
                    <div class="form-group">
                        <label for="estado">Estado</label>
                        <select id="estado" name="estado" class="form-control">
                            <?php foreach ($estados as $valor => $rotulo): ?>
                                <option value="<?= e($valor) ?>" <?= $f['estado'] === $valor ? ' selected' : '' ?>><?= e($rotulo) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="hero-actions">
                        <button type="submit" class="btn btn-primary"><?= $editar ? 'Guardar Alterações' : 'Criar Sala' ?></button>
                        <?php if ($editar): ?>
                            <a href="/admin/salas.php" class="btn btn-outline">Cancelar</a>
                        <?php endif; ?>
                    </div>
                </form>
            </article>

            <article class="card">
                <h2 class="card-title">Salas Registadas (<?= count($salas) ?>)</h2>
                <?php if (empty($salas)): ?>
                    <div class="empty-state">
                        <p>Ainda não existem salas registadas. Use o formulário ao lado para criar a primeira.</p>
                    </div>
                <?php else: ?>
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Sala</th>
                                <th>Lotação</th>
                                <th>Estado</th>
                                <th>Reservas</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($salas as $s): ?>
                                <?php
                                $estadoKey = (string)$s['estado'];
                                $estadoClass = match ($estadoKey) {
                                    'disponivel'   => 'status-disponivel',
                                    'indisponivel' => 'status-indisponivel',
                                    default        => 'status-brevemente',
                                };
                                ?>
                                <tr>
                                    <td>
                                        <strong><?= e((string)$s['nome']) ?></strong>
                                        <div class="th-room-meta"><?= e((string)$s['localizacao']) ?></div>
                                    </td>
                                    <td><?= (int)$s['capacidade'] ?> lug.</td>
                                    <td>
                                        <span class="status-pill <?= $estadoClass ?>">
                                            <?= e($estados[$estadoKey] ?? $estadoKey) ?>
                                        </span>
                                    </td>
                                    <td><?= (int)$s['futuras'] ?></td>
                                    <td>
                                        <div class="room-actions">
                                            <a href="/admin/salas.php?editar=<?= (int)$s['id'] ?>" class="btn btn-secondary btn-sm">Editar</a>
                                            <form method="post" class="slot-form">
                                                <?= csrf_campo() ?>
                                                <input type="hidden" name="acao" value="apagar">
                                                <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                                                <label><input type="checkbox" name="confirmo" value="1" required> confirmo</label>
                                                <button type="submit" class="btn btn-danger btn-sm">Apagar</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </article>
        </div>
    </div>
</section>
<?php
render_footer();

<?php

declare(strict_types=1);

require __DIR__ . '/../includes/inicio.php';
require_once __DIR__ . '/../includes/layout.php';
iniciar_sessao();

if (($ja = utilizador_atual()) !== null) {
    header('Location: ' . destino_apos_login($ja));
    exit;
}

// Sem desafio pendente (ou expirado) não há nada para verificar
$pendente = desafio_2fa_pendente();
if ($pendente === null) {
    definir_flash('error', 'A verificação expirou. Inicie sessão novamente.');
    header('Location: /login.php');
    exit;
}
$uid = (int)$pendente['uid'];

$st = db()->prepare('SELECT id, nome, email, papel, ativo, dois_fatores FROM utilizadores WHERE id = ?');
$st->execute([$uid]);
$u = $st->fetch();
if ($u === false || (int)$u['ativo'] !== 1) {
    cancelar_desafio_2fa();
    header('Location: /login.php');
    exit;
}

$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();
    $acao = post_texto('acao');

    if ($acao === 'cancelar') {
        cancelar_desafio_2fa();
        header('Location: /login.php');
        exit;
    }

    if ($acao === 'reenviar') {
        if (enviar_codigo_2fa($uid, (string)$u['nome'], (string)$u['email'])) {
            definir_flash('success', 'Enviámos um código novo.');
        } else {
            definir_flash('error', 'Aguarde alguns segundos antes de pedir outro código.');
        }
        header('Location: /verificar_2fa.php');
        exit;
    }

    $codigo    = preg_replace('/\s+/', '', post_texto('codigo')) ?? '';
    $resultado = verificar_codigo_2fa($uid, $codigo);

    if ($resultado === 'ok') {
        $lembrar = (bool)($pendente['lembrar'] ?? false);
        cancelar_desafio_2fa();
        abrir_sessao_utilizador($uid);                  // só agora há sessão autenticada
        if ($lembrar && $u['papel'] !== 'admin' && (int)$u['dois_fatores'] !== 1) {
            remember_emitir($uid);
        }
        registar_evento('login_ok', $uid, (string)$u['email'], 'com 2FA');
        header('Location: ' . destino_apos_login(['papel' => $u['papel']]));
        exit;
    }

    if ($resultado === 'invalido' || $resultado === 'esgotado') {
        registar_evento('2fa_falhado', $uid, (string)$u['email'], 'código incorreto');
    }

    if ($resultado === 'invalido') {
        $erro = 'Código incorreto.';
    } elseif ($resultado === 'expirado') {
        $erro = 'O código expirou. Peça um código novo.';
    } else {                                           // esgotado ou bloqueado
        if ($resultado === 'bloqueado') {
            registar_evento('2fa_bloqueado', $uid, (string)$u['email'], 'demasiadas falhas de código');
        }
        cancelar_desafio_2fa();
        definir_flash('error', 'Demasiadas tentativas incorretas. Inicie sessão novamente.');
        header('Location: /login.php');
        exit;
    }
}

render_header('Verificação', 'login');
?>
<section class="page-section">
    <div class="container auth-wrap">
        <article class="card auth-card">
            <h1 class="card-title">Verificação em <span class="text-accent">2 passos</span></h1>

            <?php render_flash(); ?>

            <?php if ($erro !== ''): ?>
                <div class="alert alert-error" role="alert"><?= e($erro) ?></div>
            <?php endif; ?>

            <p>Enviámos um código de 6 dígitos para <strong><?= e(mascarar_email((string)$u['email'])) ?></strong>.
                Vale <?= (int)cfg('2fa.validade_min', 10) ?> minutos.</p>

            <form method="post" class="form-stack" autocomplete="off">
                <?= csrf_campo() ?>
                <div class="form-group">
                    <label for="codigo">Código</label>
                    <input type="text" id="codigo" name="codigo" class="form-control"
                        inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7"
                        autocomplete="one-time-code" required autofocus>
                </div>
                <button type="submit" class="btn btn-primary">Verificar</button>
            </form>

            <form method="post" class="form-stack">
                <?= csrf_campo() ?>
                <input type="hidden" name="acao" value="reenviar">
                <button type="submit" class="btn btn-secondary">Enviar um código novo</button>
            </form>

            <form method="post">
                <?= csrf_campo() ?>
                <input type="hidden" name="acao" value="cancelar">
                <button type="submit" class="btn btn-secondary">Cancelar</button>
            </form>
        </article>
    </div>
</section>
<?php
render_footer();

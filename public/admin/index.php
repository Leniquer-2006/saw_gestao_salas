<?php

declare(strict_types=1);

require __DIR__ . '/../../includes/inicio.php';
require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/admin_menu.php';
iniciar_sessao();
$adminId = exigir_papel('admin');      // sem sessão: login; utente: 403 e registo nos logs

$st = db()->prepare('SELECT nome, email, papel, criado_em FROM utilizadores WHERE id = ?');
$st->execute([$adminId]);
$admin = $st->fetch();

$total = static fn(string $sql): ?int => executar_seguro(
    static fn(): int => (int)db()->query($sql)->fetchColumn(),
    null,
    'admin_resumo'
);
$nUtilizadores = $total('SELECT COUNT(*) FROM utilizadores');
$nBloqueados   = $total('SELECT COUNT(*) FROM utilizadores WHERE ativo = 0');
$nSalas        = $total('SELECT COUNT(*) FROM salas');
$nReservas     = $total('SELECT COUNT(*) FROM requisicoes WHERE data >= CURDATE()');
$nFalhas       = $total("SELECT COUNT(*) FROM logs WHERE evento = 'login_falhado' AND criado_em > DATE_SUB(NOW(), INTERVAL 24 HOUR)");

render_header('Administração', 'admin');
?>
<section class="page-section">
    <div class="container">
        <article class="card">
            <h1 class="card-title">Perfil do <span class="text-accent">Administrador</span></h1>

            <?php render_flash(); ?>
            <?php render_admin_menu('perfil'); ?>

            <table class="table">
                <tr>
                    <th>Nome</th>
                    <td><?= e((string)$admin['nome']) ?></td>
                </tr>
                <tr>
                    <th>Email</th>
                    <td><?= e((string)$admin['email']) ?></td>
                </tr>
                <tr>
                    <th>Tipo de conta</th>
                    <td><?= e((string)$admin['papel']) ?></td>
                </tr>
                <tr>
                    <th>Registado em</th>
                    <td><?= e((string)$admin['criado_em']) ?></td>
                </tr>
            </table>

            <h2>Resumo</h2>
            <ul>
                <li>Utilizadores: <?= $nUtilizadores ?? 'n/d' ?> (bloqueados: <?= $nBloqueados ?? 'n/d' ?>)</li>
                <li>Salas: <?= $nSalas ?? 'n/d' ?></li>
                <li>Requisições a partir de hoje: <?= $nReservas ?? 'n/d' ?></li>
                <li>Logins falhados nas últimas 24 horas: <?= $nFalhas ?? 'n/d' ?></li>
            </ul>
        </article>
    </div>
</section>
<?php
render_footer();

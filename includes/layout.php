<?php
declare(strict_types=1);

/**
 * Escapa texto para saída segura em HTML (prevenção de XSS).
 */
function e(string $texto): string
{
    return htmlspecialchars($texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Devolve o logótipo SVG de calendário com relógio.
 */
function svg_logo(): string
{
    return '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
         . '<path d="M21 7.5V6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h3.5"/>'
         . '<path d="M16 2v4"/><path d="M8 2v4"/><path d="M3 10h5"/>'
         . '<circle cx="17.5" cy="17.5" r="4.5"/>'
         . '<path d="M17.5 15.5v2l1.2 1"/>'
         . '</svg>';
}

/**
 * Renderiza o cabeçalho comum e a barra de navegação.
 */
function render_header(string $titulo, string $paginaAtiva = 'inicio'): void
{
    $u = function_exists('utilizador_atual') ? utilizador_atual() : null;
    $sessaoAtiva = $u !== null;
    $nomeUtilizador = $sessaoAtiva ? (string)($u['nome'] ?? 'Utente') : '';
    $papel = $sessaoAtiva ? (string)($u['papel'] ?? 'utente') : '';
    $appNome = 'Gestor de Salas';

    $isActive = static fn (string $chave): string => $paginaAtiva === $chave ? ' class="active"' : '';
    ?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($titulo) ?> — <?= e($appNome) ?></title>
    <link rel="stylesheet" href="/css/style.css">
</head>
<body>
<header class="navbar">
    <div class="container navbar-inner">
        <a href="/" class="brand">
            <span class="brand-icon"><?= svg_logo() ?></span>
            <span><?= e($appNome) ?></span>
        </a>

        <button type="button" class="nav-toggle" data-nav-toggle aria-label="Abrir menu" aria-expanded="false">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                <line x1="3" y1="6" x2="21" y2="6"/>
                <line x1="3" y1="12" x2="21" y2="12"/>
                <line x1="3" y1="18" x2="21" y2="18"/>
            </svg>
        </button>

        <nav class="nav-menu" data-nav-menu aria-label="Navegação principal">
            <ul class="nav-links">
                <li><a href="/"<?= $isActive('inicio') ?>>Início</a></li>
                <?php if ($sessaoAtiva && $papel === 'admin'): ?>
                    <li><a href="/admin/index.php"<?= $isActive('admin') ?>>Administração</a></li>
                    <li><a href="/admin/salas.php"<?= $isActive('admin_salas') ?>>Gerir Salas</a></li>
                    <li><a href="/admin/utilizadores.php"<?= $isActive('admin_utilizadores') ?>>Utilizadores</a></li>
                <?php elseif ($sessaoAtiva): ?>
                    <li><a href="/user/salas.php"<?= $isActive('salas') ?>>Salas</a></li>
                    <li><a href="/user/requisicoes.php"<?= $isActive('requisicoes') ?>>As Minhas Requisições</a></li>
                    <li><a href="/user/perfil.php"<?= $isActive('perfil') ?>>Perfil</a></li>
                <?php else: ?>
                    <li><a href="/#salas"<?= $isActive('salas') ?>>Salas</a></li>
                <?php endif; ?>
            </ul>

            <div class="nav-actions">
                <?php if ($sessaoAtiva): ?>
                    <?php if ($papel === 'admin'): ?>
                        <span class="nav-badge-admin">Admin</span>
                    <?php endif; ?>
                    <span class="nav-user">Olá, <?= e($nomeUtilizador) ?></span>
                    <form method="post" action="/logout.php" class="slot-form">
                        <?= csrf_campo() ?>
                        <button type="submit" class="btn btn-outline">Sair</button>
                    </form>
                <?php else: ?>
                    <a href="/login.php" class="btn btn-outline">Entrar</a>
                    <a href="/registo.php" class="btn btn-primary">Registar</a>
                <?php endif; ?>
            </div>
        </nav>
    </div>
</header>
<main>
<?php
}

/**
 * Renderiza mensagem flash (se existir na sessão) como alerta seguro.
 */
function render_flash(): void
{
    $flash = obter_flash();
    if ($flash === null) {
        return;
    }
    $classe = $flash['tipo'] === 'success' ? 'alert-success' : 'alert-error';
    echo '<div class="alert ' . $classe . '" role="status">' . e((string)$flash['mensagem']) . '</div>';
}

/**
 * Renderiza o rodapé comum e fecha o documento HTML.
 */
function render_footer(): void
{
    ?>
</main>
<footer class="footer">
    <div class="container footer-inner">
        <div class="footer-left">
            <a href="/" class="brand">
                <span class="brand-icon"><?= svg_logo() ?></span>
                <span>Gestor de Salas</span>
            </a>
        </div>
        <span class="footer-copy">&copy; <?= date('Y') ?> Gestor de Salas &mdash; Sistema de Reserva de Salas</span>
    </div>
</footer>
<script src="/js/app.js" defer></script>
</body>
</html>
<?php
}

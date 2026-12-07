<?php
declare(strict_types=1);

require __DIR__ . '/../includes/inicio.php';
require_once __DIR__ . '/../includes/layout.php';

// Área pública: listagem de salas SEM mostrar estado (ocupação/disponibilidade).
$salas = [];
$erroBd = false;
try {
    $stmt = db()->query(
        'SELECT id, nome, capacidade, localizacao, descricao FROM salas ORDER BY nome ASC'
    );
    $salas = $stmt->fetchAll();
} catch (Throwable $ex) {
    $erroBd = true;
    registar_erro('PUBLIC_INDEX_DB', $ex->getMessage());
}

$utilizador = utilizador_atual();

render_header('Início', 'inicio');
?>

<section class="hero">
    <div class="container hero-grid">
        <div class="hero-content">
            <span class="hero-badge">
                <?= svg_logo() ?>
                <span>Plataforma de Reservas</span>
            </span>
            <h1 class="hero-title">Gestor de <span class="text-accent">Salas</span></h1>
            <p class="hero-subtitle">
                Reserve, gerencie e organize as salas de forma simples, segura e eficiente.
            </p>
            <div class="hero-actions">
                <?php if ($utilizador !== null): ?>
                    <a href="/user/salas.php" class="btn btn-primary btn-lg">Ver Salas e Horários</a>
                    <a href="/user/requisicoes.php" class="btn btn-secondary btn-lg">As Minhas Requisições</a>
                <?php else: ?>
                    <a href="#salas" class="btn btn-primary btn-lg">Ver Salas</a>
                    <a href="/login.php" class="btn btn-secondary btn-lg">Iniciar Sessão</a>
                <?php endif; ?>
            </div>
        </div>

        <div class="hero-visual">
            <div class="hero-image-wrap">
                <img src="/img/hero-sala.jpg" alt="Sala de reuniões moderna com iluminação azul subtil">
                <div class="hero-image-overlay"></div>
                <div class="hero-floating-widget">
                    <div class="hero-floating-icon">
                        <?= svg_logo() ?>
                    </div>
                    <div class="hero-floating-text">
                        <strong>Agendamento em blocos de 1 hora</strong>
                        <span>Controlo atómico sem conflitos de horário</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section section-alt" id="salas">
    <div class="container">
        <div class="section-header">
            <h2 class="section-title">Catálogo de <span class="text-accent">Salas</span></h2>
            <p class="section-subtitle">
                <?php if ($utilizador !== null): ?>
                    Espaços disponíveis na instituição. Aceda a <a href="/user/salas.php" class="text-accent">Salas</a> para consultar horários e reservar.
                <?php else: ?>
                    Conheça os espaços disponíveis na instituição. Para consultar horários e efetuar reservas, inicie sessão.
                <?php endif; ?>
            </p>
        </div>

        <?php if ($erroBd): ?>
            <div class="empty-state">
                <p>O catálogo de salas está temporariamente indisponível.</p>
            </div>
        <?php elseif (empty($salas)): ?>
            <div class="empty-state">
                <p>Ainda não existem salas registadas no sistema.</p>
            </div>
        <?php else: ?>
            <div class="rooms-grid">
                <?php foreach ($salas as $sala): ?>
                    <article class="room-card">
                        <div class="room-card-header">
                            <h3><?= e((string)$sala['nome']) ?></h3>
                            <span class="room-capacity">
                                <?= (int)$sala['capacidade'] ?> lugares
                            </span>
                        </div>
                        <div class="room-meta">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/>
                                <circle cx="12" cy="10" r="3"/>
                            </svg>
                            <span><?= e((string)$sala['localizacao']) ?></span>
                        </div>
                        <?php if ((string)$sala['descricao'] !== ''): ?>
                            <p class="room-desc"><?= e((string)$sala['descricao']) ?></p>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php
render_footer();

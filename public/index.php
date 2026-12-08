<?php
declare(strict_types=1);

require __DIR__ . '/../includes/inicio.php';
require_once __DIR__ . '/../includes/layout.php';

$utilizador = utilizador_atual();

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
                <?php if ($utilizador !== null && ($utilizador['papel'] ?? '') === 'admin'): ?>
                    <a href="/admin/index.php" class="btn btn-primary btn-lg">Painel de Administração</a>
                    <a href="/admin/salas.php" class="btn btn-secondary btn-lg">Gerir Salas</a>
                <?php elseif ($utilizador !== null): ?>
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
                <?php if ($utilizador !== null && ($utilizador['papel'] ?? '') === 'admin'): ?>
                    Espaços disponíveis na instituição.
                <?php elseif ($utilizador !== null): ?>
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
                    <article class="room-card" tabindex="0">
                        <div class="room-blueprint" aria-hidden="true">
                            <svg viewBox="0 0 220 90" fill="none" xmlns="http://www.w3.org/2000/svg" class="blueprint-svg">
                                <rect x="12" y="10" width="196" height="70" rx="8" stroke="rgba(101,191,255,0.35)" stroke-width="1.5" fill="rgba(3,11,24,0.6)"/>
                                <rect x="70" y="16" width="80" height="8" rx="3" fill="rgba(0,157,255,0.45)"/>
                                <rect x="34" y="34" width="32" height="12" rx="3" fill="rgba(101,191,255,0.22)" stroke="rgba(101,191,255,0.4)" stroke-width="1"/>
                                <rect x="94" y="34" width="32" height="12" rx="3" fill="rgba(101,191,255,0.22)" stroke="rgba(101,191,255,0.4)" stroke-width="1"/>
                                <rect x="154" y="34" width="32" height="12" rx="3" fill="rgba(101,191,255,0.22)" stroke="rgba(101,191,255,0.4)" stroke-width="1"/>
                                <rect x="34" y="56" width="32" height="12" rx="3" fill="rgba(101,191,255,0.22)" stroke="rgba(101,191,255,0.4)" stroke-width="1"/>
                                <rect x="94" y="56" width="32" height="12" rx="3" fill="rgba(101,191,255,0.22)" stroke="rgba(101,191,255,0.4)" stroke-width="1"/>
                                <rect x="154" y="56" width="32" height="12" rx="3" fill="rgba(101,191,255,0.22)" stroke="rgba(101,191,255,0.4)" stroke-width="1"/>
                            </svg>
                            <span class="room-capacity">
                                <?= (int)$sala['capacidade'] ?> lugares
                            </span>
                        </div>

                        <div class="room-card-body">
                            <div class="room-card-header">
                                <h3><?= e((string)$sala['nome']) ?></h3>
                            </div>
                            <div class="room-meta">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/>
                                    <circle cx="12" cy="10" r="3"/>
                                </svg>
                                <span><?= e((string)$sala['localizacao']) ?></span>
                            </div>

                            <div class="room-details">
                                <?php if ((string)$sala['descricao'] !== ''): ?>
                                    <p class="room-desc"><?= e((string)$sala['descricao']) ?></p>
                                <?php endif; ?>
                                <?php if ($utilizador !== null && ($utilizador['papel'] ?? '') === 'admin'): ?>
                                    <a href="/admin/salas.php?editar=<?= (int)$sala['id'] ?>" class="btn btn-outline btn-sm room-cta">
                                        Gerir sala
                                    </a>
                                <?php else: ?>
                                    <a href="<?= $utilizador !== null ? '/user/salas.php' : '/login.php' ?>" class="btn btn-outline btn-sm room-cta">
                                        <?= $utilizador !== null ? 'Consultar horários' : 'Entrar para reservar' ?>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php
render_footer();

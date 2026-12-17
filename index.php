<?php

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/payments/PaymentValidator.php';
require_once __DIR__ . '/includes/seasonal_assets.php';

$services = [];
$publishedTestimonialsByKey = [];
$activeTheme = null;
$dbError = false;
$previewCampaignId = null;

if (isset($_GET['preview_campaign']) && ctype_digit((string) $_GET['preview_campaign'])) {
    if (getAuthenticatedAdmin() !== null) {
        $previewCampaignId = (int) $_GET['preview_campaign'];
    }
}

try {
    $pdo = getDb();

    $stmt = $pdo->query(
        'SELECT id, slug, name, category, description, duration_minutes, price, badge
         FROM services
         WHERE is_active = 1
         ORDER BY sort_order ASC, id ASC'
    );
    foreach ($stmt->fetchAll() as $row) {
        $services[] = [
            'id' => (int) $row['id'],
            'slug' => (string) $row['slug'],
            'name' => (string) $row['name'],
            'category' => (string) $row['category'],
            'description' => (string) $row['description'],
            'duration_minutes' => (int) $row['duration_minutes'],
            'price' => (float) $row['price'],
            'badge' => $row['badge'],
        ];
    }

    // Carrega apenas depoimentos publicados (rascunhos/ocultos nunca vazam para o site público)
    $tStmt = $pdo->query(
        'SELECT t.portfolio_key, t.quote_text, t.client_display_name, s.name AS service_name
         FROM portfolio_testimonials t
         LEFT JOIN services s ON s.id = t.service_id
         WHERE t.is_published = 1
         ORDER BY t.sort_order ASC, t.id DESC'
    );
    foreach ($tStmt->fetchAll() as $tRow) {
        $pkey = (string) $tRow['portfolio_key'];
        if (!isset($publishedTestimonialsByKey[$pkey])) {
            $publishedTestimonialsByKey[$pkey] = [
                'quote_text' => (string) $tRow['quote_text'],
                'client_display_name' => $tRow['client_display_name'] ? (string) $tRow['client_display_name'] : null,
                'service_name' => $tRow['service_name'] ? (string) $tRow['service_name'] : null,
            ];
        }
    }

    $activeTheme = getActiveSeasonalTheme($pdo, null, $previewCampaignId);
} catch (Throwable $e) {
    $dbError = true;
}

$categories = [];
foreach ($services as $srv) {
    if (!in_array($srv['category'], $categories, true)) {
        $categories[] = $srv['category'];
    }
}

$galleryItems = getPortfolioCatalog();
$hasOfficialLogo = BRAND_LOGO_PATH !== '' && is_file(__DIR__ . '/' . ltrim(BRAND_LOGO_PATH, '/'));

$serviceImages = [
    'volume-brasileiro' => ['src' => 'assets/images/p3.webp', 'alt' => 'Volume Brasileiro: resultado em cliente por Helena Morelin'],
    'volume-egipcio' => ['src' => 'assets/images/p4a.webp', 'alt' => 'Volume Egípcio 4D/5D: resultado em cliente por Helena Morelin'],
    'efeito-fox-eyes' => ['src' => 'assets/images/p7a.webp', 'alt' => 'Efeito Fox Eyes: resultado em cliente por Helena Morelin'],
    'volume-express' => ['src' => 'assets/images/p10b.webp', 'alt' => 'Volume Express: resultado em cliente por Helena Morelin'],
    'manutencao-cilios' => ['src' => 'assets/images/p4b.webp', 'alt' => 'Manutenção de cílios com retenção impecável'],
    'remocao-higienizacao' => ['src' => 'assets/images/p2c.webp', 'alt' => 'Cuidado e remoção segura com pinça de precisão'],
    'design-sobrancelhas' => ['src' => 'assets/images/p9a.webp', 'alt' => 'Design de sobrancelhas personalizado: resultado em cliente'],
    'brow-lamination' => ['src' => 'assets/images/p9c.webp', 'alt' => 'Brow Lamination: resultado em cliente'],
    'lash-lifting' => ['src' => 'assets/images/p9b.webp', 'alt' => 'Lash Lifting: resultado em cliente'],
];

$depositPercent = (int) round(PaymentValidator::DEPOSIT_PERCENT);
$remainingPercent = 100 - $depositPercent;

$bootstrapData = [
    'services' => $services,
    'helenaWhatsapp' => HELENA_WHATSAPP,
    'studioAddress' => STUDIO_ADDRESS,
    'today' => date('Y-m-d'),
    'dbReady' => !$dbError,
    'pixExpirationMinutes' => EFI_PIX_EXPIRATION_MINUTES,
    'depositPercent' => PaymentValidator::DEPOSIT_PERCENT,
];

$htmlSeasonAttr = '';
$bodyStyleAttr = '';
if ($activeTheme !== null) {
    $htmlSeasonAttr = ' data-season="' . htmlspecialchars($activeTheme['season'], ENT_QUOTES, 'UTF-8') . '"';
    $vars = sprintf(
        '--primary:%s;--rose:%s;--banner-bg:%s;--banner-ink:%s;',
        htmlspecialchars($activeTheme['accent_color'], ENT_QUOTES, 'UTF-8'),
        htmlspecialchars($activeTheme['secondary_color'], ENT_QUOTES, 'UTF-8'),
        htmlspecialchars($activeTheme['banner_bg'], ENT_QUOTES, 'UTF-8'),
        htmlspecialchars($activeTheme['banner_text_color'], ENT_QUOTES, 'UTF-8')
    );
    $bodyStyleAttr = ' style="' . $vars . '"';
}
?>
<!DOCTYPE html>
<html lang="pt-BR"<?= $htmlSeasonAttr ?>>
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="description" content="Helena Morelin — Lash Designer & Estética do Olhar em Ourinhos-SP. Extensão de cílios, design de sobrancelhas e agendamento online em tempo real." />
  <title>Helena Morelin | Lash Designer &amp; Estética do Olhar</title>
  <link rel="icon" type="image/png" href="assets/images/lashfavicon.png" />
  <link rel="apple-touch-icon" href="assets/images/lashfavicon.png" />

  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,400;0,500;0,600;1,400;1,500&family=Plus+Jakarta+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet" />

  <link rel="stylesheet" href="assets/css/styles.css" />
  <?php if ($activeTheme !== null): ?>
    <link rel="stylesheet" href="assets/css/seasonal.css" />
  <?php endif; ?>
</head>
<body<?= $bodyStyleAttr ?>>
  <?php if ($activeTheme !== null && !empty($activeTheme['is_preview'])): ?>
    <div class="preview-admin-bar" role="region" aria-label="Modo prévia administrativa">
      <div class="container preview-admin-bar-inner">
        <div>
          <span class="preview-pill">Prévia Administrativa</span>
          <span>Visualizando campanha <strong><?= htmlspecialchars($activeTheme['name'], ENT_QUOTES, 'UTF-8') ?></strong> (não publicada automaticamente).</span>
        </div>
        <a href="admin" class="preview-back-link">&larr; Voltar ao Painel</a>
      </div>
    </div>
  <?php endif; ?>

  <?php if ($activeTheme !== null && !empty($activeTheme['animations_enabled'])): ?>
    <div class="seasonal-fx-layer" id="seasonal-fx-layer" aria-hidden="true"></div>
    <?= renderSeasonalAnimationTemplates($activeTheme['season']) ?>
  <?php endif; ?>
  <?php if ($activeTheme !== null): ?>
    <div class="seasonal-banner" role="region" aria-label="Campanha sazonal ativa">
      <div class="container seasonal-banner-inner">
        <span class="seasonal-badge"><?= htmlspecialchars($activeTheme['badge'], ENT_QUOTES, 'UTF-8') ?></span>
        <p class="seasonal-text"><?= htmlspecialchars($activeTheme['banner_text'], ENT_QUOTES, 'UTF-8') ?></p>
        <?php if (!empty($activeTheme['coupon_code'])): ?>
          <a href="#agendamento" class="seasonal-coupon-pill" data-prefill-coupon="<?= htmlspecialchars($activeTheme['coupon_code'], ENT_QUOTES, 'UTF-8') ?>">
            Cupom: <strong><?= htmlspecialchars($activeTheme['coupon_code'], ENT_QUOTES, 'UTF-8') ?></strong>
          </a>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>

  <!-- Cabeçalho Editorial -->
  <header class="site-header" id="site-header">
    <div class="container header-inner">
      <a href="#inicio" class="brand" aria-label="Helena Morelin — Início">
        <?php if ($hasOfficialLogo): ?>
          <img
            src="<?= htmlspecialchars(BRAND_LOGO_PATH, ENT_QUOTES, 'UTF-8') ?>"
            alt="Logo oficial Helena Morelin"
            class="brand-logo-img"
            width="112"
            height="44"
          />
        <?php else: ?>
          <span class="brand-monogram">HM</span>
        <?php endif; ?>
        <span class="brand-text">
          <strong>Helena Morelin</strong>
          <small>Lash &amp; Brow designer</small>
        </span>
      </a>

      <button
        type="button"
        class="nav-toggle"
        id="nav-toggle"
        aria-label="Abrir menu de navegação"
        aria-expanded="false"
        aria-controls="nav-menu"
      >
        <span></span>
        <span></span>
        <span></span>
      </button>

      <nav class="site-nav" id="nav-menu" aria-label="Navegação principal">
        <ul class="nav-list">
          <li><a href="#sobre" class="nav-link">Sobre</a></li>
          <li><a href="#servicos" class="nav-link">Serviços</a></li>
          <li><a href="#galeria" class="nav-link">Resultados</a></li>
          <li><a href="#experiencia" class="nav-link">Orientações</a></li>
          <li>
            <a href="#agendamento" class="btn btn-primary btn-sm nav-cta">
              Agendar Horário
            </a>
          </li>
          <li><a href="#contato" class="nav-link">Localidade</a></li>
        </ul>
      </nav>
    </div>
  </header>

  <main>
    <!-- 1. HERO -->
    <section class="hero" id="inicio">
      <?php if ($activeTheme !== null): ?>
        <?php
        $crestKind = match ($activeTheme['season']) {
            'christmas' => 'christmas-crest',
            'easter' => 'easter-crest',
            'halloween' => 'halloween-crest',
            default => 'festive-sparkle',
        };
        ?>
        <div class="hero-ambient-crest" aria-hidden="true">
          <?= getSeasonalInlineSvg($crestKind, 'hero-bg') ?>
        </div>
        <?php if ($activeTheme['season'] === 'christmas'): ?>
          <?php
          $treeClasses = 'hero-christmas-tree';
          if (empty($activeTheme['animations_enabled'])) {
              $treeClasses .= ' is-static';
          }
          if (($activeTheme['decoration_density'] ?? 'standard') === 'low') {
              $treeClasses .= ' density-low';
          }
          ?>
          <div class="<?= $treeClasses ?>" aria-hidden="true">
            <?= getSeasonalInlineSvg('christmas-tree', 'hero-tree') ?>
          </div>
        <?php endif; ?>
      <?php endif; ?>
      <div class="container hero-grid">
        <div class="hero-content reveal">
          <span class="eyebrow">Estética do Olhar • Ourinhos, SP</span>
          <h1 class="hero-title">
            A arte de realçar o seu olhar com <em>leveza</em> e precisão.
          </h1>
          <p class="hero-subtitle">
            Técnicas exclusivas de extensão de cílios e design de sobrancelhas
            pensadas para a anatomia do seu rosto, com retenção duradoura e
            atendimento individualizado.
          </p>

          <div class="hero-actions">
            <a href="#agendamento" class="btn btn-primary">
              Reservar meu horário
            </a>
            <a href="#servicos" class="btn btn-ghost">
              Explorar catálogo
            </a>
          </div>

          <dl class="hero-metrics" aria-label="Diferenciais do atendimento">
            <div>
              <dt>Atendimento</dt>
              <dd>100% Personalizado</dd>
            </div>
            <div>
              <dt>Agenda</dt>
              <dd>Disponibilidade em Tempo Real</dd>
            </div>
            <div>
              <dt>Estúdio</dt>
              <dd>Jardim Europa, Ourinhos</dd>
            </div>
          </dl>
        </div>

        <div class="hero-visual reveal reveal-delay-1">
          <div class="editorial-frame">
            <?php if ($activeTheme !== null && !empty($activeTheme['card_decorations_enabled'])): ?>
              <?php
              $heroAccentKind = match ($activeTheme['season']) {
                  'christmas' => 'christmas-bow',
                  'easter' => 'easter-egg',
                  'halloween' => 'pumpkin',
                  default => 'festive-sparkle',
              };
              ?>
              <div class="hero-season-accent" aria-hidden="true">
                <?= getSeasonalInlineSvg($heroAccentKind, 'hero') ?>
              </div>
            <?php endif; ?>
            <div class="editorial-arch">
              <div class="editorial-arch-photo">
                <img
                  src="assets/images/hero.webp"
                  width="2000"
                  height="1131"
                  fetchpriority="high"
                  alt="Helena Morelin em seu estúdio, segurando a pinça de aplicação de cílios"
                />
                <div class="editorial-arch-caption">
                  <span>Signature Studio</span>
                  <p>“O luxo está nos detalhes invisíveis.”</p>
                </div>
              </div>
            </div>
            <div class="floating-badge">
              <span class="badge-dot" aria-hidden="true"></span>
              <div>
                <strong>Agenda Aberta</strong>
                <small>Confirmação imediata online</small>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- 2. SOBRE A PROFISSIONAL -->
    <section class="section section-nude" id="sobre">
      <div class="container">
        <div class="about-grid">
          <div class="about-visual reveal">
            <div class="about-collage">
              <figure class="about-photo-main">
                <img
                  src="assets/images/p2a.webp"
                  width="580"
                  height="704"
                  loading="lazy"
                  decoding="async"
                  alt="Helena sentada na maca do estúdio, com luvas rosa"
                />
              </figure>
              <figure class="about-photo-accent">
                <img
                  src="assets/images/p2c.webp"
                  width="516"
                  height="660"
                  loading="lazy"
                  decoding="async"
                  alt="Helena segurando a pinça de aplicação"
                />
              </figure>
            </div>
          </div>

          <div class="about-content reveal reveal-delay-1">
            <span class="eyebrow">A Profissional</span>
            <h2 class="section-title">Cuidado <em>artesanal</em> em cada detalhe</h2>
            <p>
              Helena Morelin atua na estética do olhar com foco em naturalidade, harmonia facial e
              autoestima. Cada atendimento começa com uma análise cuidadosa para definir o mapping,
              a curvatura e o volume que mais valorizam seus traços.
            </p>
            <p>
              No estúdio, cada sessão é conduzida com tranquilidade, protocolos rigorosos de
              biossegurança e materiais selecionados para que você se sinta acolhida do início ao fim.
            </p>
            <a href="#servicos" class="btn btn-outline">Conhecer procedimentos</a>
          </div>
        </div>

        <div class="essence-grid about-pillars">
          <div class="essence-item reveal">
            <span class="essence-num">01</span>
            <div>
              <h3>Mapeamento Facial</h3>
              <p>Curvatura, espessura e design desenhados sob medida para seu olhar.</p>
            </div>
          </div>
          <div class="essence-item reveal reveal-delay-1">
            <span class="essence-num">02</span>
            <div>
              <h3>Fios Tecnológicos</h3>
              <p>Materiais leves, confortáveis e de alta retenção sem agredir os fios naturais.</p>
            </div>
          </div>
          <div class="essence-item reveal reveal-delay-2">
            <span class="essence-num">03</span>
            <div>
              <h3>Ambiente Acolhedor</h3>
              <p>Horário reservado exclusivamente para você relaxar durante o procedimento.</p>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- 3. SOBRE OS SERVIÇOS -->
    <section class="section" id="servicos">
      <div class="container">
        <header class="section-header reveal">
          <span class="eyebrow">Menu de Procedimentos</span>
          <h2 class="section-title">Serviços <em>Selecionados</em></h2>
          <p class="section-subtitle">
            Escolha o procedimento ideal ou combine mais de um serviço diretamente no seu agendamento.
          </p>
        </header>

        <?php if ($dbError): ?>
          <div class="alert alert-warning" role="alert">
            O catálogo ainda não foi conectado ao banco de dados MySQL. Importe o arquivo
            <code>database/schema.sql</code> e configure o arquivo <code>.env</code> para ativar o sistema completo.
          </div>
        <?php else: ?>
          <div class="category-tabs reveal" role="tablist" aria-label="Filtrar serviços por categoria">
            <button type="button" class="tab-pill is-active" data-category="all" role="tab" aria-selected="true">
              Todos
            </button>
            <?php foreach ($categories as $cat): ?>
              <button
                type="button"
                class="tab-pill"
                data-category="<?= htmlspecialchars($cat, ENT_QUOTES, 'UTF-8') ?>"
                role="tab"
                aria-selected="false"
              >
                <?= htmlspecialchars($cat, ENT_QUOTES, 'UTF-8') ?>
              </button>
            <?php endforeach; ?>
          </div>

          <div class="services-grid" id="catalog-grid">
            <?php foreach ($services as $srv): ?>
              <article
                class="service-card reveal"
                data-service-id="<?= (int) $srv['id'] ?>"
                data-category="<?= htmlspecialchars($srv['category'], ENT_QUOTES, 'UTF-8') ?>"
              >
                <?php $srvImg = $serviceImages[$srv['slug']] ?? null; ?>
                <?php if ($srvImg !== null): ?>
                  <div class="service-media">
                    <img
                      src="<?= htmlspecialchars($srvImg['src'], ENT_QUOTES, 'UTF-8') ?>"
                      alt="<?= htmlspecialchars($srvImg['alt'], ENT_QUOTES, 'UTF-8') ?>"
                      loading="lazy"
                      decoding="async"
                    />
                  </div>
                <?php endif; ?>

                <div class="service-card-top">
                  <span class="service-category"><?= htmlspecialchars($srv['category'], ENT_QUOTES, 'UTF-8') ?></span>
                  <?php if (!empty($srv['badge'])): ?>
                    <span class="service-badge"><?= htmlspecialchars((string) $srv['badge'], ENT_QUOTES, 'UTF-8') ?></span>
                  <?php endif; ?>
                </div>

                <h3 class="service-title"><?= htmlspecialchars($srv['name'], ENT_QUOTES, 'UTF-8') ?></h3>
                <p class="service-desc"><?= htmlspecialchars($srv['description'], ENT_QUOTES, 'UTF-8') ?></p>

                <div class="service-meta">
                  <span class="meta-duration">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                      <circle cx="12" cy="12" r="9"></circle>
                      <path d="M12 7v5l3 2"></path>
                    </svg>
                    <?= htmlspecialchars(formatDurationPt((int) $srv['duration_minutes']), ENT_QUOTES, 'UTF-8') ?>
                  </span>
                  <strong class="meta-price"><?= htmlspecialchars(formatPriceBrl((float) $srv['price']), ENT_QUOTES, 'UTF-8') ?></strong>
                </div>

                <button
                  type="button"
                  class="btn btn-outline btn-block js-book-service"
                  data-service-id="<?= (int) $srv['id'] ?>"
                >
                  Agendar este serviço
                </button>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </section>

    <!-- 4. GALERIA DE RESULTADOS / PORTFÓLIO (COM CARD 3D PARA DEPOIMENTOS + AMPLIAÇÃO SEPARADA) -->
    <section class="section section-nude" id="galeria">
      <div class="container">
        <?php if ($activeTheme !== null): ?>
          <div class="season-section-divider" aria-hidden="true">
            <?= getSeasonalInlineSvg(match ($activeTheme['season']) {
                'christmas' => 'christmas-garland-divider',
                'easter' => 'easter-egg',
                'halloween' => 'bat',
                default => 'festive-sparkle',
            }, 'div-gal') ?>
          </div>
        <?php endif; ?>
        <header class="section-header reveal">
          <span class="eyebrow">Portfólio Real</span>
          <h2 class="section-title">Resultados que <em>inspiram</em></h2>
          <p class="section-subtitle">
            Explore resultados reais do estúdio. Use os controles de cada foto para ampliar em alta resolução ou virar o card e conhecer detalhes e depoimentos publicados.
          </p>
        </header>

        <div class="category-tabs reveal" role="tablist" aria-label="Filtrar resultados por categoria">
          <button type="button" class="tab-pill js-gallery-tab is-active" data-gallery-cat="all" role="tab" aria-selected="true">
            Todos
          </button>
          <button type="button" class="tab-pill js-gallery-tab" data-gallery-cat="Extensão de Cílios" role="tab" aria-selected="false">
            Extensão de Cílios
          </button>
          <button type="button" class="tab-pill js-gallery-tab" data-gallery-cat="Efeitos Especiais" role="tab" aria-selected="false">
            Efeitos Especiais
          </button>
          <button type="button" class="tab-pill js-gallery-tab" data-gallery-cat="Sobrancelhas & Lifting" role="tab" aria-selected="false">
            Sobrancelhas &amp; Lifting
          </button>
        </div>

        <div class="gallery-grid" id="gallery-grid">
          <?php foreach ($galleryItems as $idx => $item): ?>
            <?php
            $testimonial = $publishedTestimonialsByKey[$item['key']] ?? null;
            $cardOrnament = ($activeTheme !== null && !empty($activeTheme['card_decorations_enabled']))
                ? getPortfolioCardSeasonalOrnament($activeTheme['season'], $idx, $activeTheme['decoration_density'])
                : null;
            ?>
            <article
              class="gallery-flip-card reveal"
              data-gallery-index="<?= $idx ?>"
              data-gallery-cat="<?= htmlspecialchars($item['category'], ENT_QUOTES, 'UTF-8') ?>"
              data-gallery-src="<?= htmlspecialchars($item['src'], ENT_QUOTES, 'UTF-8') ?>"
              data-gallery-title="<?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8') ?>"
              data-gallery-alt="<?= htmlspecialchars($item['alt'], ENT_QUOTES, 'UTF-8') ?>"
            >
              <?php if ($cardOrnament !== null): ?>
                <div class="gallery-card-ornament pos-<?= htmlspecialchars($cardOrnament['position'], ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true">
                  <?= $cardOrnament['svg'] ?>
                </div>
              <?php endif; ?>
              <div class="gallery-flip-inner">
                <!-- Face Frontal: Foto + Ações Distintas -->
                <div class="gallery-face gallery-face-front">
                  <img
                    src="<?= htmlspecialchars($item['src'], ENT_QUOTES, 'UTF-8') ?>"
                    alt="<?= htmlspecialchars($item['alt'], ENT_QUOTES, 'UTF-8') ?>"
                    loading="lazy"
                    decoding="async"
                  />
                  <div class="gallery-overlay">
                    <div class="gallery-meta-text">
                      <small><?= htmlspecialchars($item['category'], ENT_QUOTES, 'UTF-8') ?></small>
                      <strong><?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8') ?></strong>
                    </div>
                    <div class="gallery-card-actions">
                      <button
                        type="button"
                        class="gallery-action-btn js-open-lightbox"
                        aria-label="Ampliar foto de <?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8') ?>"
                      >
                        Ampliar
                      </button>
                      <button
                        type="button"
                        class="gallery-action-btn gallery-action-flip js-flip-card"
                        aria-expanded="false"
                        aria-label="<?= $testimonial ? 'Virar card para ver depoimento sobre ' : 'Virar card para ver informações de ' ?><?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8') ?>"
                      >
                        <?= $testimonial ? 'Depoimento ↻' : 'Detalhes ↻' ?>
                      </button>
                    </div>
                  </div>
                </div>

                <!-- Face Traseira: Depoimento Publicado ou Nota Neutra do Procedimento -->
                <div class="gallery-face gallery-face-back" aria-hidden="true">
                  <div class="gallery-back-body">
                    <span class="gallery-back-cat"><?= htmlspecialchars($item['category'], ENT_QUOTES, 'UTF-8') ?></span>
                    <h4><?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8') ?></h4>

                    <?php if ($testimonial !== null): ?>
                      <blockquote class="gallery-quote">
                        “<?= htmlspecialchars($testimonial['quote_text'], ENT_QUOTES, 'UTF-8') ?>”
                      </blockquote>
                      <p class="gallery-quote-author">
                        <?php if (!empty($testimonial['client_display_name'])): ?>
                          — <?= htmlspecialchars($testimonial['client_display_name'], ENT_QUOTES, 'UTF-8') ?>
                        <?php else: ?>
                          — Cliente verificada
                        <?php endif; ?>
                        <?php if (!empty($testimonial['service_name'])): ?>
                          <span>• <?= htmlspecialchars($testimonial['service_name'], ENT_QUOTES, 'UTF-8') ?></span>
                        <?php endif; ?>
                      </p>
                    <?php else: ?>
                      <p class="gallery-neutral-info">
                        Técnica realizada por Helena Morelin com mapeamento personalizado,
                        fios leves e foco em conforto e durabilidade.
                      </p>
                    <?php endif; ?>
                  </div>

                  <div class="gallery-back-footer">
                    <button
                      type="button"
                      class="gallery-action-btn gallery-action-dark js-flip-back"
                      aria-label="Voltar para a foto de <?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8') ?>"
                    >
                      &larr; Ver foto
                    </button>
                    <a href="#agendamento" class="gallery-action-btn gallery-action-primary">
                      Agendar
                    </a>
                  </div>
                </div>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      </div>
    </section>

    <!-- 5. ORIENTAÇÕES DO ESTÚDIO PRÉ-ATENDIMENTO -->
    <section class="section" id="experiencia">
      <div class="container">
        <header class="section-header reveal">
          <span class="eyebrow">Orientações do Estúdio</span>
          <h2 class="section-title">Antes do seu <em>Atendimento</em></h2>
        </header>

        <div class="policies-grid">
          <article class="policy-card reveal">
            <span class="policy-badge">Pontualidade</span>
            <h3>Tolerância de 15 minutos</h3>
            <p>
              Para garantir a qualidade do procedimento e o respeito às clientes seguintes,
              trabalhamos com tolerância máxima de 15 minutos de atraso.
            </p>
          </article>

          <article class="policy-card reveal reveal-delay-1">
            <span class="policy-badge">Preparo</span>
            <h3>Olhos livres de maquiagem</h3>
            <p>
              Compareça sem rímel, delineador ou produtos oleosos na região dos olhos para
              otimizar a higienização e garantir maior retenção dos fios.
            </p>
          </article>

          <article class="policy-card reveal reveal-delay-2">
            <span class="policy-badge">Reagendamento</span>
            <h3>Comunicação antecipada</h3>
            <p>
              Caso surja algum imprevisto, avise pelo WhatsApp com antecedência para que possamos
              reorganizar seu horário com carinho.
            </p>
          </article>
        </div>
      </div>
    </section>

    <!-- 6. AGENDAMENTO DO SERVIÇO -->
    <section class="section section-nude" id="agendamento">
      <div class="container">
        <?php if ($activeTheme !== null && $activeTheme['season'] === 'christmas'): ?>
          <div class="season-section-divider" aria-hidden="true">
            <?= getSeasonalInlineSvg('christmas-garland-divider', 'div-agend') ?>
          </div>
        <?php endif; ?>
        <header class="section-header reveal">
          <span class="eyebrow">Reserva Online</span>
          <h2 class="section-title">Agende seu <em>Momento</em></h2>
          <p class="section-subtitle">
            Selecione os serviços, confira a disponibilidade em tempo real e garanta seu horário em poucos passos.
          </p>
        </header>

        <div class="booking-shell reveal" id="booking-app">
          <nav class="stepper-nav" aria-label="Etapas do agendamento">
            <button type="button" class="step-item is-active" data-step="1">
              <span class="step-num">1</span>
              <span class="step-label">Serviços</span>
            </button>
            <span class="step-divider" aria-hidden="true"></span>
            <button type="button" class="step-item" data-step="2" disabled>
              <span class="step-num">2</span>
              <span class="step-label">Data</span>
            </button>
            <span class="step-divider" aria-hidden="true"></span>
            <button type="button" class="step-item" data-step="3" disabled>
              <span class="step-num">3</span>
              <span class="step-label">Horário</span>
            </button>
            <span class="step-divider" aria-hidden="true"></span>
            <button type="button" class="step-item" data-step="4" disabled>
              <span class="step-num">4</span>
              <span class="step-label">Confirmação</span>
            </button>
          </nav>

          <div class="booking-alert" id="booking-alert" role="alert" hidden></div>

          <!-- ETAPA 1: Seleção de Serviços -->
          <div class="step-panel is-active" id="step-panel-1" data-step-panel="1">
            <div class="panel-header">
              <div>
                <h3>1. Selecione um ou mais serviços</h3>
                <p>O tempo total e os horários disponíveis são calculados automaticamente conforme sua escolha.</p>
              </div>
              <span class="selection-counter" id="step1-counter">0 selecionados</span>
            </div>

            <div class="picker-grid" id="booking-services-list"></div>

            <div class="stepper-footer-bar">
              <div class="summary-totals">
                <div>
                  <span class="totals-label">Tempo estimado</span>
                  <strong id="summary-duration">0 min</strong>
                </div>
                <div>
                  <span class="totals-label">Investimento total</span>
                  <strong id="summary-price">R$ 0,00</strong>
                </div>
              </div>
              <button type="button" class="btn btn-primary" id="btn-to-step-2" disabled>
                Escolher data &rarr;
              </button>
            </div>
          </div>

          <!-- ETAPA 2: Calendário Interativo -->
          <div class="step-panel" id="step-panel-2" data-step-panel="2" hidden>
            <div class="panel-header">
              <div>
                <h3>2. Escolha a melhor data</h3>
                <p>Atendimento de segunda a sexta (08:00 às 19:00, almoço 11:30–12:30) e sábados (09:00 às 16:30).</p>
              </div>
              <div class="selected-chip" id="step2-summary-chip"></div>
            </div>

            <div class="calendar-card">
              <div class="calendar-header">
                <button type="button" class="cal-nav-btn" id="cal-prev-month" aria-label="Mês anterior">&lsaquo;</button>
                <h4 id="cal-month-label">Mês</h4>
                <button type="button" class="cal-nav-btn" id="cal-next-month" aria-label="Próximo mês">&rsaquo;</button>
              </div>

              <div class="calendar-weekdays" aria-hidden="true">
                <span>Dom</span>
                <span>Seg</span>
                <span>Ter</span>
                <span>Qua</span>
                <span>Qui</span>
                <span>Sex</span>
                <span>Sáb</span>
              </div>

              <div class="calendar-days" id="calendar-days" role="grid" aria-label="Calendário de datas disponíveis"></div>

              <div class="calendar-legend">
                <span><i class="dot dot-available"></i> Disponível</span>
                <span><i class="dot dot-selected"></i> Selecionada</span>
                <span><i class="dot dot-blocked"></i> Fechado / Indisponível</span>
              </div>
            </div>

            <div class="stepper-footer-bar">
              <button type="button" class="btn btn-ghost" id="btn-back-to-1">&larr; Voltar aos serviços</button>
              <button type="button" class="btn btn-primary" id="btn-to-step-3" disabled>
                Ver horários disponíveis &rarr;
              </button>
            </div>
          </div>

          <!-- ETAPA 3: Grade de Horários em Tempo Real -->
          <div class="step-panel" id="step-panel-3" data-step-panel="3" hidden>
            <div class="panel-header">
              <div>
                <h3>3. Selecione o horário</h3>
                <p id="step3-date-caption">Carregando horários...</p>
              </div>
              <div class="realtime-indicator" title="Sincronizado com a agenda em tempo real">
                <span class="pulse-dot" aria-hidden="true"></span>
                Tempo real
              </div>
            </div>

            <div class="slots-legend">
              <span class="legend-item"><span class="slot-sample is-available"></span> Disponível</span>
              <span class="legend-item"><span class="slot-sample is-selected"></span> Selecionado</span>
              <span class="legend-item"><span class="slot-sample is-reserved"></span> Reservado</span>
            </div>

            <div id="slots-container" class="slots-container"></div>

            <div class="stepper-footer-bar">
              <button type="button" class="btn btn-ghost" id="btn-back-to-2">&larr; Alterar data</button>
              <button type="button" class="btn btn-primary" id="btn-to-step-4" disabled>
                Continuar para dados &rarr;
              </button>
            </div>
          </div>

          <!-- ETAPA 4: Identificação, Cupom e Confirmação -->
          <div class="step-panel" id="step-panel-4" data-step-panel="4" hidden>
            <div id="step4-form-view">
              <div class="panel-header">
                <div>
                  <h3>4. Seus dados para confirmação</h3>
                  <p>Revise o resumo, aplique um cupom se possuir e informe seu nome completo e WhatsApp.</p>
                </div>
              </div>

              <div class="checkout-grid">
                <aside class="checkout-summary">
                  <h4>Resumo do Agendamento</h4>
                  <ul class="summary-list" id="checkout-services-list"></ul>

                  <div class="coupon-box">
                    <label for="coupon-code-input">Cupom promocional (opcional)</label>
                    <div class="coupon-input-row">
                      <input
                        type="text"
                        id="coupon-code-input"
                        placeholder="Ex.: BELEZA10"
                        maxlength="40"
                        autocomplete="off"
                      />
                      <button type="button" class="btn btn-outline btn-sm" id="btn-apply-coupon">Aplicar</button>
                      <button type="button" class="btn btn-ghost btn-sm" id="btn-remove-coupon" hidden>Remover</button>
                    </div>
                    <p class="coupon-feedback" id="coupon-feedback" aria-live="polite"></p>
                    <div class="coupon-rules-box" id="coupon-rules-box" hidden></div>
                  </div>

                  <div class="summary-meta-rows">
                    <div>
                      <span>Data</span>
                      <strong id="checkout-date"></strong>
                    </div>
                    <div>
                      <span>Horário</span>
                      <strong id="checkout-time"></strong>
                    </div>
                    <div>
                      <span>Duração total</span>
                      <strong id="checkout-duration"></strong>
                    </div>
                    <div>
                      <span>Subtotal</span>
                      <strong id="checkout-subtotal"></strong>
                    </div>
                    <div id="checkout-discount-row" hidden>
                      <span>Desconto (<span id="checkout-coupon-label"></span>)</span>
                      <strong class="discount-value" id="checkout-discount"></strong>
                    </div>
                    <div class="summary-total-row">
                      <span>Valor total</span>
                      <strong id="checkout-price"></strong>
                    </div>
                    <div class="summary-deposit-row">
                      <span>Sinal obrigatório (20% Pix)</span>
                      <strong id="checkout-deposit"></strong>
                    </div>
                    <div class="summary-remaining-row">
                      <span>Saldo restante no atendimento (80%)</span>
                      <strong id="checkout-remaining"></strong>
                    </div>
                  </div>

                  <div class="policy-box">
                    <strong>Política de Atendimento</strong>
                    <p>
                      Trabalhamos com tolerância de até <strong>15 minutos</strong> de atraso para
                      preservar a pontualidade e o cuidado com cada cliente.
                    </p>
                  </div>
                </aside>

                <form class="checkout-form" id="booking-confirm-form" novalidate>
                  <div class="form-field">
                    <label for="client-name">Nome completo *</label>
                    <input
                      type="text"
                      id="client-name"
                      name="client_name"
                      placeholder="Ex.: Mariana Silva"
                      autocomplete="name"
                      required
                    />
                  </div>

                  <div class="form-field">
                    <label for="client-whatsapp">WhatsApp *</label>
                    <input
                      type="tel"
                      id="client-whatsapp"
                      name="client_whatsapp"
                      placeholder="(14) 99999-9999"
                      autocomplete="tel"
                      required
                    />
                  </div>

                  <div class="form-field">
                    <label for="client-notes">Observações (opcional)</label>
                    <textarea
                      id="client-notes"
                      name="notes"
                      rows="3"
                      placeholder="Alguma preferência de estilo, sensibilidade ou dúvida?"
                    ></textarea>
                  </div>

                  <div class="payment-choice-block" id="payment-choice-block">
                    <div class="payment-choice-header">
                      <span class="payment-choice-label">Sinal Obrigatório de 20% via Pix</span>
                      <p class="payment-subpanel-desc">
                        Para confirmar seu agendamento, é necessário realizar o pagamento antecipado de um sinal correspondente a 20% do valor total do serviço. O pagamento é realizado via Pix. O valor restante será pago durante o atendimento.
                      </p>
                    </div>

                    <div class="deposit-breakdown-pill">
                      <div>
                        <span>Pagar agora (Pix <?= $depositPercent ?>%)</span>
                        <strong id="form-deposit-highlight">R$ 0,00</strong>
                      </div>
                      <div>
                        <span>No atendimento (<?= $remainingPercent ?>%)*</span>
                        <strong id="form-remaining-highlight">R$ 0,00</strong>
                      </div>
                    </div>

                    <p class="payment-subpanel-desc">
                      * O saldo de 80% no atendimento pode ser pago via <strong>Pix</strong>, <strong>Cartão de crédito</strong>, <strong>Cartão de débito</strong> ou <strong>Dinheiro</strong>. Seu horário fica reservado por <strong><?= (int) EFI_PIX_EXPIRATION_MINUTES ?> minutos</strong> para pagamento do sinal.
                    </p>

                    <label class="no-refund-checkbox" for="deposit-no-refund-check">
                      <input type="checkbox" id="deposit-no-refund-check" name="no_refund_acknowledged" required />
                      <span>
                        Estou ciente de que é obrigatório pagar o sinal de 20% via Pix para confirmar o horário e de que <strong>não há estorno/devolução do sinal em caso de cancelamento</strong>.
                      </span>
                    </label>
                  </div>

                  <div class="checkout-actions">
                    <button type="button" class="btn btn-ghost" id="btn-back-to-3">&larr; Alterar horário</button>
                    <button type="submit" class="btn btn-primary" id="btn-submit-booking" disabled>
                      Gerar Pix do Sinal (<?= $depositPercent ?>%)
                    </button>
                  </div>
                </form>
              </div>
            </div>

            <div id="step4-pix-view" class="pix-payment-card" hidden>
              <span class="eyebrow">Sinal Obrigatório (20%)</span>
              <h3>Pagamento antecipado do sinal</h3>
              <p class="pix-lead">Conclua o pagamento de 20% via Pix para confirmar automaticamente seu horário.</p>

              <div class="pix-status-banner is-waiting" id="pix-status-banner" role="status" aria-live="polite">
                Aguardando confirmação do pagamento do sinal...
              </div>

              <div class="pix-meta-grid">
                <div class="pix-meta-item">
                  <span>Reserva</span>
                  <strong id="pix-booking-code"></strong>
                </div>
                <div class="pix-meta-item">
                  <span>Sinal obrigatório (20%)</span>
                  <strong id="pix-amount-value"></strong>
                </div>
                <div class="pix-meta-item">
                  <span>Prazo de expiração</span>
                  <strong id="pix-countdown"></strong>
                </div>
              </div>

              <div class="pix-balance-strip">
                <span>Valor total: <strong id="pix-total-value"></strong></span>
                <span>Saldo restante no atendimento (80%): <strong id="pix-remaining-value"></strong></span>
              </div>

              <div id="pix-active-qr-wrap" class="pix-qr-layout">
                <div class="pix-qr-box">
                  <img id="pix-qrcode-img" src="" alt="QR Code Pix para pagamento do agendamento" hidden />
                  <div id="pix-qrcode-fallback" class="pix-qr-fallback" hidden>
                    Use o código Pix Copia e Cola ao lado no aplicativo do seu banco.
                  </div>
                </div>

                <div class="pix-copy-col">
                  <label for="pix-copy-paste">Pix Copia e Cola</label>
                  <textarea id="pix-copy-paste" rows="4" readonly></textarea>
                  <button type="button" class="btn btn-primary" id="btn-copy-pix-code">
                    COPIAR CÓDIGO PIX
                  </button>
                  <p class="pix-copy-feedback" id="pix-copy-feedback" aria-live="polite"></p>
                  <ol class="pix-instructions">
                    <li>Abra o aplicativo do seu banco e escolha <strong>Pix</strong>.</li>
                    <li>Escaneie o QR Code ou cole o código acima em <strong>Pix Copia e Cola</strong>.</li>
                    <li>Não é necessário enviar comprovante: assim que o banco liquidar, esta tela confirma automaticamente.</li>
                  </ol>
                </div>
              </div>

              <div id="pix-expired-actions" class="pix-expired-box" hidden>
                <p>O prazo desta cobrança Pix expirou e o código anterior foi invalidado.</p>
                <div class="confirmation-actions">
                  <button type="button" class="btn btn-primary" id="btn-retry-pix">
                    Gerar novo Pix para este horário
                  </button>
                  <button type="button" class="btn btn-outline" id="btn-pix-choose-another-time">
                    Escolher outro horário
                  </button>
                </div>
              </div>

              <button type="button" class="text-link-btn" id="btn-cancel-pix-view">
                Voltar e fazer outro agendamento
              </button>
            </div>

            <div id="step4-success-view" class="confirmation-card" hidden>
              <div class="confirmation-icon" aria-hidden="true">✓</div>
              <span class="eyebrow" id="confirm-eyebrow">Reserva Confirmada</span>
              <h3 id="confirm-heading">Seu horário está reservado, <span id="confirm-client-first"></span>!</h3>
              <p class="confirmation-subtitle" id="confirm-payment-message" hidden></p>
              <p class="confirmation-code-line">
                Código da reserva: <strong id="confirm-code"></strong>
              </p>

              <div class="confirmation-details" id="confirm-details-box"></div>

              <div class="confirmation-actions">
                <a
                  href="#"
                  target="_blank"
                  rel="noopener noreferrer"
                  class="btn btn-primary"
                  id="btn-whatsapp-confirm"
                >
                  Enviar confirmação no WhatsApp da Helena
                </a>
                <button type="button" class="btn btn-outline" id="btn-download-ics">
                  Adicionar ao Calendário (.ics)
                </button>
                <a
                  href="#"
                  target="_blank"
                  rel="noopener noreferrer"
                  class="btn btn-ghost"
                  id="btn-google-calendar"
                >
                  Salvar no Google Agenda
                </a>
              </div>

              <button type="button" class="text-link-btn" id="btn-new-booking">
                Fazer outro agendamento
              </button>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- 7. LOCALIDADE -->
    <section class="section" id="contato">
      <div class="container location-layout reveal">
        <div class="location-info-col">
          <span class="eyebrow">Visite o Estúdio</span>
          <h2 class="section-title">Onde estamos em <em>Ourinhos</em></h2>
          <p class="location-address"><?= htmlspecialchars(STUDIO_ADDRESS, ENT_QUOTES, 'UTF-8') ?></p>

          <div class="hours-list">
            <div>
              <span>Segunda a Sexta</span>
              <strong>08:00 – 11:30 • 12:30 – 19:00</strong>
            </div>
            <div>
              <span>Sábado</span>
              <strong>09:00 – 16:30</strong>
            </div>
            <div>
              <span>Domingo</span>
              <strong>Fechado</strong>
            </div>
          </div>

          <div class="location-actions">
            <a
              href="<?= htmlspecialchars(GOOGLE_MAPS_LINK_URL, ENT_QUOTES, 'UTF-8') ?>"
              target="_blank"
              rel="noopener noreferrer"
              class="btn btn-outline"
            >
              Abrir no Google Maps
            </a>
            <a
              href="https://wa.me/<?= htmlspecialchars(HELENA_WHATSAPP, ENT_QUOTES, 'UTF-8') ?>"
              target="_blank"
              rel="noopener noreferrer"
              class="btn btn-primary"
            >
              Falar no WhatsApp
            </a>
          </div>
        </div>

        <div class="location-map-col">
          <div class="map-frame-wrapper">
            <iframe
              src="<?= htmlspecialchars(GOOGLE_MAPS_EMBED_URL, ENT_QUOTES, 'UTF-8') ?>"
              title="Mapa de localização do Estúdio Helena Morelin em Ourinhos-SP"
              loading="lazy"
              referrerpolicy="no-referrer-when-downgrade"
              allowfullscreen
            ></iframe>
          </div>
        </div>
      </div>
    </section>
  </main>

  <footer class="site-footer">
    <?php if ($activeTheme !== null && $activeTheme['season'] === 'christmas'): ?>
      <div class="container footer-christmas-flourish" aria-hidden="true">
        <?= getSeasonalInlineSvg('christmas-garland-divider', 'footer-xmas') ?>
      </div>
    <?php endif; ?>
    <div class="container footer-inner">
      <div class="footer-brand-wrap">
        <?php if ($hasOfficialLogo): ?>
          <img
            src="<?= htmlspecialchars(BRAND_LOGO_PATH, ENT_QUOTES, 'UTF-8') ?>"
            alt="Logo oficial Helena Morelin"
            class="footer-logo-img"
            width="92"
            height="36"
            loading="lazy"
          />
        <?php endif; ?>
        <div>
          <strong class="footer-brand">Helena Morelin</strong>
          <p class="footer-copy">&copy; <?= date('Y') ?> Helena Morelin. Todos os direitos reservados.</p>
        </div>
      </div>
      <div class="footer-links">
        <a href="#sobre">Sobre</a>
        <a href="#servicos">Serviços</a>
        <a href="#galeria">Resultados</a>
        <a href="#experiencia">Orientações</a>
        <a href="#agendamento">Agendar</a>
        <a href="#contato">Localidade</a>
        <a href="admin" class="footer-admin-link">Área da Helena</a>
      </div>
    </div>
  </footer>

  <!-- Lightbox Modal da Galeria -->
  <div class="lightbox" id="gallery-lightbox" role="dialog" aria-modal="true" aria-labelledby="lightbox-title" hidden>
    <div class="lightbox-backdrop" data-lightbox-close></div>
    <div class="lightbox-dialog">
      <button type="button" class="lightbox-close" data-lightbox-close aria-label="Fechar visualização">&times;</button>
      <button type="button" class="lightbox-nav lightbox-prev" id="lightbox-prev" aria-label="Foto anterior">&lsaquo;</button>
      <figure class="lightbox-figure">
        <img id="lightbox-img" src="" alt="" />
        <figcaption class="lightbox-caption">
          <div>
            <small id="lightbox-category"></small>
            <strong id="lightbox-title"></strong>
          </div>
          <a href="#agendamento" class="btn btn-primary btn-sm" id="lightbox-book-cta">
            Quero este resultado
          </a>
        </figcaption>
      </figure>
      <button type="button" class="lightbox-nav lightbox-next" id="lightbox-next" aria-label="Próxima foto">&rsaquo;</button>
    </div>
  </div>

  <script>
    window.__HELENA_BOOTSTRAP__ = <?= json_encode($bootstrapData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
  </script>
  <script src="assets/js/main.js"></script>
  <?php if ($activeTheme !== null && !empty($activeTheme['animations_enabled'])): ?>
    <script>
      window.__HELENA_SEASONAL__ = <?= json_encode([
          'season' => $activeTheme['season'],
          'animationsEnabled' => true,
          'intensity' => $activeTheme['animation_intensity'],
      ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    </script>
    <script src="assets/js/seasonal.js" defer></script>
  <?php endif; ?>
</body>
</html>

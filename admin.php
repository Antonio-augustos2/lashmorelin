<?php

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/gmail.php';

startAdminSession();

$loginError = '';
$dbReady = true;
$pdo = null;

try {
    $pdo = getDb();
} catch (Throwable $e) {
    $dbReady = false;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'logout') {
        $token = $_POST['csrf_token'] ?? '';
        if (verifyCsrfToken(is_string($token) ? $token : null)) {
            logoutAdmin();
        }
        header('Location: admin');
        exit;
    }

    if ($action === 'login') {
        $token = $_POST['csrf_token'] ?? '';
        if (!verifyCsrfToken(is_string($token) ? $token : null)) {
            $loginError = 'Sessão expirada. Recarregue a página e tente novamente.';
        } elseif (!$dbReady || !$pdo instanceof PDO) {
            $loginError = 'Banco de dados MySQL não conectado. Verifique o arquivo .env e importe database/schema.sql.';
        } else {
            $username = trim((string) ($_POST['username'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');

            $authenticated = attemptAdminLogin($pdo, $username, $password);
            if ($authenticated !== null) {
                header('Location: admin');
                exit;
            }
            $loginError = 'Usuário ou senha inválidos.';
        }
    }
}

$admin = getAuthenticatedAdmin();
$csrfToken = getCsrfToken();

$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/admin.php'));
$appBaseHref = ($scriptDir === '/' || $scriptDir === '.') ? '/' : rtrim($scriptDir, '/') . '/';
$hasOfficialLogo = BRAND_LOGO_PATH !== '' && is_file(__DIR__ . '/' . ltrim(BRAND_LOGO_PATH, '/'));

// Callback OAuth2 controlado para obter Refresh Token da Gmail API (apenas quando autenticada)
$oauthNotice = '';
$oauthError = '';
$oauthRefreshTokenOnce = '';
if ($admin !== null && isset($_GET['gmail_oauth']) && $_GET['gmail_oauth'] === 'start') {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $redirectUri = GMAIL_REDIRECT_URI !== '' ? GMAIL_REDIRECT_URI : ($scheme . '://' . $host . $appBaseHref . 'admin');
    $state = bin2hex(random_bytes(16));
    $_SESSION['gmail_oauth_state'] = $state;
    $_SESSION['gmail_oauth_redirect'] = $redirectUri;
    header('Location: ' . getGmailOAuthAuthorizeUrl($redirectUri, $state));
    exit;
}

if ($admin !== null && isset($_GET['code'], $_GET['state'])) {
    $expectedState = (string) ($_SESSION['gmail_oauth_state'] ?? '');
    $redirectUri = (string) ($_SESSION['gmail_oauth_redirect'] ?? GMAIL_REDIRECT_URI);
    unset($_SESSION['gmail_oauth_state'], $_SESSION['gmail_oauth_redirect']);

    if ($expectedState === '' || !hash_equals($expectedState, (string) $_GET['state'])) {
        $oauthError = 'Estado OAuth inválido ou expirado. Tente iniciar a autorização novamente.';
    } else {
        $exchange = exchangeGmailOAuthCode((string) $_GET['code'], $redirectUri);
        if (empty($exchange['ok'])) {
            $oauthError = (string) ($exchange['error'] ?? 'Falha na troca do código OAuth.');
        } elseif (!empty($exchange['data']['refresh_token'])) {
            $oauthRefreshTokenOnce = (string) $exchange['data']['refresh_token'];
            $oauthNotice = 'Autorização Google concluída! Copie o Refresh Token exibido abaixo apenas uma vez e cole em GMAIL_REFRESH_TOKEN no arquivo .env.';
        } else {
            $oauthError = 'O Google não retornou um novo refresh_token. Remova a permissão anterior na conta Google e autorize novamente com prompt=consent.';
        }
    }
}

$timeOptions = [];
for ($m = 7 * 60; $m <= 21 * 60; $m += 30) {
    $timeOptions[] = minutesToTime($m);
}

$portfolioCatalog = getPortfolioCatalog();
$servicesList = [];
if ($admin !== null && $pdo instanceof PDO) {
    try {
        $servicesList = $pdo->query('SELECT id, name, duration_minutes, price, is_active FROM services ORDER BY sort_order ASC, id ASC')->fetchAll();
    } catch (Throwable $e) {
        $servicesList = [];
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <base href="<?= htmlspecialchars($appBaseHref, ENT_QUOTES, 'UTF-8') ?>" />
  <title>Painel Administrativo | Helena Morelin</title>
  <link rel="icon" type="image/png" href="assets/images/lashfavicon.png" />
  <link rel="apple-touch-icon" href="assets/images/lashfavicon.png" />
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;1,500&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="assets/css/admin.css" />
</head>
<body>
  <?php if ($admin === null): ?>
    <main class="login-page">
      <section class="login-card">
        <div class="brand-lockup">
          <?php if ($hasOfficialLogo): ?>
            <img src="<?= htmlspecialchars(BRAND_LOGO_PATH, ENT_QUOTES, 'UTF-8') ?>" alt="Logo oficial Helena Morelin" class="admin-logo-img" />
          <?php else: ?>
            <span class="monogram">HM</span>
          <?php endif; ?>
          <div>
            <strong>Helena Morelin</strong>
            <small>Área Administrativa</small>
          </div>
        </div>

        <h1>Acesso da Profissional</h1>
        <p class="login-subtitle">Entre para gerenciar agenda, faturamento mensal, cupons, depoimentos e notificações.</p>

        <?php if ($loginError !== ''): ?>
          <div class="alert alert-error" role="alert"><?= htmlspecialchars($loginError, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <form method="POST" action="admin" class="admin-form">
          <input type="hidden" name="action" value="login" />
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>" />

          <div class="field">
            <label for="username">Usuário</label>
            <input type="text" id="username" name="username" autocomplete="username" required />
          </div>

          <div class="field">
            <label for="password">Senha</label>
            <input type="password" id="password" name="password" autocomplete="current-password" required />
          </div>

          <button type="submit" class="btn btn-primary btn-block">Entrar no Painel</button>
        </form>

        <a href="./" class="back-link">&larr; Voltar para o site público</a>
      </section>
    </main>
  <?php else: ?>
    <header class="admin-header">
      <div class="container admin-header-inner">
        <div class="brand-lockup">
          <?php if ($hasOfficialLogo): ?>
            <img src="<?= htmlspecialchars(BRAND_LOGO_PATH, ENT_QUOTES, 'UTF-8') ?>" alt="Logo oficial Helena Morelin" class="admin-logo-img" />
          <?php else: ?>
            <span class="monogram">HM</span>
          <?php endif; ?>
          <div>
            <strong>Helena Morelin</strong>
            <small>Gestão Completa do Atelier</small>
          </div>
        </div>

        <div class="admin-header-actions">
          <span class="admin-greeting">Olá, <?= htmlspecialchars($admin['display_name'], ENT_QUOTES, 'UTF-8') ?></span>
          <a href="./" class="btn btn-ghost btn-sm" target="_blank" rel="noopener noreferrer">Ver site público</a>
          <form method="POST" action="admin">
            <input type="hidden" name="action" value="logout" />
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>" />
            <button type="submit" class="btn btn-outline btn-sm">Sair</button>
          </form>
        </div>
      </div>
    </header>

    <main class="container admin-main">
      <?php if ($oauthError !== ''): ?>
        <div class="alert alert-error" role="alert"><?= htmlspecialchars($oauthError, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>
      <?php if ($oauthNotice !== ''): ?>
        <div class="panel-card" style="margin-bottom:1.25rem; border-color: var(--success);">
          <p><strong><?= htmlspecialchars($oauthNotice, ENT_QUOTES, 'UTF-8') ?></strong></p>
          <p class="panel-desc" style="margin:0.5rem 0;">Refresh Token (copie agora; não é salvo no banco nem exibido novamente):</p>
          <code class="token-once-box"><?= htmlspecialchars($oauthRefreshTokenOnce, ENT_QUOTES, 'UTF-8') ?></code>
        </div>
      <?php endif; ?>

      <nav class="admin-tabs" aria-label="Seções do painel">
        <button type="button" class="admin-tab is-active" data-tab="dashboard">Dashboard Mensal</button>
        <button type="button" class="admin-tab" data-tab="agenda">Agenda</button>
        <button type="button" class="admin-tab" data-tab="finance">Financeiro &amp; Pix Efí</button>
        <button type="button" class="admin-tab" data-tab="blocks">Bloqueios &amp; Folgas</button>
        <button type="button" class="admin-tab" data-tab="campaigns">Cupons &amp; Campanhas</button>
        <button type="button" class="admin-tab" data-tab="testimonials">Depoimentos</button>
        <button type="button" class="admin-tab" data-tab="services">Serviços</button>
        <button type="button" class="admin-tab" data-tab="gmail">Notificações Gmail</button>
      </nav>

      <div id="admin-toast" class="admin-toast" role="status" hidden></div>

      <!-- TAB 1: DASHBOARD MENSAL -->
      <section class="tab-panel is-active" id="tab-dashboard">
        <div class="toolbar">
          <div>
            <h2>Dashboard Mensal</h2>
            <p class="panel-desc" style="margin-bottom:0;">
              Indicadores apurados pela <strong>data agendada do atendimento</strong>. Apenas valores marcados como pagos compõem a arrecadação.
            </p>
          </div>
          <div class="date-controls">
            <label for="dashboard-month-picker" class="sr-only">Selecionar mês e ano</label>
            <input type="month" id="dashboard-month-picker" value="<?= date('Y-m') ?>" />
            <button type="button" class="btn btn-ghost btn-sm" id="btn-refresh-dashboard">Atualizar</button>
          </div>
        </div>

        <div class="metrics-grid metrics-grid-6">
          <article class="metric-card">
            <span>Total de agendamentos</span>
            <strong id="dash-total">0</strong>
          </article>
          <article class="metric-card">
            <span>Confirmados (Futuros)</span>
            <strong id="dash-confirmed">0</strong>
          </article>
          <article class="metric-card">
            <span>Atendimentos concluídos</span>
            <strong id="dash-completed">0</strong>
          </article>
          <article class="metric-card">
            <span>Cancelamentos</span>
            <strong id="dash-cancelled">0</strong>
          </article>
          <article class="metric-card metric-highlight">
            <span>Valor arrecadado (Pago)</span>
            <strong id="dash-collected">R$ 0,00</strong>
          </article>
          <article class="metric-card">
            <span>Saldo restante a receber</span>
            <strong id="dash-projected">R$ 0,00</strong>
          </article>
        </div>

        <div class="panel-card">
          <h3>Movimentação do Mês</h3>
          <div id="dashboard-bookings-list" class="agenda-list" style="margin-top:1rem;"></div>
        </div>
      </section>

      <!-- TAB 2: AGENDA -->
      <section class="tab-panel" id="tab-agenda" hidden>
        <div class="toolbar">
          <div class="view-switcher" role="group" aria-label="Modo de visualização">
            <button type="button" class="switch-btn is-active" data-view="day">Dia</button>
            <button type="button" class="switch-btn" data-view="week">Semana</button>
          </div>

          <div class="date-controls">
            <button type="button" class="btn btn-ghost btn-sm" id="btn-prev-date">&lsaquo; Anterior</button>
            <input type="date" id="agenda-date-picker" value="<?= date('Y-m-d') ?>" aria-label="Selecionar data" />
            <button type="button" class="btn btn-ghost btn-sm" id="btn-today-date">Hoje</button>
            <button type="button" class="btn btn-ghost btn-sm" id="btn-next-date">Próximo &rsaquo;</button>
          </div>
        </div>

        <div class="metrics-grid">
          <article class="metric-card">
            <span>Confirmados</span>
            <strong id="metric-confirmed">0</strong>
          </article>
          <article class="metric-card">
            <span>Concluídos</span>
            <strong id="metric-completed">0</strong>
          </article>
          <article class="metric-card metric-highlight">
            <span>Arrecadado (Pago)</span>
            <strong id="metric-collected">R$ 0,00</strong>
          </article>
          <article class="metric-card">
            <span>Previsão / Cancelados</span>
            <strong id="metric-projected">R$ 0,00</strong>
          </article>
        </div>

        <p class="range-caption" id="agenda-range-caption"></p>
        <div id="agenda-list" class="agenda-list"></div>
      </section>

      <!-- TAB 2B: FINANCEIRO & PIX EFÍ -->
      <section class="tab-panel" id="tab-finance" hidden>
        <div class="toolbar">
          <div>
            <h2>Gestão Financeira &amp; Pix Efí</h2>
            <p class="panel-desc" style="margin-bottom:0;">
              Acompanhe pagamentos presenciais e antecipados via Pix, consulte cobranças na Efí e audite cada evento financeiro.
            </p>
          </div>
          <div class="date-controls">
            <input type="month" id="finance-month-filter" value="<?= date('Y-m') ?>" aria-label="Filtrar mês" />
            <select id="finance-role-filter" aria-label="Filtrar tipo de lançamento">
              <option value="">Sinal (20%) e Saldo (80%)</option>
              <option value="deposit">Apenas Sinal (20% Pix)</option>
              <option value="balance">Apenas Saldo (80% Atendimento)</option>
            </select>
            <select id="finance-status-filter" aria-label="Filtrar status financeiro">
              <option value="">Todos os status</option>
              <option value="pending">Pendente</option>
              <option value="partial">Parcial</option>
              <option value="paid">Pago</option>
              <option value="expired">Expirado</option>
              <option value="cancelled">Cancelado</option>
            </select>
            <button type="button" class="btn btn-ghost btn-sm" id="btn-refresh-finance">Atualizar</button>
          </div>
        </div>

        <div class="split-grid" style="margin-bottom:1.25rem;">
          <div class="panel-card">
            <h3>Integração Pix Efí Bank</h3>
            <p class="panel-desc">Credenciais e certificados permanecem exclusivamente no servidor (<code>.env</code>).</p>
            <div id="efi-config-box" class="blocks-list"></div>
          </div>

          <div class="panel-card">
            <h3>Webhook Pix Efí</h3>
            <p class="panel-desc">Registre a URL pública HTTPS na chave Pix configurada para confirmação automática.</p>
            <form id="efi-webhook-form" class="admin-form">
              <div class="field">
                <label for="efi-webhook-url">URL pública do endpoint</label>
                <input type="url" id="efi-webhook-url" placeholder="https://seudominio.com/webhooks/efi/pix" required />
              </div>
              <button type="submit" class="btn btn-outline">Registrar Webhook na Efí</button>
            </form>
          </div>
        </div>

        <div class="panel-card" style="margin-bottom:1.25rem;">
          <h3>Transações e Recebimentos</h3>
          <div id="finance-payments-list" class="agenda-list" style="margin-top:1rem;"></div>
        </div>

        <div class="panel-card">
          <h3>Histórico Imutável de Eventos Financeiros</h3>
          <p class="panel-desc">Registro auditável de notificações Webhook, operações do administrador e expirações do sistema.</p>
          <div id="finance-events-list" class="blocks-list"></div>
        </div>
      </section>

      <!-- TAB 3: BLOQUEIOS MANUAIS -->
      <section class="tab-panel" id="tab-blocks" hidden>
        <div class="split-grid">
          <div class="panel-card">
            <h2>Novo Bloqueio Manual</h2>
            <p class="panel-desc">Bloqueie feriados, folgas de dia inteiro ou compromissos em horários específicos.</p>

            <form id="block-form" class="admin-form">
              <div class="field">
                <label for="block-date">Data *</label>
                <input type="date" id="block-date" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required />
              </div>

              <label class="checkbox-field">
                <input type="checkbox" id="block-full-day" />
                <span>Bloquear o dia inteiro (folga / feriado)</span>
              </label>

              <div class="time-pair" id="block-time-pair">
                <div class="field">
                  <label for="block-start-time">Das</label>
                  <select id="block-start-time">
                    <?php foreach ($timeOptions as $t): ?>
                      <option value="<?= $t ?>" <?= $t === '12:30' ? 'selected' : '' ?>><?= $t ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>

                <div class="field">
                  <label for="block-end-time">Até</label>
                  <select id="block-end-time">
                    <?php foreach ($timeOptions as $t): ?>
                      <option value="<?= $t ?>" <?= $t === '14:30' ? 'selected' : '' ?>><?= $t ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
              </div>

              <div class="field">
                <label for="block-reason">Motivo (interno)</label>
                <input type="text" id="block-reason" placeholder="Ex.: Compromisso pessoal, Feriado, Curso" value="Indisponível" />
              </div>

              <button type="submit" class="btn btn-primary btn-block">Salvar Bloqueio</button>
            </form>
          </div>

          <div class="panel-card">
            <h2>Bloqueios Futuros Cadastrados</h2>
            <p class="panel-desc">Ao remover um bloqueio, os horários livres voltam a aparecer imediatamente no site.</p>
            <div id="blocks-list" class="blocks-list"></div>
          </div>
        </div>
      </section>

      <!-- TAB 4: CUPONS E CAMPANHAS SAZONAIS -->
      <section class="tab-panel" id="tab-campaigns" hidden>
        <div class="panel-card" id="campaigns-status-summary" style="margin-bottom:1.25rem;">
          <strong>Status do Tema Sazonal</strong>
          <p class="panel-desc" style="margin-bottom:0;">Carregando status atual...</p>
        </div>

        <div class="split-grid">
          <div class="panel-card">
            <h2 id="campaign-form-title">Nova Campanha / Cupom</h2>
            <p class="panel-desc">Configure descontos (não acumulativos: 1 cupom por reserva), período com hora e estética sazonal (Natal, Páscoa, Halloween etc.).</p>

            <form id="campaign-form" class="admin-form">
              <input type="hidden" id="camp-id" value="" />

              <div class="field">
                <label for="camp-name">Nome da campanha *</label>
                <input type="text" id="camp-name" placeholder="Ex.: Natal Iluminado 2026" required />
              </div>

              <div class="time-pair">
                <div class="field">
                  <label for="camp-code">Código do cupom (opcional)</label>
                  <input type="text" id="camp-code" placeholder="Ex.: NATAL15" style="text-transform:uppercase;" />
                </div>
                <div class="field">
                  <label for="camp-min-order">Pedido mínimo (R$)</label>
                  <input type="number" id="camp-min-order" step="0.01" min="0" value="0" />
                </div>
              </div>

              <div class="time-pair">
                <div class="field">
                  <label for="camp-discount-type">Tipo de desconto</label>
                  <select id="camp-discount-type">
                    <option value="percent">Percentual (%)</option>
                    <option value="fixed">Valor fixo (R$)</option>
                  </select>
                </div>
                <div class="field">
                  <label for="camp-discount-value">Valor do desconto</label>
                  <input type="number" id="camp-discount-value" step="0.01" min="0" value="10" />
                </div>
              </div>

              <div class="time-pair">
                <div class="field">
                  <label for="camp-starts-at">Início (Data/Hora — America/Sao_Paulo) *</label>
                  <input type="datetime-local" id="camp-starts-at" value="<?= date('Y-m-d\T00:00') ?>" required />
                </div>
                <div class="field">
                  <label for="camp-ends-at">Término (Data/Hora — America/Sao_Paulo) *</label>
                  <input type="datetime-local" id="camp-ends-at" value="<?= date('Y-m-t\T23:59') ?>" required />
                </div>
              </div>

              <div class="field">
                <label>Serviços elegíveis (deixe desmarcado para todos)</label>
                <div class="services-checklist" id="camp-services-checklist">
                  <?php foreach ($servicesList as $srv): ?>
                    <label class="checkbox-field">
                      <input type="checkbox" class="js-camp-service" value="<?= (int) $srv['id'] ?>" />
                      <span><?= htmlspecialchars($srv['name'], ENT_QUOTES, 'UTF-8') ?></span>
                    </label>
                  <?php endforeach; ?>
                </div>
              </div>

              <div class="field">
                <label for="camp-rules">Regras / Observações exibidas à cliente</label>
                <textarea id="camp-rules" rows="2" placeholder="Ex.: Válido para agendamentos realizados até o fim da campanha. Não acumulativo."></textarea>
              </div>

              <hr style="border:none;border-top:1px solid var(--border);" />

              <div class="time-pair">
                <div class="field">
                  <label for="camp-theme">Estética Sazonal do Site</label>
                  <select id="camp-theme">
                    <option value="default">Padrão (Lilás, Rosa &amp; Roxo)</option>
                    <option value="natal">Natal (Vermelho, Preto, Branco, Neve &amp; Gorros)</option>
                    <option value="pascoa">Páscoa (Azul, Branco, Laranja, Ovos &amp; Coelho)</option>
                    <option value="halloween">Halloween (Preto, Laranja, Dourado, Abóboras &amp; Morcegos)</option>
                    <option value="festa_junina">Festa Junina</option>
                    <option value="custom">Personalizado</option>
                  </select>
                </div>
                <div class="field">
                  <label for="camp-activation-mode">Modo de Ativação</label>
                  <select id="camp-activation-mode">
                    <option value="scheduled">Programada pelo período</option>
                    <option value="manual">Manual imediata</option>
                  </select>
                </div>
              </div>

              <div class="field">
                <label for="camp-banner-text">Texto curto opcional do banner sazonal</label>
                <input type="text" id="camp-banner-text" placeholder="Ex.: Campanha Especial de Natal — Use o cupom NATAL15!" />
              </div>

              <div class="time-pair">
                <div class="field">
                  <label for="camp-theme-start">Exibir tema de (opcional)</label>
                  <input type="datetime-local" id="camp-theme-start" />
                </div>
                <div class="field">
                  <label for="camp-theme-end">Exibir tema até (opcional)</label>
                  <input type="datetime-local" id="camp-theme-end" />
                </div>
              </div>

              <div class="time-pair">
                <div class="field">
                  <label for="camp-decor-density">Decoração nos cards do portfólio</label>
                  <select id="camp-decor-density">
                    <option value="standard">Padrão (~7 cards selecionados)</option>
                    <option value="low">Baixa (~4 cards selecionados)</option>
                    <option value="off">Desligada (somente tema global)</option>
                  </select>
                </div>
                <div class="field">
                  <label for="camp-anim-intensity">Animações sazonais</label>
                  <select id="camp-anim-intensity">
                    <option value="standard">Padrão (neve / coelho / morcegos)</option>
                    <option value="low">Baixa (menos elementos)</option>
                    <option value="off">Desligada (somente detalhes estáticos)</option>
                  </select>
                </div>
              </div>

              <div class="time-pair">
                <div class="field">
                  <label for="camp-accent">Cor principal (opcional)</label>
                  <input type="text" id="camp-accent" placeholder="#8F2430" />
                </div>
                <div class="field">
                  <label for="camp-banner-bg">Cor do banner (opcional)</label>
                  <input type="text" id="camp-banner-bg" placeholder="#6B1B25" />
                </div>
              </div>

              <label class="checkbox-field">
                <input type="checkbox" id="camp-active" checked />
                <span>Campanha ativada (publicar conforme modo/período)</span>
              </label>

              <div class="form-actions-row" style="flex-wrap:wrap;">
                <button type="submit" class="btn btn-primary">Salvar Campanha</button>
                <a href="#" target="_blank" rel="noopener noreferrer" class="btn btn-outline" id="btn-preview-campaign-form" hidden>
                  Pré-visualizar Tema
                </a>
                <button type="button" class="btn btn-ghost" id="btn-reset-campaign-form">Limpar</button>
              </div>
            </form>
          </div>

          <div class="panel-card">
            <h2>Campanhas &amp; Temas Cadastrados</h2>
            <p class="panel-desc">Use <strong>Prévia</strong> para testar o tema antes de publicar. Períodos conflitantes de temas ativos são bloqueados automaticamente.</p>
            <div id="campaigns-list" class="blocks-list"></div>
          </div>
        </div>
      </section>

      <!-- TAB 5: DEPOIMENTOS DO PORTFÓLIO -->
      <section class="tab-panel" id="tab-testimonials" hidden>
        <div class="split-grid">
          <div class="panel-card">
            <h2 id="testimonial-form-title">Novo Depoimento</h2>
            <p class="panel-desc">
              Cadastre apenas relatos reais enviados por suas clientes. Mantenha como rascunho até confirmar a autorização de divulgação.
            </p>

            <form id="testimonial-form" class="admin-form">
              <input type="hidden" id="test-id" value="" />

              <div class="field">
                <label for="test-portfolio">Foto do Portfólio *</label>
                <select id="test-portfolio" required>
                  <?php foreach ($portfolioCatalog as $item): ?>
                    <option value="<?= htmlspecialchars($item['key'], ENT_QUOTES, 'UTF-8') ?>">
                      <?= htmlspecialchars($item['title'] . ' (' . $item['category'] . ')', ENT_QUOTES, 'UTF-8') ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>

              <div class="field">
                <label for="test-service">Serviço associado</label>
                <select id="test-service">
                  <option value="">Nenhum / Geral</option>
                  <?php foreach ($servicesList as $srv): ?>
                    <option value="<?= (int) $srv['id'] ?>"><?= htmlspecialchars($srv['name'], ENT_QUOTES, 'UTF-8') ?></option>
                  <?php endforeach; ?>
                </select>
              </div>

              <div class="field">
                <label for="test-client-name">Nome curto ou identificação anonimizada (opcional)</label>
                <input type="text" id="test-client-name" placeholder="Ex.: Mariana S. ou Cliente M." maxlength="100" />
              </div>

              <div class="field">
                <label for="test-quote">Feedback real da cliente *</label>
                <textarea id="test-quote" rows="3" maxlength="600" placeholder="Transcreva exatamente o feedback recebido..." required></textarea>
              </div>

              <label class="checkbox-field">
                <input type="checkbox" id="test-consent" />
                <span>Confirmo que obtive autorização da cliente para divulgar este relato</span>
              </label>

              <label class="checkbox-field">
                <input type="checkbox" id="test-published" />
                <span>Publicar na galeria do site (desmarcado = rascunho oculto)</span>
              </label>

              <div class="form-actions-row">
                <button type="submit" class="btn btn-primary">Salvar Depoimento</button>
                <button type="button" class="btn btn-ghost" id="btn-reset-testimonial-form">Limpar</button>
              </div>
            </form>
          </div>

          <div class="panel-card">
            <h2>Depoimentos Cadastrados</h2>
            <div id="testimonials-list" class="blocks-list"></div>
          </div>
        </div>
      </section>

      <!-- TAB 6: SERVIÇOS -->
      <section class="tab-panel" id="tab-services" hidden>
        <div class="split-grid">
          <div class="panel-card">
            <h2 id="service-form-title">Adicionar / Editar Serviço</h2>
            <form id="service-form" class="admin-form">
              <input type="hidden" id="srv-id" value="" />

              <div class="field">
                <label for="srv-name">Nome do serviço *</label>
                <input type="text" id="srv-name" required />
              </div>

              <div class="time-pair">
                <div class="field">
                  <label for="srv-category">Categoria *</label>
                  <select id="srv-category">
                    <option value="Extensão de Cílios">Extensão de Cílios</option>
                    <option value="Manutenção">Manutenção</option>
                    <option value="Sobrancelhas & Lifting">Sobrancelhas &amp; Lifting</option>
                  </select>
                </div>

                <div class="field">
                  <label for="srv-badge">Selo (opcional)</label>
                  <input type="text" id="srv-badge" placeholder="Ex.: Mais pedido" />
                </div>
              </div>

              <div class="time-pair">
                <div class="field">
                  <label for="srv-duration">Duração (múltiplos de 30 min) *</label>
                  <select id="srv-duration">
                    <option value="30">30 min</option>
                    <option value="60">1h (60 min)</option>
                    <option value="90">1h 30min (90 min)</option>
                    <option value="120" selected>2h (120 min)</option>
                    <option value="150">2h 30min (150 min)</option>
                    <option value="180">3h (180 min)</option>
                    <option value="210">3h 30min (210 min)</option>
                    <option value="240">4h (240 min)</option>
                  </select>
                </div>

                <div class="field">
                  <label for="srv-price">Valor (R$) *</label>
                  <input type="number" id="srv-price" step="0.01" min="0" required />
                </div>
              </div>

              <div class="field">
                <label for="srv-description">Descrição *</label>
                <textarea id="srv-description" rows="3" required></textarea>
              </div>

              <div class="form-actions-row">
                <button type="submit" class="btn btn-primary">Salvar Serviço</button>
                <button type="button" class="btn btn-ghost" id="btn-reset-service-form">Limpar</button>
              </div>
            </form>
          </div>

          <div class="panel-card">
            <h2>Catálogo Atual</h2>
            <div id="admin-services-list" class="admin-services-list"></div>
          </div>
        </div>
      </section>

      <!-- TAB 7: NOTIFICAÇÕES GMAIL -->
      <section class="tab-panel" id="tab-gmail" hidden>
        <div class="split-grid">
          <div class="panel-card">
            <h2>Integração Oficial Gmail API</h2>
            <p class="panel-desc">
              Envia notificações automáticas após confirmação, cancelamento ou reativação. Falhas de e-mail nunca cancelam ou desfazem agendamentos.
            </p>
            <div id="gmail-status-box" class="blocks-list"></div>

            <div class="form-actions-row" style="margin-top:1.25rem; flex-wrap:wrap;">
              <a href="admin?gmail_oauth=start" class="btn btn-outline" id="btn-gmail-oauth">
                Conectar / Gerar Refresh Token Google
              </a>
              <button type="button" class="btn btn-primary" id="btn-gmail-test">
                Enviar E-mail de Teste
              </button>
            </div>
          </div>

          <div class="panel-card">
            <h2>Histórico Recente de Envios</h2>
            <p class="panel-desc">Registros seguros (sem tokens ou credenciais).</p>
            <div id="gmail-logs-list" class="blocks-list"></div>
          </div>
        </div>
      </section>
    </main>

    <!-- Modal de Pagamento do Saldo Restante (80%) -->
    <div class="admin-modal" id="payment-modal" role="dialog" aria-modal="true" aria-labelledby="payment-modal-title" hidden>
      <div class="admin-modal-backdrop" data-close-payment-modal></div>
      <div class="admin-modal-card">
        <h3 id="payment-modal-title">Registrar pagamento do saldo</h3>
        <p class="panel-desc" id="payment-modal-subtitle"></p>

        <form id="payment-modal-form" class="admin-form">
          <input type="hidden" id="pay-booking-id" />

          <div class="balance-summary-box" id="pay-balance-summary"></div>

          <div class="time-pair" id="pay-amount-row">
            <div class="field">
              <label for="pay-amount">Valor recebido agora (R$) *</label>
              <input type="number" id="pay-amount" step="0.01" min="0.01" required />
            </div>
            <div class="field">
              <label for="pay-method">Forma de pagamento *</label>
              <select id="pay-method" required>
                <option value="pix">Pix Presencial</option>
                <option value="credit_card">Cartão de Crédito</option>
                <option value="debit_card">Cartão de Débito</option>
                <option value="cash">Dinheiro</option>
              </select>
            </div>
          </div>

          <div class="field">
            <label for="pay-tx-ref">Identificação da transação / NSU (opcional)</label>
            <input type="text" id="pay-tx-ref" maxlength="120" placeholder="Ex.: NSU cartão ou ID Pix presencial" />
          </div>

          <div class="field">
            <label for="pay-notes">Observação financeira (opcional)</label>
            <input type="text" id="pay-notes" maxlength="255" placeholder="Ex.: Pagamento parcial / quitação no atendimento" />
          </div>

          <label class="checkbox-field">
            <input type="checkbox" id="pay-mark-completed" checked />
            <span>Marcar atendimento como concluído após registrar</span>
          </label>

          <div class="form-actions-row">
            <button type="button" class="btn btn-ghost" data-close-payment-modal>Cancelar</button>
            <button type="submit" class="btn btn-primary">Registrar Pagamento do Saldo</button>
          </div>
        </form>
      </div>
    </div>

    <script>
      window.__ADMIN_BOOTSTRAP__ = {
        csrfToken: <?= json_encode($csrfToken, JSON_UNESCAPED_UNICODE) ?>,
        today: <?= json_encode(date('Y-m-d'), JSON_UNESCAPED_UNICODE) ?>,
        currentMonth: <?= json_encode(date('Y-m'), JSON_UNESCAPED_UNICODE) ?>
      };
    </script>
    <script src="assets/js/admin.js"></script>
  <?php endif; ?>
</body>
</html>

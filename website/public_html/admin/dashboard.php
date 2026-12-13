<?php
declare(strict_types=1);

/**
 * ROTINABOOT ULTIMATE — Admin Dashboard Shell (All 15 Sidebar Sections)
 */
require_once dirname(__DIR__) . '/includes/functions.php';
$user = rb_require_admin(false);
$csrf = rb_csrf_token();
?>
<!doctype html>
<html lang="pt">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Painel Administrativo — RotinaBoot Ultimate</title>
  <link rel="icon" href="/favicon.ico" sizes="48x48">
  <link rel="icon" type="image/svg+xml" href="/assets/icons/favicon.svg?v=20261213">
  <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/assets/css/admin.css?v=20261208">
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js" defer></script>
</head>
<body>
<div class="rb-adm-shell">
  <!-- SIDEBAR (15 Secções Obrigatórias) -->
  <aside class="rb-sidebar" id="rbSidebar">
    <div class="rb-sidebar-head">
      <img src="/assets/images/logo.svg" alt="RotinaBoot" width="155">
      <button type="button" class="rb-menu-btn" id="rbSidebarClose" style="padding:4px 8px">&times;</button>
    </div>
    <nav class="rb-sidebar-nav" aria-label="Menu administrativo">
      <button class="rb-side-item active" data-section="dashboard">1. Dashboard</button>
      <button class="rb-side-item" data-section="statistics">2. Estatísticas</button>
      <button class="rb-side-item" data-section="visits">3. Visitas</button>
      <button class="rb-side-item" data-section="downloads">4. Downloads</button>
      <button class="rb-side-item" data-section="versions">5. Gestão de versões</button>
      <button class="rb-side-item" data-section="sessions">6. Sessões ativas</button>
      <button class="rb-side-item" data-section="logins">7. Histórico de logins</button>
      <button class="rb-side-item" data-section="wordpress">8. WordPress</button>
      <button class="rb-side-item" data-section="contacts">9. Mensagens de contacto <span class="rb-side-badge" id="badgeNewMsgs" style="display:none">0</span></button>
      <button class="rb-side-item" data-section="security">10. Segurança</button>
      <button class="rb-side-item" data-section="settings">11. Configurações</button>
      <button class="rb-side-item" data-section="users">12. Utilizadores</button>
      <button class="rb-side-item" data-section="logs">13. Logs do sistema</button>
      <button class="rb-side-item" data-section="backup">14. Backup</button>
      <a class="rb-side-item danger" href="/painel.php?view=logout">15. Terminar sessão</a>
    </nav>
  </aside>

  <!-- MAIN AREA -->
  <div class="rb-adm-main">
    <header class="rb-topbar">
      <div style="display:flex;align-items:center;gap:12px">
        <button type="button" class="rb-menu-btn" id="rbMenuOpen">☰</button>
        <h1 id="rbViewTitle">Dashboard</h1>
      </div>
      <div class="rb-topbar-right">
        <span class="rb-badge blue"><?= rb_e($user['username']) ?> (<?= rb_e($user['role']) ?>)</span>
        <span class="rb-badge green" title="IP Público Autorizado"><?= rb_e(rb_client_ip()) ?></span>
        <a href="/" target="_blank" class="rb-adm-btn outline sm">Ver Website ↗</a>
      </div>
    </header>

    <main class="rb-adm-content">
      <!-- 1. DASHBOARD -->
      <section class="rb-view active" id="view-dashboard">
        <div class="rb-filters-bar">
          <select id="dashPeriod">
            <option value="today">Hoje</option>
            <option value="7d">Últimos 7 dias</option>
            <option value="30d" selected>Últimos 30 dias</option>
            <option value="90d">Últimos 90 dias</option>
            <option value="year">Este ano</option>
            <option value="custom">Personalizado</option>
          </select>
          <input type="date" id="dashFrom" style="display:none">
          <input type="date" id="dashTo" style="display:none">
          <button type="button" class="rb-adm-btn primary sm" id="dashApply">Atualizar</button>
          <div style="margin-left:auto;display:flex;gap:8px;flex-wrap:wrap">
            <a href="/api/admin?action=export_report_pdf&scope=daily" target="_blank" class="rb-adm-btn outline sm">Relatório Diário (PDF)</a>
            <a href="/api/admin?action=export_report_pdf&scope=weekly" target="_blank" class="rb-adm-btn outline sm">Semanal (PDF)</a>
            <a href="/api/admin?action=export_report_pdf&scope=monthly" target="_blank" class="rb-adm-btn outline sm">Mensal (PDF)</a>
          </div>
        </div>

        <div id="dashAlerts"></div>
        <div class="rb-kpi-grid" id="dashKpis"></div>

        <div class="rb-charts-grid">
          <div class="rb-panel-card">
            <div class="rb-panel-head"><h3>Evolução de Visitas</h3></div>
            <div class="rb-chart-wrap"><canvas id="chartVisits"></canvas></div>
          </div>
          <div class="rb-panel-card">
            <div class="rb-panel-head"><h3>Evolução de Downloads (Windows vs macOS)</h3></div>
            <div class="rb-chart-wrap"><canvas id="chartDownloads"></canvas></div>
          </div>
          <div class="rb-panel-card">
            <div class="rb-panel-head"><h3>Comparação Windows / macOS</h3></div>
            <div class="rb-chart-wrap"><canvas id="chartPlatform"></canvas></div>
          </div>
          <div class="rb-panel-card">
            <div class="rb-panel-head"><h3>Visitas por País</h3></div>
            <div class="rb-chart-wrap"><canvas id="chartCountry"></canvas></div>
          </div>
        </div>
      </section>

      <!-- 2. ESTATÍSTICAS -->
      <section class="rb-view" id="view-statistics">
        <div class="rb-panel-card">
          <div class="rb-panel-head">
            <h2>Estatísticas Detalhadas e Relatórios</h2>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
              <a href="/api/admin?action=export_csv&dataset=visits&period=30d" class="rb-adm-btn outline sm">Exportar Visitas CSV</a>
              <a href="/api/admin?action=export_csv&dataset=downloads&period=30d" class="rb-adm-btn outline sm">Exportar Downloads CSV</a>
              <a href="/api/admin?action=export_report_pdf&scope=monthly" target="_blank" class="rb-adm-btn orange sm">Exportar Relatório PDF</a>
            </div>
          </div>
          <div class="rb-charts-grid">
            <div><h3 style="margin:0 0 10px;font-size:.95rem">Distribuição de Sistemas Operativos</h3><div class="rb-chart-wrap"><canvas id="chartOs"></canvas></div></div>
            <div><h3 style="margin:0 0 10px;font-size:.95rem">Distribuição de Navegadores</h3><div class="rb-chart-wrap"><canvas id="chartBrowser"></canvas></div></div>
          </div>
        </div>
      </section>

      <!-- 3. VISITAS -->
      <section class="rb-view" id="view-visits">
        <div class="rb-panel-card">
          <div class="rb-panel-head">
            <h2>Registo de Visitas</h2>
            <div class="rb-filters-bar" style="margin:0">
              <input type="text" id="visitsSearch" placeholder="Pesquisar país, cidade, OS, IP...">
              <button type="button" class="rb-adm-btn primary sm" id="visitsFilterBtn">Pesquisar</button>
              <a href="/api/admin?action=export_csv&dataset=visits&period=90d" class="rb-adm-btn outline sm">CSV</a>
            </div>
          </div>
          <div class="rb-table-wrap">
            <table class="rb-table">
              <thead><tr><th>Data/Hora</th><th>País / Cidade</th><th>IP Público</th><th>SO / Navegador</th><th>Dispositivo</th><th>Página</th><th>Referenciador</th><th>Analítico</th></tr></thead>
              <tbody id="visitsTbody"></tbody>
            </table>
          </div>
          <div id="visitsPager" style="margin-top:12px;display:flex;gap:8px;align-items:center"></div>
        </div>
      </section>

      <!-- 4. DOWNLOADS -->
      <section class="rb-view" id="view-downloads">
        <div class="rb-panel-card">
          <div class="rb-panel-head">
            <h2>Monitorização de Downloads</h2>
            <div class="rb-filters-bar" style="margin:0">
              <select id="dlPlatformFilter"><option value="">Todas as plataformas</option><option value="windows">Windows</option><option value="macos">macOS</option></select>
              <select id="dlStatusFilter"><option value="">Todos os estados</option><option value="completed">Concluído</option><option value="initiated">Iniciado</option><option value="aborted">Interrompido</option></select>
              <button type="button" class="rb-adm-btn primary sm" id="dlFilterBtn">Filtrar</button>
              <a href="/api/admin?action=export_csv&dataset=downloads&period=90d" class="rb-adm-btn outline sm">CSV</a>
            </div>
          </div>
          <div class="rb-table-wrap">
            <table class="rb-table">
              <thead><tr><th>Data/Hora</th><th>Plataforma</th><th>Versão / Ficheiro</th><th>Estado</th><th>Transferido</th><th>IP / País</th><th>SO / Navegador</th></tr></thead>
              <tbody id="dlTbody"></tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- 5. GESTÃO DE VERSÕES -->
      <section class="rb-view" id="view-versions">
        <div class="rb-panel-card">
          <div class="rb-panel-head"><h2>Carregar Nova Versão (Upload Seguro por Blocos)</h2></div>
          <form id="versionUploadForm">
            <div class="rb-form-grid-3">
              <div class="rb-adm-field">
                <label>Plataforma</label>
                <select name="platform" required>
                  <option value="windows">RotinaBoot (Windows .exe)</option>
                  <option value="macos">RotinaBoot para macOS (.exe / .dmg / .pkg)</option>
                </select>
              </div>
              <div class="rb-adm-field">
                <label>Número da Versão</label>
                <input name="version_number" type="text" required placeholder="Ex.: 1.2.2">
              </div>
              <div class="rb-adm-field">
                <label>Data de Publicação</label>
                <input name="release_date" type="date" value="<?= date('Y-m-d') ?>" required>
              </div>
            </div>
            <div class="rb-form-grid-2">
              <div class="rb-adm-field">
                <label>Ficheiro Executável / Instalador</label>
                <input name="binary_file" id="versionFileInput" type="file" required>
              </div>
              <div class="rb-adm-field">
                <label>Descrição da Atualização</label>
                <input name="release_notes" type="text" placeholder="Ex.: Bypass Windows 11 onboarding e correções USB">
              </div>
            </div>
            <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px">
              <label style="display:flex;align-items:center;gap:8px;font-size:.85rem;font-weight:600">
                <input type="checkbox" name="set_active" checked> Ativar imediatamente como versão pública para download
              </label>
              <button type="submit" id="btnUploadVersion" class="rb-adm-btn orange">Carregar e Calcular SHA-256</button>
            </div>
            <div id="uploadProgressWrap" style="display:none;margin-top:12px">
              <div id="uploadProgressText" style="font-size:.82rem;font-weight:700;color:var(--adm-blue)">A enviar...</div>
              <div class="rb-progress-bar"><div class="rb-progress-fill" id="uploadProgressFill"></div></div>
            </div>
          </form>
        </div>

        <div class="rb-panel-card">
          <div class="rb-panel-head"><h2>Histórico de Versões</h2></div>
          <div class="rb-table-wrap">
            <table class="rb-table">
              <thead><tr><th>Plataforma</th><th>Versão</th><th>Ficheiro / Tamanho</th><th>SHA-256</th><th>Data</th><th>Estado</th><th>Ações</th></tr></thead>
              <tbody id="versionsTbody"></tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- 6. SESSÕES ATIVAS -->
      <section class="rb-view" id="view-sessions">
        <div class="rb-panel-card">
          <div class="rb-panel-head">
            <h2>Sessões Ativas <span style="font-size:.76rem;color:var(--adm-muted);font-weight:600">(atualização automática a cada 20s)</span></h2>
            <button type="button" class="rb-adm-btn danger sm" id="btnTerminateAllSessions">Terminar Todas as Outras Sessões</button>
          </div>
          <div class="rb-filters-bar">
            <input type="text" id="sessUserFilter" placeholder="Filtrar utilizador">
            <input type="text" id="sessIpFilter" placeholder="Filtrar IP">
            <input type="date" id="sessDateFilter">
            <label style="font-size:.82rem;display:flex;align-items:center;gap:6px"><input type="checkbox" id="sessOnlyActive" checked> Apenas ativas</label>
            <button type="button" class="rb-adm-btn primary sm" id="sessFilterBtn">Filtrar</button>
          </div>
          <div class="rb-table-wrap">
            <table class="rb-table">
              <thead><tr><th>Utilizador</th><th>Origem</th><th>Computador</th><th>IP Público</th><th>IP Privado</th><th>País / Cidade</th><th>Início</th><th>Última Atividade</th><th>Estado</th><th>Ações</th></tr></thead>
              <tbody id="sessionsTbody"></tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- 7. HISTÓRICO DE LOGINS -->
      <section class="rb-view" id="view-logins">
        <div class="rb-panel-card">
          <div class="rb-panel-head">
            <h2>Histórico de Autenticações (Painel + WordPress)</h2>
            <div class="rb-filters-bar" style="margin:0">
              <select id="logSourceFilter"><option value="">Todas as origens</option><option value="panel">Painel Admin</option><option value="wordpress">WordPress wp-admin</option></select>
              <input type="text" id="logUserFilter" placeholder="Utilizador">
              <input type="text" id="logIpFilter" placeholder="IP">
              <button type="button" class="rb-adm-btn primary sm" id="logFilterBtn">Filtrar</button>
            </div>
          </div>
          <div class="rb-table-wrap">
            <table class="rb-table">
              <thead><tr><th>Data/Hora</th><th>Origem</th><th>Evento</th><th>Utilizador</th><th>IP Público</th><th>Localização</th><th>SO / Navegador</th><th>Detalhes</th></tr></thead>
              <tbody id="loginsTbody"></tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- 8. WORDPRESS -->
      <section class="rb-view" id="view-wordpress">
        <div class="rb-panel-card">
          <div class="rb-panel-head"><h2>Monitorização WordPress (wp-admin)</h2></div>
          <div id="wpStatusBox" style="margin-bottom:14px"></div>
          <div class="rb-table-wrap">
            <table class="rb-table">
              <thead><tr><th>Data/Hora</th><th>Evento</th><th>Utilizador</th><th>IP Público</th><th>SO / Navegador</th><th>Localização</th><th>Detalhes</th></tr></thead>
              <tbody id="wpTbody"></tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- 9. MENSAGENS DE CONTACTO -->
      <section class="rb-view" id="view-contacts">
        <div class="rb-panel-card">
          <div class="rb-panel-head">
            <h2>Mensagens de Contacto</h2>
            <div class="rb-filters-bar" style="margin:0">
              <input type="text" id="conSearch" placeholder="Nome ou email...">
              <select id="conStatus"><option value="">Todos estados</option><option value="nova">Nova</option><option value="em_tratamento">Em tratamento</option><option value="respondida">Respondida</option></select>
              <input type="date" id="conDate">
              <button type="button" class="rb-adm-btn primary sm" id="conFilterBtn">Filtrar</button>
              <a href="/api/admin?action=export_csv&dataset=contacts" class="rb-adm-btn outline sm">Exportar CSV</a>
            </div>
          </div>
          <div class="rb-table-wrap">
            <table class="rb-table">
              <thead><tr><th>Data</th><th>Remetente</th><th>Telefone</th><th>Mensagem</th><th>SMTP</th><th>Estado</th><th>Ação</th></tr></thead>
              <tbody id="contactsTbody"></tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- 10. SEGURANÇA & SAÚDE DO SISTEMA -->
      <section class="rb-view" id="view-security">
        <div class="rb-panel-card">
          <div class="rb-panel-head"><h2>Saúde do Sistema</h2></div>
          <div class="rb-kpi-grid" id="healthGrid"></div>
        </div>
        <div class="rb-panel-card">
          <div class="rb-panel-head"><h2>Alertas & Eventos de Segurança</h2></div>
          <div id="secAlertsBox"></div>
          <div class="rb-table-wrap">
            <table class="rb-table">
              <thead><tr><th>Data/Hora</th><th>Severidade</th><th>Evento</th><th>IP</th><th>Utilizador</th><th>Detalhes</th><th>Estado</th></tr></thead>
              <tbody id="secTbody"></tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- 11. CONFIGURAÇÕES & SMTP -->
      <section class="rb-view" id="view-settings">
        <div class="rb-panel-card">
          <div class="rb-panel-head"><h2>Configurações Gerais, IP e SMTP Autenticado</h2></div>
          <form id="settingsForm">
            <div class="rb-form-grid-2">
              <div class="rb-adm-field"><label>Email de Contacto / Destino</label><input name="contact_email" type="email" required></div>
              <div class="rb-adm-field"><label>Telefone de Contacto</label><input name="contact_phone" type="text" required></div>
              <div class="rb-adm-field"><label>Número MB WAY (Donativos)</label><input name="mbway_number" type="text" required></div>
              <div class="rb-adm-field"><label>IBAN (Transferência Bancária)</label><input name="bank_iban" type="text" required></div>
              <div class="rb-adm-field"><label>Versão Política de Cookies/Privacidade</label><input name="policy_version" type="text" required></div>
              <div class="rb-adm-field"><label>Retenção de Backups (dias)</label><input name="backup_retention_days" type="number" min="1" max="365"></div>
            </div>
            <div class="rb-adm-field">
              <label>IPs Autorizados para o Painel (separados por vírgula — IP atual nunca é removido)</label>
              <input name="allowed_admin_ips" type="text" placeholder="176.78.194.8">
            </div>
            <div class="rb-adm-field">
              <label>Google Search Console — Código de Verificação (opcional, apenas o valor de content="...")</label>
              <input name="google_site_verification" type="text" placeholder="Ex.: xYz123AbC... (obtido em search.google.com/search-console)">
            </div>

            <h3 style="margin:20px 0 10px;color:var(--adm-blue);font-size:.98rem">Envio de Email e Servidor SMTP (guardado fora de public_html)</h3>
            <div class="rb-adm-alert info" style="font-size:.8rem;margin-bottom:14px">
              <strong>Nota do alojamento (ns62.w4u.pt):</strong> O servidor bloqueia/interceta ligações SMTP externas diretas para Microsoft 365/Outlook na porta 587, mas o IP do servidor (<code>213.58.193.162</code>) está autorizado no registo SPF de <code>calculorotina.com</code>. Utilize <strong>SMTP + Fallback Exim/Sendmail Local</strong> ou <strong>Envio Local do Servidor</strong> para entrega imediata em <code>pedro@calculorotina.com</code>.
            </div>
            <div class="rb-adm-field">
              <label>Modo de Envio de Email</label>
              <select name="smtp_mode">
                <option value="smtp_fallback">SMTP Autenticado + Fallback Automático Exim/Sendmail Local (Recomendado)</option>
                <option value="sendmail">Envio Local do Servidor (Exim / Sendmail — SPF autorizado)</option>
                <option value="smtp">Apenas SMTP Autenticado</option>
              </select>
            </div>
            <div class="rb-form-grid-3">
              <div class="rb-adm-field"><label>Host SMTP</label><input name="smtp_host" type="text" placeholder="mail.calculorotina.com"></div>
              <div class="rb-adm-field"><label>Porta</label><input name="smtp_port" type="number" value="587"></div>
              <div class="rb-adm-field"><label>Encriptação</label><select name="smtp_encryption"><option value="tls">STARTTLS (587)</option><option value="ssl">SSL/TLS (465)</option><option value="none">Nenhuma</option></select></div>
            </div>
            <div class="rb-form-grid-3">
              <div class="rb-adm-field"><label>Utilizador SMTP</label><input name="smtp_username" type="text" placeholder="pedro@calculorotina.com" autocomplete="off"></div>
              <div class="rb-adm-field"><label>Password SMTP <span id="smtpPassHint" style="color:var(--adm-green);font-weight:700"></span></label><input name="smtp_password" type="password" autocomplete="new-password" placeholder="Introduza a password SMTP"></div>
              <div class="rb-adm-field"><label>Email Remetente (From)</label><input name="smtp_from_email" type="email" placeholder="pedro@calculorotina.com"></div>
            </div>
            <div style="display:flex;flex-direction:column;gap:8px;margin-top:6px;margin-bottom:14px">
              <label style="display:flex;align-items:center;gap:8px;font-size:.86rem;font-weight:700"><input type="checkbox" name="smtp_enabled"> Ativar envio de emails do formulário de contacto</label>
              <label style="display:flex;align-items:center;gap:8px;font-size:.82rem;color:var(--adm-muted)"><input type="checkbox" name="smtp_allow_self_signed"> Tolerar divergência de certificado TLS do servidor de alojamento</label>
            </div>
            <div style="display:flex;align-items:center;justify-content:flex-end;flex-wrap:wrap;gap:10px">
              <button type="button" id="btnSmtpTest" class="rb-adm-btn outline">Testar Envio de Email</button>
              <button type="submit" class="rb-adm-btn primary">Guardar Configurações</button>
            </div>
          </form>
        </div>
      </section>

      <!-- 12. UTILIZADORES -->
      <section class="rb-view" id="view-users">
        <div class="rb-form-grid-2">
          <div class="rb-panel-card">
            <div class="rb-panel-head"><h2>Criar Novo Utilizador</h2></div>
            <form id="createUserForm">
              <div class="rb-adm-field"><label>Username</label><input name="username" required></div>
              <div class="rb-adm-field"><label>Email</label><input name="email" type="email" required></div>
              <div class="rb-adm-field"><label>Nome Completo</label><input name="full_name"></div>
              <div class="rb-form-grid-2">
                <div class="rb-adm-field"><label>Perfil</label><select name="role"><option value="admin">Admin</option><option value="superadmin">Superadmin</option><option value="viewer">Leitura</option></select></div>
                <div class="rb-adm-field"><label>Password inicial (min. 8)</label><input name="password" type="password" required minlength="8"></div>
              </div>
              <button type="submit" class="rb-adm-btn primary">Criar Utilizador</button>
            </form>
          </div>
          <div class="rb-panel-card">
            <div class="rb-panel-head"><h2>Alterar Minha Palavra-passe</h2></div>
            <form id="ownPassForm">
              <div class="rb-adm-field"><label>Palavra-passe atual</label><input name="current_password" type="password" required></div>
              <div class="rb-adm-field"><label>Nova palavra-passe (maiúsc., minúsc., nº)</label><input name="new_password" type="password" required minlength="8"></div>
              <button type="submit" class="rb-adm-btn orange">Atualizar Palavra-passe</button>
            </form>
          </div>
        </div>
        <div class="rb-panel-card">
          <div class="rb-panel-head"><h2>Utilizadores Registados</h2></div>
          <div class="rb-table-wrap">
            <table class="rb-table">
              <thead><tr><th>Utilizador</th><th>Email</th><th>Perfil</th><th>Estado</th><th>Último Login</th><th>Ações</th></tr></thead>
              <tbody id="usersTbody"></tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- 13. LOGS DO SISTEMA -->
      <section class="rb-view" id="view-logs">
        <div class="rb-panel-card">
          <div class="rb-panel-head"><h2>Registo de Auditoria Administrativa</h2></div>
          <div class="rb-table-wrap">
            <table class="rb-table">
              <thead><tr><th>Data/Hora</th><th>Utilizador</th><th>Ação</th><th>Entidade</th><th>IP</th><th>Detalhes</th></tr></thead>
              <tbody id="auditTbody"></tbody>
            </table>
          </div>
        </div>
        <div class="rb-panel-card">
          <div class="rb-panel-head"><h2>Ficheiros de Log (Armazenamento Privado)</h2></div>
          <div class="rb-form-grid-2">
            <div><h4 style="margin:0 0 6px">security.log</h4><div class="rb-code-log" id="logFileSecurity">—</div></div>
            <div><h4 style="margin:0 0 6px">smtp.log</h4><div class="rb-code-log" id="logFileSmtp">—</div></div>
          </div>
        </div>
      </section>

      <!-- 14. BACKUP -->
      <section class="rb-view" id="view-backup">
        <div class="rb-panel-card">
          <div class="rb-panel-head">
            <h2>Backups da Base de Dados e Configurações</h2>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
              <button type="button" class="rb-adm-btn outline sm" id="btnBackupDb">Criar Backup BD (.SQL)</button>
              <button type="button" class="rb-adm-btn orange sm" id="btnBackupFull">Criar Backup Completo (.ZIP)</button>
            </div>
          </div>
          <p style="font-size:.84rem;color:var(--adm-muted);margin:0 0 14px">Os backups são armazenados fora da pasta pública com retenção automática configurável (<strong id="backupRetDays">30</strong> dias).</p>
          <div class="rb-table-wrap">
            <table class="rb-table">
              <thead><tr><th>Ficheiro</th><th>Tamanho</th><th>Data (UTC)</th><th>Ações</th></tr></thead>
              <tbody id="backupsTbody"></tbody>
            </table>
          </div>
        </div>
      </section>
    </main>
  </div>
</div>

<div class="rb-toast-wrap" id="rbToasts"></div>

<script>
  window.RB_ADMIN_CSRF = <?= json_encode($csrf) ?>;
</script>
<script src="/assets/js/admin.js?v=20261208" defer></script>
</body>
</html>

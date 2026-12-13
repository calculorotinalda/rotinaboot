/* ==========================================================================
   ROTINABOOT ULTIMATE — Admin Panel Interactive Controller
   ========================================================================== */
(function () {
  'use strict';

  const CSRF = window.RB_ADMIN_CSRF || '';
  const charts = {};
  let activeSection = 'dashboard';
  let sessionsPollTimer = null;

  const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  function toast(msg, type = 'info') {
    const wrap = document.getElementById('rbToasts');
    if (!wrap) return;
    const el = document.createElement('div');
    el.className = `rb-toast ${type}`;
    el.textContent = msg;
    wrap.appendChild(el);
    setTimeout(() => el.remove(), 4000);
  }

  async function apiGet(action, params = {}) {
    const qs = new URLSearchParams({ action, ...params }).toString();
    const r = await fetch(`/api/admin?${qs}`, { credentials: 'same-origin' });
    if (r.status === 401 || r.status === 403) {
      const d = await r.json().catch(() => ({}));
      if (d.code === 'unauthorized') location.href = '/painel.php?view=login';
      throw new Error(d.error || 'Acesso negado');
    }
    return r.json();
  }

  async function apiPost(action, body = {}) {
    const r = await fetch(`/api/admin?action=${encodeURIComponent(action)}`, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
      body: JSON.stringify({ ...body, csrf_token: CSRF }),
    });
    const d = await r.json().catch(() => ({ ok: false, error: 'Resposta inválida do servidor' }));
    if (r.status === 401) location.href = '/painel.php?view=login';
    return d;
  }

  function renderChart(id, config) {
    const el = document.getElementById(id);
    if (!el || typeof Chart === 'undefined') return;
    if (charts[id]) charts[id].destroy();
    charts[id] = new Chart(el, {
      ...config,
      options: { responsive: true, maintainAspectRatio: false, ...(config.options || {}) },
    });
  }

  // ── 1 & 2. DASHBOARD + ESTATÍSTICAS ──────────────────────────────────────
  async function loadDashboard() {
    const period = document.getElementById('dashPeriod')?.value || '30d';
    const from = document.getElementById('dashFrom')?.value || '';
    const to = document.getElementById('dashTo')?.value || '';
    const d = await apiGet('dashboard', { period, from, to });
    if (!d.ok) return toast(d.error || 'Erro ao carregar dashboard', 'error');

    const k = d.kpis;
    const badge = document.getElementById('badgeNewMsgs');
    if (badge) {
      badge.textContent = k.new_messages;
      badge.style.display = k.new_messages > 0 ? 'inline-block' : 'none';
    }

    document.getElementById('dashAlerts').innerHTML = (d.alerts || [])
      .map((a) => `<div class="rb-adm-alert ${esc(a.severity)}"><strong>${esc(a.title)}:</strong> ${esc(a.message)}</div>`)
      .join('');

    const cards = [
      { cls: 'blue', lbl: 'Visitas Totais', val: k.visits_total, sub: `Hoje: ${k.visits_today} • 7d: ${k.visits_7d} • 30d: ${k.visits_30d}` },
      { cls: 'blue', lbl: 'Visitantes Únicos (aprox.)', val: k.unique_visitors, sub: 'Sessões diárias distintas' },
      { cls: 'orange', lbl: 'Total de Downloads', val: k.downloads_total, sub: `Conversão: ${k.conversion_rate}%` },
      { cls: 'blue', lbl: 'Downloads Windows', val: k.downloads_windows, sub: `Concluídos: ${k.downloads_windows_completed}` },
      { cls: 'orange', lbl: 'Downloads macOS', val: k.downloads_macos, sub: `Concluídos: ${k.downloads_macos_completed}` },
      { cls: 'blue', lbl: 'Sessões Ativas', val: k.active_sessions, sub: `Novas mensagens: ${k.new_messages}` },
    ];
    document.getElementById('dashKpis').innerHTML = cards
      .map((c) => `<div class="rb-kpi ${c.cls}"><div class="rb-kpi-lbl">${esc(c.lbl)}</div><div class="rb-kpi-val">${esc(c.val)}</div><div class="rb-kpi-sub">${esc(c.sub)}</div></div>`)
      .join('');

    renderChart('chartVisits', {
      type: 'line',
      data: {
        labels: d.visits_series.map((r) => r.d),
        datasets: [{ label: 'Visitas', data: d.visits_series.map((r) => Number(r.total)), borderColor: '#1D4ED8', backgroundColor: 'rgba(29,78,216,0.12)', fill: true, tension: 0.3 }],
      },
    });

    renderChart('chartDownloads', {
      type: 'bar',
      data: {
        labels: d.dl_series.map((r) => r.d),
        datasets: [
          { label: 'Windows', data: d.dl_series.map((r) => Number(r.win)), backgroundColor: '#1D4ED8' },
          { label: 'macOS', data: d.dl_series.map((r) => Number(r.mac)), backgroundColor: '#F97316' },
        ],
      },
    });

    renderChart('chartPlatform', {
      type: 'doughnut',
      data: {
        labels: ['Windows', 'macOS'],
        datasets: [{ data: [d.platform_comp.windows || 0, d.platform_comp.macos || 0], backgroundColor: ['#1D4ED8', '#F97316'] }],
      },
    });

    renderChart('chartCountry', {
      type: 'bar',
      data: {
        labels: d.by_country.map((r) => r.country),
        datasets: [{ label: 'Visitas', data: d.by_country.map((r) => Number(r.total)), backgroundColor: '#2563EB' }],
      },
      options: { indexAxis: 'y' },
    });

    renderChart('chartOs', {
      type: 'pie',
      data: {
        labels: d.by_os.map((r) => r.os),
        datasets: [{ data: d.by_os.map((r) => Number(r.total)), backgroundColor: ['#1D4ED8', '#F97316', '#0EA5E9', '#16A34A', '#64748B', '#8B5CF6'] }],
      },
    });

    renderChart('chartBrowser', {
      type: 'pie',
      data: {
        labels: d.by_browser.map((r) => r.browser),
        datasets: [{ data: d.by_browser.map((r) => Number(r.total)), backgroundColor: ['#2563EB', '#EA580C', '#0284C7', '#15803D', '#475569', '#D97706'] }],
      },
    });
  }

  // ── 3. VISITAS ───────────────────────────────────────────────────────────
  async function loadVisits(page = 1) {
    const q = document.getElementById('visitsSearch')?.value || '';
    const d = await apiGet('visits', { page, q });
    const tb = document.getElementById('visitsTbody');
    if (!tb) return;
    tb.innerHTML = d.rows.length
      ? d.rows.map((r) => `<tr>
          <td>${esc(r.visited_at)}</td>
          <td>${esc(r.country)} / ${esc(r.city)}</td>
          <td><code>${esc(r.ip_address || 'Anonimizado')}</code></td>
          <td>${esc(r.os)} • ${esc(r.browser)}</td>
          <td><span class="rb-badge gray">${esc(r.device_type)}</span></td>
          <td><code>${esc(r.page_url)}</code></td>
          <td style="max-width:160px;overflow:hidden;text-overflow:ellipsis">${esc(r.referrer || '—')}</td>
          <td>${Number(r.consent_analytics) ? '<span class="rb-badge green">Sim</span>' : '<span class="rb-badge gray">Não</span>'}</td>
        </tr>`).join('')
      : '<tr><td colspan="8">Sem visitas registadas.</td></tr>';

    const pager = document.getElementById('visitsPager');
    if (pager) {
      pager.innerHTML = `<span style="font-size:.82rem;color:var(--adm-muted)">Página ${d.page} de ${d.pages} (${d.total} registos)</span>` +
        (d.page > 1 ? `<button class="rb-adm-btn outline sm" data-vp="${d.page - 1}">← Anterior</button>` : '') +
        (d.page < d.pages ? `<button class="rb-adm-btn outline sm" data-vp="${d.page + 1}">Seguinte →</button>` : '');
      pager.querySelectorAll('[data-vp]').forEach((b) => b.addEventListener('click', () => loadVisits(Number(b.dataset.vp))));
    }
  }

  // ── 4. DOWNLOADS ─────────────────────────────────────────────────────────
  async function loadDownloads() {
    const platform = document.getElementById('dlPlatformFilter')?.value || '';
    const status = document.getElementById('dlStatusFilter')?.value || '';
    const d = await apiGet('downloads', { platform, status });
    const tb = document.getElementById('dlTbody');
    if (!tb) return;
    tb.innerHTML = d.rows.length
      ? d.rows.map((r) => {
          const stCls = r.status === 'completed' ? 'green' : (r.status === 'initiated' ? 'blue' : 'orange');
          return `<tr>
            <td>${esc(r.started_at)}</td>
            <td><span class="rb-badge ${r.platform === 'windows' ? 'blue' : 'orange'}">${esc(r.platform)}</span></td>
            <td><strong>v${esc(r.version_number)}</strong> • ${esc(r.file_name)}</td>
            <td><span class="rb-badge ${stCls}">${esc(r.status)}</span></td>
            <td>${(Number(r.bytes_sent) / 1048576).toFixed(2)} / ${(Number(r.file_size) / 1048576).toFixed(2)} MB</td>
            <td><code>${esc(r.ip_address || '—')}</code> (${esc(r.country)})</td>
            <td>${esc(r.os)} • ${esc(r.browser)}</td>
          </tr>`;
        }).join('')
      : '<tr><td colspan="7">Sem downloads registados.</td></tr>';
  }

  // ── 5. GESTÃO DE VERSÕES (CHUNKED UPLOAD) ────────────────────────────────
  async function loadVersions() {
    const d = await apiGet('versions');
    const tb = document.getElementById('versionsTbody');
    if (!tb) return;
    tb.innerHTML = d.rows.length
      ? d.rows.map((r) => `<tr>
          <td><span class="rb-badge ${r.platform === 'windows' ? 'blue' : 'orange'}">${esc(r.platform)}</span></td>
          <td><strong>v${esc(r.version_number)}</strong><div style="font-size:.75rem;color:var(--adm-muted)">${esc(r.release_notes || '')}</div></td>
          <td><code>${esc(r.file_name)}</code><br><small>${esc(r.size_formatted)} ${r.file_exists ? '' : '(ficheiro em falta!)'}</small></td>
          <td><code style="font-size:.72rem" title="${esc(r.sha256_hash)}">${esc((r.sha256_hash || '').slice(0, 16))}…</code></td>
          <td>${esc(r.release_date)}</td>
          <td>
            ${Number(r.is_active) ? '<span class="rb-badge green">Ativa</span>' : '<span class="rb-badge gray">Arquivo</span>'}
            ${Number(r.is_download_enabled) ? '' : '<span class="rb-badge red">Pausado</span>'}
          </td>
          <td style="white-space:nowrap">
            ${Number(r.is_active) ? '' : `<button class="rb-adm-btn primary sm" data-vop="activate" data-vid="${r.id}">Ativar</button> `}
            <button class="rb-adm-btn outline sm" data-vop="toggle_download" data-vid="${r.id}">${Number(r.is_download_enabled) ? 'Pausar' : 'Reativar'}</button>
            <button class="rb-adm-btn outline sm" data-vop="verify_integrity" data-vid="${r.id}">SHA-256</button>
            <button class="rb-adm-btn danger sm" data-vop="delete" data-vid="${r.id}">Eliminar</button>
          </td>
        </tr>`).join('')
      : '<tr><td colspan="7">Sem versões carregadas.</td></tr>';

    tb.querySelectorAll('[data-vop]').forEach((btn) => {
      btn.addEventListener('click', async () => {
        const op = btn.dataset.vop;
        const id = Number(btn.dataset.vid);
        if (op === 'delete' && !confirm('Eliminar definitivamente esta versão e o respetivo ficheiro?')) return;
        const res = await apiPost('version_action', { id, op });
        if (res.ok) {
          if (op === 'verify_integrity') {
            toast(res.valid ? 'Integridade SHA-256 confirmada!' : 'ALERTA: Divergência SHA-256 detetada!', res.valid ? 'success' : 'error');
          } else {
            toast('Versão atualizada com sucesso!', 'success');
            loadVersions();
          }
        } else {
          toast(res.error || 'Erro na operação', 'error');
        }
      });
    });
  }

  function initVersionUpload() {
    const form = document.getElementById('versionUploadForm');
    if (!form) return;
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const fileInput = document.getElementById('versionFileInput');
      const file = fileInput?.files?.[0];
      if (!file) return toast('Selecione um ficheiro primeiro.', 'error');

      const btn = document.getElementById('btnUploadVersion');
      const wrap = document.getElementById('uploadProgressWrap');
      const fill = document.getElementById('uploadProgressFill');
      const txt = document.getElementById('uploadProgressText');

      btn.disabled = true;
      wrap.style.display = 'block';
      fill.style.width = '0%';

      const chunkSize = 750 * 1024; // 750 KB por bloco (compatível com limites Apache/ModSecurity e upload_max_filesize=2M)
      const totalChunks = Math.ceil(file.size / chunkSize);
      const uploadId = 'up_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8);

      try {
        for (let i = 0; i < totalChunks; i++) {
          const slice = file.slice(i * chunkSize, Math.min(file.size, (i + 1) * chunkSize));
          const fd = new FormData();
          fd.append('csrf_token', CSRF);
          fd.append('upload_id', uploadId);
          fd.append('chunk_index', String(i));
          fd.append('chunk', slice, file.name);

          const resp = await fetch('/api/admin?action=upload_version_chunk', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-CSRF-Token': CSRF },
            body: fd,
          });
          const data = await resp.json();
          if (!data.ok) throw new Error(data.error || 'Falha no envio do bloco');

          const pct = Math.round(((i + 1) / totalChunks) * 90);
          fill.style.width = `${pct}%`;
          txt.textContent = `A carregar bloco ${i + 1}/${totalChunks} (${pct}%)...`;
        }

        txt.textContent = 'A validar assinatura binária e calcular SHA-256...';
        const fin = await apiPost('finalize_version_upload', {
          upload_id: uploadId,
          platform: form.querySelector('[name="platform"]').value,
          version_number: form.querySelector('[name="version_number"]').value,
          release_date: form.querySelector('[name="release_date"]').value,
          release_notes: form.querySelector('[name="release_notes"]').value,
          set_active: form.querySelector('[name="set_active"]').checked,
          file_name: file.name,
        });
        if (!fin.ok) throw new Error(fin.error || 'Falha ao finalizar upload');

        fill.style.width = '100%';
        txt.textContent = `Concluído! SHA-256: ${fin.sha256}`;
        toast('Nova versão publicada com sucesso!', 'success');
        form.reset();
        loadVersions();
      } catch (err) {
        toast(err.message || 'Erro no upload', 'error');
        txt.textContent = 'Erro: ' + (err.message || '');
      } finally {
        btn.disabled = false;
      }
    });
  }

  // ── 6. SESSÕES ATIVAS (AUTO-REFRESH) ─────────────────────────────────────
  async function loadSessions() {
    const d = await apiGet('sessions', {
      user: document.getElementById('sessUserFilter')?.value || '',
      ip: document.getElementById('sessIpFilter')?.value || '',
      date: document.getElementById('sessDateFilter')?.value || '',
      only_active: document.getElementById('sessOnlyActive')?.checked ? '1' : '0',
    });
    const tb = document.getElementById('sessionsTbody');
    if (!tb) return;
    tb.innerHTML = d.rows.length
      ? d.rows.map((r) => `<tr>
          <td><strong>${esc(r.username)}</strong> ${r.is_current ? '<span class="rb-badge blue">Atual</span>' : ''}</td>
          <td><span class="rb-badge ${r.source === 'wordpress' ? 'orange' : 'blue'}">${esc(r.source)}</span></td>
          <td>${esc(r.computer_name || 'Não fornecido')}</td>
          <td><code>${esc(r.public_ip)}</code></td>
          <td><code>${esc(r.private_ip || 'Não fornecido')}</code></td>
          <td>${esc(r.country)} / ${esc(r.city)}</td>
          <td>${esc(r.started_at)}</td>
          <td>${esc(r.last_activity_at)}</td>
          <td><span class="rb-badge ${r.status === 'active' ? 'green' : (r.status === 'revoked' ? 'red' : 'gray')}">${esc(r.status)}</span></td>
          <td style="white-space:nowrap">
            ${r.status === 'active' && !r.is_current ? `<button class="rb-adm-btn outline sm" data-sop="terminate" data-sid="${r.id}">Terminar</button> <button class="rb-adm-btn danger sm" data-sop="revoke" data-sid="${r.id}">Revogar</button>` : '—'}
          </td>
        </tr>`).join('')
      : '<tr><td colspan="10">Sem sessões correspondentes aos filtros.</td></tr>';

    tb.querySelectorAll('[data-sop]').forEach((b) => {
      b.addEventListener('click', async () => {
        const res = await apiPost('session_action', { op: b.dataset.sop, id: Number(b.dataset.sid) });
        if (res.ok) { toast('Sessão atualizada.', 'success'); loadSessions(); }
      });
    });
  }

  // ── 7 & 8. HISTÓRICO DE LOGINS & WORDPRESS ───────────────────────────────
  async function loadLogins(onlyWp = false) {
    const source = onlyWp ? 'wordpress' : (document.getElementById('logSourceFilter')?.value || '');
    const d = await apiGet('login_history', {
      source,
      user: onlyWp ? '' : (document.getElementById('logUserFilter')?.value || ''),
      ip: onlyWp ? '' : (document.getElementById('logIpFilter')?.value || ''),
    });

    if (onlyWp) {
      const box = document.getElementById('wpStatusBox');
      if (box && d.wordpress) {
        box.innerHTML = d.wordpress.detected
          ? `<div class="rb-adm-alert success">WordPress ${esc(d.wordpress.wp_version || '')} detetado • Integração de monitorização wp-admin: <strong>${d.wordpress.hook_active ? 'ATIVA (leitura segura, sem alterar tabelas WP)' : 'Pronta'}</strong></div>`
          : `<div class="rb-adm-alert info">Instalação standalone sem WordPress ativo neste processo. Instale o plugin opcional <code>wp-plugin/rotinaboot-wp-monitor</code> caso utilize WordPress.</div>`;
      }
      const tb = document.getElementById('wpTbody');
      if (tb) {
        tb.innerHTML = d.rows.length
          ? d.rows.map((r) => `<tr><td>${esc(r.created_at)}</td><td><span class="rb-badge ${r.event_type === 'login_success' ? 'green' : (r.event_type === 'login_failed' ? 'red' : 'gray')}">${esc(r.event_type)}</span></td><td>${esc(r.username)}</td><td><code>${esc(r.public_ip)}</code></td><td>${esc(r.os)} / ${esc(r.browser)}</td><td>${esc(r.country)}</td><td>${esc(r.details)}</td></tr>`).join('')
          : '<tr><td colspan="7">Sem eventos de autenticação wp-admin registados ainda.</td></tr>';
      }
      return;
    }

    const tb = document.getElementById('loginsTbody');
    if (tb) {
      tb.innerHTML = d.rows.length
        ? d.rows.map((r) => `<tr>
            <td>${esc(r.created_at)}</td>
            <td><span class="rb-badge ${r.source === 'wordpress' ? 'orange' : 'blue'}">${esc(r.source)}</span></td>
            <td><span class="rb-badge ${r.event_type === 'login_success' ? 'green' : (r.event_type === 'login_failed' ? 'red' : 'gray')}">${esc(r.event_type)}</span></td>
            <td><strong>${esc(r.username)}</strong></td>
            <td><code>${esc(r.public_ip)}</code></td>
            <td>${esc(r.country)} / ${esc(r.city)}</td>
            <td>${esc(r.os)} • ${esc(r.browser)}</td>
            <td>${esc(r.details)}</td>
          </tr>`).join('')
        : '<tr><td colspan="8">Sem eventos registados.</td></tr>';
    }
  }

  // ── 9. MENSAGENS DE CONTACTO ─────────────────────────────────────────────
  async function loadContacts() {
    const d = await apiGet('contacts', {
      q: document.getElementById('conSearch')?.value || '',
      status: document.getElementById('conStatus')?.value || '',
      date: document.getElementById('conDate')?.value || '',
    });
    const tb = document.getElementById('contactsTbody');
    if (!tb) return;
    tb.innerHTML = d.rows.length
      ? d.rows.map((r) => `<tr>
          <td style="white-space:nowrap">${esc(r.submitted_at)}</td>
          <td><strong>${esc(r.name)}</strong><br><small>${esc(r.email)}</small></td>
          <td>${esc(r.phone)}</td>
          <td style="max-width:260px">${esc(r.message)}</td>
          <td>${Number(r.email_sent) ? '<span class="rb-badge green">Enviado</span>' : `<span class="rb-badge orange" title="${esc(r.email_error || 'Pendente')}">Pendente</span>`}</td>
          <td>
            <select data-cid="${r.id}" class="rb-con-status" style="padding:4px 8px;border-radius:6px;border:1px solid #cbd5e1;font-size:.78rem">
              <option value="nova" ${r.status === 'nova' ? 'selected' : ''}>Nova</option>
              <option value="em_tratamento" ${r.status === 'em_tratamento' ? 'selected' : ''}>Em tratamento</option>
              <option value="respondida" ${r.status === 'respondida' ? 'selected' : ''}>Respondida</option>
            </select>
          </td>
          <td><button class="rb-adm-btn outline sm" data-save-con="${r.id}">Guardar</button></td>
        </tr>`).join('')
      : '<tr><td colspan="7">Sem mensagens recebidas.</td></tr>';

    tb.querySelectorAll('[data-save-con]').forEach((b) => {
      b.addEventListener('click', async () => {
        const id = Number(b.dataset.saveCon);
        const sel = tb.querySelector(`select[data-cid="${id}"]`);
        const res = await apiPost('contact_update', { id, status: sel.value });
        if (res.ok) toast('Estado da mensagem atualizado.', 'success');
      });
    });
  }

  // ── 10. SEGURANÇA & SAÚDE ────────────────────────────────────────────────
  async function loadSecurity() {
    const d = await apiGet('security');
    const h = d.health;
    document.getElementById('healthGrid').innerHTML = [
      { cls: h.database.ok ? 'blue' : 'orange', lbl: 'Base de Dados', val: h.database.ok ? 'Online' : 'Erro', sub: h.database.version },
      { cls: h.smtp.configured ? 'blue' : 'orange', lbl: 'SMTP', val: h.smtp.configured ? 'Ativo' : 'Por configurar', sub: `${h.smtp.host}:${h.smtp.port} (${h.smtp.reachable ? 'acessível' : 'inacessível'})` },
      { cls: 'blue', lbl: 'PHP', val: h.php.version, sub: `SAPI: ${h.php.sapi} • Upload blocos ativo` },
      { cls: 'blue', lbl: 'Espaço Livre', val: h.disk.free_fmt, sub: `Storage gravável: ${h.disk.writable ? 'Sim' : 'Não'}` },
      { cls: 'orange', lbl: 'Downloads Ativos', val: `${h.downloads.windows_available ? 'Win ✓' : 'Win ✗'} / ${h.downloads.macos_available ? 'Mac ✓' : 'Mac ✗'}`, sub: `Win v${h.downloads.windows_version || '—'} • Mac v${h.downloads.macos_version || '—'}` },
      { cls: 'blue', lbl: 'IP Permitido', val: (d.allowed_ips || []).join(', '), sub: `Cron: ${h.cron.last_cleanup}` },
    ].map((c) => `<div class="rb-kpi ${c.cls}"><div class="rb-kpi-lbl">${esc(c.lbl)}</div><div class="rb-kpi-val" style="font-size:1.25rem">${esc(c.val)}</div><div class="rb-kpi-sub">${esc(c.sub)}</div></div>`).join('');

    document.getElementById('secAlertsBox').innerHTML = (d.alerts || [])
      .map((a) => `<div class="rb-adm-alert ${esc(a.severity)}"><strong>${esc(a.title)}:</strong> ${esc(a.message)}</div>`)
      .join('');

    document.getElementById('secTbody').innerHTML = d.events.length
      ? d.events.map((e) => `<tr>
          <td>${esc(e.created_at)}</td>
          <td><span class="rb-badge ${e.severity === 'critical' ? 'red' : (e.severity === 'warning' ? 'orange' : 'blue')}">${esc(e.severity)}</span></td>
          <td><code>${esc(e.event_type)}</code></td>
          <td><code>${esc(e.ip_address)}</code></td>
          <td>${esc(e.username || '—')}</td>
          <td>${esc(e.details)}</td>
          <td>${Number(e.is_resolved) ? '<span class="rb-badge green">Resolvido</span>' : `<button class="rb-adm-btn outline sm" data-resolve-sec="${e.id}">Resolver</button>`}</td>
        </tr>`).join('')
      : '<tr><td colspan="7">Sem eventos de segurança.</td></tr>';

    document.querySelectorAll('[data-resolve-sec]').forEach((b) => {
      b.addEventListener('click', async () => {
        const res = await apiPost('security_resolve', { id: Number(b.dataset.resolveSec) });
        if (res.ok) { toast('Evento marcado como resolvido.', 'success'); loadSecurity(); }
      });
    });
  }

  // ── 11. CONFIGURAÇÕES ────────────────────────────────────────────────────
  async function loadSettings() {
    const d = await apiGet('settings_get');
    const f = document.getElementById('settingsForm');
    if (!f || !d.ok) return;
    const s = d.settings || {};
    f.querySelector('[name="contact_email"]').value = s.contact_email || 'pedro@calculorotina.com';
    f.querySelector('[name="contact_phone"]').value = s.contact_phone || '+351 914 716 750';
    f.querySelector('[name="mbway_number"]').value = s.mbway_number || '914716750';
    f.querySelector('[name="bank_iban"]').value = s.bank_iban || 'PT50 0033 00004544 7112 1140 5';
    f.querySelector('[name="policy_version"]').value = s.policy_version || '2026.1';
    f.querySelector('[name="backup_retention_days"]').value = s.backup_retention_days || '30';
    f.querySelector('[name="allowed_admin_ips"]').value = (d.security?.allowed_admin_ips || ['176.78.194.8']).join(', ');
    f.querySelector('[name="google_site_verification"]').value = s.google_site_verification || '';

    const sm = d.smtp || {};
    f.querySelector('[name="smtp_enabled"]').checked = !!sm.enabled;
    f.querySelector('[name="smtp_mode"]').value = sm.mode || 'smtp_fallback';
    f.querySelector('[name="smtp_host"]').value = sm.host || 'mail.calculorotina.com';
    f.querySelector('[name="smtp_port"]').value = sm.port || 587;
    f.querySelector('[name="smtp_encryption"]').value = sm.encryption || 'tls';
    f.querySelector('[name="smtp_username"]').value = sm.username || 'pedro@calculorotina.com';
    f.querySelector('[name="smtp_from_email"]').value = sm.from_email || 'pedro@calculorotina.com';
    f.querySelector('[name="smtp_allow_self_signed"]').checked = !!sm.allow_self_signed;

    const passInput = f.querySelector('[name="smtp_password"]');
    const hint = document.getElementById('smtpPassHint');
    if (sm.has_password) {
      passInput.value = '__RB_SAVED_PASSWORD__';
      passInput.dataset.hasSaved = '1';
      if (hint) hint.textContent = '(✓ guardada com segurança)';
    } else {
      passInput.value = '';
      passInput.dataset.hasSaved = '0';
      if (hint) hint.textContent = '(não definida)';
    }
  }

  // ── 12. UTILIZADORES ─────────────────────────────────────────────────────
  async function loadUsers() {
    const d = await apiGet('users');
    const tb = document.getElementById('usersTbody');
    if (!tb) return;
    tb.innerHTML = d.rows.map((u) => `<tr>
      <td><strong>${esc(u.username)}</strong><br><small>${esc(u.full_name || '')}</small></td>
      <td>${esc(u.email)}</td>
      <td><span class="rb-badge blue">${esc(u.role)}</span></td>
      <td>${Number(u.is_active) ? '<span class="rb-badge green">Ativo</span>' : '<span class="rb-badge red">Inativo</span>'} ${u.locked_until ? '<span class="rb-badge orange">Bloqueado</span>' : ''}</td>
      <td>${esc(u.last_login_at || 'Nunca')}</td>
      <td>
        <button class="rb-adm-btn outline sm" data-uop="toggle_active" data-uid="${u.id}">Ativar/Desativar</button>
        ${u.locked_until ? `<button class="rb-adm-btn orange sm" data-uop="unlock" data-uid="${u.id}">Desbloquear</button>` : ''}
      </td>
    </tr>`).join('');

    tb.querySelectorAll('[data-uop]').forEach((b) => {
      b.addEventListener('click', async () => {
        const res = await apiPost('user_action', { op: b.dataset.uop, id: Number(b.dataset.uid) });
        if (res.ok) { toast('Utilizador atualizado.', 'success'); loadUsers(); }
        else toast(res.error || 'Erro', 'error');
      });
    });
  }

  // ── 13. LOGS DO SISTEMA ──────────────────────────────────────────────────
  async function loadLogs() {
    const d = await apiGet('logs');
    document.getElementById('auditTbody').innerHTML = d.audit.length
      ? d.audit.map((a) => `<tr><td>${esc(a.created_at)}</td><td><strong>${esc(a.username)}</strong></td><td><code>${esc(a.action)}</code></td><td>${esc(a.entity_type)} ${esc(a.entity_id || '')}</td><td><code>${esc(a.ip_address)}</code></td><td>${esc(a.details)}</td></tr>`).join('')
      : '<tr><td colspan="6">Sem registos de auditoria.</td></tr>';
    document.getElementById('logFileSecurity').textContent = (d.files.security || []).join('\n') || '(vazio)';
    document.getElementById('logFileSmtp').textContent = (d.files.smtp || []).join('\n') || '(vazio)';
  }

  // ── 14. BACKUP ───────────────────────────────────────────────────────────
  async function loadBackups() {
    const d = await apiGet('backups_list');
    const rd = document.getElementById('backupRetDays');
    if (rd) rd.textContent = d.retention_days || 30;
    const tb = document.getElementById('backupsTbody');
    tb.innerHTML = d.rows.length
      ? d.rows.map((b) => `<tr>
          <td><code>${esc(b.file_name)}</code></td>
          <td>${esc(b.size_fmt)}</td>
          <td>${esc(b.created)}</td>
          <td>
            <a class="rb-adm-btn primary sm" href="/api/admin?action=backup_download&file=${encodeURIComponent(b.file_name)}">Descarregar</a>
            <button class="rb-adm-btn danger sm" data-del-bak="${esc(b.file_name)}">Eliminar</button>
          </td>
        </tr>`).join('')
      : '<tr><td colspan="4">Nenhum backup criado ainda.</td></tr>';

    tb.querySelectorAll('[data-del-bak]').forEach((b) => {
      b.addEventListener('click', async () => {
        if (!confirm('Eliminar este backup?')) return;
        const res = await apiPost('backup_delete', { file: b.dataset.delBak });
        if (res.ok) { toast('Backup eliminado.', 'success'); loadBackups(); }
      });
    });
  }

  // ── Navigation Router ────────────────────────────────────────────────────
  const titles = {
    dashboard: 'Dashboard Principal',
    statistics: 'Estatísticas & Relatórios',
    visits: 'Monitorização de Visitas',
    downloads: 'Monitorização de Downloads',
    versions: 'Gestão de Versões e Instaladores',
    sessions: 'Sessões Ativas',
    logins: 'Histórico de Autenticações',
    wordpress: 'Monitorização WordPress (wp-admin)',
    contacts: 'Mensagens de Contacto',
    security: 'Segurança & Saúde do Sistema',
    settings: 'Configurações Gerais & SMTP',
    users: 'Gestão de Utilizadores',
    logs: 'Logs do Sistema & Auditoria',
    backup: 'Backup & Retenção',
  };

  function switchSection(sec) {
    activeSection = sec;
    document.querySelectorAll('.rb-view').forEach((v) => v.classList.toggle('active', v.id === `view-${sec}`));
    document.querySelectorAll('.rb-side-item[data-section]').forEach((b) => b.classList.toggle('active', b.dataset.section === sec));
    document.getElementById('rbViewTitle').textContent = titles[sec] || sec;
    document.getElementById('rbSidebar')?.classList.remove('open');

    if (sessionsPollTimer) { clearInterval(sessionsPollTimer); sessionsPollTimer = null; }

    if (sec === 'dashboard' || sec === 'statistics') loadDashboard();
    else if (sec === 'visits') loadVisits(1);
    else if (sec === 'downloads') loadDownloads();
    else if (sec === 'versions') loadVersions();
    else if (sec === 'sessions') { loadSessions(); sessionsPollTimer = setInterval(loadSessions, 20000); }
    else if (sec === 'logins') loadLogins(false);
    else if (sec === 'wordpress') loadLogins(true);
    else if (sec === 'contacts') loadContacts();
    else if (sec === 'security') loadSecurity();
    else if (sec === 'settings') loadSettings();
    else if (sec === 'users') loadUsers();
    else if (sec === 'logs') loadLogs();
    else if (sec === 'backup') loadBackups();
  }

  document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.rb-side-item[data-section]').forEach((b) => {
      b.addEventListener('click', () => switchSection(b.dataset.section));
    });
    document.getElementById('rbMenuOpen')?.addEventListener('click', () => document.getElementById('rbSidebar')?.classList.add('open'));
    document.getElementById('rbSidebarClose')?.addEventListener('click', () => document.getElementById('rbSidebar')?.classList.remove('open'));

    const pSel = document.getElementById('dashPeriod');
    pSel?.addEventListener('change', () => {
      const custom = pSel.value === 'custom';
      document.getElementById('dashFrom').style.display = custom ? 'inline-block' : 'none';
      document.getElementById('dashTo').style.display = custom ? 'inline-block' : 'none';
      if (!custom) loadDashboard();
    });
    document.getElementById('dashApply')?.addEventListener('click', loadDashboard);
    document.getElementById('visitsFilterBtn')?.addEventListener('click', () => loadVisits(1));
    document.getElementById('dlFilterBtn')?.addEventListener('click', loadDownloads);
    document.getElementById('sessFilterBtn')?.addEventListener('click', loadSessions);
    document.getElementById('logFilterBtn')?.addEventListener('click', () => loadLogins(false));
    document.getElementById('conFilterBtn')?.addEventListener('click', loadContacts);

    document.getElementById('btnTerminateAllSessions')?.addEventListener('click', async () => {
      if (!confirm('Terminar todas as outras sessões ativas?')) return;
      const res = await apiPost('session_action', { op: 'terminate_all' });
      if (res.ok) { toast('Todas as outras sessões foram encerradas.', 'success'); loadSessions(); }
    });

    const passInputEl = document.querySelector('#settingsForm [name="smtp_password"]');
    passInputEl?.addEventListener('focus', () => {
      if (passInputEl.value === '__RB_SAVED_PASSWORD__') {
        passInputEl.select();
      }
    });
    passInputEl?.addEventListener('blur', () => {
      if (passInputEl.value === '' && passInputEl.dataset.hasSaved === '1') {
        passInputEl.value = '__RB_SAVED_PASSWORD__';
      }
    });

    function collectSmtpForm(f) {
      return {
        enabled: f.smtp_enabled.checked,
        mode: f.smtp_mode.value,
        host: f.smtp_host.value,
        port: Number(f.smtp_port.value),
        encryption: f.smtp_encryption.value,
        username: f.smtp_username.value,
        password: f.smtp_password.value,
        from_email: f.smtp_from_email.value,
        allow_self_signed: f.smtp_allow_self_signed.checked,
      };
    }

    document.getElementById('settingsForm')?.addEventListener('submit', async (e) => {
      e.preventDefault();
      const f = e.target;
      const res = await apiPost('settings_save', {
        contact_email: f.contact_email.value,
        contact_phone: f.contact_phone.value,
        mbway_number: f.mbway_number.value,
        bank_iban: f.bank_iban.value,
        policy_version: f.policy_version.value,
        backup_retention_days: f.backup_retention_days.value,
        allowed_admin_ips: f.allowed_admin_ips.value,
        google_site_verification: f.google_site_verification.value,
        smtp: collectSmtpForm(f),
      });
      if (res.ok) {
        toast('Configurações guardadas com sucesso!', 'success');
        loadSettings();
      } else {
        toast(res.error || 'Erro ao guardar configurações', 'error');
      }
    });

    document.getElementById('btnSmtpTest')?.addEventListener('click', async () => {
      const btn = document.getElementById('btnSmtpTest');
      const f = document.getElementById('settingsForm');
      const orig = btn.textContent;
      btn.disabled = true;
      btn.textContent = 'A testar envio...';
      try {
        const res = await apiPost('smtp_test', {
          to: f.contact_email.value,
          smtp: collectSmtpForm(f),
        });
        if (res.ok) {
          toast(res.message || 'Email de teste enviado com sucesso!', 'success');
        } else {
          toast('Falha SMTP: ' + (res.error || 'Erro desconhecido'), 'error');
        }
      } catch (err) {
        toast('Erro ao testar envio: ' + (err.message || err), 'error');
      } finally {
        btn.disabled = false;
        btn.textContent = orig;
      }
    });

    document.getElementById('createUserForm')?.addEventListener('submit', async (e) => {
      e.preventDefault();
      const f = e.target;
      const res = await apiPost('user_create', {
        username: f.username.value,
        email: f.email.value,
        full_name: f.full_name.value,
        role: f.role.value,
        password: f.password.value,
      });
      if (res.ok) { toast('Utilizador criado!', 'success'); f.reset(); loadUsers(); }
      else toast(res.error || 'Erro ao criar utilizador', 'error');
    });

    document.getElementById('ownPassForm')?.addEventListener('submit', async (e) => {
      e.preventDefault();
      const f = e.target;
      const res = await apiPost('user_action', {
        op: 'change_own_password',
        current_password: f.current_password.value,
        new_password: f.new_password.value,
      });
      if (res.ok) { toast('Palavra-passe atualizada!', 'success'); f.reset(); }
      else toast(res.error || 'Erro', 'error');
    });

    document.getElementById('btnBackupDb')?.addEventListener('click', async () => {
      const res = await apiPost('backup_create', { type: 'db' });
      if (res.ok) { toast('Backup SQL criado: ' + res.file_name, 'success'); loadBackups(); }
      else toast(res.error || 'Erro', 'error');
    });

    document.getElementById('btnBackupFull')?.addEventListener('click', async () => {
      const res = await apiPost('backup_create', { type: 'full' });
      if (res.ok) { toast('Backup ZIP criado: ' + res.file_name, 'success'); loadBackups(); }
      else toast(res.error || 'Erro', 'error');
    });

    initVersionUpload();
    loadDashboard();
  });
})();

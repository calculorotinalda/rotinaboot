/* ==========================================================================
   ROTINABOOT ULTIMATE — Public OnePage Interactive Controller
   i18n (5 idiomas reais), Cookies RGPD, Copy MB WAY/IBAN/SHA, Contact Form,
   Visit Analytics (respeitando consentimento) & Scroll Animations
   ========================================================================== */
(function () {
  'use strict';

  const I18N = window.RB_TRANSLATIONS || {};
  const POLICY_VERSION = window.RB_POLICY_VERSION || '2026.1';
  const CSRF_TOKEN = window.RB_CSRF || '';
  const COOKIE_KEY = 'rb_cookie_consent_v1';
  const LANG_KEY = 'rb_lang';

  function getCookie(name) {
    const match = document.cookie.match(new RegExp('(?:^|; )' + name.replace(/[$()*+./?[\\\]^{|}-]/g, '\\$&') + '=([^;]*)'));
    return match ? decodeURIComponent(match[1]) : null;
  }

  function setCookie(name, value, days) {
    const expires = new Date(Date.now() + days * 86400000).toUTCString();
    const secure = location.protocol === 'https:' ? '; Secure' : '';
    document.cookie = `${name}=${encodeURIComponent(value)}; expires=${expires}; path=/; SameSite=Lax${secure}`;
  }

  function getConsent() {
    try {
      const raw = localStorage.getItem(COOKIE_KEY) || getCookie(COOKIE_KEY);
      if (!raw) return null;
      const parsed = JSON.parse(raw);
      if (parsed && parsed.policy_version === POLICY_VERSION) return parsed;
    } catch (_) {}
    return null;
  }

  function saveConsent(prefs) {
    const token = (getConsent() && getConsent().token) || (Math.random().toString(36).slice(2) + Date.now().toString(36));
    const payload = {
      token,
      policy_version: POLICY_VERSION,
      necessary: true,
      functional: !!prefs.functional,
      analytics: !!prefs.analytics,
      marketing: !!prefs.marketing,
      language: currentLang,
      saved_at: new Date().toISOString(),
    };
    try { localStorage.setItem(COOKIE_KEY, JSON.stringify(payload)); } catch (_) {}
    setCookie(COOKIE_KEY, JSON.stringify(payload), 180);

    // Registar escolha e versão da política no servidor (sem dados desnecessários)
    fetch('/api/consent', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN },
      body: JSON.stringify(payload),
    }).catch(() => {});

    hideCookieUI();
    if (payload.functional) {
      persistLang(currentLang);
    }
    if (payload.analytics) {
      recordVisit(true);
    }
  }

  // ── i18n (5 idiomas reais) ───────────────────────────────────────────────
  let currentLang = 'pt';

  function detectInitialLang() {
    const urlLang = new URLSearchParams(location.search).get('lang');
    if (urlLang && I18N[urlLang]) return urlLang;
    try {
      const stored = localStorage.getItem(LANG_KEY) || getCookie(LANG_KEY);
      if (stored && I18N[stored]) return stored;
    } catch (_) {}
    return 'pt';
  }

  function persistLang(lang) {
    try { localStorage.setItem(LANG_KEY, lang); } catch (_) {}
    const consent = getConsent();
    if (!consent || consent.functional) {
      setCookie(LANG_KEY, lang, 365);
    }
  }

  function applyLanguage(lang, save = true) {
    if (!I18N[lang]) lang = 'pt';
    currentLang = lang;
    const dict = I18N[lang];
    document.documentElement.lang = lang;

    if (dict.meta_title) document.title = dict.meta_title;
    const metaDesc = document.querySelector('meta[name="description"]');
    if (metaDesc && dict.meta_desc) metaDesc.setAttribute('content', dict.meta_desc);

    document.querySelectorAll('[data-i18n]').forEach((el) => {
      const key = el.getAttribute('data-i18n');
      if (key && dict[key] !== undefined) {
        el.textContent = dict[key];
      }
    });

    document.querySelectorAll('[data-i18n-placeholder]').forEach((el) => {
      const key = el.getAttribute('data-i18n-placeholder');
      if (key && dict[key] !== undefined) {
        el.setAttribute('placeholder', dict[key]);
      }
    });

    document.querySelectorAll('.rb-lang-btn').forEach((btn) => {
      btn.classList.toggle('active', btn.getAttribute('data-lang') === lang);
    });

    if (save) persistLang(lang);
  }

  // ── Cookie UI ────────────────────────────────────────────────────────────
  const banner = document.getElementById('rbCookieBanner');
  const modal = document.getElementById('rbCookieModal');

  function hideCookieUI() {
    if (banner) banner.classList.remove('show');
    if (modal) modal.classList.remove('show');
  }

  function openCookieModal() {
    const c = getConsent() || { functional: true, analytics: false, marketing: false };
    const fEl = document.getElementById('ckFunctional');
    const aEl = document.getElementById('ckAnalytics');
    const mEl = document.getElementById('ckMarketing');
    if (fEl) fEl.checked = !!c.functional;
    if (aEl) aEl.checked = !!c.analytics;
    if (mEl) mEl.checked = !!c.marketing;
    if (modal) modal.classList.add('show');
  }

  // ── Visit Recording (respeita consentimento analítico) ──────────────────
  let visitSent = false;
  function recordVisit(analyticsAllowed) {
    if (visitSent) return;
    visitSent = true;
    fetch('/api/visit', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        page_url: location.pathname,
        referrer: document.referrer || '',
        lang: currentLang,
        analytics_consent: !!analyticsAllowed,
      }),
    }).catch(() => {});
  }

  // ── Copy to Clipboard Helpers ────────────────────────────────────────────
  function initCopyButtons() {
    document.querySelectorAll('[data-copy]').forEach((btn) => {
      btn.addEventListener('click', async () => {
        const val = btn.getAttribute('data-copy') || '';
        if (!val) return;
        try {
          await navigator.clipboard.writeText(val);
        } catch (_) {
          const ta = document.createElement('textarea');
          ta.value = val;
          document.body.appendChild(ta);
          ta.select();
          document.execCommand('copy');
          ta.remove();
        }
        const orig = btn.innerHTML;
        const copiedLabel = (I18N[currentLang] && I18N[currentLang].copied) || 'Copiado!';
        btn.textContent = copiedLabel;
        setTimeout(() => { btn.innerHTML = orig; }, 1800);
      });
    });
  }

  // ── Contact Form + Anti-Spam CAPTCHA ────────────────────────────────────
  function refreshCaptcha() {
    fetch('/api/captcha', { cache: 'no-store' })
      .then((r) => r.json())
      .then((d) => {
        const q = document.getElementById('rbCaptchaQuestion');
        const ts = document.getElementById('rbFormTimestamp');
        if (q && d.question) q.textContent = d.question;
        if (ts && d.ts) ts.value = d.ts;
      })
      .catch(() => {});
  }

  function initContactForm() {
    const form = document.getElementById('rbContactForm');
    if (!form) return;
    const alertBox = document.getElementById('rbContactAlert');
    const submitBtn = document.getElementById('rbContactSubmit');
    const refreshBtn = document.getElementById('rbRefreshCaptcha');

    if (refreshBtn) refreshBtn.addEventListener('click', refreshCaptcha);

    function showAlert(type, msg) {
      if (!alertBox) return;
      alertBox.className = `rb-alert show ${type}`;
      alertBox.textContent = msg;
    }

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const name = form.querySelector('[name="name"]').value.trim();
      const email = form.querySelector('[name="email"]').value.trim();
      const phone = form.querySelector('[name="phone"]').value.trim();
      const message = form.querySelector('[name="message"]').value.trim();
      const captcha = form.querySelector('[name="captcha"]').value.trim();
      const hp = form.querySelector('[name="website_url"]').value.trim();
      const ts = form.querySelector('[name="form_ts"]').value;

      if (!name || !email || !phone || !message || !captcha) {
        showAlert('error', 'Por favor, preencha todos os campos obrigatórios.');
        return;
      }
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        showAlert('error', 'Por favor, introduza um endereço de email válido.');
        return;
      }
      if (!/^[+0-9()\s-]{7,25}$/.test(phone)) {
        showAlert('error', 'Por favor, introduza um número de telefone válido.');
        return;
      }

      submitBtn.disabled = true;
      const origLabel = submitBtn.textContent;
      submitBtn.textContent = (I18N[currentLang] && I18N[currentLang].form_sending) || 'A enviar...';

      try {
        const resp = await fetch('/api/contact', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN },
          body: JSON.stringify({ name, email, phone, message, captcha, website_url: hp, form_ts: ts, csrf_token: CSRF_TOKEN }),
        });
        const data = await resp.json();
        if (data.ok) {
          showAlert('success', data.message || 'Mensagem enviada com sucesso! Obrigado pelo contacto.');
          form.reset();
          refreshCaptcha();
        } else {
          showAlert('error', data.error || 'Não foi possível enviar a mensagem. Verifique os campos.');
          if (data.refresh_captcha) refreshCaptcha();
        }
      } catch (_) {
        showAlert('error', 'Erro de ligação ao servidor. Tente novamente.');
      } finally {
        submitBtn.disabled = false;
        submitBtn.textContent = origLabel;
      }
    });
  }

  // ── Init DOM ─────────────────────────────────────────────────────────────
  document.addEventListener('DOMContentLoaded', () => {
    applyLanguage(detectInitialLang(), false);

    document.querySelectorAll('.rb-lang-btn').forEach((btn) => {
      btn.addEventListener('click', () => applyLanguage(btn.getAttribute('data-lang') || 'pt', true));
    });

    // Header sticky shadow + mobile drawer
    const header = document.getElementById('rbHeader');
    const toggle = document.getElementById('rbMobileToggle');
    const drawer = document.getElementById('rbMobileDrawer');
    window.addEventListener('scroll', () => {
      if (header) header.classList.toggle('scrolled', window.scrollY > 12);
    }, { passive: true });
    if (toggle && drawer) {
      toggle.addEventListener('click', () => drawer.classList.toggle('open'));
      drawer.querySelectorAll('a').forEach((a) => a.addEventListener('click', () => drawer.classList.remove('open')));
    }

    // Cookie consent flow
    const existingConsent = getConsent();
    if (!existingConsent && banner) {
      banner.classList.add('show');
    } else if (existingConsent) {
      // Regista visita respeitando escolha do utilizador
      recordVisit(!!existingConsent.analytics);
    }

    const btnAccept = document.getElementById('rbCookieAcceptAll');
    const btnReject = document.getElementById('rbCookieRejectOpt');
    const btnConfig = document.getElementById('rbCookieConfigure');
    const btnSave = document.getElementById('rbCookieSave');
    const btnCloseModal = document.getElementById('rbCookieClose');

    if (btnAccept) btnAccept.addEventListener('click', () => saveConsent({ functional: true, analytics: true, marketing: true }));
    if (btnReject) btnReject.addEventListener('click', () => saveConsent({ functional: false, analytics: false, marketing: false }));
    if (btnConfig) btnConfig.addEventListener('click', openCookieModal);
    if (btnCloseModal) btnCloseModal.addEventListener('click', () => modal && modal.classList.remove('show'));
    if (btnSave) {
      btnSave.addEventListener('click', () => {
        saveConsent({
          functional: !!document.getElementById('ckFunctional')?.checked,
          analytics: !!document.getElementById('ckAnalytics')?.checked,
          marketing: !!document.getElementById('ckMarketing')?.checked,
        });
      });
    }
    document.querySelectorAll('[data-open-cookie-prefs]').forEach((el) => {
      el.addEventListener('click', (e) => {
        e.preventDefault();
        openCookieModal();
      });
    });

    // Reveal on scroll
    if ('IntersectionObserver' in window) {
      const io = new IntersectionObserver((entries) => {
        entries.forEach((en) => {
          if (en.isIntersecting) {
            en.target.classList.add('visible');
            io.unobserve(en.target);
          }
        });
      }, { threshold: 0.12 });
      document.querySelectorAll('.rb-reveal').forEach((el) => io.observe(el));
    } else {
      document.querySelectorAll('.rb-reveal').forEach((el) => el.classList.add('visible'));
    }

    initCopyButtons();
    initContactForm();
  });
})();

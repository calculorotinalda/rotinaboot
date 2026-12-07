<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
rb_enforce_admin_ip(false);
rb_start_session();

$existing = rb_auth_current_user();
if ($existing) {
    header('Location: ' . ($existing['must_change_password'] ? '/painel.php?view=change-password' : '/painel.php?view=dashboard'));
    exit;
}

$error = '';
if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) === 'POST') {
    if (!rb_verify_csrf((string) ($_POST['csrf_token'] ?? ''))) {
        $error = 'Sessão expirada ou token CSRF inválido. Tente novamente.';
    } else {
        $res = rb_auth_attempt(
            (string) ($_POST['identifier'] ?? ''),
            (string) ($_POST['password'] ?? ''),
            isset($_POST['computer_name']) ? (string) $_POST['computer_name'] : null,
            isset($_POST['private_ip']) ? (string) $_POST['private_ip'] : null
        );
        if ($res['ok']) {
            header('Location: ' . (!empty($res['must_change_password']) ? '/painel.php?view=change-password' : '/painel.php?view=dashboard'));
            exit;
        }
        $error = (string) ($res['error'] ?? 'Falha na autenticação.');
    }
}

$csrf = rb_csrf_token();
?>
<!doctype html>
<html lang="pt">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Autenticação — Painel RotinaBoot Ultimate</title>
  <link rel="icon" type="image/svg+xml" href="/assets/icons/favicon.svg">
  <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/assets/css/admin.css?v=20261207">
</head>
<body class="rb-auth-body">
  <div class="rb-auth-card">
    <div style="text-align:center;margin-bottom:24px">
      <img src="/assets/images/logo.svg" alt="RotinaBoot" width="190" style="margin:0 auto 12px">
      <span class="rb-auth-badge">Painel Administrativo Seguro</span>
    </div>

    <?php if ($error !== ''): ?>
      <div class="rb-adm-alert error"><?= rb_e($error) ?></div>
    <?php endif; ?>

    <form method="post" action="/painel.php?view=login" id="rbLoginForm">
      <input type="hidden" name="csrf_token" value="<?= rb_e($csrf) ?>">

      <div class="rb-adm-field">
        <label for="fIdent">Utilizador ou Email</label>
        <input id="fIdent" name="identifier" type="text" required autocomplete="username" placeholder="rotina ou pedro@calculorotina.com" value="<?= rb_e($_POST['identifier'] ?? '') ?>">
      </div>

      <div class="rb-adm-field">
        <label for="fPass">Palavra-passe</label>
        <input id="fPass" name="password" type="password" required autocomplete="current-password" placeholder="••••••••">
      </div>

      <details style="margin:14px 0 18px;background:#F4F7FB;border:1px solid #E2E8F0;border-radius:10px;padding:10px 12px">
        <summary style="cursor:pointer;font-size:.8rem;font-weight:700;color:#475569">Identificação voluntária da estação de trabalho (opcional)</summary>
        <p style="font-size:.75rem;color:#64748B;margin:8px 0 10px">O navegador não expõe automaticamente o nome do computador nem o IP privado. Preencha apenas se desejar identificar esta estação no registo de sessões ativas.</p>
        <div class="rb-adm-field" style="margin-bottom:8px">
          <label for="fPc">Nome do computador (opcional)</label>
          <input id="fPc" name="computer_name" type="text" maxlength="120" placeholder="Ex.: DESKTOP-PEDRO">
        </div>
        <div class="rb-adm-field" style="margin-bottom:0">
          <label for="fPip">IP privado / LAN (opcional)</label>
          <input id="fPip" name="private_ip" type="text" maxlength="45" placeholder="Ex.: 192.168.1.50">
        </div>
      </details>

      <button type="submit" id="rbLoginBtn" class="rb-adm-btn orange" style="width:100%;justify-content:center;padding:13px">
        <span id="rbLoginBtnText">Iniciar Sessão Segura</span>
      </button>
    </form>

    <div style="margin-top:20px;padding-top:16px;border-top:1px solid #E2E8F0;display:flex;justify-content:space-between;align-items:center;font-size:.78rem;color:#64748B">
      <span>IP autorizado: <code><?= rb_e(rb_client_ip()) ?></code></span>
      <a href="/" style="color:#1D4ED8;font-weight:700;text-decoration:none">← Website</a>
    </div>
  </div>
  <script>
    document.getElementById('rbLoginForm')?.addEventListener('submit', function () {
      const btn = document.getElementById('rbLoginBtn');
      const txt = document.getElementById('rbLoginBtnText');
      if (btn) btn.disabled = true;
      if (txt) txt.textContent = 'A autenticar...';
    });
  </script>
</body>
</html>

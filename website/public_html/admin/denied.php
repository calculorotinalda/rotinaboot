<?php
declare(strict_types=1);

$displayIp = isset($blockedIp) ? (string) $blockedIp : (function_exists('rb_client_ip') ? rb_client_ip() : ($_SERVER['REMOTE_ADDR'] ?? ''));
?>
<!doctype html>
<html lang="pt">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>403 — Acesso Negado | RotinaBoot</title>
  <link rel="icon" type="image/svg+xml" href="/assets/icons/favicon.svg">
  <link rel="stylesheet" href="/assets/css/admin.css?v=20261207">
</head>
<body class="rb-auth-body">
  <div class="rb-auth-card" style="text-align:center;max-width:460px">
    <img src="/assets/images/logo.svg" alt="RotinaBoot" width="180" style="margin:0 auto 22px">
    <div style="width:64px;height:64px;border-radius:18px;background:#FEE2E2;color:#DC2626;display:flex;align-items:center;justify-content:center;margin:0 auto 18px">
      <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><line x1="9" y1="9" x2="15" y2="15"/><line x1="15" y1="9" x2="9" y2="15"/></svg>
    </div>
    <h1 style="margin:0 0 10px;font-size:1.5rem;color:#0F172A">Acesso Negado (403)</h1>
    <p style="margin:0 0 18px;color:#475569;font-size:.94rem">O acesso ao painel administrativo do <strong>RotinaBoot</strong> está protegido por restrição estrita de endereço IP público.</p>
    <div style="background:#F4F7FB;border:1px solid #E2E8F0;border-radius:10px;padding:12px;font-family:monospace;font-size:.86rem;color:#334155;margin-bottom:22px">
      IP detetado: <strong><?= htmlspecialchars($displayIp, ENT_QUOTES, 'UTF-8') ?></strong><br>
      Evento registado no sistema de segurança.
    </div>
    <a href="/" class="rb-adm-btn primary" style="display:inline-flex;text-decoration:none">Voltar ao Website Público</a>
  </div>
</body>
</html>

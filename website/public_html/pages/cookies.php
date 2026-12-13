<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/security.php';
rb_send_security_headers(false);
$policyVersion = rb_get_setting('policy_version', (string) rb_config('policy_version', '2026.1'));
?>
<!doctype html>
<html lang="pt">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Política de Cookies — RotinaBoot | Calculorotina Unip. Lda.</title>
  <link rel="icon" href="/favicon.ico" sizes="48x48">
  <link rel="icon" type="image/svg+xml" href="/assets/icons/favicon.svg?v=20261213">
  <link rel="stylesheet" href="/assets/css/style.css?v=20261208">
</head>
<body>
  <header class="rb-header">
    <div class="rb-container rb-nav-bar">
      <a href="/" class="rb-brand"><img src="/assets/images/logo.svg" alt="RotinaBoot" width="180" height="40"></a>
      <a href="/" class="rb-btn rb-btn-outline rb-btn-sm">← Voltar ao Website</a>
    </div>
  </header>
  <main class="rb-legal-wrap">
    <div class="rb-container">
      <article class="rb-legal-card">
        <span class="rb-eyebrow">Diretiva ePrivacy • Lei n.º 41/2004</span>
        <h1>Política de Cookies</h1>
        <p><strong>Versão da política:</strong> <?= rb_e($policyVersion) ?> &nbsp;|&nbsp; <strong>Entidade responsável:</strong> Calculorotina Unip. Lda. (<a href="mailto:pedro@calculorotina.com">pedro@calculorotina.com</a>)</p>

        <h2>1. O que são Cookies?</h2>
        <p>Cookies são pequenos ficheiros de texto armazenados no seu navegador quando visita um website. Permitem garantir o funcionamento seguro das sessões, memorizar preferências (como o idioma) e recolher estatísticas apenas mediante consentimento prévio.</p>

        <h2>2. Categorias de Cookies Utilizadas</h2>
        <ul>
          <li><strong>Estritamente Necessários (sempre ativos):</strong> <code>RBSESSID</code> (sessão segura e proteção CSRF/CAPTCHA do formulário) e <code>rb_cookie_consent_v1</code> (guarda a sua escolha de consentimento por 180 dias). Não requerem consentimento prévio por serem essenciais.</li>
          <li><strong>Funcionais (opcionais):</strong> <code>rb_lang</code> — memoriza o idioma escolhido (PT, ES, EN, FR, DE) para visitas futuras (365 dias).</li>
          <li><strong>Analíticos (opcionais):</strong> apenas ativos após consentimento explícito; permitem contabilizar estatísticas agregadas de visitas (sem fingerprinting invasivo e sem partilha com redes publicitárias).</li>
          <li><strong>Marketing (opcionais):</strong> atualmente inativos; este website não carrega rastreadores publicitários de terceiros.</li>
        </ul>

        <h2>3. Gestão e Revogação do Consentimento</h2>
        <p>Nenhum cookie não essencial é carregado antes da sua escolha no banner inicial. Pode alterar ou retirar o seu consentimento em qualquer momento clicando em <em>"Gerir Preferências de Cookies"</em> no rodapé da página inicial ou limpando os cookies do seu navegador.</p>
      </article>
    </div>
  </main>
</body>
</html>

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
  <title>Política de Privacidade — RotinaBoot | Calculorotina Unip. Lda.</title>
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
        <span class="rb-eyebrow">RGPD • Lei Portuguesa n.º 58/2019</span>
        <h1>Política de Privacidade</h1>
        <p><strong>Versão da política:</strong> <?= rb_e($policyVersion) ?> &nbsp;|&nbsp; <strong>Última atualização:</strong> <?= date('d/m/Y') ?></p>

        <h2>1. Responsável pelo Tratamento</h2>
        <p>A entidade responsável pelo tratamento dos dados pessoais recolhidos através do website <strong>rotinaboot.calculorotina.com</strong> é a <strong>Calculorotina Unip. Lda.</strong>, contactável através do endereço de email <a href="mailto:pedro@calculorotina.com">pedro@calculorotina.com</a> e do telefone <a href="tel:+351914716750">+351 914 716 750</a>.</p>

        <h2>2. Dados Pessoais Recolhidos e Finalidades</h2>
        <ul>
          <li><strong>Formulário de Contacto:</strong> nome, endereço de email, telefone e conteúdo da mensagem submetida voluntariamente, tratados exclusivamente para responder ao pedido de contacto ou suporte técnico (art. 6.º, n.º 1, al. b) e f) do RGPD).</li>
          <li><strong>Segurança e Distribuição de Software:</strong> registos técnicos estritamente necessários para prevenir abusos (rate-limiting, proteção CSRF, deteção de falhas nos downloads) e assegurar a integridade dos ficheiros distribuídos (interesse legítimo de segurança — art. 6.º, n.º 1, al. f) do RGPD).</li>
          <li><strong>Estatísticas Analíticas (mediante consentimento):</strong> apenas quando o utilizador aceita explicitamente cookies analíticos, recolhemos dados estatísticos de utilização (país/cidade aproximada, navegador, sistema operativo e página visitada).</li>
          <li><strong>Registo de Consentimento de Cookies:</strong> guardamos um identificador anónimo, a versão da política e as categorias escolhidas para cumprir a obrigação legal de demonstração de consentimento (art. 7.º do RGPD).</li>
        </ul>

        <h2>3. Donativos</h2>
        <p>Os donativos via MB WAY ou transferência bancária (IBAN) são efetuados diretamente na aplicação bancária do utilizador. Este website não recolhe, processa nem armazena dados de cartões bancários.</p>

        <h2>4. Prazo de Conservação</h2>
        <p>As mensagens de contacto são conservadas pelo período estritamente necessário ao tratamento do pedido e cumprimento de obrigações legais (máximo 24 meses). Os registos técnicos e analíticos são eliminados ou anonimizados periodicamente (até 12 meses).</p>

        <h2>5. Direitos dos Titulares dos Dados</h2>
        <p>Nos termos do RGPD e da Lei n.º 58/2019, o titular dos dados tem o direito de solicitar à <strong>Calculorotina Unip. Lda.</strong> o acesso, retificação, apagamento, limitação do tratamento, portabilidade dos dados e oposição ao tratamento, bem como de retirar o consentimento em qualquer momento, através de <a href="mailto:pedro@calculorotina.com">pedro@calculorotina.com</a>. Tem ainda o direito de apresentar reclamação junto da <strong>CNPD — Comissão Nacional de Proteção de Dados</strong> (<a href="https://www.cnpd.pt" target="_blank" rel="noopener">www.cnpd.pt</a>).</p>

        <h2>6. Segurança da Informação</h2>
        <p>Adotamos medidas técnicas e organizativas adequadas, incluindo comunicações cifradas HTTPS/TLS, armazenamento de credenciais e executáveis fora da pasta pública, consultas parametrizadas PDO, proteção CSRF/XSS e restrição estrita de acesso administrativo.</p>
      </article>
    </div>
  </main>
</body>
</html>

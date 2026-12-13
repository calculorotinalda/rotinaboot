<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/translations.php';

rb_send_security_headers(false);
rb_start_session();
rb_ensure_schema();

$lang = rb_detect_lang();
$allTranslations = rb_translations();
$t = $allTranslations[$lang] ?? $allTranslations['pt'];
$csrf = rb_csrf_token();
$policyVersion = rb_get_setting('policy_version', (string) rb_config('policy_version', '2026.1'));

// Gerar desafio CAPTCHA inicial para o formulário de contacto
$capA = random_int(2, 12);
$capB = random_int(1, 9);
$_SESSION['rb_captcha_answer'] = (string) ($capA + $capB);
$_SESSION['rb_captcha_ts'] = time();
$captchaQuestion = "{$capA} + {$capB} = ?";
$formTs = $_SESSION['rb_captcha_ts'];

$versions = rb_get_active_versions();
$winVer = $versions['windows'];
$macVer = $versions['macos'];

$contactEmail = rb_get_setting('contact_email', 'pedro@calculorotina.com');
$contactPhone = rb_get_setting('contact_phone', '+351 914 716 750');
$mbwayNumber  = rb_get_setting('mbway_number', '914716750');
$bankIban     = rb_get_setting('bank_iban', 'PT50 0033 00004544 7112 1140 5');
$gscVerify    = rb_get_setting('google_site_verification', '');
$canonicalUrl = 'https://rotinaboot.calculorotina.com/';
$ogImageUrl   = 'https://rotinaboot.calculorotina.com/assets/images/og-rotinaboot.png';

$flags = [
    'pt' => ['flag' => '🇵🇹', 'code' => 'PT', 'label' => 'Português'],
    'es' => ['flag' => '🇪🇸', 'code' => 'ES', 'label' => 'Español'],
    'en' => ['flag' => '🇬🇧', 'code' => 'EN', 'label' => 'English'],
    'fr' => ['flag' => '🇫🇷', 'code' => 'FR', 'label' => 'Français'],
    'de' => ['flag' => '🇩🇪', 'code' => 'DE', 'label' => 'Deutsch'],
];

$renderLangButtons = static function () use ($flags, $lang): string {
    $html = '<div class="rb-lang-switcher" role="group" aria-label="Idioma">';
    foreach ($flags as $code => $meta) {
        $active = $code === $lang ? ' active' : '';
        $html .= '<button type="button" class="rb-lang-btn' . $active . '" data-lang="' . $code . '" title="' . rb_e($meta['label']) . '">'
            . '<span aria-hidden="true">' . $meta['flag'] . '</span><span>' . $meta['code'] . '</span></button>';
    }
    $html .= '</div>';
    return $html;
};
?>
<!doctype html>
<html lang="<?= rb_e($lang) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= rb_e($t['meta_title']) ?></title>
  <meta name="description" content="<?= rb_e($t['meta_desc']) ?>">
  <meta name="keywords" content="RotinaBoot, USB bootavel, criar pen USB Windows 11, bypass TPM 2.0, autounattend.xml, gravar DMG macOS no Windows, Rufus alternativa, Calculorotina">
  <meta name="author" content="Calculorotina Unip. Lda.">
  <meta name="theme-color" content="#1D4ED8">
  <meta name="robots" content="index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1">
  <?php if ($gscVerify !== ''): ?>
  <meta name="google-site-verification" content="<?= rb_e($gscVerify) ?>">
  <?php endif; ?>
  <link rel="canonical" href="<?= rb_e($canonicalUrl) ?>">
  <link rel="alternate" hreflang="pt" href="https://rotinaboot.calculorotina.com/?lang=pt">
  <link rel="alternate" hreflang="es" href="https://rotinaboot.calculorotina.com/?lang=es">
  <link rel="alternate" hreflang="en" href="https://rotinaboot.calculorotina.com/?lang=en">
  <link rel="alternate" hreflang="fr" href="https://rotinaboot.calculorotina.com/?lang=fr">
  <link rel="alternate" hreflang="de" href="https://rotinaboot.calculorotina.com/?lang=de">
  <link rel="alternate" hreflang="x-default" href="https://rotinaboot.calculorotina.com/">
  <link rel="manifest" href="/site.webmanifest">
  <link rel="icon" href="/favicon.ico" sizes="48x48">
  <link rel="icon" type="image/svg+xml" href="/assets/icons/favicon.svg?v=20261213">
  <link rel="icon" type="image/png" sizes="48x48" href="/assets/icons/favicon-48.png?v=20261213">
  <link rel="icon" type="image/png" sizes="192x192" href="/assets/icons/favicon-192.png?v=20261213">
  <link rel="apple-touch-icon" sizes="180x180" href="/assets/icons/apple-touch-icon.png?v=20261213">

  <!-- Open Graph / Social -->
  <meta property="og:type" content="website">
  <meta property="og:url" content="<?= rb_e($canonicalUrl) ?>">
  <meta property="og:title" content="<?= rb_e($t['meta_title']) ?>">
  <meta property="og:description" content="<?= rb_e($t['meta_desc']) ?>">
  <meta property="og:site_name" content="RotinaBoot — Calculorotina Unip. Lda.">
  <meta property="og:image" content="<?= rb_e($ogImageUrl) ?>">
  <meta property="og:image:width" content="1200">
  <meta property="og:image:height" content="630">
  <meta property="og:image:alt" content="RotinaBoot — Criação profissional de unidades USB de arranque Windows e macOS">
  <meta property="og:locale" content="pt_PT">
  <meta property="og:locale:alternate" content="es_ES">
  <meta property="og:locale:alternate" content="en_GB">
  <meta property="og:locale:alternate" content="fr_FR">
  <meta property="og:locale:alternate" content="de_DE">

  <!-- Twitter / X Card -->
  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:title" content="<?= rb_e($t['meta_title']) ?>">
  <meta name="twitter:description" content="<?= rb_e($t['meta_desc']) ?>">
  <meta name="twitter:image" content="<?= rb_e($ogImageUrl) ?>">

  <!-- Structured Data (Schema.org @graph: WebSite + Organization + SoftwareApplication + FAQPage) -->
  <script type="application/ld+json">
  <?= json_encode([
      '@context' => 'https://schema.org',
      '@graph' => [
          [
              '@type' => 'WebSite',
              '@id' => $canonicalUrl . '#website',
              'url' => $canonicalUrl,
              'name' => 'RotinaBoot',
              'description' => $t['meta_desc'],
              'inLanguage' => ['pt-PT', 'es', 'en', 'fr', 'de'],
          ],
          [
              '@type' => 'Organization',
              '@id' => $canonicalUrl . '#organization',
              'name' => 'Calculorotina Unip. Lda.',
              'url' => $canonicalUrl,
              'logo' => 'https://rotinaboot.calculorotina.com/assets/images/logo.svg',
              'email' => $contactEmail,
              'telephone' => $contactPhone,
          ],
          [
              '@type' => 'SoftwareApplication',
              '@id' => $canonicalUrl . '#software',
              'name' => 'RotinaBoot',
              'operatingSystem' => 'Windows 10, Windows 11',
              'applicationCategory' => 'UtilitiesApplication',
              'softwareVersion' => $winVer['version_number'] ?? '1.2.1',
              'fileSize' => $winVer['size_formatted'] ?? '95 MB',
              'downloadUrl' => 'https://rotinaboot.calculorotina.com/download/windows',
              'url' => $canonicalUrl,
              'image' => $ogImageUrl,
              'description' => $t['meta_desc'],
              'featureList' => [
                  'Criação de pens USB de arranque Windows (GPT/UEFI e MBR/BIOS)',
                  'Personalização Windows: bypass TPM 2.0, RAM, Secure Boot, conta local e Bypass Windows 11 onboarding',
                  'Edição dedicada para gravar imagens macOS (.DMG UDIF/zlib e .ISO) a partir de Windows',
                  'Verificação de integridade SHA-256 em todas as versões oficiais',
              ],
              'publisher' => ['@id' => $canonicalUrl . '#organization'],
              'offers' => [
                  '@type' => 'Offer',
                  'price' => '0',
                  'priceCurrency' => 'EUR',
                  'availability' => 'https://schema.org/InStock',
              ],
          ],
          [
              '@type' => 'FAQPage',
              'mainEntity' => [
                  [
                      '@type' => 'Question',
                      'name' => 'O que é o RotinaBoot?',
                      'acceptedAnswer' => [
                          '@type' => 'Answer',
                          'text' => 'O RotinaBoot é uma aplicação utilitária desenvolvida pela Calculorotina Unip. Lda. para criar unidades USB de arranque a partir de imagens ISO Windows e imagens DMG/ISO macOS, com deteção automática de USB e verificação SHA-256.',
                      ],
                  ],
                  [
                      '@type' => 'Question',
                      'name' => 'O RotinaBoot permite contornar os requisitos TPM 2.0 e onboarding do Windows 11?',
                      'acceptedAnswer' => [
                          '@type' => 'Answer',
                          'text' => 'Sim. A edição Windows inclui opções de Experiência do Utilizador Windows (bypass de 4 GB RAM, Secure Boot, TPM 2.0, conta Microsoft online, conta local e Bypass Windows 11 onboarding via autounattend.xml).',
                      ],
                  ],
                  [
                      '@type' => 'Question',
                      'name' => 'Como funciona o RotinaBoot para macOS?',
                      'acceptedAnswer' => [
                          '@type' => 'Answer',
                          'text' => 'O rotinaboot-macos.exe é um utilitário Windows dedicado a gravar imagens macOS (.DMG UDIF/zlib e .ISO) em pens USB, suportando gravação direta bloco-a-bloco, modo híbrido GPT+EFI e injeção opcional de pasta EFI (OpenCore/Clover).',
                      ],
                  ],
              ],
          ],
      ],
  ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>
  </script>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/assets/css/style.css?v=20261208">
</head>
<body>

  <!-- HEADER STICKY -->
  <header class="rb-header" id="rbHeader">
    <div class="rb-container rb-nav-bar">
      <a href="#inicio" class="rb-brand" aria-label="RotinaBoot">
        <img src="/assets/images/logo.svg" alt="RotinaBoot — Calculorotina Unip. Lda." width="190" height="42">
      </a>

      <nav aria-label="Navegação principal">
        <ul class="rb-nav-links">
          <li><a href="#inicio" data-i18n="nav_home"><?= rb_e($t['nav_home']) ?></a></li>
          <li><a href="#solucao" data-i18n="nav_solution"><?= rb_e($t['nav_solution']) ?></a></li>
          <li><a href="#funcionalidades" data-i18n="nav_features"><?= rb_e($t['nav_features']) ?></a></li>
          <li><a href="#donativos" data-i18n="nav_donations"><?= rb_e($t['nav_donations']) ?></a></li>
          <li><a href="#contactos" data-i18n="nav_contact"><?= rb_e($t['nav_contact']) ?></a></li>
        </ul>
      </nav>

      <?= $renderLangButtons() ?>

      <button type="button" class="rb-mobile-toggle" id="rbMobileToggle" aria-label="Abrir menu">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
      </button>
    </div>

    <!-- Mobile Drawer -->
    <div class="rb-mobile-drawer" id="rbMobileDrawer">
      <ul>
        <li><a href="#inicio" data-i18n="nav_home"><?= rb_e($t['nav_home']) ?></a></li>
        <li><a href="#solucao" data-i18n="nav_solution"><?= rb_e($t['nav_solution']) ?></a></li>
        <li><a href="#funcionalidades" data-i18n="nav_features"><?= rb_e($t['nav_features']) ?></a></li>
        <li><a href="#donativos" data-i18n="nav_donations"><?= rb_e($t['nav_donations']) ?></a></li>
        <li><a href="#contactos" data-i18n="nav_contact"><?= rb_e($t['nav_contact']) ?></a></li>
      </ul>
      <?= $renderLangButtons() ?>
    </div>
  </header>

  <main>
    <!-- SECÇÃO INÍCIO -->
    <section id="inicio" class="rb-hero">
      <div class="rb-container rb-hero-grid">
        <div>
          <div class="rb-pill-badge">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
            <span data-i18n="hero_badge"><?= rb_e($t['hero_badge']) ?></span>
          </div>
          <h1>Rotina<span>Boot</span></h1>
          <p class="rb-hero-lead" data-i18n="hero_subtitle"><?= rb_e($t['hero_subtitle']) ?></p>
          <p class="rb-hero-desc" data-i18n="hero_desc"><?= rb_e($t['hero_desc']) ?></p>

          <div class="rb-hero-actions">
            <a href="/download/windows" class="rb-btn rb-btn-orange<?= ($winVer && $winVer['available']) ? '' : ' disabled' ?>">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M2 3.5L10.5 2.3V11H2V3.5ZM11.8 2.1L22 0.7V11H11.8V2.1ZM2 12.3H10.5V21.1L2 19.9V12.3ZM11.8 12.3H22V22.7L11.8 21.3V12.3Z"/></svg>
              <span data-i18n="btn_dl_win"><?= rb_e($t['btn_dl_win']) ?></span>
            </a>
            <a href="/download/macos" class="rb-btn rb-btn-blue<?= ($macVer && $macVer['available']) ? '' : ' disabled' ?>">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M18 3a3 3 0 0 0-3 3v12a3 3 0 0 0 3 3 3 3 0 0 0 3-3 3 3 0 0 0-3-3H6a3 3 0 0 0-3 3 3 3 0 0 0 3 3 3 3 0 0 0 3-3V6a3 3 0 0 0-3-3 3 3 0 0 0-3 3 3 3 0 0 0 3 3h12a3 3 0 0 0 3-3 3 3 0 0 0-3-3z"/></svg>
              <span data-i18n="btn_dl_mac"><?= rb_e($t['btn_dl_mac']) ?></span>
            </a>
            <a href="#funcionalidades" class="rb-btn rb-btn-outline">
              <span data-i18n="btn_features"><?= rb_e($t['btn_features']) ?></span>
            </a>
          </div>

          <div class="rb-hero-pills">
            <span class="rb-stat-chip">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#16A34A" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
              <span data-i18n="hero_stat_1"><?= rb_e($t['hero_stat_1']) ?></span>
            </span>
            <span class="rb-stat-chip">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#1D4ED8" stroke-width="2.3"><rect x="2" y="4" width="20" height="16" rx="3"/><line x1="6" y1="12" x2="18" y2="12"/></svg>
              <span data-i18n="hero_stat_2"><?= rb_e($t['hero_stat_2']) ?></span>
            </span>
            <span class="rb-stat-chip">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#F97316" stroke-width="2.3"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="2.5"/></svg>
              <span data-i18n="hero_stat_3"><?= rb_e($t['hero_stat_3']) ?></span>
            </span>
          </div>
        </div>

        <div class="rb-hero-visual">
          <img src="/assets/images/hero-mockup.svg" alt="Interface do software RotinaBoot" width="580" height="430">
        </div>
      </div>
    </section>

    <!-- SECÇÃO SOLUÇÃO -->
    <section id="solucao" class="rb-section rb-section-white">
      <div class="rb-container">
        <div class="rb-section-head rb-reveal">
          <span class="rb-eyebrow" data-i18n="sol_eyebrow"><?= rb_e($t['sol_eyebrow']) ?></span>
          <h2 data-i18n="sol_title"><?= rb_e($t['sol_title']) ?></h2>
          <p data-i18n="sol_desc"><?= rb_e($t['sol_desc']) ?></p>
        </div>

        <div class="rb-solution-grid">
          <!-- Cartão Windows -->
          <article class="rb-card rb-reveal">
            <div class="rb-card-top">
              <div class="rb-os-icon win" aria-hidden="true">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="currentColor"><path d="M2 3.5L10.5 2.3V11H2V3.5ZM11.8 2.1L22 0.7V11H11.8V2.1ZM2 12.3H10.5V21.1L2 19.9V12.3ZM11.8 12.3H22V22.7L11.8 21.3V12.3Z"/></svg>
              </div>
              <div>
                <h3 data-i18n="win_card_title"><?= rb_e($t['win_card_title']) ?></h3>
                <p data-i18n="win_card_sub"><?= rb_e($t['win_card_sub']) ?></p>
              </div>
            </div>

            <p style="margin:0;color:var(--rb-muted);font-size:.93rem" data-i18n="win_card_desc"><?= rb_e($t['win_card_desc']) ?></p>

            <div class="rb-meta-table">
              <div class="rb-meta-row">
                <span data-i18n="lbl_file"><?= rb_e($t['lbl_file']) ?></span>
                <strong><?= rb_e($winVer['file_name'] ?? 'rotinaboot.exe') ?></strong>
              </div>
              <div class="rb-meta-row">
                <span data-i18n="lbl_os"><?= rb_e($t['lbl_os']) ?></span>
                <strong data-i18n="win_card_os"><?= rb_e($t['win_card_os']) ?></strong>
              </div>
              <div class="rb-meta-row">
                <span data-i18n="lbl_version"><?= rb_e($t['lbl_version']) ?></span>
                <strong><?= $winVer ? 'v' . rb_e($winVer['version_number']) : '—' ?></strong>
              </div>
              <div class="rb-meta-row">
                <span data-i18n="lbl_size"><?= rb_e($t['lbl_size']) ?></span>
                <strong><?= $winVer ? rb_e($winVer['size_formatted']) : '—' ?></strong>
              </div>
              <div class="rb-meta-row">
                <span data-i18n="lbl_updated"><?= rb_e($t['lbl_updated']) ?></span>
                <strong><?= $winVer ? rb_e(date('d/m/Y', strtotime((string) $winVer['release_date']))) : '—' ?></strong>
              </div>
            </div>

            <?php if ($winVer && !empty($winVer['sha256_hash'])): ?>
              <div class="rb-sha-box" title="<?= rb_e($winVer['sha256_hash']) ?>">
                <code>SHA-256: <?= rb_e($winVer['sha256_hash']) ?></code>
                <button type="button" class="rb-btn rb-btn-outline rb-btn-sm" data-copy="<?= rb_e($winVer['sha256_hash']) ?>" data-i18n="copy_sha"><?= rb_e($t['copy_sha']) ?></button>
              </div>
            <?php endif; ?>

            <div class="rb-card-actions">
              <?php if ($winVer && $winVer['available']): ?>
                <a href="/download/windows" class="rb-btn rb-btn-orange">
                  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                  <span data-i18n="btn_download_now"><?= rb_e($t['btn_download_now']) ?></span>
                </a>
              <?php else: ?>
                <button type="button" class="rb-btn rb-btn-outline disabled" disabled data-i18n="btn_unavailable"><?= rb_e($t['btn_unavailable']) ?></button>
              <?php endif; ?>
            </div>
          </article>

          <!-- Cartão macOS -->
          <article class="rb-card rb-reveal">
            <div class="rb-card-top">
              <div class="rb-os-icon mac" aria-hidden="true">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M18 3a3 3 0 0 0-3 3v12a3 3 0 0 0 3 3 3 3 0 0 0 3-3 3 3 0 0 0-3-3H6a3 3 0 0 0-3 3 3 3 0 0 0 3 3 3 3 0 0 0 3-3V6a3 3 0 0 0-3-3 3 3 0 0 0-3 3 3 3 0 0 0 3 3h12a3 3 0 0 0 3-3 3 3 0 0 0-3-3z"/></svg>
              </div>
              <div>
                <h3 data-i18n="mac_card_title"><?= rb_e($t['mac_card_title']) ?></h3>
                <p data-i18n="mac_card_sub"><?= rb_e($t['mac_card_sub']) ?></p>
              </div>
            </div>

            <p style="margin:0 0 14px;color:var(--rb-muted);font-size:.93rem" data-i18n="mac_card_desc"><?= rb_e($t['mac_card_desc']) ?></p>

            <?php
              $macFileName = (string) ($macVer['file_name'] ?? 'rotinaboot-macos.exe');
              $isMacExe = str_ends_with(strtolower($macFileName), '.exe');
            ?>
            <?php if ($isMacExe): ?>
              <div class="rb-compat-note" data-i18n="mac_format_notice"><?= rb_e($t['mac_format_notice']) ?></div>
            <?php endif; ?>

            <div class="rb-meta-table">
              <div class="rb-meta-row">
                <span data-i18n="lbl_file"><?= rb_e($t['lbl_file']) ?></span>
                <strong><?= rb_e($macFileName) ?></strong>
              </div>
              <div class="rb-meta-row">
                <span data-i18n="lbl_os"><?= rb_e($t['lbl_os']) ?></span>
                <strong data-i18n="mac_card_os"><?= rb_e($t['mac_card_os']) ?></strong>
              </div>
              <div class="rb-meta-row">
                <span data-i18n="lbl_version"><?= rb_e($t['lbl_version']) ?></span>
                <strong><?= $macVer ? 'v' . rb_e($macVer['version_number']) : '—' ?></strong>
              </div>
              <div class="rb-meta-row">
                <span data-i18n="lbl_size"><?= rb_e($t['lbl_size']) ?></span>
                <strong><?= $macVer ? rb_e($macVer['size_formatted']) : '—' ?></strong>
              </div>
              <div class="rb-meta-row">
                <span data-i18n="lbl_updated"><?= rb_e($t['lbl_updated']) ?></span>
                <strong><?= $macVer ? rb_e(date('d/m/Y', strtotime((string) $macVer['release_date']))) : '—' ?></strong>
              </div>
            </div>

            <?php if ($macVer && !empty($macVer['sha256_hash'])): ?>
              <div class="rb-sha-box" title="<?= rb_e($macVer['sha256_hash']) ?>">
                <code>SHA-256: <?= rb_e($macVer['sha256_hash']) ?></code>
                <button type="button" class="rb-btn rb-btn-outline rb-btn-sm" data-copy="<?= rb_e($macVer['sha256_hash']) ?>" data-i18n="copy_sha"><?= rb_e($t['copy_sha']) ?></button>
              </div>
            <?php endif; ?>

            <div class="rb-card-actions">
              <?php if ($macVer && $macVer['available']): ?>
                <a href="/download/macos" class="rb-btn rb-btn-blue">
                  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                  <span data-i18n="btn_download_now"><?= rb_e($t['btn_download_now']) ?></span>
                </a>
              <?php else: ?>
                <button type="button" class="rb-btn rb-btn-outline disabled" disabled data-i18n="btn_unavailable"><?= rb_e($t['btn_unavailable']) ?></button>
              <?php endif; ?>
            </div>
          </article>
        </div>
      </div>
    </section>

    <!-- SECÇÃO FUNCIONALIDADES -->
    <section id="funcionalidades" class="rb-section rb-section-light">
      <div class="rb-container">
        <div class="rb-section-head rb-reveal">
          <span class="rb-eyebrow" data-i18n="feat_eyebrow"><?= rb_e($t['feat_eyebrow']) ?></span>
          <h2 data-i18n="feat_title"><?= rb_e($t['feat_title']) ?></h2>
          <p data-i18n="feat_desc"><?= rb_e($t['feat_desc']) ?></p>
        </div>

        <div class="rb-features-grid">
          <div class="rb-feature-card rb-reveal">
            <div class="rb-feat-icon"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg></div>
            <h3 data-i18n="f1_title"><?= rb_e($t['f1_title']) ?></h3>
            <p data-i18n="f1_desc"><?= rb_e($t['f1_desc']) ?></p>
          </div>
          <div class="rb-feature-card rb-reveal">
            <div class="rb-feat-icon orange"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg></div>
            <h3 data-i18n="f2_title"><?= rb_e($t['f2_title']) ?></h3>
            <p data-i18n="f2_desc"><?= rb_e($t['f2_desc']) ?></p>
          </div>
          <div class="rb-feature-card rb-reveal">
            <div class="rb-feat-icon"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg></div>
            <h3 data-i18n="f3_title"><?= rb_e($t['f3_title']) ?></h3>
            <p data-i18n="f3_desc"><?= rb_e($t['f3_desc']) ?></p>
          </div>
          <div class="rb-feature-card rb-reveal">
            <div class="rb-feat-icon orange"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="16 16 12 12 8 16"/><line x1="12" y1="12" x2="12" y2="21"/><path d="M20.39 18.39A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.3"/></svg></div>
            <h3 data-i18n="f4_title"><?= rb_e($t['f4_title']) ?></h3>
            <p data-i18n="f4_desc"><?= rb_e($t['f4_desc']) ?></p>
          </div>
          <div class="rb-feature-card rb-reveal">
            <div class="rb-feat-icon"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><polyline points="9 12 11 14 15 10"/></svg></div>
            <h3 data-i18n="f5_title"><?= rb_e($t['f5_title']) ?></h3>
            <p data-i18n="f5_desc"><?= rb_e($t['f5_desc']) ?></p>
          </div>
          <div class="rb-feature-card rb-reveal">
            <div class="rb-feat-icon orange"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg></div>
            <h3 data-i18n="f6_title"><?= rb_e($t['f6_title']) ?></h3>
            <p data-i18n="f6_desc"><?= rb_e($t['f6_desc']) ?></p>
          </div>
        </div>
      </div>
    </section>

    <!-- SECÇÃO DONATIVOS -->
    <section id="donativos" class="rb-section rb-donations-band">
      <div class="rb-container">
        <div class="rb-section-head rb-reveal">
          <span class="rb-eyebrow" data-i18n="don_eyebrow"><?= rb_e($t['don_eyebrow']) ?></span>
          <h2 data-i18n="don_title"><?= rb_e($t['don_title']) ?></h2>
          <p data-i18n="don_desc"><?= rb_e($t['don_desc']) ?></p>
        </div>

        <div class="rb-donations-grid">
          <!-- MB WAY -->
          <div class="rb-card rb-reveal">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:8px">
              <img src="/assets/images/mbway.svg" alt="MB WAY" width="128" height="40">
              <span style="font-size:.78rem;font-weight:800;color:var(--rb-orange);background:var(--rb-orange-soft);padding:5px 10px;border-radius:999px">Portugal</span>
            </div>
            <p style="margin:6px 0 0;font-size:.82rem;font-weight:700;color:var(--rb-muted);text-transform:uppercase;letter-spacing:.06em" data-i18n="mbway_label"><?= rb_e($t['mbway_label']) ?></p>
            <div class="rb-pay-value">
              <span><?= rb_e($mbwayNumber) ?></span>
              <button type="button" class="rb-btn rb-btn-orange rb-btn-sm" data-copy="<?= rb_e($mbwayNumber) ?>" data-i18n="mbway_btn"><?= rb_e($t['mbway_btn']) ?></button>
            </div>
            <p style="margin:0;font-size:.9rem;color:var(--rb-muted)" data-i18n="mbway_steps"><?= rb_e($t['mbway_steps']) ?></p>
          </div>

          <!-- Transferência Bancária -->
          <div class="rb-card rb-reveal">
            <div style="display:flex;align-items:center;gap:12px;margin-bottom:8px">
              <div class="rb-feat-icon" style="margin:0;width:42px;height:42px">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 21h18"/><path d="M3 10h18"/><path d="M5 6l7-3 7 3"/><path d="M4 10v11"/><path d="M20 10v11"/><path d="M8 14v3"/><path d="M12 14v3"/><path d="M16 14v3"/></svg>
              </div>
              <h3 style="margin:0;font-size:1.18rem;font-weight:800;color:#0F172A" data-i18n="bank_title"><?= rb_e($t['bank_title']) ?></h3>
            </div>
            <p style="margin:6px 0 0;font-size:.82rem;font-weight:700;color:var(--rb-muted);text-transform:uppercase;letter-spacing:.06em" data-i18n="bank_label"><?= rb_e($t['bank_label']) ?></p>
            <div class="rb-pay-value">
              <span style="font-size:.98rem"><?= rb_e($bankIban) ?></span>
              <button type="button" class="rb-btn rb-btn-blue rb-btn-sm" data-copy="<?= rb_e($bankIban) ?>" data-i18n="bank_btn"><?= rb_e($t['bank_btn']) ?></button>
            </div>
            <p style="margin:0;font-size:.9rem;color:var(--rb-muted)" data-i18n="bank_steps"><?= rb_e($t['bank_steps']) ?></p>
          </div>
        </div>

        <p class="rb-don-note" data-i18n="don_note"><?= rb_e($t['don_note']) ?></p>
      </div>
    </section>

    <!-- SECÇÃO CONTACTOS -->
    <section id="contactos" class="rb-section rb-section-white">
      <div class="rb-container">
        <div class="rb-section-head rb-reveal">
          <span class="rb-eyebrow" data-i18n="con_eyebrow"><?= rb_e($t['con_eyebrow']) ?></span>
          <h2 data-i18n="con_title"><?= rb_e($t['con_title']) ?></h2>
          <p data-i18n="con_desc"><?= rb_e($t['con_desc']) ?></p>
        </div>

        <div class="rb-contact-grid">
          <div class="rb-contact-cards rb-reveal">
            <div class="rb-contact-item">
              <div class="rb-feat-icon orange" style="margin:0">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
              </div>
              <div>
                <h4 data-i18n="con_phone_lbl"><?= rb_e($t['con_phone_lbl']) ?></h4>
                <a href="tel:<?= rb_e(preg_replace('/\s+/', '', $contactPhone)) ?>"><?= rb_e($contactPhone) ?></a>
                <div style="font-size:.78rem;color:var(--rb-blue);font-weight:600" data-i18n="con_phone_cta"><?= rb_e($t['con_phone_cta']) ?></div>
              </div>
            </div>

            <div class="rb-contact-item">
              <div class="rb-feat-icon" style="margin:0">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
              </div>
              <div>
                <h4 data-i18n="con_email_lbl"><?= rb_e($t['con_email_lbl']) ?></h4>
                <a href="mailto:<?= rb_e($contactEmail) ?>"><?= rb_e($contactEmail) ?></a>
                <div style="font-size:.78rem;color:var(--rb-blue);font-weight:600" data-i18n="con_email_cta"><?= rb_e($t['con_email_cta']) ?></div>
              </div>
            </div>

            <div class="rb-contact-item">
              <div class="rb-feat-icon" style="margin:0">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 21h18"/><path d="M5 21V7l8-4v18"/><path d="M19 21V11l-6-4"/><path d="M9 9v.01"/><path d="M9 12v.01"/><path d="M9 15v.01"/></svg>
              </div>
              <div>
                <h4 data-i18n="con_company_lbl"><?= rb_e($t['con_company_lbl']) ?></h4>
                <p>Calculorotina Unip. Lda.</p>
                <div style="font-size:.78rem;color:var(--rb-muted)">rotinaboot.calculorotina.com</div>
              </div>
            </div>
          </div>

          <div class="rb-form-card rb-reveal">
            <h3 data-i18n="form_title"><?= rb_e($t['form_title']) ?></h3>
            <div class="rb-alert" id="rbContactAlert" role="alert"></div>

            <form id="rbContactForm" novalidate>
              <input type="hidden" name="csrf_token" value="<?= rb_e($csrf) ?>">
              <input type="hidden" name="form_ts" id="rbFormTimestamp" value="<?= rb_e($formTs) ?>">
              <!-- Campo honeypot invisível para bots -->
              <div class="rb-hp-field" aria-hidden="true">
                <label>Website<input type="text" name="website_url" tabindex="-1" autocomplete="off"></label>
              </div>

              <div class="rb-field">
                <label for="cName" data-i18n="form_name"><?= rb_e($t['form_name']) ?></label>
                <input class="rb-input" id="cName" name="name" type="text" required maxlength="120" autocomplete="name">
              </div>

              <div class="rb-form-row">
                <div class="rb-field">
                  <label for="cEmail" data-i18n="form_email"><?= rb_e($t['form_email']) ?></label>
                  <input class="rb-input" id="cEmail" name="email" type="email" required maxlength="190" autocomplete="email">
                </div>
                <div class="rb-field">
                  <label for="cPhone" data-i18n="form_phone"><?= rb_e($t['form_phone']) ?></label>
                  <input class="rb-input" id="cPhone" name="phone" type="tel" required maxlength="25" placeholder="+351 ..." autocomplete="tel">
                </div>
              </div>

              <div class="rb-field">
                <label for="cMsg" data-i18n="form_message"><?= rb_e($t['form_message']) ?></label>
                <textarea class="rb-textarea" id="cMsg" name="message" required minlength="10" maxlength="5000"></textarea>
              </div>

              <div class="rb-field">
                <label for="cCaptcha" data-i18n="form_captcha"><?= rb_e($t['form_captcha']) ?></label>
                <div class="rb-captcha-row">
                  <span class="rb-captcha-q" id="rbCaptchaQuestion"><?= rb_e($captchaQuestion) ?></span>
                  <input class="rb-input" id="cCaptcha" name="captcha" type="text" inputmode="numeric" required style="max-width:110px" autocomplete="off">
                  <button type="button" class="rb-btn rb-btn-outline rb-btn-sm" id="rbRefreshCaptcha" title="Novo desafio">↻</button>
                </div>
              </div>

              <button type="submit" id="rbContactSubmit" class="rb-btn rb-btn-orange" style="width:100%" data-i18n="form_submit"><?= rb_e($t['form_submit']) ?></button>
              <p style="margin:12px 0 0;font-size:.78rem;color:var(--rb-muted)" data-i18n="form_privacy_hint"><?= rb_e($t['form_privacy_hint']) ?></p>
            </form>
          </div>
        </div>
      </div>
    </section>
  </main>

  <!-- RODAPÉ -->
  <footer class="rb-footer">
    <div class="rb-container">
      <div class="rb-footer-grid">
        <div>
          <img src="/assets/images/logo.svg" alt="RotinaBoot" width="180" height="40" style="margin-bottom:14px">
          <p style="margin:0 0 14px;font-size:.88rem;line-height:1.6" data-i18n="footer_desc"><?= rb_e($t['footer_desc']) ?></p>
          <p style="margin:0;font-size:.84rem"><strong>Calculorotina Unip. Lda.</strong><br>
            <a href="tel:<?= rb_e(preg_replace('/\s+/', '', $contactPhone)) ?>"><?= rb_e($contactPhone) ?></a> •
            <a href="mailto:<?= rb_e($contactEmail) ?>"><?= rb_e($contactEmail) ?></a>
          </p>
        </div>

        <div>
          <h4 data-i18n="footer_nav"><?= rb_e($t['footer_nav']) ?></h4>
          <ul>
            <li><a href="#inicio" data-i18n="nav_home"><?= rb_e($t['nav_home']) ?></a></li>
            <li><a href="#solucao" data-i18n="nav_solution"><?= rb_e($t['nav_solution']) ?></a></li>
            <li><a href="#funcionalidades" data-i18n="nav_features"><?= rb_e($t['nav_features']) ?></a></li>
            <li><a href="#donativos" data-i18n="nav_donations"><?= rb_e($t['nav_donations']) ?></a></li>
            <li><a href="#contactos" data-i18n="nav_contact"><?= rb_e($t['nav_contact']) ?></a></li>
          </ul>
        </div>

        <div>
          <h4 data-i18n="footer_downloads"><?= rb_e($t['footer_downloads']) ?></h4>
          <ul>
            <li><a href="/download/windows">RotinaBoot (Windows)</a></li>
            <li><a href="/download/macos">RotinaBoot para macOS</a></li>
            <li><a href="#donativos">MB WAY / IBAN</a></li>
          </ul>
        </div>

        <div>
          <h4 data-i18n="footer_legal"><?= rb_e($t['footer_legal']) ?></h4>
          <ul>
            <li><a href="/pages/privacy.php" data-i18n="link_privacy"><?= rb_e($t['link_privacy']) ?></a></li>
            <li><a href="/pages/cookies.php" data-i18n="link_cookies"><?= rb_e($t['link_cookies']) ?></a></li>
            <li><a href="/pages/terms.php" data-i18n="link_terms"><?= rb_e($t['link_terms']) ?></a></li>
            <li><a href="#" data-open-cookie-prefs data-i18n="link_cookie_prefs"><?= rb_e($t['link_cookie_prefs']) ?></a></li>
          </ul>
        </div>
      </div>

      <div class="rb-footer-bottom">
        <span data-i18n="footer_copy"><?= rb_e($t['footer_copy']) ?></span>
        <?= $renderLangButtons() ?>
      </div>
    </div>
  </footer>

  <!-- BANNER DE COOKIES (RGPD / ePrivacy) -->
  <div class="rb-cookie-banner" id="rbCookieBanner" role="dialog" aria-label="Consentimento de cookies">
    <div class="rb-cookie-inner">
      <div class="rb-cookie-copy">
        <h4 data-i18n="cookie_title"><?= rb_e($t['cookie_title']) ?></h4>
        <p data-i18n="cookie_text"><?= rb_e($t['cookie_text']) ?></p>
      </div>
      <div class="rb-cookie-btns">
        <button type="button" class="rb-btn rb-btn-outline rb-btn-sm" id="rbCookieConfigure" data-i18n="cookie_configure"><?= rb_e($t['cookie_configure']) ?></button>
        <button type="button" class="rb-btn rb-btn-outline rb-btn-sm" id="rbCookieRejectOpt" data-i18n="cookie_reject_opt"><?= rb_e($t['cookie_reject_opt']) ?></button>
        <button type="button" class="rb-btn rb-btn-blue rb-btn-sm" id="rbCookieAcceptAll" data-i18n="cookie_accept_all"><?= rb_e($t['cookie_accept_all']) ?></button>
      </div>
    </div>
  </div>

  <!-- MODAL DE PREFERÊNCIAS DE COOKIES -->
  <div class="rb-modal-backdrop" id="rbCookieModal" role="dialog" aria-modal="true" aria-labelledby="rbCookieModalTitle">
    <div class="rb-modal">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px">
        <h3 id="rbCookieModalTitle" style="margin:0;font-size:1.2rem;color:#0F172A" data-i18n="cookie_modal_title"><?= rb_e($t['cookie_modal_title']) ?></h3>
        <button type="button" id="rbCookieClose" style="border:none;background:none;font-size:1.4rem;cursor:pointer;color:var(--rb-muted)">&times;</button>
      </div>

      <div class="rb-cookie-cat">
        <div>
          <h5 data-i18n="cookie_cat_nec"><?= rb_e($t['cookie_cat_nec']) ?></h5>
          <p data-i18n="cookie_cat_nec_desc"><?= rb_e($t['cookie_cat_nec_desc']) ?></p>
        </div>
        <span style="font-size:.76rem;font-weight:800;color:var(--rb-success);white-space:nowrap" data-i18n="cookie_always_on"><?= rb_e($t['cookie_always_on']) ?></span>
      </div>

      <div class="rb-cookie-cat">
        <div>
          <h5 data-i18n="cookie_cat_fun"><?= rb_e($t['cookie_cat_fun']) ?></h5>
          <p data-i18n="cookie_cat_fun_desc"><?= rb_e($t['cookie_cat_fun_desc']) ?></p>
        </div>
        <input type="checkbox" id="ckFunctional" checked style="width:18px;height:18px;accent-color:var(--rb-blue)">
      </div>

      <div class="rb-cookie-cat">
        <div>
          <h5 data-i18n="cookie_cat_ana"><?= rb_e($t['cookie_cat_ana']) ?></h5>
          <p data-i18n="cookie_cat_ana_desc"><?= rb_e($t['cookie_cat_ana_desc']) ?></p>
        </div>
        <input type="checkbox" id="ckAnalytics" style="width:18px;height:18px;accent-color:var(--rb-blue)">
      </div>

      <div class="rb-cookie-cat">
        <div>
          <h5 data-i18n="cookie_cat_mkt"><?= rb_e($t['cookie_cat_mkt']) ?></h5>
          <p data-i18n="cookie_cat_mkt_desc"><?= rb_e($t['cookie_cat_mkt_desc']) ?></p>
        </div>
        <input type="checkbox" id="ckMarketing" style="width:18px;height:18px;accent-color:var(--rb-blue)">
      </div>

      <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:20px">
        <a href="/pages/cookies.php" class="rb-btn rb-btn-outline rb-btn-sm" data-i18n="link_cookies"><?= rb_e($t['link_cookies']) ?></a>
        <button type="button" class="rb-btn rb-btn-blue rb-btn-sm" id="rbCookieSave" data-i18n="cookie_save"><?= rb_e($t['cookie_save']) ?></button>
      </div>
    </div>
  </div>

  <script>
    window.RB_TRANSLATIONS = <?= json_encode($allTranslations, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    window.RB_POLICY_VERSION = <?= json_encode($policyVersion) ?>;
    window.RB_CSRF = <?= json_encode($csrf) ?>;
  </script>
  <script src="/assets/js/main.js?v=20261208" defer></script>
</body>
</html>

<?php
declare(strict_types=1);

/**
 * ROTINABOOT ULTIMATE — WordPress / Novamira Safe Coexistence Router
 * Instalado em: wp-content/novamira-sandbox/rotinaboot-ultimate.php
 *
 * Preserva 100% das rotas do WordPress (/wp-admin, /wp-login.php, /wp-json, Novamira)
 * enquanto serve o website RotinaBoot Ultimate, downloads controlados, API e /painel.php.
 */

if (!defined('ABSPATH')) {
    return;
}

if (!defined('RB_ROOT_PUBLIC')) {
    define('RB_ROOT_PUBLIC', __DIR__ . '/rotinaboot-app');
}

if (!is_dir(RB_ROOT_PUBLIC . '/includes')) {
    return;
}

require_once RB_ROOT_PUBLIC . '/includes/functions.php';

// Ativar monitorização segura de logins do WordPress (somente leitura)
$wpMonitorPlugin = RB_ROOT_PUBLIC . '/wp-monitor.php';
if (is_file($wpMonitorPlugin)) {
    require_once $wpMonitorPlugin;
}

add_action('init', static function (): void {
    if (PHP_SAPI === 'cli' || (defined('DOING_CRON') && DOING_CRON) || (defined('REST_REQUEST') && REST_REQUEST)) {
        return;
    }

    $reqUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    $path = '/' . trim((string) (parse_url($reqUri, PHP_URL_PATH) ?: ''), '/');

    // Nunca intercetar WordPress core, wp-admin, wp-login, REST API / Novamira ou wp-content
    if (
        str_starts_with($path, '/wp-admin') ||
        str_starts_with($path, '/wp-login') ||
        str_starts_with($path, '/wp-json') ||
        str_starts_with($path, '/wp-content') ||
        str_starts_with($path, '/wp-includes') ||
        str_starts_with($path, '/xmlrpc.php') ||
        str_starts_with($path, '/wp-cron.php')
    ) {
        return;
    }

    // Redirecionamento canónico 301 para https://rotinaboot.calculorotina.com
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);
    if ($host === 'www.rotinaboot.calculorotina.com' || ($host === 'rotinaboot.calculorotina.com' && !$isHttps)) {
        header('Location: https://rotinaboot.calculorotina.com' . $reqUri, true, 301);
        exit;
    }

    $routes = [
        '/'                  => RB_ROOT_PUBLIC . '/index.php',
        '/index.php'         => RB_ROOT_PUBLIC . '/index.php',
        '/painel.php'        => RB_ROOT_PUBLIC . '/painel.php',
        '/painel'            => RB_ROOT_PUBLIC . '/painel.php',
        '/admin/login.php'   => RB_ROOT_PUBLIC . '/admin/login.php',
        '/download/windows'  => RB_ROOT_PUBLIC . '/download/windows.php',
        '/download/windows.php' => RB_ROOT_PUBLIC . '/download/windows.php',
        '/download/macos'    => RB_ROOT_PUBLIC . '/download/macos.php',
        '/download/macos.php' => RB_ROOT_PUBLIC . '/download/macos.php',
        '/pages/privacy.php' => RB_ROOT_PUBLIC . '/pages/privacy.php',
        '/privacy'           => RB_ROOT_PUBLIC . '/pages/privacy.php',
        '/pages/cookies.php' => RB_ROOT_PUBLIC . '/pages/cookies.php',
        '/cookies'           => RB_ROOT_PUBLIC . '/pages/cookies.php',
        '/pages/terms.php'   => RB_ROOT_PUBLIC . '/pages/terms.php',
        '/terms'             => RB_ROOT_PUBLIC . '/pages/terms.php',
        '/api/contact'       => RB_ROOT_PUBLIC . '/api/contact.php',
        '/api/contact.php'   => RB_ROOT_PUBLIC . '/api/contact.php',
        '/api/visit'         => RB_ROOT_PUBLIC . '/api/visit.php',
        '/api/visit.php'     => RB_ROOT_PUBLIC . '/api/visit.php',
        '/api/consent'       => RB_ROOT_PUBLIC . '/api/consent.php',
        '/api/consent.php'   => RB_ROOT_PUBLIC . '/api/consent.php',
        '/api/captcha'       => RB_ROOT_PUBLIC . '/api/captcha.php',
        '/api/captcha.php'   => RB_ROOT_PUBLIC . '/api/captcha.php',
        '/api/admin'         => RB_ROOT_PUBLIC . '/api/admin.php',
        '/api/admin.php'     => RB_ROOT_PUBLIC . '/api/admin.php',
    ];

    if (isset($routes[$path]) && is_file($routes[$path])) {
        require $routes[$path];
        exit;
    }

    // Bloquear qualquer outra tentativa de acesso a /admin/*
    if (str_starts_with($path, '/admin')) {
        rb_enforce_admin_ip(false);
        header('Location: /painel.php', true, 302);
        exit;
    }
}, 1);

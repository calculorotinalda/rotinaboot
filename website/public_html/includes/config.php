<?php
declare(strict_types=1);

/**
 * ROTINABOOT ULTIMATE — Configuration Loader
 * Carrega configuração privada fora da pasta pública (storage/config.php).
 */

if (!defined('RB_ROOT_PUBLIC')) {
    define('RB_ROOT_PUBLIC', dirname(__DIR__));
}

if (!function_exists('rb_detect_storage_path')) {
    function rb_detect_storage_path(): string
    {
        // 1. Caminho dedicado fora do public_html no alojamento calculorotina
        $homeCandidate = '/home/calculorotina/rotinaboot-storage';
        if (is_dir('/home/calculorotina') && is_writable('/home/calculorotina')) {
            return $homeCandidate;
        }
        // 2. Pasta storage irmã de public_html (deployment standalone)
        $sibling = dirname(RB_ROOT_PUBLIC) . DIRECTORY_SEPARATOR . 'storage';
        if (is_dir($sibling) || is_writable(dirname(RB_ROOT_PUBLIC))) {
            return $sibling;
        }
        // 3. Fallback interno protegido por .htaccess
        return RB_ROOT_PUBLIC . DIRECTORY_SEPARATOR . 'storage';
    }
}

if (!function_exists('rb_ensure_storage_dirs')) {
    function rb_ensure_storage_dirs(string $base): void
    {
        $dirs = ['', 'downloads', 'logs', 'backups', 'uploads', 'cache'];
        foreach ($dirs as $sub) {
            $dir = $sub === '' ? $base : $base . DIRECTORY_SEPARATOR . $sub;
            if (!is_dir($dir)) {
                @mkdir($dir, 0750, true);
            }
        }
        $ht = $base . DIRECTORY_SEPARATOR . '.htaccess';
        if (!file_exists($ht)) {
            @file_put_contents(
                $ht,
                "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\nOptions -Indexes\n"
            );
        }
    }
}

if (!function_exists('rb_config')) {
    function rb_config(?string $dotKey = null, mixed $default = null, bool $forceReload = false): mixed
    {
        static $cfg = null;

        if ($cfg === null || $forceReload) {
            $storagePath = rb_detect_storage_path();
            rb_ensure_storage_dirs($storagePath);

            // Detetar DB do WordPress quando a plataforma coexiste com WP
            $wpHost = defined('DB_HOST') ? (string) DB_HOST : 'localhost';
            $wpPort = 3306;
            if (str_contains($wpHost, ':')) {
                [$h, $p] = explode(':', $wpHost, 2);
                if (ctype_digit($p)) {
                    $wpHost = $h;
                    $wpPort = (int) $p;
                }
            }

            $base = [
                'app_url'               => 'https://rotinaboot.calculorotina.com',
                'company_name'          => 'Calculorotina Unip. Lda.',
                'contact_email'         => 'pedro@calculorotina.com',
                'contact_phone'         => '+351 914 716 750',
                'mbway_number'          => '914716750',
                'bank_iban'             => 'PT50 0033 00004544 7112 1140 5',
                'policy_version'        => '2026.1',
                'storage_path'          => $storagePath,
                'backup_retention_days' => 30,
                'db' => [
                    'host'    => $wpHost,
                    'port'    => $wpPort,
                    'name'    => defined('DB_NAME') ? (string) DB_NAME : 'rotinaboot_db',
                    'user'    => defined('DB_USER') ? (string) DB_USER : 'root',
                    'pass'    => defined('DB_PASSWORD') ? (string) DB_PASSWORD : '',
                    'charset' => 'utf8mb4',
                ],
                'security' => [
                    'allowed_admin_ips'  => ['176.78.194.8'],
                    'trusted_proxies'    => [],
                    'session_lifetime'   => 1800,
                    'max_login_attempts' => 5,
                    'lockout_minutes'    => 15,
                    'app_secret'         => '',
                ],
                'smtp' => [
                    'enabled'           => true,
                    'mode'              => 'smtp_fallback', // 'smtp_fallback' | 'sendmail' | 'smtp'
                    'host'              => 'mail.calculorotina.com',
                    'port'              => 587,
                    'encryption'        => 'tls',
                    'username'          => 'pedro@calculorotina.com',
                    'password'          => '',
                    'from_email'        => 'pedro@calculorotina.com',
                    'from_name'         => 'RotinaBoot — Calculorotina',
                    'allow_self_signed' => false,
                ],
            ];

            $privateConfigPath = $storagePath . DIRECTORY_SEPARATOR . 'config.php';
            if (is_file($privateConfigPath)) {
                $loaded = @include $privateConfigPath;
                if (is_array($loaded)) {
                    $base = array_replace_recursive($base, $loaded);
                }
            } else {
                // Criar ficheiro privado inicial com segredo aleatório seguro fora do webroot
                $base['security']['app_secret'] = bin2hex(random_bytes(32));
                rb_write_private_config($storagePath, [
                    'security' => [
                        'app_secret'        => $base['security']['app_secret'],
                        'allowed_admin_ips' => ['176.78.194.8'],
                        'trusted_proxies'   => [],
                    ],
                    'smtp' => $base['smtp'],
                ]);
            }

            if (empty($base['security']['app_secret'])) {
                $base['security']['app_secret'] = hash('sha256', __FILE__ . $storagePath . php_uname());
            }

            $cfg = $base;
        }

        if ($dotKey === null) {
            return $cfg;
        }

        $cursor = $cfg;
        foreach (explode('.', $dotKey) as $seg) {
            if (!is_array($cursor) || !array_key_exists($seg, $cursor)) {
                return $default;
            }
            $cursor = $cursor[$seg];
        }
        return $cursor;
    }
}

if (!function_exists('rb_write_private_config')) {
    function rb_write_private_config(string $storagePath, array $override): bool
    {
        rb_ensure_storage_dirs($storagePath);
        $path = $storagePath . DIRECTORY_SEPARATOR . 'config.php';
        $current = [];
        if (is_file($path)) {
            $tmp = @include $path;
            if (is_array($tmp)) {
                $current = $tmp;
            }
        }
        $merged = array_replace_recursive($current, $override);
        $export = "<?php\n// RotinaBoot Ultimate — Private Config (outside public webroot)\nreturn " . var_export($merged, true) . ";\n";
        $ok = @file_put_contents($path, $export, LOCK_EX) !== false;
        if ($ok) {
            @chmod($path, 0640);
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($path, true);
            }
            rb_config(null, null, true);
        }
        return $ok;
    }
}

if (!function_exists('rb_storage_path')) {
    function rb_storage_path(string $sub = ''): string
    {
        $base = (string) rb_config('storage_path');
        return $sub === '' ? $base : $base . DIRECTORY_SEPARATOR . ltrim($sub, '/\\');
    }
}

if (!function_exists('rb_log')) {
    function rb_log(string $channel, string $message, array $context = []): void
    {
        $file = rb_storage_path('logs' . DIRECTORY_SEPARATOR . preg_replace('/[^a-z0-9_-]/i', '', $channel) . '.log');
        $line = sprintf(
            "[%s] %s%s\n",
            gmdate('Y-m-d H:i:s') . ' UTC',
            $message,
            empty($context) ? '' : ' ' . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );
        @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
    }
}

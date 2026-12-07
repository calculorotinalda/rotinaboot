<?php
declare(strict_types=1);

/**
 * ROTINABOOT ULTIMATE — Database Layer (PDO + Prepared Statements + Auto-Schema)
 */

require_once __DIR__ . '/config.php';

if (!function_exists('rb_db')) {
    function rb_db(): PDO
    {
        static $pdo = null;
        if ($pdo instanceof PDO) {
            return $pdo;
        }

        $db = (array) rb_config('db');
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $db['host'] ?? 'localhost',
            (int) ($db['port'] ?? 3306),
            $db['name'] ?? '',
            $db['charset'] ?? 'utf8mb4'
        );

        $pdo = new PDO($dsn, (string) ($db['user'] ?? ''), (string) ($db['pass'] ?? ''), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);

        return $pdo;
    }
}

if (!function_exists('rb_ensure_schema')) {
    function rb_ensure_schema(): void
    {
        static $initialized = false;
        if ($initialized) {
            return;
        }
        $initialized = true;

        $pdo = rb_db();

        // Verificação rápida para evitar DDL em cada pedido HTTP
        $check = $pdo->query("SHOW TABLES LIKE 'rb_users'")->fetchColumn();
        if ($check !== false) {
            return;
        }

        $schemaCandidates = [
            dirname(RB_ROOT_PUBLIC) . '/sql/schema.sql',
            __DIR__ . '/schema.sql',
        ];
        $sql = null;
        foreach ($schemaCandidates as $path) {
            if (is_file($path)) {
                $sql = file_get_contents($path);
                break;
            }
        }

        if ($sql) {
            $statements = array_filter(
                array_map('trim', preg_split('/;\s*(\r?\n|$)/', $sql)),
                static fn(string $s): bool => $s !== '' && !str_starts_with($s, '--')
            );
            foreach ($statements as $stmt) {
                $pdo->exec($stmt);
            }
        }

        // Seed utilizador inicial obrigatório (password guardada com bcrypt + alteração obrigatória no 1.º login)
        $count = (int) $pdo->query('SELECT COUNT(*) FROM rb_users')->fetchColumn();
        if ($count === 0) {
            $hash = password_hash('m*gPr1', PASSWORD_BCRYPT, ['cost' => 12]);
            $stmt = $pdo->prepare(
                'INSERT INTO rb_users (username, email, password_hash, full_name, role, must_change_password, is_active)
                 VALUES (:u, :e, :h, :n, :r, 1, 1)'
            );
            $stmt->execute([
                ':u' => 'rotina',
                ':e' => 'pedro@calculorotina.com',
                ':h' => $hash,
                ':n' => 'Administrador RotinaBoot',
                ':r' => 'superadmin',
            ]);
        }

        // Definições iniciais do sistema
        $defaults = [
            'site_title'            => 'RotinaBoot — Distribuição Oficial | Calculorotina Unip. Lda.',
            'contact_email'         => 'pedro@calculorotina.com',
            'contact_phone'         => '+351 914 716 750',
            'mbway_number'          => '914716750',
            'bank_iban'             => 'PT50 0033 00004544 7112 1140 5',
            'policy_version'        => '2026.1',
            'downloads_windows_on'  => '1',
            'downloads_macos_on'    => '1',
            'backup_retention_days' => '30',
            'last_cron_cleanup'     => '',
            'last_cron_report'      => '',
        ];
        $ins = $pdo->prepare(
            'INSERT IGNORE INTO rb_system_settings (setting_key, setting_value) VALUES (:k, :v)'
        );
        foreach ($defaults as $k => $v) {
            $ins->execute([':k' => $k, ':v' => $v]);
        }
    }
}

if (!function_exists('rb_get_setting')) {
    function rb_get_setting(string $key, string $default = ''): string
    {
        try {
            rb_ensure_schema();
            $stmt = rb_db()->prepare('SELECT setting_value FROM rb_system_settings WHERE setting_key = :k LIMIT 1');
            $stmt->execute([':k' => $key]);
            $val = $stmt->fetchColumn();
            return $val !== false && $val !== null ? (string) $val : $default;
        } catch (Throwable) {
            return $default;
        }
    }
}

if (!function_exists('rb_set_setting')) {
    function rb_set_setting(string $key, string $value): void
    {
        rb_ensure_schema();
        $stmt = rb_db()->prepare(
            'INSERT INTO rb_system_settings (setting_key, setting_value) VALUES (:k, :v)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        );
        $stmt->execute([':k' => $key, ':v' => $value]);
    }
}

if (!function_exists('rb_get_all_settings')) {
    function rb_get_all_settings(): array
    {
        rb_ensure_schema();
        $rows = rb_db()->query('SELECT setting_key, setting_value FROM rb_system_settings')->fetchAll();
        $out = [];
        foreach ($rows as $row) {
            $out[$row['setting_key']] = (string) ($row['setting_value'] ?? '');
        }
        return $out;
    }
}

<?php
declare(strict_types=1);

/**
 * ROTINABOOT ULTIMATE — Business Logic: Versions, Downloads, Visits, Backups, Reports & Health
 */

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/mailer.php';

if (!function_exists('rb_format_bytes')) {
    function rb_format_bytes(int|float $bytes): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = (int) floor(log((float) $bytes, 1024));
        $i = min($i, count($units) - 1);
        return number_format($bytes / (1024 ** $i), $i >= 2 ? 2 : 0, ',', '.') . ' ' . $units[$i];
    }
}

if (!function_exists('rb_get_active_versions')) {
    function rb_get_active_versions(): array
    {
        rb_ensure_schema();
        $pdo = rb_db();
        $result = ['windows' => null, 'macos' => null];

        foreach (['windows', 'macos'] as $platform) {
            $stmt = $pdo->prepare(
                'SELECT * FROM rb_software_versions WHERE platform = :p AND is_active = 1 ORDER BY id DESC LIMIT 1'
            );
            $stmt->execute([':p' => $platform]);
            $row = $stmt->fetch();
            if ($row) {
                $path = rb_storage_path('downloads' . DIRECTORY_SEPARATOR . basename((string) $row['stored_filename']));
                $exists = is_file($path);
                $row['file_exists'] = $exists;
                $row['available'] = $exists && (bool) $row['is_download_enabled'];
                $row['size_formatted'] = rb_format_bytes((int) $row['file_size']);
                $result[$platform] = $row;
            }
        }
        return $result;
    }
}

/**
 * Validação binária por assinatura mágica (sem depender de fileinfo).
 * Aceita executáveis Windows PE ("MZ"), imagens macOS (.dmg/.iso/.pkg/.zip).
 */
if (!function_exists('rb_validate_binary_upload')) {
    function rb_validate_binary_upload(string $filePath, string $originalName, string $platform): array
    {
        if (!is_file($filePath) || filesize($filePath) < 1024) {
            return ['ok' => false, 'error' => 'Ficheiro inválido ou demasiado pequeno.'];
        }

        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $allowedExt = $platform === 'windows'
            ? ['exe', 'msi', 'zip']
            : ['exe', 'dmg', 'pkg', 'zip', 'iso'];

        if (!in_array($ext, $allowedExt, true)) {
            return ['ok' => false, 'error' => 'Extensão não permitida para esta plataforma (' . implode(', ', $allowedExt) . ').'];
        }

        $fh = fopen($filePath, 'rb');
        if (!$fh) {
            return ['ok' => false, 'error' => 'Não foi possível ler o ficheiro carregado.'];
        }
        $head = (string) fread($fh, 64);
        fclose($fh);

        // Rejeitar scripts PHP / HTML disfarçados
        $headLower = strtolower($head);
        if (str_contains($headLower, '<?php') || str_contains($headLower, '<script') || str_contains($headLower, '<html')) {
            return ['ok' => false, 'error' => 'Conteúdo perigoso detetado no ficheiro (script bloqueado).'];
        }

        if ($ext === 'exe' && !str_starts_with($head, 'MZ')) {
            return ['ok' => false, 'error' => 'O ficheiro .exe não possui cabeçalho executável PE válido (MZ).'];
        }
        if ($ext === 'zip' && !str_starts_with($head, "PK\x03\x04")) {
            return ['ok' => false, 'error' => 'O ficheiro .zip não possui assinatura ZIP válida.'];
        }
        if ($ext === 'pkg' && !str_starts_with($head, 'xar!')) {
            return ['ok' => false, 'error' => 'O ficheiro .pkg não possui assinatura XAR válida.'];
        }

        return ['ok' => true, 'ext' => $ext];
    }
}

/**
 * Endpoint controlado de download: /download/windows e /download/macos
 * - Nunca expõe o caminho real do ficheiro
 * - Regista início e conclusão efetiva (diferencia initiated vs completed vs aborted)
 * - Envia header X-Checksum-SHA256
 */
if (!function_exists('rb_handle_download')) {
    function rb_handle_download(string $platform): void
    {
        rb_send_security_headers(false);
        rb_ensure_schema();

        if (!in_array($platform, ['windows', 'macos'], true)) {
            http_response_code(404);
            exit('Plataforma inválida.');
        }

        $versions = rb_get_active_versions();
        $ver = $versions[$platform] ?? null;

        if (!$ver || !$ver['available']) {
            rb_log_security_event('warning', 'download_unavailable', null, "Pedido de download falhou: {$platform} indisponível.");
            http_response_code(503);
            header('Content-Type: text/html; charset=utf-8');
            echo '<!doctype html><html lang="pt"><head><meta charset="utf-8"><title>Download Temporariamente Indisponível — RotinaBoot</title><style>body{font-family:system-ui,sans-serif;background:#F4F7FB;color:#1E293B;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:20px}.card{background:#fff;max-width:460px;padding:32px;border-radius:16px;box-shadow:0 12px 32px rgba(15,23,42,.08);text-align:center}a{display:inline-block;margin-top:18px;padding:10px 22px;background:#1D4ED8;color:#fff;text-decoration:none;border-radius:8px;font-weight:600}</style></head><body><div class="card"><h1>Download temporariamente indisponível</h1><p>A versão solicitada do RotinaBoot (' . rb_e($platform) . ') está em manutenção ou ainda não foi publicada.</p><a href="/">Voltar ao website</a></div></body></html>';
            exit;
        }

        $filePath = rb_storage_path('downloads' . DIRECTORY_SEPARATOR . basename((string) $ver['stored_filename']));
        $fileSize = (int) filesize($filePath);
        $sha256 = (string) ($ver['sha256_hash'] ?: hash_file('sha256', $filePath));
        $downloadName = preg_replace('/[^a-zA-Z0-9._-]/', '_', (string) $ver['file_name']);

        // Para pedidos HEAD, devolver metadados sem contabilizar download
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'HEAD') {
            header('Content-Type: application/octet-stream');
            header('Content-Length: ' . $fileSize);
            header('Content-Disposition: attachment; filename="' . $downloadName . '"');
            header('X-Checksum-SHA256: ' . $sha256);
            header('Accept-Ranges: bytes');
            exit;
        }

        $ip = rb_client_ip();
        $ua = rb_parse_user_agent();
        $geo = rb_geoip_lookup($ip);
        $sessHash = hash('sha256', $ip . '|' . ($ua['raw'] ?? '') . '|' . gmdate('Y-m-d'));

        // Registar pedido iniciado (status = 'initiated')
        $pdo = rb_db();
        $ins = $pdo->prepare(
            "INSERT INTO rb_downloads
                (version_id, platform, version_number, file_name, file_sha256, ip_address, country, city, browser, os, device_type, session_hash, status, bytes_sent, file_size, started_at)
             VALUES
                (:vid, :plat, :vnum, :fn, :sha, :ip, :co, :ci, :br, :os, :dev, :sh, 'initiated', 0, :fs, NOW())"
        );
        $ins->execute([
            ':vid'  => (int) $ver['id'],
            ':plat' => $platform,
            ':vnum' => (string) $ver['version_number'],
            ':fn'   => $downloadName,
            ':sha'  => $sha256,
            ':ip'   => $ip,
            ':co'   => $geo['country'],
            ':ci'   => $geo['city'],
            ':br'   => $ua['browser'],
            ':os'   => $ua['os'],
            ':dev'  => $ua['device_type'],
            ':sh'   => $sessHash,
            ':fs'   => $fileSize,
        ]);
        $downloadId = (int) $pdo->lastInsertId();

        // Libertar sessão PHP e buffers antes de streaming de ficheiros grandes
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        @set_time_limit(0);
        ignore_user_abort(true);

        header('Content-Description: File Transfer');
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $downloadName . '"');
        header('Content-Transfer-Encoding: binary');
        header('Content-Length: ' . $fileSize);
        header('X-Checksum-SHA256: ' . $sha256);
        header('Cache-Control: private, no-transform, no-store, must-revalidate');

        $fh = fopen($filePath, 'rb');
        $bytesSent = 0;
        $aborted = false;

        if ($fh) {
            while (!feof($fh)) {
                $chunk = fread($fh, 262144); // 256 KB
                if ($chunk === false) {
                    $aborted = true;
                    break;
                }
                echo $chunk;
                flush();
                $bytesSent += strlen($chunk);
                if (connection_aborted()) {
                    $aborted = true;
                    break;
                }
            }
            fclose($fh);
        } else {
            $aborted = true;
        }

        $finalStatus = (!$aborted && $bytesSent >= $fileSize) ? 'completed' : 'aborted';
        try {
            $upd = $pdo->prepare(
                'UPDATE rb_downloads SET status = :st, bytes_sent = :bs, completed_at = CASE WHEN :st2 = "completed" THEN NOW() ELSE NULL END WHERE id = :id'
            );
            $upd->execute([
                ':st'  => $finalStatus,
                ':st2' => $finalStatus,
                ':bs'  => $bytesSent,
                ':id'  => $downloadId,
            ]);
        } catch (Throwable) {
        }
        exit;
    }
}

/**
 * Regista visita com proteção contra bots, visitas administrativas e contagem duplicada.
 */
if (!function_exists('rb_record_visit')) {
    function rb_record_visit(string $pageUrl, string $referrer = '', string $lang = 'pt', bool $analyticsConsent = false): array
    {
        rb_ensure_schema();
        $ua = rb_parse_user_agent();

        // Excluir bots / crawlers conhecidos
        if ($ua['is_bot']) {
            return ['recorded' => false, 'reason' => 'bot_excluded'];
        }

        // Excluir visitas de administradores com sessão ativa
        rb_start_session();
        if (!empty($_SESSION['rb_user_id'])) {
            return ['recorded' => false, 'reason' => 'admin_excluded'];
        }

        $ip = rb_client_ip();
        $pageUrl = mb_substr('/' . ltrim(parse_url($pageUrl, PHP_URL_PATH) ?: '', '/'), 0, 255);
        $referrer = mb_substr(trim($referrer), 0, 500);
        $lang = in_array($lang, ['pt', 'es', 'en', 'fr', 'de'], true) ? $lang : 'pt';

        // Identificador anónimo diário sem fingerprinting invasivo
        $salt = (string) rb_config('security.app_secret', 'rb');
        $sessionHash = hash('sha256', $salt . '|' . $ip . '|' . ($ua['browser'] ?? '') . '|' . ($ua['os'] ?? '') . '|' . gmdate('Y-m-d'));

        // Deduplicação: ignorar mesma sessão + página nos últimos 30 minutos
        $pdo = rb_db();
        $dup = $pdo->prepare(
            'SELECT id FROM rb_visits WHERE session_hash = :sh AND page_url = :pg AND visited_at >= NOW() - INTERVAL 30 MINUTE LIMIT 1'
        );
        $dup->execute([':sh' => $sessionHash, ':pg' => $pageUrl]);
        if ($dup->fetchColumn()) {
            return ['recorded' => false, 'reason' => 'deduplicated'];
        }

        $geo = rb_geoip_lookup($ip);

        // Respeitar consentimento: só guarda IP completo quando o utilizador aceitou estatísticas analíticas
        $storedIp = $analyticsConsent ? $ip : null;

        $ins = $pdo->prepare(
            'INSERT INTO rb_visits
                (session_hash, visited_at, ip_address, country, country_code, city, browser, os, device_type, page_url, referrer, language, consent_analytics)
             VALUES
                (:sh, NOW(), :ip, :co, :cc, :ci, :br, :os, :dev, :pg, :ref, :lang, :ca)'
        );
        $ins->execute([
            ':sh'   => $sessionHash,
            ':ip'   => $storedIp,
            ':co'   => $geo['country'],
            ':cc'   => $geo['country_code'],
            ':ci'   => $geo['city'],
            ':br'   => $ua['browser'],
            ':os'   => $ua['os'],
            ':dev'  => $ua['device_type'],
            ':pg'   => $pageUrl,
            ':ref'  => $referrer !== '' ? $referrer : null,
            ':lang' => $lang,
            ':ca'   => $analyticsConsent ? 1 : 0,
        ]);

        return ['recorded' => true, 'id' => (int) $pdo->lastInsertId()];
    }
}

/**
 * Intervalo de datas para gráficos e relatórios do Dashboard.
 */
if (!function_exists('rb_resolve_date_range')) {
    function rb_resolve_date_range(string $period, ?string $from = null, ?string $to = null): array
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $end = $now->format('Y-m-d 23:59:59');

        switch ($period) {
            case 'today':
                $start = $now->format('Y-m-d 00:00:00');
                break;
            case '7d':
                $start = $now->modify('-6 days')->format('Y-m-d 00:00:00');
                break;
            case '90d':
                $start = $now->modify('-89 days')->format('Y-m-d 00:00:00');
                break;
            case 'year':
                $start = $now->format('Y-01-01 00:00:00');
                break;
            case 'custom':
                $sOk = $from && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from);
                $eOk = $to && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to);
                $start = ($sOk ? $from : $now->modify('-29 days')->format('Y-m-d')) . ' 00:00:00';
                $end = ($eOk ? $to : $now->format('Y-m-d')) . ' 23:59:59';
                break;
            case '30d':
            default:
                $start = $now->modify('-29 days')->format('Y-m-d 00:00:00');
                break;
        }
        return ['start' => $start, 'end' => $end];
    }
}

/**
 * Backup completo da base de dados (tabelas rb_*) + configurações privadas em ZIP/SQL.
 */
if (!function_exists('rb_create_backup')) {
    function rb_create_backup(string $type = 'full', string $triggeredBy = 'admin'): array
    {
        rb_ensure_schema();
        $pdo = rb_db();
        $dir = rb_storage_path('backups');
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }

        $stamp = gmdate('Ymd_His');
        $tables = [
            'rb_users', 'rb_software_versions', 'rb_visits', 'rb_downloads',
            'rb_admin_sessions', 'rb_login_history', 'rb_security_events',
            'rb_contact_messages', 'rb_cookie_consents', 'rb_audit_logs', 'rb_system_settings',
        ];

        $sqlDump = "-- RotinaBoot Ultimate Backup ({$stamp} UTC)\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n";
        foreach ($tables as $t) {
            $create = $pdo->query("SHOW CREATE TABLE `{$t}`")->fetch();
            if ($create && isset($create['Create Table'])) {
                $sqlDump .= "DROP TABLE IF EXISTS `{$t}`;\n" . $create['Create Table'] . ";\n\n";
            }
            $rows = $pdo->query("SELECT * FROM `{$t}`")->fetchAll();
            foreach ($rows as $row) {
                $cols = array_map(static fn(string $c): string => "`{$c}`", array_keys($row));
                $vals = array_map(
                    static fn($v): string => $v === null ? 'NULL' : $pdo->quote((string) $v),
                    array_values($row)
                );
                $sqlDump .= "INSERT INTO `{$t}` (" . implode(', ', $cols) . ') VALUES (' . implode(', ', $vals) . ");\n";
            }
            $sqlDump .= "\n";
        }
        $sqlDump .= "SET FOREIGN_KEY_CHECKS=1;\n";

        if ($type === 'db' || !class_exists('ZipArchive')) {
            $fileName = "rotinaboot_db_{$stamp}.sql";
            $fullPath = $dir . DIRECTORY_SEPARATOR . $fileName;
            file_put_contents($fullPath, $sqlDump);
        } else {
            $fileName = "rotinaboot_full_{$stamp}.zip";
            $fullPath = $dir . DIRECTORY_SEPARATOR . $fileName;
            $zip = new ZipArchive();
            if ($zip->open($fullPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                return ['ok' => false, 'error' => 'Não foi possível criar o arquivo ZIP de backup.'];
            }
            $zip->addFromString("database_{$stamp}.sql", $sqlDump);
            // Exportar configurações mascarando passwords
            $safeCfg = rb_config();
            if (isset($safeCfg['db']['pass'])) {
                $safeCfg['db']['pass'] = '***REDACTED***';
            }
            if (isset($safeCfg['smtp']['password'])) {
                $safeCfg['smtp']['password'] = '***REDACTED***';
            }
            if (isset($safeCfg['security']['app_secret'])) {
                $safeCfg['security']['app_secret'] = '***REDACTED***';
            }
            $zip->addFromString('config_sanitized.json', (string) json_encode($safeCfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            $zip->close();
        }

        // Aplicar política de retenção
        $retentionDays = max(1, (int) rb_get_setting('backup_retention_days', (string) rb_config('backup_retention_days', 30)));
        $cutoff = time() - ($retentionDays * 86400);
        foreach (glob($dir . DIRECTORY_SEPARATOR . 'rotinaboot_*') ?: [] as $old) {
            if (is_file($old) && filemtime($old) < $cutoff) {
                @unlink($old);
            }
        }

        $size = (int) filesize($fullPath);
        rb_audit(null, $triggeredBy, 'backup_created', 'backup', $fileName, "Backup criado ({$type}, " . rb_format_bytes($size) . ').');
        return [
            'ok'        => true,
            'file_name' => $fileName,
            'size'      => $size,
            'size_fmt'  => rb_format_bytes($size),
            'created'   => gmdate('Y-m-d H:i:s'),
        ];
    }
}

/**
 * Saúde do sistema (Secção 14.F)
 */
if (!function_exists('rb_system_health')) {
    function rb_system_health(): array
    {
        $dbOk = false;
        $dbVersion = 'Desconhecida';
        try {
            rb_ensure_schema();
            $dbVersion = (string) rb_db()->query('SELECT VERSION()')->fetchColumn();
            $dbOk = true;
        } catch (Throwable) {
        }

        $smtp = (array) rb_config('smtp', []);
        $smtpMode = (string) ($smtp['mode'] ?? 'smtp_fallback');
        $smtpConfigured = !empty($smtp['enabled']) && (
            $smtpMode === 'sendmail' ||
            $smtpMode === 'smtp_fallback' ||
            (!empty($smtp['host']) && !empty($smtp['username']) && !empty($smtp['password']))
        );
        $smtpReachable = ($smtpMode === 'sendmail' && is_executable('/usr/sbin/sendmail'));
        if (!$smtpReachable && !empty($smtp['host'])) {
            $fp = @fsockopen((string) $smtp['host'], (int) ($smtp['port'] ?? 587), $en, $es, 2);
            if ($fp) {
                fclose($fp);
                $smtpReachable = true;
            }
        }

        $storagePath = rb_storage_path();
        $freeBytes = (float) @disk_free_space($storagePath);
        $totalBytes = (float) @disk_total_space($storagePath);
        $versions = rb_get_active_versions();

        // Erros recentes nos logs
        $recentErrors = [];
        $errLog = rb_storage_path('logs' . DIRECTORY_SEPARATOR . 'security.log');
        if (is_file($errLog)) {
            $lines = @file($errLog, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            $recentErrors = array_slice($lines, -8);
        }

        return [
            'database' => [
                'ok'      => $dbOk,
                'version' => $dbVersion,
            ],
            'php' => [
                'version'             => PHP_VERSION,
                'sapi'                => PHP_SAPI,
                'upload_max_filesize' => ini_get('upload_max_filesize'),
                'post_max_size'       => ini_get('post_max_size'),
                'memory_limit'        => ini_get('memory_limit'),
                'chunked_uploads'     => true,
            ],
            'smtp' => [
                'configured' => $smtpConfigured,
                'reachable'  => $smtpReachable,
                'host'       => (string) ($smtp['host'] ?? ''),
                'port'       => (int) ($smtp['port'] ?? 587),
            ],
            'disk' => [
                'free_bytes'  => (int) $freeBytes,
                'free_fmt'    => rb_format_bytes($freeBytes),
                'total_fmt'   => rb_format_bytes($totalBytes),
                'storage_dir' => $storagePath,
                'writable'    => is_writable($storagePath),
            ],
            'downloads' => [
                'windows_available' => (bool) ($versions['windows']['available'] ?? false),
                'windows_version'   => $versions['windows']['version_number'] ?? null,
                'macos_available'   => (bool) ($versions['macos']['available'] ?? false),
                'macos_version'     => $versions['macos']['version_number'] ?? null,
            ],
            'cron' => [
                'last_cleanup' => rb_get_setting('last_cron_cleanup', 'Nunca executado'),
                'last_report'  => rb_get_setting('last_cron_report', 'Nunca executado'),
            ],
            'wordpress_integrated' => defined('ABSPATH'),
            'recent_errors'        => $recentErrors,
        ];
    }
}

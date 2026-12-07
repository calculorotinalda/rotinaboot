<?php
declare(strict_types=1);

/**
 * ROTINABOOT ULTIMATE — Cron Maintenance & Retention Cleanup
 * Executar diariamente via CLI: php /caminho/cron/cleanup.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Execução permitida apenas via CLI/Cron.');
}

require_once dirname(__DIR__) . '/includes/functions.php';
rb_ensure_schema();
$pdo = rb_db();

// 1. Expirar sessões inativas há mais de 2 horas
$pdo->exec("UPDATE rb_admin_sessions SET status = 'ended', ended_at = NOW() WHERE status = 'active' AND last_activity_at < NOW() - INTERVAL 2 HOUR");

// 2. Limpar uploads temporários abandonados (> 24h)
$upDir = rb_storage_path('uploads');
foreach (glob($upDir . DIRECTORY_SEPARATOR . 'part_*.bin') ?: [] as $tmp) {
    if (is_file($tmp) && (time() - filemtime($tmp)) > 86400) {
        @unlink($tmp);
    }
}

// 3. Limpar cache GeoIP expirado (> 30 dias)
$cacheDir = rb_storage_path('cache');
foreach (glob($cacheDir . DIRECTORY_SEPARATOR . 'geo_*.json') ?: [] as $cf) {
    if (is_file($cf) && (time() - filemtime($cf)) > 2592000) {
        @unlink($cf);
    }
}

// 4. Retenção de backups
$retDays = max(1, (int) rb_get_setting('backup_retention_days', '30'));
$bakDir = rb_storage_path('backups');
foreach (glob($bakDir . DIRECTORY_SEPARATOR . 'rotinaboot_*') ?: [] as $bf) {
    if (is_file($bf) && (time() - filemtime($bf)) > ($retDays * 86400)) {
        @unlink($bf);
    }
}

// 5. Retenção RGPD de visitas (> 365 dias)
$pdo->exec('DELETE FROM rb_visits WHERE visited_at < NOW() - INTERVAL 365 DAY');

$now = gmdate('Y-m-d H:i:s') . ' UTC';
rb_set_setting('last_cron_cleanup', $now);
rb_log('cron', 'cleanup.php executado com sucesso');
echo "RotinaBoot cleanup OK ({$now})\n";

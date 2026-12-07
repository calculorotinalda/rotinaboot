<?php
declare(strict_types=1);

/**
 * ROTINABOOT ULTIMATE — Automated Backup & Report Cron
 * Executar semanalmente via CLI: php /caminho/cron/reports.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Execução permitida apenas via CLI/Cron.');
}

require_once dirname(__DIR__) . '/includes/functions.php';
rb_ensure_schema();

$bak = rb_create_backup('full', 'cron');
$now = gmdate('Y-m-d H:i:s') . ' UTC';
rb_set_setting('last_cron_report', $now);
rb_log('cron', 'reports.php executado', ['backup' => $bak]);
echo "RotinaBoot reports/backup OK ({$now}) -> " . ($bak['file_name'] ?? 'erro') . "\n";

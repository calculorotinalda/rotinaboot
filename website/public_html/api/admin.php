<?php
declare(strict_types=1);

/**
 * ROTINABOOT ULTIMATE — Unified Protected Admin API (/api/admin)
 * Todas as ações exigem: IP autorizado (176.78.194.8) + Sessão ativa + CSRF em POST.
 */

require_once dirname(__DIR__) . '/includes/functions.php';

$user = rb_require_admin(true);
$pdo = rb_db();
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$action = (string) ($_GET['action'] ?? $_POST['action'] ?? '');

// Verificar CSRF em todos os pedidos que alteram estado
if ($method === 'POST') {
    $raw = file_get_contents('php://input');
    $jsonBody = (is_string($raw) && str_starts_with(trim($raw), '{')) ? (json_decode($raw, true) ?: []) : [];
    if ($action === '' && isset($jsonBody['action'])) {
        $action = (string) $jsonBody['action'];
    }
    $csrf = (string) ($_POST['csrf_token'] ?? $jsonBody['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!rb_verify_csrf($csrf)) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Token CSRF inválido. Recarregue o painel.']);
        exit;
    }
} else {
    $jsonBody = [];
}

$sendJson = static function (array $payload, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};

try {
    switch ($action) {
        // ── 1. DASHBOARD & ESTATÍSTICAS ──────────────────────────────────────
        case 'dashboard': {
            $period = (string) ($_GET['period'] ?? '30d');
            $from = isset($_GET['from']) ? (string) $_GET['from'] : null;
            $to = isset($_GET['to']) ? (string) $_GET['to'] : null;
            $range = rb_resolve_date_range($period, $from, $to);

            // KPIs globais
            $kpis = [
                'visits_total' => (int) $pdo->query('SELECT COUNT(*) FROM rb_visits')->fetchColumn(),
                'visits_today' => (int) $pdo->query("SELECT COUNT(*) FROM rb_visits WHERE DATE(visited_at) = CURDATE()")->fetchColumn(),
                'visits_7d'    => (int) $pdo->query("SELECT COUNT(*) FROM rb_visits WHERE visited_at >= NOW() - INTERVAL 7 DAY")->fetchColumn(),
                'visits_30d'   => (int) $pdo->query("SELECT COUNT(*) FROM rb_visits WHERE visited_at >= NOW() - INTERVAL 30 DAY")->fetchColumn(),
                'unique_visitors' => (int) $pdo->query('SELECT COUNT(DISTINCT session_hash) FROM rb_visits')->fetchColumn(),
                'downloads_windows' => (int) $pdo->query("SELECT COUNT(*) FROM rb_downloads WHERE platform = 'windows' AND status IN ('initiated','completed')")->fetchColumn(),
                'downloads_windows_completed' => (int) $pdo->query("SELECT COUNT(*) FROM rb_downloads WHERE platform = 'windows' AND status = 'completed'")->fetchColumn(),
                'downloads_macos' => (int) $pdo->query("SELECT COUNT(*) FROM rb_downloads WHERE platform = 'macos' AND status IN ('initiated','completed')")->fetchColumn(),
                'downloads_macos_completed' => (int) $pdo->query("SELECT COUNT(*) FROM rb_downloads WHERE platform = 'macos' AND status = 'completed'")->fetchColumn(),
                'downloads_total' => (int) $pdo->query("SELECT COUNT(*) FROM rb_downloads WHERE status IN ('initiated','completed')")->fetchColumn(),
                'active_sessions' => (int) $pdo->query("SELECT COUNT(*) FROM rb_admin_sessions WHERE status = 'active'")->fetchColumn(),
                'new_messages' => (int) $pdo->query("SELECT COUNT(*) FROM rb_contact_messages WHERE status = 'nova'")->fetchColumn(),
            ];
            $kpis['conversion_rate'] = $kpis['visits_total'] > 0
                ? round(($kpis['downloads_total'] / $kpis['visits_total']) * 100, 2)
                : 0.0;

            // Evolução diária de visitas
            $stVis = $pdo->prepare(
                "SELECT DATE(visited_at) AS d, COUNT(*) AS total
                 FROM rb_visits WHERE visited_at BETWEEN :s AND :e
                 GROUP BY DATE(visited_at) ORDER BY d ASC"
            );
            $stVis->execute([':s' => $range['start'], ':e' => $range['end']]);
            $visitsSeries = $stVis->fetchAll();

            // Evolução diária de downloads por plataforma
            $stDl = $pdo->prepare(
                "SELECT DATE(started_at) AS d,
                        SUM(CASE WHEN platform = 'windows' THEN 1 ELSE 0 END) AS win,
                        SUM(CASE WHEN platform = 'macos' THEN 1 ELSE 0 END) AS mac,
                        COUNT(*) AS total
                 FROM rb_downloads WHERE started_at BETWEEN :s AND :e
                 GROUP BY DATE(started_at) ORDER BY d ASC"
            );
            $stDl->execute([':s' => $range['start'], ':e' => $range['end']]);
            $dlSeries = $stDl->fetchAll();

            // Visitas por país (Top 10)
            $stCountry = $pdo->prepare(
                "SELECT country, COUNT(*) AS total
                 FROM rb_visits WHERE visited_at BETWEEN :s AND :e
                 GROUP BY country ORDER BY total DESC LIMIT 10"
            );
            $stCountry->execute([':s' => $range['start'], ':e' => $range['end']]);
            $byCountry = $stCountry->fetchAll();

            // Distribuição de OS
            $stOs = $pdo->prepare(
                "SELECT os, COUNT(*) AS total
                 FROM rb_visits WHERE visited_at BETWEEN :s AND :e
                 GROUP BY os ORDER BY total DESC LIMIT 8"
            );
            $stOs->execute([':s' => $range['start'], ':e' => $range['end']]);
            $byOs = $stOs->fetchAll();

            // Distribuição de navegadores
            $stBr = $pdo->prepare(
                "SELECT browser, COUNT(*) AS total
                 FROM rb_visits WHERE visited_at BETWEEN :s AND :e
                 GROUP BY browser ORDER BY total DESC LIMIT 8"
            );
            $stBr->execute([':s' => $range['start'], ':e' => $range['end']]);
            $byBrowser = $stBr->fetchAll();

            // Comparação Windows vs macOS no período
            $stComp = $pdo->prepare(
                "SELECT platform, COUNT(*) AS total, SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed
                 FROM rb_downloads WHERE started_at BETWEEN :s AND :e GROUP BY platform"
            );
            $stComp->execute([':s' => $range['start'], ':e' => $range['end']]);
            $compRaw = $stComp->fetchAll();
            $comp = ['windows' => 0, 'macos' => 0];
            foreach ($compRaw as $r) {
                $comp[$r['platform']] = (int) $r['total'];
            }

            $sendJson([
                'ok'            => true,
                'period'        => $period,
                'range'         => $range,
                'kpis'          => $kpis,
                'alerts'        => rb_get_smart_alerts(),
                'visits_series' => $visitsSeries,
                'dl_series'     => $dlSeries,
                'by_country'    => $byCountry,
                'by_os'         => $byOs,
                'by_browser'    => $byBrowser,
                'platform_comp' => $comp,
            ]);
        }

        // ── 2. LISTAGEM DE VISITAS ───────────────────────────────────────────
        case 'visits': {
            $page = max(1, (int) ($_GET['page'] ?? 1));
            $perPage = 25;
            $offset = ($page - 1) * $perPage;
            $q = trim((string) ($_GET['q'] ?? ''));

            $where = '1=1';
            $params = [];
            if ($q !== '') {
                $where .= ' AND (country LIKE :q1 OR city LIKE :q2 OR browser LIKE :q3 OR os LIKE :q4 OR ip_address LIKE :q5 OR page_url LIKE :q6)';
                for ($i = 1; $i <= 6; $i++) {
                    $params[":q{$i}"] = "%{$q}%";
                }
            }

            $cnt = $pdo->prepare("SELECT COUNT(*) FROM rb_visits WHERE {$where}");
            $cnt->execute($params);
            $total = (int) $cnt->fetchColumn();

            $st = $pdo->prepare("SELECT * FROM rb_visits WHERE {$where} ORDER BY id DESC LIMIT {$perPage} OFFSET {$offset}");
            $st->execute($params);

            $sendJson(['ok' => true, 'rows' => $st->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / $perPage))]);
        }

        // ── 3. LISTAGEM DE DOWNLOADS ─────────────────────────────────────────
        case 'downloads': {
            $page = max(1, (int) ($_GET['page'] ?? 1));
            $perPage = 25;
            $offset = ($page - 1) * $perPage;
            $platform = (string) ($_GET['platform'] ?? '');
            $status = (string) ($_GET['status'] ?? '');

            $where = '1=1';
            $params = [];
            if (in_array($platform, ['windows', 'macos'], true)) {
                $where .= ' AND platform = :p';
                $params[':p'] = $platform;
            }
            if (in_array($status, ['initiated', 'completed', 'aborted', 'failed'], true)) {
                $where .= ' AND status = :st';
                $params[':st'] = $status;
            }

            $cnt = $pdo->prepare("SELECT COUNT(*) FROM rb_downloads WHERE {$where}");
            $cnt->execute($params);
            $total = (int) $cnt->fetchColumn();

            $st = $pdo->prepare("SELECT * FROM rb_downloads WHERE {$where} ORDER BY id DESC LIMIT {$perPage} OFFSET {$offset}");
            $st->execute($params);

            $sendJson(['ok' => true, 'rows' => $st->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / $perPage))]);
        }

        // ── 4. GESTÃO DE VERSÕES + UPLOAD POR BLOCOS (CHUNKED) ───────────────
        case 'versions': {
            $rows = $pdo->query('SELECT * FROM rb_software_versions ORDER BY platform ASC, is_active DESC, id DESC')->fetchAll();
            foreach ($rows as &$r) {
                $p = rb_storage_path('downloads' . DIRECTORY_SEPARATOR . basename((string) $r['stored_filename']));
                $r['file_exists'] = is_file($p);
                $r['size_formatted'] = rb_format_bytes((int) $r['file_size']);
            }
            unset($r);
            $sendJson(['ok' => true, 'rows' => $rows]);
        }

        case 'upload_version_chunk': {
            $uploadId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($_POST['upload_id'] ?? ''));
            $chunkIndex = (int) ($_POST['chunk_index'] ?? -1);
            if ($uploadId === '' || $chunkIndex < 0 || empty($_FILES['chunk']['tmp_name'])) {
                $sendJson(['ok' => false, 'error' => 'Dados de bloco (chunk) inválidos.'], 400);
            }
            $tmpFile = rb_storage_path('uploads' . DIRECTORY_SEPARATOR . 'part_' . $uploadId . '.bin');
            $in = fopen($_FILES['chunk']['tmp_name'], 'rb');
            $out = fopen($tmpFile, $chunkIndex === 0 ? 'wb' : 'ab');
            if (!$in || !$out) {
                $sendJson(['ok' => false, 'error' => 'Não foi possível escrever o bloco no armazenamento privado.'], 500);
            }
            stream_copy_to_stream($in, $out);
            fclose($in);
            fclose($out);
            $sendJson(['ok' => true, 'chunk_index' => $chunkIndex, 'current_size' => (int) filesize($tmpFile)]);
        }

        case 'finalize_version_upload': {
            $uploadId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($jsonBody['upload_id'] ?? ''));
            $platform = (string) ($jsonBody['platform'] ?? '');
            $versionNum = trim((string) ($jsonBody['version_number'] ?? ''));
            $originalName = basename(trim((string) ($jsonBody['file_name'] ?? '')));
            $releaseNotes = trim((string) ($jsonBody['release_notes'] ?? ''));
            $releaseDate = trim((string) ($jsonBody['release_date'] ?? gmdate('Y-m-d')));
            $setActive = !empty($jsonBody['set_active']);

            if (!in_array($platform, ['windows', 'macos'], true) || $versionNum === '' || $originalName === '' || $uploadId === '') {
                $sendJson(['ok' => false, 'error' => 'Preencha plataforma, versão e ficheiro.'], 400);
            }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $releaseDate)) {
                $releaseDate = gmdate('Y-m-d');
            }

            $tmpFile = rb_storage_path('uploads' . DIRECTORY_SEPARATOR . 'part_' . $uploadId . '.bin');
            $val = rb_validate_binary_upload($tmpFile, $originalName, $platform);
            if (!$val['ok']) {
                @unlink($tmpFile);
                rb_log_security_event('warning', 'malicious_upload_rejected', $user['username'], "Upload rejeitado ({$originalName}): {$val['error']}");
                $sendJson(['ok' => false, 'error' => $val['error']], 400);
            }

            $safeBase = preg_replace('/[^a-zA-Z0-9._-]/', '_', $originalName);
            $storedName = $platform . '_v' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $versionNum) . '_' . gmdate('YmdHis') . '.' . $val['ext'];
            $destPath = rb_storage_path('downloads' . DIRECTORY_SEPARATOR . $storedName);

            if (!@rename($tmpFile, $destPath)) {
                @copy($tmpFile, $destPath);
                @unlink($tmpFile);
            }

            $fileSize = (int) filesize($destPath);
            $sha256 = (string) hash_file('sha256', $destPath);
            $displayName = $platform === 'windows' ? 'RotinaBoot' : 'RotinaBoot para macOS';

            if ($setActive) {
                $pdo->prepare('UPDATE rb_software_versions SET is_active = 0 WHERE platform = :p')->execute([':p' => $platform]);
            }

            $ins = $pdo->prepare(
                'INSERT INTO rb_software_versions
                    (platform, version_number, display_name, file_name, stored_filename, file_size, sha256_hash, release_notes, release_date, is_active, is_download_enabled, uploaded_by)
                 VALUES
                    (:p, :v, :dn, :fn, :sf, :fs, :sha, :rn, :rd, :act, 1, :ub)'
            );
            $ins->execute([
                ':p'   => $platform,
                ':v'   => mb_substr($versionNum, 0, 40),
                ':dn'  => $displayName,
                ':fn'  => mb_substr($safeBase, 0, 160),
                ':sf'  => $storedName,
                ':fs'  => $fileSize,
                ':sha' => $sha256,
                ':rn'  => $releaseNotes,
                ':rd'  => $releaseDate,
                ':act' => $setActive ? 1 : 0,
                ':ub'  => $user['username'],
            ]);
            $newId = (int) $pdo->lastInsertId();

            rb_audit($user['id'], $user['username'], 'version_uploaded', 'software_version', (string) $newId, "Nova versão {$platform} v{$versionNum} ({$safeBase}, SHA-256: {$sha256})");
            $sendJson(['ok' => true, 'id' => $newId, 'sha256' => $sha256, 'size_formatted' => rb_format_bytes($fileSize)]);
        }

        case 'version_action': {
            $id = (int) ($jsonBody['id'] ?? 0);
            $op = (string) ($jsonBody['op'] ?? '');
            $st = $pdo->prepare('SELECT * FROM rb_software_versions WHERE id = :id LIMIT 1');
            $st->execute([':id' => $id]);
            $row = $st->fetch();
            if (!$row) {
                $sendJson(['ok' => false, 'error' => 'Versão não encontrada.'], 404);
            }

            if ($op === 'activate') {
                $pdo->prepare('UPDATE rb_software_versions SET is_active = 0 WHERE platform = :p')->execute([':p' => $row['platform']]);
                $pdo->prepare('UPDATE rb_software_versions SET is_active = 1, is_download_enabled = 1 WHERE id = :id')->execute([':id' => $id]);
                rb_audit($user['id'], $user['username'], 'version_activated', 'software_version', (string) $id, "Ativada versão {$row['platform']} v{$row['version_number']}");
                $sendJson(['ok' => true]);
            } elseif ($op === 'toggle_download') {
                $newVal = (int) $row['is_download_enabled'] ? 0 : 1;
                $pdo->prepare('UPDATE rb_software_versions SET is_download_enabled = :v WHERE id = :id')->execute([':v' => $newVal, ':id' => $id]);
                rb_audit($user['id'], $user['username'], 'version_toggle_download', 'software_version', (string) $id, "Downloads {$row['platform']} v{$row['version_number']}: " . ($newVal ? 'ATIVADO' : 'DESATIVADO'));
                $sendJson(['ok' => true, 'is_download_enabled' => $newVal]);
            } elseif ($op === 'verify_integrity') {
                $file = rb_storage_path('downloads' . DIRECTORY_SEPARATOR . basename((string) $row['stored_filename']));
                if (!is_file($file)) {
                    $sendJson(['ok' => false, 'error' => 'Ficheiro físico não encontrado no servidor.'], 404);
                }
                $actual = (string) hash_file('sha256', $file);
                $match = hash_equals((string) $row['sha256_hash'], $actual);
                rb_audit($user['id'], $user['username'], 'version_integrity_check', 'software_version', (string) $id, $match ? 'SHA-256 íntegro' : 'DIVERGÊNCIA SHA-256!');
                $sendJson(['ok' => true, 'valid' => $match, 'expected' => $row['sha256_hash'], 'actual' => $actual]);
            } elseif ($op === 'delete') {
                $file = rb_storage_path('downloads' . DIRECTORY_SEPARATOR . basename((string) $row['stored_filename']));
                if (is_file($file)) {
                    @unlink($file);
                }
                $pdo->prepare('DELETE FROM rb_software_versions WHERE id = :id')->execute([':id' => $id]);
                rb_audit($user['id'], $user['username'], 'version_deleted', 'software_version', (string) $id, "Eliminada versão {$row['platform']} v{$row['version_number']}");
                $sendJson(['ok' => true]);
            }
            $sendJson(['ok' => false, 'error' => 'Operação desconhecida.'], 400);
        }

        // ── 5. SESSÕES ATIVAS & GESTÃO DE SESSÕES ────────────────────────────
        case 'sessions': {
            $uFilter = trim((string) ($_GET['user'] ?? ''));
            $ipFilter = trim((string) ($_GET['ip'] ?? ''));
            $dateFilter = trim((string) ($_GET['date'] ?? ''));
            $onlyActive = ($_GET['only_active'] ?? '1') === '1';

            $where = $onlyActive ? "status = 'active'" : '1=1';
            $params = [];
            if ($uFilter !== '') {
                $where .= ' AND username LIKE :u';
                $params[':u'] = "%{$uFilter}%";
            }
            if ($ipFilter !== '') {
                $where .= ' AND (public_ip LIKE :ip1 OR private_ip LIKE :ip2)';
                $params[':ip1'] = "%{$ipFilter}%";
                $params[':ip2'] = "%{$ipFilter}%";
            }
            if ($dateFilter !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFilter)) {
                $where .= ' AND DATE(started_at) = :dt';
                $params[':dt'] = $dateFilter;
            }

            $st = $pdo->prepare("SELECT * FROM rb_admin_sessions WHERE {$where} ORDER BY last_activity_at DESC LIMIT 100");
            $st->execute($params);
            $rows = $st->fetchAll();
            $currentSid = session_id();
            foreach ($rows as &$r) {
                $r['is_current'] = ($r['source'] === 'panel' && $r['session_id'] === $currentSid);
            }
            unset($r);
            $sendJson(['ok' => true, 'rows' => $rows]);
        }

        case 'session_action': {
            $op = (string) ($jsonBody['op'] ?? '');
            $id = (int) ($jsonBody['id'] ?? 0);

            if ($op === 'terminate' || $op === 'revoke') {
                $newSt = $op === 'revoke' ? 'revoked' : 'ended';
                $st = $pdo->prepare('SELECT * FROM rb_admin_sessions WHERE id = :id LIMIT 1');
                $st->execute([':id' => $id]);
                $sess = $st->fetch();
                if (!$sess) {
                    $sendJson(['ok' => false, 'error' => 'Sessão não encontrada.'], 404);
                }
                $pdo->prepare('UPDATE rb_admin_sessions SET status = :st, ended_at = NOW() WHERE id = :id')
                    ->execute([':st' => $newSt, ':id' => $id]);

                $ip = rb_client_ip();
                rb_record_login_history($user['id'], (string) $sess['username'], (string) $sess['source'], 'session_revoked', $ip, null, null, rb_parse_user_agent(), rb_geoip_lookup($ip), (string) $sess['session_id'], "Sessão {$newSt} por {$user['username']}.");
                rb_audit($user['id'], $user['username'], 'session_' . $op, 'session', (string) $id, "Sessão #{$id} ({$sess['username']}) marcada como {$newSt}.");
                $sendJson(['ok' => true]);
            } elseif ($op === 'terminate_all') {
                $currentSid = session_id();
                $pdo->prepare("UPDATE rb_admin_sessions SET status = 'revoked', ended_at = NOW() WHERE status = 'active' AND NOT (source = 'panel' AND session_id = :sid)")
                    ->execute([':sid' => $currentSid]);
                rb_audit($user['id'], $user['username'], 'sessions_terminate_all', 'session', 'all', 'Todas as restantes sessões ativas foram encerradas.');
                $sendJson(['ok' => true]);
            }
            $sendJson(['ok' => false, 'error' => 'Operação inválida.'], 400);
        }

        // ── 6. HISTÓRICO DE LOGINS & WORDPRESS ───────────────────────────────
        case 'login_history': {
            $source = (string) ($_GET['source'] ?? '');
            $uFilter = trim((string) ($_GET['user'] ?? ''));
            $ipFilter = trim((string) ($_GET['ip'] ?? ''));
            $where = '1=1';
            $params = [];
            if (in_array($source, ['panel', 'wordpress'], true)) {
                $where .= ' AND source = :src';
                $params[':src'] = $source;
            }
            if ($uFilter !== '') {
                $where .= ' AND username LIKE :u';
                $params[':u'] = "%{$uFilter}%";
            }
            if ($ipFilter !== '') {
                $where .= ' AND public_ip LIKE :ip';
                $params[':ip'] = "%{$ipFilter}%";
            }

            $st = $pdo->prepare("SELECT * FROM rb_login_history WHERE {$where} ORDER BY id DESC LIMIT 150");
            $st->execute($params);

            $wpMeta = [
                'detected'   => defined('ABSPATH'),
                'wp_version' => defined('ABSPATH') && function_exists('get_bloginfo') ? get_bloginfo('version') : null,
                'hook_active' => defined('RB_WP_MONITOR_ACTIVE'),
            ];
            $sendJson(['ok' => true, 'rows' => $st->fetchAll(), 'wordpress' => $wpMeta]);
        }

        // ── 7. MENSAGENS DE CONTACTO ─────────────────────────────────────────
        case 'contacts': {
            $q = trim((string) ($_GET['q'] ?? ''));
            $status = (string) ($_GET['status'] ?? '');
            $date = trim((string) ($_GET['date'] ?? ''));

            $where = '1=1';
            $params = [];
            if ($q !== '') {
                $where .= ' AND (name LIKE :q1 OR email LIKE :q2 OR message LIKE :q3)';
                $params[':q1'] = "%{$q}%";
                $params[':q2'] = "%{$q}%";
                $params[':q3'] = "%{$q}%";
            }
            if (in_array($status, ['nova', 'em_tratamento', 'respondida'], true)) {
                $where .= ' AND status = :st';
                $params[':st'] = $status;
            }
            if ($date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                $where .= ' AND DATE(submitted_at) = :dt';
                $params[':dt'] = $date;
            }

            $st = $pdo->prepare("SELECT * FROM rb_contact_messages WHERE {$where} ORDER BY id DESC LIMIT 150");
            $st->execute($params);
            $sendJson(['ok' => true, 'rows' => $st->fetchAll()]);
        }

        case 'contact_update': {
            $id = (int) ($jsonBody['id'] ?? 0);
            $status = (string) ($jsonBody['status'] ?? '');
            $notes = trim((string) ($jsonBody['admin_notes'] ?? ''));
            if ($id <= 0 || !in_array($status, ['nova', 'em_tratamento', 'respondida'], true)) {
                $sendJson(['ok' => false, 'error' => 'Dados inválidos.'], 400);
            }
            $pdo->prepare('UPDATE rb_contact_messages SET status = :st, admin_notes = :n WHERE id = :id')
                ->execute([':st' => $status, ':n' => $notes, ':id' => $id]);
            rb_audit($user['id'], $user['username'], 'contact_updated', 'contact_message', (string) $id, "Estado alterado para {$status}");
            $sendJson(['ok' => true]);
        }

        // ── 8. SEGURANÇA & SAÚDE DO SISTEMA ──────────────────────────────────
        case 'security': {
            $events = $pdo->query('SELECT * FROM rb_security_events ORDER BY id DESC LIMIT 120')->fetchAll();
            $sendJson([
                'ok'          => true,
                'alerts'      => rb_get_smart_alerts(),
                'events'      => $events,
                'health'      => rb_system_health(),
                'allowed_ips' => rb_config('security.allowed_admin_ips', ['176.78.194.8']),
            ]);
        }

        case 'security_resolve': {
            $id = (int) ($jsonBody['id'] ?? 0);
            $pdo->prepare('UPDATE rb_security_events SET is_resolved = 1 WHERE id = :id')->execute([':id' => $id]);
            rb_audit($user['id'], $user['username'], 'security_event_resolved', 'security_event', (string) $id, 'Evento marcado como resolvido.');
            $sendJson(['ok' => true]);
        }

        // ── 9. CONFIGURAÇÕES & SMTP ──────────────────────────────────────────
        case 'settings_get': {
            $settings = rb_get_all_settings();
            $smtp = (array) rb_config('smtp', [], true);
            $sendJson([
                'ok'       => true,
                'settings' => $settings,
                'smtp'     => [
                    'enabled'           => !empty($smtp['enabled']),
                    'mode'              => (string) ($smtp['mode'] ?? 'smtp_fallback'),
                    'host'              => (string) ($smtp['host'] ?? 'mail.calculorotina.com'),
                    'port'              => (int) ($smtp['port'] ?? 587),
                    'encryption'        => (string) ($smtp['encryption'] ?? 'tls'),
                    'username'          => (string) ($smtp['username'] ?? 'pedro@calculorotina.com'),
                    'from_email'        => (string) ($smtp['from_email'] ?? 'pedro@calculorotina.com'),
                    'from_name'         => (string) ($smtp['from_name'] ?? 'RotinaBoot — Calculorotina'),
                    'allow_self_signed' => !empty($smtp['allow_self_signed']),
                    'has_password'      => !empty($smtp['password']),
                    'password_length'   => strlen((string) ($smtp['password'] ?? '')),
                ],
                'security' => [
                    'allowed_admin_ips' => (array) rb_config('security.allowed_admin_ips', ['176.78.194.8']),
                    'trusted_proxies'   => (array) rb_config('security.trusted_proxies', []),
                ],
            ]);
        }

        case 'settings_save': {
            $allowedKeys = ['contact_email', 'contact_phone', 'mbway_number', 'bank_iban', 'policy_version', 'backup_retention_days', 'google_site_verification'];
            foreach ($allowedKeys as $k) {
                if (isset($jsonBody[$k])) {
                    rb_set_setting($k, trim((string) $jsonBody[$k]));
                }
            }

            // Atualizar SMTP e segurança no config privado FORA do webroot
            $privateUpdate = [];
            if (isset($jsonBody['smtp']) && is_array($jsonBody['smtp'])) {
                $s = $jsonBody['smtp'];
                $currSmtp = (array) rb_config('smtp', [], true);
                $incomingPass = (string) ($s['password'] ?? '');
                $finalPass = ($incomingPass !== '' && $incomingPass !== '__RB_SAVED_PASSWORD__')
                    ? $incomingPass
                    : (string) ($currSmtp['password'] ?? '');

                $mode = (string) ($s['mode'] ?? $currSmtp['mode'] ?? 'smtp_fallback');
                if (!in_array($mode, ['smtp', 'sendmail', 'smtp_fallback'], true)) {
                    $mode = 'smtp_fallback';
                }

                $privateUpdate['smtp'] = [
                    'enabled'           => !empty($s['enabled']),
                    'mode'              => $mode,
                    'host'              => trim((string) ($s['host'] ?? $currSmtp['host'] ?? '')),
                    'port'              => max(1, (int) ($s['port'] ?? 587)),
                    'encryption'        => in_array(($s['encryption'] ?? 'tls'), ['tls', 'ssl', 'none'], true) ? (string) $s['encryption'] : 'tls',
                    'username'          => trim((string) ($s['username'] ?? '')),
                    'password'          => $finalPass,
                    'from_email'        => trim((string) ($s['from_email'] ?? '')),
                    'from_name'         => trim((string) ($s['from_name'] ?? 'RotinaBoot — Calculorotina')),
                    'allow_self_signed' => !empty($s['allow_self_signed']),
                ];
            }

            if (isset($jsonBody['allowed_admin_ips'])) {
                $ips = array_values(array_filter(array_map('trim', explode(',', (string) $jsonBody['allowed_admin_ips'])), static fn(string $ip): bool => (bool) filter_var($ip, FILTER_VALIDATE_IP)));
                if (!in_array(rb_client_ip(), $ips, true)) {
                    $ips[] = rb_client_ip();
                }
                $privateUpdate['security']['allowed_admin_ips'] = $ips;
            }

            if (!empty($privateUpdate)) {
                $savedOk = rb_write_private_config(rb_storage_path(), $privateUpdate);
                if (!$savedOk) {
                    $sendJson(['ok' => false, 'error' => 'Não foi possível gravar o ficheiro privado de configuração.'], 500);
                }
            }

            rb_audit($user['id'], $user['username'], 'settings_updated', 'settings', 'global', 'Configurações do sistema / SMTP atualizadas.');
            $sendJson(['ok' => true, 'message' => 'Configurações guardadas com sucesso!']);
        }

        case 'smtp_test': {
            $to = trim((string) ($jsonBody['to'] ?? rb_get_setting('contact_email', 'pedro@calculorotina.com')));
            if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
                $sendJson(['ok' => false, 'error' => 'Email de destino inválido.'], 400);
            }

            // Permitir testar imediatamente os valores preenchidos no formulário (sem perder password guardada)
            $override = null;
            if (isset($jsonBody['smtp']) && is_array($jsonBody['smtp'])) {
                $s = $jsonBody['smtp'];
                $currSmtp = (array) rb_config('smtp', [], true);
                $incomingPass = (string) ($s['password'] ?? '');
                $testPass = ($incomingPass !== '' && $incomingPass !== '__RB_SAVED_PASSWORD__')
                    ? $incomingPass
                    : (string) ($currSmtp['password'] ?? '');

                $override = [
                    'enabled'           => true,
                    'mode'              => (string) ($s['mode'] ?? $currSmtp['mode'] ?? 'smtp_fallback'),
                    'host'              => trim((string) ($s['host'] ?? $currSmtp['host'] ?? '')),
                    'port'              => max(1, (int) ($s['port'] ?? $currSmtp['port'] ?? 587)),
                    'encryption'        => (string) ($s['encryption'] ?? $currSmtp['encryption'] ?? 'tls'),
                    'username'          => trim((string) ($s['username'] ?? $currSmtp['username'] ?? '')),
                    'password'          => $testPass,
                    'from_email'        => trim((string) ($s['from_email'] ?? $currSmtp['from_email'] ?? '')),
                    'allow_self_signed' => !empty($s['allow_self_signed']),
                ];
            }

            $res = rb_send_smtp_email(
                $to,
                '[RotinaBoot] Teste de Ligação de Email',
                '<p>Este é um email de teste enviado com sucesso pelo <strong>Painel Administrativo RotinaBoot Ultimate</strong> (' . gmdate('Y-m-d H:i:s') . ' UTC).</p>',
                '',
                null,
                null,
                $override,
                true
            );
            rb_audit($user['id'], $user['username'], 'smtp_test', 'smtp', $to, $res['ok'] ? ('Sucesso via ' . ($res['transport'] ?? 'smtp')) : (string) $res['error']);
            $sendJson($res);
        }

        // ── 10. UTILIZADORES ─────────────────────────────────────────────────
        case 'users': {
            $rows = $pdo->query('SELECT id, username, email, full_name, role, must_change_password, is_active, failed_attempts, locked_until, last_login_at, created_at FROM rb_users ORDER BY id ASC')->fetchAll();
            $sendJson(['ok' => true, 'rows' => $rows]);
        }

        case 'user_create': {
            $uname = trim((string) ($jsonBody['username'] ?? ''));
            $email = trim((string) ($jsonBody['email'] ?? ''));
            $full = trim((string) ($jsonBody['full_name'] ?? ''));
            $role = in_array(($jsonBody['role'] ?? 'admin'), ['superadmin', 'admin', 'viewer'], true) ? (string) $jsonBody['role'] : 'admin';
            $pass = (string) ($jsonBody['password'] ?? '');

            if (!preg_match('/^[a-zA-Z0-9._-]{3,64}$/', $uname) || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 8) {
                $sendJson(['ok' => false, 'error' => 'Verifique utilizador (3-64 chars), email válido e password (>= 8 caracteres).'], 400);
            }
            $hash = password_hash($pass, PASSWORD_BCRYPT, ['cost' => 12]);
            $pdo->prepare('INSERT INTO rb_users (username, email, password_hash, full_name, role, must_change_password, is_active) VALUES (:u, :e, :h, :fn, :r, 1, 1)')
                ->execute([':u' => $uname, ':e' => $email, ':h' => $hash, ':fn' => $full, ':r' => $role]);
            $nid = (int) $pdo->lastInsertId();
            rb_audit($user['id'], $user['username'], 'user_created', 'user', (string) $nid, "Criado utilizador {$uname} ({$role})");
            $sendJson(['ok' => true, 'id' => $nid]);
        }

        case 'user_action': {
            $id = (int) ($jsonBody['id'] ?? 0);
            $op = (string) ($jsonBody['op'] ?? '');
            if ($op === 'toggle_active' && $id !== $user['id']) {
                $pdo->prepare('UPDATE rb_users SET is_active = IF(is_active=1,0,1) WHERE id = :id')->execute([':id' => $id]);
                rb_audit($user['id'], $user['username'], 'user_toggle_active', 'user', (string) $id, 'Estado de utilizador alterado.');
                $sendJson(['ok' => true]);
            } elseif ($op === 'unlock') {
                $pdo->prepare('UPDATE rb_users SET failed_attempts = 0, locked_until = NULL WHERE id = :id')->execute([':id' => $id]);
                rb_audit($user['id'], $user['username'], 'user_unlocked', 'user', (string) $id, 'Bloqueio brute-force removido.');
                $sendJson(['ok' => true]);
            } elseif ($op === 'change_own_password') {
                $res = rb_auth_change_password($user['id'], (string) ($jsonBody['current_password'] ?? ''), (string) ($jsonBody['new_password'] ?? ''));
                $sendJson($res, $res['ok'] ? 200 : 400);
            }
            $sendJson(['ok' => false, 'error' => 'Operação não permitida.'], 400);
        }

        // ── 11. LOGS DO SISTEMA & AUDITORIA ──────────────────────────────────
        case 'logs': {
            $audit = $pdo->query('SELECT * FROM rb_audit_logs ORDER BY id DESC LIMIT 150')->fetchAll();
            $fileLogs = [];
            foreach (['security', 'audit', 'smtp', 'cron'] as $ch) {
                $f = rb_storage_path('logs' . DIRECTORY_SEPARATOR . $ch . '.log');
                $lines = is_file($f) ? (@file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : [];
                $fileLogs[$ch] = array_reverse(array_slice($lines, -50));
            }
            $sendJson(['ok' => true, 'audit' => $audit, 'files' => $fileLogs]);
        }

        // ── 12. BACKUP ───────────────────────────────────────────────────────
        case 'backups_list': {
            $dir = rb_storage_path('backups');
            $items = [];
            foreach (glob($dir . DIRECTORY_SEPARATOR . 'rotinaboot_*') ?: [] as $f) {
                if (!is_file($f)) {
                    continue;
                }
                $items[] = [
                    'file_name' => basename($f),
                    'size'      => (int) filesize($f),
                    'size_fmt'  => rb_format_bytes((int) filesize($f)),
                    'created'   => gmdate('Y-m-d H:i:s', (int) filemtime($f)),
                ];
            }
            usort($items, static fn(array $a, array $b): int => strcmp($b['created'], $a['created']));
            $sendJson(['ok' => true, 'rows' => $items, 'retention_days' => (int) rb_get_setting('backup_retention_days', '30')]);
        }

        case 'backup_create': {
            $type = (($jsonBody['type'] ?? 'full') === 'db') ? 'db' : 'full';
            $res = rb_create_backup($type, $user['username']);
            $sendJson($res, $res['ok'] ? 200 : 500);
        }

        case 'backup_download': {
            $fn = basename((string) ($_GET['file'] ?? ''));
            if (!preg_match('/^rotinaboot_[a-z0-9_]+\.(sql|zip)$/', $fn)) {
                $sendJson(['ok' => false, 'error' => 'Ficheiro de backup inválido.'], 400);
            }
            $full = rb_storage_path('backups' . DIRECTORY_SEPARATOR . $fn);
            if (!is_file($full)) {
                $sendJson(['ok' => false, 'error' => 'Backup não encontrado.'], 404);
            }
            rb_audit($user['id'], $user['username'], 'backup_downloaded', 'backup', $fn, 'Backup descarregado.');
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . $fn . '"');
            header('Content-Length: ' . filesize($full));
            readfile($full);
            exit;
        }

        case 'backup_delete': {
            $fn = basename((string) ($jsonBody['file'] ?? ''));
            if (!preg_match('/^rotinaboot_[a-z0-9_]+\.(sql|zip)$/', $fn)) {
                $sendJson(['ok' => false, 'error' => 'Ficheiro inválido.'], 400);
            }
            $full = rb_storage_path('backups' . DIRECTORY_SEPARATOR . $fn);
            if (is_file($full)) {
                @unlink($full);
            }
            rb_audit($user['id'], $user['username'], 'backup_deleted', 'backup', $fn, 'Backup removido.');
            $sendJson(['ok' => true]);
        }

        // ── 13. EXPORTAÇÃO CSV & RELATÓRIOS PDF (DIÁRIO/SEMANAL/MENSAL) ─────
        case 'export_csv': {
            $dataset = (string) ($_GET['dataset'] ?? 'contacts');
            $period = (string) ($_GET['period'] ?? '30d');
            $range = rb_resolve_date_range($period, $_GET['from'] ?? null, $_GET['to'] ?? null);

            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="rotinaboot_' . preg_replace('/[^a-z]/', '', $dataset) . '_' . gmdate('Ymd') . '.csv"');
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8 para Excel

            if ($dataset === 'contacts') {
                fputcsv($out, ['ID', 'Data', 'Nome', 'Email', 'Telefone', 'Estado', 'Email Enviado', 'Mensagem'], ';');
                $rows = $pdo->query('SELECT id, submitted_at, name, email, phone, status, email_sent, message FROM rb_contact_messages ORDER BY id DESC')->fetchAll();
                foreach ($rows as $r) {
                    fputcsv($out, [$r['id'], $r['submitted_at'], $r['name'], $r['email'], $r['phone'], $r['status'], $r['email_sent'] ? 'Sim' : 'Não', $r['message']], ';');
                }
            } elseif ($dataset === 'downloads') {
                fputcsv($out, ['ID', 'Data', 'Plataforma', 'Versão', 'Ficheiro', 'Estado', 'Bytes', 'IP', 'País', 'OS', 'Navegador'], ';');
                $st = $pdo->prepare('SELECT id, started_at, platform, version_number, file_name, status, bytes_sent, ip_address, country, os, browser FROM rb_downloads WHERE started_at BETWEEN :s AND :e ORDER BY id DESC');
                $st->execute([':s' => $range['start'], ':e' => $range['end']]);
                foreach ($st->fetchAll() as $r) {
                    fputcsv($out, array_values($r), ';');
                }
            } else {
                fputcsv($out, ['ID', 'Data', 'Página', 'País', 'Cidade', 'OS', 'Navegador', 'Dispositivo', 'Referenciador'], ';');
                $st = $pdo->prepare('SELECT id, visited_at, page_url, country, city, os, browser, device_type, referrer FROM rb_visits WHERE visited_at BETWEEN :s AND :e ORDER BY id DESC');
                $st->execute([':s' => $range['start'], ':e' => $range['end']]);
                foreach ($st->fetchAll() as $r) {
                    fputcsv($out, array_values($r), ';');
                }
            }
            fclose($out);
            exit;
        }

        case 'export_report_pdf': {
            $scope = (string) ($_GET['scope'] ?? 'monthly'); // daily | weekly | monthly
            $map = ['daily' => 'today', 'weekly' => '7d', 'monthly' => '30d'];
            $labelMap = ['daily' => 'Relatório Diário', 'weekly' => 'Relatório Semanal', 'monthly' => 'Relatório Mensal'];
            $range = rb_resolve_date_range($map[$scope] ?? '30d');
            $title = $labelMap[$scope] ?? 'Relatório Mensal';

            $stV = $pdo->prepare('SELECT COUNT(*) AS total, COUNT(DISTINCT session_hash) AS uniq FROM rb_visits WHERE visited_at BETWEEN :s AND :e');
            $stV->execute([':s' => $range['start'], ':e' => $range['end']]);
            $vSum = $stV->fetch() ?: ['total' => 0, 'uniq' => 0];

            $stD = $pdo->prepare("SELECT COUNT(*) AS total, SUM(platform='windows') AS win, SUM(platform='macos') AS mac, SUM(status='completed') AS comp FROM rb_downloads WHERE started_at BETWEEN :s AND :e");
            $stD->execute([':s' => $range['start'], ':e' => $range['end']]);
            $dSum = $stD->fetch() ?: ['total' => 0, 'win' => 0, 'mac' => 0, 'comp' => 0];

            $stC = $pdo->prepare('SELECT country, COUNT(*) AS total FROM rb_visits WHERE visited_at BETWEEN :s AND :e GROUP BY country ORDER BY total DESC LIMIT 10');
            $stC->execute([':s' => $range['start'], ':e' => $range['end']]);
            $countries = $stC->fetchAll();

            $stM = $pdo->prepare('SELECT COUNT(*) FROM rb_contact_messages WHERE submitted_at BETWEEN :s AND :e');
            $stM->execute([':s' => $range['start'], ':e' => $range['end']]);
            $msgCnt = (int) $stM->fetchColumn();

            header('Content-Type: text/html; charset=utf-8');
            echo '<!doctype html><html lang="pt"><head><meta charset="utf-8"><title>' . rb_e($title) . ' — RotinaBoot</title><style>body{font-family:Segoe UI,Arial,sans-serif;color:#1e293b;margin:32px}h1{color:#1D4ED8;margin:0 0 6px}.meta{color:#64748b;font-size:13px;margin-bottom:24px}.grid{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:26px}.kpi{border:1px solid #cbd5e1;border-radius:10px;padding:14px;background:#f8fafc}.kpi span{display:block;font-size:11px;text-transform:uppercase;color:#64748b;font-weight:700}.kpi strong{font-size:24px;color:#0f172a}table{width:100%;border-collapse:collapse;margin-top:12px}th,td{border:1px solid #e2e8f0;padding:8px 10px;text-align:left;font-size:13px}th{background:#eff6ff;color:#1e40af}@media print{.noprint{display:none}}</style></head><body>';
            echo '<div class="noprint" style="margin-bottom:16px"><button onclick="window.print()" style="padding:10px 18px;background:#1D4ED8;color:#fff;border:none;border-radius:8px;font-weight:700;cursor:pointer">Guardar / Imprimir como PDF</button></div>';
            echo '<h1>RotinaBoot Ultimate — ' . rb_e($title) . '</h1>';
            echo '<div class="meta">Calculorotina Unip. Lda. • Período: ' . rb_e($range['start']) . ' a ' . rb_e($range['end']) . ' UTC • Gerado em ' . gmdate('Y-m-d H:i:s') . ' UTC</div>';
            echo '<div class="grid">';
            echo '<div class="kpi"><span>Visitas</span><strong>' . (int) $vSum['total'] . '</strong></div>';
            echo '<div class="kpi"><span>Visitantes Únicos</span><strong>' . (int) $vSum['uniq'] . '</strong></div>';
            echo '<div class="kpi"><span>Downloads (Win / Mac)</span><strong>' . (int) $dSum['total'] . ' (' . (int) $dSum['win'] . ' / ' . (int) $dSum['mac'] . ')</strong></div>';
            echo '<div class="kpi"><span>Mensagens Contacto</span><strong>' . $msgCnt . '</strong></div>';
            echo '</div>';
            echo '<h3>Top Países</h3><table><thead><tr><th>País</th><th>Visitas</th></tr></thead><tbody>';
            foreach ($countries as $c) {
                echo '<tr><td>' . rb_e($c['country']) . '</td><td>' . (int) $c['total'] . '</td></tr>';
            }
            if (empty($countries)) {
                echo '<tr><td colspan="2">Sem dados no período selecionado.</td></tr>';
            }
            echo '</tbody></table></body></html>';
            exit;
        }

        default:
            $sendJson(['ok' => false, 'error' => 'Ação desconhecida: ' . $action], 400);
    }
} catch (Throwable $e) {
    rb_log('admin_api', 'Erro na API admin', ['action' => $action, 'error' => $e->getMessage()]);
    $sendJson(['ok' => false, 'error' => 'Erro interno: ' . $e->getMessage()], 500);
}

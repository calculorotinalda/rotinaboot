<?php
declare(strict_types=1);

/**
 * ROTINABOOT ULTIMATE — Security, IP Restriction, CSRF, UA/GeoIP, Audit & Alerts
 */

require_once __DIR__ . '/database.php';

if (!function_exists('rb_e')) {
    function rb_e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('rb_send_security_headers')) {
    function rb_send_security_headers(bool $isAdmin = false): void
    {
        if (headers_sent()) {
            return;
        }
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
        if ($isAdmin) {
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
            header('X-Robots-Tag: noindex, nofollow');
        }
    }
}

/**
 * Obtém o IP público real do cliente.
 * NUNCA confia cegamente em X-Forwarded-For — apenas se REMOTE_ADDR estiver em trusted_proxies.
 */
if (!function_exists('rb_client_ip')) {
    function rb_client_ip(): string
    {
        $remote = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        $trustedProxies = (array) rb_config('security.trusted_proxies', []);

        if ($remote !== '' && !empty($trustedProxies) && in_array($remote, $trustedProxies, true)) {
            $xff = trim((string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
            if ($xff !== '') {
                $parts = array_map('trim', explode(',', $xff));
                foreach ($parts as $candidate) {
                    if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                        return $candidate;
                    }
                }
            }
        }

        return filter_var($remote, FILTER_VALIDATE_IP) ? $remote : '0.0.0.0';
    }
}

if (!function_exists('rb_is_admin_ip_allowed')) {
    function rb_is_admin_ip_allowed(?string $ip = null): bool
    {
        $ip = $ip ?? rb_client_ip();
        $allowed = (array) rb_config('security.allowed_admin_ips', ['176.78.194.8']);
        $allowed = array_values(array_filter(array_map('trim', $allowed)));
        if (empty($allowed)) {
            $allowed = ['176.78.194.8'];
        }
        return in_array($ip, $allowed, true);
    }
}

/**
 * Aplica restrição estrita de IP a TODAS as rotas administrativas e endpoints AJAX.
 */
if (!function_exists('rb_enforce_admin_ip')) {
    function rb_enforce_admin_ip(bool $jsonResponse = false): void
    {
        rb_send_security_headers(true);
        $ip = rb_client_ip();
        if (rb_is_admin_ip_allowed($ip)) {
            return;
        }

        // Registar tentativa de acesso bloqueada
        try {
            rb_log_security_event(
                'warning',
                'admin_ip_blocked',
                null,
                sprintf('Acesso administrativo bloqueado para IP não autorizado (%s).', $ip)
            );
        } catch (Throwable) {
            rb_log('security', 'admin_ip_blocked', ['ip' => $ip, 'uri' => $_SERVER['REQUEST_URI'] ?? '']);
        }

        http_response_code(403);
        if ($jsonResponse) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok'    => false,
                'error' => 'Acesso negado. O seu endereço IP não está autorizado a aceder ao painel administrativo.',
                'code'  => 'ip_forbidden',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $deniedFile = RB_ROOT_PUBLIC . '/admin/denied.php';
        if (is_file($deniedFile)) {
            $blockedIp = $ip;
            include $deniedFile;
        } else {
            echo '<h1>403 — Acesso Negado</h1><p>O seu endereço IP não tem permissão para aceder a esta área.</p>';
        }
        exit;
    }
}

if (!function_exists('rb_start_session')) {
    function rb_start_session(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);

        session_name('RBSESSID');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        @session_start();
    }
}

if (!function_exists('rb_csrf_token')) {
    function rb_csrf_token(): string
    {
        rb_start_session();
        if (empty($_SESSION['rb_csrf_token'])) {
            $_SESSION['rb_csrf_token'] = bin2hex(random_bytes(32));
        }
        return (string) $_SESSION['rb_csrf_token'];
    }
}

if (!function_exists('rb_verify_csrf')) {
    function rb_verify_csrf(?string $token = null): bool
    {
        rb_start_session();
        $expected = (string) ($_SESSION['rb_csrf_token'] ?? '');
        if ($expected === '') {
            return false;
        }
        $provided = $token
            ?? ($_POST['csrf_token'] ?? null)
            ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)
            ?? '';
        return is_string($provided) && $provided !== '' && hash_equals($expected, $provided);
    }
}

if (!function_exists('rb_parse_user_agent')) {
    function rb_parse_user_agent(?string $ua = null): array
    {
        $ua = (string) ($ua ?? ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        $lower = strtolower($ua);

        $isBot = (bool) preg_match('/bot|crawl|spider|slurp|curl|wget|python-requests|go-http|headless|pingdom|uptimerobot|monitor|scanner|nikto|sqlmap|nmap/i', $ua);

        // Sistema Operativo
        $os = 'Outro';
        if (str_contains($lower, 'windows nt 10.0') || str_contains($lower, 'windows nt 11')) {
            $os = 'Windows 10/11';
        } elseif (str_contains($lower, 'windows')) {
            $os = 'Windows';
        } elseif (str_contains($lower, 'iphone') || str_contains($lower, 'ipad')) {
            $os = 'iOS';
        } elseif (str_contains($lower, 'mac os x') || str_contains($lower, 'macintosh')) {
            $os = 'macOS';
        } elseif (str_contains($lower, 'android')) {
            $os = 'Android';
        } elseif (str_contains($lower, 'linux')) {
            $os = 'Linux';
        }

        // Navegador
        $browser = 'Outro';
        if (str_contains($lower, 'edg/')) {
            $browser = 'Microsoft Edge';
        } elseif (str_contains($lower, 'opr/') || str_contains($lower, 'opera')) {
            $browser = 'Opera';
        } elseif (str_contains($lower, 'chrome/') && !str_contains($lower, 'chromium')) {
            $browser = 'Google Chrome';
        } elseif (str_contains($lower, 'firefox/')) {
            $browser = 'Mozilla Firefox';
        } elseif (str_contains($lower, 'safari/') && !str_contains($lower, 'chrome')) {
            $browser = 'Safari';
        }

        // Tipo de dispositivo
        $device = 'desktop';
        if ($isBot) {
            $device = 'bot';
        } elseif (str_contains($lower, 'ipad') || str_contains($lower, 'tablet')) {
            $device = 'tablet';
        } elseif (str_contains($lower, 'mobile') || str_contains($lower, 'iphone') || str_contains($lower, 'android')) {
            $device = 'mobile';
        }

        return [
            'os'          => $os,
            'browser'     => $browser,
            'device_type' => $device,
            'is_bot'      => $isBot,
            'raw'         => mb_substr($ua, 0, 500),
        ];
    }
}

/**
 * Geolocalização aproximada por IP com cache em disco (30 dias) e timeout curto (1.2s).
 */
if (!function_exists('rb_geoip_lookup')) {
    function rb_geoip_lookup(string $ip): array
    {
        $fallback = ['country' => 'Desconhecido', 'country_code' => '--', 'city' => 'Desconhecida'];
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return ['country' => 'Rede Local', 'country_code' => 'LO', 'city' => 'Local'];
        }

        $cacheFile = rb_storage_path('cache' . DIRECTORY_SEPARATOR . 'geo_' . md5($ip) . '.json');
        if (is_file($cacheFile) && (time() - (int) filemtime($cacheFile)) < 2592000) {
            $cached = json_decode((string) @file_get_contents($cacheFile), true);
            if (is_array($cached) && isset($cached['country'])) {
                return $cached;
            }
        }

        // Usar cabeçalhos GeoIP do servidor se disponíveis
        if (!empty($_SERVER['GEOIP_COUNTRY_NAME'])) {
            $res = [
                'country'      => (string) $_SERVER['GEOIP_COUNTRY_NAME'],
                'country_code' => (string) ($_SERVER['GEOIP_COUNTRY_CODE'] ?? '--'),
                'city'         => (string) ($_SERVER['GEOIP_CITY'] ?? 'Desconhecida'),
            ];
            @file_put_contents($cacheFile, json_encode($res));
            return $res;
        }

        // Consulta leve com timeout curto (1.2s) para nunca atrasar a resposta
        if (function_exists('curl_init')) {
            $ch = curl_init('http://ip-api.com/json/' . rawurlencode($ip) . '?fields=status,country,countryCode,city&lang=pt-BR');
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 1,
                CURLOPT_TIMEOUT        => 2,
                CURLOPT_USERAGENT      => 'RotinaBoot/1.0',
            ]);
            $body = curl_exec($ch);
            curl_close($ch);
            if (is_string($body) && $body !== '') {
                $data = json_decode($body, true);
                if (is_array($data) && ($data['status'] ?? '') === 'success') {
                    $res = [
                        'country'      => (string) ($data['country'] ?? 'Desconhecido'),
                        'country_code' => (string) ($data['countryCode'] ?? '--'),
                        'city'         => (string) ($data['city'] ?: 'Desconhecida'),
                    ];
                    @file_put_contents($cacheFile, json_encode($res, JSON_UNESCAPED_UNICODE));
                    return $res;
                }
            }
        }

        return $fallback;
    }
}

if (!function_exists('rb_log_security_event')) {
    function rb_log_security_event(string $severity, string $eventType, ?string $username, string $details): void
    {
        rb_ensure_schema();
        $stmt = rb_db()->prepare(
            'INSERT INTO rb_security_events (severity, event_type, ip_address, username, request_uri, details)
             VALUES (:sev, :ev, :ip, :u, :uri, :det)'
        );
        $stmt->execute([
            ':sev' => in_array($severity, ['info', 'warning', 'critical'], true) ? $severity : 'info',
            ':ev'  => mb_substr($eventType, 0, 80),
            ':ip'  => rb_client_ip(),
            ':u'   => $username !== null ? mb_substr($username, 0, 120) : null,
            ':uri' => mb_substr((string) ($_SERVER['REQUEST_URI'] ?? ''), 0, 255),
            ':det' => $details,
        ]);
        rb_log('security', "$severity:$eventType", ['ip' => rb_client_ip(), 'user' => $username, 'details' => $details]);
    }
}

if (!function_exists('rb_audit')) {
    function rb_audit(?int $userId, string $username, string $action, string $entityType = '', ?string $entityId = null, string $details = ''): void
    {
        rb_ensure_schema();
        $stmt = rb_db()->prepare(
            'INSERT INTO rb_audit_logs (user_id, username, action, entity_type, entity_id, ip_address, details)
             VALUES (:uid, :u, :a, :et, :eid, :ip, :det)'
        );
        $stmt->execute([
            ':uid' => $userId,
            ':u'   => mb_substr($username, 0, 64),
            ':a'   => mb_substr($action, 0, 100),
            ':et'  => mb_substr($entityType, 0, 60),
            ':eid' => $entityId !== null ? mb_substr($entityId, 0, 64) : null,
            ':ip'  => rb_client_ip(),
            ':det' => $details,
        ]);
        rb_log('audit', "$username:$action", ['entity' => $entityType, 'id' => $entityId, 'details' => $details]);
    }
}

/**
 * Alertas inteligentes do painel (Secção 14.A)
 */
if (!function_exists('rb_get_smart_alerts')) {
    function rb_get_smart_alerts(): array
    {
        rb_ensure_schema();
        $pdo = rb_db();
        $alerts = [];

        // 1. Aumento anormal de tentativas de login falhadas (últimas 24h)
        $failed24h = (int) $pdo->query(
            "SELECT COUNT(*) FROM rb_login_history WHERE event_type = 'login_failed' AND created_at >= NOW() - INTERVAL 24 HOUR"
        )->fetchColumn();
        if ($failed24h >= 5) {
            $alerts[] = [
                'severity' => 'critical',
                'code'     => 'login_spike',
                'title'    => 'Aumento anormal de tentativas de login',
                'message'  => "Foram registadas {$failed24h} tentativas de autenticação falhadas nas últimas 24 horas.",
            ];
        }

        // 2. Downloads indisponíveis (sem ficheiro ativo/existente)
        foreach (['windows' => 'Windows', 'macos' => 'macOS'] as $plat => $label) {
            $v = $pdo->prepare('SELECT * FROM rb_software_versions WHERE platform = :p AND is_active = 1 ORDER BY id DESC LIMIT 1');
            $v->execute([':p' => $plat]);
            $row = $v->fetch();
            $filePath = $row ? rb_storage_path('downloads' . DIRECTORY_SEPARATOR . basename((string) $row['stored_filename'])) : '';
            if (!$row || !(int) $row['is_download_enabled'] || !is_file($filePath)) {
                $alerts[] = [
                    'severity' => 'warning',
                    'code'     => 'download_unavailable_' . $plat,
                    'title'    => "Download {$label} indisponível",
                    'message'  => !$row
                        ? "Nenhuma versão ativa configurada para {$label}. Carregue um executável em Gestão de Versões."
                        : (!(int) $row['is_download_enabled']
                            ? "O download para {$label} está atualmente desativado."
                            : "O ficheiro da versão ativa de {$label} ({$row['file_name']}) não foi encontrado no armazenamento privado."),
                ];
            }
        }

        // 3. Falhas de SMTP recentes ou envio de email não configurado
        $smtp = (array) rb_config('smtp');
        $smtpMode = (string) ($smtp['mode'] ?? 'smtp_fallback');
        $mailReady = !empty($smtp['enabled']) && (
            $smtpMode === 'sendmail' ||
            $smtpMode === 'smtp_fallback' ||
            (!empty($smtp['host']) && !empty($smtp['username']) && !empty($smtp['password']))
        );
        if (!$mailReady) {
            $alerts[] = [
                'severity' => 'warning',
                'code'     => 'smtp_unconfigured',
                'title'    => 'Envio de email / SMTP por configurar',
                'message'  => 'Ative o envio de email (Exim/Sendmail local ou SMTP autenticado) em Configurações.',
            ];
        } else {
            $smtpFails = (int) $pdo->query(
                "SELECT COUNT(*) FROM rb_contact_messages WHERE email_sent = 0 AND email_error IS NOT NULL AND submitted_at >= NOW() - INTERVAL 7 DAY"
            )->fetchColumn();
            if ($smtpFails > 0) {
                $alerts[] = [
                    'severity' => 'critical',
                    'code'     => 'smtp_failures',
                    'title'    => 'Falhas recentes no envio SMTP',
                    'message'  => "{$smtpFails} mensagem(ns) de contacto nos últimos 7 dias falharam o envio por email.",
                ];
            }
        }

        // 4. Acessos administrativos bloqueados por IP (últimos 7 dias)
        $blocked7d = (int) $pdo->query(
            "SELECT COUNT(*) FROM rb_security_events WHERE event_type = 'admin_ip_blocked' AND created_at >= NOW() - INTERVAL 7 DAY"
        )->fetchColumn();
        if ($blocked7d > 0) {
            $alerts[] = [
                'severity' => 'warning',
                'code'     => 'blocked_accesses',
                'title'    => 'Acessos bloqueados por restrição de IP',
                'message'  => "Foram bloqueadas {$blocked7d} tentativa(s) de acesso ao painel a partir de IPs não autorizados nos últimos 7 dias.",
            ];
        }

        // 5. Alterações recentes de versões (últimas 48h)
        $verChanges = (int) $pdo->query(
            "SELECT COUNT(*) FROM rb_audit_logs WHERE entity_type = 'software_version' AND created_at >= NOW() - INTERVAL 48 HOUR"
        )->fetchColumn();
        if ($verChanges > 0) {
            $alerts[] = [
                'severity' => 'info',
                'code'     => 'version_changes',
                'title'    => 'Alterações recentes em versões de software',
                'message'  => "Foram registadas {$verChanges} alteração(ões) em versões nos últimos 2 dias.",
            ];
        }

        return $alerts;
    }
}

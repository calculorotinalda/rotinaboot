<?php
declare(strict_types=1);

/**
 * ROTINABOOT ULTIMATE — Authentication, Brute-Force Protection & Session Management
 */

require_once __DIR__ . '/security.php';

if (!function_exists('rb_auth_current_user')) {
    function rb_auth_current_user(): ?array
    {
        rb_start_session();
        rb_ensure_schema();

        $uid = (int) ($_SESSION['rb_user_id'] ?? 0);
        if ($uid <= 0) {
            return null;
        }

        // Expiração automática por inatividade
        $lifetime = (int) rb_config('security.session_lifetime', 1800);
        $lastAct = (int) ($_SESSION['rb_last_activity'] ?? 0);
        if ($lastAct > 0 && (time() - $lastAct) > $lifetime) {
            rb_auth_logout('Sessão expirada automaticamente por inatividade.');
            return null;
        }

        // Verificar se a sessão continua ativa na base de dados (permite revogação imediata)
        $sid = session_id();
        $stmt = rb_db()->prepare(
            "SELECT s.status, u.id, u.username, u.email, u.full_name, u.role, u.must_change_password, u.is_active
             FROM rb_admin_sessions s
             INNER JOIN rb_users u ON u.id = s.user_id
             WHERE s.session_id = :sid AND s.source = 'panel' AND u.id = :uid
             LIMIT 1"
        );
        $stmt->execute([':sid' => $sid, ':uid' => $uid]);
        $row = $stmt->fetch();

        if (!$row || $row['status'] !== 'active' || !(int) $row['is_active']) {
            $_SESSION = [];
            return null;
        }

        // Atualizar heartbeat da sessão
        $_SESSION['rb_last_activity'] = time();
        $upd = rb_db()->prepare(
            "UPDATE rb_admin_sessions SET last_activity_at = NOW() WHERE session_id = :sid AND source = 'panel'"
        );
        $upd->execute([':sid' => $sid]);

        return [
            'id'                   => (int) $row['id'],
            'username'             => (string) $row['username'],
            'email'                => (string) $row['email'],
            'full_name'            => (string) $row['full_name'],
            'role'                 => (string) $row['role'],
            'must_change_password' => (bool) $row['must_change_password'],
        ];
    }
}

if (!function_exists('rb_require_admin')) {
    function rb_require_admin(bool $json = false, bool $allowPasswordChangeRoute = false): array
    {
        rb_enforce_admin_ip($json);
        $user = rb_auth_current_user();
        if (!$user) {
            if ($json) {
                http_response_code(401);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'Sessão não autenticada ou expirada.', 'code' => 'unauthorized'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            header('Location: /painel.php?view=login');
            exit;
        }

        if ($user['must_change_password'] && !$allowPasswordChangeRoute) {
            if ($json) {
                http_response_code(403);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'Alteração obrigatória de password pendente.', 'code' => 'password_change_required'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            header('Location: /painel.php?view=change-password');
            exit;
        }

        return $user;
    }
}

if (!function_exists('rb_is_ip_rate_limited')) {
    function rb_is_ip_rate_limited(string $ip): int
    {
        rb_ensure_schema();
        $max = (int) rb_config('security.max_login_attempts', 5);
        $windowMin = (int) rb_config('security.lockout_minutes', 15);

        $stmt = rb_db()->prepare(
            "SELECT COUNT(*) AS cnt, MAX(created_at) AS last_try
             FROM rb_login_history
             WHERE source = 'panel' AND event_type = 'login_failed' AND public_ip = :ip
               AND created_at >= NOW() - INTERVAL :m MINUTE"
        );
        $stmt->bindValue(':ip', $ip, PDO::PARAM_STR);
        $stmt->bindValue(':m', $windowMin, PDO::PARAM_INT);
        $stmt->execute();
        $res = $stmt->fetch();

        if ($res && (int) $res['cnt'] >= $max && !empty($res['last_try'])) {
            $elapsed = time() - strtotime((string) $res['last_try']);
            $remaining = ($windowMin * 60) - $elapsed;
            return max(0, $remaining);
        }
        return 0;
    }
}

/**
 * Autenticação de utilizador administrativo.
 * Aceita username ('rotina') ou email ('pedro@calculorotina.com').
 * Campos computer_name e private_ip são estritamente opcionais (fornecidos voluntariamente por agente/admin).
 */
if (!function_exists('rb_auth_attempt')) {
    function rb_auth_attempt(
        string $identifier,
        string $password,
        ?string $optionalComputerName = null,
        ?string $optionalPrivateIp = null
    ): array {
        rb_start_session();
        rb_ensure_schema();

        $identifier = trim($identifier);
        $ip = rb_client_ip();
        $ua = rb_parse_user_agent();
        $geo = rb_geoip_lookup($ip);

        // Validar campos opcionais voluntários sem nunca inventar valores
        $computerName = null;
        if ($optionalComputerName !== null && trim($optionalComputerName) !== '') {
            $computerName = mb_substr(preg_replace('/[^a-zA-Z0-9._ -]/', '', trim($optionalComputerName)), 0, 120);
        }
        $privateIp = null;
        if ($optionalPrivateIp !== null && filter_var(trim($optionalPrivateIp), FILTER_VALIDATE_IP)) {
            $privateIp = trim($optionalPrivateIp);
        }

        // Proteção brute-force por IP
        $waitSec = rb_is_ip_rate_limited($ip);
        if ($waitSec > 0) {
            $mins = (int) ceil($waitSec / 60);
            rb_log_security_event('warning', 'login_rate_limited', $identifier, "Bloqueio temporário por excesso de tentativas ({$mins} min).");
            return [
                'ok'    => false,
                'error' => "Demasiadas tentativas falhadas. Aguarde {$mins} minuto(s) antes de tentar novamente.",
            ];
        }

        $pdo = rb_db();
        $stmt = $pdo->prepare(
            'SELECT * FROM rb_users WHERE (username = :id1 OR email = :id2) LIMIT 1'
        );
        $stmt->execute([':id1' => $identifier, ':id2' => $identifier]);
        $user = $stmt->fetch();

        // Verificar bloqueio de conta
        if ($user && !empty($user['locked_until']) && strtotime((string) $user['locked_until']) > time()) {
            $mins = (int) ceil((strtotime((string) $user['locked_until']) - time()) / 60);
            rb_record_login_history((int) $user['id'], (string) $user['username'], 'panel', 'login_failed', $ip, $privateIp, $computerName, $ua, $geo, null, 'Conta temporariamente bloqueada.');
            return [
                'ok'    => false,
                'error' => "Conta temporariamente bloqueada por segurança. Tente novamente dentro de {$mins} minuto(s).",
            ];
        }

        if (!$user || !(int) $user['is_active'] || !password_verify($password, (string) $user['password_hash'])) {
            if ($user) {
                $attempts = (int) $user['failed_attempts'] + 1;
                $max = (int) rb_config('security.max_login_attempts', 5);
                $lockMin = (int) rb_config('security.lockout_minutes', 15);
                $lockUntil = $attempts >= $max ? gmdate('Y-m-d H:i:s', time() + $lockMin * 60) : null;
                $upd = $pdo->prepare('UPDATE rb_users SET failed_attempts = :a, locked_until = :l WHERE id = :id');
                $upd->execute([':a' => $attempts, ':l' => $lockUntil, ':id' => (int) $user['id']]);
            }

            rb_record_login_history(
                $user ? (int) $user['id'] : null,
                $identifier !== '' ? $identifier : '(vazio)',
                'panel',
                'login_failed',
                $ip,
                $privateIp,
                $computerName,
                $ua,
                $geo,
                null,
                'Credenciais inválidas.'
            );
            rb_log_security_event('warning', 'login_failed', $identifier, 'Tentativa de login falhada no painel administrativo.');

            return ['ok' => false, 'error' => 'Utilizador ou palavra-passe inválidos.'];
        }

        // Login bem-sucedido: regenerar ID de sessão contra session fixation
        session_regenerate_id(true);
        $sid = session_id();

        $_SESSION['rb_user_id'] = (int) $user['id'];
        $_SESSION['rb_username'] = (string) $user['username'];
        $_SESSION['rb_last_activity'] = time();
        $_SESSION['rb_csrf_token'] = bin2hex(random_bytes(32));

        // Limpar tentativas falhadas e atualizar último login
        $pdo->prepare('UPDATE rb_users SET failed_attempts = 0, locked_until = NULL, last_login_at = NOW() WHERE id = :id')
            ->execute([':id' => (int) $user['id']]);

        // Registar sessão ativa na BD
        $insSess = $pdo->prepare(
            "INSERT INTO rb_admin_sessions
                (session_id, user_id, username, source, public_ip, private_ip, computer_name, os, browser, country, city, status, started_at, last_activity_at, user_agent)
             VALUES
                (:sid, :uid, :u, 'panel', :ip, :pip, :pc, :os, :br, :co, :ci, 'active', NOW(), NOW(), :ua)
             ON DUPLICATE KEY UPDATE
                status = 'active', last_activity_at = NOW(), ended_at = NULL, public_ip = VALUES(public_ip)"
        );
        $insSess->execute([
            ':sid' => $sid,
            ':uid' => (int) $user['id'],
            ':u'   => (string) $user['username'],
            ':ip'  => $ip,
            ':pip' => $privateIp,
            ':pc'  => $computerName,
            ':os'  => $ua['os'],
            ':br'  => $ua['browser'],
            ':co'  => $geo['country'],
            ':ci'  => $geo['city'],
            ':ua'  => $ua['raw'],
        ]);

        rb_record_login_history(
            (int) $user['id'],
            (string) $user['username'],
            'panel',
            'login_success',
            $ip,
            $privateIp,
            $computerName,
            $ua,
            $geo,
            $sid,
            'Autenticação bem-sucedida no painel administrativo.'
        );

        rb_audit((int) $user['id'], (string) $user['username'], 'admin_login', 'session', $sid, "Login a partir de {$ip} ({$geo['country']})");

        return [
            'ok'                   => true,
            'must_change_password' => (bool) $user['must_change_password'],
            'user' => [
                'id'       => (int) $user['id'],
                'username' => (string) $user['username'],
                'email'    => (string) $user['email'],
                'role'     => (string) $user['role'],
            ],
        ];
    }
}

if (!function_exists('rb_auth_change_password')) {
    function rb_auth_change_password(int $userId, string $currentPassword, string $newPassword): array
    {
        rb_ensure_schema();
        $pdo = rb_db();
        $stmt = $pdo->prepare('SELECT * FROM rb_users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        $user = $stmt->fetch();
        if (!$user) {
            return ['ok' => false, 'error' => 'Utilizador não encontrado.'];
        }
        if (!password_verify($currentPassword, (string) $user['password_hash'])) {
            return ['ok' => false, 'error' => 'A palavra-passe atual está incorreta.'];
        }
        if (strlen($newPassword) < 8) {
            return ['ok' => false, 'error' => 'A nova palavra-passe deve ter pelo menos 8 caracteres.'];
        }
        if ($newPassword === $currentPassword || $newPassword === 'm*gPr1') {
            return ['ok' => false, 'error' => 'Escolha uma nova palavra-passe diferente da palavra-passe inicial.'];
        }
        if (!preg_match('/[A-Z]/', $newPassword) || !preg_match('/[a-z]/', $newPassword) || !preg_match('/[0-9]/', $newPassword)) {
            return ['ok' => false, 'error' => 'A nova palavra-passe deve conter letras maiúsculas, minúsculas e números.'];
        }

        $newHash = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);
        $pdo->prepare('UPDATE rb_users SET password_hash = :h, must_change_password = 0 WHERE id = :id')
            ->execute([':h' => $newHash, ':id' => $userId]);

        $ip = rb_client_ip();
        $ua = rb_parse_user_agent();
        $geo = rb_geoip_lookup($ip);
        rb_record_login_history($userId, (string) $user['username'], 'panel', 'password_changed', $ip, null, null, $ua, $geo, session_id(), 'Palavra-passe alterada pelo utilizador.');
        rb_audit($userId, (string) $user['username'], 'password_changed', 'user', (string) $userId, 'Palavra-passe atualizada com sucesso.');

        return ['ok' => true];
    }
}

if (!function_exists('rb_auth_logout')) {
    function rb_auth_logout(string $reason = 'Sessão terminada pelo utilizador.'): void
    {
        rb_start_session();
        $sid = session_id();
        $uid = (int) ($_SESSION['rb_user_id'] ?? 0);
        $uname = (string) ($_SESSION['rb_username'] ?? '');

        if ($sid !== '' && $uid > 0) {
            try {
                rb_ensure_schema();
                rb_db()->prepare(
                    "UPDATE rb_admin_sessions SET status = 'ended', ended_at = NOW() WHERE session_id = :sid AND source = 'panel' AND status = 'active'"
                )->execute([':sid' => $sid]);

                $ip = rb_client_ip();
                $ua = rb_parse_user_agent();
                $geo = rb_geoip_lookup($ip);
                rb_record_login_history($uid, $uname, 'panel', 'logout', $ip, null, null, $ua, $geo, $sid, $reason);
            } catch (Throwable) {
            }
        }

        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool) $params['secure'], (bool) $params['httponly']);
        }
        @session_destroy();
    }
}

if (!function_exists('rb_record_login_history')) {
    function rb_record_login_history(
        ?int $userId,
        string $username,
        string $source,
        string $eventType,
        string $publicIp,
        ?string $privateIp,
        ?string $computerName,
        array $ua,
        array $geo,
        ?string $sessionId,
        string $details
    ): void {
        rb_ensure_schema();
        $stmt = rb_db()->prepare(
            'INSERT INTO rb_login_history
                (user_id, username, source, event_type, public_ip, private_ip, computer_name, os, browser, country, city, session_id, details)
             VALUES
                (:uid, :u, :src, :ev, :ip, :pip, :pc, :os, :br, :co, :ci, :sid, :det)'
        );
        $stmt->execute([
            ':uid' => $userId,
            ':u'   => mb_substr($username, 0, 120),
            ':src' => $source === 'wordpress' ? 'wordpress' : 'panel',
            ':ev'  => $eventType,
            ':ip'  => $publicIp,
            ':pip' => $privateIp,
            ':pc'  => $computerName,
            ':os'  => $ua['os'] ?? 'Desconhecido',
            ':br'  => $ua['browser'] ?? 'Desconhecido',
            ':co'  => $geo['country'] ?? 'Desconhecido',
            ':ci'  => $geo['city'] ?? 'Desconhecida',
            ':sid' => $sessionId,
            ':det' => mb_substr($details, 0, 500),
        ]);
    }
}

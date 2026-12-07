<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/database.php';
require_once dirname(__DIR__) . '/includes/security.php';
rb_send_security_headers(false);
header('Content-Type: application/json; charset=utf-8');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false]);
    exit;
}

$input = json_decode((string) file_get_contents('php://input'), true) ?: [];
$rawToken = (string) ($input['token'] ?? '');
if ($rawToken === '') {
    $rawToken = bin2hex(random_bytes(16));
}
$tokenHash = hash('sha256', $rawToken);
$policyVersion = mb_substr((string) ($input['policy_version'] ?? rb_config('policy_version', '2026.1')), 0, 20);
$lang = in_array(($input['language'] ?? 'pt'), ['pt', 'es', 'en', 'fr', 'de'], true) ? (string) $input['language'] : 'pt';

try {
    rb_ensure_schema();
    $stmt = rb_db()->prepare(
        'INSERT INTO rb_cookie_consents (consent_token, policy_version, necessary, functional, analytics, marketing, language)
         VALUES (:tk, :pv, 1, :fn, :an, :mk, :lg)
         ON DUPLICATE KEY UPDATE
           policy_version = VALUES(policy_version),
           functional = VALUES(functional),
           analytics = VALUES(analytics),
           marketing = VALUES(marketing),
           language = VALUES(language),
           updated_at = NOW()'
    );
    $stmt->execute([
        ':tk' => $tokenHash,
        ':pv' => $policyVersion,
        ':fn' => !empty($input['functional']) ? 1 : 0,
        ':an' => !empty($input['analytics']) ? 1 : 0,
        ':mk' => !empty($input['marketing']) ? 1 : 0,
        ':lg' => $lang,
    ]);
    echo json_encode(['ok' => true, 'policy_version' => $policyVersion]);
} catch (Throwable) {
    echo json_encode(['ok' => false]);
}

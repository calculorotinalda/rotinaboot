<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';
rb_send_security_headers(false);
header('Content-Type: application/json; charset=utf-8');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false]);
    exit;
}

$input = json_decode((string) file_get_contents('php://input'), true) ?: [];
$pageUrl = (string) ($input['page_url'] ?? '/');
$referrer = (string) ($input['referrer'] ?? '');
$lang = (string) ($input['lang'] ?? 'pt');
$analyticsConsent = !empty($input['analytics_consent']);

try {
    $res = rb_record_visit($pageUrl, $referrer, $lang, $analyticsConsent);
    echo json_encode(['ok' => true, 'data' => $res]);
} catch (Throwable $e) {
    echo json_encode(['ok' => false]);
}

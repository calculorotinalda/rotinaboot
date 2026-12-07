<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/security.php';
rb_send_security_headers(false);
rb_start_session();

$a = random_int(2, 12);
$b = random_int(1, 9);
$_SESSION['rb_captcha_answer'] = (string) ($a + $b);
$_SESSION['rb_captcha_ts'] = time();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode([
    'ok'       => true,
    'question' => "{$a} + {$b} = ?",
    'ts'       => $_SESSION['rb_captcha_ts'],
]);

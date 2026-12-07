<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/functions.php';
rb_send_security_headers(false);
rb_start_session();
header('Content-Type: application/json; charset=utf-8');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método não permitido.']);
    exit;
}

$raw = file_get_contents('php://input');
$input = is_string($raw) && str_starts_with(trim($raw), '{')
    ? (json_decode($raw, true) ?: [])
    : $_POST;

// 1. Proteção CSRF
$csrf = (string) ($input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (!rb_verify_csrf($csrf)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Token de segurança (CSRF) inválido. Recarregue a página e tente novamente.']);
    exit;
}

// 2. Honeypot anti-spam
if (trim((string) ($input['website_url'] ?? '')) !== '') {
    rb_log_security_event('info', 'contact_spam_honeypot', null, 'Submissão bloqueada pelo campo honeypot.');
    echo json_encode(['ok' => true, 'message' => 'Mensagem recebida. Obrigado!']);
    exit;
}

// 3. Time-trap (impede bots instantâneos < 2s)
$formTs = (int) ($input['form_ts'] ?? 0);
if ($formTs > 0 && (time() - $formTs) < 2) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Submissão demasiado rápida. Aguarde um momento e tente novamente.', 'refresh_captcha' => true]);
    exit;
}

// 4. Rate limit por IP (máx 5 mensagens / hora)
rb_ensure_schema();
$ip = rb_client_ip();
$stmtRate = rb_db()->prepare(
    'SELECT COUNT(*) FROM rb_contact_messages WHERE ip_address = :ip AND submitted_at >= NOW() - INTERVAL 1 HOUR'
);
$stmtRate->execute([':ip' => $ip]);
if ((int) $stmtRate->fetchColumn() >= 5) {
    http_response_code(429);
    echo json_encode(['ok' => false, 'error' => 'Limite horário de envios atingido. Tente novamente mais tarde.']);
    exit;
}

// 5. Validação do CAPTCHA anti-spam
$captchaGiven = trim((string) ($input['captcha'] ?? ''));
$captchaExpected = (string) ($_SESSION['rb_captcha_answer'] ?? '');
if ($captchaExpected === '' || $captchaGiven !== $captchaExpected) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Resposta de verificação anti-spam incorreta.', 'refresh_captcha' => true]);
    exit;
}
unset($_SESSION['rb_captcha_answer']);

// 6. Validação rigorosa de todos os campos obrigatórios
$name = trim((string) ($input['name'] ?? ''));
$email = trim((string) ($input['email'] ?? ''));
$phone = trim((string) ($input['phone'] ?? ''));
$message = trim((string) ($input['message'] ?? ''));

if ($name === '' || mb_strlen($name) < 2 || mb_strlen($name) > 120) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Por favor, indique o seu nome completo (2 a 120 caracteres).', 'refresh_captcha' => true]);
    exit;
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Por favor, indique um endereço de email válido.', 'refresh_captcha' => true]);
    exit;
}
if (!preg_match('/^[+0-9()\s-]{7,25}$/', $phone)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Por favor, indique um número de telefone válido.', 'refresh_captcha' => true]);
    exit;
}
if ($message === '' || mb_strlen($message) < 10 || mb_strlen($message) > 5000) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'A mensagem deve ter entre 10 e 5000 caracteres.', 'refresh_captcha' => true]);
    exit;
}

// 7. Registar mensagem na BD com data de submissão
$pdo = rb_db();
$ins = $pdo->prepare(
    "INSERT INTO rb_contact_messages (name, email, phone, message, status, ip_address, submitted_at)
     VALUES (:n, :e, :p, :m, 'nova', :ip, NOW())"
);
$ins->execute([
    ':n'  => $name,
    ':e'  => $email,
    ':p'  => $phone,
    ':m'  => $message,
    ':ip' => $ip,
]);
$msgId = (int) $pdo->lastInsertId();

// 8. Envio por SMTP autenticado para pedro@calculorotina.com
$recipient = rb_get_setting('contact_email', (string) rb_config('contact_email', 'pedro@calculorotina.com'));
$subject = "[RotinaBoot] Nova mensagem de contacto — {$name}";
$safeHtml = '
<div style="font-family:Segoe UI,Arial,sans-serif;max-width:600px;margin:0 auto;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden">
  <div style="background:#1D4ED8;color:#fff;padding:18px 24px"><h2 style="margin:0;font-size:18px">Nova Mensagem — RotinaBoot</h2></div>
  <div style="padding:22px 24px;color:#1e293b;line-height:1.6">
    <p><strong>Nome:</strong> ' . rb_e($name) . '</p>
    <p><strong>Email:</strong> ' . rb_e($email) . '</p>
    <p><strong>Telefone:</strong> ' . rb_e($phone) . '</p>
    <p><strong>Data (UTC):</strong> ' . gmdate('Y-m-d H:i:s') . '</p>
    <p><strong>IP:</strong> ' . rb_e($ip) . '</p>
    <hr style="border:none;border-top:1px solid #e2e8f0;margin:16px 0">
    <p style="white-space:pre-wrap">' . rb_e($message) . '</p>
  </div>
</div>';

$mailRes = rb_send_smtp_email($recipient, $subject, $safeHtml, "Nome: {$name}\nEmail: {$email}\nTelefone: {$phone}\n\n{$message}", $email, $name);

$pdo->prepare('UPDATE rb_contact_messages SET email_sent = :s, email_error = :err WHERE id = :id')
    ->execute([
        ':s'   => $mailRes['ok'] ? 1 : 0,
        ':err' => $mailRes['ok'] ? null : mb_substr((string) $mailRes['error'], 0, 500),
        ':id'  => $msgId,
    ]);

if ($mailRes['ok']) {
    echo json_encode([
        'ok'      => true,
        'id'      => $msgId,
        'message' => 'Mensagem enviada com sucesso para pedro@calculorotina.com! Entraremos em contacto brevemente.',
    ], JSON_UNESCAPED_UNICODE);
} else {
    echo json_encode([
        'ok'      => true,
        'id'      => $msgId,
        'warning' => true,
        'message' => 'A sua mensagem foi registada no sistema (ref. #' . $msgId . '). Nota: o envio automático por email SMTP aguarda configuração das credenciais no painel.',
    ], JSON_UNESCAPED_UNICODE);
}

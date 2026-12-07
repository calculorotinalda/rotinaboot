<?php
declare(strict_types=1);

/**
 * ROTINABOOT ULTIMATE — Authenticated SMTP Mailer (PHPMailer)
 * Credenciais guardadas exclusivamente fora da pasta pública (storage/config.php).
 */

require_once __DIR__ . '/security.php';

if (!function_exists('rb_load_phpmailer')) {
    function rb_load_phpmailer(): bool
    {
        if (class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
            return true;
        }

        // 1. WordPress bundled PHPMailer (disponível no alojamento com WordPress)
        if (defined('ABSPATH') && defined('WPINC')) {
            $base = ABSPATH . WPINC . '/PHPMailer/';
            if (is_file($base . 'PHPMailer.php')) {
                require_once $base . 'Exception.php';
                require_once $base . 'PHPMailer.php';
                require_once $base . 'SMTP.php';
                return class_exists('PHPMailer\\PHPMailer\\PHPMailer');
            }
        }

        // 2. Composer vendor (deployment standalone)
        $vendor = dirname(RB_ROOT_PUBLIC) . '/vendor/autoload.php';
        if (is_file($vendor)) {
            require_once $vendor;
            return class_exists('PHPMailer\\PHPMailer\\PHPMailer');
        }

        return false;
    }
}

if (!function_exists('rb_send_smtp_email')) {
    function rb_send_smtp_email(string $toEmail, string $subject, string $htmlBody, string $textBody = '', ?string $replyToEmail = null, ?string $replyToName = null): array
    {
        $smtp = (array) rb_config('smtp', []);
        if (empty($smtp['enabled']) || empty($smtp['host']) || empty($smtp['username']) || empty($smtp['password'])) {
            return [
                'ok'    => false,
                'error' => 'SMTP autenticado ainda não está configurado (defina as credenciais em Painel > Configurações > SMTP).',
            ];
        }

        if (!rb_load_phpmailer()) {
            return [
                'ok'    => false,
                'error' => 'Biblioteca PHPMailer não encontrada no servidor.',
            ];
        }

        try {
            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            $mail->CharSet = 'UTF-8';
            $mail->isSMTP();
            $mail->Host = (string) $smtp['host'];
            $mail->Port = (int) ($smtp['port'] ?? 587);
            $mail->SMTPAuth = true;
            $mail->Username = (string) $smtp['username'];
            $mail->Password = (string) $smtp['password'];
            $mail->Timeout = 15;

            $enc = strtolower((string) ($smtp['encryption'] ?? 'tls'));
            if ($enc === 'ssl') {
                $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
            } elseif ($enc === 'tls') {
                $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            } else {
                $mail->SMTPSecure = '';
                $mail->SMTPAutoTLS = false;
            }

            $fromEmail = (string) ($smtp['from_email'] ?: $smtp['username']);
            $fromName = (string) ($smtp['from_name'] ?: 'RotinaBoot — Calculorotina');
            $mail->setFrom($fromEmail, $fromName);
            $mail->addAddress($toEmail);

            if ($replyToEmail && filter_var($replyToEmail, FILTER_VALIDATE_EMAIL)) {
                $mail->addReplyTo($replyToEmail, $replyToName ?? '');
            }

            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $htmlBody;
            $mail->AltBody = $textBody !== '' ? $textBody : strip_tags($htmlBody);

            $mail->send();
            rb_log('smtp', 'Email enviado com sucesso', ['to' => $toEmail, 'subject' => $subject]);
            return ['ok' => true, 'error' => null];
        } catch (Throwable $e) {
            $err = $e->getMessage();
            rb_log('smtp', 'Falha no envio SMTP', ['to' => $toEmail, 'error' => $err]);
            try {
                rb_log_security_event('warning', 'smtp_failure', null, 'Falha no envio SMTP: ' . mb_substr($err, 0, 300));
            } catch (Throwable) {
            }
            return ['ok' => false, 'error' => $err];
        }
    }
}

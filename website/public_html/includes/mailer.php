<?php
declare(strict_types=1);

/**
 * ROTINABOOT ULTIMATE — Mailer (SMTP Autenticado + Fallback Exim/Sendmail Local)
 * Credenciais guardadas exclusivamente fora da pasta pública (storage/config.php).
 */

require_once __DIR__ . '/security.php';

if (!function_exists('rb_load_phpmailer')) {
    function rb_load_phpmailer(): bool
    {
        if (class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
            return true;
        }
        if (defined('ABSPATH') && defined('WPINC')) {
            $base = ABSPATH . WPINC . '/PHPMailer/';
            if (is_file($base . 'PHPMailer.php')) {
                require_once $base . 'Exception.php';
                require_once $base . 'PHPMailer.php';
                require_once $base . 'SMTP.php';
                return class_exists('PHPMailer\\PHPMailer\\PHPMailer');
            }
        }
        $vendor = dirname(RB_ROOT_PUBLIC) . '/vendor/autoload.php';
        if (is_file($vendor)) {
            require_once $vendor;
            return class_exists('PHPMailer\\PHPMailer\\PHPMailer');
        }
        return false;
    }
}

if (!function_exists('rb_build_base_mailer')) {
    function rb_build_base_mailer(
        array $smtp,
        string $toEmail,
        string $subject,
        string $htmlBody,
        string $textBody,
        ?string $replyToEmail,
        ?string $replyToName
    ): \PHPMailer\PHPMailer\PHPMailer {
        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        $mail->CharSet = 'UTF-8';
        $fromEmail = trim((string) ($smtp['from_email'] ?: $smtp['username'] ?: 'pedro@calculorotina.com'));
        if (!filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            $fromEmail = 'pedro@calculorotina.com';
        }
        $fromName = trim((string) ($smtp['from_name'] ?: 'RotinaBoot — Calculorotina'));
        $mail->setFrom($fromEmail, $fromName);
        $mail->addAddress($toEmail);

        if ($replyToEmail && filter_var($replyToEmail, FILTER_VALIDATE_EMAIL)) {
            $mail->addReplyTo($replyToEmail, $replyToName ?? '');
        }

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $htmlBody;
        $mail->AltBody = $textBody !== '' ? $textBody : strip_tags($htmlBody);
        return $mail;
    }
}

/**
 * Envia email suportando:
 * - mode='sendmail'      : Exim/Sendmail local do servidor (autorizado pelo SPF do domínio)
 * - mode='smtp_fallback' : Tenta SMTP autenticado; se bloqueado/falhar, usa Exim/Sendmail local
 * - mode='smtp'          : Apenas SMTP autenticado
 */
if (!function_exists('rb_send_smtp_email')) {
    function rb_send_smtp_email(
        string $toEmail,
        string $subject,
        string $htmlBody,
        string $textBody = '',
        ?string $replyToEmail = null,
        ?string $replyToName = null,
        ?array $overrideSmtp = null,
        bool $ignoreEnabledFlag = false
    ): array {
        $saved = (array) rb_config('smtp', []);
        $smtp = $overrideSmtp ? array_merge($saved, $overrideSmtp) : $saved;

        $mode = (string) ($smtp['mode'] ?? 'smtp_fallback');
        if (!in_array($mode, ['smtp', 'sendmail', 'smtp_fallback'], true)) {
            $mode = 'smtp_fallback';
        }

        if (!$ignoreEnabledFlag && empty($smtp['enabled']) && $mode === 'smtp') {
            return [
                'ok'        => false,
                'transport' => 'none',
                'error'     => 'Envio de email desativado em Configurações > SMTP.',
            ];
        }

        if (!rb_load_phpmailer()) {
            return [
                'ok'        => false,
                'transport' => 'none',
                'error'     => 'Biblioteca PHPMailer não encontrada no servidor.',
            ];
        }

        $smtpError = null;
        $hasSmtpCreds = !empty($smtp['host']) && !empty($smtp['username']) && !empty($smtp['password']);

        // 1. Tentar SMTP Autenticado (se mode = smtp ou smtp_fallback com credenciais)
        if ($mode === 'smtp' || ($mode === 'smtp_fallback' && $hasSmtpCreds)) {
            if (!$hasSmtpCreds && $mode === 'smtp') {
                return [
                    'ok'        => false,
                    'transport' => 'smtp',
                    'error'     => 'Preencha Host, Utilizador e Password SMTP antes de enviar/testar.',
                ];
            }

            try {
                $mail = rb_build_base_mailer($smtp, $toEmail, $subject, $htmlBody, $textBody, $replyToEmail, $replyToName);
                $mail->isSMTP();
                $mail->Host = trim((string) $smtp['host']);
                $mail->Port = max(1, (int) ($smtp['port'] ?? 587));
                $mail->SMTPAuth = true;
                $mail->Username = trim((string) $smtp['username']);
                $mail->Password = (string) $smtp['password'];
                $mail->Timeout = 12;

                $enc = strtolower((string) ($smtp['encryption'] ?? 'tls'));
                if ($enc === 'ssl') {
                    $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
                } elseif ($enc === 'tls') {
                    $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                } else {
                    $mail->SMTPSecure = '';
                    $mail->SMTPAutoTLS = false;
                }

                if (!empty($smtp['allow_self_signed'])) {
                    $mail->SMTPOptions = [
                        'ssl' => [
                            'verify_peer'       => false,
                            'verify_peer_name'  => false,
                            'allow_self_signed' => true,
                        ],
                    ];
                }

                $mail->send();
                rb_log('smtp', 'Email enviado via SMTP autenticado', ['to' => $toEmail, 'host' => $mail->Host, 'subject' => $subject]);
                return [
                    'ok'        => true,
                    'transport' => 'smtp',
                    'message'   => "Email enviado com sucesso via SMTP autenticado ({$mail->Host}:{$mail->Port})!",
                    'error'     => null,
                ];
            } catch (Throwable $e) {
                $smtpError = $e->getMessage();
                // Explicação clara quando o firewall cPanel/WHM interceta SMTP externo (ex.: Outlook/Office365)
                if (str_contains($smtpError, 'subjectAltName did not match')) {
                    $smtpError .= ' (O servidor de alojamento ns62.w4u.pt interceta ligações SMTP externas na porta 587/465. Use o modo "Envio Local Exim/Sendmail" ou "SMTP + Fallback Local", já autorizado no SPF do domínio calculorotina.com.)';
                }
                rb_log('smtp', 'Falha no envio SMTP', ['to' => $toEmail, 'host' => $smtp['host'] ?? '', 'error' => $smtpError]);
            }
        }

        // 2. Envio via Exim / Sendmail local do servidor (autorizado pelo SPF ip4:213.58.193.162)
        if ($mode === 'sendmail' || $mode === 'smtp_fallback') {
            try {
                $mail = rb_build_base_mailer($smtp, $toEmail, $subject, $htmlBody, $textBody, $replyToEmail, $replyToName);
                if (is_executable('/usr/sbin/sendmail')) {
                    $mail->isSendmail();
                } else {
                    $mail->isMail();
                }
                $mail->send();
                $via = $smtpError !== null ? 'sendmail_fallback' : 'sendmail';
                rb_log('smtp', "Email enviado via {$via}", ['to' => $toEmail, 'subject' => $subject]);
                return [
                    'ok'        => true,
                    'transport' => $via,
                    'message'   => $smtpError !== null
                        ? 'Email enviado via Exim/Sendmail local do servidor (fallback automático ativo porque o alojamento bloqueou o SMTP externo).'
                        : 'Email enviado com sucesso via servidor local Exim/Sendmail (SPF autorizado)!',
                    'warning'   => $smtpError,
                    'error'     => null,
                ];
            } catch (Throwable $e2) {
                $errFinal = $e2->getMessage();
                rb_log('smtp', 'Falha no envio local Sendmail', ['to' => $toEmail, 'error' => $errFinal]);
                try {
                    rb_log_security_event('warning', 'smtp_failure', null, 'Falha no envio de email: ' . mb_substr($errFinal, 0, 300));
                } catch (Throwable) {
                }
                return [
                    'ok'        => false,
                    'transport' => 'sendmail',
                    'error'     => $smtpError ? "SMTP: {$smtpError} | Sendmail: {$errFinal}" : $errFinal,
                ];
            }
        }

        try {
            rb_log_security_event('warning', 'smtp_failure', null, 'Falha SMTP: ' . mb_substr((string) $smtpError, 0, 300));
        } catch (Throwable) {
        }
        return [
            'ok'        => false,
            'transport' => 'smtp',
            'error'     => $smtpError ?: 'Falha desconhecida no envio SMTP.',
        ];
    }
}

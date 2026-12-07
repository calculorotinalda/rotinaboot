<?php
/**
 * Plugin Name: RotinaBoot WordPress Auth Monitor
 * Description: Integração segura (somente leitura) de eventos de autenticação wp-admin para o painel RotinaBoot Ultimate. Não modifica tabelas internas do WordPress nem recolhe passwords.
 * Version: 1.0.0
 * Author: Calculorotina Unip. Lda.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('RB_WP_MONITOR_ACTIVE')) {
    define('RB_WP_MONITOR_ACTIVE', true);
}

/**
 * Regista eventos de autenticação do wp-admin nas tabelas rb_login_history / rb_admin_sessions.
 */
function rb_wp_monitor_bootstrap(): void
{
    if (!function_exists('rb_record_login_history')) {
        return;
    }

    add_action('wp_login', static function (string $user_login, WP_User $user): void {
        try {
            $ip = rb_client_ip();
            $ua = rb_parse_user_agent();
            $geo = rb_geoip_lookup($ip);
            $sid = 'wp_' . hash('sha256', $user_login . '|' . $ip . '|' . gmdate('YmdH'));

            rb_record_login_history(
                (int) $user->ID,
                $user_login,
                'wordpress',
                'login_success',
                $ip,
                null,
                null,
                $ua,
                $geo,
                $sid,
                'Autenticação bem-sucedida no wp-admin.'
            );

            rb_ensure_schema();
            rb_db()->prepare(
                "INSERT INTO rb_admin_sessions
                    (session_id, user_id, username, source, public_ip, os, browser, country, city, status, started_at, last_activity_at, user_agent)
                 VALUES
                    (:sid, :uid, :u, 'wordpress', :ip, :os, :br, :co, :ci, 'active', NOW(), NOW(), :ua)
                 ON DUPLICATE KEY UPDATE status = 'active', last_activity_at = NOW(), ended_at = NULL"
            )->execute([
                ':sid' => $sid,
                ':uid' => (int) $user->ID,
                ':u'   => mb_substr($user_login, 0, 64),
                ':ip'  => $ip,
                ':os'  => $ua['os'],
                ':br'  => $ua['browser'],
                ':co'  => $geo['country'],
                ':ci'  => $geo['city'],
                ':ua'  => $ua['raw'],
            ]);
        } catch (Throwable) {
        }
    }, 10, 2);

    add_action('wp_login_failed', static function (string $username): void {
        try {
            $ip = rb_client_ip();
            $ua = rb_parse_user_agent();
            $geo = rb_geoip_lookup($ip);
            rb_record_login_history(
                null,
                $username !== '' ? $username : '(desconhecido)',
                'wordpress',
                'login_failed',
                $ip,
                null,
                null,
                $ua,
                $geo,
                null,
                'Tentativa de login falhada no wp-admin.'
            );
            rb_log_security_event('warning', 'wp_login_failed', $username, 'Tentativa de autenticação falhada no wp-admin.');
        } catch (Throwable) {
        }
    }, 10, 1);

    add_action('clear_auth_cookie', static function (): void {
        try {
            if (!function_exists('wp_get_current_user')) {
                return;
            }
            $u = wp_get_current_user();
            if (!$u || empty($u->user_login)) {
                return;
            }
            $ip = rb_client_ip();
            $ua = rb_parse_user_agent();
            $geo = rb_geoip_lookup($ip);
            rb_record_login_history(
                (int) $u->ID,
                (string) $u->user_login,
                'wordpress',
                'logout',
                $ip,
                null,
                null,
                $ua,
                $geo,
                null,
                'Logout efetuado no wp-admin.'
            );
            rb_ensure_schema();
            rb_db()->prepare(
                "UPDATE rb_admin_sessions SET status = 'ended', ended_at = NOW() WHERE source = 'wordpress' AND username = :u AND status = 'active'"
            )->execute([':u' => (string) $u->user_login]);
        } catch (Throwable) {
        }
    }, 10);
}

if (did_action('plugins_loaded')) {
    rb_wp_monitor_bootstrap();
} else {
    add_action('plugins_loaded', 'rb_wp_monitor_bootstrap', 20);
}

<?php
declare(strict_types=1);

/**
 * ROTINABOOT ULTIMATE — Admin Panel Entrypoint (/painel.php)
 * Protegido estritamente pelo IP 176.78.194.8.
 */

require_once __DIR__ . '/includes/auth.php';

rb_enforce_admin_ip(false);
rb_ensure_schema();

$view = (string) ($_GET['view'] ?? '');

if ($view === 'logout') {
    rb_auth_logout('Sessão terminada pelo administrador.');
    header('Location: /painel.php?view=login');
    exit;
}

if ($view === 'login') {
    include __DIR__ . '/admin/login.php';
    exit;
}

if ($view === 'change-password') {
    include __DIR__ . '/admin/change-password.php';
    exit;
}

$user = rb_auth_current_user();
if (!$user) {
    header('Location: /painel.php?view=login');
    exit;
}

if ($user['must_change_password']) {
    header('Location: /painel.php?view=change-password');
    exit;
}

include __DIR__ . '/admin/dashboard.php';

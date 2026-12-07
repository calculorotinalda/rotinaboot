<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
$user = rb_require_admin(false, true);

$error = '';
if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) === 'POST') {
    if (!rb_verify_csrf((string) ($_POST['csrf_token'] ?? ''))) {
        $error = 'Token CSRF inválido.';
    } else {
        $curr = (string) ($_POST['current_password'] ?? '');
        $new1 = (string) ($_POST['new_password'] ?? '');
        $new2 = (string) ($_POST['confirm_password'] ?? '');
        if ($new1 !== $new2) {
            $error = 'A confirmação da nova palavra-passe não coincide.';
        } else {
            $res = rb_auth_change_password($user['id'], $curr, $new1);
            if ($res['ok']) {
                header('Location: /painel.php?view=dashboard');
                exit;
            }
            $error = (string) ($res['error'] ?? 'Não foi possível alterar a palavra-passe.');
        }
    }
}
$csrf = rb_csrf_token();
?>
<!doctype html>
<html lang="pt">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Alteração Obrigatória de Palavra-passe — RotinaBoot</title>
  <link rel="icon" type="image/svg+xml" href="/assets/icons/favicon.svg">
  <link rel="stylesheet" href="/assets/css/admin.css?v=20261207">
</head>
<body class="rb-auth-body">
  <div class="rb-auth-card">
    <div style="text-align:center;margin-bottom:20px">
      <img src="/assets/images/logo.svg" alt="RotinaBoot" width="180" style="margin:0 auto 12px">
      <span class="rb-auth-badge" style="background:#FFF7ED;color:#C2410C;border-color:#FED7AA">Primeiro Acesso — Segurança Obrigatória</span>
    </div>

    <p style="font-size:.88rem;color:#475569;margin:0 0 18px">Por motivos de segurança, é obrigatório substituir a palavra-passe inicial antes de aceder ao painel administrativo (mínimo 8 caracteres, com maiúsculas, minúsculas e números).</p>

    <?php if ($error !== ''): ?>
      <div class="rb-adm-alert error"><?= rb_e($error) ?></div>
    <?php endif; ?>

    <form method="post" action="/painel.php?view=change-password">
      <input type="hidden" name="csrf_token" value="<?= rb_e($csrf) ?>">
      <div class="rb-adm-field">
        <label for="cpCurr">Palavra-passe atual</label>
        <input id="cpCurr" name="current_password" type="password" required autocomplete="current-password">
      </div>
      <div class="rb-adm-field">
        <label for="cpNew1">Nova palavra-passe</label>
        <input id="cpNew1" name="new_password" type="password" required minlength="8" autocomplete="new-password">
      </div>
      <div class="rb-adm-field">
        <label for="cpNew2">Confirmar nova palavra-passe</label>
        <input id="cpNew2" name="confirm_password" type="password" required minlength="8" autocomplete="new-password">
      </div>
      <button type="submit" class="rb-adm-btn primary" style="width:100%;justify-content:center;padding:13px">Guardar Nova Palavra-passe</button>
    </form>

    <div style="margin-top:16px;text-align:center">
      <a href="/painel.php?view=logout" style="font-size:.82rem;color:#64748B">Terminar sessão</a>
    </div>
  </div>
</body>
</html>

<?php
/** Password help. Always gives the same answer so it never reveals whether an email is registered. */
require __DIR__ . '/includes/bootstrap.php';

handle_post(function () {
    $email = require_email();
    audit('auth.password_reset_requested', 'users', $email, null, 'success', true);
    return 'If ' . $email . ' has an account, the system administrator will contact you to reset the password.';
});
layout_public_start('Forgot password');
?>
<div class="wrap auth-narrow" style="max-width:480px">
  <form method="post" class="card stack">
    <?= csrf_field() ?>
    <div><h1 style="font-size:24px">Forgot your password?</h1><p class="muted">Enter your email. For this demo, the Super Admin resets passwords from User Management.</p></div>
    <?php flash_messages(); ?>
    <?= field('email', 'Email address', old('email'), 'email', 'required') ?>
    <div class="form-actions"><?= button_link(app_url('login.php'), 'Back to log in') ?><button class="btn btn-primary" type="submit"><?= btn_text('Send request') ?></button></div>
  </form>
</div>
<?php
layout_public_end();

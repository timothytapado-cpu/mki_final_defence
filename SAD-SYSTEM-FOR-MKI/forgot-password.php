<?php
/**
 * Password help. Tells the person when no account uses the email (Tim, 2026-12-07), so nobody waits for a reset that
 * will never come. Because this reveals whether an email is registered, the form is limited to 5 tries per 15 minutes
 * from one computer (IP address), and every try is kept in the audit trail.
 */
require __DIR__ . '/includes/bootstrap.php';

handle_post(function () {
    return request_password_reset((string) input('email', ''), $_SERVER['REMOTE_ADDR'] ?? '');
});
layout_public_start('Forgot password');
?>
<div class="wrap auth-narrow" style="max-width:480px">
  <form method="post" class="card stack">
    <?= csrf_field() ?>
    <div><h1 style="font-size:24px">Forgot your password?</h1><p class="muted">Enter your email. For this demo, the Super Admin resets passwords from User Management.</p></div>
    <?php flash_messages(); ?>
    <?= field('email', 'Email address', old('email'), 'email', 'required') ?>
    <p class="small muted">No account yet? <a class="link" href="<?= e(app_url('register-retail.php')) ?>">Create a customer account</a> or <a class="link" href="<?= e(app_url('register-business.php')) ?>">register your business</a>.</p>
    <div class="form-actions"><?= button_link(app_url('login.php'), 'Back to log in') ?><button class="btn btn-primary" type="submit"><?= btn_text('Send request') ?></button></div>
  </form>
</div>
<?php
layout_public_end();

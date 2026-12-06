<?php
/** Retail (B2C) sign-up for Top Tokyo Grocers. */
require __DIR__ . '/includes/bootstrap.php';

if ($u = current_user()) {
    redirect_to(home_for($u));
}
handle_post(function () {
    $userId = register_retail();
    audit('auth.registered', 'users', $userId, ['channel' => 'B2C']);
    sign_in_user($userId);
    return ['redirect' => 'modules/b2c/index.php', 'message' => 'Welcome to Top Tokyo Grocers! Your account is ready.'];
});

layout_public_start('Create a customer account');
?>
<div class="wrap">
  <div class="auth-wrap">
    <div class="auth-side"><?= brand_logos_panel() ?><div class="auth-side-text"><h2>Top Tokyo Grocers</h2><p>Japanese pantry staples delivered to your door. Pay by GCash, Maya, bank transfer or cash on delivery.</p></div></div>
    <form method="post" class="auth-form">
      <?= csrf_field() ?>
      <div><h1>Create your account</h1><p class="muted">For personal and household orders.</p></div>
      <?php flash_messages(); ?>
      <?= field('full_name', 'Full name', old('full_name'), 'text', 'required') ?>
      <?= field('email', 'Email address', old('email'), 'email', 'required') ?>
      <?= field('phone', 'Mobile number', old('phone'), 'tel', 'required placeholder="09XX XXX XXXX"') ?>
      <?= field('password', 'Password', '', 'password', 'required autocomplete="new-password" minlength="' . password_min_length() . '"') ?>
      <?= field('password_confirm', 'Confirm password', '', 'password', 'required autocomplete="new-password" data-match="f_password" minlength="' . password_min_length() . '"') ?>
      <p class="small muted">At least <?= password_min_length() ?> characters.</p>
      <?= checkbox_field('agree', 'I agree to the <a class="link" href="' . e(app_url('pages/terms-and-conditions.php')) . '" target="_blank">terms</a> and <a class="link" href="' . e(app_url('pages/privacy-policy.php')) . '" target="_blank">privacy policy</a>.', (bool) old('agree'), 'required') ?>
      <button class="btn btn-primary" type="submit"><?= btn_text('Create account') ?></button>
      <p class="small muted">Already have an account? <a class="link" href="<?= e(app_url('login.php')) ?>">Log in</a>. Buying for a business? <a class="link" href="<?= e(app_url('register-business.php')) ?>">Register your business</a>.</p>
    </form>
  </div>
</div>
<?php
layout_public_end();

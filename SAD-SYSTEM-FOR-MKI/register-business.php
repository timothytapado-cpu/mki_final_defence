<?php
/** Business partner (B2B) application. The account stays pending until the Super Admin approves it. */
require __DIR__ . '/includes/bootstrap.php';

if ($u = current_user()) {
    redirect_to(home_for($u));
}
handle_post(function () {
    $userId = register_business();
    audit('auth.registered', 'users', $userId, ['channel' => 'B2B']);
    foreach (q("SELECT u.user_id FROM users u JOIN roles r ON r.role_id = u.role_id WHERE r.code = ? AND u.status = 'active'", [ROLE_SUPER_ADMIN]) as $a) {
        notify((int) $a['user_id'], 'New business application', trim((string) input('business_name')) . ' applied for a business account.', null);
    }
    sign_in_user($userId);
    return ['redirect' => 'modules/b2b/status.php', 'message' => 'Application submitted. We will email you once it is reviewed.'];
});

layout_public_start('Register your business');
?>
<div class="wrap auth-narrow">
  <form method="post" enctype="multipart/form-data" class="card stack">
    <?= csrf_field() ?>
    <div><p class="eyebrow">COMMISSARY PORTAL</p><h1 style="font-size:26px;margin-top:6px">Store Commissary Sign Up</h1>
      <p class="muted">Register your store for wholesale (commissary) pricing, bulk and quick ordering, and payment terms. Our Super Admin reviews every sign up.</p></div>
    <?php flash_messages(); ?>
    <?= commissary_signup_fields() ?>
    <h2 class="form-section">Your login</h2>
    <div class="form-grid">
      <?= field('email', 'Email (used to log in)', old('email'), 'email', 'required') ?>
      <?= field('password', 'Password', '', 'password', 'required autocomplete="new-password" minlength="' . password_min_length() . '"') ?>
      <?= field('password_confirm', 'Confirm password', '', 'password', 'required autocomplete="new-password" data-match="f_password" minlength="' . password_min_length() . '"') ?>
      <p class="small muted full">At least <?= password_min_length() ?> characters. Use the eye button to check what you typed.</p>
    </div>
    <div>
      <h2 class="form-section">Business documents (optional)</h2>
      <p class="small muted">PDF, PNG or JPG, up to 5 MB each. They help the Super Admin approve you faster; you can also send them later.</p>
      <div class="form-grid mt">
        <?php foreach (BUSINESS_DOC_TYPES as $i => $type): ?>
          <label class="field"><span><?= e($type) ?></span><input type="file" name="doc_file_<?= $i ?>" accept=".pdf,.png,.jpg,.jpeg"><input type="hidden" name="doc_type_<?= $i ?>" value="<?= e($type) ?>"></label>
        <?php endforeach; ?>
      </div>
    </div>
    <?= checkbox_field('agree', 'I agree to the <a class="link" href="' . e(app_url('pages/terms-and-conditions.php')) . '" target="_blank">terms</a> and <a class="link" href="' . e(app_url('pages/privacy-policy.php')) . '" target="_blank">privacy policy</a>.', (bool) old('agree'), 'required') ?>
    <div class="form-actions"><?= button_link(app_url('login.php'), 'I already have an account') ?><button class="btn btn-primary" type="submit"><?= btn_text('Submit') ?></button></div>
  </form>
</div>
<?php
layout_public_end();

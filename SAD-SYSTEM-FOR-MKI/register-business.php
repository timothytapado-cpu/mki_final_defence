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
    <div><p class="eyebrow">BUSINESS PARTNER APPLICATION</p><h1 style="font-size:26px;margin-top:6px">Register your business</h1>
      <p class="muted">Approved partners get wholesale pricing, bulk and quick ordering, and payment terms. Our Super Admin reviews every application.</p></div>
    <?php flash_messages(); ?>
    <div class="form-grid">
      <?= field('business_name', 'Business name', old('business_name'), 'text', 'required') ?>
      <?= field('contact_name', 'Contact person', old('contact_name'), 'text', 'required') ?>
      <?= field('email', 'Business email (used to log in)', old('email'), 'email', 'required') ?>
      <?= field('phone', 'Phone number', old('phone'), 'tel', 'required') ?>
      <div class="full"><?= textarea_field('business_address', 'Business address', old('business_address'), 'required') ?></div>
      <?= field('password', 'Password', '', 'password', 'required minlength="' . password_min_length() . '"') ?>
    </div>
    <div>
      <h2 style="font-size:16px">Business documents</h2>
      <p class="small muted">PDF, PNG or JPG, up to 5 MB each. You can also send them later if you do not have them yet.</p>
      <div class="form-grid mt">
        <?php foreach (BUSINESS_DOC_TYPES as $i => $type): ?>
          <label class="field"><span><?= e($type) ?></span><input type="file" name="doc_file_<?= $i ?>" accept=".pdf,.png,.jpg,.jpeg"><input type="hidden" name="doc_type_<?= $i ?>" value="<?= e($type) ?>"></label>
        <?php endforeach; ?>
      </div>
    </div>
    <?= checkbox_field('agree', 'I agree to the <a class="link" href="' . e(app_url('pages/terms-and-conditions.php')) . '" target="_blank">terms</a> and <a class="link" href="' . e(app_url('pages/privacy-policy.php')) . '" target="_blank">privacy policy</a>.', (bool) old('agree'), 'required') ?>
    <div class="form-actions"><?= button_link(app_url('login.php'), 'I already have an account') ?><button class="btn btn-primary" type="submit">Submit application</button></div>
  </form>
</div>
<?php
layout_public_end();

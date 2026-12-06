<?php
/** One sign-in page for every role. Each account lands on its own portal. */
require __DIR__ . '/includes/bootstrap.php';

/** Only same-site relative paths are accepted for ?next=. */
function safe_next(string $next): ?string
{
    return preg_match('#^(modules|pages)/[A-Za-z0-9/_\-.]+\.php(\?[A-Za-z0-9=&_\-%]*)?$#', $next) && !str_contains($next, '..') ? $next : null;
}

if ($u = current_user()) {
    redirect_to(home_for($u));
}

handle_post(function () {
    $userId = authenticate(trim((string) input('email')), (string) ($_POST['password'] ?? ''));
    sign_in_user($userId);
    audit('auth.login', 'users', $userId, ['portal' => 'single']);
    $user = current_user();
    $next = safe_next((string) ($_POST['next'] ?? ''));
    if ($next && str_starts_with($next, 'modules/') && !str_starts_with($next, dirname(home_for($user)) . '/')) {
        $next = null; // never send a user into another role's portal
    }
    if ($next && $user['role'] === ROLE_B2B && $user['status'] !== 'active') {
        $next = null;
    }
    $target = $next ?? home_for($user);
    $parts = explode('?', $target, 2);
    parse_str($parts[1] ?? '', $q);
    return ['redirect' => $parts[0], 'query' => $q];
});

$demo = [
    ['Super Admin', 'superadmin@mki.ph'], ['Purchasing', 'purchasing@mki.ph'], ['Finance', 'finance@mki.ph'], ['Marketing', 'marketing@mki.ph'],
    ['Retail customer (B2C)', 'customer@demo.mki.ph'], ['Business partner (B2B)', 'partner@demo.mki.ph'], ['Pending business application', 'hello@umamiexpress.ph'],
];
layout_public_start('Log in');
?>
<div class="wrap">
  <div class="auth-wrap">
    <div class="auth-side"><?= brand_logos_panel() ?><div class="auth-side-text"><h2>One account, the right workspace.</h2><p>Customers, business partners and Metro Kitchen staff all sign in here.</p></div></div>
    <form method="post" class="auth-form" id="login-form">
      <?= csrf_field() ?>
      <input type="hidden" name="next" value="<?= e((string) ($_GET['next'] ?? $_POST['next'] ?? '')) ?>">
      <div><h1>Log in</h1><p class="muted">Welcome back to Metro Kitchen Innovations.</p></div>
      <?php flash_messages(); ?>
      <?= field('email', 'Email address', old('email'), 'email', 'required autocomplete="username"') ?>
      <?= field('password', 'Password', '', 'password', 'required autocomplete="current-password"') ?>
      <div class="row between small"><a class="link" href="<?= e(app_url('forgot-password.php')) ?>">Forgot password?</a></div>
      <button class="btn btn-primary" type="submit"><?= btn_text('Log in') ?></button>
      <p class="small muted">New here? <a class="link" href="<?= e(app_url('register-retail.php')) ?>">Create a customer account</a> or <a class="link" href="<?= e(app_url('register-business.php')) ?>">register your business</a>.</p>
      <div class="demo-accounts">
        <p class="strong">Demo accounts (password <code><?= e(DEMO_PASSWORD) ?></code>) — click one to fill in the form</p>
        <?php foreach ($demo as [$label, $email]): ?>
          <div><button type="button" data-demo-email="<?= e($email) ?>" data-demo-password="<?= e(DEMO_PASSWORD) ?>"><?= e($label) ?> · <?= e($email) ?></button></div>
        <?php endforeach; ?>
      </div>
    </form>
  </div>
</div>
<?php
layout_public_end();

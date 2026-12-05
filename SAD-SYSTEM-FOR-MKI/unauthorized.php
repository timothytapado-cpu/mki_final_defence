<?php
require __DIR__ . '/includes/bootstrap.php';

http_response_code(403);
$user = current_user();
layout_public_start('Access denied');
echo '<div class="wrap auth-narrow" style="max-width:520px"><div class="card stack"><h1 style="font-size:24px">You do not have access to that page</h1>'
    . '<p class="muted">Your role does not include this function. The attempt has been recorded in the audit trail.</p><div class="row">'
    . ($user ? button_link(app_url(home_for($user)), 'Go to my workspace', 'primary') : button_link(app_url('login.php'), 'Log in', 'primary'))
    . '</div></div></div>';
layout_public_end();

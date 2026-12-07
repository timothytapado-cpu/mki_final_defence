<?php
require __DIR__ . '/includes/bootstrap.php';

if ($u = current_user()) {
    audit('auth.logout', 'users', $u['id']);
}
sign_out();
start_secure_session();
flash('You have been signed out.');
redirect_to('login.php');

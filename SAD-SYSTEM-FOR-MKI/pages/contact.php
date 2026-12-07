<?php
require dirname(__DIR__) . '/includes/bootstrap.php';

layout_public_start('Contact us');
?>
<article class="prose">
<h1>Contact us</h1>
<p>We are happy to help with orders, deliveries and business partnerships.</p>
<h2>Customer care</h2>
<ul><li>Email: care@toptokyogrocers.ph</li><li>Phone: (02) 8123 4567</li><li>Monday to Saturday, 8:00 AM to 6:00 PM</li></ul>
<h2>Business partnerships</h2>
<ul><li>Email: partners@mki.ph</li><li>Apply online: <a class="link" href="<?= e(app_url("register-business.php")) ?>">Register your business</a></li></ul>
<h2>Office</h2>
<p>Metro Kitchen Innovations Inc., Metro Manila, Philippines</p>
</article>
<?php
layout_public_end();

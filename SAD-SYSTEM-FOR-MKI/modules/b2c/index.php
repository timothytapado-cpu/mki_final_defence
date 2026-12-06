<?php
/** Top Tokyo Grocers home: hero, categories, featured products and the customer's latest order. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$user = shop_user('B2C');
$featured = catalog_browse('B2C', ['sort' => 'featured', 'pageSize' => 8]);
$categories = catalog_categories('B2C');
$active = list_own_orders($user['id'], 'active');
layout_retail_start('Home');
flash_messages();
?>
<section class="retail-hero">
  <div>
    <p class="eyebrow" style="color:#fca5a5">WELCOME BACK, <?= e(strtoupper((string) strtok($user['display_name'], ' '))) ?></p>
    <h1>Restaurant-quality Japanese favorites, ready for your kitchen.</h1>
    <p style="color:#cbd5e1"><?= prices_include_vat('B2C') ? 'Prices include VAT.' : 'VAT is added at checkout.' ?> Pay with GCash, Maya, bank transfer or cash on delivery.</p>
    <div class="row"><?= button_link(app_url('modules/b2c/products.php'), 'Shop now', 'primary') ?><?= button_link(app_url('modules/b2c/orders.php'), 'Track my orders') ?></div>
  </div>
  <?= brand_logos_panel('retail-hero-brand') ?>
</section>
<?php if ($active): $o = $active[0]; ?>
  <div class="notice notice-blue row between"><span>Your order <strong><?= e($o['order_number']) ?></strong> is <?= e(strtolower(order_status_label($o['status']))) ?><?= count($active) > 1 ? ' (+' . (count($active) - 1) . ' more active)' : '' ?>.</span>
    <a class="link" href="<?= e(app_url('modules/b2c/order-details.php', ['id' => $o['order_id']])) ?>">View order</a></div>
<?php endif; ?>
<div class="section-title"><h2>Shop our top categories</h2><a class="link" href="<?= e(app_url('modules/b2c/products.php')) ?>">Shop all</a></div>
<?= category_tiles($categories, fn ($c) => app_url('modules/b2c/products.php', ['category' => $c['category_id']])) ?>
<div class="section-title"><h2>Featured products</h2><a class="link" href="<?= e(app_url('modules/b2c/products.php')) ?>">See all</a></div>
<div class="products">
  <?php foreach ($featured['items'] as $p) {
      product_card($p, app_url('modules/b2c/product-details.php', ['id' => $p['offer_id']]), 'B2C', add_to_cart_form('B2C', $p));
  } ?>
</div>
<?php
layout_retail_end();

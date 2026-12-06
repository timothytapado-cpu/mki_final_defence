<?php
/** Landing page: brand story, sign-in / registration entry points and the public retail catalog. */
require __DIR__ . '/includes/bootstrap.php';

$f = ['search' => trim((string) ($_GET['search'] ?? '')), 'category' => (int) ($_GET['category'] ?? 0),
    'sort' => (string) ($_GET['sort'] ?? 'featured'), 'page' => (int) ($_GET['page'] ?? 1), 'pageSize' => 8];
$catalog = catalog_browse('B2C', $f);
$categories = catalog_categories('B2C');

layout_public_start('Welcome');
?>
<div class="wrap">
  <section class="hero">
    <div>
      <p class="eyebrow">TOP TOKYO GROCERS · METRO KITCHEN INNOVATIONS INC.</p>
      <h1>Japanese kitchen staples for homes and businesses.</h1>
      <p class="hero-copy">Shop Japanese pantry staples at retail prices, or apply as a business partner for wholesale pricing, bulk ordering and payment terms.</p>
      <div class="hero-actions">
        <?= button_link(app_url('register-retail.php'), 'Shop as a customer', 'primary') ?>
        <?= button_link(app_url('register-business.php'), 'Register your business') ?>
        <?= button_link(app_url('login.php'), 'Log in', 'ghost') ?>
      </div>
    </div>
    <?= brand_logos_panel('hero-img') ?>
  </section>
  <div class="brand-strip" aria-label="Brands we carry">
    <?php foreach (['kikkoman', 'kewpie', 'mizkan', 'suntory', 'bulldog', 'mt-fuji'] as $b): ?>
      <img src="<?= e(app_url("assets/images/logos/{$b}.png")) ?>" alt="<?= e(ucfirst($b)) ?>">
    <?php endforeach; ?>
  </div>

  <div class="section-title"><div><h2>Shop our top categories</h2><p class="muted">Pick a category to see its products.</p></div></div>
  <?= category_tiles($categories, fn ($c) => app_url('', ['category' => $c['category_id']]) . '#catalog') ?>

  <div class="section-title" id="catalog">
    <div><h2>Browse our products</h2><p class="muted">Retail prices <?= prices_include_vat('B2C') ? 'include VAT' : 'are before VAT (' . e(num(vat_rate() * 100)) . '% VAT is added at checkout)' ?>. Log in to add items to your cart.</p></div>
    <form method="get" action="#catalog" class="row">
      <input type="hidden" name="category" value="<?= e($f['category'] ?: '') ?>">
      <div class="search"><?= icon('search', 16) ?><input name="search" placeholder="Search products…" value="<?= e($f['search']) ?>"></div>
      <select name="sort" onchange="this.form.submit()" class="qty-input" style="width:auto">
        <?php foreach (['featured' => 'Featured', 'price_asc' => 'Price: low to high', 'price_desc' => 'Price: high to low', 'name' => 'Name'] as $k => $v): ?>
          <option value="<?= e($k) ?>" <?= $f['sort'] === $k ? 'selected' : '' ?>><?= e($v) ?></option>
        <?php endforeach; ?>
      </select>
      <button class="btn btn-primary" type="submit"><?= btn_text('Search') ?></button>
    </form>
  </div>
  <div class="chips">
    <a class="chip <?= !$f['category'] ? 'active' : '' ?>" href="<?= e(app_url('', ['search' => $f['search'] ?: null, 'sort' => $f['sort']])) ?>#catalog">All</a>
    <?php foreach ($categories as $c): ?>
      <a class="chip <?= $f['category'] === (int) $c['category_id'] ? 'active' : '' ?>" href="<?= e(app_url('', ['category' => $c['category_id'], 'search' => $f['search'] ?: null, 'sort' => $f['sort']])) ?>#catalog"><?= e($c['name']) ?></a>
    <?php endforeach; ?>
  </div>
  <?php if (!$catalog['items']): ?>
    <?php empty_state('No products found', 'Try a different search or category.'); ?>
  <?php else: ?>
    <div class="products">
      <?php foreach ($catalog['items'] as $p) {
          product_card($p, app_url('product.php', ['id' => $p['offer_id']]), 'B2C');
      } ?>
    </div>
    <?php pagination($catalog['total'], $catalog['page'], $catalog['pageSize']); ?>
  <?php endif; ?>
</div>
<?php
layout_public_end();

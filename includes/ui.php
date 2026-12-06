<?php
/** Reusable presentation components (MKI design system: red accent, white cards, slate text). */

function page_header(string $title, $subtitle = null, array $crumbs = [], string $actions = ''): void
{
    echo '<div class="page-header"><div class="page-header-text">';
    if ($crumbs) {
        echo '<p class="crumbs">' . implode(' <span>/</span> ', array_map('e', $crumbs)) . '</p>';
    }
    echo '<h1>' . e($title) . '</h1>';
    if ($subtitle !== null && $subtitle !== '') {
        echo '<p class="subtitle">' . $subtitle . '</p>';
    }
    echo '</div>';
    if ($actions !== '') {
        echo '<div class="page-actions">' . $actions . '</div>';
    }
    echo '</div>';
    flash_messages();
}

function flash_messages(): void
{
    foreach (take_flashes() as $f) {
        echo '<div class="notice notice-' . e($f['tone']) . '" role="status">' . e($f['message']) . '</div>';
    }
    if ($err = form_error()) {
        echo '<div class="notice notice-red" role="alert">' . e($err) . '</div>';
    }
}

function card_open(?string $title = null, string $class = '', string $actions = ''): void
{
    echo '<section class="card ' . e($class) . '">';
    if ($title !== null || $actions !== '') {
        echo '<div class="card-head"><h2>' . e($title ?? '') . '</h2>' . $actions . '</div>';
    }
}

function card_close(): void
{
    echo '</section>';
}

function metric(string $label, $value, ?string $note = null, string $tone = 'default', ?string $href = null): void
{
    $tag = $href ? 'a href="' . e($href) . '"' : 'div';
    $end = $href ? 'a' : 'div';
    echo "<{$tag} class=\"metric metric-" . e($tone) . '"><p class="metric-label">' . e($label) . '</p><p class="metric-value">' . e($value) . '</p>';
    if ($note !== null) {
        echo '<p class="metric-note">' . e($note) . '</p>';
    }
    echo "</{$end}>";
}

function badge(string $text, string $tone = 'slate'): string
{
    return '<span class="badge badge-' . e($tone) . '">' . e($text) . '</span>';
}

function order_badge(?string $status): string
{
    $tones = ['pending' => 'amber', 'confirmed' => 'blue', 'preparing' => 'blue', 'dispatched' => 'violet', 'delivered' => 'teal',
        'completed' => 'green', 'cancelled' => 'slate', 'failed_delivery' => 'red'];
    return $status ? badge(order_status_label($status), $tones[$status] ?? 'slate') : '—';
}

function payment_badge(?string $status): string
{
    $tones = ['awaiting' => 'slate', 'pending' => 'amber', 'verified' => 'green', 'rejected' => 'red', 'voided' => 'slate'];
    return $status ? badge(PAYMENT_STATUS[$status] ?? $status, $tones[$status] ?? 'slate') : '—';
}

function channel_badge(string $channel): string
{
    return '<span class="badge ' . ($channel === 'B2B' ? 'badge-ink' : 'badge-brand') . '">' . e($channel) . '</span>';
}

function gateway_badge(?string $status): string
{
    $map = ['succeeded' => ['Confirmed by provider', 'green'], 'pending' => ['Waiting for provider', 'amber'],
        'failed' => ['Failed at provider', 'red'], 'amount_mismatch' => ['Amount mismatch', 'red']];
    if (!$status) {
        return '<span class="muted">—</span>';
    }
    [$label, $tone] = $map[$status] ?? [$status, 'slate'];
    return badge($label, $tone);
}

function notice(string $html, string $tone = 'blue'): void
{
    echo '<div class="notice notice-' . e($tone) . '">' . $html . '</div>';
}

/**
 * Data table. $cols = ['Header' => fn($row) => html]. Optional $rowHref = fn($row) => url makes rows clickable.
 */
function data_table(array $rows, array $cols, ?callable $rowHref = null, string $empty = 'Nothing to show yet.'): void
{
    if (!$rows) {
        echo '<p class="empty">' . e($empty) . '</p>';
        return;
    }
    echo '<div class="table-wrap"><table class="table"><thead><tr>';
    foreach (array_keys($cols) as $h) {
        echo '<th>' . e(preg_replace('/#\d+$/', '', (string) $h)) . '</th>';
    }
    echo '</tr></thead><tbody>';
    foreach ($rows as $r) {
        $href = $rowHref ? $rowHref($r) : null;
        echo $href ? '<tr class="row-link" data-href="' . e($href) . '">' : '<tr>';
        $first = true;
        foreach ($cols as $render) {
            $cell = (string) $render($r);
            if ($first && $href) {
                $cell = '<a href="' . e($href) . '" class="row-anchor">' . $cell . '</a>';
            }
            echo '<td>' . $cell . '</td>';
            $first = false;
        }
        echo '</tr>';
    }
    echo '</tbody></table></div>';
}

/** Definition list: [[label, html], ...] */
function detail_list(array $items): void
{
    echo '<dl class="dl">';
    foreach ($items as [$label, $value]) {
        echo '<div><dt>' . e($label) . '</dt><dd>' . ($value === null || $value === '' ? '—' : $value) . '</dd></div>';
    }
    echo '</dl>';
}

function button_link(string $href, string $label, string $variant = 'default', string $extra = ''): string
{
    return '<a class="btn btn-' . e($variant) . '" href="' . e($href) . '" ' . $extra . '>' . e($label) . '</a>';
}

/** A one-button POST form (with CSRF). $fields = hidden inputs. */
function post_button(string $label, array $fields, string $variant = 'default', ?string $confirm = null, string $action = ''): string
{
    $html = '<form method="post" class="inline-form"' . ($action !== '' ? ' action="' . e($action) . '"' : '')
        . ($confirm ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . csrf_field();
    foreach ($fields as $k => $v) {
        $html .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    }
    return $html . '<button class="btn btn-' . e($variant) . '" type="submit">' . e($label) . '</button></form>';
}

function field(string $name, string $label, $value = '', string $type = 'text', string $attrs = ''): string
{
    $id = 'f_' . preg_replace('/[^a-z0-9_]/i', '_', $name);
    return '<label class="field" for="' . $id . '"><span>' . e($label) . '</span><input id="' . $id . '" name="' . e($name) . '" type="' . e($type)
        . '" value="' . e($value) . '" ' . $attrs . '></label>';
}

function select_field(string $name, string $label, array $options, $selected = '', string $attrs = ''): string
{
    $id = 'f_' . preg_replace('/[^a-z0-9_]/i', '_', $name);
    $html = '<label class="field" for="' . $id . '"><span>' . e($label) . '</span><select id="' . $id . '" name="' . e($name) . '" ' . $attrs . '>';
    foreach ($options as $value => $text) {
        $html .= '<option value="' . e($value) . '"' . ((string) $value === (string) $selected ? ' selected' : '') . '>' . e($text) . '</option>';
    }
    return $html . '</select></label>';
}

function textarea_field(string $name, string $label, $value = '', string $attrs = ''): string
{
    $id = 'f_' . preg_replace('/[^a-z0-9_]/i', '_', $name);
    return '<label class="field" for="' . $id . '"><span>' . e($label) . '</span><textarea id="' . $id . '" name="' . e($name) . '" rows="3" ' . $attrs . '>' . e($value) . '</textarea></label>';
}

function checkbox_field(string $name, string $label, bool $checked, string $attrs = ''): string
{
    return '<label class="check"><input type="checkbox" name="' . e($name) . '" value="1"' . ($checked ? ' checked' : '') . ' ' . $attrs . '> <span>' . $label . '</span></label>';
}

/** GET filter bar. $fieldsHtml are field()/select_field() outputs. */
function filter_bar(string $fieldsHtml, string $buttonLabel = 'Apply filters'): void
{
    echo '<form method="get" class="filter-bar card">' . $fieldsHtml;
    foreach (['mode', 'kind', 'channel_tab'] as $keep) {
        if (isset($_GET[$keep])) {
            echo '<input type="hidden" name="' . $keep . '" value="' . e($_GET[$keep]) . '">';
        }
    }
    echo '<button class="btn btn-primary" type="submit">' . e($buttonLabel) . '</button></form>';
}

/** Opens a <dialog> modal. Close with modal_close($footerHtml). Trigger: modal_button('id', 'Label'). */
function modal_open(string $id, string $title, string $formAction = '', bool $wide = false): void
{
    echo '<dialog class="modal' . ($wide ? ' modal-wide' : '') . '" id="' . e($id) . '"><form method="post"' . ($formAction ? ' action="' . e($formAction) . '"' : '') . ' enctype="multipart/form-data">'
        . csrf_field() . '<div class="modal-head"><h3>' . e($title) . '</h3><button type="button" class="modal-x" data-close aria-label="Close">×</button></div><div class="modal-body">';
}

function modal_close(string $submitLabel = '', string $variant = 'primary'): void
{
    echo '</div><div class="modal-foot"><button type="button" class="btn btn-default" data-close>Cancel</button>';
    if ($submitLabel !== '') {
        echo '<button type="submit" class="btn btn-' . e($variant) . '">' . e($submitLabel) . '</button>';
    }
    echo '</div></form></dialog>';
}

function modal_button(string $id, string $label, string $variant = 'default'): string
{
    return '<button type="button" class="btn btn-' . e($variant) . '" data-open="' . e($id) . '">' . e($label) . '</button>';
}

function pagination(int $total, int $page, int $pageSize): void
{
    $pages = (int) ceil($total / max(1, $pageSize));
    if ($pages <= 1) {
        return;
    }
    echo '<nav class="pagination">';
    for ($i = 1; $i <= $pages; $i++) {
        $q = array_merge($_GET, ['page' => $i]);
        echo '<a class="' . ($i === $page ? 'active' : '') . '" href="?' . e(http_build_query($q)) . '">' . $i . '</a>';
    }
    echo '</nav>';
}

function grid_open(int $cols = 4, string $class = ''): void
{
    echo '<div class="grid grid-' . $cols . ' ' . e($class) . '">';
}

function grid_close(): void
{
    echo '</div>';
}

function status_timeline(array $history, array $labels): void
{
    echo '<ol class="timeline">';
    foreach ($history as $h) {
        echo '<li><p class="tl-title">' . e($labels[$h['to_status']] ?? $h['to_status']) . '</p><p class="tl-meta">' . e(fmt_datetime($h['created_at']))
            . (!empty($h['changed_by_role']) ? ' • ' . e($h['changed_by_role']) : '') . '</p>'
            . (!empty($h['reason']) ? '<p class="tl-reason">' . e($h['reason']) . '</p>' : '') . '</li>';
    }
    echo '</ol>';
}

/** Product card for catalogs. */
function product_card(array $p, string $href, string $channel, string $addForm = ''): void
{
    $img = product_image($p['image_url']);
    echo '<div class="product-card"><a href="' . e($href) . '" class="product-img">';
    // If the photo cannot load (no internet and no local copy), show the initials placeholder instead.
    $fallback = e('<span class="product-placeholder">' . e(initials($p['name'])) . '</span>');
    echo $img ? '<img src="' . e($img) . '" alt="' . e($p['name']) . '" loading="lazy" onerror="this.outerHTML=\'' . $fallback . '\'">' : '<span class="product-placeholder">' . e(initials($p['name'])) . '</span>';
    echo '</a><div class="product-body"><p class="product-cat">' . e($p['category']) . '</p><a href="' . e($href) . '" class="product-name">' . e($p['name']) . '</a>'
        . '<p class="product-unit">' . e($p['unit_name']) . ' • ' . e($p['sku']) . '</p>'
        . '<p class="product-price">' . money($p['unit_price']) . (!prices_include_vat($channel) ? ' <span class="muted small">+VAT</span>' : '') . '</p>';
    $avail = (float) ($p['available_units'] ?? 0);
    echo '<p class="small ' . ($avail <= 0 ? 'text-brand' : 'muted') . '">' . ($avail <= 0 ? 'Out of stock' : ($channel === 'B2B' ? 'Min. order ' . qty($p['min_order_qty']) . ' • ' : '') . num($avail) . ' available') . '</p>';
    if (!empty($p['expiration_date'])) {
        $days = days_to_expiry($p['expiration_date']);
        echo '<p class="small ' . ($days !== null && $days <= 60 ? 'text-warn' : 'muted') . '">Best before ' . e(fmt_date($p['expiration_date'])) . '</p>';
    }
    echo $addForm . '</div></div>';
}

function empty_state(string $title, string $text, string $actions = ''): void
{
    echo '<div class="empty-state"><p class="empty-title">' . e($title) . '</p><p class="muted">' . e($text) . '</p>' . ($actions ? '<div class="empty-actions">' . $actions . '</div>' : '') . '</div>';
}

/** Co-branding panel used on the landing pages: MKI logo and Top Tokyo Grocers logo side by side. */
function brand_logos_panel(string $class = ''): string
{
    return '<div class="brand-panel ' . e($class) . '"><div class="brand-panel-logos">'
        . '<img class="brand-panel-mki" src="' . e(app_url('assets/images/logos/mkilogo.jpg')) . '" alt="Metro Kitchen Innovations Inc. logo">'
        . '<span class="brand-panel-divider" aria-hidden="true"></span>'
        . '<img class="brand-panel-ttg" src="' . e(app_url('assets/images/logos/toptokyologo.png')) . '" alt="Top Tokyo Grocers logo">'
        . '</div><p class="brand-panel-caption"><b>Metro Kitchen Innovations Inc.</b><span>Home of Top Tokyo Grocers</span></p></div>';
}

/** "Shop our top categories" tiles: a photo from the category, its name and product count. */
function category_tiles(array $categories, callable $href): string
{
    $html = '<div class="category-tiles">';
    foreach ($categories as $c) {
        $img = product_image($c['image_url'] ?? null);
        $html .= '<a class="category-tile" href="' . e($href($c)) . '"><span class="category-tile-img">'
            . ($img ? '<img src="' . e($img) . '" alt="" loading="lazy" onerror="this.style.visibility=\'hidden\'">' : '') . '</span>'
            . '<span class="category-tile-name">' . e($c['name']) . ' <span aria-hidden="true">→</span></span>'
            . '<span class="small muted">' . num($c['product_count']) . ' product' . ((int) $c['product_count'] === 1 ? '' : 's') . '</span></a>';
    }
    return $html . '</div>';
}

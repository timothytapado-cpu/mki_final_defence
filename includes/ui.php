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

/** Stat card: label, the number, a note, and (optional) a small trend chart under the number. */
function metric(string $label, $value, ?string $note = null, string $tone = 'default', ?string $href = null, ?array $spark = null, string $sparkTitle = 'Last 14 days'): void
{
    $tag = $href ? 'a href="' . e($href) . '"' : 'div';
    $end = $href ? 'a' : 'div';
    echo "<{$tag} class=\"metric metric-" . e($tone) . '"><p class="metric-label">' . e($label) . '</p><p class="metric-value">' . e($value) . '</p>';
    if ($note !== null) {
        echo '<p class="metric-note">' . e($note) . '</p>';
    }
    if ($spark !== null) {
        echo sparkline($spark, ['brand' => '#c8102e', 'ok' => '#15803d'][$tone] ?? '#1d4ed8', $sparkTitle);
    }
    echo "</{$end}>";
}

/** Tiny area chart (inline SVG) showing the trend behind a number. */
function sparkline(array $values, string $color, string $title): string
{
    $values = array_map('floatval', array_values($values));
    $n = count($values);
    if ($n < 2) {
        return '';
    }
    $max = max($values) ?: 1;
    $w = 120;
    $h = 30;
    $pts = [];
    foreach ($values as $i => $v) {
        $pts[] = round($i * $w / ($n - 1), 1) . ',' . round($h - 2 - ($v / $max) * ($h - 4), 1);
    }
    $last = explode(',', end($pts));
    $line = implode(' ', $pts);
    return '<svg class="spark" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none" role="img" aria-label="' . e($title) . '">'
        . '<title>' . e($title . ': ' . implode(', ', array_map(fn ($v) => number_format($v), $values))) . '</title>'
        . '<polygon points="0,' . $h . ' ' . $line . ' ' . $w . ',' . $h . '" fill="' . e($color) . '" fill-opacity=".12"/>'
        . '<polyline points="' . $line . '" fill="none" stroke="' . e($color) . '" stroke-width="1.6" vector-effect="non-scaling-stroke"/>'
        . '<circle cx="' . $last[0] . '" cy="' . $last[1] . '" r="2" fill="' . e($color) . '"/></svg>';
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
function data_table(array $rows, array $cols, ?callable $rowHref = null, string $empty = 'Nothing to show yet.', int $perPage = 10): void
{
    if (!$rows) {
        echo '<p class="empty">' . e($empty) . '</p>';
        return;
    }
    // Long lists are split into pages of $perPage rows (0 = no paging). Each table on a page gets its own ?pg / ?pg2 … parameter.
    static $tableNo = 0;
    $tableNo++;
    $param = $tableNo === 1 ? 'pg' : 'pg' . $tableNo;
    $total = count($rows);
    $page = 1;
    if ($perPage > 0 && $total > $perPage) {
        $page = max(1, min((int) ceil($total / $perPage), (int) ($_GET[$param] ?? 1)));
        $rows = array_slice(array_values($rows), ($page - 1) * $perPage, $perPage);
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
    if ($perPage > 0 && $total > $perPage) {
        pagination($total, $page, $perPage, $param);
    }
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

/**
 * HCI: every action button carries an icon people recognise (recognition over recall), plus its text.
 * The icon is picked from the label, so the same action always looks the same everywhere (consistency).
 */
function btn_icon_name(string $label): ?string
{
    $l = strtolower($label);
    $map = [
        ['/^(remove|delete)\b/', 'trash'], ['/\bexpiration\b/', 'calendar'], ['/^adjust stock\b/', 'box'], ['/\b(edit|change|update|adjust)\b/', 'pencil'],
        ['/\b(print|save as pdf)\b/', 'print'], ['/\b(view|review|open|track|see)\b/', 'eye'],
        ['/\b(reject|decline|cancel order|void)\b/', 'x'], ['/^(cancel|request cancellation)$/', 'x'],
        ['/\b(approve|verify|confirm|mark delivered|mark refunded|mark all as read|activate|reactivate)\b/', 'check'],
        ['/\b(deactivate|revoke)\b/', 'ban'], ['/^grant\b/', 'plus'], ['/\bunlock\b/', 'key'], ['/\b(dispatch|retry delivery|delivery failed)\b/', 'truck'], ['/\bstart preparing\b/', 'box'],
        ['/\bcontinue shopping\b/', 'arrow-left'], ['/\b(add to cart|place order|checkout|shop|quick order|bulk catalog)\b/', 'cart'], ['/\b(order again)\b/', 'refresh'],
        ['/\b(resubmit|upload)\b/', 'upload'], ['/^(save|save )/', 'save'], ['/\b(new|add|create)\b/', 'plus'],
        ['/^back\b/', 'arrow-left'], ['/\b(search)\b/', 'search'], ['/\b(filter)\b/', 'filter'], ['/\b(send|submit)\b/', 'send'],
        ['/\b(log in|go to my workspace)\b/', 'login'], ['/\b(register|account)\b/', 'user-plus'], ['/\bpassword\b/', 'lock'],
        ['/\b(pay|payment|outstanding)\b/', 'cash'], ['/\b(audit trail|all|incoming)\b/', 'log'], ['/\bsimulate\b/', 'bolt'],
        ['/\bpermission\b/', 'shield'], ['/\b(products|catalog)\b/', 'store'], ['/\borders\b/', 'doc'],
    ];
    foreach ($map as [$re, $icon]) {
        if (preg_match($re, $l)) {
            return $icon;
        }
    }
    return null;
}

/** Icon + text for a button. Icon-only buttons (row actions such as Remove) keep the text as tooltip and screen-reader label. */
function btn_text(string $label): string
{
    $icon = btn_icon_name($label);
    return ($icon ? icon($icon, 16) : '') . '<span>' . e($label) . '</span>';
}

/** Short row actions that are clearer as an icon alone (a trash can for Remove). */
function is_icon_only(string $label): bool
{
    return in_array(strtolower($label), ['remove', 'delete'], true);
}

function button_link(string $href, string $label, string $variant = 'default', string $extra = ''): string
{
    return '<a class="btn btn-' . e($variant) . '" href="' . e($href) . '" ' . $extra . '>' . btn_text($label) . '</a>';
}

/** A one-button POST form (with CSRF). $fields = hidden inputs. */
function post_button(string $label, array $fields, string $variant = 'default', ?string $confirm = null, string $action = ''): string
{
    $confirm = $confirm ?? confirm_message($label);
    $html = '<form method="post" class="inline-form"' . ($action !== '' ? ' action="' . e($action) . '"' : '')
        . ($confirm ? ' data-confirm="' . e($confirm) . '" data-confirm-label="' . e($label) . '"' : '') . '>' . csrf_field();
    foreach ($fields as $k => $v) {
        $html .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    }
    if (is_icon_only($label)) {
        return $html . '<button class="btn btn-' . e($variant) . ' btn-icon" type="submit" title="' . e($label) . '" aria-label="' . e($label) . '">' . icon('trash', 18) . '</button></form>';
    }
    return $html . '<button class="btn btn-' . e($variant) . '" type="submit">' . btn_text($label) . '</button></form>';
}

function field(string $name, string $label, $value = '', string $type = 'text', string $attrs = ''): string
{
    $id = 'f_' . preg_replace('/[^a-z0-9_]/i', '_', $name);
    if ($type === 'password') {
        // Eye button on the right of every password box: show / hide what was typed.
        return '<label class="field" for="' . $id . '"><span>' . e($label) . '</span><span class="input-affix pw-box"><input id="' . $id . '" name="' . e($name)
            . '" type="password" value="" ' . $attrs . '><button type="button" class="pw-toggle" data-pw-toggle="' . $id . '" aria-label="Show password" title="Show password" aria-pressed="false">'
            . '<span class="pw-show">' . icon('eye', 18) . '</span><span class="pw-hide" hidden>' . icon('eye-off', 18) . '</span></button></span>'
            . (strpos($attrs, 'data-match') !== false ? '<small class="pw-match" aria-live="polite"></small>' : '') . '</label>';
    }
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

/** Short guidance under a form control (what to enter, what happens). */
function field_help(string $text): string
{
    return '<p class="field-help">' . $text . '</p>';
}

/** Two or more big radio choices side by side (e.g. Add stock / Remove stock). $options = [value => [label, icon]]. */
function segmented_field(string $name, string $label, array $options, string $selected): string
{
    $html = '<fieldset class="segmented"><legend>' . e($label) . '</legend>';
    foreach ($options as $value => [$text, $ico]) {
        $html .= '<label><input type="radio" name="' . e($name) . '" value="' . e($value) . '"' . ((string) $value === $selected ? ' checked' : '') . '><span>' . icon($ico, 16) . e($text) . '</span></label>';
    }
    return $html . '</fieldset>';
}

/**
 * Money input: a ₱ sign inside the box and thousands commas as you type ("₱ 12,500.00").
 * It is a text box (number boxes cannot show commas); the server reads it with input_float(), which strips "₱" and ",".
 */
function money_field(string $name, string $label, $value = '', string $attrs = ''): string
{
    $id = 'f_' . preg_replace('/[^a-z0-9_]/i', '_', $name);
    $v = clean_number($value);
    $shown = $v === '' ? '' : (is_numeric($v) ? number_format((float) $v, 2) : (string) $value);
    return '<label class="field" for="' . $id . '"><span>' . e($label) . '</span><span class="input-affix"><span class="affix" aria-hidden="true">₱</span><input id="' . $id
        . '" name="' . e($name) . '" type="text" inputmode="decimal" autocomplete="off" data-money value="' . e($shown) . '" ' . $attrs . '></span></label>';
}

/** Whole-number input with thousands commas as you type (quantities, stock levels). */
function number_field(string $name, string $label, $value = '', string $attrs = ''): string
{
    $id = 'f_' . preg_replace('/[^a-z0-9_]/i', '_', $name);
    $v = clean_number($value);
    $shown = $v === '' ? '' : (is_numeric($v) ? num($v, 3) : (string) $value);
    return '<label class="field" for="' . $id . '"><span>' . e($label) . '</span><input id="' . $id . '" name="' . e($name)
        . '" type="text" inputmode="decimal" autocomplete="off" data-number value="' . e($shown) . '" ' . $attrs . '></label>';
}

/**
 * The question asked before a button that changes data is carried out (shown in the system's own confirmation dialog).
 * Returns null for harmless actions (search, filter, add to cart, close, print).
 */
/** Quantity box with − on the left and + on the right. $attrs go on the <input> (e.g. form="cart-form", disabled). */
/**
 * − / + quantity box. $max (the stock available) stops the + button there and shows a warning right away when a
 * larger number is typed; the form can't be sent until it is lowered. The server checks the stock again.
 */
function qty_stepper(string $name, $value, $min = 0, string $attrs = '', string $label = 'Quantity', ?float $max = null): string
{
    $off = strpos($attrs, 'disabled') !== false ? ' disabled' : '';
    if ($max !== null) {
        $attrs .= ' max="' . e((string) (0 + max(0, floor($max)))) . '"';
        return '<span class="qty-field">' . qty_stepper($name, $value, $min, $attrs, $label) . '<span class="qty-warn" role="alert" hidden></span></span>';
    }
    return '<span class="qty-stepper"><button type="button" class="qty-btn" data-step="-1" aria-label="Decrease ' . e(strtolower($label)) . '"' . $off . '>' . icon('minus', 16) . '</button>'
        . '<input class="qty-input" type="number" name="' . e($name) . '" min="' . e((string) (0 + $min)) . '" step="1" value="' . e((string) $value) . '" aria-label="' . e($label) . '" inputmode="numeric" ' . $attrs . '>'
        . '<button type="button" class="qty-btn" data-step="1" aria-label="Increase ' . e(strtolower($label)) . '"' . $off . '>' . icon('plus', 16) . '</button></span>';
}

/** A payment reference for display (— when there is none). */
function reference_html(?string $ref): string
{
    if ($ref === null || $ref === '') {
        return '—';
    }
    return e($ref);
}

function confirm_message(string $label): ?string
{
    $l = strtolower(trim($label));
    $map = [
        '/^(search|filter|apply filters|add to cart|update quantities|mark all as read|close|back|view|print|order again|log in|sign in|✓|·)/' => null,
        '/^(remove|delete)\b/' => 'Remove this? This cannot be undone.',
        '/^void/' => 'Void this payment? The order goes back to unpaid. Your reason is kept in the audit trail.',
        '/^reject payment/' => 'Reject this payment? The customer is told your reason and must send a corrected payment.',
        '/^reject order/' => 'Reject this order? It is cancelled, reserved stock goes back to inventory and the customer is told your reason.',
        '/^reject/' => 'Reject this? The person is told your reason.',
        '/^verify/' => 'Verify this payment and issue the official receipt? Check the amount and reference first; this cannot be undone.',
        '/^mark refunded/' => 'Mark this refund as completed? Do this only after the money has been returned.',
        '/^approve/' => 'Approve this application and activate the business account?',
        '/^confirm order|^confirm$/' => 'Confirm this order? The customer is notified and it moves to fulfillment.',
        '/^start preparing/' => 'Start preparing this order?',
        '/^dispatch|^retry delivery/' => 'Mark this order as dispatched (out for delivery)?',
        '/^mark delivered/' => 'Mark this order as delivered? This completes the delivery.',
        '/failed delivery/' => 'Record a failed delivery attempt? The stock goes back to inventory if no attempts are left.',
        '/^(cancel order|request cancellation|send request)/' => 'Send this cancellation request? Purchasing reviews it.',
        '/^place order/' => 'Place this order? Check the items, address and payment method first.',
        '/^(send payment|resubmit payment|pay)/' => 'Send this payment to Finance for verification? Check the amount and reference first.',
        '/^unlock/' => 'Unlock sign-in for this account? The person can sign in again right away.',
        '/^(deactivate|revoke)/' => 'Are you sure? This removes access right away.',
        '/^(activate|reactivate|grant)/' => 'Give this access now?',
        '/^simulate/' => 'Send a test confirmation from the payment provider for this transaction?',
        '/^create/' => 'Create this now? Check the details first.',
        '/^(change email|change password|update password)/' => 'Change your sign-in details? You will use the new ones next time you sign in.',
        '/^(save|update|change|resubmit|submit|send)/' => 'Save these changes?',
    ];
    foreach ($map as $re => $msg) {
        if (preg_match($re, $l)) {
            return $msg;
        }
    }
    return 'Are you sure you want to ' . $l . '?';
}

/** data-confirm attribute for a submit button (empty when the action needs no confirmation). */
function confirm_attr(string $label, ?string $message = null): string
{
    $m = $message ?? confirm_message($label);
    return $m ? ' data-confirm="' . e($m) . '" data-confirm-label="' . e($label) . '"' : '';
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
    echo '<button class="btn btn-primary" type="submit">' . btn_text($buttonLabel) . '</button></form>';
}

/** Opens a <dialog> modal. Close with modal_close($footerHtml). Trigger: modal_button('id', 'Label'). */
function modal_open(string $id, string $title, string $formAction = '', bool $wide = false, string $formAttrs = ''): void
{
    // After a failed save the same dialog opens again with the error inside it, so the typed values are not lost.
    $failed = is_post() && form_error() && ($_POST['_modal'] ?? '') === $id;
    $asked = !is_post() && ($_GET['open'] ?? '') === $id; // e.g. a "Restock" link opens Adjust stock straight away
    echo '<dialog class="modal' . ($wide ? ' modal-wide' : '') . '" id="' . e($id) . '"' . ($failed || $asked ? ' data-reopen' : '') . '><form method="post"' . ($formAction ? ' action="' . e($formAction) . '"' : '') . ' enctype="multipart/form-data"' . ($formAttrs !== '' ? ' ' . $formAttrs : '') . '>'
        . csrf_field() . '<input type="hidden" name="_modal" value="' . e($id) . '"><div class="modal-head"><h3>' . e($title) . '</h3><button type="button" class="modal-x" data-close aria-label="Close">×</button></div><div class="modal-body">'
        . ($failed ? '<div class="notice notice-red" role="alert">' . e(form_error()) . '</div>' : '');
}

function modal_close(string $submitLabel = '', string $variant = 'primary'): void
{
    echo '</div><div class="modal-foot"><button type="button" class="btn btn-default" data-close>' . btn_text('Close') . '</button>';
    if ($submitLabel !== '') {
        echo '<button type="submit" class="btn btn-' . e($variant) . '"' . confirm_attr($submitLabel) . '>' . btn_text($submitLabel) . '</button>';
    }
    echo '</div></form></dialog>';
}

function modal_button(string $id, string $label, string $variant = 'default'): string
{
    return '<button type="button" class="btn btn-' . e($variant) . '" data-open="' . e($id) . '">' . btn_text($label) . '</button>';
}

function pagination(int $total, int $page, int $pageSize, string $param = 'page'): void
{
    $pages = (int) ceil($total / max(1, $pageSize));
    if ($pages <= 1) {
        return;
    }
    $url = fn (int $i) => '?' . e(http_build_query(array_merge($_GET, [$param => $i])));
    $from = ($page - 1) * $pageSize + 1;
    $to = min($total, $page * $pageSize);
    echo '<nav class="pagination no-print" aria-label="Pages"><span class="page-info">Showing ' . num($from) . '–' . num($to) . ' of ' . num($total) . '</span>';
    echo $page > 1 ? '<a href="' . $url($page - 1) . '" aria-label="Previous page">' . icon('arrow-left', 14) . '</a>' : '<span class="disabled" aria-hidden="true">' . icon('arrow-left', 14) . '</span>';
    for ($i = 1; $i <= $pages; $i++) {
        // Show the first, last and nearby pages; collapse the rest into "…".
        if ($i === 1 || $i === $pages || abs($i - $page) <= 2) {
            echo '<a class="' . ($i === $page ? 'active' : '') . '" href="' . $url($i) . '"' . ($i === $page ? ' aria-current="page"' : '') . '>' . $i . '</a>';
        } elseif (abs($i - $page) === 3) {
            echo '<span class="gap">…</span>';
        }
    }
    echo $page < $pages ? '<a href="' . $url($page + 1) . '" aria-label="Next page">' . icon('arrow-right', 14) . '</a>' : '<span class="disabled" aria-hidden="true">' . icon('arrow-right', 14) . '</span>';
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
    echo '<p class="small ' . ($avail <= 0 ? 'text-brand' : 'muted') . '">' . ($avail <= 0 ? 'Out of stock' . ((float) ($p['stock_quantity'] ?? 0) > 0 && (float) ($p['base_quantity'] ?? 1) > 1 ? ': ' . e(lcfirst(availability_text($p))) : '') : ($channel === 'B2B' ? 'Min. order ' . qty($p['min_order_qty']) . ' • ' : '') . availability_text($p)) . '</p>';
    if (!empty($p['expiration_date'])) {
        $days = days_to_expiry($p['expiration_date']);
        echo '<p class="small ' . ($days !== null && $days <= 60 ? 'text-warn' : 'muted') . '">Best before ' . e(fmt_date($p['expiration_date'])) . '</p>';
    } else {
        echo '<p class="small muted">No expiry date</p>'; // keeps every card the same height
    }
    echo '<div class="product-actions">' . $addForm . '</div></div></div>';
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

/** Stock status badge: Out of stock (red), Low stock (amber) or OK (green). */
function stock_badge($onHand, $reorderAt, $case = null): string
{
    $s = stock_status($onHand, $reorderAt, $case);
    if ($s === 'b2b_out') {
        return badge('Out of stock for B2B', 'red') . '<br><span class="small muted">Less than a case of ' . qty($case) . '</span>';
    }
    return $s === 'out' ? badge('Out of stock', 'red') : ($s === 'low' ? badge('Low stock', 'amber') : badge('OK', 'green'));
}

/** "Restock" button: opens the product with the Adjust stock dialog ready (Add stock, Receiving). */
function restock_button(int $variantId): string
{
    return button_link(app_url('modules/purchasing/inventory-details.php', ['kind' => 'finished', 'id' => $variantId, 'open' => 'adjust-modal']), 'Restock', 'success', 'style="height:32px;padding:0 12px;font-size:12px"');
}

/**
 * B2C and B2B sell from ONE finished-product stock (counted in pieces). A B2B case of 6 uses 6 pieces of it,
 * so "19 cases available (117 pcs in stock)" and the B2C "117 available" are the same stock.
 */
function availability_text(array $p): string
{
    $avail = (float) ($p['available_units'] ?? 0);
    $per = (float) ($p['base_quantity'] ?? 1);
    if ($per > 1 && $avail <= 0 && (float) ($p['stock_quantity'] ?? 0) > 0) {
        return 'Only ' . qty($p['stock_quantity']) . ' pcs left, not enough for a case of ' . qty($per);
    }
    if ($per > 1) {
        return num($avail) . ' ' . ($avail == 1 ? 'case' : 'cases') . ' available (' . qty($p['stock_quantity'] ?? $avail * $per) . ' pcs in stock)';
    }
    return num($avail) . ' available';
}

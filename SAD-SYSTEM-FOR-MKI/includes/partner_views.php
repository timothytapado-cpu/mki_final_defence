<?php
/** Application history card shared by the partner status and documents pages. */
function render_applications(array $apps): void
{
    foreach ($apps as $a) {
        $tone = ['pending' => 'amber', 'approved' => 'green', 'rejected' => 'red'][$a['status']] ?? 'slate';
        card_open('Application ' . $a['reference'], 'mt', badge(ucfirst($a['status']), $tone));
        detail_list([['Submitted', e(fmt_datetime($a['submitted_at']))], ['Business', e($a['business_name'])], ['Contact', e($a['contact_name']) . ' · ' . e($a['phone'])],
            ['TIN', e($a['tin'] ?? '—')], ['Billing address', e($a['business_address'])], ['Shipping address', e($a['shipping_address'] ?? '—')], ['Reviewed', e(fmt_datetime($a['reviewed_at']))], ['Review note', e($a['review_reason'])]]);
        echo '<p class="strong mt small">Documents</p>';
        if (!$a['documents']) {
            echo '<p class="small muted">No documents uploaded.</p>';
        }
        echo '<ul class="list-plain">';
        foreach ($a['documents'] as $d) {
            echo '<li><span>' . e($d['document_type']) . '</span><span class="muted">' . e($d['original_filename']) . '</span></li>';
        }
        echo '</ul>';
        card_close();
    }
}

/**
 * The Commissary sign-up fields, the same as the Top Tokyo Grocers "Commissary Portal" form:
 * company, contact, billing address (Philippines), shipping address (or same as billing) and company TIN.
 */
function commissary_signup_fields(array $p = []): string
{
    $regions = ['' => 'Choose a region'] + array_combine(PH_REGIONS, PH_REGIONS);
    $names = explode(' ', (string) ($p['contact_name'] ?? ''), 2);
    $addr = function (string $prefix) use ($regions): string {
        return '<div class="full">' . field("{$prefix}_address1", 'Address', old("{$prefix}_address1"), 'text', 'placeholder="Street, building, barangay"') . '</div>'
            . '<div class="full">' . field("{$prefix}_address2", 'Apartment, suite, etc. (optional)', old("{$prefix}_address2")) . '</div>'
            . field("{$prefix}_postal", 'Postal code', old("{$prefix}_postal"), 'text', 'inputmode="numeric" maxlength="4" placeholder="1500"')
            . field("{$prefix}_city", 'City', old("{$prefix}_city"))
            . select_field("{$prefix}_region", 'Region', $regions, (string) old("{$prefix}_region"));
    };
    $same = !is_post() || !empty($_POST['ship_same']);
    return '<div class="form-grid">'
        . '<div class="full">' . field('business_name', 'Company name', old('business_name', $p['business_name'] ?? ''), 'text', 'required') . '</div>'
        . field('first_name', 'First name', old('first_name', $names[0] ?? ''), 'text', 'required')
        . field('last_name', 'Last name', old('last_name', $names[1] ?? ''), 'text', 'required')
        . field('phone', 'Phone', old('phone', $p['phone'] ?? ''), 'tel', 'required placeholder="09XX XXX XXXX"')
        . field('tin', 'Company TIN ID', old('tin', $p['tin'] ?? ''), 'text', 'required placeholder="123-456-789-000"')
        . '</div>'
        . '<h2 class="form-section">Company billing address</h2><div class="form-grid">'
        . field('country_ro', 'Country / region', 'Philippines', 'text', 'disabled')
        . field('billing_attention', 'Company / attention (optional)', old('billing_attention'))
        . $addr('billing') . '</div>'
        . '<h2 class="form-section">Company shipping address</h2>'
        . checkbox_field('ship_same', 'Same as billing address', $same, 'data-toggle-target="#shipping-fields"')
        . '<div class="form-grid" id="shipping-fields"' . ($same ? ' hidden' : '') . '>' . $addr('shipping') . '</div>';
}

<?php
/** Business partners: registration, applications and documents, approval (Super Admin) and payment terms. */

const BUSINESS_DOC_TYPES = ['Business permit', 'BIR Certificate of Registration', 'DTI / SEC registration', 'Valid ID of owner'];

/** Saves the uploaded documents of an application (form fields doc_file_N + doc_type_N). */
function save_business_documents(int $applicationId): int
{
    $saved = 0;
    for ($i = 0; $i < 4; $i++) {
        $file = $_FILES["doc_file_{$i}"] ?? null;
        $up = save_upload($file, UPLOAD_TYPES_DOCS, 'documents', "app{$applicationId}-");
        if (!$up) {
            continue;
        }
        $type = (string) ($_POST["doc_type_{$i}"] ?? BUSINESS_DOC_TYPES[$i] ?? 'Document');
        if (!in_array($type, BUSINESS_DOC_TYPES, true)) {
            $type = 'Document';
        }
        exec_sql('INSERT INTO business_documents (application_id, document_type, object_key, original_filename, mime_type) VALUES (?, ?, ?, ?, ?)',
            [$applicationId, $type, $up[0], $up[2], $up[1]]);
        $saved++;
    }
    return $saved;
}

const PH_REGIONS = ['Metro Manila', 'Abra', 'Albay', 'Bataan', 'Batangas', 'Benguet', 'Bohol', 'Bulacan', 'Cagayan', 'Camarines Sur', 'Cavite', 'Cebu',
    'Davao del Sur', 'Iloilo', 'Isabela', 'Laguna', 'La Union', 'Leyte', 'Misamis Oriental', 'Negros Occidental', 'Nueva Ecija', 'Palawan', 'Pampanga',
    'Pangasinan', 'Quezon', 'Rizal', 'South Cotabato', 'Tarlac', 'Zambales', 'Zamboanga del Sur', 'Other'];

/** One address from the commissary sign-up form fields {prefix}_address1, _address2, _postal, _city, _region. */
function address_from_fields(string $prefix, string $label): string
{
    $line1 = require_text("{$prefix}_address1", 3, "{$label} address", 200);
    $line2 = trim((string) input("{$prefix}_address2"));
    $city = require_text("{$prefix}_city", 2, "{$label} city", 100);
    $region = (string) input("{$prefix}_region");
    if (!in_array($region, PH_REGIONS, true)) {
        fail("Choose the {$label} region.");
    }
    $postal = trim((string) input("{$prefix}_postal"));
    if (!preg_match('/^\d{4}$/', $postal)) {
        fail("Enter a 4-digit {$label} postal code.");
    }
    return implode(', ', array_filter([$line1, $line2, $city, "{$region} {$postal}", 'Philippines']));
}

/**
 * Business details from the Commissary sign-up form (the same fields as the Top Tokyo Grocers
 * "Commissary Portal" sign up): company name, first and last name, phone, billing address, shipping
 * address (or same as billing) and the company TIN.
 */
function business_fields(): array
{
    $tin = preg_replace('/\D/', '', (string) input('tin'));
    if (strlen($tin) !== 9 && strlen($tin) !== 12) {
        fail('Enter the company TIN (9 or 12 digits, e.g. 123-456-789-000).');
    }
    $tin = implode('-', str_split($tin, 3));
    $attention = trim((string) input('billing_attention'));
    $billing = address_from_fields('billing', 'Billing');
    $shipping = !empty($_POST['ship_same']) ? $billing : address_from_fields('shipping', 'Shipping');
    return [
        'business_name' => require_text('business_name', 2, 'Company name', 200),
        'contact_name' => require_text('first_name', 1, 'First name', 80) . ' ' . require_text('last_name', 1, 'Last name', 80),
        'phone' => require_text('phone', 7, 'Phone', 32),
        'business_address' => ($attention !== '' ? 'Attn: ' . $attention . ', ' : '') . $billing,
        'shipping_address' => $shipping,
        'tin' => $tin,
    ];
}

function insert_application(int $businessId, int $no, array $b, string $email): int
{
    exec_sql('INSERT INTO business_applications (business_id, application_no, business_name, contact_name, contact_email, phone, business_address, tin, shipping_address)
              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [$businessId, $no, $b['business_name'], $b['contact_name'], $email, $b['phone'], $b['business_address'], $b['tin'], $b['shipping_address']]);
    return last_id();
}

function register_business(): int
{
    $b = business_fields();
    $email = require_email();
    $password = (string) ($_POST['password'] ?? '');
    if (mb_strlen($password) < password_min_length()) {
        fail('Password must be at least ' . password_min_length() . ' characters.');
    }
    require_password_confirmation();
    if (empty($_POST['agree'])) {
        fail('Please agree to the terms and privacy policy.');
    }
    if (email_exists($email)) {
        fail('An account with this email already exists.');
    }
    $userId = create_user(ROLE_B2B, $email, $password, 'pending');
    exec_sql('INSERT INTO business_profiles (user_id, business_name, contact_name, phone, business_address, tin, shipping_address) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$userId, $b['business_name'], $b['contact_name'], $b['phone'], $b['business_address'], $b['tin'], $b['shipping_address']]);
    $businessId = last_id();
    $applicationId = insert_application($businessId, 1, $b, $email);
    save_business_documents($applicationId);
    return $userId;
}

/** A rejected partner submits a new application (application_no increments). */
function resubmit_business(array $user): void
{
    if ($user['role'] !== ROLE_B2B || $user['status'] !== 'rejected') {
        fail('Only rejected business applications can be resubmitted.');
    }
    $b = business_fields();
    $profile = one('SELECT * FROM business_profiles WHERE user_id = ?', [$user['id']]);
    $no = (int) scalar('SELECT COALESCE(MAX(application_no), 0) + 1 FROM business_applications WHERE business_id = ?', [$profile['business_id']]);
    exec_sql('UPDATE business_profiles SET business_name = ?, contact_name = ?, phone = ?, business_address = ?, tin = ?, shipping_address = ?, updated_at = NOW() WHERE business_id = ?',
        [$b['business_name'], $b['contact_name'], $b['phone'], $b['business_address'], $b['tin'], $b['shipping_address'], $profile['business_id']]);
    $applicationId = insert_application((int) $profile['business_id'], $no, $b, $user['email']);
    save_business_documents($applicationId);
    exec_sql("UPDATE users SET status = 'pending', updated_at = NOW() WHERE user_id = ?", [$user['id']]);
    audit('business.application_resubmitted', 'business_applications', $applicationId);
}

const APPLICATIONS_SELECT = "
  SELECT a.*, CONCAT('BPA-', DATE_FORMAT(a.submitted_at, '%Y'), '-', LPAD(a.application_id, 4, '0')) AS reference,
         b.user_id, u.status AS account_status, rv.email AS reviewed_by_email,
         (SELECT COUNT(*) FROM business_documents d WHERE d.application_id = a.application_id) AS document_count
    FROM business_applications a JOIN business_profiles b ON b.business_id = a.business_id JOIN users u ON u.user_id = b.user_id
    LEFT JOIN users rv ON rv.user_id = a.reviewed_by";

function list_applications(string $status): array
{
    return $status === 'all' ? q(APPLICATIONS_SELECT . ' ORDER BY a.submitted_at DESC') : q(APPLICATIONS_SELECT . ' WHERE a.status = ? ORDER BY a.submitted_at DESC', [$status]);
}

function application_detail(int $id): ?array
{
    $a = one(APPLICATIONS_SELECT . ' WHERE a.application_id = ?', [$id]);
    if (!$a) {
        return null;
    }
    return [
        'application' => $a,
        'documents' => q('SELECT document_id, document_type, original_filename, mime_type, uploaded_at FROM business_documents WHERE application_id = ?', [$id]),
        'previous' => q('SELECT application_id, application_no, status, review_reason, reviewed_at FROM business_applications WHERE business_id = ? AND application_id <> ? ORDER BY application_no', [$a['business_id'], $id]),
    ];
}

/** Super Admin approves or rejects a B2B registration. Approval activates the account and sets payment terms. */
function review_application(int $id, string $decision, string $reason, int $dueDays, ?float $creditLimit = null): void
{
    $a = one(APPLICATIONS_SELECT . ' WHERE a.application_id = ? FOR UPDATE', [$id]);
    if (!$a) {
        fail('Application not found.');
    }
    if ($a['status'] !== 'pending') {
        fail('This application was already reviewed.');
    }
    if ($dueDays < 0 || $dueDays > 120) {
        fail('Payment terms must be between 0 and 120 days.');
    }
    $by = current_user()['id'];
    exec_sql('UPDATE business_applications SET status = ?, reviewed_by = ?, reviewed_at = NOW(), review_reason = ? WHERE application_id = ?', [$decision, $by, $reason, $id]);
    exec_sql('UPDATE users SET status = ?, updated_at = NOW() WHERE user_id = ?', [$decision === 'approved' ? 'active' : 'rejected', $a['user_id']]);
    if ($decision === 'approved') {
        exec_sql("UPDATE business_payment_terms SET status = 'superseded' WHERE business_id = ? AND status = 'active'", [$a['business_id']]);
        exec_sql("INSERT INTO business_payment_terms (business_id, due_days, status, proposed_by, reviewed_by, reviewed_at, effective_at) VALUES (?, ?, 'active', ?, ?, NOW(), NOW())",
            [$a['business_id'], $dueDays, $by, $by]);
        exec_sql('UPDATE business_profiles SET credit_limit = ? WHERE business_id = ?', [$creditLimit, $a['business_id']]);
        notify((int) $a['user_id'], 'Your business account is approved', "Welcome to the MKI partner network. Payment terms: {$dueDays} days after delivery.", 'b2b:index');
    } else {
        notify((int) $a['user_id'], 'Your business application was not approved', $reason, 'b2b:status');
    }
    audit("business.application_{$decision}", 'business_applications', $a['reference'], ['reason' => $reason, 'dueDays' => $dueDays]);
}

/** Super Admin sets (or clears, with null) a partner's credit limit. */
function set_credit_limit(int $businessId, ?float $limit): void
{
    if ($limit !== null && ($limit < 0 || $limit > 100000000)) {
        fail('Enter a credit limit between 0 and 100,000,000, or leave it blank for no limit.');
    }
    $old = scalar('SELECT credit_limit FROM business_profiles WHERE business_id = ? FOR UPDATE', [$businessId]);
    exec_sql('UPDATE business_profiles SET credit_limit = ?, updated_at = NOW() WHERE business_id = ?', [$limit, $businessId]);
    audit('business.credit_limit_changed', 'business_profiles', $businessId, ['from' => $old, 'to' => $limit]);
}

/** A partner's own account and application status (works while pending or rejected). */
function own_business_account(array $user): array
{
    $profile = one('SELECT * FROM business_profiles WHERE user_id = ?', [$user['id']]);
    $apps = $profile ? q("SELECT a.*, CONCAT('BPA-', DATE_FORMAT(a.submitted_at, '%Y'), '-', LPAD(a.application_id, 4, '0')) AS reference
                            FROM business_applications a WHERE a.business_id = ? ORDER BY a.application_no DESC", [$profile['business_id']]) : [];
    foreach ($apps as &$a) {
        $a['documents'] = q('SELECT document_type, original_filename FROM business_documents WHERE application_id = ?', [$a['application_id']]);
    }
    $term = $profile ? one("SELECT * FROM business_payment_terms WHERE business_id = ? AND status = 'active' ORDER BY effective_at DESC LIMIT 1", [$profile['business_id']]) : null;
    return ['status' => $user['status'], 'profile' => $profile, 'applications' => $apps, 'term' => $term];
}

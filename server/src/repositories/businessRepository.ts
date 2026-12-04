/** Business module: customer and business profiles, addresses, partner applications, documents, payment terms. */
import { q, one, pool, type Db } from "../data/db.js";

// ---------- Customer profiles & addresses (own records only) ----------
export function getCustomerProfile(userId: number, db: Db = pool) {
  return one(`SELECT * FROM customer_profiles WHERE user_id = $1`, [userId], db);
}
export function upsertCustomerProfile(db: Db, userId: number, fullName: string, phone: string | null) {
  return q(`INSERT INTO customer_profiles (user_id, full_name, phone) VALUES ($1,$2,$3)
            ON CONFLICT (user_id) DO UPDATE SET full_name=$2, phone=COALESCE($3, customer_profiles.phone), updated_at=now()`, [userId, fullName, phone], db);
}
export function listAddresses(userId: number) {
  return q(`SELECT * FROM customer_addresses WHERE user_id = $1 AND is_active ORDER BY address_id`, [userId]);
}
export function ownsAddress(addressId: number, userId: number, db: Db = pool) {
  return one(`SELECT 1 FROM customer_addresses WHERE address_id = $1 AND user_id = $2`, [addressId, userId], db);
}
export interface AddressInput { label?: string | null; recipientName: string; phone: string; addressText: string }
export function insertAddress(userId: number, a: AddressInput) {
  return one(`INSERT INTO customer_addresses (user_id, label, recipient_name, phone, address_text) VALUES ($1,$2,$3,$4,$5) RETURNING *`,
    [userId, a.label ?? null, a.recipientName, a.phone, a.addressText]);
}
export function updateAddress(id: number, userId: number, a: AddressInput) {
  return q(`UPDATE customer_addresses SET label=$3, recipient_name=$4, phone=$5, address_text=$6, updated_at=now() WHERE address_id=$1 AND user_id=$2`,
    [id, userId, a.label ?? null, a.recipientName, a.phone, a.addressText]);
}
export function deactivateAddress(id: number, userId: number) {
  return q(`UPDATE customer_addresses SET is_active=false, updated_at=now() WHERE address_id=$1 AND user_id=$2`, [id, userId]);
}

// ---------- Business profiles ----------
export function getBusinessProfile(userId: number, db: Db = pool) {
  return one(`SELECT * FROM business_profiles WHERE user_id = $1`, [userId], db);
}
export async function insertBusinessProfile(db: Db, userId: number, p: { businessName: string; contactName: string; phone: string; businessAddress: string }) {
  const r = await one<{ business_id: number }>(
    `INSERT INTO business_profiles (user_id, business_name, contact_name, phone, business_address) VALUES ($1,$2,$3,$4,$5) RETURNING business_id`,
    [userId, p.businessName, p.contactName, p.phone, p.businessAddress], db);
  return r!.business_id;
}
export function updateBusinessProfile(db: Db, businessId: number, p: { businessName: string; contactName: string; phone: string; businessAddress: string }) {
  return q(`UPDATE business_profiles SET business_name=$2, contact_name=$3, phone=$4, business_address=$5, updated_at=now() WHERE business_id=$1`,
    [businessId, p.businessName, p.contactName, p.phone, p.businessAddress], db);
}
export function updateBusinessContact(userId: number, contactName: string, phone: string, businessAddress: string) {
  return q(`UPDATE business_profiles SET contact_name=$2, phone=$3, business_address=$4, updated_at=now() WHERE user_id=$1`, [userId, contactName, phone, businessAddress]);
}

// ---------- Applications & documents ----------
const APPS = `
  SELECT a.*, 'BPA-' || to_char(a.submitted_at,'YYYY') || '-' || lpad(a.application_id::text,4,'0') AS reference,
         b.user_id, u.status AS account_status, rv.email AS reviewed_by_email,
         (SELECT COUNT(*)::int FROM business_documents d WHERE d.application_id = a.application_id) AS document_count
    FROM business_applications a JOIN business_profiles b ON b.business_id = a.business_id JOIN users u ON u.user_id = b.user_id
    LEFT JOIN users rv ON rv.user_id = a.reviewed_by`;

export function listApplications(status: string) {
  return status === "all" ? q(`${APPS} ORDER BY a.submitted_at DESC`) : q(`${APPS} WHERE a.status = $1 ORDER BY a.submitted_at DESC`, [status]);
}
export function getApplication(id: number, db: Db = pool) {
  return one(`${APPS} WHERE a.application_id = $1`, [id], db);
}
export function applicationDocuments(applicationId: number) {
  return q(`SELECT document_id, document_type, original_filename, mime_type, uploaded_at FROM business_documents WHERE application_id = $1`, [applicationId]);
}
export function previousApplications(businessId: number, excludeId: number) {
  return q(`SELECT application_id, application_no, status, review_reason, reviewed_at FROM business_applications WHERE business_id = $1 AND application_id <> $2 ORDER BY application_no`, [businessId, excludeId]);
}
export function ownApplications(businessId: number) {
  return q(`SELECT a.*, 'BPA-' || to_char(a.submitted_at,'YYYY') || '-' || lpad(a.application_id::text,4,'0') AS reference,
                   (SELECT json_agg(json_build_object('document_type', d.document_type, 'original_filename', d.original_filename))
                      FROM business_documents d WHERE d.application_id = a.application_id) AS documents
              FROM business_applications a WHERE a.business_id = $1 ORDER BY a.application_no DESC`, [businessId]);
}
export async function nextApplicationNo(db: Db, businessId: number) {
  const r = await one<{ n: number }>(`SELECT COALESCE(MAX(application_no),0)+1 AS n FROM business_applications WHERE business_id = $1`, [businessId], db);
  return r!.n;
}
export async function insertApplication(db: Db, businessId: number, no: number, a: { businessName: string; contactName: string; email: string; phone: string; businessAddress: string }) {
  const r = await one<{ application_id: number }>(
    `INSERT INTO business_applications (business_id, application_no, business_name, contact_name, contact_email, phone, business_address)
     VALUES ($1,$2,$3,$4,$5,$6,$7) RETURNING application_id`,
    [businessId, no, a.businessName, a.contactName, a.email, a.phone, a.businessAddress], db);
  return r!.application_id;
}
export function reviewApplication(db: Db, id: number, decision: string, reviewerId: number, reason: string) {
  return q(`UPDATE business_applications SET status=$2, reviewed_by=$3, reviewed_at=now(), review_reason=$4 WHERE application_id=$1`,
    [id, decision, reviewerId, reason], db);
}
export function insertDocument(db: Db, applicationId: number, type: string, key: string, filename: string, mime: string) {
  return q(`INSERT INTO business_documents (application_id, document_type, object_key, original_filename, mime_type) VALUES ($1,$2,$3,$4,$5)`,
    [applicationId, type, key, filename, mime], db);
}
export function getDocument(id: number) {
  return one(`SELECT * FROM business_documents WHERE document_id = $1`, [id]);
}

// ---------- Payment terms ----------
export function activeTerm(businessId: number | undefined) {
  return one(`SELECT * FROM business_payment_terms WHERE business_id = $1 AND status = 'active' ORDER BY effective_at DESC LIMIT 1`, [businessId]);
}
export function activeTermForUser(db: Db, userId: number) {
  return one<{ term_id: number; due_days: number }>(
    `SELECT t.term_id, t.due_days FROM business_payment_terms t JOIN business_profiles b ON b.business_id = t.business_id
      WHERE b.user_id = $1 AND t.status = 'active' ORDER BY t.effective_at DESC NULLS LAST LIMIT 1`, [userId], db);
}
export async function replaceActiveTerm(db: Db, businessId: number, dueDays: number, reviewerId: number) {
  await q(`UPDATE business_payment_terms SET status='superseded' WHERE business_id=$1 AND status='active'`, [businessId], db);
  await q(`INSERT INTO business_payment_terms (business_id, due_days, status, proposed_by, reviewed_by, reviewed_at, effective_at)
           VALUES ($1,$2,'active',$3,$3,now(),now())`, [businessId, dueDays, reviewerId], db);
}

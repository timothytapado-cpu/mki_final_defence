/** Finance module, gateway side: gateway_transactions and gateway_events (system-driven sync with e-wallet / e-bank providers). */
import { q, one, type Db } from "../data/db.js";

export async function insertTransaction(db: Db, t: { paymentId: number; provider: string; externalReference: string | null; idempotencyKey: string; status: string; at?: Date }) {
  const r = await one<{ gateway_transaction_id: number }>(
    `INSERT INTO gateway_transactions (payment_id, provider, external_reference, idempotency_key, provider_status, created_at, updated_at)
     VALUES ($1,$2,$3,$4,$5,COALESCE($6, now()),COALESCE($6, now()))
     ON CONFLICT (idempotency_key) DO UPDATE SET updated_at = gateway_transactions.updated_at RETURNING gateway_transaction_id`,
    [t.paymentId, t.provider, t.externalReference, t.idempotencyKey, t.status, t.at ?? null], db);
  return r!.gateway_transaction_id;
}

/** Match an incoming provider event to our transaction by provider reference or by our idempotency key (the TXN- number). */
export function findTransaction(db: Db, provider: string, reference: string) {
  return one(`SELECT gt.*, p.status AS payment_status, p.amount, p.payment_number FROM gateway_transactions gt JOIN payments p ON p.payment_id = gt.payment_id
               WHERE gt.provider = $1 AND (gt.external_reference = $2 OR gt.idempotency_key = $2) FOR UPDATE OF gt`, [provider, reference], db);
}

export function setTransactionStatus(db: Db, id: number, status: string, externalReference: string | null) {
  return q(`UPDATE gateway_transactions SET provider_status = $2, external_reference = COALESCE($3, external_reference), updated_at = now()
             WHERE gateway_transaction_id = $1`, [id, status, externalReference], db);
}

/** Insert an event once. Returns undefined when the provider re-sends an event we already stored (idempotent webhooks). */
export function insertEvent(db: Db, e: { transactionId: number | null; provider: string; externalEventId: string; type: string; status: string; error?: string | null; at?: Date }) {
  return one<{ gateway_event_id: number }>(
    `INSERT INTO gateway_events (gateway_transaction_id, provider, external_event_id, event_type, processing_status, error_note, received_at, processed_at)
     VALUES ($1,$2,$3,$4,$5::text,$6,COALESCE($7::timestamptz, now()), CASE WHEN $5::text = 'processed' THEN COALESCE($7::timestamptz, now()) END)
     ON CONFLICT (provider, external_event_id) DO NOTHING RETURNING gateway_event_id`,
    [e.transactionId, e.provider, e.externalEventId, e.type, e.status, e.error ?? null, e.at ?? null], db);
}

export function transactionForPayment(paymentId: number) {
  return one(`SELECT * FROM gateway_transactions WHERE payment_id = $1`, [paymentId]);
}
export function eventsForTransaction(id: number) {
  return q(`SELECT * FROM gateway_events WHERE gateway_transaction_id = $1 ORDER BY received_at`, [id]);
}

export function syncOverview() {
  return Promise.all([
    one(`SELECT COUNT(*)::int AS transactions,
                COUNT(*) FILTER (WHERE gt.provider_status = 'succeeded' AND p.status = 'pending')::int AS confirmed_awaiting_finance,
                COUNT(*) FILTER (WHERE gt.provider_status = 'pending')::int AS awaiting_provider,
                COUNT(*) FILTER (WHERE gt.provider_status = 'failed')::int AS failed,
                (SELECT COUNT(*)::int FROM gateway_events WHERE processing_status <> 'processed') AS unmatched_events
           FROM gateway_transactions gt JOIN payments p ON p.payment_id = gt.payment_id`),
    q(`SELECT gt.*, p.payment_id, p.payment_number, p.amount, p.status AS payment_status, o.order_number, o.channel
         FROM gateway_transactions gt JOIN payments p ON p.payment_id = gt.payment_id JOIN sales_orders o ON o.order_id = p.order_id
        ORDER BY (gt.provider_status = 'succeeded' AND p.status = 'pending') DESC, gt.updated_at DESC LIMIT 25`),
    q(`SELECT e.*, gt.idempotency_key AS payment_number FROM gateway_events e LEFT JOIN gateway_transactions gt ON gt.gateway_transaction_id = e.gateway_transaction_id
        ORDER BY e.received_at DESC LIMIT 12`),
  ]).then(([kpis, transactions, events]) => ({ kpis, transactions, events }));
}

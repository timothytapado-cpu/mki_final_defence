/**
 * Payment gateway sync. E-wallet and e-bank payments get a gateway_transactions row at checkout.
 * Providers report results through a signed webhook, stored once each in gateway_events.
 * A provider confirmation never verifies a payment by itself: Finance still verifies it
 * (Final Role Separation Rules), with the provider's status shown beside the payment.
 */
import crypto from "node:crypto";
import { tx, type Db } from "../data/db.js";
import * as gateway from "../repositories/gatewayRepository.js";
import { audit } from "./auditService.js";
import { HttpError, bad } from "../lib/http.js";

/** Which provider handles each prepaid payment method. */
export const PROVIDER_FOR_METHOD: Record<string, string> = { GCASH: "gcash", MAYA: "maya", BANK_TRANSFER: "instapay" };
export const PROVIDERS = Object.values(PROVIDER_FOR_METHOD);

const SECRET = process.env.GATEWAY_WEBHOOK_SECRET ?? "dev-only-gateway-secret";
if (process.env.NODE_ENV === "production" && !process.env.GATEWAY_WEBHOOK_SECRET) {
  console.warn("GATEWAY_WEBHOOK_SECRET is not set: gateway webhooks use the development secret");
}

export async function openGatewayTransaction(c: Db, p: { paymentId: number; methodCode: string; paymentNumber: string; reference: string | null; at?: Date }) {
  const provider = PROVIDER_FOR_METHOD[p.methodCode];
  if (!provider) return null;
  return gateway.insertTransaction(c, { paymentId: p.paymentId, provider, externalReference: p.reference, idempotencyKey: p.paymentNumber, status: "pending", at: p.at });
}

export function sign(rawBody: string | Buffer) {
  return crypto.createHmac("sha256", SECRET).update(rawBody).digest("hex");
}

function verifySignature(rawBody: Buffer, signature: string | undefined) {
  if (!signature) return false;
  const expected = Buffer.from(sign(rawBody), "hex");
  const given = Buffer.from(signature.replace(/^sha256=/, ""), "hex");
  return given.length === expected.length && crypto.timingSafeEqual(given, expected);
}

export interface GatewayEvent {
  id: string;
  type: "payment.succeeded" | "payment.failed" | "payment.pending";
  data: { reference: string; amount?: number; provider_reference?: string };
}
const STATUS_FOR_EVENT: Record<string, string> = { "payment.succeeded": "succeeded", "payment.failed": "failed", "payment.pending": "pending" };

export async function handleWebhook(provider: string, rawBody: Buffer | undefined, signature: string | undefined, event: GatewayEvent) {
  if (!PROVIDERS.includes(provider)) throw new HttpError(404, "Unknown provider");
  if (!rawBody || !verifySignature(rawBody, signature)) {
    await audit(null, "gateway.signature_rejected", { name: "gateway_events", key: `${provider}:${event?.id ?? "?"}` }, null, "denied");
    throw new HttpError(401, "Invalid signature");
  }
  if (!event?.id || !STATUS_FOR_EVENT[event.type] || !event.data?.reference) throw bad("Malformed event");

  return tx(async (c) => {
    const t = await gateway.findTransaction(c, provider, event.data.reference);
    if (!t) {
      const stored = await gateway.insertEvent(c, { transactionId: null, provider, externalEventId: event.id, type: event.type, status: "unmatched", error: `No transaction for reference ${event.data.reference}` });
      return { received: true, duplicate: !stored, matched: false };
    }
    let status = STATUS_FOR_EVENT[event.type];
    let error: string | null = null;
    if (status === "succeeded" && event.data.amount != null && Math.abs(Number(event.data.amount) - t.amount) > 0.009) {
      status = "amount_mismatch";
      error = `Provider reported ₱${Number(event.data.amount).toFixed(2)}; payment is ₱${t.amount.toFixed(2)}`;
    }
    const stored = await gateway.insertEvent(c, { transactionId: t.gateway_transaction_id, provider, externalEventId: event.id, type: event.type, status: error ? "failed" : "processed", error });
    if (!stored) return { received: true, duplicate: true, matched: true };
    await gateway.setTransactionStatus(c, t.gateway_transaction_id, status, event.data.provider_reference ?? null);
    await audit(null, "gateway.event_processed", { name: "gateway_transactions", key: t.payment_number }, { provider, event: event.type, status }, error ? "failure" : "success", c);
    return { received: true, duplicate: false, matched: true, status };
  });
}

export async function gatewayForPayment(paymentId: number) {
  const transaction = await gateway.transactionForPayment(paymentId);
  return { transaction: transaction ?? null, events: transaction ? await gateway.eventsForTransaction(transaction.gateway_transaction_id) : [] };
}

export const syncOverview = gateway.syncOverview;

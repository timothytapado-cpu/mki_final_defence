import { useState } from "react";
import { useNavigate, useParams } from "react-router-dom";
import { Badge, Button, ButtonLink, Card, ChannelBadge, DL, FilterBar, Grid, Input, Loading, Metric, Modal, Notice, OrderBadge, PageHeader, PaymentBadge, Select, Table, Textarea, useAction } from "../../components/ui";
import { BarCompare, HBar } from "../../components/charts";
import { api, qs } from "../../lib/api";
import { useApi } from "../../lib/useApi";
import { useAuth } from "../../lib/auth";
import { PAYMENT_STATUS, date, dateTime, money, num, shortDateTime } from "../../lib/format";

const CRUMB = ["Finance", "Collections & financial records"];

const payCols = [
  { key: "n", label: "Transaction", render: (r: any) => <span className="font-medium">{r.payment_number}</span> },
  { key: "o", label: "Order reference", render: (r: any) => r.order_number },
  { key: "m", label: "Method", render: (r: any) => r.method_name },
  { key: "a", label: "Amount", render: (r: any) => money(r.amount) },
  { key: "d", label: "Recorded", render: (r: any) => shortDateTime(r.created_at) },
  { key: "s", label: "Status", render: (r: any) => <PaymentBadge status={r.status} /> },
];

export function Dashboard() {
  const { data, loading } = useApi<any>("/finance/dashboard");
  const navigate = useNavigate();
  if (loading || !data) return <Loading />;
  const k = data.kpis;
  return (
    <>
      <PageHeader crumbs={CRUMB} title="Finance Dashboard" subtitle="Payment verification authority  •  Order information is read-only  •  No fulfillment or inventory controls" />
      <Grid className="mb-6">
        <Metric label="Pending verification" value={k.pending_verification} note="E-wallet and e-bank references" tone={k.pending_verification ? "brand" : "ok"} to="/finance/verification" />
        <Metric label="Verified this month" value={money(k.verified_month)} note={`${money(k.verified_today)} today`} />
        <Metric label="Outstanding" value={money(k.outstanding)} note={`${k.overdue_b2b} overdue B2B balance(s)`} tone={k.overdue_b2b ? "brand" : "muted"} to="/finance/outstanding" />
        <Metric label="COD to reconcile" value={k.cod_to_reconcile} note="Delivered, cash not yet recorded" tone="muted" to="/finance/cod" />
      </Grid>
      <Card title="Verified collections" className="mb-6">
        <p className="text-[12px] text-muted mb-3">Last 6 months, by verification date  •  Red: B2C  /  Charcoal: B2B</p>
        <BarCompare data={data.collections.map((m: any) => ({ label: m.label, B2C: m.b2c, B2B: m.b2b }))} />
      </Card>
      <div className="grid lg:grid-cols-[1fr_360px] gap-6 items-start">
        <Card title="Payment verification queue">
          <Table rowKey={(r: any) => r.payment_id} rows={data.queue} onRow={(r: any) => navigate(`/finance/payments/${r.payment_id}`)} cols={payCols} empty="Nothing waiting for verification." />
          <ButtonLink to="/finance/verification" className="mt-4">View payment queue</ButtonLink>
        </Card>
        <Card title="Collected this month by method">
          {data.byMethod.length ? <>
            <HBar data={data.byMethod.map((m: any) => ({ label: m.name, value: Number(m.amount) }))} />
            <ul className="space-y-2 mt-4">{data.byMethod.map((m: any) => (
              <li key={m.name} className="flex justify-between text-[13px]"><span>{m.name} <span className="text-muted">({m.n})</span></span><span className="font-medium">{money(m.amount)}</span></li>
            ))}</ul>
          </> : <p className="text-muted">No verified payments yet this month.</p>}
        </Card>
      </div>
      <p className="text-[12px] text-muted mt-6">B2B payments are due after delivery: cash or cheque. Retail supports e-wallet, e-bank and COD.</p>
    </>
  );
}

const MODES: Record<string, { title: string; params: Record<string, any> }> = {
  queue: { title: "Payment Verification Queue", params: { queue: true } },
  B2C: { title: "B2C Payment Listing", params: { channel: "B2C" } },
  B2B: { title: "B2B Payment Listing", params: { channel: "B2B" } },
  history: { title: "Payment History", params: { status: "verified" } },
};

export function PaymentList({ mode }: { mode: keyof typeof MODES }) {
  const m = MODES[mode];
  const [f, setF] = useState({ search: "", method: "all", status: m.params.status ?? "all" });
  const [applied, setApplied] = useState(f);
  const { data, loading } = useApi<any[]>(`/finance/payments${qs({ ...m.params, ...applied })}`);
  const methods = mode === "B2B" ? ["BANK_TRANSFER", "CASH_AFTER_DELIVERY", "CHEQUE_AFTER_DELIVERY"] : mode === "B2C" ? ["GCASH", "MAYA", "BANK_TRANSFER", "COD"] : ["GCASH", "MAYA", "BANK_TRANSFER", "COD", "CASH_AFTER_DELIVERY", "CHEQUE_AFTER_DELIVERY"];
  const navigate = useNavigate();
  return (
    <>
      <PageHeader crumbs={CRUMB} title={m.title} subtitle="Payment verification authority  •  Order information is read-only" />
      <FilterBar onApply={() => setApplied(f)}>
        <Input label="Search transaction" placeholder="Reference, order or customer" value={f.search} onChange={(e) => setF({ ...f, search: e.target.value })} />
        <Select label="Method" value={f.method} onChange={(e) => setF({ ...f, method: e.target.value })}><option value="all">All methods</option>{methods.map((x) => <option key={x} value={x}>{x.replace(/_/g, " ").toLowerCase()}</option>)}</Select>
        {mode !== "queue" && <Select label="Status" value={f.status} onChange={(e) => setF({ ...f, status: e.target.value })}><option value="all">All statuses</option>{Object.entries(PAYMENT_STATUS).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select>}
      </FilterBar>
      <Card title={mode === "queue" ? "Waiting for Finance" : `${data?.length ?? ""} payment(s)`}>
        {loading && !data ? <Loading /> : <Table rowKey={(r: any) => r.payment_id} rows={data ?? []} onRow={(r: any) => navigate(`/finance/payments/${r.payment_id}`)} empty="No payments match these filters." cols={[
          ...payCols.slice(0, 2), { key: "c", label: "Channel", render: (r: any) => r.channel }, ...payCols.slice(2),
        ]} />}
      </Card>
      {mode === "queue" && <p className="text-[12px] text-muted mt-4">The queue lists e-wallet and e-bank references to check, plus delivered COD and post-delivery payments to record.</p>}
    </>
  );
}

/** Payment Details + Payment Proof Preview + Verify / Reject / Void modals. */
export function PaymentDetail() {
  const { id } = useParams();
  const { can } = useAuth();
  const { data, loading, reload } = useApi<any>(`/finance/payments/${id}`);
  const [modal, setModal] = useState<"verify" | "reject" | "void" | "proof" | null>(null);
  const [amount, setAmount] = useState("");
  const [ref, setRef] = useState("");
  const [reason, setReason] = useState("");
  const { busy, run } = useAction();
  if (loading || !data) return <Loading />;
  const p = data.payment;
  const collectOnDelivery = ["COD", "CASH_AFTER_DELIVERY", "CHEQUE_AFTER_DELIVERY"].includes(p.method_code);
  const deliveredOk = ["delivered", "completed"].includes(p.order_status);
  const canVerify = can("payments.verify") && ["pending", "awaiting"].includes(p.status) && p.order_status !== "cancelled" && (!collectOnDelivery || deliveredOk);
  const open = (m: typeof modal) => { setAmount(String(p.amount)); setRef(p.external_reference ?? ""); setReason(""); setModal(m); };
  const act = async (url: string, body: any, ok: string) => { if (await run(() => api.post(url, body), ok)) { setModal(null); reload(); } };
  return (
    <>
      <PageHeader crumbs={[...CRUMB, "Payment details"]} title={p.payment_number} subtitle={<span className="flex gap-2 items-center flex-wrap"><ChannelBadge channel={p.channel} /> <PaymentBadge status={p.status} /> for {p.order_number}</span>}
        actions={<>
          {p.has_proof && <Button onClick={() => setModal("proof")}>View payment proof</Button>}
          {canVerify && p.status === "pending" && <Button variant="danger" onClick={() => open("reject")}>Reject</Button>}
          {canVerify && <Button variant="primary" onClick={() => open("verify")}>{collectOnDelivery ? "Record collection" : "Verify payment"}</Button>}
          {can("payments.void") && p.status === "verified" && <Button variant="danger" onClick={() => open("void")}>Void / reverse</Button>}
        </>} />
      {collectOnDelivery && !deliveredOk && ["awaiting"].includes(p.status) && <div className="mb-6"><Notice>This payment is collected on or after delivery. It can be recorded once Purchasing marks the order delivered.</Notice></div>}
      <div className="grid lg:grid-cols-[1fr_340px] gap-6 items-start">
        <div className="space-y-6">
          <Card title="Payment">
            <DL items={[["Amount due", money(p.amount)], ["Method", p.method_name], ["Customer reference", p.external_reference], ["Recorded", dateTime(p.created_at)],
              ["Confirmed", dateTime(p.confirmed_at)], ["Official receipt", p.receipt_number ? `${p.receipt_number}${p.receipt_status === "voided" ? " (voided)" : ""}` : "—"],
              ...(p.channel === "B2B" ? [["Payment due", p.credit_due_on ? date(p.credit_due_on) : "On delivery"] as [string, string]] : [])]} />
          </Card>
          <Card title="Order (read-only)">
            <DL items={[["Order", p.order_number], ["Customer", p.billing_name], ["Order status", <OrderBadge status={p.order_status} />], ["Order total", money(p.order_total)]]} />
            <div className="mt-4"><Table rowKey={(r: any) => r.sku_snapshot} rows={data.items} cols={[
              { key: "n", label: "Item", render: (r: any) => r.item_name_snapshot }, { key: "q", label: "Qty", render: (r: any) => `${num(r.quantity)} × ${r.unit_snapshot}` },
              { key: "p", label: "Line total", render: (r: any) => money(r.quantity * (r.unit_price - r.unit_discount)) }]} /></div>
          </Card>
          {data.gateway?.transaction && <Card title="Payment gateway">
            <DL items={[["Provider", GATEWAY_PROVIDER[data.gateway.transaction.provider] ?? data.gateway.transaction.provider],
              ["Provider status", <GatewayBadge status={data.gateway.transaction.provider_status} />],
              ["Our reference", data.gateway.transaction.idempotency_key], ["Provider reference", data.gateway.transaction.external_reference ?? "—"],
              ["Last update", dateTime(data.gateway.transaction.updated_at)]]} />
            {data.gateway.transaction.provider_status === "succeeded" && p.status === "pending" && <div className="mt-4"><Notice>The provider confirmed this payment. Check the amount and reference, then verify it to issue the receipt.</Notice></div>}
            {data.gateway.events.length > 0 && <div className="mt-4"><Table rowKey={(e: any) => e.gateway_event_id} rows={data.gateway.events} cols={[
              { key: "t", label: "Event", render: (e: any) => e.event_type }, { key: "r", label: "Received", render: (e: any) => shortDateTime(e.received_at) },
              { key: "s", label: "Processing", render: (e: any) => <Badge tone={e.processing_status === "processed" ? "green" : "red"}>{e.processing_status}</Badge> },
              { key: "e", label: "Note", render: (e: any) => e.error_note ?? "—" }]} /></div>}
          </Card>}
          {data.refunds.length > 0 && <Card title="Refunds">
            <Table rowKey={(r: any) => r.refund_id} rows={data.refunds} cols={[
              { key: "a", label: "Amount", render: (r: any) => money(r.amount) }, { key: "r", label: "Reason", render: (r: any) => r.reason },
              { key: "s", label: "Status", render: (r: any) => <Badge tone={r.status === "completed" ? "green" : "amber"}>{r.status}</Badge> },
              { key: "x", label: "", render: (r: any) => r.status === "pending" && can("payments.void") && <Button onClick={() => act(`/finance/refunds/${r.refund_id}/complete`, {}, "Refund marked as completed")}>Mark refunded</Button> }]} />
          </Card>}
        </div>
        <Card title="Status history">
          <ol className="space-y-3 text-[13px]">{data.history.map((h: any) => (
            <li key={h.history_id}><p className="font-medium">{PAYMENT_STATUS[h.to_status]}</p><p className="text-[12px] text-muted">{dateTime(h.created_at)}{h.changed_by_role ? ` • ${h.changed_by_role}` : ""}</p>{h.reason && <p className="text-[12px]">{h.reason}</p>}</li>
          ))}</ol>
        </Card>
      </div>

      <Modal open={modal === "proof"} onClose={() => setModal(null)} title="Payment proof preview" wide>
        <img src={`/api/finance/payments/${p.payment_id}/proof`} alt="Payment proof uploaded by customer" className="max-h-[70vh] mx-auto rounded-lg border border-line" />
        <p className="text-[12px] text-muted mt-3">Compare the amount and reference ({p.external_reference}) with your GCash / Maya / bank records before verifying.</p>
      </Modal>
      <Modal open={modal === "verify"} onClose={() => setModal(null)} title={collectOnDelivery ? "Record collection" : "Verify payment"}
        footer={<><Button onClick={() => setModal(null)}>Cancel</Button><Button variant="primary" loading={busy} onClick={() => act(`/finance/payments/${p.payment_id}/verify`, { amountReceived: Number(amount), reference: ref || undefined, note: reason || undefined }, "Payment verified and receipt issued")}>Confirm verification</Button></>}>
        <p className="text-muted mb-4">Confirm you received {money(p.amount)} for {p.order_number}. An official receipt is issued and the customer is notified.</p>
        <div className="grid sm:grid-cols-2 gap-4">
          <Input label="Amount received" value={amount} onChange={(e) => setAmount(e.target.value)} />
          <Input label={p.method_code === "CHEQUE_AFTER_DELIVERY" ? "Cheque number" : "Reference"} value={ref} onChange={(e) => setRef(e.target.value)} />
          <Textarea className="sm:col-span-2" label="Note (optional)" value={reason} onChange={(e) => setReason(e.target.value)} />
        </div>
      </Modal>
      <Modal open={modal === "reject"} onClose={() => setModal(null)} title="Reject payment"
        footer={<><Button onClick={() => setModal(null)}>Cancel</Button><Button variant="primary" loading={busy} disabled={reason.trim().length < 5} onClick={() => act(`/finance/payments/${p.payment_id}/reject`, { reason }, "Payment rejected")}>Reject payment</Button></>}>
        <p className="text-muted mb-4">Use this when the reference can't be matched. The customer sees your reason.</p>
        <Textarea label="Reason" value={reason} onChange={(e) => setReason(e.target.value)} placeholder="Reference number not found in GCash records" />
      </Modal>
      <Modal open={modal === "void"} onClose={() => setModal(null)} title="Void / reverse transaction"
        footer={<><Button onClick={() => setModal(null)}>Cancel</Button><Button variant="primary" loading={busy} disabled={reason.trim().length < 10} onClick={() => act(`/finance/payments/${p.payment_id}/void`, { reason }, "Payment voided")}>Void payment</Button></>}>
        <Notice tone="amber">Voiding cancels receipt {p.receipt_number}, reopens the balance for collection and is permanently recorded in the audit trail with your reason.</Notice>
        <Textarea className="mt-4" label="Reason (at least 10 characters)" value={reason} onChange={(e) => setReason(e.target.value)} />
      </Modal>
    </>
  );
}

const GATEWAY_PROVIDER: Record<string, string> = { gcash: "GCash", maya: "Maya", instapay: "InstaPay (bank transfer)" };
const GATEWAY_STATUS: Record<string, [string, "green" | "amber" | "red" | "slate"]> = {
  succeeded: ["Confirmed by provider", "green"], pending: ["Waiting for provider", "amber"], failed: ["Failed at provider", "red"], amount_mismatch: ["Amount mismatch", "red"],
};
const GatewayBadge = ({ status }: { status?: string | null }) => {
  if (!status) return <span className="text-muted">—</span>;
  const [label, tone] = GATEWAY_STATUS[status] ?? [status, "slate"];
  return <Badge tone={tone}>{label}</Badge>;
};

/** Gateway sync: provider confirmations for e-wallet and e-bank payments, and the payment methods Finance manages. */
export function GatewaySync() {
  const { data, loading } = useApi<any>("/finance/gateway");
  const methods = useApi<any[]>("/finance/payment-methods");
  const { can } = useAuth();
  const navigate = useNavigate();
  const { busy, run } = useAction();
  if (loading || !data) return <Loading />;
  const toggle = async (m: any) => { if (await run(() => api.put(`/finance/payment-methods/${m.method_id}`, { name: m.name, isActive: !m.is_active }), `${m.name} ${m.is_active ? "turned off" : "turned on"}`)) methods.reload(); };
  return (
    <>
      <PageHeader crumbs={CRUMB} title="Gateway Sync" subtitle="Provider confirmations for GCash, Maya and bank transfers. A confirmation never verifies a payment by itself: Finance still verifies it." />
      <Grid cols={4} className="mb-6">
        <Metric label="Confirmed, awaiting Finance" value={data.kpis.confirmed_awaiting_finance} tone={data.kpis.confirmed_awaiting_finance ? "brand" : "ok"} note="Ready to verify" />
        <Metric label="Waiting for provider" value={data.kpis.awaiting_provider} tone="muted" />
        <Metric label="Failed or mismatched" value={data.kpis.failed} tone={data.kpis.failed ? "brand" : "ok"} />
        <Metric label="Unmatched events" value={data.kpis.unmatched_events} tone={data.kpis.unmatched_events ? "brand" : "ok"} note="No payment found for the reference" />
      </Grid>
      <Card title="Gateway transactions" className="mb-6">
        <Table rowKey={(r: any) => r.gateway_transaction_id} rows={data.transactions} onRow={(r: any) => navigate(`/finance/payments/${r.payment_id}`)} cols={[
          { key: "n", label: "Transaction", render: (r: any) => <span className="font-medium">{r.payment_number}</span> }, { key: "o", label: "Order", render: (r: any) => r.order_number },
          { key: "p", label: "Provider", render: (r: any) => GATEWAY_PROVIDER[r.provider] ?? r.provider }, { key: "a", label: "Amount", render: (r: any) => money(r.amount) },
          { key: "g", label: "Provider status", render: (r: any) => <GatewayBadge status={r.provider_status} /> }, { key: "s", label: "Finance status", render: (r: any) => <PaymentBadge status={r.payment_status} /> },
          { key: "u", label: "Updated", render: (r: any) => shortDateTime(r.updated_at) }]} />
      </Card>
      <div className="grid lg:grid-cols-2 gap-6 items-start">
        <Card title="Latest provider events">
          <Table rowKey={(e: any) => e.gateway_event_id} rows={data.events} cols={[
            { key: "p", label: "Provider", render: (e: any) => GATEWAY_PROVIDER[e.provider] ?? e.provider }, { key: "t", label: "Event", render: (e: any) => e.event_type },
            { key: "x", label: "Payment", render: (e: any) => e.payment_number ?? "—" },
            { key: "s", label: "Processing", render: (e: any) => <Badge tone={e.processing_status === "processed" ? "green" : "red"}>{e.processing_status}</Badge> },
            { key: "r", label: "Received", render: (e: any) => shortDateTime(e.received_at) }]} empty="No provider events yet." />
        </Card>
        <Card title="Payment methods">
          <p className="text-[13px] text-muted mb-4">Turning a method off hides it at checkout. Existing payments keep their method.</p>
          <Table rowKey={(m: any) => m.method_id} rows={methods.data ?? []} cols={[
            { key: "n", label: "Method", render: (m: any) => <span className="font-medium">{m.name}</span> },
            { key: "c", label: "Channel", render: (m: any) => m.channel === "BOTH" ? "B2C and B2B" : m.channel },
            { key: "u", label: "Payments", render: (m: any) => num(m.payment_count) },
            { key: "s", label: "Status", render: (m: any) => <Badge tone={m.is_active ? "green" : "slate"}>{m.is_active ? "Active" : "Off"}</Badge> },
            { key: "x", label: "", render: (m: any) => can("payments.verify") && <Button loading={busy} onClick={() => toggle(m)}>{m.is_active ? "Turn off" : "Turn on"}</Button> }]} />
        </Card>
      </div>
    </>
  );
}

export function Cod() {
  const { data, loading } = useApi<any[]>("/finance/cod");
  const navigate = useNavigate();
  return (
    <>
      <PageHeader crumbs={CRUMB} title="COD Collection Records" subtitle="Retail cash on delivery and B2B cash / cheque after delivery. Delivered orders waiting for collection are listed first." />
      <Card>{loading && !data ? <Loading /> : <Table rowKey={(r: any) => r.payment_id} rows={data ?? []} onRow={(r: any) => navigate(`/finance/payments/${r.payment_id}`)} cols={[
        payCols[0], payCols[1], { key: "c", label: "Channel", render: (r: any) => r.channel }, payCols[2], payCols[3],
        { key: "os", label: "Delivery", render: (r: any) => <OrderBadge status={r.order_status} /> }, payCols[5],
      ]} />}</Card>
    </>
  );
}

export function Outstanding() {
  const { data, loading } = useApi<any>("/finance/outstanding");
  const navigate = useNavigate();
  if (loading || !data) return <Loading />;
  const total = data.rows.reduce((s: number, r: any) => s + Number(r.amount), 0);
  return (
    <>
      <PageHeader crumbs={CRUMB} title="Outstanding Balances" subtitle="Unpaid and pending payments across both channels." />
      <Grid cols={3} className="mb-6">
        <Metric label="Total outstanding" value={money(total)} tone="muted" note={`${data.rows.length} payment(s)`} />
        <Metric label="B2B overdue" value={data.rows.filter((r: any) => r.credit_due_on && new Date(r.credit_due_on) < new Date()).length} tone="brand" note="Past payment terms" />
        <Metric label="Accounts with balances" value={data.byPartner.length} tone="muted" />
      </Grid>
      <Card title="By account" className="mb-6">
        <Table rowKey={(r: any) => r.billing_name + r.channel} rows={data.byPartner} cols={[
          { key: "n", label: "Account", render: (r: any) => <span className="font-medium">{r.billing_name}</span> }, { key: "c", label: "Channel", render: (r: any) => r.channel },
          { key: "o", label: "Open payments", render: (r: any) => r.orders }, { key: "b", label: "Balance", render: (r: any) => money(r.balance) },
          { key: "x", label: "Overdue", render: (r: any) => r.overdue ? <Badge tone="red">{r.overdue} overdue</Badge> : <Badge tone="green">Current</Badge> }]} />
      </Card>
      <Card title="Payments">
        <Table rowKey={(r: any) => r.payment_id} rows={data.rows} onRow={(r: any) => navigate(`/finance/payments/${r.payment_id}`)} cols={[
          payCols[0], payCols[1], { key: "b", label: "Account", render: (r: any) => r.billing_name }, payCols[3],
          { key: "d", label: "Due", render: (r: any) => <span className={r.credit_due_on && new Date(r.credit_due_on) < new Date() ? "text-brand font-medium" : ""}>{r.credit_due_on ? date(r.credit_due_on) : "On delivery"}</span> }, payCols[5]]} />
      </Card>
    </>
  );
}

export function Reversals() {
  const { data, loading } = useApi<any>("/finance/reversals");
  const navigate = useNavigate();
  if (loading || !data) return <Loading />;
  return (
    <>
      <PageHeader crumbs={CRUMB} title="Reversal History" subtitle="Voided verified payments and refunds. Every reversal keeps its reason in the audit trail." />
      <Card title="Voided payments" className="mb-6"><Table rowKey={(r: any) => r.payment_id} rows={data.voided} onRow={(r: any) => navigate(`/finance/payments/${r.payment_id}`)} cols={payCols} empty="No verified payments have been voided." /></Card>
      <Card title="Refunds"><Table rowKey={(r: any) => r.refund_id} rows={data.refunds} cols={[
        { key: "p", label: "Payment", render: (r: any) => r.payment_number }, { key: "o", label: "Order", render: (r: any) => r.order_number },
        { key: "a", label: "Amount", render: (r: any) => money(r.amount) }, { key: "r", label: "Reason", render: (r: any) => r.reason },
        { key: "s", label: "Status", render: (r: any) => <Badge tone={r.status === "completed" ? "green" : "amber"}>{r.status}</Badge> }, { key: "d", label: "Opened", render: (r: any) => date(r.created_at) }]} empty="No refunds." /></Card>
    </>
  );
}

/** Financial Reports + Printable Financial Report. */
export function Reports({ printable }: { printable?: boolean }) {
  const y = new Date().getFullYear();
  const [f, setF] = useState({ from: `${y}-01-01`, to: new Date().toISOString().slice(0, 10) });
  const [applied, setApplied] = useState(f);
  const { data, loading } = useApi<any>(`/finance/reports${qs(applied)}`);
  const navigate = useNavigate();
  return (
    <>
      <PageHeader crumbs={CRUMB} title={printable ? "Printable Financial Report" : "Financial Reports"} subtitle={`Collections from ${date(applied.from)} to ${date(applied.to)}`}
        actions={printable ? <><Button onClick={() => navigate("/finance/reports")}>Back</Button><Button variant="primary" onClick={() => window.print()}>Print / Save as PDF</Button></> : <ButtonLink variant="primary" to="/finance/reports/print">Printable report</ButtonLink>} />
      {!printable && <FilterBar onApply={() => setApplied(f)}>
        <Input label="From" type="date" value={f.from} onChange={(e) => setF({ ...f, from: e.target.value })} />
        <Input label="To" type="date" value={f.to} onChange={(e) => setF({ ...f, to: e.target.value })} />
      </FilterBar>}
      {loading || !data ? <Loading /> : (
        <div className="space-y-6 print-area">
          {printable && <div><p className="text-[18px] font-bold">Metro Kitchen Innovations Inc. — Collections Report</p><p className="text-muted text-[12px]">Generated {dateTime(new Date().toISOString())} by Finance</p></div>}
          <Grid>
            <Metric label="Collected (verified)" value={money(data.summary.collected)} note={`${data.summary.verified_count} payments`} />
            <Metric label="Uncollected" value={money(data.summary.uncollected)} tone="muted" />
            <Metric label="Voided" value={money(data.summary.voided)} tone="muted" />
            <Metric label="Rejected references" value={data.summary.rejected_count} tone="muted" />
          </Grid>
          <Card title="Monthly collections by channel"><BarCompare data={data.monthly.map((m: any) => ({ label: m.month, B2C: m.b2c ?? 0, B2B: m.b2b ?? 0 }))} /></Card>
          <Grid cols={2}>
            <Card title="By channel"><Table rowKey={(r: any) => r.channel} rows={data.byChannel} cols={[{ key: "c", label: "Channel", render: (r: any) => r.channel }, { key: "n", label: "Payments", render: (r: any) => r.n }, { key: "a", label: "Collected", render: (r: any) => money(r.collected) }]} /></Card>
            <Card title="By method"><Table rowKey={(r: any) => r.name} rows={data.byMethod} cols={[{ key: "c", label: "Method", render: (r: any) => r.name }, { key: "n", label: "Payments", render: (r: any) => r.n }, { key: "a", label: "Collected", render: (r: any) => money(r.collected) }]} /></Card>
          </Grid>
        </div>
      )}
    </>
  );
}

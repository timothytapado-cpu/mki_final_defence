import { useState } from "react";
import { useNavigate, useParams } from "react-router-dom";
import { Button, ButtonLink, Card, DL, Empty, FilterBar, Input, Loading, Metric, Grid, Modal, Notice, OrderBadge, PageHeader, PaymentBadge, Table, Textarea, cx, useAction } from "../../components/ui";
import { api, qs } from "../../lib/api";
import { useApi } from "../../lib/useApi";
import { date, dateTime, money, num } from "../../lib/format";
import { STEPS, STEP_LABEL, Totals, useChannel } from "./common";

/** My Orders / Order History (B2C) and Purchase Order Listing / Order History (B2B). */
export function OrderList({ scope }: { scope: "active" | "history" | "all" }) {
  const { ch, base, crumb } = useChannel();
  const [search, setSearch] = useState("");
  const [applied, setApplied] = useState("");
  const { data, loading } = useApi<any[]>(`/shop/orders${qs({ scope, search: applied })}`);
  const navigate = useNavigate();
  const title = scope === "history" ? "Order History" : ch === "B2B" ? "Purchase Orders" : "My Orders";
  return (
    <>
      <PageHeader crumbs={[...crumb, title]} title={title}
        subtitle={scope === "history" ? "Completed (paid) and cancelled orders." : "Orders that are still being processed, delivered or paid."} />
      <FilterBar onApply={() => setApplied(search)}>
        <Input label="Search" placeholder={ch === "B2B" ? "PO number" : "Order number"} value={search} onChange={(e) => setSearch(e.target.value)} />
      </FilterBar>
      <Card title={title}>
        {loading && !data ? <Loading /> : (
          <Table rowKey={(r: any) => r.order_id} rows={data ?? []} onRow={(r: any) => navigate(`${base}/orders/${r.order_id}`)}
            empty={<>No orders here yet. <ButtonLink to={`${base}/catalog`} className="ml-2">Start shopping</ButtonLink></>}
            cols={[
              { key: "n", label: ch === "B2B" ? "PO number" : "Order", render: (r: any) => <span className="font-medium">{r.order_number}</span> },
              { key: "d", label: "Placed", render: (r: any) => date(r.submitted_at) },
              { key: "i", label: "Items", render: (r: any) => <span className="line-clamp-1 max-w-56 inline-block align-middle">{r.item_names}</span> },
              { key: "t", label: "Total", render: (r: any) => money(r.total) },
              { key: "s", label: "Order status", render: (r: any) => <OrderBadge status={r.status} /> },
              { key: "p", label: "Payment", render: (r: any) => <PaymentBadge status={r.payment_status} /> },
            ]} />
        )}
      </Card>
    </>
  );
}

function Timeline({ order }: { order: any }) {
  const reached = new Map<string, string>(order.history.map((h: any) => [h.to_status, h.created_at]));
  if (order.status === "cancelled") {
    return <Notice tone="amber">This order was cancelled{reached.get("cancelled") ? ` on ${dateTime(reached.get("cancelled"))}` : ""}. Any reserved stock was returned to inventory.</Notice>;
  }
  return (
    <ol className="relative">
      {STEPS.map((s, i) => {
        const at = reached.get(s);
        const current = order.status === s || (order.status === "failed_delivery" && s === "dispatched");
        return (
          <li key={s} className="flex gap-4 pb-6 last:pb-0 relative">
            {i < STEPS.length - 1 && <span className={cx("absolute left-[9px] top-5 bottom-0 w-0.5", at ? "bg-brand" : "bg-line")} />}
            <span className={cx("size-5 rounded-full border-2 shrink-0 mt-0.5 z-10", at ? "bg-brand border-brand" : "bg-white border-line", current && "ring-4 ring-rose")} />
            <div>
              <p className={cx("font-medium", !at && "text-muted")}>{STEP_LABEL[s]}</p>
              <p className="text-[12px] text-muted">{at ? dateTime(at) : "Waiting"}</p>
            </div>
          </li>
        );
      })}
      {order.status === "failed_delivery" && <Notice tone="amber">Delivery attempt failed. MKI will contact you to reschedule.</Notice>}
    </ol>
  );
}

/** Order Details + Order Tracking Timeline + Cancellation Request + Reorder (both channels). */
export function OrderDetail() {
  const { id } = useParams();
  const { ch, base, crumb, refreshCart } = useChannel();
  const { data: o, loading, reload } = useApi<any>(`/shop/orders/${id}`);
  const [cancelOpen, setCancelOpen] = useState(false);
  const [reorderOpen, setReorderOpen] = useState(false);
  const [reason, setReason] = useState("");
  const { busy, run } = useAction();
  const navigate = useNavigate();
  if (loading || !o) return <Loading />;
  const pay = o.payments[o.payments.length - 1];
  const pendingCancel = o.cancellations.find((c: any) => c.status === "pending");
  const canCancel = ["pending", "confirmed", "preparing"].includes(o.status) && !pendingCancel;

  return (
    <>
      <PageHeader crumbs={[...crumb, ch === "B2B" ? "Purchase orders" : "My orders"]} title={o.order_number}
        subtitle={`Placed ${dateTime(o.submitted_at)}  •  ${o.channel === "B2B" ? "Wholesale purchase order" : "Retail order"}`}
        actions={<>
          {o.receipt && <ButtonLink to={`${base}/orders/${o.order_id}/receipt`}>Official receipt</ButtonLink>}
          {o.invoice && ch === "B2B" && <ButtonLink to={`${base}/orders/${o.order_id}/delivery-receipt`}>Delivery receipt</ButtonLink>}
          <Button onClick={() => setReorderOpen(true)}>Reorder</Button>
          {canCancel && <Button variant="danger" onClick={() => setCancelOpen(true)}>Request cancellation</Button>}
        </>} />

      {pendingCancel && <div className="mb-6"><Notice tone="amber">Cancellation requested on {dateTime(pendingCancel.requested_at)}. MKI's Purchasing team is reviewing it.</Notice></div>}
      {o.cancellations.find((c: any) => c.status === "rejected") && o.status !== "cancelled" && !pendingCancel && (
        <div className="mb-6"><Notice>Your last cancellation request was declined: {o.cancellations.find((c: any) => c.status === "rejected").review_reason}</Notice></div>
      )}
      {pay?.status === "rejected" && <div className="mb-6"><Notice tone="amber">Your payment reference could not be verified. Please contact MKI support with your proof of payment.</Notice></div>}

      <div className="grid lg:grid-cols-[1fr_360px] gap-6 items-start">
        <div className="space-y-6">
          <Card title="Items">
            <Table rowKey={(r: any) => r.order_item_id} rows={o.items} cols={[
              { key: "n", label: "Product", render: (r: any) => <><p className="font-medium">{r.item_name_snapshot}</p><p className="text-[12px] text-muted">{r.sku_snapshot}</p></> },
              { key: "u", label: "Unit", render: (r: any) => r.unit_snapshot },
              { key: "q", label: "Qty", render: (r: any) => num(r.quantity) },
              { key: "p", label: "Price", render: (r: any) => money(r.unit_price) },
              { key: "t", label: "Line total", render: (r: any) => money(r.quantity * (r.unit_price - r.unit_discount)) },
            ]} />
            <div className="max-w-sm ml-auto mt-4"><Totals t={o} ch={o.channel} /></div>
          </Card>
          <Card title="Delivery & payment">
            <DL items={[
              ["Deliver to", o.fulfillment?.recipient_name], ["Contact", o.fulfillment?.recipient_phone],
              ["Address", o.fulfillment?.delivery_address], ["Payment method", pay?.method_name],
              ["Payment status", <PaymentBadge status={pay?.status} />], ["Payment reference", pay?.external_reference],
              ...(o.channel === "B2B" ? [["Payment due", o.credit_due_on ? date(o.credit_due_on) : "On delivery"] as [string, string]] : []),
            ]} />
          </Card>
        </div>
        <Card title="Order tracking"><div className="mb-4"><OrderBadge status={o.status} /></div><Timeline order={o} /></Card>
      </div>

      <Modal open={cancelOpen} onClose={() => setCancelOpen(false)} title="Request cancellation"
        footer={<>
          <Button onClick={() => setCancelOpen(false)}>Keep order</Button>
          <Button variant="primary" loading={busy} disabled={reason.trim().length < 5} onClick={async () => {
            const r = await run(() => api.post(`/shop/orders/${o.order_id}/cancel`, { reason }), "Cancellation request sent");
            if (r) { setCancelOpen(false); reload(); }
          }}>Send request</Button>
        </>}>
        <p className="text-muted mb-4">This is a request, not an automatic cancellation. MKI's Purchasing team approves it if the order has not been dispatched.</p>
        <Textarea label="Reason" value={reason} onChange={(e) => setReason(e.target.value)} placeholder="Tell us why you want to cancel" />
      </Modal>

      <Modal open={reorderOpen} onClose={() => setReorderOpen(false)} title="Reorder confirmation"
        footer={<>
          <Button onClick={() => setReorderOpen(false)}>Cancel</Button>
          <Button variant="primary" loading={busy} onClick={async () => {
            const r: any = await run(() => api.post(`/shop/orders/${o.order_id}/reorder`), "Items added to your cart");
            if (r) { refreshCart(); navigate(`${base}/cart`); }
          }}>Add to cart</Button>
        </>}>
        <p className="text-muted mb-3">These items will be added to your cart at today's prices. You can review them before checking out.</p>
        <ul className="text-[13px] space-y-1">{o.items.map((i: any) => <li key={i.order_item_id}>{num(i.quantity)} × {i.item_name_snapshot} ({i.unit_snapshot})</li>)}</ul>
      </Modal>
    </>
  );
}

/** Official Receipt (B2C/B2B) and Delivery Receipt (B2B), printable. */
export function Receipt({ kind }: { kind: "official" | "delivery" }) {
  const { id } = useParams();
  const { base } = useChannel();
  const { data: o, loading } = useApi<any>(`/shop/orders/${id}`);
  if (loading || !o) return <Loading />;
  const pay = o.payments.find((p: any) => p.status === "verified");
  if (kind === "official" && !o.receipt) return <Card><Empty>The official receipt is issued once Finance verifies your payment.</Empty></Card>;
  return (
    <>
      <div className="flex gap-2 mb-4 no-print"><ButtonLink to={`${base}/orders/${o.order_id}`}>Back to order</ButtonLink><Button variant="primary" onClick={() => window.print()}>Print / Save as PDF</Button></div>
      <div className="bg-white border border-line rounded-xl p-6 sm:p-10 max-w-3xl print-area">
        <div className="flex justify-between gap-6 flex-wrap">
          <div>
            <p className="text-[20px] font-bold">Metro Kitchen Innovations Inc.</p>
            <p className="text-[12px] text-muted">Ground Floor, 166 P. Zamora Street, San Juan City, Metro Manila</p>
            <p className="text-[12px] text-muted">VAT Reg. TIN 009-876-543-000</p>
          </div>
          <div className="text-right">
            <p className="text-[18px] font-semibold text-brand">{kind === "official" ? "OFFICIAL RECEIPT" : "DELIVERY RECEIPT"}</p>
            <p className="text-[13px]">{kind === "official" ? o.receipt.receipt_number : o.invoice?.invoice_number}</p>
            <p className="text-[12px] text-muted">{dateTime(kind === "official" ? o.receipt.issued_at : o.invoice?.issued_at)}</p>
          </div>
        </div>
        <div className="grid sm:grid-cols-2 gap-4 mt-8 text-[13px]">
          <div><p className="text-muted text-[12px]">{kind === "official" ? "Received from" : "Delivered to"}</p><p className="font-medium">{o.billing_name}</p><p>{o.fulfillment?.delivery_address}</p></div>
          <div><p className="text-muted text-[12px]">Reference</p><p>{o.order_number}</p>{pay && <p>{pay.method_name} • {pay.payment_number}</p>}</div>
        </div>
        <table className="w-full text-[13px] mt-8">
          <thead><tr className="border-b border-line text-muted text-left"><th className="py-2 font-normal">Item</th><th className="font-normal">Qty</th><th className="font-normal text-right">{kind === "official" ? "Amount" : "Unit"}</th></tr></thead>
          <tbody>
            {o.items.map((i: any) => (
              <tr key={i.order_item_id} className="border-b border-line">
                <td className="py-2">{i.item_name_snapshot} <span className="text-muted">({i.sku_snapshot})</span></td><td>{num(i.quantity)}</td>
                <td className="text-right">{kind === "official" ? money(i.quantity * (i.unit_price - i.unit_discount)) : i.unit_snapshot}</td>
              </tr>
            ))}
          </tbody>
        </table>
        {kind === "official" ? <div className="max-w-xs ml-auto mt-6"><Totals t={o} ch={o.channel} /></div> : (
          <div className="grid grid-cols-2 gap-10 mt-16 text-[12px] text-muted">
            <div className="border-t border-ink pt-2">Delivered by (MKI)</div><div className="border-t border-ink pt-2">Received by (signature over printed name)</div>
          </div>
        )}
        <p className="text-[11px] text-muted mt-10">This document was generated by the MKI ordering platform. Academic demonstration.</p>
      </div>
    </>
  );
}

export function Balances() {
  const { crumb } = useChannel();
  const { data, loading } = useApi<any>("/shop/balances");
  const navigate = useNavigate();
  if (loading || !data) return <Loading />;
  return (
    <>
      <PageHeader crumbs={[...crumb, "Payments"]} title="Outstanding Balances" subtitle="Post-delivery payments by cash or cheque. Finance confirms each payment; partners cannot mark their own payments as paid." />
      <Grid cols={3} className="mb-6">
        <Metric label="Outstanding balance" value={money(data.outstanding)} note={`${data.rows.length} purchase order(s)`} tone="muted" />
        <Metric label="Overdue" value={data.overdue} note="Past payment terms" tone={data.overdue ? "brand" : "ok"} />
        <Metric label="Payment methods" value="Cash / Cheque" note="Or bank transfer" tone="muted" />
      </Grid>
      <Card title="Unpaid purchase orders">
        <Table rowKey={(r: any) => r.order_id} rows={data.rows} onRow={(r: any) => navigate(`/b2b/orders/${r.order_id}`)} empty="You have no outstanding balances. Thank you!" cols={[
          { key: "n", label: "PO number", render: (r: any) => <span className="font-medium">{r.order_number}</span> },
          { key: "s", label: "Order status", render: (r: any) => <OrderBadge status={r.status} /> },
          { key: "d", label: "Due", render: (r: any) => <span className={r.credit_due_on && new Date(r.credit_due_on) < new Date() ? "text-brand font-medium" : ""}>{r.credit_due_on ? date(r.credit_due_on) : "On delivery"}</span> },
          { key: "m", label: "Method", render: (r: any) => r.payment_method },
          { key: "t", label: "Amount due", render: (r: any) => money(r.total) },
          { key: "p", label: "Payment", render: (r: any) => <PaymentBadge status={r.payment_status} /> },
        ]} />
      </Card>
    </>
  );
}

export function PaymentHistory() {
  const { base, crumb } = useChannel();
  const { data, loading } = useApi<any[]>("/shop/payments");
  const navigate = useNavigate();
  return (
    <>
      <PageHeader crumbs={[...crumb, "Payments"]} title="Payment History" />
      <Card title="Payments">
        {loading && !data ? <Loading /> : (
          <Table rowKey={(r: any) => r.payment_id} rows={data ?? []} onRow={(r: any) => navigate(`${base}/orders/${r.order_id}`)} cols={[
            { key: "n", label: "Transaction", render: (r: any) => <span className="font-medium">{r.payment_number}</span> },
            { key: "o", label: "Order", render: (r: any) => r.order_number },
            { key: "m", label: "Method", render: (r: any) => r.method_name },
            { key: "a", label: "Amount", render: (r: any) => money(r.amount) },
            { key: "s", label: "Status", render: (r: any) => <PaymentBadge status={r.status} /> },
            { key: "r", label: "Receipt", render: (r: any) => r.receipt_number ?? "—" },
            { key: "d", label: "Confirmed", render: (r: any) => date(r.confirmed_at) },
          ]} />
        )}
      </Card>
    </>
  );
}

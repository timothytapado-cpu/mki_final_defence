import { useState } from "react";
import { Link, useNavigate, useParams } from "react-router-dom";
import { Badge, Button, ButtonLink, Card, ChannelBadge, DL, FilterBar, Grid, Input, Loading, Metric, Modal, Notice, OrderBadge, PageHeader, PaymentBadge, Select, Table, Textarea, useAction } from "../../components/ui";
import { BarCompare, HBar } from "../../components/charts";
import { api, qs } from "../../lib/api";
import { useApi } from "../../lib/useApi";
import { MOVEMENT_LABEL, ORDER_STATUS, date, dateTime, money, num, shortDateTime } from "../../lib/format";
import { useAuth } from "../../lib/auth";

const CRUMB = ["Purchasing", "Fulfillment & inventory"];

const orderCols = (extra = true) => [
  { key: "n", label: "Order", render: (r: any) => <span className="font-medium">{r.order_number}</span> },
  { key: "c", label: "Channel / Volume", render: (r: any) => `${r.channel} / ${num(r.units)} ${r.channel === "B2B" ? "packs" : r.units === 1 ? "item" : "items"}` },
  { key: "b", label: "Customer", render: (r: any) => <span className="line-clamp-1 max-w-48 inline-block align-middle">{r.billing_name}</span> },
  { key: "d", label: "Received", render: (r: any) => shortDateTime(r.submitted_at) },
  { key: "t", label: "Total (read-only)", render: (r: any) => money(r.total) },
  ...(extra ? [{ key: "p", label: "Payment (read-only)", render: (r: any) => <PaymentBadge status={r.payment_status} /> }] : []),
  { key: "s", label: "Fulfillment", render: (r: any) => <OrderBadge status={r.status} /> },
];

export function Dashboard() {
  const { data, loading } = useApi<any>("/purchasing/dashboard");
  const navigate = useNavigate();
  if (loading || !data) return <Loading />;
  const c = data.counts;
  return (
    <>
      <PageHeader crumbs={CRUMB} title="Purchasing Dashboard" subtitle="Operational authority  •  Payment information is read-only  •  Finished products and raw materials are separate ledgers" />
      <Grid className="mb-4">
        <Metric label="Incoming orders" value={c.incoming} note={`${c.incoming_b2c} retail • ${c.incoming_b2b} business`} to="/purchasing/incoming" />
        <Metric label="Preparing" value={c.preparing} note="Across both channels" to="/purchasing/fulfillment" />
        <Metric label="Cancellation requests" value={data.cancellations} note="Review before dispatch" tone={data.cancellations ? "brand" : "ok"} to="/purchasing/cancellations" />
        <Metric label="Low stock items" value={data.low.finished + data.low.raw} note={`${data.low.finished} finished product(s) • ${data.low.raw} material(s)`} tone={data.low.finished + data.low.raw ? "brand" : "ok"} to="/purchasing/low-stock" />
      </Grid>
      <div className="grid lg:grid-cols-[1fr_380px] gap-6 items-start mb-6">
        <Card title="Orders received">
          <p className="text-[12px] text-muted mb-3">Last 14 days  •  Red: B2C retail  /  Charcoal: B2B wholesale</p>
          <BarCompare money={false} stacked data={data.daily.map((d: any) => ({ label: d.label, B2C: d.b2c, B2B: d.b2b }))} />
        </Card>
        <Card title="Order pipeline">
          <p className="text-[12px] text-muted mb-3">Open orders by stage, both channels</p>
          <HBar money={false} data={[{ label: "Incoming", value: c.incoming }, { label: "Confirmed", value: c.confirmed }, { label: "Preparing", value: c.preparing }, { label: "Out for delivery", value: c.dispatched }]} />
        </Card>
      </div>
      <Grid cols={2} className="mb-6">
        <Card title="Finished products"><p className="text-muted mb-5">Sale-ready stock for retail and wholesale orders.</p><ButtonLink variant="primary" to="/purchasing/inventory/finished">Open finished products</ButtonLink></Card>
        <Card title="Raw materials"><p className="text-muted mb-5">Production ingredients. Never shown in customer catalogs.</p><ButtonLink to="/purchasing/inventory/raw">Open raw materials</ButtonLink></Card>
      </Grid>
      <Card title="Orders needing action">
        <Table rowKey={(r: any) => r.order_id} rows={data.recent} onRow={(r: any) => navigate(`/purchasing/orders/${r.order_id}`)} cols={orderCols(false)} empty="No open orders right now." />
        <ButtonLink to="/purchasing/incoming" className="mt-4">View incoming orders</ButtonLink>
      </Card>
    </>
  );
}

const MODES: Record<string, { title: string; params: Record<string, string>; sub: string }> = {
  incoming: { title: "Incoming Orders", params: { status: "pending" }, sub: "New B2C and B2B orders waiting for confirmation." },
  B2C: { title: "B2C Order Queue", params: { channel: "B2C", status: "open" }, sub: "Retail orders that are not yet completed." },
  B2B: { title: "B2B Order Queue", params: { channel: "B2B", status: "open" }, sub: "Branch and partner purchase orders that are not yet completed." },
  fulfillment: { title: "Order Fulfillment", params: { status: "open" }, sub: "Confirmed orders moving through preparation, dispatch and delivery." },
};

export function Orders({ mode }: { mode: keyof typeof MODES }) {
  const m = MODES[mode];
  const [status, setStatus] = useState(m.params.status);
  const [search, setSearch] = useState("");
  const [applied, setApplied] = useState({ status: m.params.status, search: "" });
  const { data, loading } = useApi<any[]>(`/purchasing/orders${qs({ ...m.params, ...applied })}`);
  const navigate = useNavigate();
  return (
    <>
      <PageHeader crumbs={CRUMB} title={m.title} subtitle={m.sub} />
      <FilterBar onApply={() => setApplied({ status, search })}>
        <Input label="Search" placeholder="Order number or customer" value={search} onChange={(e) => setSearch(e.target.value)} />
        <Select label="Status" value={status} onChange={(e) => setStatus(e.target.value)}>
          <option value="open">All open</option><option value="all">All</option>
          {Object.entries(ORDER_STATUS).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
        </Select>
      </FilterBar>
      <Card title={`${data?.length ?? ""} order(s)`}>
        {loading && !data ? <Loading /> : <Table rowKey={(r: any) => r.order_id} rows={data ?? []} onRow={(r: any) => navigate(`/purchasing/orders/${r.order_id}`)} cols={orderCols()} empty="No orders match these filters." />}
      </Card>
    </>
  );
}

const NEXT_LABEL: Record<string, string> = { confirmed: "Confirm order", preparing: "Start preparing", dispatched: "Dispatch for delivery", delivered: "Mark as delivered", failed_delivery: "Record failed delivery" };

/** Order Details + Order Fulfillment + Order Status Confirmation. */
export function OrderDetail() {
  const { id } = useParams();
  const { can } = useAuth();
  const { data: o, loading, setData } = useApi<any>(`/purchasing/orders/${id}`);
  const [confirm, setConfirm] = useState<string | null>(null);
  const [reason, setReason] = useState("");
  const { busy, run } = useAction();
  if (loading || !o) return <Loading />;
  const pay = o.payments[o.payments.length - 1];
  const blockDispatch = o.payment_policy === "prepaid" && pay?.status !== "verified";
  return (
    <>
      <PageHeader crumbs={[...CRUMB, "Order details"]} title={o.order_number} subtitle={<span className="flex gap-2 items-center flex-wrap"><ChannelBadge channel={o.channel} /> <OrderBadge status={o.status} /> Received {dateTime(o.submitted_at)}</span>}
        actions={can("orders.process") ? o.allowedTransitions.map((t: string) => (
          <Button key={t} variant={t === "failed_delivery" ? "danger" : "primary"} disabled={t === "dispatched" && blockDispatch} onClick={() => { setReason(""); setConfirm(t); }}>{NEXT_LABEL[t]}</Button>
        )) : null} />
      {blockDispatch && ["confirmed", "preparing"].includes(o.status) && <div className="mb-6"><Notice tone="amber">Prepaid order: dispatch unlocks after Finance verifies the payment.</Notice></div>}
      {o.cancellations.some((c: any) => c.status === "pending") && <div className="mb-6"><Notice tone="amber">The customer requested cancellation. <Link className="underline" to={`/purchasing/cancellations/${o.cancellations.find((c: any) => c.status === "pending").cancellation_id}`}>Review the request</Link>.</Notice></div>}
      <div className="grid lg:grid-cols-[1fr_340px] gap-6 items-start">
        <div className="space-y-6">
          <Card title="Items to prepare">
            <Table rowKey={(r: any) => r.order_item_id} rows={o.items} cols={[
              { key: "s", label: "SKU", render: (r: any) => r.sku_snapshot },
              { key: "n", label: "Product", render: (r: any) => r.item_name_snapshot },
              { key: "u", label: "Unit", render: (r: any) => r.unit_snapshot },
              { key: "q", label: "Qty", render: (r: any) => <span className="font-semibold">{num(r.quantity)}</span> },
              { key: "b", label: "Stock deducted", render: (r: any) => num(r.quantity * r.base_quantity_per_unit, 2) },
            ]} />
          </Card>
          <Card title="Delivery">
            <DL items={[["Customer", o.billing_name], ["Recipient", o.fulfillment?.recipient_name], ["Contact", o.fulfillment?.recipient_phone], ["Address", o.fulfillment?.delivery_address],
              ["Delivery attempts", o.fulfillment?.attempts?.length ?? 0], ["Last attempt", o.fulfillment?.attempts?.slice(-1)[0]?.outcome ?? "—"]]} />
          </Card>
        </div>
        <div className="space-y-6">
          <Card title="Payment (read-only)">
            <DL items={[["Method", pay?.method_name], ["Status", <PaymentBadge status={pay?.status} />], ["Amount", money(o.total)], ["Policy", o.payment_policy.replace("_", " ")]]} />
            <p className="text-[12px] text-muted mt-4">Payment verification is handled by Finance. Purchasing cannot change payment records.</p>
          </Card>
          <Card title="Status history">
            <ol className="space-y-3 text-[13px]">
              {o.history.map((h: any) => (
                <li key={h.history_id}><p className="font-medium">{ORDER_STATUS[h.to_status]}</p><p className="text-[12px] text-muted">{dateTime(h.created_at)}{h.changed_by_role ? ` • ${h.changed_by_role}` : ""}</p>{h.reason && <p className="text-[12px]">{h.reason}</p>}</li>
              ))}
            </ol>
          </Card>
        </div>
      </div>
      <Modal open={!!confirm} onClose={() => setConfirm(null)} title="Order status confirmation"
        footer={<><Button onClick={() => setConfirm(null)}>Cancel</Button>
          <Button variant="primary" loading={busy} disabled={confirm === "failed_delivery" && reason.trim().length < 3} onClick={async () => {
            const r = await run(() => api.post(`/purchasing/orders/${o.order_id}/status`, { to: confirm, reason: reason || undefined }), `Order ${o.order_number} updated`);
            if (r) { setData({ ...r, payments: r.payments.map((p: any) => ({ payment_number: p.payment_number, method_name: p.method_name, status: p.status, amount: p.amount })), allowedTransitions: nextOf(r.status) }); setConfirm(null); }
          }}>{confirm ? NEXT_LABEL[confirm] : ""}</Button></>}>
        <p className="text-muted">Move <b className="text-ink">{o.order_number}</b> from <b className="text-ink">{ORDER_STATUS[o.status]}</b> to <b className="text-ink">{confirm ? ORDER_STATUS[confirm] : ""}</b>? The customer is notified and the change is written to the audit trail.</p>
        {confirm === "failed_delivery" ? <Textarea className="mt-4" label="What happened?" value={reason} onChange={(e) => setReason(e.target.value)} placeholder="Customer unreachable, wrong address, goods rejected…" />
          : <Input className="mt-4" label="Note (optional)" value={reason} onChange={(e) => setReason(e.target.value)} />}
      </Modal>
    </>
  );
}
const nextOf = (s: string) => ({ pending: ["confirmed"], confirmed: ["preparing"], preparing: ["dispatched"], dispatched: ["delivered", "failed_delivery"], failed_delivery: ["dispatched"] } as Record<string, string[]>)[s] ?? [];

export function Cancellations() {
  const [status, setStatus] = useState("pending");
  const { data, loading } = useApi<any[]>(`/purchasing/cancellations?status=${status}`);
  const navigate = useNavigate();
  return (
    <>
      <PageHeader crumbs={CRUMB} title="Cancellation Request Queue" subtitle="Purchasing approves cancellations before dispatch. Approved cancellations restore stock automatically; Finance handles any refund." />
      <div className="flex gap-2 mb-4">{["pending", "approved", "rejected", "all"].map((s) => <Button key={s} variant={s === status ? "primary" : "secondary"} onClick={() => setStatus(s)}>{s[0].toUpperCase() + s.slice(1)}</Button>)}</div>
      <Card>
        {loading && !data ? <Loading /> : <Table rowKey={(r: any) => r.cancellation_id} rows={data ?? []} onRow={(r: any) => navigate(`/purchasing/cancellations/${r.cancellation_id}`)} empty="No cancellation requests." cols={[
          { key: "o", label: "Order", render: (r: any) => <span className="font-medium">{r.order_number}</span> },
          { key: "c", label: "Channel", render: (r: any) => r.channel },
          { key: "r", label: "Reason", render: (r: any) => <span className="line-clamp-1 max-w-64 inline-block align-middle">{r.reason}</span> },
          { key: "s", label: "Order status", render: (r: any) => <OrderBadge status={r.order_status} /> },
          { key: "p", label: "Payment", render: (r: any) => <PaymentBadge status={r.payment_status} /> },
          { key: "d", label: "Requested", render: (r: any) => shortDateTime(r.requested_at) },
          { key: "x", label: "Request", render: (r: any) => <Badge tone={r.status === "pending" ? "amber" : r.status === "approved" ? "green" : "red"}>{r.status}</Badge> },
        ]} />}
      </Card>
    </>
  );
}

export function CancellationDetail() {
  const { id } = useParams();
  const { data, loading, reload } = useApi<any>(`/purchasing/cancellations/${id}`);
  const [decision, setDecision] = useState<"approved" | "rejected" | null>(null);
  const [reason, setReason] = useState("");
  const { busy, run } = useAction();
  if (loading || !data) return <Loading />;
  const { request: r, order: o } = data;
  const pay = o.payments[o.payments.length - 1];
  return (
    <>
      <PageHeader crumbs={[...CRUMB, "Cancellations"]} title={`Cancellation for ${o.order_number}`}
        actions={r.status === "pending" ? <><Button variant="danger" onClick={() => setDecision("rejected")}>Reject request</Button><Button variant="primary" onClick={() => setDecision("approved")}>Approve &amp; restore stock</Button></> : <Badge tone={r.status === "approved" ? "green" : "red"}>{r.status}</Badge>} />
      <Grid cols={2}>
        <Card title="Request"><DL items={[["Reason", r.reason], ["Requested", dateTime(r.requested_at)], ["Reviewed", dateTime(r.reviewed_at)], ["Review note", r.review_reason]]} /></Card>
        <Card title="Order"><DL items={[["Customer", o.billing_name], ["Channel", o.channel], ["Order status", <OrderBadge status={o.status} />], ["Total", money(o.total)],
          ["Payment status (for Finance)", <PaymentBadge status={pay?.status} />], ["Items", o.items.map((i: any) => `${num(i.quantity)} × ${i.item_name_snapshot}`).join(", ")]]} />
          <ButtonLink to={`/purchasing/orders/${o.order_id}`} className="mt-4">Open order</ButtonLink></Card>
      </Grid>
      <Modal open={!!decision} onClose={() => setDecision(null)} title={decision === "approved" ? "Stock restoration confirmation" : "Reject cancellation"}
        footer={<><Button onClick={() => setDecision(null)}>Cancel</Button><Button variant="primary" loading={busy} disabled={reason.trim().length < 3} onClick={async () => {
          if (await run(() => api.post(`/purchasing/cancellations/${r.cancellation_id}/review`, { decision, reason }), decision === "approved" ? "Order cancelled and stock restored" : "Request rejected")) { setDecision(null); reload(); }
        }}>{decision === "approved" ? "Approve cancellation" : "Reject request"}</Button></>}>
        {decision === "approved" ? (
          <><p className="text-muted mb-3">These quantities return to finished-product inventory:</p>
            <ul className="text-[13px] mb-4">{o.items.map((i: any) => <li key={i.order_item_id}>+{num(i.quantity * i.base_quantity_per_unit, 2)} base units • {i.item_name_snapshot}</li>)}</ul>
            {pay?.status === "verified" && <Notice tone="amber">This order was already paid. A refund record will be opened for Finance.</Notice>}</>
        ) : <p className="text-muted mb-3">The customer will see your reason.</p>}
        <Textarea className="mt-4" label="Reason / note" value={reason} onChange={(e) => setReason(e.target.value)} />
      </Modal>
    </>
  );
}

export function Inventory() {
  const { kind = "finished" } = useParams();
  const [search, setSearch] = useState("");
  const [applied, setApplied] = useState("");
  const { data, loading } = useApi<any[]>(`/purchasing/inventory/${kind}${qs({ search: applied })}`);
  const navigate = useNavigate();
  const finished = kind === "finished";
  return (
    <>
      <PageHeader crumbs={[...CRUMB, "Inventory"]} title={finished ? "Finished Products Inventory" : "Raw Materials Inventory"}
        subtitle={finished ? "Sale-ready stock shared by both channels. Retail and wholesale offers sell from the same stock." : "Production ingredients and supplies. Never shown in customer catalogs."} />
      <FilterBar onApply={() => setApplied(search)}><Input label="Search" placeholder="SKU or item name" value={search} onChange={(e) => setSearch(e.target.value)} /></FilterBar>
      <Card>
        {loading && !data ? <Loading /> : <Table rowKey={(r: any) => r.variant_id} rows={data ?? []} onRow={(r: any) => navigate(`/purchasing/inventory/${kind}/${r.variant_id}`)} cols={[
          { key: "s", label: "SKU", render: (r: any) => <span className="font-medium">{r.sku}</span> },
          { key: "n", label: finished ? "Finished product" : "Raw material", render: (r: any) => r.name },
          ...(finished ? [{ key: "c", label: "Category", render: (r: any) => r.category }] : []),
          { key: "q", label: "On hand", render: (r: any) => `${num(r.stock_quantity, 2)} ${r.base_unit}` },
          { key: "t", label: "Low-stock at", render: (r: any) => `${num(r.low_stock_threshold, 2)} ${r.base_unit}` },
          ...(finished ? [{ key: "o", label: "Offers (B2C / B2B)", render: (r: any) => r.offers?.map((o: any) => `${money(o.price)}`).join(" / ") }] : []),
          { key: "st", label: "Status", render: (r: any) => r.is_low ? <Badge tone="red">Low stock</Badge> : <Badge tone="green">OK</Badge> },
        ]} />}
      </Card>
    </>
  );
}

/** Finished Product / Raw Material Details + Stock Adjustment Form + price management. */
export function InventoryDetail() {
  const { kind = "finished", id } = useParams();
  const { can } = useAuth();
  const { data, loading, reload } = useApi<any>(`/purchasing/inventory/${kind}/${id}`);
  const [adj, setAdj] = useState<{ direction: "in" | "out"; qty: string; type: string; reason: string; threshold: string } | null>(null);
  const [offer, setOffer] = useState<any>(null);
  const [record, setRecord] = useState<{ name: string; description: string; isActive: boolean } | null>(null);
  const { busy, run } = useAction();
  if (loading || !data) return <Loading />;
  const it = data.item;
  const low = it.stock_quantity <= it.low_stock_threshold;
  return (
    <>
      <PageHeader crumbs={[...CRUMB, kind === "finished" ? "Finished products" : "Raw materials"]} title={it.name} subtitle={`${it.sku}  •  ${it.category ?? "Raw material"}  •  base unit: ${it.base_unit}`}
        actions={<>
          {can("catalog.manage") && <Button onClick={() => setRecord({ name: it.name, description: it.description ?? "", isActive: it.item_active })}>Edit product record</Button>}
          {can("inventory.manage") && <Button variant="primary" onClick={() => setAdj({ direction: "in", qty: "", type: "receiving", reason: "", threshold: String(it.low_stock_threshold) })}>Stock adjustment</Button>}
        </>} />
      <Grid cols={3} className="mb-6">
        <Metric label="On hand" value={`${num(it.stock_quantity, 2)} ${it.base_unit}`} note={low ? "Below threshold" : "Healthy"} tone={low ? "brand" : "ok"} />
        <Metric label="Low-stock threshold" value={`${num(it.low_stock_threshold, 2)} ${it.base_unit}`} tone="muted" />
        <Metric label="Last updated" value={<span className="text-[18px]">{dateTime(it.stock_updated_at)}</span>} tone="muted" />
      </Grid>
      {kind === "finished" && (
        <Card title="Channel offers" className="mb-6">
          <p className="text-[12px] text-muted mb-3">B2C and B2B never share pricing. Each channel has its own selling unit and price.</p>
          <Table rowKey={(r: any) => r.offer_id} rows={data.offers} cols={[
            { key: "c", label: "Channel", render: (r: any) => <ChannelBadge channel={r.channel} /> },
            { key: "u", label: "Selling unit", render: (r: any) => `${r.unit_name} (${num(r.base_quantity, 2)} ${it.base_unit})` },
            { key: "p", label: "Price", render: (r: any) => money(r.unit_price) },
            { key: "m", label: "MOQ", render: (r: any) => num(r.min_order_qty) },
            { key: "a", label: "Available", render: (r: any) => r.is_active ? <Badge tone="green">Listed</Badge> : <Badge>Hidden</Badge> },
            { key: "e", label: "", render: (r: any) => can("catalog.manage") && <Button onClick={() => setOffer({ ...r })}>Edit</Button> },
          ]} />
        </Card>
      )}
      <Card title="Inventory movement history">
        <Table rowKey={(r: any) => r.movement_id} rows={data.movements} cols={[
          { key: "d", label: "Date", render: (r: any) => shortDateTime(r.created_at) },
          { key: "t", label: "Type", render: (r: any) => MOVEMENT_LABEL[r.movement_type] },
          { key: "q", label: "Change", render: (r: any) => <span className={r.quantity_delta < 0 ? "text-brand" : "text-ok"}>{r.quantity_delta > 0 ? "+" : ""}{num(r.quantity_delta, 2)}</span> },
          { key: "r", label: "Reason", render: (r: any) => r.reason },
          { key: "b", label: "By", render: (r: any) => r.performed_by_role ?? "System" },
        ]} />
      </Card>
      <Modal open={!!adj} onClose={() => setAdj(null)} title="Stock adjustment form"
        footer={<><Button onClick={() => setAdj(null)}>Cancel</Button><Button variant="primary" loading={busy} disabled={!adj || !Number(adj.qty) || adj.reason.trim().length < 3} onClick={async () => {
          const delta = Number(adj!.qty) * (adj!.direction === "in" ? 1 : -1);
          if (await run(() => api.post(`/purchasing/inventory/${kind}/${id}/adjust`, { delta, movementType: adj!.type, reason: adj!.reason, lowStockThreshold: Number(adj!.threshold) }), "Stock updated")) { setAdj(null); reload(); }
        }}>Save adjustment</Button></>}>
        {adj && <div className="grid sm:grid-cols-2 gap-4">
          <Select label="Direction" value={adj.direction} onChange={(e) => setAdj({ ...adj, direction: e.target.value as any })}><option value="in">Add stock (+)</option><option value="out">Remove stock (−)</option></Select>
          <Input label={`Quantity (${it.base_unit})`} inputMode="decimal" value={adj.qty} onChange={(e) => setAdj({ ...adj, qty: e.target.value })} />
          <Select label="Movement type" value={adj.type} onChange={(e) => setAdj({ ...adj, type: e.target.value })}>
            <option value="receiving">Receiving</option><option value="manual_adjustment">Manual adjustment / count</option>
            <option value="cancellation_restore">Manual restoration (cancelled order)</option><option value="failed_delivery_restore">Restoration (failed delivery)</option>
          </Select>
          <Input label={`Low-stock threshold (${it.base_unit})`} value={adj.threshold} onChange={(e) => setAdj({ ...adj, threshold: e.target.value })} />
          <Textarea className="sm:col-span-2" label="Reason (required)" value={adj.reason} onChange={(e) => setAdj({ ...adj, reason: e.target.value })} />
        </div>}
      </Modal>
      <Modal open={!!record} onClose={() => setRecord(null)} title="Edit product record"
        footer={<><Button onClick={() => setRecord(null)}>Cancel</Button><Button variant="primary" loading={busy} disabled={!record || record.name.trim().length < 2} onClick={async () => {
          if (await run(() => api.put(`/purchasing/items/${it.item_id}`, { name: record!.name, description: record!.description || null, isActive: record!.isActive }), "Product record updated")) { setRecord(null); reload(); }
        }}>Save</Button></>}>
        {record && <div className="grid gap-4">
          <Input label="Product name" value={record.name} onChange={(e) => setRecord({ ...record, name: e.target.value })} />
          <Textarea label="Description" value={record.description} onChange={(e) => setRecord({ ...record, description: e.target.value })} />
          <Select label="Status" value={record.isActive ? "1" : "0"} onChange={(e) => setRecord({ ...record, isActive: e.target.value === "1" })}>
            <option value="1">Active</option><option value="0">Inactive (hidden from every catalog)</option>
          </Select>
        </div>}
      </Modal>
      <Modal open={!!offer} onClose={() => setOffer(null)} title={`Edit ${offer?.channel} offer`}
        footer={<><Button onClick={() => setOffer(null)}>Cancel</Button><Button variant="primary" loading={busy} onClick={async () => {
          if (await run(() => api.put(`/purchasing/offers/${offer.offer_id}`, { unitPrice: Number(offer.unit_price), isActive: offer.is_active, minOrderQty: Number(offer.min_order_qty) }), "Offer updated")) { setOffer(null); reload(); }
        }}>Save</Button></>}>
        {offer && <div className="grid sm:grid-cols-2 gap-4">
          <Input label={`Price per ${offer.unit_name}`} value={offer.unit_price} onChange={(e) => setOffer({ ...offer, unit_price: e.target.value })} />
          <Input label="Minimum order" value={offer.min_order_qty} onChange={(e) => setOffer({ ...offer, min_order_qty: e.target.value })} />
          <Select label="Visibility" value={offer.is_active ? "1" : "0"} onChange={(e) => setOffer({ ...offer, is_active: e.target.value === "1" })}><option value="1">Listed in catalog</option><option value="0">Hidden</option></Select>
        </div>}
      </Modal>
    </>
  );
}

export function LowStock() {
  const { data, loading } = useApi<any[]>("/purchasing/low-stock");
  const navigate = useNavigate();
  return (
    <>
      <PageHeader crumbs={CRUMB} title="Low Stock Alerts" subtitle="Items at or below their low-stock threshold, most critical first." />
      <Card>
        {loading && !data ? <Loading /> : <Table rowKey={(r: any) => `${r.kind}-${r.variant_id}`} rows={data ?? []} onRow={(r: any) => navigate(`/purchasing/inventory/${r.kind}/${r.variant_id}`)} empty="All stock is above threshold." cols={[
          { key: "k", label: "Ledger", render: (r: any) => <Badge tone={r.kind === "finished" ? "blue" : "slate"}>{r.kind === "finished" ? "Finished product" : "Raw material"}</Badge> },
          { key: "s", label: "SKU", render: (r: any) => r.sku },
          { key: "n", label: "Item", render: (r: any) => <span className="font-medium">{r.name}</span> },
          { key: "q", label: "On hand", render: (r: any) => <span className="text-brand font-medium">{num(r.stock_quantity, 2)} {r.base_unit}</span> },
          { key: "t", label: "Threshold", render: (r: any) => `${num(r.low_stock_threshold, 2)} ${r.base_unit}` },
          { key: "u", label: "Updated", render: (r: any) => date(r.updated_at) },
        ]} />}
      </Card>
    </>
  );
}

export function Movements() {
  const [type, setType] = useState("all");
  const [search, setSearch] = useState("");
  const [applied, setApplied] = useState({ type: "all", search: "" });
  const { data, loading } = useApi<any[]>(`/purchasing/movements${qs(applied)}`);
  return (
    <>
      <PageHeader crumbs={CRUMB} title="Inventory Movement History" subtitle="Every deduction, restoration and adjustment, with who made it." />
      <FilterBar onApply={() => setApplied({ type, search })}>
        <Input label="Search" placeholder="SKU, item or reason" value={search} onChange={(e) => setSearch(e.target.value)} />
        <Select label="Movement type" value={type} onChange={(e) => setType(e.target.value)}><option value="all">All types</option>{Object.entries(MOVEMENT_LABEL).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select>
      </FilterBar>
      <Card>
        {loading && !data ? <Loading /> : <Table rowKey={(r: any) => r.movement_id} rows={data ?? []} cols={[
          { key: "d", label: "Date", render: (r: any) => shortDateTime(r.created_at) },
          { key: "s", label: "SKU", render: (r: any) => r.sku },
          { key: "n", label: "Item", render: (r: any) => r.name },
          { key: "t", label: "Type", render: (r: any) => MOVEMENT_LABEL[r.movement_type] },
          { key: "q", label: "Change", render: (r: any) => <span className={r.quantity_delta < 0 ? "text-brand" : "text-ok"}>{r.quantity_delta > 0 ? "+" : ""}{num(r.quantity_delta, 2)} {r.base_unit}</span> },
          { key: "r", label: "Reason", render: (r: any) => <span className="line-clamp-1 max-w-56 inline-block align-middle">{r.reason}</span> },
          { key: "b", label: "By", render: (r: any) => r.performed_by_role ?? "Customer / system" },
        ]} />}
      </Card>
    </>
  );
}

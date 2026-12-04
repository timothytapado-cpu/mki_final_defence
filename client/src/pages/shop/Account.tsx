import { useEffect, useState } from "react";
import { Link, useNavigate } from "react-router-dom";
import { Badge, Button, ButtonLink, Card, DL, Empty, Grid, Input, Loading, Metric, Modal, Notice, OrderBadge, PageHeader, PaymentBadge, ProductImage, Table, Textarea, cx, useAction } from "../../components/ui";
import { BarCompare } from "../../components/charts";
import { api } from "../../lib/api";
import { useAuth } from "../../lib/auth";
import { useApi } from "../../lib/useApi";
import { date, dateTime, money } from "../../lib/format";
import { useChannel } from "./common";
import { BusinessForm } from "../public/Auth";

/** B2C Customer Home Dashboard. */
export function RetailHome() {
  const { user } = useAuth();
  const cats = useApi<any[]>("/shop/catalog/categories");
  const featured = useApi<any>("/shop/catalog?pageSize=4");
  const orders = useApi<any[]>("/shop/orders?scope=active");
  return (
    <>
      <section className="grid lg:grid-cols-[1fr_440px] gap-6 bg-white border border-line rounded-2xl p-6 sm:p-10 items-center mb-8">
        <div>
          <p className="text-[12px] text-brand tracking-wide">WELCOME BACK{user?.displayName ? `, ${user.displayName.split(" ")[0].toUpperCase()}` : ""}</p>
          <h1 className="text-[32px] sm:text-[42px] font-bold leading-tight mt-3">Tokyo flavors, delivered to your table.</h1>
          <p className="text-muted mt-4 text-[15px]">Ready-to-cook favorites, pantry essentials and fresh produce from Metro Kitchen.</p>
          <div className="flex gap-3 mt-6 flex-wrap"><ButtonLink variant="primary" to="/shop/catalog">Shop all products</ButtonLink><ButtonLink to="/shop/orders">Track my orders</ButtonLink></div>
        </div>
        <img src="/hero.png" alt="" className="rounded-xl h-64 w-full object-cover" />
      </section>
      {!!orders.data?.length && (
        <Card title="Your active orders" action={<ButtonLink to="/shop/orders">View all</ButtonLink>} className="mb-8">
          <div className="grid md:grid-cols-3 gap-3">
            {orders.data.slice(0, 3).map((o) => (
              <Link key={o.order_id} to={`/shop/orders/${o.order_id}`} className="border border-line rounded-lg p-4 hover:border-brand/40">
                <div className="flex justify-between"><span className="font-medium">{o.order_number}</span><OrderBadge status={o.status} /></div>
                <p className="text-[12px] text-muted mt-2 line-clamp-1">{o.item_names}</p>
                <p className="font-semibold mt-2">{money(o.total)}</p>
              </Link>
            ))}
          </div>
        </Card>
      )}
      <h2 className="text-[22px] font-semibold mb-4">Shop by category</h2>
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-8">
        {cats.data?.map((c) => (
          <Link key={c.category_id} to={`/shop/catalog?category=${c.category_id}`} className="bg-white border border-line rounded-xl p-5 hover:border-brand/40">
            <p className="font-semibold">{c.name}</p><p className="text-[12px] text-muted mt-1">{c.product_count} products</p>
          </Link>
        ))}
      </div>
      <h2 className="text-[22px] font-semibold mb-4">Family favorites</h2>
      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
        {featured.data?.items.map((p: any) => (
          <Link key={p.offer_id} to={`/shop/catalog/${p.offer_id}`} className="bg-white border border-line rounded-xl p-4 hover:border-brand/40">
            <ProductImage src={p.image_url} name={p.name} className="h-40 rounded-lg" />
            <p className="font-semibold mt-3">{p.name}</p><p className="text-[12px] text-muted">{p.unit_name}</p>
            <p className="text-[18px] font-semibold mt-2">{money(p.unit_price)}</p>
          </Link>
        ))}
      </div>
    </>
  );
}

/** B2B Business Dashboard. */
export function BusinessDashboard() {
  const { user } = useAuth();
  const orders = useApi<any[]>("/shop/orders?scope=all");
  const bal = useApi<any>("/shop/balances");
  const acct = useApi<any>("/shop/account/business");
  const navigate = useNavigate();
  if (!orders.data || !bal.data || !acct.data) return <Loading />;
  const open = orders.data.filter((o) => !["completed", "cancelled"].includes(o.status));
  const month = orders.data.filter((o) => new Date(o.submitted_at).getMonth() === new Date().getMonth() && new Date(o.submitted_at).getFullYear() === new Date().getFullYear() && o.status !== "cancelled");
  // Purchases per month for the last 6 months (cancelled orders excluded).
  const now = new Date();
  const monthly = Array.from({ length: 6 }, (_, i) => {
    const d = new Date(now.getFullYear(), now.getMonth() - 5 + i, 1);
    const inMonth = orders.data!.filter((o) => { const s = new Date(o.submitted_at); return s.getFullYear() === d.getFullYear() && s.getMonth() === d.getMonth() && o.status !== "cancelled"; });
    return { label: d.toLocaleDateString("en-PH", { month: "short", year: "numeric" }), Purchases: inMonth.reduce((s, o) => s + Number(o.total), 0) };
  });
  return (
    <>
      <PageHeader crumbs={["MKI Partner Network", "Dashboard"]} title="Business Dashboard"
        subtitle={`${user?.businessName}  •  Approved account  •  Payment terms: ${acct.data.term?.due_days ?? 0} days after delivery`}
        actions={<><ButtonLink variant="primary" to="/b2b/quick-order">Quick order</ButtonLink><ButtonLink to="/b2b/catalog">Bulk catalog</ButtonLink></>} />
      <Grid className="mb-6">
        <Metric label="Open purchase orders" value={open.length} note="Pending to delivered" to="/b2b/orders" />
        <Metric label="Ordered this month" value={money(month.reduce((s, o) => s + Number(o.total), 0))} note={`${month.length} purchase order(s)`} />
        <Metric label="Outstanding balance" value={money(bal.data.outstanding)} note={bal.data.overdue ? `${bal.data.overdue} overdue` : "Nothing overdue"} tone={bal.data.overdue ? "brand" : "ok"} to="/b2b/balances" />
        <Metric label="Lifetime orders" value={orders.data.length} note="Since approval" tone="muted" />
      </Grid>
      <Card title="Your purchases" className="mb-6">
        <p className="text-[12px] text-muted mb-3">Purchase order value per month, VAT included  •  Last 6 months</p>
        <BarCompare keys={["Purchases"]} data={monthly} />
      </Card>
      <Card title="Recent purchase orders" action={<ButtonLink to="/b2b/orders">View all</ButtonLink>}>
        <Table rowKey={(r: any) => r.order_id} rows={orders.data.slice(0, 6)} onRow={(r: any) => navigate(`/b2b/orders/${r.order_id}`)} cols={[
          { key: "n", label: "PO number", render: (r: any) => <span className="font-medium">{r.order_number}</span> },
          { key: "d", label: "Submitted", render: (r: any) => date(r.submitted_at) },
          { key: "l", label: "Lines", render: (r: any) => `${r.line_count} SKU(s)` },
          { key: "t", label: "Total (VAT incl.)", render: (r: any) => money(r.total) },
          { key: "s", label: "Status", render: (r: any) => <OrderBadge status={r.status} /> },
          { key: "p", label: "Payment", render: (r: any) => <PaymentBadge status={r.payment_status} /> },
        ]} />
      </Card>
    </>
  );
}

/** Account Approval Status / Pending Approval / Rejected (B2B). */
export function BusinessStatus() {
  const { refresh, logout } = useAuth();
  const { data, loading, reload } = useApi<any>("/shop/account/business");
  const [resubmit, setResubmit] = useState(false);
  const navigate = useNavigate();
  if (loading || !data) return <Loading />;
  const latest = data.applications[0];
  const tone = data.status === "active" ? "green" : data.status === "rejected" ? "red" : "amber";
  return (
    <div className="max-w-3xl">
      <PageHeader crumbs={["MKI Partner Network", "Account"]} title={data.status === "pending" ? "Pending Business Approval" : data.status === "rejected" ? "Account Rejected" : "Account Approval Status"} />
      <Card>
        <div className="flex items-center gap-3 flex-wrap">
          <h2 className="text-[22px] font-semibold">{data.status === "active" ? "Approved" : data.status === "rejected" ? "Application not approved" : "Application received"}</h2>
          <Badge tone={tone as any}>{data.status === "active" ? "Approved" : data.status === "rejected" ? "Not approved" : "Pending review"}</Badge>
        </div>
        <p className="text-[13px] text-muted mt-3">{latest?.reference}  •  Submitted {dateTime(latest?.submitted_at)}</p>
        <div className="mt-6">
          {data.status === "pending" && <Notice tone="amber">You cannot access wholesale pricing or place purchase orders until MKI approves your application. We'll notify you here once it has been reviewed.</Notice>}
          {data.status === "rejected" && <Notice tone="amber">Reason: {latest?.review_reason}</Notice>}
          {data.status === "active" && <Notice tone="green">Your business account is approved. Payment terms: {data.term?.due_days ?? 0} days after delivery.</Notice>}
        </div>
        <div className="mt-6"><DL items={[["Business", data.profile.business_name], ["Contact", data.profile.contact_name], ["Phone", data.profile.phone], ["Address", data.profile.business_address],
          ["Documents", latest?.documents?.map((d: any) => d.document_type).join(", ") || "None uploaded"], ["Application no.", latest?.application_no]]} /></div>
        <div className="flex gap-3 mt-6 flex-wrap">
          {data.status === "active" && <ButtonLink variant="primary" to="/b2b">Go to business dashboard</ButtonLink>}
          {data.status === "rejected" && <Button variant="primary" onClick={() => setResubmit(true)}>Resubmit application</Button>}
          <Button onClick={() => { reload(); refresh(); }}>Refresh status</Button>
          <Button variant="ghost" onClick={async () => { await logout(); navigate("/login"); }}>Back to login</Button>
        </div>
      </Card>
      <Modal open={resubmit} onClose={() => setResubmit(false)} title="Resubmit business application" wide>
        <BusinessForm initial={data.profile} withAccount={false} cta="Submit application" onSubmit={async (body) => {
          await api.post("/auth/business/resubmit", body);
          setResubmit(false); await refresh(); reload();
        }} />
      </Modal>
    </div>
  );
}

export function Profile() {
  const { ch, crumb } = useChannel();
  const { data, loading, reload } = useApi<any>("/shop/profile");
  const { busy, run } = useAction();
  const [f, setF] = useState<any>(null);
  useEffect(() => {
    if (!data) return;
    setF(ch === "B2B" ? { contactName: data.profile.contact_name, phone: data.profile.phone, businessAddress: data.profile.business_address } : { fullName: data.profile?.full_name ?? "", phone: data.profile?.phone ?? "" });
  }, [data, ch]);
  if (loading || !data || !f) return <Loading />;
  return (
    <div className="max-w-3xl">
      <PageHeader crumbs={[...crumb, "Account"]} title={ch === "B2B" ? "Business Profile" : "Customer Profile"} />
      <Grid cols={2} className="mb-6">
        <Metric label="Orders placed" value={data.stats.orders} tone="muted" />
        <Metric label={ch === "B2B" ? "Total purchases" : "Total spent"} value={money(data.stats.spent)} tone="muted" />
      </Grid>
      <Card title="Details">
        <form className="grid sm:grid-cols-2 gap-4" onSubmit={async (e) => { e.preventDefault(); if (await run(() => api.put("/shop/profile", f), "Profile saved")) reload(); }}>
          <Input label="Email (sign-in)" value={data.email} disabled />
          {ch === "B2B" ? (<>
            <Input label="Registered business name" value={data.profile.business_name} disabled />
            <Input label="Contact person" value={f.contactName} onChange={(e) => setF({ ...f, contactName: e.target.value })} />
            <Input label="Business phone" value={f.phone} onChange={(e) => setF({ ...f, phone: e.target.value })} />
            <Textarea className="sm:col-span-2" label="Business address" value={f.businessAddress} onChange={(e) => setF({ ...f, businessAddress: e.target.value })} />
          </>) : (<>
            <Input label="Full name" value={f.fullName} onChange={(e) => setF({ ...f, fullName: e.target.value })} />
            <Input label="Mobile number" value={f.phone} onChange={(e) => setF({ ...f, phone: e.target.value })} />
          </>)}
          <div className="sm:col-span-2"><Button variant="primary" type="submit" loading={busy}>Save changes</Button></div>
        </form>
      </Card>
      <p className="text-[12px] text-muted mt-4">Your personal information is handled under the Data Privacy Act of 2012 (RA 10173) and is visible only to roles that need it.</p>
    </div>
  );
}

export function Settings() {
  const { ch, crumb } = useChannel();
  const { data, reload } = useApi<any>("/shop/profile");
  const { busy, run } = useAction();
  const [pw, setPw] = useState({ current: "", next: "" });
  const [edit, setEdit] = useState<any>(null);
  return (
    <div className="max-w-3xl space-y-6">
      <PageHeader crumbs={[...crumb, "Account"]} title="Account Settings" />
      {ch === "B2C" && (
        <Card title="Delivery addresses" action={<Button onClick={() => setEdit({ label: "", recipientName: "", phone: "", addressText: "" })}>Add address</Button>}>
          {!data ? <Loading /> : !data.addresses.length ? <Empty>No saved addresses yet.</Empty> : (
            <div className="grid sm:grid-cols-2 gap-3">
              {data.addresses.map((a: any) => (
                <div key={a.address_id} className="border border-line rounded-lg p-4">
                  <p className="font-medium">{a.label ?? "Address"}</p>
                  <p className="text-[12px] text-muted mt-1">{a.recipient_name} • {a.phone}</p><p className="text-[12px] text-muted">{a.address_text}</p>
                  <div className="flex gap-3 mt-3 text-[12px]">
                    <button className="text-ink underline" onClick={() => setEdit({ id: a.address_id, label: a.label ?? "", recipientName: a.recipient_name, phone: a.phone, addressText: a.address_text })}>Edit</button>
                    <button className="text-brand underline" onClick={async () => { if (await run(() => api.del(`/shop/addresses/${a.address_id}`), "Address removed")) reload(); }}>Remove</button>
                  </div>
                </div>
              ))}
            </div>
          )}
        </Card>
      )}
      <Card title="Change password">
        <form className="grid sm:grid-cols-2 gap-4" onSubmit={async (e) => { e.preventDefault(); if (await run(() => api.put("/shop/password", pw), "Password updated")) setPw({ current: "", next: "" }); }}>
          <Input label="Current password" type="password" value={pw.current} onChange={(e) => setPw({ ...pw, current: e.target.value })} />
          <Input label="New password" type="password" minLength={8} value={pw.next} onChange={(e) => setPw({ ...pw, next: e.target.value })} hint="(at least 8 characters)" />
          <div><Button variant="primary" type="submit" loading={busy}>Update password</Button></div>
        </form>
      </Card>
      <Modal open={!!edit} onClose={() => setEdit(null)} title={edit?.id ? "Edit address" : "Add address"}
        footer={<><Button onClick={() => setEdit(null)}>Cancel</Button><Button variant="primary" loading={busy} onClick={async () => {
          const body = { label: edit.label || null, recipientName: edit.recipientName, phone: edit.phone, addressText: edit.addressText };
          if (await run(() => edit.id ? api.put(`/shop/addresses/${edit.id}`, body) : api.post("/shop/addresses", body), "Address saved")) { setEdit(null); reload(); }
        }}>Save address</Button></>}>
        {edit && <div className="space-y-4">
          <Input label="Label" placeholder="Home, Office…" value={edit.label} onChange={(e) => setEdit({ ...edit, label: e.target.value })} />
          <Input label="Recipient name" value={edit.recipientName} onChange={(e) => setEdit({ ...edit, recipientName: e.target.value })} />
          <Input label="Contact number" value={edit.phone} onChange={(e) => setEdit({ ...edit, phone: e.target.value })} />
          <Textarea label="Full address" value={edit.addressText} onChange={(e) => setEdit({ ...edit, addressText: e.target.value })} />
        </div>}
      </Modal>
    </div>
  );
}

export function Notifications() {
  const { base, crumb, refreshNotes } = useChannel();
  const { data, loading, reload } = useApi<any[]>("/shop/notifications");
  const { run } = useAction();
  const navigate = useNavigate();
  return (
    <div className="max-w-3xl">
      <PageHeader crumbs={[...crumb, "Account"]} title="Notifications"
        actions={<Button onClick={async () => { await run(() => api.post("/shop/notifications/read-all")); reload(); refreshNotes(); }}>Mark all as read</Button>} />
      <Card pad={false}>
        {loading && !data ? <Loading /> : !data?.length ? <Empty>You're all caught up.</Empty> : (
          <ul className="divide-y divide-line">
            {data.map((n) => (
              <li key={n.notification_id}>
                <button className="w-full text-left px-6 py-4 hover:bg-paper flex gap-3" onClick={() => n.link && navigate(n.link.replace(/^\/orders/, `${base}/orders`).replace(/^\/b2b\/status/, "/b2b/status"))}>
                  <span className={cx("size-2 rounded-full mt-1.5 shrink-0", n.is_read ? "bg-line" : "bg-brand")} />
                  <span className="flex-1"><span className="font-medium block">{n.title}</span><span className="text-muted text-[13px]">{n.body}</span></span>
                  <span className="text-[12px] text-muted whitespace-nowrap">{dateTime(n.created_at)}</span>
                </button>
              </li>
            ))}
          </ul>
        )}
      </Card>
    </div>
  );
}

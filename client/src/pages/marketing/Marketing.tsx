import { useState, type ReactNode } from "react";
import { useNavigate } from "react-router-dom";
import { Button, ButtonLink, Card, FilterBar, Grid, Input, Loading, Metric, PageHeader, Select, Table } from "../../components/ui";
import { BarCompare, LineTrend, SERIES, ShareBar } from "../../components/charts";
import { qs } from "../../lib/api";
import { useApi } from "../../lib/useApi";
import { ORDER_STATUS, date, dateTime, money, money0, num, pct } from "../../lib/format";

const CRUMB = ["Marketing", "Read-only intelligence"];
const SUB = "Aggregated data only  •  No customer PII  •  No order, payment, inventory or account operations";

/** Shared date-range / channel filter for every analytics page. */
function useRange(withChannel = true) {
  const y = new Date().getFullYear();
  const [f, setF] = useState({ from: `${y}-01-01`, to: new Date().toISOString().slice(0, 10), channel: "all" });
  const [applied, setApplied] = useState(f);
  const bar = (
    <FilterBar onApply={() => setApplied(f)}>
      <Input label="From" type="date" value={f.from} onChange={(e) => setF({ ...f, from: e.target.value })} />
      <Input label="To" type="date" value={f.to} onChange={(e) => setF({ ...f, to: e.target.value })} />
      {withChannel ? (
        <Select label="Channel" value={f.channel} onChange={(e) => setF({ ...f, channel: e.target.value })}>
          <option value="all">All channels</option><option value="B2C">B2C retail</option><option value="B2B">B2B wholesale</option>
        </Select>
      ) : <div />}
    </FilterBar>
  );
  return { q: qs(applied), applied, bar };
}

const delta = (a: number, b: number, label = "vs previous year") => {
  const d = pct(a, b);
  return <span className={d >= 0 ? "text-ok" : "text-brand"}>{d >= 0 ? "↑" : "↓"} {Math.abs(d).toFixed(1)}% {label}</span>;
};

function Page({ title, children, actions }: { title: string; children: ReactNode; actions?: ReactNode }) {
  return <><PageHeader crumbs={CRUMB} title={title} subtitle={SUB} actions={actions} />{children}</>;
}

export function Dashboard() {
  const { q, bar } = useRange();
  const { data, loading } = useApi<any>(`/marketing/dashboard${q}`);
  const navigate = useNavigate();
  return (
    <Page title="Marketing Dashboard" actions={<ButtonLink to="/marketing/report">Preview analytical report</ButtonLink>}>
      {bar}
      {loading || !data ? <Loading /> : <>
        <Grid className="mb-6">
          <Metric label="Net sales revenue" value={money0(data.current.revenue)} note={delta(data.current.revenue, data.previous.revenue)} />
          <Metric label="Orders" value={num(data.current.orders)} note={delta(data.current.orders, data.previous.orders)} />
          <Metric label="Average order value" value={money(data.current.aov)} note={delta(data.current.aov, data.previous.aov)} />
          <Metric label="Active customers" value={num(data.current.customers)} note="Aggregated unique accounts" />
        </Grid>
        <Card title="Revenue trend" className="mb-6">
          <p className="text-[12px] text-muted mb-3">Monthly net sales  •  Red: B2C  /  Charcoal: B2B</p>
          <LineTrend data={data.trend.map((t: any) => ({ label: t.label, B2C: t.b2c, B2B: t.b2b }))} />
        </Card>
        <Grid cols={2}>
          <Card title="Two channels. One clear view.">
            <ShareBar parts={[{ label: "Wholesale (B2B)", value: data.share.b2b, color: SERIES.B2B }, { label: "Retail (B2C)", value: data.share.b2c, color: SERIES.B2C }]} />
            <Button className="mt-5" onClick={() => navigate("/marketing/comparison")}>View revenue comparison</Button>
          </Card>
          <Card title={data.top ? `${data.top.name} leads sales` : "Top product"}>
            <p className="text-muted">{data.top ? `${money0(data.top.revenue)} in revenue across both channels.` : "No sales in this range."}</p>
            <Button className="mt-5" onClick={() => navigate("/marketing/products")}>View product performance</Button>
          </Card>
        </Grid>
      </>}
    </Page>
  );
}

export function Sales() {
  const { q, bar } = useRange();
  const { data, loading } = useApi<any>(`/marketing/sales${q}`);
  return (
    <Page title="Sales Overview">
      {bar}
      {loading || !data ? <Loading /> : <>
        <Grid className="mb-6">
          <Metric label="Revenue" value={money0(data.kpis.revenue)} tone="muted" />
          <Metric label="Orders" value={num(data.kpis.orders)} tone="muted" />
          <Metric label="Completed (paid)" value={num(data.kpis.completed)} tone="muted" />
          <Metric label="Average order value" value={money(data.kpis.aov)} tone="muted" />
        </Grid>
        <Card title="Monthly revenue by channel" className="mb-6"><BarCompare stacked data={data.monthly.map((m: any) => ({ label: m.label.slice(0, 3), B2C: m.b2c ?? 0, B2B: m.b2b ?? 0 }))} /></Card>
        <Grid cols={2}>
          <Card title="Revenue by category"><Table rowKey={(r: any) => r.category} rows={data.byCategory} cols={[
            { key: "c", label: "Category", render: (r: any) => r.category }, { key: "r", label: "Revenue (ex. delivery)", render: (r: any) => money0(r.revenue) }]} /></Card>
          <Card title="Monthly summary"><Table rowKey={(r: any) => r.label} rows={data.monthly} cols={[
            { key: "m", label: "Month", render: (r: any) => r.label }, { key: "o", label: "Orders", render: (r: any) => r.orders }, { key: "r", label: "Revenue", render: (r: any) => money0(r.revenue) }]} /></Card>
        </Grid>
      </>}
    </Page>
  );
}

export function ChannelAnalytics({ channel }: { channel: "B2B" | "B2C" }) {
  const { q, bar } = useRange(false);
  const { data, loading } = useApi<any>(`/marketing/channel/${channel}${q}`);
  return (
    <Page title={`${channel} Analytics`}>
      {bar}
      {loading || !data ? <Loading /> : <>
        <Grid className="mb-6">
          <Metric label={`${channel} revenue`} value={money0(data.kpis.revenue)} note={delta(data.kpis.revenue, data.previous.revenue)} />
          <Metric label="Orders" value={num(data.kpis.orders)} note={delta(data.kpis.orders, data.previous.orders)} />
          <Metric label="Average order value" value={money(data.kpis.aov)} note={delta(data.kpis.aov, data.previous.aov)} />
          <Metric label={channel === "B2B" ? "Ordering partners" : "Buying customers"} value={num(data.kpis.customers)} note="Aggregated count" tone="muted" />
        </Grid>
        <Card title="Monthly revenue" className="mb-6"><BarCompare keys={[channel]} data={data.monthly.map((m: any) => ({ label: m.label, [channel]: m.revenue }))} /></Card>
        <Grid cols={2}>
          <Card title="Top products"><Table rowKey={(r: any) => r.name + r.unit} rows={data.products} cols={[
            { key: "n", label: "Product", render: (r: any) => r.name }, { key: "u", label: "Units sold", render: (r: any) => `${num(r.units)} × ${r.unit}` }, { key: "r", label: "Revenue", render: (r: any) => money0(r.revenue) }]} /></Card>
          <Card title="Payment method mix"><Table rowKey={(r: any) => r.name} rows={data.methods} cols={[
            { key: "n", label: "Method", render: (r: any) => r.name }, { key: "c", label: "Orders", render: (r: any) => num(r.n) },
            { key: "s", label: "Share", render: (r: any) => `${Math.round((r.n / Math.max(1, data.methods.reduce((s: number, x: any) => s + x.n, 0))) * 100)}%` }]} /></Card>
        </Grid>
      </>}
    </Page>
  );
}

export function Comparison() {
  const { q, bar } = useRange(false);
  const { data, loading } = useApi<any>(`/marketing/comparison${q}`);
  return (
    <Page title="Revenue Comparison">
      {bar}
      {loading || !data ? <Loading /> : <>
        <Grid cols={2} className="mb-6">
          {(["B2C", "B2B"] as const).map((ch) => {
            const k = data[ch.toLowerCase()];
            return (
              <Card key={ch} title={ch === "B2C" ? "Retail (B2C)" : "Wholesale (B2B)"}>
                <p className="text-[32px] font-semibold" style={{ color: SERIES[ch] }}>{money0(k.revenue)}</p>
                <div className="grid grid-cols-3 gap-3 mt-4 text-[13px]">
                  <div><p className="text-muted text-[12px]">Orders</p><p className="font-medium">{num(k.orders)}</p></div>
                  <div><p className="text-muted text-[12px]">Avg. order</p><p className="font-medium">{money0(k.aov)}</p></div>
                  <div><p className="text-muted text-[12px]">Accounts</p><p className="font-medium">{num(k.customers)}</p></div>
                </div>
              </Card>
            );
          })}
        </Grid>
        <Card title="Revenue share" className="mb-6"><ShareBar parts={[{ label: "B2C", value: data.b2c.revenue, color: SERIES.B2C }, { label: "B2B", value: data.b2b.revenue, color: SERIES.B2B }]} /></Card>
        <Card title="Quarterly comparison"><BarCompare data={data.quarterly.map((r: any) => ({ label: r.label, B2C: r.b2c, B2B: r.b2b }))} /></Card>
      </>}
    </Page>
  );
}

export function Products() {
  const { q, bar } = useRange();
  const { data, loading } = useApi<any[]>(`/marketing/products${q}`);
  return (
    <Page title="Product Performance">
      {bar}
      {loading || !data ? <Loading /> : <>
        <Card title="Top 8 by revenue" className="mb-6"><BarCompare stacked data={data.slice(0, 8).map((p) => ({ label: p.name.split(" ").slice(0, 2).join(" "), B2C: p.b2c_revenue ?? 0, B2B: p.b2b_revenue ?? 0 }))} /></Card>
        <Card title="All products"><Table rowKey={(r: any) => r.sku} rows={data} cols={[
          { key: "r", label: "#", render: (r: any) => data.indexOf(r) + 1 },
          { key: "n", label: "Product", render: (r: any) => <span className="font-medium">{r.name}</span> }, { key: "s", label: "SKU", render: (r: any) => r.sku },
          { key: "o", label: "Orders", render: (r: any) => num(r.orders) }, { key: "c", label: "B2C revenue", render: (r: any) => money0(r.b2c_revenue) },
          { key: "b", label: "B2B revenue", render: (r: any) => money0(r.b2b_revenue) }, { key: "t", label: "Total", render: (r: any) => <span className="font-medium">{money0(r.revenue)}</span> }]} /></Card>
      </>}
    </Page>
  );
}

export function Trends() {
  const { q, bar } = useRange();
  const { data, loading } = useApi<any>(`/marketing/trends${q}`);
  return (
    <Page title="Sales Trends">
      {bar}
      {loading || !data ? <Loading /> : <>
        <Card title="Weekly revenue" className="mb-6"><LineTrend keys={["Revenue"]} data={data.weekly.map((w: any) => ({ label: w.label, Revenue: w.revenue }))} /></Card>
        <Card title="Weekly orders" className="mb-6"><LineTrend keys={["Orders"]} money={false} data={data.weekly.map((w: any) => ({ label: w.label, Orders: w.orders }))} height={220} /></Card>
        <Card title="Orders by day of week"><BarCompare keys={["Orders"]} money={false} data={data.weekday.map((d: any) => ({ label: d.label, Orders: d.orders }))} height={240} /></Card>
      </>}
    </Page>
  );
}

export function Customers() {
  const { q, bar } = useRange();
  const { data, loading } = useApi<any>(`/marketing/customers${q}`);
  return (
    <Page title="Customer Statistics">
      {bar}
      {loading || !data ? <Loading /> : <>
        <Grid className="mb-6">
          <Metric label="Retail accounts" value={num(data.totals.b2c_accounts)} tone="muted" />
          <Metric label="Approved partners" value={num(data.totals.b2b_partners)} tone="muted" />
          <Metric label="Active buyers in range" value={num(data.repeat.active)} tone="muted" />
          <Metric label="Repeat buyers" value={`${Math.round((data.repeat.repeat / Math.max(1, data.repeat.active)) * 100)}%`} note={`${data.repeat.repeat} accounts ordered more than once`} />
        </Grid>
        <Grid cols={2}>
          <Card title="New sign-ups per month"><BarCompare money={false} data={data.signups.map((s: any) => ({ label: s.label, B2C: s.b2c, B2B: s.b2b }))} height={240} /></Card>
          <Card title="Purchase frequency"><Table rowKey={(r: any) => r.bucket} rows={data.frequency} cols={[{ key: "b", label: "Orders per account", render: (r: any) => r.bucket }, { key: "c", label: "Accounts", render: (r: any) => num(r.customers) }]} /></Card>
        </Grid>
        <p className="text-[12px] text-muted mt-6">Counts only. Names, emails and addresses are never shown to Marketing (Data Privacy Act of 2012).</p>
      </>}
    </Page>
  );
}

export function OrderStats() {
  const { q, bar } = useRange();
  const { data, loading } = useApi<any>(`/marketing/orders${q}`);
  return (
    <Page title="Order Statistics">
      {bar}
      {loading || !data ? <Loading /> : <>
        <Grid className="mb-6">
          <Metric label="Orders" value={num(data.summary.total)} tone="muted" />
          <Metric label="Completion rate" value={`${Math.round((data.summary.completed / Math.max(1, data.summary.total)) * 100)}%`} tone="muted" />
          <Metric label="Cancellation rate" value={`${((data.summary.cancelled / Math.max(1, data.summary.total)) * 100).toFixed(1)}%`} tone="muted" />
          <Metric label="Avg. hours to deliver" value={num(data.summary.avg_hours_to_deliver, 1)} tone="muted" />
        </Grid>
        <Grid cols={2}>
          <Card title="Orders by status"><BarCompare keys={["Orders"]} money={false} data={data.byStatus.map((s: any) => ({ label: ORDER_STATUS[s.status]?.split(" ")[0], Orders: s.n }))} height={240} /></Card>
          <Card title="By channel"><Table rowKey={(r: any) => r.channel} rows={data.byChannel} cols={[{ key: "c", label: "Channel", render: (r: any) => r.channel }, { key: "n", label: "Orders", render: (r: any) => num(r.n) }, { key: "x", label: "Cancelled", render: (r: any) => num(r.cancelled) }]} /></Card>
        </Grid>
      </>}
    </Page>
  );
}

/** Report Preview + Printable Analytical Report. */
export function Report({ printable }: { printable?: boolean }) {
  const { q, applied, bar } = useRange();
  const { data, loading } = useApi<any>(`/marketing/report${q}`);
  const navigate = useNavigate();
  return (
    <>
      <PageHeader crumbs={CRUMB} title={printable ? "Printable Analytical Report" : "Report Preview"} subtitle={SUB}
        actions={printable ? <><Button onClick={() => navigate("/marketing/report")}>Back</Button><Button variant="primary" onClick={() => window.print()}>Print / Save as PDF</Button></> : <ButtonLink variant="primary" to="/marketing/report/print">Open printable report</ButtonLink>} />
      {!printable && bar}
      {loading || !data ? <Loading /> : (
        <div className="bg-white border border-line rounded-xl p-6 sm:p-10 print-area space-y-6">
          <div>
            <p className="text-[20px] font-bold">Metro Kitchen Innovations Inc. — Sales Analytical Report</p>
            <p className="text-muted text-[12px]">{date(applied.from)} to {date(applied.to)}  •  Channel: {applied.channel === "all" ? "All" : applied.channel}  •  Generated {dateTime(data.generatedAt)}</p>
          </div>
          <Grid>
            <Metric label="Net sales" value={money0(data.current.revenue)} note={delta(data.current.revenue, data.previous.revenue)} />
            <Metric label="Orders" value={num(data.current.orders)} note={delta(data.current.orders, data.previous.orders)} />
            <Metric label="B2C revenue" value={money0(data.b2c.revenue)} tone="muted" />
            <Metric label="B2B revenue" value={money0(data.b2b.revenue)} tone="muted" />
          </Grid>
          <div>
            <h3 className="font-semibold text-[16px] mb-2">Top products</h3>
            <Table rowKey={(r: any) => r.name} rows={data.products} cols={[
              { key: "i", label: "#", render: (r: any) => data.products.indexOf(r) + 1 }, { key: "n", label: "Product", render: (r: any) => r.name },
              { key: "o", label: "Orders", render: (r: any) => num(r.orders) }, { key: "r", label: "Revenue", render: (r: any) => money0(r.revenue) }]} />
          </div>
          <div className="text-[13px] text-muted leading-relaxed">
            <h3 className="font-semibold text-[16px] text-ink mb-2">Summary</h3>
            Net sales {pct(data.current.revenue, data.previous.revenue) >= 0 ? "grew" : "declined"} {Math.abs(pct(data.current.revenue, data.previous.revenue)).toFixed(1)}% against the same period last year.
            Wholesale contributed {Math.round((data.b2b.revenue / Math.max(1, data.b2b.revenue + data.b2c.revenue)) * 100)}% of revenue and retail {Math.round((data.b2c.revenue / Math.max(1, data.b2b.revenue + data.b2c.revenue)) * 100)}%.
            {data.products[0] && ` ${data.products[0].name} was the top product.`}
          </div>
          <p className="text-[11px] text-muted">Aggregated figures only. Contains no customer personal information.</p>
        </div>
      )}
    </>
  );
}

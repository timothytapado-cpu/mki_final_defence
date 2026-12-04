import { useEffect, useMemo, useState } from "react";
import { Link, useNavigate, useParams, useSearchParams } from "react-router-dom";
import { Badge, Button, ButtonLink, Card, Empty, FilterBar, Input, Loading, PageHeader, ProductImage, Select, Stepper, Table, useAction } from "../../components/ui";
import { api, qs } from "../../lib/api";
import { useApi } from "../../lib/useApi";
import { money, num } from "../../lib/format";
import { priceNote, useChannel } from "./common";

function stockLabel(p: any) {
  if (p.available_units <= 0) return <Badge tone="red">Out of stock</Badge>;
  if (p.stock_quantity <= p.low_stock_threshold) return <Badge tone="amber">Limited stock</Badge>;
  return <Badge tone="green">In stock</Badge>;
}

/** Product Catalog, Search Results and Category Listing (B2C) / Wholesale Catalog (B2B). */
export function Catalog() {
  const { ch, base, crumb } = useChannel();
  const [sp, setSp] = useSearchParams();
  const [search, setSearch] = useState(sp.get("search") ?? "");
  const [category, setCategory] = useState(sp.get("category") ?? "");
  const [sort, setSort] = useState(sp.get("sort") ?? "featured");
  useEffect(() => { setSearch(sp.get("search") ?? ""); setCategory(sp.get("category") ?? ""); }, [sp]);
  const page = Number(sp.get("page") ?? 1);
  const cats = useApi<any[]>("/shop/catalog/categories");
  const list = useApi<any>(`/shop/catalog${qs({ search: sp.get("search"), category: sp.get("category"), sort: sp.get("sort"), page, pageSize: ch === "B2B" ? 50 : 12 })}`);
  const catName = cats.data?.find((c) => String(c.category_id) === sp.get("category"))?.name;
  const navigate = useNavigate();
  const title = sp.get("search") ? `Search results for “${sp.get("search")}”` : catName ? catName : ch === "B2B" ? "Wholesale Catalog" : "Product Catalog";
  const pages = list.data ? Math.max(1, Math.ceil(list.data.total / list.data.pageSize)) : 1;

  return (
    <>
      <PageHeader crumbs={[...crumb, sp.get("search") ? "Search" : catName ? "Category" : "Catalog"]} title={title}
        subtitle={ch === "B2B" ? "Wholesale prices shown before VAT. Minimum order quantities apply per SKU. Retail prices are not available in this workspace." : undefined} />
      <FilterBar onApply={() => setSp(qs({ search, category, sort }).slice(1))}>
        <Input label="Search products" placeholder={ch === "B2B" ? "SKU or product name" : "Search products"} value={search} onChange={(e) => setSearch(e.target.value)} />
        <Select label="Category" value={category} onChange={(e) => setCategory(e.target.value)}>
          <option value="">All products</option>
          {cats.data?.map((c) => <option key={c.category_id} value={c.category_id}>{c.name} ({c.product_count})</option>)}
        </Select>
        <Select label="Sort by" value={sort} onChange={(e) => setSort(e.target.value)}>
          <option value="featured">Featured</option><option value="price_asc">Price: low to high</option>
          <option value="price_desc">Price: high to low</option><option value="name">Name A–Z</option>
        </Select>
      </FilterBar>

      {ch === "B2C" && cats.data && !sp.get("search") && (
        <div className="flex gap-2 flex-wrap mb-6">
          <Link to={`${base}/catalog`} className={`px-3 h-8 leading-8 rounded-full border text-[12px] ${!sp.get("category") ? "bg-ink text-white border-ink" : "bg-white border-line"}`}>All</Link>
          {cats.data.map((c) => (
            <Link key={c.category_id} to={`${base}/catalog?category=${c.category_id}`}
              className={`px-3 h-8 leading-8 rounded-full border text-[12px] ${sp.get("category") === String(c.category_id) ? "bg-ink text-white border-ink" : "bg-white border-line"}`}>{c.name}</Link>
          ))}
        </div>
      )}

      {list.loading && !list.data ? <Loading /> : !list.data?.items.length ? (
        <Card><Empty action={<ButtonLink to={`${base}/catalog`}>Clear filters</ButtonLink>}>No products match your search.</Empty></Card>
      ) : ch === "B2C" ? (
        <>
          <h2 className="text-[20px] sm:text-[22px] font-semibold mb-4">A little Tokyo for every kitchen.</h2>
          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            {list.data.items.map((p: any) => <ProductCard key={p.offer_id} p={p} base={base} />)}
          </div>
          <div className="flex items-center gap-3 text-[12px] text-muted mt-6">
            <span>Showing {(page - 1) * list.data.pageSize + 1}–{Math.min(page * list.data.pageSize, list.data.total)} of {list.data.total} retail products</span>
            {page > 1 && <button className="text-ink" onClick={() => { sp.set("page", String(page - 1)); setSp(sp); }}>Previous</button>}
            {Array.from({ length: pages }, (_, i) => (
              <button key={i} className={i + 1 === page ? "text-brand font-semibold" : "text-ink"} onClick={() => { sp.set("page", String(i + 1)); setSp(sp); }}>{i + 1}</button>
            ))}
            {page < pages && <button className="text-ink" onClick={() => { sp.set("page", String(page + 1)); setSp(sp); }}>Next</button>}
          </div>
        </>
      ) : (
        <Card title="Wholesale products" pad>
          <Table rowKey={(r: any) => r.offer_id} rows={list.data.items} onRow={(r: any) => navigate(`${base}/catalog/${r.offer_id}`)} cols={[
            { key: "sku", label: "SKU", render: (r: any) => <span className="font-medium">{r.sku}</span> },
            { key: "name", label: "Finished product", render: (r: any) => <span>{r.name} <span className="text-muted">/ {r.category}</span></span> },
            { key: "unit", label: "Pack", render: (r: any) => r.unit_name },
            { key: "price", label: "Wholesale price", render: (r: any) => `${money(r.unit_price)} / ${r.unit_name.split(" ").slice(-1)[0]}` },
            { key: "moq", label: "Minimum order", render: (r: any) => `MOQ ${num(r.min_order_qty)}` },
            { key: "stock", label: "Availability", render: stockLabel },
          ]} />
        </Card>
      )}
    </>
  );
}

function ProductCard({ p, base }: { p: any; base: string }) {
  return (
    <div className="bg-white border border-line rounded-xl p-4 flex flex-col">
      <Link to={`${base}/catalog/${p.offer_id}`}><ProductImage src={p.image_url} name={p.name} className="h-44 rounded-lg" /></Link>
      <p className="text-[11px] tracking-wide text-muted mt-4 uppercase">{p.category}</p>
      <Link to={`${base}/catalog/${p.offer_id}`} className="text-[16px] font-semibold mt-2 hover:text-brand">{p.name}</Link>
      <p className="text-[12px] text-muted mt-1">{p.unit_name}</p>
      <p className="text-[22px] font-semibold mt-3">{money(p.unit_price)}</p>
      <div className="flex items-center justify-between mt-1"><p className="text-[11px] text-muted">VAT included</p>{stockLabel(p)}</div>
      <ButtonLink to={`${base}/catalog/${p.offer_id}`} className="mt-4 self-start">View product</ButtonLink>
    </div>
  );
}

export function ProductDetails() {
  const { id } = useParams();
  const { ch, base, crumb, refreshCart } = useChannel();
  const { data, loading, error } = useApi<any>(`/shop/catalog/${id}`);
  const [qty, setQty] = useState(1);
  const { busy, run } = useAction();
  const navigate = useNavigate();
  useEffect(() => { if (data) setQty(Math.max(1, data.item.min_order_qty)); }, [data]);
  if (loading) return <Loading />;
  if (error || !data) return <Card><Empty action={<ButtonLink to={`${base}/catalog`}>Back to catalog</ButtonLink>}>{error ?? "Product not found."}</Empty></Card>;
  const p = data.item;
  const add = async (go?: boolean) => {
    const r = await run(() => api.post("/shop/cart", { offerId: p.offer_id, quantity: qty }), `${p.name} added to cart`);
    if (r) { refreshCart(); if (go) navigate(`${base}/cart`); }
  };
  return (
    <>
      <PageHeader crumbs={[...crumb, p.category]} title={p.name} />
      <div className="grid lg:grid-cols-[minmax(0,610px)_1fr] gap-6">
        <ProductImage src={p.image_url} name={p.name} className="h-72 sm:h-[460px] rounded-xl" />
        <Card>
          <p className="text-[11px] tracking-wide text-muted uppercase">{p.category}  •  {p.sku}</p>
          <h2 className="text-[22px] font-semibold mt-2">{p.name}</h2>
          <p className="text-muted mt-3">{p.description}</p>
          <p className="text-[30px] font-semibold mt-6">{money(p.unit_price)} <span className="text-[14px] text-muted font-normal">/ {p.unit_name}</span></p>
          <p className="text-[12px] text-muted">{priceNote(ch)}{ch === "B2B" && `  •  Minimum order ${num(p.min_order_qty)} × ${p.unit_name}`}</p>
          <div className="mt-4">{stockLabel(p)} <span className="text-[12px] text-muted ml-2">{num(p.available_units)} {p.unit_name} available</span></div>
          <div className="mt-6 flex items-center gap-3 flex-wrap">
            <Stepper value={qty} onChange={setQty} min={ch === "B2B" ? p.min_order_qty : 1} />
            <Button variant="primary" loading={busy} disabled={p.available_units < qty || qty <= 0} onClick={() => add(false)}>Add to cart</Button>
            <Button loading={busy} disabled={p.available_units < qty || qty <= 0} onClick={() => add(true)}>Buy now</Button>
          </div>
          <p className="text-[12px] text-muted mt-6">{ch === "B2B" ? "Delivered by MKI's private fleet. Payment by cash or cheque after delivery, or bank transfer." : "Pay by GCash, Maya, bank transfer or cash on delivery."}</p>
        </Card>
      </div>
      {data.related.length > 0 && (
        <>
          <h3 className="text-[20px] font-semibold mt-10 mb-4">More from {p.category}</h3>
          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">{data.related.map((r: any) => <ProductCard key={r.offer_id} p={r} base={base} />)}</div>
        </>
      )}
    </>
  );
}

/** B2B Quick Order Interface: type quantities for many SKUs and send them to the bulk cart. */
export function QuickOrder() {
  const { base, crumb, refreshCart } = useChannel();
  const [search, setSearch] = useState("");
  const [applied, setApplied] = useState("");
  const list = useApi<any>(`/shop/catalog${qs({ search: applied, pageSize: 100 })}`);
  const [qty, setQty] = useState<Record<number, number>>({});
  const { busy, run } = useAction();
  const navigate = useNavigate();
  const chosen = useMemo(() => Object.entries(qty).filter(([, v]) => v > 0), [qty]);
  return (
    <>
      <PageHeader crumbs={crumb} title="Quick Order Interface" subtitle="Approved account  •  Enter quantities for several SKUs, then review them in the bulk cart." />
      <FilterBar onApply={() => setApplied(search)}>
        <Input className="sm:col-span-2" label="Search wholesale SKUs" placeholder="Enter SKU or product" value={search} onChange={(e) => setSearch(e.target.value)} />
      </FilterBar>
      <h2 className="text-[22px] font-semibold mb-2">Fast entry. Fewer steps.</h2>
      <p className="text-[12px] text-muted mb-4">Wholesale prices shown before VAT. MOQ applies per SKU. Retail prices are not available in this workspace.</p>
      <Card title="Wholesale products">
        {list.loading && !list.data ? <Loading /> : (
          <Table rowKey={(r: any) => r.offer_id} rows={list.data?.items ?? []} cols={[
            { key: "sku", label: "SKU", render: (r: any) => <span className="font-medium">{r.sku}</span> },
            { key: "name", label: "Finished product", render: (r: any) => `${r.name} / ${r.unit_name}` },
            { key: "price", label: "Wholesale price", render: (r: any) => money(r.unit_price) },
            { key: "moq", label: "Minimum order", render: (r: any) => `MOQ ${num(r.min_order_qty)}` },
            { key: "qty", label: "Quantity", render: (r: any) => <Stepper value={qty[r.offer_id] ?? 0} step={1} onChange={(n) => setQty({ ...qty, [r.offer_id]: n })} /> },
          ]} />
        )}
      </Card>
      <div className="flex items-center gap-4 mt-6 flex-wrap">
        <Button variant="primary" disabled={!chosen.length} loading={busy} onClick={async () => {
          const r = await run(() => api.post("/shop/cart/bulk", { lines: chosen.map(([k, v]) => ({ offerId: Number(k), quantity: v })) }), "Added to bulk cart");
          if (r) { refreshCart(); navigate(`${base}/cart`); }
        }}>Review bulk cart</Button>
        <span className="text-[12px] text-muted">{chosen.length} SKU(s) selected</span>
      </div>
    </>
  );
}

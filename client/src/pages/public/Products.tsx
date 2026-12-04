import { useEffect, useState } from "react";
import { Link, useParams } from "react-router-dom";
import { Badge, ButtonLink, Empty, Loading, ProductImage } from "../../components/ui";
import { qs } from "../../lib/api";
import { useApi } from "../../lib/useApi";
import { money } from "../../lib/format";
import { homeFor, useAuth } from "../../lib/auth";

function stockBadge(p: any) {
  if (p.available_units <= 0) return <Badge tone="red">Out of stock</Badge>;
  if (p.stock_quantity <= p.low_stock_threshold) return <Badge tone="amber">Limited stock</Badge>;
  return <Badge tone="green">In stock</Badge>;
}

/** Retail catalog anyone can browse without signing in (shown on the landing page). */
export function PublicCatalog() {
  const [search, setSearch] = useState("");
  const [applied, setApplied] = useState("");
  const [category, setCategory] = useState("");
  const [page, setPage] = useState(1);
  const cats = useApi<any[]>("/shop/public/catalog/categories");
  const list = useApi<any>(`/shop/public/catalog${qs({ search: applied || undefined, category: category || undefined, page, pageSize: 12 })}`);
  const pages = list.data ? Math.max(1, Math.ceil(list.data.total / list.data.pageSize)) : 1;
  const chip = (active: boolean) => `px-3 h-8 leading-8 rounded-full border text-[12px] ${active ? "bg-ink text-white border-ink" : "bg-white border-line hover:border-ink"}`;

  return (
    <section id="products" className="scroll-mt-6">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div>
          <h2 className="text-[26px] sm:text-[30px] font-bold">Browse our products</h2>
          <p className="text-muted mt-2">Top Tokyo Grocers retail prices, VAT included. Log in when you're ready to order.</p>
        </div>
        <form className="flex gap-2 w-full sm:w-auto" onSubmit={(e) => { e.preventDefault(); setApplied(search.trim()); setPage(1); }}>
          <input value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Search products"
            className="h-10 px-3 rounded-md border border-line bg-white text-[13px] flex-1 sm:w-64 outline-none focus:border-ink" />
          <button className="h-10 px-4 rounded-md border border-line bg-white text-[13px] hover:border-ink">Search</button>
        </form>
      </div>

      <div className="flex gap-2 flex-wrap mt-5">
        <button className={chip(!category)} onClick={() => { setCategory(""); setPage(1); }}>All</button>
        {cats.data?.map((c) => (
          <button key={c.category_id} className={chip(category === String(c.category_id))} onClick={() => { setCategory(String(c.category_id)); setPage(1); }}>{c.name}</button>
        ))}
      </div>

      <div className="mt-6">
        {list.loading && !list.data ? <Loading /> : !list.data?.items.length ? (
          <div className="bg-white border border-line rounded-xl"><Empty>No products match your search.</Empty></div>
        ) : (
          <>
            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
              {list.data.items.map((p: any) => (
                <Link key={p.offer_id} to={`/products/${p.offer_id}`} className="bg-white border border-line rounded-xl p-4 flex flex-col hover:border-ink transition-colors">
                  <ProductImage src={p.image_url} name={p.name} className="h-44 rounded-lg" />
                  <p className="text-[11px] tracking-wide text-muted mt-4 uppercase">{p.category}</p>
                  <p className="text-[16px] font-semibold mt-2">{p.name}</p>
                  <p className="text-[12px] text-muted mt-1">{p.unit_name}</p>
                  <div className="flex items-center justify-between mt-auto pt-3">
                    <p className="text-[20px] font-semibold">{money(p.unit_price)}</p>
                    {stockBadge(p)}
                  </div>
                </Link>
              ))}
            </div>
            {pages > 1 && (
              <div className="flex flex-wrap items-center gap-3 text-[13px] text-muted mt-6">
                <span>Showing {(page - 1) * list.data.pageSize + 1}–{Math.min(page * list.data.pageSize, list.data.total)} of {list.data.total}</span>
                {page > 1 && <button className="text-ink" onClick={() => setPage(page - 1)}>Previous</button>}
                {Array.from({ length: pages }, (_, i) => (
                  <button key={i} className={i + 1 === page ? "text-brand font-semibold" : "text-ink"} onClick={() => setPage(i + 1)}>{i + 1}</button>
                ))}
                {page < pages && <button className="text-ink" onClick={() => setPage(page + 1)}>Next</button>}
              </div>
            )}
          </>
        )}
      </div>
    </section>
  );
}

/** Public product page. Ordering needs a retail account, so the button leads to log in. */
export function PublicProduct() {
  const { id } = useParams();
  const { user } = useAuth();
  const { data, loading, error } = useApi<any>(`/shop/public/catalog/${id}`);
  useEffect(() => window.scrollTo(0, 0), [id]);
  if (loading) return <Loading />;
  const back = <ButtonLink to="/#products">Back to products</ButtonLink>;
  if (error || !data) return <div className="max-w-[1312px] mx-auto px-4 sm:px-8 py-10"><Empty action={back}>{error ?? "Product not found."}</Empty></div>;
  const p = data.item;
  const isCustomer = user?.role === "B2C_CUSTOMER";
  return (
    <div className="max-w-[1312px] mx-auto px-4 sm:px-8 py-8 sm:py-12">
      <Link to="/#products" className="text-[13px] text-muted hover:text-ink">← Back to products</Link>
      <div className="grid lg:grid-cols-[minmax(0,610px)_1fr] gap-6 mt-4">
        <ProductImage src={p.image_url} name={p.name} className="h-72 sm:h-[460px] rounded-xl" />
        <div className="bg-white border border-line rounded-xl p-6 sm:p-8">
          <p className="text-[11px] tracking-wide text-muted uppercase">{p.category}</p>
          <h1 className="text-[26px] font-semibold mt-2">{p.name}</h1>
          <p className="text-muted mt-3">{p.description}</p>
          <p className="text-[30px] font-semibold mt-6">{money(p.unit_price)} <span className="text-[14px] text-muted font-normal">/ {p.unit_name}</span></p>
          <p className="text-[12px] text-muted">VAT included</p>
          <div className="mt-4">{stockBadge(p)}</div>
          <div className="mt-6 flex flex-wrap gap-3">
            {isCustomer
              ? <ButtonLink to={`/shop/catalog/${p.offer_id}`} variant="primary">Order this product</ButtonLink>
              : user
                ? <ButtonLink to={homeFor(user)} variant="primary">Go to my workspace</ButtonLink>
                : <>
                    <ButtonLink to={`/login?next=/shop/catalog/${p.offer_id}`} variant="primary">Log in to order</ButtonLink>
                    <ButtonLink to="/register/retail">Create a retail account</ButtonLink>
                  </>}
          </div>
          <p className="text-[12px] text-muted mt-6">Pay by GCash, Maya, bank transfer or cash on delivery.</p>
        </div>
      </div>
      {data.related.length > 0 && (
        <>
          <h2 className="text-[20px] font-semibold mt-10 mb-4">You may also like</h2>
          <div className="grid grid-cols-2 lg:grid-cols-4 gap-5">
            {data.related.map((r: any) => (
              <Link key={r.offer_id} to={`/products/${r.offer_id}`} className="bg-white border border-line rounded-xl p-4 hover:border-ink">
                <ProductImage src={r.image_url} name={r.name} className="h-32 rounded-lg" />
                <p className="font-medium mt-3">{r.name}</p>
                <p className="text-[14px] font-semibold mt-1">{money(r.unit_price)}</p>
              </Link>
            ))}
          </div>
        </>
      )}
    </div>
  );
}

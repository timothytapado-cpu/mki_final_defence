import { useEffect, useState } from "react";
import { Link, useNavigate, useParams } from "react-router-dom";
import { Button, ButtonLink, Card, Empty, ErrorBox, Input, Loading, Notice, PageHeader, ProductImage, Stepper, Textarea, cx, useAction } from "../../components/ui";
import { api, fileToDataUrl } from "../../lib/api";
import { useApi } from "../../lib/useApi";
import { money, num } from "../../lib/format";
import { Totals, useChannel } from "./common";

export function Cart() {
  const { ch, base, crumb, refreshCart } = useChannel();
  const { data, loading, setData } = useApi<any>("/shop/cart");
  const { run } = useAction();
  if (loading && !data) return <Loading />;
  const items = data?.items ?? [];
  const update = async (id: number, quantity: number) => {
    const r = await run(() => quantity > 0 ? api.patch(`/shop/cart/${id}`, { quantity }) : api.del(`/shop/cart/${id}`));
    if (r) { setData(r); refreshCart(); }
  };
  const belowMoq = items.filter((i: any) => i.quantity < i.min_order_qty);
  const overStock = items.filter((i: any) => i.quantity > i.available_units);

  if (!items.length) {
    return (
      <>
        <PageHeader crumbs={[...crumb, "Cart"]} title={ch === "B2B" ? "Bulk Cart" : "Shopping Cart"} />
        <Card>
          <div className="text-center py-12">
            <p className="text-[22px] font-semibold">Your cart is empty.</p>
            <p className="text-muted mt-3">{ch === "B2B" ? "Use the quick order interface or the wholesale catalog to add SKUs." : "Browse our retail favorites and add something delicious."}</p>
            <div className="flex gap-3 justify-center mt-6">
              <ButtonLink variant="primary" to={`${base}/catalog`}>{ch === "B2B" ? "Open wholesale catalog" : "Start shopping"}</ButtonLink>
              {ch === "B2B" && <ButtonLink to="/b2b/quick-order">Quick order</ButtonLink>}
            </div>
          </div>
        </Card>
      </>
    );
  }
  return (
    <>
      <PageHeader crumbs={[...crumb, "Cart"]} title={ch === "B2B" ? "Bulk Cart" : "Shopping Cart"} subtitle={ch === "B2B" ? "Prices are wholesale and exclude VAT. Submitted purchase orders cannot be edited." : "Prices include VAT."} />
      <div className="grid lg:grid-cols-[1fr_360px] gap-6 items-start">
        <Card pad>
          <div className="divide-y divide-line">
            {items.map((i: any) => (
              <div key={i.cart_item_id} className="py-4 first:pt-0 flex gap-4 items-center flex-wrap sm:flex-nowrap">
                <ProductImage src={i.image_url} name={i.name} className="size-20 rounded-lg shrink-0" />
                <div className="flex-1 min-w-[160px]">
                  <Link to={`${base}/catalog/${i.offer_id}`} className="font-semibold hover:text-brand">{i.name}</Link>
                  <p className="text-[12px] text-muted">{i.sku}  •  {i.unit_name}  •  {money(i.unit_price)} each</p>
                  {i.quantity < i.min_order_qty && <p className="text-[12px] text-brand mt-1">Minimum order is {num(i.min_order_qty)}</p>}
                  {i.quantity > i.available_units && <p className="text-[12px] text-brand mt-1">Only {num(i.available_units)} available</p>}
                </div>
                <Stepper value={i.quantity} min={0} onChange={(n) => update(i.cart_item_id, n)} />
                <p className="w-28 text-right font-semibold">{money(i.quantity * (i.unit_price - i.unit_discount))}</p>
                <button className="text-[12px] text-muted hover:text-brand" onClick={() => update(i.cart_item_id, 0)}>Remove</button>
              </div>
            ))}
          </div>
        </Card>
        <Card title="Order summary">
          <Totals t={data} ch={ch} />
          {(belowMoq.length > 0 || overStock.length > 0) && <div className="mt-4"><ErrorBox>Adjust the highlighted quantities before checkout.</ErrorBox></div>}
          <ButtonLink to={`${base}/checkout`} variant="primary" className={cx("w-full mt-5", (belowMoq.length || overStock.length) && "pointer-events-none opacity-50")}>
            {ch === "B2B" ? "Proceed to purchase order" : "Proceed to checkout"}
          </ButtonLink>
          <ButtonLink to={`${base}/catalog`} className="w-full mt-2">Continue shopping</ButtonLink>
        </Card>
      </div>
    </>
  );
}

const METHOD_HELP: Record<string, string> = {
  GCASH: "Send the total to MKI's GCash account 0917 123 4567, then enter the reference number below.",
  MAYA: "Send the total to MKI's Maya account 0918 765 4321, then enter the reference number below.",
  BANK_TRANSFER: "Transfer to BPI 1234-5678-90 (Metro Kitchen Innovations Inc.), then enter the transfer reference.",
  COD: "Pay the rider in cash when your order arrives. Finance records the collection after delivery.",
  CASH_AFTER_DELIVERY: "Pay in cash after delivery, within your approved payment terms.",
  CHEQUE_AFTER_DELIVERY: "Issue a cheque after delivery, within your approved payment terms.",
};

/** Checkout + Payment Method Selection (B2C) / Purchase Order Checkout (B2B). */
export function Checkout() {
  const { ch, base, crumb, refreshCart } = useChannel();
  const cart = useApi<any>("/shop/cart");
  const methods = useApi<any[]>("/shop/payment-methods");
  const profile = useApi<any>("/shop/profile");
  const navigate = useNavigate();
  const [addressId, setAddressId] = useState<number | null>(null);
  const [addr, setAddr] = useState({ recipientName: "", recipientPhone: "", deliveryAddress: "" });
  const [method, setMethod] = useState("");
  const [ref, setRef] = useState("");
  const [proof, setProof] = useState<File | null>(null);
  const [error, setError] = useState<string | null>(null);
  const { busy, run } = useAction();

  useEffect(() => {
    const p = profile.data;
    if (!p) return;
    if (ch === "B2B") setAddr({ recipientName: p.profile.business_name, recipientPhone: p.profile.phone, deliveryAddress: p.profile.business_address });
    else if (p.addresses[0]) pickAddress(p.addresses[0]);
    else setAddr({ recipientName: p.profile?.full_name ?? "", recipientPhone: p.profile?.phone ?? "", deliveryAddress: "" });
  }, [profile.data]); // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => { if (methods.data?.length && !method) setMethod(methods.data[0].code); }, [methods.data, method]);

  function pickAddress(a: any) {
    setAddressId(a.address_id);
    setAddr({ recipientName: a.recipient_name, recipientPhone: a.phone, deliveryAddress: a.address_text });
  }

  if (cart.loading || profile.loading || methods.loading) return <Loading />;
  if (!cart.data?.items.length) return <Card><Empty action={<ButtonLink to={`${base}/catalog`}>Browse products</ButtonLink>}>Your cart is empty.</Empty></Card>;
  const prepaid = ["GCASH", "MAYA", "BANK_TRANSFER"].includes(method);

  const place = async () => {
    setError(null);
    const r = await run(async () => api.post("/shop/orders/checkout", {
      methodCode: method, externalReference: prepaid ? ref : null, addressId, ...addr,
      proofDataUrl: prepaid && proof ? await fileToDataUrl(proof) : null,
    }));
    if (r) { refreshCart(); navigate(`${base}/orders/${r.orderId}/confirmed`); }
    else setError("Please review the details above.");
  };

  return (
    <>
      <PageHeader crumbs={[...crumb, "Checkout"]} title={ch === "B2B" ? "Purchase Order Checkout" : "Checkout"} />
      <div className="grid lg:grid-cols-[1fr_380px] gap-6 items-start">
        <div className="space-y-6">
          <Card title={ch === "B2B" ? "1. Delivery to" : "1. Delivery address"}>
            {ch === "B2C" && profile.data.addresses.length > 0 && (
              <div className="grid sm:grid-cols-2 gap-3 mb-5">
                {profile.data.addresses.map((a: any) => (
                  <button key={a.address_id} type="button" onClick={() => pickAddress(a)}
                    className={cx("text-left border rounded-lg p-4", addressId === a.address_id ? "border-brand bg-rose" : "border-line")}>
                    <p className="font-medium">{a.label ?? "Address"}</p>
                    <p className="text-[12px] text-muted mt-1">{a.recipient_name} • {a.phone}</p>
                    <p className="text-[12px] text-muted">{a.address_text}</p>
                  </button>
                ))}
                <button type="button" onClick={() => { setAddressId(null); setAddr({ ...addr, deliveryAddress: "" }); }}
                  className={cx("text-left border rounded-lg p-4 border-dashed", addressId === null ? "border-brand" : "border-line")}>+ Deliver to a new address</button>
              </div>
            )}
            <div className="grid sm:grid-cols-2 gap-4">
              <Input label={ch === "B2B" ? "Receiving business" : "Recipient name"} value={addr.recipientName} disabled={ch === "B2B"} onChange={(e) => { setAddressId(null); setAddr({ ...addr, recipientName: e.target.value }); }} />
              <Input label="Contact number" value={addr.recipientPhone} onChange={(e) => { setAddressId(null); setAddr({ ...addr, recipientPhone: e.target.value }); }} />
              <Textarea className="sm:col-span-2" label="Delivery address" value={addr.deliveryAddress} onChange={(e) => { setAddressId(null); setAddr({ ...addr, deliveryAddress: e.target.value }); }} />
            </div>
            {ch === "B2B" && <p className="text-[12px] text-muted mt-3">Delivered by MKI's private fleet. Third-party couriers and live GPS tracking are outside this system's scope.</p>}
          </Card>

          <Card title="2. Payment method">
            <div className="grid sm:grid-cols-2 gap-3">
              {methods.data!.map((m) => (
                <button key={m.code} type="button" onClick={() => setMethod(m.code)}
                  className={cx("text-left border rounded-lg p-4", method === m.code ? "border-brand bg-rose" : "border-line hover:border-ink/30")}>
                  <p className="font-medium">{m.name}</p>
                  <p className="text-[12px] text-muted mt-1">{["GCASH", "MAYA"].includes(m.code) ? "E-wallet • pay now" : m.code === "BANK_TRANSFER" ? "E-bank • pay now" : "Pay on/after delivery"}</p>
                </button>
              ))}
            </div>
            {method && <Notice>{METHOD_HELP[method]}</Notice>}
            {prepaid && (
              <div className="grid sm:grid-cols-2 gap-4 mt-4">
                <Input label="Payment reference number" required value={ref} onChange={(e) => setRef(e.target.value)} placeholder="e.g. 7012 345 678" />
                <label className="block">
                  <span className="block text-[13px] font-medium mb-1.5">Proof of payment <span className="text-muted font-normal">(optional screenshot)</span></span>
                  <input type="file" accept="image/png,image/jpeg" onChange={(e) => setProof(e.target.files?.[0] ?? null)}
                    className="block w-full text-[13px] file:mr-3 file:h-9 file:px-3 file:rounded-md file:border file:border-line file:bg-white" />
                </label>
                <p className="sm:col-span-2 text-[12px] text-muted">Finance verifies your payment before the order is dispatched. Payment verification is separate from order confirmation.</p>
              </div>
            )}
          </Card>
        </div>

        <Card title="Order summary">
          <div className="space-y-2 mb-4 text-[13px]">
            {cart.data.items.map((i: any) => (
              <div key={i.cart_item_id} className="flex justify-between gap-3"><span>{num(i.quantity)} × {i.name} <span className="text-muted">({i.unit_name})</span></span><span>{money(i.quantity * i.unit_price)}</span></div>
            ))}
          </div>
          <Totals t={cart.data} ch={ch} />
          {error && <div className="mt-4"><ErrorBox>{error}</ErrorBox></div>}
          <Button variant="primary" className="w-full mt-5" loading={busy} disabled={!method || !addr.deliveryAddress || (prepaid && !ref)} onClick={place}>
            {ch === "B2B" ? "Submit purchase order" : "Place order"}
          </Button>
          <p className="text-[11px] text-muted mt-3">{ch === "B2B" ? "Stock is reserved when you submit. Submitted purchase orders cannot be modified; you may request cancellation before dispatch." : "Stock is reserved when you place your order."}</p>
        </Card>
      </div>
    </>
  );
}

export function OrderConfirmation() {
  const { id } = useParams();
  const { ch, base, crumb } = useChannel();
  const { data, loading } = useApi<any>(`/shop/orders/${id}`);
  if (loading || !data) return <Loading />;
  const prepaid = data.payment_policy === "prepaid";
  return (
    <>
      <PageHeader crumbs={[...crumb, "Confirmation"]} title={ch === "B2B" ? "Purchase order submitted" : "Thank you for your order!"} />
      <Card>
        <p className="text-[12px] text-muted">{ch === "B2B" ? "Purchase order number" : "Order number"}</p>
        <p className="text-[28px] font-semibold">{data.order_number}</p>
        <div className="grid sm:grid-cols-3 gap-4 mt-6 text-[13px]">
          <div><p className="text-muted text-[12px]">Total</p><p className="font-semibold text-[18px]">{money(data.total)}</p></div>
          <div><p className="text-muted text-[12px]">Payment</p><p className="font-medium">{data.payment_method}</p></div>
          <div><p className="text-muted text-[12px]">Status</p><p className="font-medium">Pending confirmation</p></div>
        </div>
        <div className="mt-6"><Notice tone={prepaid ? "amber" : "slate"}>
          {prepaid ? "Finance will verify your payment reference. You'll be notified once it's verified and your order is on its way."
            : ch === "B2B" ? `Payment is due after delivery${data.credit_due_on ? ` (on or before ${new Date(data.credit_due_on).toLocaleDateString("en-PH")})` : ""}.`
            : "Please prepare the exact amount for the rider."}
        </Notice></div>
        <div className="flex gap-3 mt-6 flex-wrap">
          <ButtonLink variant="primary" to={`${base}/orders/${data.order_id}`}>{ch === "B2B" ? "View purchase order" : "Track this order"}</ButtonLink>
          <ButtonLink to={`${base}/catalog`}>Continue shopping</ButtonLink>
        </div>
      </Card>
    </>
  );
}

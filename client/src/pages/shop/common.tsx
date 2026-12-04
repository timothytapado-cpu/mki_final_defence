import { useOutletContext } from "react-router-dom";
import { useAuth } from "../../lib/auth";
import { money } from "../../lib/format";

/** The shop pages are shared by B2C and B2B; the channel comes from the signed-in role. */
export function useChannel() {
  const { user } = useAuth();
  const ch = user?.role === "B2B_PARTNER" ? "B2B" : "B2C";
  const ctx = useOutletContext<{ refreshCart?: () => void; refreshNotes?: () => void } | undefined>();
  return {
    ch: ch as "B2B" | "B2C",
    base: ch === "B2B" ? "/b2b" : "/shop",
    crumb: ch === "B2B" ? ["MKI Partner Network", "Wholesale"] : ["Retail"],
    refreshCart: ctx?.refreshCart ?? (() => {}),
    refreshNotes: ctx?.refreshNotes ?? (() => {}),
  };
}

export function priceNote(ch: string) {
  return ch === "B2B" ? "Wholesale price, before VAT" : "VAT included";
}

export function Totals({ t, ch }: { t: { subtotal: number; vat?: number; vat_amount?: number; vatRate?: number; vat_rate?: number; deliveryFee?: number; delivery_fee?: number; total: number }; ch: string }) {
  const vat = t.vat ?? t.vat_amount ?? 0;
  const rate = (t.vatRate ?? t.vat_rate ?? 0.12) * 100;
  const fee = t.deliveryFee ?? t.delivery_fee ?? 0;
  const row = (k: string, v: string, strong = false) => (
    <div className={`flex justify-between ${strong ? "text-[16px] font-semibold pt-3 border-t border-line" : "text-muted"}`}><span>{k}</span><span className={strong ? "" : "text-ink"}>{v}</span></div>
  );
  return (
    <div className="space-y-2 text-[13px]">
      {row(ch === "B2B" ? "Subtotal (before VAT)" : "Subtotal", money(t.subtotal))}
      {ch === "B2B" ? row(`VAT (${rate}%)`, money(vat)) : row(`VAT included (${rate}%)`, money(vat))}
      {row(ch === "B2B" ? "Delivery (MKI private fleet)" : "Delivery fee", fee ? money(fee) : "Free")}
      {row("Total", money(t.total), true)}
    </div>
  );
}

export const STEPS = ["pending", "confirmed", "preparing", "dispatched", "delivered", "completed"];
export const STEP_LABEL: Record<string, string> = {
  pending: "Order placed", confirmed: "Confirmed by MKI", preparing: "Preparing", dispatched: "Out for delivery", delivered: "Delivered", completed: "Paid",
};

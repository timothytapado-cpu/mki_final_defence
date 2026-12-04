const peso = new Intl.NumberFormat("en-PH", { style: "currency", currency: "PHP", minimumFractionDigits: 2 });
const pesoShort = new Intl.NumberFormat("en-PH", { style: "currency", currency: "PHP", maximumFractionDigits: 0 });

export const money = (n: number | string | null | undefined) => peso.format(Number(n ?? 0));
export const money0 = (n: number | string | null | undefined) => pesoShort.format(Number(n ?? 0));
export const num = (n: number | string | null | undefined, d = 0) =>
  Number(n ?? 0).toLocaleString("en-PH", { maximumFractionDigits: d, minimumFractionDigits: 0 });

export const date = (s?: string | null) => (s ? new Date(s).toLocaleDateString("en-PH", { month: "short", day: "2-digit", year: "numeric" }) : "—");
export const dateTime = (s?: string | null) =>
  s ? new Date(s).toLocaleString("en-PH", { month: "short", day: "2-digit", year: "numeric", hour: "2-digit", minute: "2-digit" }) : "—";
export const shortDateTime = (s?: string | null) =>
  s ? new Date(s).toLocaleString("en-PH", { month: "short", day: "2-digit", hour: "2-digit", minute: "2-digit", hour12: false }) : "—";

export const pct = (a: number, b: number) => (b ? ((a - b) / b) * 100 : 0);

export const ORDER_STATUS: Record<string, string> = {
  pending: "Pending", confirmed: "Confirmed", preparing: "Preparing", dispatched: "Out for delivery",
  delivered: "Delivered", completed: "Paid / Completed", cancelled: "Cancelled", failed_delivery: "Failed delivery",
};
export const PAYMENT_STATUS: Record<string, string> = {
  awaiting: "Awaiting collection", pending: "Pending verification", verified: "Verified", rejected: "Rejected", voided: "Voided",
};
export const ROLE_LABEL: Record<string, string> = {
  SUPER_ADMIN: "Super Admin", PURCHASING: "Purchasing", FINANCE: "Finance", MARKETING: "Marketing",
  B2C_CUSTOMER: "B2C Customer", B2B_PARTNER: "B2B Partner",
};
export const MOVEMENT_LABEL: Record<string, string> = {
  order_deduction: "Order deduction", cancellation_restore: "Cancellation restore", failed_delivery_restore: "Failed delivery restore",
  manual_adjustment: "Manual adjustment", receiving: "Receiving",
};

export const initials = (s: string) => s.split(/\s+/).filter(Boolean).slice(0, 2).map((w) => w[0]).join("").toUpperCase();

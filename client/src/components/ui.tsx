import { createContext, useCallback, useContext, useEffect, useState, type ButtonHTMLAttributes, type InputHTMLAttributes, type ReactNode, type SelectHTMLAttributes, type TextareaHTMLAttributes } from "react";
import { Link } from "react-router-dom";
import { ORDER_STATUS, PAYMENT_STATUS } from "../lib/format";

const cx = (...c: (string | false | null | undefined)[]) => c.filter(Boolean).join(" ");
export { cx };

// ---------------------------------------------------------------- Buttons
type Variant = "primary" | "secondary" | "ghost" | "danger";
const btn: Record<Variant, string> = {
  primary: "bg-brand text-white hover:bg-brand-dark border border-brand",
  secondary: "bg-white text-ink border border-line hover:bg-paper",
  ghost: "bg-transparent text-ink hover:bg-paper border border-transparent",
  danger: "bg-white text-brand border border-brand/40 hover:bg-rose",
};
const base = "inline-flex items-center justify-center gap-2 rounded-md px-4 h-10 text-[13px] font-medium transition disabled:opacity-50 disabled:cursor-not-allowed whitespace-nowrap";

export function Button({ variant = "secondary", className, loading, children, ...p }: ButtonHTMLAttributes<HTMLButtonElement> & { variant?: Variant; loading?: boolean }) {
  return (
    <button className={cx(base, btn[variant], className)} disabled={loading || p.disabled} {...p}>
      {loading && <span className="size-3.5 rounded-full border-2 border-current border-t-transparent animate-spin" />}
      {children}
    </button>
  );
}

export function ButtonLink({ to, variant = "secondary", className, children }: { to: string; variant?: Variant; className?: string; children: ReactNode }) {
  return <Link to={to} className={cx(base, btn[variant], className)}>{children}</Link>;
}

// ---------------------------------------------------------------- Layout primitives
export function Card({ children, className, title, action, pad = true }: { children: ReactNode; className?: string; title?: ReactNode; action?: ReactNode; pad?: boolean }) {
  return (
    <section className={cx("bg-white border border-line rounded-xl", pad && "p-5 sm:p-6", className)}>
      {(title || action) && (
        <div className={cx("flex items-center justify-between gap-3 flex-wrap", pad ? "mb-4" : "p-5 sm:p-6 pb-0 mb-4")}>
          {title && <h2 className="text-[18px] font-semibold">{title}</h2>}
          {action}
        </div>
      )}
      {children}
    </section>
  );
}

export function PageHeader({ crumbs, title, subtitle, actions }: { crumbs?: string[]; title: ReactNode; subtitle?: ReactNode; actions?: ReactNode }) {
  return (
    <div className="mb-6">
      {crumbs && <p className="text-[11px] tracking-wide uppercase text-brand mb-2">{crumbs.join("  /  ")}</p>}
      <div className="flex items-start justify-between gap-4 flex-wrap">
        <h1 className="text-[26px] sm:text-[30px] font-bold leading-tight">{title}</h1>
        {actions && <div className="flex gap-2 flex-wrap no-print">{actions}</div>}
      </div>
      {subtitle && <p className="text-[12px] text-muted mt-2">{subtitle}</p>}
    </div>
  );
}

export function Metric({ label, value, note, tone = "ok", to }: { label: string; value: ReactNode; note?: ReactNode; tone?: "ok" | "muted" | "brand"; to?: string }) {
  const inner = (
    <>
      <p className="text-[13px] text-muted">{label}</p>
      <p className="text-[28px] sm:text-[32px] font-semibold mt-1 leading-tight">{value}</p>
      {note && <p className={cx("text-[12px] mt-1", tone === "ok" ? "text-ok" : tone === "brand" ? "text-brand" : "text-muted")}>{note}</p>}
    </>
  );
  const cls = "bg-white border border-line rounded-xl p-5 block";
  return to ? <Link to={to} className={cx(cls, "hover:border-brand/40")}>{inner}</Link> : <div className={cls}>{inner}</div>;
}

export function Grid({ children, cols = 4, className }: { children: ReactNode; cols?: 2 | 3 | 4; className?: string }) {
  const c = { 2: "md:grid-cols-2", 3: "md:grid-cols-3", 4: "sm:grid-cols-2 lg:grid-cols-4" }[cols];
  return <div className={cx("grid grid-cols-1 gap-4", c, className)}>{children}</div>;
}

// ---------------------------------------------------------------- Forms
export function Label({ children, hint }: { children: ReactNode; hint?: ReactNode }) {
  return <span className="block text-[13px] font-medium mb-1.5">{children}{hint && <span className="text-muted font-normal"> {hint}</span>}</span>;
}
const inputCls = "w-full h-10 rounded-md border border-line bg-white px-3 text-[13px] outline-none focus:border-brand focus:ring-2 focus:ring-brand/10 disabled:bg-paper";

export function Input({ label, hint, error, className, ...p }: InputHTMLAttributes<HTMLInputElement> & { label?: string; hint?: string; error?: string }) {
  return (
    <label className={cx("block", className)}>
      {label && <Label hint={hint}>{label}</Label>}
      <input className={cx(inputCls, error && "border-brand")} {...p} />
      {error && <span className="text-[12px] text-brand mt-1 block">{error}</span>}
    </label>
  );
}
export function Select({ label, className, children, ...p }: SelectHTMLAttributes<HTMLSelectElement> & { label?: string }) {
  return (
    <label className={cx("block", className)}>
      {label && <Label>{label}</Label>}
      <select className={inputCls} {...p}>{children}</select>
    </label>
  );
}
export function Textarea({ label, className, ...p }: TextareaHTMLAttributes<HTMLTextAreaElement> & { label?: string }) {
  return (
    <label className={cx("block", className)}>
      {label && <Label>{label}</Label>}
      <textarea className={cx(inputCls, "h-auto min-h-24 py-2")} {...p} />
    </label>
  );
}
export function Checkbox({ label, checked, onChange }: { label: ReactNode; checked: boolean; onChange: (v: boolean) => void }) {
  return (
    <label className="flex items-center gap-2 text-[13px] cursor-pointer select-none">
      <input type="checkbox" className="size-4 accent-brand" checked={checked} onChange={(e) => onChange(e.target.checked)} />
      {label}
    </label>
  );
}

/** The grey filter bar used across Figma list screens. */
export function FilterBar({ children, onApply }: { children: ReactNode; onApply?: () => void }) {
  return (
    <form className="bg-white border border-line rounded-xl p-5 mb-6 flex flex-col md:flex-row gap-4 md:items-end no-print"
      onSubmit={(e) => { e.preventDefault(); onApply?.(); }}>
      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4 flex-1">{children}</div>
      {onApply && <Button type="submit">Apply filters</Button>}
    </form>
  );
}

// ---------------------------------------------------------------- Badges
const tones: Record<string, string> = {
  green: "bg-green-50 text-ok border-green-200",
  red: "bg-rose text-brand border-red-200",
  amber: "bg-amber-50 text-amber-700 border-amber-200",
  blue: "bg-sky-50 text-sky-700 border-sky-200",
  slate: "bg-paper text-muted border-line",
  ink: "bg-ink text-white border-ink",
};
export function Badge({ children, tone = "slate" }: { children: ReactNode; tone?: keyof typeof tones }) {
  return <span className={cx("inline-flex items-center rounded-full border px-2.5 py-0.5 text-[11.5px] font-medium whitespace-nowrap", tones[tone])}>{children}</span>;
}
const orderTone: Record<string, keyof typeof tones> = { pending: "amber", confirmed: "blue", preparing: "blue", dispatched: "blue", delivered: "slate", completed: "green", cancelled: "red", failed_delivery: "red" };
const payTone: Record<string, keyof typeof tones> = { awaiting: "slate", pending: "amber", verified: "green", rejected: "red", voided: "red" };
export const OrderBadge = ({ status }: { status: string }) => <Badge tone={orderTone[status]}>{ORDER_STATUS[status] ?? status}</Badge>;
export const PaymentBadge = ({ status }: { status?: string | null }) => status ? <Badge tone={payTone[status]}>{PAYMENT_STATUS[status] ?? status}</Badge> : <span className="text-muted">—</span>;
export const ChannelBadge = ({ channel }: { channel: string }) => <Badge tone={channel === "B2B" ? "ink" : "red"}>{channel === "B2B" ? "B2B Wholesale" : "B2C Retail"}</Badge>;

// ---------------------------------------------------------------- Tables
export interface Col<T> { key: string; label: ReactNode; render: (row: T) => ReactNode; className?: string }
export function Table<T>({ cols, rows, onRow, empty = "Nothing to show yet.", rowKey }: { cols: Col<T>[]; rows: T[]; onRow?: (r: T) => void; empty?: ReactNode; rowKey: (r: T) => string | number }) {
  if (!rows.length) return <Empty>{empty}</Empty>;
  return (
    <div className="overflow-x-auto -mx-1 px-1">
      <table className="w-full text-[13px] border-separate border-spacing-y-2 min-w-[640px]">
        <thead>
          <tr className="bg-paper text-muted text-[12px]">
            {cols.map((c, i) => <th key={c.key} className={cx("text-left font-normal px-3 py-2.5", i === 0 && "rounded-l-md", i === cols.length - 1 && "rounded-r-md", c.className)}>{c.label}</th>)}
          </tr>
        </thead>
        <tbody>
          {rows.map((r) => (
            <tr key={rowKey(r)} onClick={onRow ? () => onRow(r) : undefined}
              className={cx("bg-white outline outline-1 outline-line rounded-md", onRow && "cursor-pointer hover:bg-paper")}>
              {cols.map((c) => <td key={c.key} className={cx("px-3 py-3.5 align-middle", c.className)}>{c.render(r)}</td>)}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

export function DL({ items }: { items: [ReactNode, ReactNode][] }) {
  return (
    <dl className="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-3 text-[13px]">
      {items.map(([k, v], i) => (
        <div key={i}><dt className="text-muted text-[12px]">{k}</dt><dd className="mt-0.5 font-medium break-words">{v ?? "—"}</dd></div>
      ))}
    </dl>
  );
}

// ---------------------------------------------------------------- Feedback
export function Empty({ children, action }: { children: ReactNode; action?: ReactNode }) {
  return (
    <div className="text-center py-10 px-4 text-muted">
      <p>{children}</p>
      {action && <div className="mt-4">{action}</div>}
    </div>
  );
}
export function Loading({ label = "Loading…" }: { label?: string }) {
  return <div className="flex items-center gap-2 text-muted py-10 justify-center"><span className="size-4 rounded-full border-2 border-brand border-t-transparent animate-spin" />{label}</div>;
}
export function ErrorBox({ children }: { children: ReactNode }) {
  return <div className="rounded-md border border-red-200 bg-rose text-brand px-4 py-3 text-[13px]">{children}</div>;
}
export function Notice({ children, tone = "slate" }: { children: ReactNode; tone?: "slate" | "green" | "amber" }) {
  const c = { slate: "bg-paper border-line text-muted", green: "bg-green-50 border-green-200 text-ok", amber: "bg-amber-50 border-amber-200 text-amber-800" }[tone];
  return <div className={cx("rounded-md border px-4 py-3 text-[13px]", c)}>{children}</div>;
}

export function Modal({ open, onClose, title, children, footer, wide }: { open: boolean; onClose: () => void; title: ReactNode; children: ReactNode; footer?: ReactNode; wide?: boolean }) {
  useEffect(() => {
    const k = (e: KeyboardEvent) => e.key === "Escape" && onClose();
    if (open) window.addEventListener("keydown", k);
    return () => window.removeEventListener("keydown", k);
  }, [open, onClose]);
  if (!open) return null;
  return (
    <div className="fixed inset-0 z-50 bg-ink/40 flex items-end sm:items-center justify-center p-0 sm:p-4" onMouseDown={onClose}>
      <div className={cx("bg-white w-full rounded-t-2xl sm:rounded-xl shadow-xl max-h-[92vh] overflow-auto", wide ? "sm:max-w-3xl" : "sm:max-w-lg")} onMouseDown={(e) => e.stopPropagation()} role="dialog" aria-modal>
        <div className="flex items-center justify-between px-6 pt-5">
          <h3 className="text-[18px] font-semibold">{title}</h3>
          <button onClick={onClose} className="text-muted hover:text-ink text-xl leading-none" aria-label="Close">×</button>
        </div>
        <div className="px-6 py-4">{children}</div>
        {footer && <div className="px-6 pb-5 flex justify-end gap-2 flex-wrap">{footer}</div>}
      </div>
    </div>
  );
}

// ---------------------------------------------------------------- Toasts
const ToastCtx = createContext<(msg: string, tone?: "ok" | "error") => void>(() => {});
export function ToastProvider({ children }: { children: ReactNode }) {
  const [items, setItems] = useState<{ id: number; msg: string; tone: string }[]>([]);
  const push = useCallback((msg: string, tone: "ok" | "error" = "ok") => {
    const id = Date.now() + Math.random();
    setItems((s) => [...s, { id, msg, tone }]);
    setTimeout(() => setItems((s) => s.filter((t) => t.id !== id)), 4200);
  }, []);
  return (
    <ToastCtx.Provider value={push}>
      {children}
      <div className="fixed bottom-4 right-4 left-4 sm:left-auto z-[60] flex flex-col gap-2 items-end">
        {items.map((t) => (
          <div key={t.id} className={cx("rounded-lg px-4 py-3 shadow-lg text-[13px] max-w-sm text-white", t.tone === "error" ? "bg-brand" : "bg-ink")}>{t.msg}</div>
        ))}
      </div>
    </ToastCtx.Provider>
  );
}
export const useToast = () => useContext(ToastCtx);

// ---------------------------------------------------------------- Product image
const swatches = ["#fde2e4", "#e2ece9", "#fff1e6", "#e8e8f8", "#f0efeb", "#dfe7fd"];
export function ProductImage({ src, name, className }: { src?: string | null; name: string; className?: string }) {
  if (src) return <img src={src} alt={name} className={cx("object-cover w-full", className)} loading="lazy" />;
  const bg = swatches[name.length % swatches.length];
  return (
    <div className={cx("w-full flex items-center justify-center text-ink/70 font-semibold text-2xl", className)} style={{ background: bg }}>
      <span className="text-center px-3 leading-tight">{name.split(" ").map((w) => w[0]).join("").slice(0, 3)}</span>
    </div>
  );
}

// ---------------------------------------------------------------- Quantity stepper
export function Stepper({ value, onChange, min = 0, step = 1 }: { value: number; onChange: (n: number) => void; min?: number; step?: number }) {
  return (
    <div className="inline-flex items-center border border-line rounded-md bg-white">
      <button type="button" className="px-3 h-9 text-muted hover:text-ink" onClick={() => onChange(Math.max(min, value - step))} aria-label="Decrease">−</button>
      <input className="w-12 text-center h-9 outline-none text-[13px]" value={value} inputMode="numeric"
        onChange={(e) => { const n = Number(e.target.value.replace(/[^0-9.]/g, "")); if (!Number.isNaN(n)) onChange(n); }} />
      <button type="button" className="px-3 h-9 text-muted hover:text-ink" onClick={() => onChange(value + step)} aria-label="Increase">+</button>
    </div>
  );
}

/** Wraps an async action with button loading state and toasts. */
export function useAction() {
  const toast = useToast();
  const [busy, setBusy] = useState(false);
  const run = async <T,>(fn: () => Promise<T>, ok?: string): Promise<T | undefined> => {
    setBusy(true);
    try { const r = await fn(); if (ok) toast(ok); return r; }
    catch (e: any) { toast(e.message ?? "Something went wrong", "error"); return undefined; }
    finally { setBusy(false); }
  };
  return { busy, run };
}

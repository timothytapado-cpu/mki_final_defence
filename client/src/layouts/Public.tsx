import { useState } from "react";
import { Link, NavLink, Outlet, useNavigate } from "react-router-dom";
import { ButtonLink, cx } from "../components/ui";
import { Icon } from "../components/icons";
import { useAuth, homeFor } from "../lib/auth";
import { useApi } from "../lib/useApi";

/** Global navigation for the landing page and authentication screens (Figma PAGE 03). */
export function PublicLayout() {
  const { user } = useAuth();
  return (
    <div className="min-h-full flex flex-col">
      <header className="bg-white border-b border-line">
        <div className="max-w-[1312px] mx-auto px-4 sm:px-8 py-4 sm:py-6 flex flex-wrap items-center gap-3">
          <Link to="/" className="text-[18px] sm:text-[20px] font-semibold flex-1 min-w-[220px]">Metro Kitchen Innovations Inc.</Link>
          {user ? (
            <ButtonLink to={homeFor(user)} variant="primary">Go to my workspace</ButtonLink>
          ) : (
            <div className="flex flex-wrap gap-2 sm:gap-4">
              <ButtonLink to="/login/retail">Retail access</ButtonLink>
              <ButtonLink to="/login/business">Business access</ButtonLink>
              <ButtonLink to="/login/staff">Staff login</ButtonLink>
            </div>
          )}
        </div>
      </header>
      <main className="flex-1"><Outlet /></main>
    </div>
  );
}

/** Retail storefront chrome for Top Tokyo Grocers (Figma PAGE 04). */
export function RetailLayout() {
  const { user, logout } = useAuth();
  const navigate = useNavigate();
  const [q, setQ] = useState("");
  const [menu, setMenu] = useState(false);
  const cart = useApi<any>("/shop/cart");
  const notes = useApi<any[]>("/shop/notifications");
  const count = cart.data?.items?.length ?? 0;
  const unread = notes.data?.filter((n) => !n.is_read).length ?? 0;
  const link = ({ isActive }: { isActive: boolean }) => cx("text-[13px] hover:text-brand", isActive && "text-brand font-medium");

  return (
    <div className="min-h-full flex flex-col">
      <div className="bg-ink text-white text-[11px] no-print">
        <div className="max-w-[1312px] mx-auto px-4 sm:px-8 h-8 flex items-center justify-between">
          <span>TOP TOKYO GROCERS  /  RETAIL BY METRO KITCHEN</span>
          <span className="hidden sm:inline">Tax-inclusive prices  •  Delivered with care</span>
        </div>
      </div>
      <header className="bg-white border-b border-line sticky top-0 z-30 no-print">
        <div className="max-w-[1312px] mx-auto px-4 sm:px-8 py-4 flex flex-wrap items-center gap-x-6 gap-y-3">
          <Link to="/shop" className="text-[20px] sm:text-[22px] font-semibold">Top Tokyo Grocers</Link>
          <nav className="flex gap-5 order-3 md:order-none w-full md:w-auto">
            <NavLink to="/shop" end className={link}>Home</NavLink>
            <NavLink to="/shop/catalog" className={link}>Categories</NavLink>
            <NavLink to="/shop/orders" className={link}>My Orders</NavLink>
          </nav>
          <form className="flex-1 min-w-[160px] order-4 md:order-none w-full md:w-auto" onSubmit={(e) => { e.preventDefault(); navigate(`/shop/catalog?search=${encodeURIComponent(q)}`); }}>
            <div className="flex items-center gap-2 bg-paper rounded-md h-10 px-3 text-muted">
              <Icon name="search" size={16} />
              <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Search your favorites…" className="bg-transparent outline-none flex-1 text-[13px] text-ink" />
            </div>
          </form>
          <div className="flex items-center gap-1 ml-auto">
            <Link to="/shop/notifications" className="relative p-2" aria-label="Notifications"><Icon name="bell" />{unread > 0 && <span className="absolute top-1.5 right-1.5 size-2 rounded-full bg-brand" />}</Link>
            <div className="relative">
              <button className="p-2" onClick={() => setMenu((m) => !m)} aria-label="Account"><Icon name="users" /></button>
              {menu && (
                <div className="absolute right-0 mt-2 w-60 bg-white border border-line rounded-lg shadow-lg p-2 text-[13px]" onMouseLeave={() => setMenu(false)}>
                  <p className="px-2 pt-1 font-medium truncate">{user?.displayName}</p>
                  <p className="px-2 pb-2 text-muted truncate">{user?.email}</p>
                  {[["Profile", "/shop/profile"], ["Account settings", "/shop/settings"], ["Order history", "/shop/history"]].map(([l, to]) => (
                    <Link key={to} to={to} onClick={() => setMenu(false)} className="block px-2 h-9 leading-9 rounded-md hover:bg-paper">{l}</Link>
                  ))}
                  <button className="w-full text-left px-2 h-9 rounded-md hover:bg-paper text-brand" onClick={async () => { await logout(); navigate("/"); }}>Sign out</button>
                </div>
              )}
            </div>
            <Link to="/shop/cart" className="relative p-2" aria-label="Cart">
              <Icon name="cart" />
              {count > 0 && <span className="absolute -top-0.5 -right-0.5 min-w-4 h-4 px-1 rounded-full bg-brand text-white text-[10px] leading-4 text-center">{count}</span>}
            </Link>
          </div>
        </div>
      </header>
      <main className="flex-1 max-w-[1312px] w-full mx-auto px-4 sm:px-8 py-6 sm:py-8">
        <Outlet context={{ refreshCart: cart.reload, refreshNotes: notes.reload }} />
      </main>
      <footer className="bg-white border-t border-line no-print">
        <div className="max-w-[1312px] mx-auto px-4 sm:px-8 py-6 flex flex-wrap gap-3 justify-between text-[12px] text-muted">
          <span>Metro Kitchen Innovations Inc.</span>
          <span>Help center  ·  Privacy  ·  Terms  |  Retail prices include VAT</span>
        </div>
      </footer>
    </div>
  );
}

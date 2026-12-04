import { useState, type ReactNode } from "react";
import { Link, NavLink, Outlet, useNavigate } from "react-router-dom";
import { Icon } from "../components/icons";
import { cx } from "../components/ui";
import { useAuth } from "../lib/auth";
import { useApi } from "../lib/useApi";
import { ROLE_LABEL } from "../lib/format";

export interface NavItem { to: string; label: string; icon: string; end?: boolean }

/**
 * Sidebar workspace used by the B2B portal and every admin department
 * (Figma: "MKI / Sidebar / …" + "MKI / Top header").
 */
export function WorkspaceLayout({ badge, nav, footer, crumbRoot }: { badge: string; nav: NavItem[]; footer: ReactNode; crumbRoot?: string }) {
  const { user, logout } = useAuth();
  const navigate = useNavigate();
  const [open, setOpen] = useState(false);
  const [menu, setMenu] = useState(false);
  const isShopper = user?.role === "B2B_PARTNER";
  const notes = useApi<any[]>(isShopper ? "/shop/notifications" : null);
  const unread = notes.data?.filter((n) => !n.is_read).length ?? 0;
  void crumbRoot;

  const side = (
    <aside className="w-60 shrink-0 bg-white border-r border-line flex flex-col h-full">
      <div className="px-4 pt-5 pb-3">
        <Link to="/" className="block">
          <p className="text-[17px] font-semibold leading-tight">Metro Kitchen</p>
          <p className="text-[11px] text-muted tracking-wide">INNOVATIONS INC.</p>
        </Link>
        <p className="mt-3 rounded-md bg-paper text-brand text-[11px] tracking-wide px-3 py-2 uppercase">{badge}</p>
      </div>
      <p className="px-4 text-[11px] text-muted mb-1">WORKSPACE</p>
      <nav className="flex-1 overflow-y-auto px-2 space-y-0.5">
        {nav.map((n) => (
          <NavLink key={n.to} to={n.to} end={n.end} onClick={() => setOpen(false)}
            className={({ isActive }) => cx("flex items-center gap-3 rounded-md px-3 h-10 text-[13px]", isActive ? "bg-rose text-brand font-medium" : "text-ink hover:bg-paper")}>
            <Icon name={n.icon} size={17} className="opacity-80" />
            <span className="truncate">{n.label}</span>
          </NavLink>
        ))}
      </nav>
      <div className="px-4 py-4 text-[11px] text-muted leading-relaxed">{footer}</div>
    </aside>
  );

  return (
    <div className="min-h-screen flex">
      <div className="hidden lg:block bg-white border-r border-line no-print"><div className="h-screen sticky top-0">{side}</div></div>
      {open && (
        <div className="fixed inset-0 z-40 lg:hidden no-print" onClick={() => setOpen(false)}>
          <div className="absolute inset-0 bg-ink/40" />
          <div className="relative h-full w-60" onClick={(e) => e.stopPropagation()}>{side}</div>
        </div>
      )}
      <div className="flex-1 min-w-0 flex flex-col">
        <header className="h-16 sm:h-20 bg-white border-b border-line flex items-center gap-3 px-4 sm:px-8 sticky top-0 z-30 no-print">
          <button className="lg:hidden p-2 -ml-2" onClick={() => setOpen(true)} aria-label="Open menu"><Icon name="menu" /></button>
          <div className="flex-1 hidden sm:flex items-center gap-2 bg-paper rounded-md h-11 px-3 text-muted max-w-2xl">
            <Icon name="search" />
            <input placeholder="Search this workspace…" className="bg-transparent outline-none flex-1 text-[13px] text-ink"
              onKeyDown={(e) => { if (e.key === "Enter" && isShopper) navigate(`/b2b/catalog?search=${encodeURIComponent((e.target as HTMLInputElement).value)}`); }} />
          </div>
          <div className="flex-1 sm:hidden" />
          {isShopper && (
            <Link to="/b2b/notifications" className="relative p-2" aria-label="Notifications">
              <Icon name="bell" />
              {unread > 0 && <span className="absolute top-1 right-1 size-2 rounded-full bg-brand" />}
            </Link>
          )}
          <div className="relative">
            <button className="flex items-center gap-2 text-[13px] font-medium p-2" onClick={() => setMenu((m) => !m)}>
              <Icon name="users" /><span className="hidden sm:inline">My account</span><Icon name="chevron" size={14} />
            </button>
            {menu && (
              <div className="absolute right-0 mt-2 w-64 bg-white border border-line rounded-lg shadow-lg p-3 text-[13px]" onMouseLeave={() => setMenu(false)}>
                <p className="font-medium truncate">{user?.businessName ?? user?.displayName}</p>
                <p className="text-muted truncate">{user?.email}</p>
                <p className="text-[11px] mt-1 text-brand">{ROLE_LABEL[user?.role ?? ""]}</p>
                <button className="mt-3 w-full flex items-center gap-2 rounded-md px-2 h-9 hover:bg-paper"
                  onClick={async () => { await logout(); navigate("/"); }}>
                  <Icon name="logout" size={16} /> Sign out
                </button>
              </div>
            )}
          </div>
        </header>
        <main className="flex-1 px-4 sm:px-8 py-6 sm:py-8 max-w-[1200px] w-full">
          <Outlet />
        </main>
      </div>
    </div>
  );
}

import type { ReactNode } from "react";
import { Navigate, Route, Routes, useLocation } from "react-router-dom";
import { Loading } from "./components/ui";
import { useAuth } from "./lib/auth";
import { PublicLayout, RetailLayout } from "./layouts/Public";
import { WorkspaceLayout, type NavItem } from "./layouts/Workspace";
import Landing from "./pages/public/Landing";
import { PublicProduct } from "./pages/public/Products";
import { DemoSwitcher, ForgotPassword, Login, RegisterBusiness, RegisterRetail, Unauthorized } from "./pages/public/Auth";
import { Catalog, ProductDetails, QuickOrder } from "./pages/shop/Catalog";
import { Cart, Checkout, OrderConfirmation } from "./pages/shop/Checkout";
import { Balances, OrderDetail, OrderList, PaymentHistory, Receipt } from "./pages/shop/Orders";
import { BusinessDashboard, BusinessStatus, Notifications, Profile, RetailHome, Settings } from "./pages/shop/Account";
import * as Admin from "./pages/admin/Admin";
import * as Fin from "./pages/finance/Finance";
import * as Pur from "./pages/purchasing/Purchasing";
import * as Mkt from "./pages/marketing/Marketing";
import { StaffProfile } from "./pages/admin/StaffProfile";

/** Only the listed roles may enter; everyone else sees the 403 screen. */
function Guard({ roles, children, allowInactive }: { roles: string[]; children: ReactNode; allowInactive?: boolean }) {
  const { user, loading } = useAuth();
  const loc = useLocation();
  if (loading) return <Loading />;
  if (!user) {
    return <Navigate to={`/login?next=${encodeURIComponent(loc.pathname)}`} replace />;
  }
  if (!roles.includes(user.role)) return <Navigate to="/unauthorized" replace />;
  if (user.role === "B2B_PARTNER" && user.status !== "active" && !allowInactive) return <Navigate to="/b2b/status" replace />;
  return <>{children}</>;
}

const B2B_NAV: NavItem[] = [
  { to: "/b2b", label: "Dashboard", icon: "chart", end: true }, { to: "/b2b/catalog", label: "Bulk Catalog", icon: "box" },
  { to: "/b2b/quick-order", label: "Quick Order", icon: "bolt" }, { to: "/b2b/cart", label: "Cart", icon: "cart" },
  { to: "/b2b/orders", label: "Purchase Orders", icon: "doc" }, { to: "/b2b/history", label: "Order History", icon: "log" },
  { to: "/b2b/balances", label: "Outstanding Balances", icon: "cash" }, { to: "/b2b/payments", label: "Payment History", icon: "doc" },
  { to: "/b2b/profile", label: "Business Profile", icon: "users" }, { to: "/b2b/notifications", label: "Notifications", icon: "bell" },
];
const ADMIN_NAV: NavItem[] = [
  { to: "/admin", label: "Super Admin Dashboard", icon: "chart", end: true }, { to: "/admin/users", label: "User Management", icon: "users" },
  { to: "/admin/admins", label: "Admin Accounts", icon: "user" }, { to: "/admin/applications", label: "B2B Applications", icon: "doc" },
  { to: "/admin/roles", label: "Role Management", icon: "shield" }, { to: "/admin/permissions", label: "Permission Matrix", icon: "grid" },
  { to: "/admin/audit", label: "Audit Trail", icon: "log" }, { to: "/admin/settings", label: "System Settings", icon: "cog" },
  { to: "/admin/vat", label: "VAT Configuration", icon: "percent" }, { to: "/admin/security", label: "Security Settings", icon: "key" },
  { to: "/admin/profile", label: "Profile", icon: "user" },
];
const FIN_NAV: NavItem[] = [
  { to: "/finance", label: "Finance Dashboard", icon: "cash", end: true }, { to: "/finance/verification", label: "Payment Verification", icon: "cash" },
  { to: "/finance/b2c", label: "B2C Payments", icon: "cash" }, { to: "/finance/b2b", label: "B2B Payments", icon: "cash" },
  { to: "/finance/cod", label: "COD Collections", icon: "truck" }, { to: "/finance/outstanding", label: "Outstanding Balances", icon: "alert" },
  { to: "/finance/history", label: "Payment History", icon: "log" }, { to: "/finance/reversals", label: "Voided / Reversed", icon: "undo" },
  { to: "/finance/gateway", label: "Gateway Sync", icon: "bolt" },
  { to: "/finance/reports", label: "Financial Reports", icon: "doc" }, { to: "/finance/profile", label: "Profile", icon: "user" },
];
const PUR_NAV: NavItem[] = [
  { to: "/purchasing", label: "Purchasing Dashboard", icon: "chart", end: true }, { to: "/purchasing/incoming", label: "Incoming Orders", icon: "doc" },
  { to: "/purchasing/b2c", label: "B2C Orders", icon: "doc" }, { to: "/purchasing/b2b", label: "B2B Orders", icon: "doc" },
  { to: "/purchasing/fulfillment", label: "Order Fulfillment", icon: "truck" }, { to: "/purchasing/cancellations", label: "Cancellation Requests", icon: "undo" },
  { to: "/purchasing/inventory/finished", label: "Finished Products Inventory", icon: "box" }, { to: "/purchasing/inventory/raw", label: "Raw Materials Inventory", icon: "box" },
  { to: "/purchasing/low-stock", label: "Low Stock Alerts", icon: "alert" }, { to: "/purchasing/movements", label: "Inventory History", icon: "log" },
  { to: "/purchasing/profile", label: "Profile", icon: "user" },
];
const MKT_NAV: NavItem[] = [
  { to: "/marketing", label: "Marketing Dashboard", icon: "chart", end: true }, { to: "/marketing/sales", label: "Sales Overview", icon: "chart" },
  { to: "/marketing/b2c", label: "B2C Analytics", icon: "chart" }, { to: "/marketing/b2b", label: "B2B Analytics", icon: "chart" },
  { to: "/marketing/comparison", label: "Revenue Comparison", icon: "chart" }, { to: "/marketing/products", label: "Product Performance", icon: "box" },
  { to: "/marketing/trends", label: "Sales Trends", icon: "trend" }, { to: "/marketing/customers", label: "Customer Statistics", icon: "users" },
  { to: "/marketing/orders", label: "Order Statistics", icon: "doc" }, { to: "/marketing/report", label: "Analytical Reports", icon: "print" },
  { to: "/marketing/profile", label: "Profile", icon: "user" },
];

export default function App() {
  return (
    <Routes>
      <Route element={<PublicLayout />}>
        <Route index element={<Landing />} />
        <Route path="products/:id" element={<PublicProduct />} />
        <Route path="login" element={<Login />} />
        <Route path="login/:portal" element={<Navigate to="/login" replace />} />
        <Route path="register/retail" element={<RegisterRetail />} />
        <Route path="register/business" element={<RegisterBusiness />} />
        <Route path="forgot-password" element={<ForgotPassword />} />
        <Route path="unauthorized" element={<Unauthorized />} />
        <Route path="demo" element={<DemoSwitcher />} />
      </Route>

      <Route path="shop" element={<Guard roles={["B2C_CUSTOMER"]}><RetailLayout /></Guard>}>
        <Route index element={<RetailHome />} />
        <Route path="catalog" element={<Catalog />} />
        <Route path="catalog/:id" element={<ProductDetails />} />
        <Route path="cart" element={<Cart />} />
        <Route path="checkout" element={<Checkout />} />
        <Route path="orders" element={<OrderList scope="active" />} />
        <Route path="history" element={<OrderList scope="history" />} />
        <Route path="orders/:id" element={<OrderDetail />} />
        <Route path="orders/:id/confirmed" element={<OrderConfirmation />} />
        <Route path="orders/:id/receipt" element={<Receipt kind="official" />} />
        <Route path="profile" element={<Profile />} />
        <Route path="settings" element={<Settings />} />
        <Route path="notifications" element={<Notifications />} />
      </Route>

      <Route path="b2b/status" element={<Guard roles={["B2B_PARTNER"]} allowInactive><WorkspaceLayout badge="Business partner" nav={[{ to: "/b2b/status", label: "Account Status", icon: "shield" }]} footer={<>Wholesale channel<br />Approved business accounts only.</>} /></Guard>}>
        <Route index element={<BusinessStatus />} />
      </Route>
      <Route path="b2b" element={<Guard roles={["B2B_PARTNER"]}><WorkspaceLayout badge="Business partner" nav={B2B_NAV} footer={<>Wholesale channel<br />Approved business accounts only.</>} /></Guard>}>
        <Route index element={<BusinessDashboard />} />
        <Route path="account" element={<BusinessStatus />} />
        <Route path="catalog" element={<Catalog />} />
        <Route path="catalog/:id" element={<ProductDetails />} />
        <Route path="quick-order" element={<QuickOrder />} />
        <Route path="cart" element={<Cart />} />
        <Route path="checkout" element={<Checkout />} />
        <Route path="orders" element={<OrderList scope="active" />} />
        <Route path="history" element={<OrderList scope="history" />} />
        <Route path="orders/:id" element={<OrderDetail />} />
        <Route path="orders/:id/confirmed" element={<OrderConfirmation />} />
        <Route path="orders/:id/receipt" element={<Receipt kind="official" />} />
        <Route path="orders/:id/delivery-receipt" element={<Receipt kind="delivery" />} />
        <Route path="balances" element={<Balances />} />
        <Route path="payments" element={<PaymentHistory />} />
        <Route path="profile" element={<Profile />} />
        <Route path="notifications" element={<Notifications />} />
      </Route>

      <Route path="admin" element={<Guard roles={["SUPER_ADMIN"]}><WorkspaceLayout badge="Super admin workspace" nav={ADMIN_NAV} footer={<>Access governance only.<br />No order, payment or inventory processing.</>} /></Guard>}>
        <Route index element={<Admin.Dashboard />} />
        <Route path="users" element={<Admin.Users />} />
        <Route path="users/:id" element={<Admin.UserDetail />} />
        <Route path="admins" element={<Admin.Admins />} />
        <Route path="admins/new" element={<Admin.AdminForm />} />
        <Route path="admins/:id/edit" element={<Admin.AdminForm />} />
        <Route path="applications" element={<Admin.Applications />} />
        <Route path="applications/:id" element={<Admin.ApplicationDetail />} />
        <Route path="roles" element={<Admin.Roles />} />
        <Route path="roles/:id" element={<Admin.RoleDetail />} />
        <Route path="permissions" element={<Admin.PermissionMatrix />} />
        <Route path="audit" element={<Admin.Audit />} />
        <Route path="audit/:id" element={<Admin.AuditDetail />} />
        <Route path="settings" element={<Admin.SettingsPage section="general" />} />
        <Route path="vat" element={<Admin.SettingsPage section="vat" />} />
        <Route path="security" element={<Admin.SettingsPage section="security" />} />
        <Route path="profile" element={<StaffProfile crumb="Super Admin" />} />
      </Route>

      <Route path="finance" element={<Guard roles={["FINANCE"]}><WorkspaceLayout badge="Finance workspace" nav={FIN_NAV} footer={<>Payment verification only.<br />Order information is read-only.</>} /></Guard>}>
        <Route index element={<Fin.Dashboard />} />
        <Route path="verification" element={<Fin.PaymentList mode="queue" />} />
        <Route path="b2c" element={<Fin.PaymentList mode="B2C" />} />
        <Route path="b2b" element={<Fin.PaymentList mode="B2B" />} />
        <Route path="history" element={<Fin.PaymentList mode="history" />} />
        <Route path="payments/:id" element={<Fin.PaymentDetail />} />
        <Route path="cod" element={<Fin.Cod />} />
        <Route path="outstanding" element={<Fin.Outstanding />} />
        <Route path="reversals" element={<Fin.Reversals />} />
        <Route path="gateway" element={<Fin.GatewaySync />} />
        <Route path="reports" element={<Fin.Reports />} />
        <Route path="reports/print" element={<Fin.Reports printable />} />
        <Route path="profile" element={<StaffProfile crumb="Finance" />} />
      </Route>

      <Route path="purchasing" element={<Guard roles={["PURCHASING"]}><WorkspaceLayout badge="Purchasing workspace" nav={PUR_NAV} footer={<>Fulfillment &amp; inventory<br />Payment information is read-only.</>} /></Guard>}>
        <Route index element={<Pur.Dashboard />} />
        <Route path="incoming" element={<Pur.Orders mode="incoming" />} />
        <Route path="b2c" element={<Pur.Orders mode="B2C" />} />
        <Route path="b2b" element={<Pur.Orders mode="B2B" />} />
        <Route path="fulfillment" element={<Pur.Orders mode="fulfillment" />} />
        <Route path="orders/:id" element={<Pur.OrderDetail />} />
        <Route path="cancellations" element={<Pur.Cancellations />} />
        <Route path="cancellations/:id" element={<Pur.CancellationDetail />} />
        <Route path="inventory/:kind" element={<Pur.Inventory />} />
        <Route path="inventory/:kind/:id" element={<Pur.InventoryDetail />} />
        <Route path="low-stock" element={<Pur.LowStock />} />
        <Route path="movements" element={<Pur.Movements />} />
        <Route path="profile" element={<StaffProfile crumb="Purchasing" />} />
      </Route>

      <Route path="marketing" element={<Guard roles={["MARKETING"]}><WorkspaceLayout badge="Marketing workspace" nav={MKT_NAV} footer={<>Read-only analytics<br />Customer data is aggregated.</>} /></Guard>}>
        <Route index element={<Mkt.Dashboard />} />
        <Route path="sales" element={<Mkt.Sales />} />
        <Route path="b2c" element={<Mkt.ChannelAnalytics channel="B2C" />} />
        <Route path="b2b" element={<Mkt.ChannelAnalytics channel="B2B" />} />
        <Route path="comparison" element={<Mkt.Comparison />} />
        <Route path="products" element={<Mkt.Products />} />
        <Route path="trends" element={<Mkt.Trends />} />
        <Route path="customers" element={<Mkt.Customers />} />
        <Route path="orders" element={<Mkt.OrderStats />} />
        <Route path="report" element={<Mkt.Report />} />
        <Route path="report/print" element={<Mkt.Report printable />} />
        <Route path="profile" element={<StaffProfile crumb="Marketing" />} />
      </Route>

      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  );
}

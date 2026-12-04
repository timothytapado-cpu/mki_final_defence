import { useState, type ReactNode } from "react";
import { Link, useNavigate, useParams } from "react-router-dom";
import { Button, ButtonLink, Checkbox, ErrorBox, Input, Notice, Textarea, useToast } from "../../components/ui";
import { api, fileToDataUrl } from "../../lib/api";
import { homeFor, useAuth } from "../../lib/auth";

export function AuthShell({ heading, children }: { heading: ReactNode; children: ReactNode }) {
  return (
    <div className="max-w-[1312px] mx-auto px-4 sm:px-8 py-8 sm:py-14 grid lg:grid-cols-[560px_1fr] gap-6 lg:gap-6 items-center">
      <div>
        <p className="text-[12px] text-brand tracking-wide">METRO KITCHEN INNOVATIONS INC.</p>
        <h1 className="text-[34px] sm:text-[48px] font-bold leading-[1.15] mt-4 whitespace-pre-line">{heading}</h1>
        <p className="text-[16px] sm:text-[18px] text-muted mt-6">Secure access to the right experience. Retail, wholesale and internal workspaces stay separate.</p>
      </div>
      <div className="bg-white border border-line rounded-2xl p-6 sm:p-10">{children}</div>
    </div>
  );
}

const PORTALS = {
  retail: { title: "Retail Login", sub: "Welcome back to Top Tokyo Grocers.", heading: "A better kitchen\nstarts here.", cta: "Sign in to retail", register: ["Create retail account", "/register/retail"] },
  business: { title: "Business Login", sub: "Approved business accounts only.", heading: "Your business,\nwell supplied.", cta: "Sign in to business", register: ["Register your business", "/register/business"] },
  staff: { title: "Internal Staff Login", sub: "Use your assigned departmental account.", heading: "Your team.\nYour workspace.", cta: "Sign in to workspace", register: null },
} as const;

export function Login() {
  const { portal = "retail" } = useParams();
  const cfg = PORTALS[portal as keyof typeof PORTALS] ?? PORTALS.retail;
  const { refresh } = useAuth();
  const navigate = useNavigate();
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [remember, setRemember] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const submit = async (e: React.FormEvent) => {
    e.preventDefault();
    setBusy(true); setError(null);
    try {
      await api.post("/auth/login", { email, password, portal, remember });
      const u = await refresh();
      navigate(homeFor(u), { replace: true });
    } catch (err: any) { setError(err.message); }
    finally { setBusy(false); }
  };

  return (
    <AuthShell heading={cfg.heading}>
      <form onSubmit={submit} className="space-y-6">
        <div>
          <h2 className="text-[28px] sm:text-[30px] font-bold">{cfg.title}</h2>
          <p className="text-muted mt-3">{cfg.sub}</p>
        </div>
        {error && <ErrorBox>{error}</ErrorBox>}
        <Input label="Email address" type="email" autoComplete="email" required value={email} onChange={(e) => setEmail(e.target.value)} placeholder="name@example.com" />
        <Input label="Password" type="password" autoComplete="current-password" required value={password} onChange={(e) => setPassword(e.target.value)} placeholder="Enter your password" />
        <Checkbox label="Remember this device" checked={remember} onChange={setRemember} />
        <div className="flex flex-col items-start gap-4">
          <Button variant="primary" type="submit" loading={busy}>{cfg.cta}</Button>
          <ButtonLink to="/forgot-password">Forgot password</ButtonLink>
          {cfg.register && <ButtonLink to={cfg.register[1]}>{cfg.register[0]}</ButtonLink>}
        </div>
        <p className="text-[12px] text-muted">Your permissions are assigned to your account.</p>
      </form>
    </AuthShell>
  );
}

export function RegisterRetail() {
  const { refresh } = useAuth();
  const navigate = useNavigate();
  const [f, setF] = useState({ fullName: "", email: "", phone: "", password: "" });
  const [agree, setAgree] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const set = (k: keyof typeof f) => (e: React.ChangeEvent<HTMLInputElement>) => setF({ ...f, [k]: e.target.value });
  const submit = async (e: React.FormEvent) => {
    e.preventDefault(); setBusy(true); setError(null);
    try { await api.post("/auth/register/retail", { ...f, agree }); await refresh(); navigate("/shop"); }
    catch (err: any) { setError(err.message); } finally { setBusy(false); }
  };
  return (
    <AuthShell heading={"A better kitchen\nstarts here."}>
      <form onSubmit={submit} className="space-y-6">
        <div><h2 className="text-[30px] font-bold">B2C Registration</h2><p className="text-muted mt-3">Create your retail shopping account.</p></div>
        {error && <ErrorBox>{error}</ErrorBox>}
        <Input label="Full name" required value={f.fullName} onChange={set("fullName")} />
        <Input label="Email address" type="email" required value={f.email} onChange={set("email")} />
        <Input label="Mobile number" required value={f.phone} onChange={set("phone")} placeholder="09XX XXX XXXX" />
        <Input label="Password" type="password" required minLength={8} value={f.password} onChange={set("password")} hint="(at least 8 characters)" />
        <Checkbox label="I agree to the terms and privacy policy." checked={agree} onChange={setAgree} />
        <Button variant="primary" type="submit" loading={busy}>Create retail account</Button>
        <p className="text-[12px] text-muted">Already have an account? <Link className="text-brand" to="/login/retail">Sign in</Link></p>
      </form>
    </AuthShell>
  );
}

export function BusinessForm({ initial, onSubmit, cta, withAccount }: { initial?: any; onSubmit: (body: any) => Promise<void>; cta: string; withAccount: boolean }) {
  const [f, setF] = useState({ businessName: initial?.business_name ?? "", contactName: initial?.contact_name ?? "", email: "", phone: initial?.phone ?? "", businessAddress: initial?.business_address ?? "", password: "" });
  const [files, setFiles] = useState<{ permit?: File; bir?: File }>({});
  const [agree, setAgree] = useState(!withAccount);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const set = (k: keyof typeof f) => (e: React.ChangeEvent<HTMLInputElement | HTMLTextAreaElement>) => setF({ ...f, [k]: e.target.value });
  const submit = async (e: React.FormEvent) => {
    e.preventDefault(); setBusy(true); setError(null);
    try {
      const documents = [];
      if (files.permit) documents.push({ type: "Business permit", filename: files.permit.name, dataUrl: await fileToDataUrl(files.permit) });
      if (files.bir) documents.push({ type: "BIR Certificate of Registration", filename: files.bir.name, dataUrl: await fileToDataUrl(files.bir) });
      await onSubmit({ ...f, documents, agree });
    } catch (err: any) { setError(err.message); } finally { setBusy(false); }
  };
  const fileInput = (label: string, key: "permit" | "bir") => (
    <label className="block">
      <span className="block text-[13px] font-medium mb-1.5">{label} <span className="text-muted font-normal">(PDF, PNG or JPG, up to 5 MB)</span></span>
      <input type="file" accept=".pdf,.png,.jpg,.jpeg" className="block w-full text-[13px] file:mr-3 file:h-9 file:px-3 file:rounded-md file:border file:border-line file:bg-white file:text-[13px]"
        onChange={(e) => setFiles({ ...files, [key]: e.target.files?.[0] })} />
    </label>
  );
  return (
    <form onSubmit={submit} className="space-y-5">
      {error && <ErrorBox>{error}</ErrorBox>}
      <Input label="Registered business name" required value={f.businessName} onChange={set("businessName")} />
      <Input label="Contact person" required value={f.contactName} onChange={set("contactName")} />
      {withAccount && <Input label="Business email" type="email" required value={f.email} onChange={set("email")} />}
      <Input label="Business phone" required value={f.phone} onChange={set("phone")} />
      <Textarea label="Business address" required value={f.businessAddress} onChange={set("businessAddress")} />
      {withAccount && <Input label="Password" type="password" required minLength={8} value={f.password} onChange={set("password")} hint="(at least 8 characters)" />}
      {fileInput("Business permit", "permit")}
      {fileInput("BIR Certificate of Registration (Form 2303)", "bir")}
      {withAccount && <Checkbox label="I agree to the terms and privacy policy." checked={agree} onChange={setAgree} />}
      <Button variant="primary" type="submit" loading={busy}>{cta}</Button>
    </form>
  );
}

export function RegisterBusiness() {
  const { refresh } = useAuth();
  const navigate = useNavigate();
  return (
    <AuthShell heading={"Build a lasting\nkitchen partnership."}>
      <div className="mb-6"><h2 className="text-[30px] font-bold">B2B Registration</h2><p className="text-muted mt-3">Apply for wholesale access. Governance approval is required.</p></div>
      <BusinessForm withAccount cta="Submit business application" onSubmit={async (body) => {
        await api.post("/auth/register/business", body);
        await refresh();
        navigate("/b2b/status");
      }} />
    </AuthShell>
  );
}

export function ForgotPassword() {
  const [email, setEmail] = useState("");
  const [msg, setMsg] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  return (
    <AuthShell heading={"A better kitchen\nstarts here."}>
      <form className="space-y-6" onSubmit={async (e) => { e.preventDefault(); setBusy(true); const r = await api.post("/auth/forgot", { email }).catch((x) => ({ message: x.message })); setMsg(r.message); setBusy(false); }}>
        <div><h2 className="text-[30px] font-bold">Forgot Password</h2><p className="text-muted mt-3">Enter your registered email. If an account exists, a reset link will be sent.</p></div>
        {msg && <Notice tone="green">{msg}</Notice>}
        <Input label="Email address" type="email" required value={email} onChange={(e) => setEmail(e.target.value)} />
        <div className="flex flex-col items-start gap-4">
          <Button variant="primary" type="submit" loading={busy}>Send reset link</Button>
          <ButtonLink to="/login/retail">Back to login</ButtonLink>
        </div>
      </form>
    </AuthShell>
  );
}

export function Unauthorized() {
  const { user } = useAuth();
  return (
    <AuthShell heading={"A better kitchen\nstarts here."}>
      <h2 className="text-[30px] font-bold">Unauthorized Access</h2>
      <p className="text-[22px] font-semibold mt-6">Access restricted</p>
      <p className="text-[13px] text-muted mt-4">403 / Your role does not authorize this page</p>
      <p className="text-muted mt-6">Return to your assigned workspace. Contact your administrator if you believe this is a mistake.</p>
      <ButtonLink to={user ? homeFor(user) : "/"} className="mt-6">{user ? "Return to my workspace" : "Return to sign in"}</ButtonLink>
    </AuthShell>
  );
}

const DEMO = [
  ["B2C Retail Customer", "Role-specific sample workflow", "customer@demo.mki.ph", "retail"],
  ["B2B Business Partner", "Role-specific sample workflow", "partner@demo.mki.ph", "business"],
  ["Super Admin", "Access, governance and configuration", "superadmin@mki.ph", "staff"],
  ["Finance Admin", "Payment verification and collections", "finance@mki.ph", "staff"],
  ["Purchasing Admin", "Orders, fulfillment and inventory", "purchasing@mki.ph", "staff"],
  ["Marketing Admin", "Aggregated analytics • Read-only", "marketing@mki.ph", "staff"],
];

/** Academic demo: one click signs in as a seeded sample account for each role. */
export function DemoSwitcher() {
  const { refresh, logout } = useAuth();
  const navigate = useNavigate();
  const toast = useToast();
  const [busy, setBusy] = useState<string | null>(null);
  const go = async (email: string, portal: string) => {
    setBusy(email);
    try {
      await logout().catch(() => {});
      await api.post("/auth/login", { email, password: "Mki@2026!", portal });
      navigate(homeFor(await refresh()));
    } catch (e: any) { toast(e.message, "error"); } finally { setBusy(null); }
  };
  return (
    <div className="max-w-[1312px] mx-auto px-4 sm:px-8 py-10 sm:py-14">
      <p className="text-[12px] text-brand tracking-wide">ACADEMIC PRESENTATION ONLY</p>
      <h1 className="text-[30px] font-bold mt-4">Choose a demonstration workspace.</h1>
      <p className="text-muted mt-4">Demo navigation signs in to a preconfigured sample account. In production, each person signs in with their own account and sees only their role's workspace. Demo password for all sample accounts: <code className="text-ink">Mki@2026!</code></p>
      <div className="grid md:grid-cols-2 gap-6 mt-6">
        {DEMO.map(([t, d, email, portal]) => (
          <div key={email} className="bg-white border border-line rounded-xl p-8">
            <h3 className="text-[22px] font-semibold">{t}</h3>
            <p className="text-muted mt-5">{d}</p>
            <p className="text-[12px] text-muted mt-1">{email}</p>
            <Button variant="primary" className="mt-5" loading={busy === email} onClick={() => go(email, portal)}>Demo / {t}</Button>
          </div>
        ))}
      </div>
    </div>
  );
}

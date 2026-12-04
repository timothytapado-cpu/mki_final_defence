import { useEffect, useState } from "react";
import { Link, useNavigate, useParams } from "react-router-dom";
import { Badge, Button, ButtonLink, Card, Checkbox, DL, FilterBar, Grid, Input, Loading, Metric, Modal, Notice, PageHeader, Select, Table, Textarea, cx, useAction } from "../../components/ui";
import { BarCompare, HBar, SERIES } from "../../components/charts";
import { api, qs } from "../../lib/api";
import { useApi } from "../../lib/useApi";
import { useAuth } from "../../lib/auth";
import { ROLE_LABEL, date, dateTime, shortDateTime } from "../../lib/format";

const CRUMB = ["Super Admin", "Access governance"];
const STAFF = ["SUPER_ADMIN", "PURCHASING", "FINANCE", "MARKETING"];
const statusBadge = (s: string) => <Badge tone={s === "active" ? "green" : s === "pending" ? "amber" : "red"}>{s}</Badge>;
const outcomeBadge = (s: string) => <Badge tone={s === "success" ? "green" : s === "denied" ? "red" : "amber"}>{s}</Badge>;

export function Dashboard() {
  const { data, loading } = useApi<any>("/admin/dashboard");
  const over = useApi<any>("/admin/oversight");
  const navigate = useNavigate();
  if (loading || !data) return <Loading />;
  const k = data.kpis;
  return (
    <>
      <PageHeader crumbs={CRUMB} title="Super Admin Dashboard" subtitle="Access, roles, approvals and audit  •  Read-only oversight of departmental work" />
      <Grid className="mb-6">
        <Metric label="User accounts" value={k.users} note={`${k.admins} active staff`} tone="muted" to="/admin/users" />
        <Metric label="Pending B2B applications" value={k.pending_applications} note="Awaiting your review" tone={k.pending_applications ? "brand" : "ok"} to="/admin/applications" />
        <Metric label="Audit events (24h)" value={k.events_24h} note="All roles" tone="muted" to="/admin/audit" />
        <Metric label="Denied / failed (7 days)" value={k.denied_7d} note="Access attempts" tone={k.denied_7d ? "brand" : "ok"} to="/admin/audit" />
      </Grid>
      {over.data && (
        <Card title="Portal oversight (read-only)" className="mb-6">
          <div className="grid grid-cols-2 sm:grid-cols-4 gap-4">
            {[["Open orders", over.data.open_orders], ["Payments to verify", over.data.payments_pending], ["Low-stock items", over.data.low_stock], ["Cancellation requests", over.data.cancellations_pending]].map(([l, v]) => (
              <div key={l as string}><p className="text-muted text-[13px]">{l}</p><p className="text-[28px] font-semibold">{v}</p></div>
            ))}
          </div>
          <p className="text-[12px] text-muted mt-3">Super Admin does not process orders, verify payments or edit inventory. These are handled by Purchasing and Finance.</p>
        </Card>
      )}
      <div className="grid lg:grid-cols-[1fr_420px] gap-6 items-start mb-6">
        <Card title="New accounts per month">
          <p className="text-[12px] text-muted mb-3">Last 12 months  •  Red: retail customers  /  Charcoal: business partners</p>
          <BarCompare money={false} stacked keys={["Retail customers", "Business partners"]}
            data={data.signups.map((m: any) => ({ label: m.label.slice(0, 3) + " " + m.label.slice(-2), "Retail customers": m.retail, "Business partners": m.business }))} />
        </Card>
        <Card title="Accounts by role">
          <HBar money={false} color={SERIES.B2B} data={data.byRole.map((r: any) => ({ label: r.name.replace(" Department", ""), value: r.n }))} />
        </Card>
      </div>
      <div>
        <Card title="Recent audit activity">
          <Table rowKey={(r: any) => r.audit_id} rows={data.recent} onRow={(r: any) => navigate(`/admin/audit/${r.audit_id}`)} cols={[
            { key: "t", label: "Time", render: (r: any) => shortDateTime(r.created_at) }, { key: "a", label: "Action", render: (r: any) => <code className="text-[12px]">{r.action}</code> },
            { key: "u", label: "Actor", render: (r: any) => r.actor ?? "System" }, { key: "r", label: "Role", render: (r: any) => r.role ?? "—" }, { key: "o", label: "Outcome", render: (r: any) => outcomeBadge(r.outcome) }]} />
        </Card>
      </div>
    </>
  );
}

export function Users() {
  const [f, setF] = useState({ search: "", role: "all", status: "all" });
  const [applied, setApplied] = useState(f);
  const { data, loading } = useApi<any[]>(`/admin/users${qs(applied)}`);
  const navigate = useNavigate();
  return (
    <>
      <PageHeader crumbs={CRUMB} title="User Management" subtitle="All customer, partner and staff accounts." actions={<ButtonLink variant="primary" to="/admin/admins/new">Create admin account</ButtonLink>} />
      <FilterBar onApply={() => setApplied(f)}>
        <Input label="Search" placeholder="Name, business or email" value={f.search} onChange={(e) => setF({ ...f, search: e.target.value })} />
        <Select label="Role" value={f.role} onChange={(e) => setF({ ...f, role: e.target.value })}><option value="all">All roles</option>{Object.entries(ROLE_LABEL).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select>
        <Select label="Status" value={f.status} onChange={(e) => setF({ ...f, status: e.target.value })}><option value="all">All</option>{["active", "pending", "rejected", "deactivated"].map((s) => <option key={s}>{s}</option>)}</Select>
      </FilterBar>
      <Card title={`${data?.length ?? ""} account(s)`}>
        {loading && !data ? <Loading /> : <Table rowKey={(r: any) => r.user_id} rows={data ?? []} onRow={(r: any) => navigate(`/admin/users/${r.user_id}`)} cols={[
          { key: "n", label: "Name", render: (r: any) => <span className="font-medium">{r.business_name ?? r.display_name}</span> }, { key: "e", label: "Email", render: (r: any) => r.email },
          { key: "r", label: "Role", render: (r: any) => ROLE_LABEL[r.role] }, { key: "s", label: "Status", render: (r: any) => statusBadge(r.status) },
          { key: "c", label: "Created", render: (r: any) => date(r.created_at) }, { key: "l", label: "Last login", render: (r: any) => r.last_login ? shortDateTime(r.last_login) : "—" }]} />}
      </Card>
    </>
  );
}

export function UserDetail() {
  const { id } = useParams();
  const { user: me } = useAuth();
  const { data, loading, reload } = useApi<any>(`/admin/users/${id}`);
  const [modal, setModal] = useState<"active" | "deactivated" | "override" | null>(null);
  const [reason, setReason] = useState("");
  const [perm, setPerm] = useState("");
  const [effect, setEffect] = useState<"allow" | "deny" | "none">("deny");
  const { busy, run } = useAction();
  if (loading || !data) return <Loading />;
  const u = data.user;
  const isStaff = STAFF.includes(u.role);
  return (
    <>
      <PageHeader crumbs={[...CRUMB, "Users"]} title={u.business_name ?? u.display_name} subtitle={`${u.email}  •  ${ROLE_LABEL[u.role]}`}
        actions={<>
          {isStaff && <ButtonLink to={`/admin/admins/${u.user_id}/edit`}>Edit admin account</ButtonLink>}
          {u.role === "B2B_PARTNER" && u.status === "pending" && <ButtonLink variant="primary" to="/admin/applications">Review application</ButtonLink>}
          {u.user_id !== me?.id && (u.status === "deactivated"
            ? <Button variant="primary" onClick={() => { setReason(""); setModal("active"); }}>Reactivate</Button>
            : u.status === "active" && <Button variant="danger" onClick={() => { setReason(""); setModal("deactivated"); }}>Deactivate</Button>)}
        </>} />
      <Grid cols={2} className="mb-6">
        <Card title="Account"><DL items={[["Status", statusBadge(u.status)], ["Role", ROLE_LABEL[u.role]], ["Created", dateTime(u.created_at)], ["Last login", dateTime(u.last_login)], ["Orders placed", data.orderCount], ["Business", u.business_name]]} /></Card>
        <Card title="Permission overrides" action={u.user_id !== me?.id && <Button onClick={() => { setPerm(""); setEffect("deny"); setReason(""); setModal("override"); }}>Change override</Button>}>
          {data.overrides.length ? <ul className="space-y-2 text-[13px]">{data.overrides.map((o: any) => <li key={o.code}><Badge tone={o.effect === "allow" ? "green" : "red"}>{o.effect}</Badge> <code>{o.code}</code></li>)}</ul>
            : <p className="text-muted">None. This account uses its role's permissions.</p>}
          <p className="text-[12px] text-muted mt-4">Overrides that would break separation of duties (for example, letting Marketing verify payments) are refused and logged.</p>
        </Card>
      </Grid>
      <Card title="Recent activity">
        <Table rowKey={(r: any) => r.audit_id} rows={data.activity} empty="No recorded activity." cols={[
          { key: "t", label: "Time", render: (r: any) => shortDateTime(r.created_at) }, { key: "a", label: "Action", render: (r: any) => <code className="text-[12px]">{r.action}</code> },
          { key: "e", label: "Entity", render: (r: any) => `${r.entity_name ?? ""} ${r.entity_key ?? ""}` }, { key: "o", label: "Outcome", render: (r: any) => outcomeBadge(r.outcome) }]} />
      </Card>
      <Modal open={modal === "override"} onClose={() => setModal(null)} title="Change permission override"
        footer={<><Button onClick={() => setModal(null)}>Cancel</Button><Button variant="primary" loading={busy} disabled={!perm || reason.trim().length < 5} onClick={async () => {
          if (await run(() => api.put(`/admin/users/${u.user_id}/permissions`, { permissionId: Number(perm), effect, reason }), "Override saved")) { setModal(null); reload(); }
        }}>Save override</Button></>}>
        <div className="grid sm:grid-cols-2 gap-4">
          <Select label="Permission" value={perm} onChange={(e) => setPerm(e.target.value)}>
            <option value="">Choose a permission</option>
            {data.permissions.map((p: any) => <option key={p.permission_id} value={p.permission_id}>{p.code}</option>)}
          </Select>
          <Select label="Effect" value={effect} onChange={(e) => setEffect(e.target.value as any)}>
            <option value="deny">Deny (take away)</option><option value="allow">Allow (add)</option><option value="none">Remove override</option>
          </Select>
          <Textarea className="sm:col-span-2" label="Reason (recorded in the audit trail)" value={reason} onChange={(e) => setReason(e.target.value)} />
        </div>
      </Modal>
      <Modal open={modal === "active" || modal === "deactivated"} onClose={() => setModal(null)} title={modal === "active" ? "Reactivate account" : "Deactivate account"}
        footer={<><Button onClick={() => setModal(null)}>Cancel</Button><Button variant="primary" loading={busy} disabled={reason.trim().length < 3} onClick={async () => {
          if (await run(() => api.post(`/admin/users/${u.user_id}/status`, { status: modal, reason }), "Account updated")) { setModal(null); reload(); }
        }}>Confirm</Button></>}>
        <p className="text-muted mb-4">{modal === "deactivated" ? "The person will be signed out and can no longer sign in. Their records are kept." : "The person will be able to sign in again."}</p>
        <Textarea label="Reason (recorded in the audit trail)" value={reason} onChange={(e) => setReason(e.target.value)} />
      </Modal>
    </>
  );
}

export function Admins() {
  const { data, loading } = useApi<any[]>("/admin/users?staff=true");
  const navigate = useNavigate();
  return (
    <>
      <PageHeader crumbs={CRUMB} title="Admin Accounts" subtitle="Departmental accounts. Each department has its own workspace, menu and permissions." actions={<ButtonLink variant="primary" to="/admin/admins/new">Create admin account</ButtonLink>} />
      <Card>{loading && !data ? <Loading /> : <Table rowKey={(r: any) => r.user_id} rows={data ?? []} onRow={(r: any) => navigate(`/admin/users/${r.user_id}`)} cols={[
        { key: "n", label: "Name", render: (r: any) => <span className="font-medium">{r.display_name}</span> }, { key: "e", label: "Email", render: (r: any) => r.email },
        { key: "r", label: "Department", render: (r: any) => ROLE_LABEL[r.role] }, { key: "s", label: "Status", render: (r: any) => statusBadge(r.status) },
        { key: "l", label: "Last login", render: (r: any) => r.last_login ? shortDateTime(r.last_login) : "—" },
        { key: "x", label: "", render: (r: any) => <Link className="text-brand text-[12px]" onClick={(e) => e.stopPropagation()} to={`/admin/admins/${r.user_id}/edit`}>Edit</Link> }]} />}</Card>
    </>
  );
}

/** Create Admin Account / Edit Admin Account. */
export function AdminForm() {
  const { id } = useParams();
  const navigate = useNavigate();
  const existing = useApi<any>(id ? `/admin/users/${id}` : null);
  const [f, setF] = useState({ fullName: "", email: "", role: "PURCHASING", password: "" });
  const { busy, run } = useAction();
  useEffect(() => { if (existing.data) setF({ fullName: existing.data.user.display_name, email: existing.data.user.email, role: existing.data.user.role, password: "" }); }, [existing.data]);
  if (id && !existing.data) return <Loading />;
  return (
    <div className="max-w-3xl">
      <PageHeader crumbs={[...CRUMB, "Admin accounts"]} title={id ? "Edit Admin Account" : "Create Admin Account"} />
      <Card>
        <form className="grid sm:grid-cols-2 gap-4" onSubmit={async (e) => {
          e.preventDefault();
          const r = await run(() => id ? api.put(`/admin/admins/${id}`, { fullName: f.fullName, role: f.role, resetPassword: f.password || undefined }) : api.post("/admin/admins", f), id ? "Admin account updated" : "Admin account created");
          if (r) navigate(id ? `/admin/users/${id}` : "/admin/admins");
        }}>
          <Input label="Full name" required value={f.fullName} onChange={(e) => setF({ ...f, fullName: e.target.value })} />
          <Input label="Work email" type="email" required disabled={!!id} value={f.email} onChange={(e) => setF({ ...f, email: e.target.value })} />
          <Select label="Department role" value={f.role} onChange={(e) => setF({ ...f, role: e.target.value })}>{STAFF.map((r) => <option key={r} value={r}>{ROLE_LABEL[r]}</option>)}</Select>
          <Input label={id ? "Reset password (optional)" : "Temporary password"} type="password" required={!id} minLength={8} value={f.password} onChange={(e) => setF({ ...f, password: e.target.value })} />
          <div className="sm:col-span-2"><Notice>Role assignment decides the workspace this person sees. Purchasing confirms orders, Finance verifies payments, Marketing views aggregated analytics. The change is logged.</Notice></div>
          <div className="sm:col-span-2 flex gap-2"><Button variant="primary" type="submit" loading={busy}>{id ? "Save changes" : "Create account"}</Button><Button type="button" onClick={() => navigate(-1)}>Cancel</Button></div>
        </form>
      </Card>
    </div>
  );
}

export function Applications() {
  const [status, setStatus] = useState("pending");
  const { data, loading } = useApi<any[]>(`/admin/applications?status=${status}`);
  const navigate = useNavigate();
  return (
    <>
      <PageHeader crumbs={CRUMB} title="B2B Applications" subtitle="Business partners get wholesale access only after Super Admin approval." />
      <div className="flex gap-2 mb-4 flex-wrap">{["pending", "approved", "rejected", "all"].map((s) => <Button key={s} variant={s === status ? "primary" : "secondary"} onClick={() => setStatus(s)}>{s[0].toUpperCase() + s.slice(1)}</Button>)}</div>
      <Card>{loading && !data ? <Loading /> : <Table rowKey={(r: any) => r.application_id} rows={data ?? []} onRow={(r: any) => navigate(`/admin/applications/${r.application_id}`)} empty="No applications in this list." cols={[
        { key: "r", label: "Reference", render: (r: any) => <span className="font-medium">{r.reference}</span> }, { key: "b", label: "Business", render: (r: any) => r.business_name },
        { key: "c", label: "Contact", render: (r: any) => r.contact_name }, { key: "d", label: "Documents", render: (r: any) => r.document_count },
        { key: "s", label: "Submitted", render: (r: any) => date(r.submitted_at) }, { key: "x", label: "Status", render: (r: any) => statusBadge(r.status === "approved" ? "active" : r.status) }]} />}</Card>
    </>
  );
}

/** Business Application Details + Approval / Rejection Confirmation. */
export function ApplicationDetail() {
  const { id } = useParams();
  const { data, loading, reload } = useApi<any>(`/admin/applications/${id}`);
  const [modal, setModal] = useState<"approved" | "rejected" | null>(null);
  const [reason, setReason] = useState("");
  const [dueDays, setDueDays] = useState("30");
  const { busy, run } = useAction();
  if (loading || !data) return <Loading />;
  const a = data.application;
  return (
    <>
      <PageHeader crumbs={[...CRUMB, "B2B applications"]} title={a.business_name} subtitle={`${a.reference}  •  Application #${a.application_no}  •  Submitted ${dateTime(a.submitted_at)}`}
        actions={a.status === "pending" ? <><Button variant="danger" onClick={() => { setReason(""); setModal("rejected"); }}>Reject</Button><Button variant="primary" onClick={() => { setReason("Documents verified"); setModal("approved"); }}>Approve</Button></> : statusBadge(a.status === "approved" ? "active" : a.status)} />
      <Grid cols={2} className="mb-6">
        <Card title="Business details"><DL items={[["Business name", a.business_name], ["Contact person", a.contact_name], ["Email", a.contact_email], ["Phone", a.phone], ["Address", a.business_address], ["Account status", a.account_status]]} /></Card>
        <Card title="Documents">
          {data.documents.length ? <ul className="space-y-2 text-[13px]">{data.documents.map((d: any) => (
            <li key={d.document_id} className="flex justify-between gap-3 border border-line rounded-md px-3 py-2"><span>{d.document_type}<span className="text-muted block text-[12px]">{d.original_filename}</span></span>
              <a className="text-brand text-[12px] self-center" href={`/api/admin/documents/${d.document_id}`} target="_blank" rel="noreferrer">Open</a></li>
          ))}</ul> : <p className="text-muted">No documents uploaded.</p>}
          {a.status !== "pending" && <div className="mt-4"><DL items={[["Reviewed by", a.reviewed_by_email], ["Reviewed", dateTime(a.reviewed_at)], ["Reason", a.review_reason]]} /></div>}
        </Card>
      </Grid>
      {data.previous.length > 0 && <Card title="Previous applications"><Table rowKey={(r: any) => r.application_id} rows={data.previous} cols={[
        { key: "n", label: "#", render: (r: any) => r.application_no }, { key: "s", label: "Status", render: (r: any) => r.status }, { key: "r", label: "Reason", render: (r: any) => r.review_reason }, { key: "d", label: "Reviewed", render: (r: any) => date(r.reviewed_at) }]} /></Card>}
      <Modal open={!!modal} onClose={() => setModal(null)} title={modal === "approved" ? "Approval confirmation" : "Rejection confirmation"}
        footer={<><Button onClick={() => setModal(null)}>Cancel</Button><Button variant="primary" loading={busy} disabled={reason.trim().length < 3} onClick={async () => {
          if (await run(() => api.post(`/admin/applications/${a.application_id}/review`, { decision: modal, reason, dueDays: Number(dueDays) }), modal === "approved" ? "Business approved" : "Application rejected")) { setModal(null); reload(); }
        }}>{modal === "approved" ? "Approve business" : "Reject application"}</Button></>}>
        {modal === "approved" ? <>
          <p className="text-muted mb-4">{a.business_name} will get access to the wholesale catalog and B2B pricing.</p>
          <Select label="Payment terms" value={dueDays} onChange={(e) => setDueDays(e.target.value)}>{["0", "7", "15", "30", "45", "60"].map((d) => <option key={d} value={d}>{d === "0" ? "Due on delivery" : `${d} days after delivery`}</option>)}</Select>
        </> : <p className="text-muted mb-4">The applicant sees this reason and can resubmit.</p>}
        <Textarea className="mt-4" label="Reason" value={reason} onChange={(e) => setReason(e.target.value)} />
      </Modal>
    </>
  );
}

export function Roles() {
  const { data, loading } = useApi<any[]>("/admin/roles");
  const navigate = useNavigate();
  return (
    <>
      <PageHeader crumbs={CRUMB} title="Role Management" subtitle="Six roles. Each department has its own dashboard and permissions; there is no generic admin." actions={<ButtonLink to="/admin/permissions">Open permission matrix</ButtonLink>} />
      <Card>{loading && !data ? <Loading /> : <Table rowKey={(r: any) => r.role_id} rows={data ?? []} onRow={(r: any) => navigate(`/admin/roles/${r.role_id}`)} cols={[
        { key: "n", label: "Role", render: (r: any) => <span className="font-medium">{r.name}</span> }, { key: "c", label: "Code", render: (r: any) => <code className="text-[12px]">{r.code}</code> },
        { key: "u", label: "Accounts", render: (r: any) => r.user_count }, { key: "p", label: "Permissions", render: (r: any) => r.permission_count }]} />}</Card>
    </>
  );
}

export function RoleDetail() {
  const { id } = useParams();
  const { data, loading } = useApi<any>(`/admin/roles/${id}`);
  if (loading || !data) return <Loading />;
  return (
    <>
      <PageHeader crumbs={[...CRUMB, "Roles"]} title={data.role.name} subtitle={<code>{data.role.code}</code>} actions={<ButtonLink to="/admin/permissions">Edit in permission matrix</ButtonLink>} />
      <Grid cols={2}>
        <Card title="Permissions">
          <ul className="space-y-2 text-[13px]">{data.permissions.map((p: any) => (
            <li key={p.permission_id} className={cx("flex gap-3", !p.granted && "opacity-40")}><span>{p.granted ? "✓" : "–"}</span><span><code className="text-[12px]">{p.code}</code><span className="block text-muted">{p.description}</span></span></li>
          ))}</ul>
        </Card>
        <Card title={`Accounts (${data.users.length})`}>
          <ul className="space-y-2 text-[13px]">{data.users.map((u: any) => <li key={u.user_id}><Link className="hover:text-brand" to={`/admin/users/${u.user_id}`}>{u.business_name ?? u.display_name}</Link> <span className="text-muted">{u.email}</span></li>)}</ul>
        </Card>
      </Grid>
    </>
  );
}

export function PermissionMatrix() {
  const { data, loading, reload } = useApi<any>("/admin/permissions/matrix");
  const { run } = useAction();
  if (loading || !data) return <Loading />;
  const granted = new Set(data.grants.map((g: any) => `${g.role_id}:${g.permission_id}`));
  const locked = (role: string, code: string) => (data.separationRules?.[role] ?? []).includes(code);
  return (
    <>
      <PageHeader crumbs={CRUMB} title="Permission Matrix" subtitle="Separation-of-duty rules are enforced: Purchasing can't verify payments, Finance can't change orders or inventory, Marketing is read-only. A dash marks a combination that can never be granted." />
      <Card pad>
        <div className="overflow-x-auto">
          <table className="text-[12px] min-w-[860px] w-full">
            <thead><tr className="text-muted"><th className="text-left font-normal py-2 pr-3">Permission</th>{data.roles.map((r: any) => <th key={r.role_id} className="font-normal px-2 py-2 text-center">{ROLE_LABEL[r.code]}</th>)}</tr></thead>
            <tbody>{data.permissions.map((p: any) => (
              <tr key={p.permission_id} className="border-t border-line">
                <td className="py-2 pr-3"><code>{p.code}</code><span className="block text-muted">{p.description}</span></td>
                {data.roles.map((r: any) => {
                  const on = granted.has(`${r.role_id}:${p.permission_id}`);
                  if (locked(r.code, p.code)) return <td key={r.role_id} className="text-center px-2 text-muted" title="Blocked by separation of duties">—</td>;
                  return <td key={r.role_id} className="text-center px-2"><Checkbox label="" checked={on} onChange={async (v) => { if (await run(() => api.put("/admin/permissions/matrix", { roleId: r.role_id, permissionId: p.permission_id, granted: v }), v ? "Permission granted" : "Permission revoked")) reload(); }} /></td>;
                })}
              </tr>
            ))}</tbody>
          </table>
        </div>
      </Card>
    </>
  );
}

export function Audit() {
  const [f, setF] = useState({ search: "", outcome: "all", role: "all" });
  const [applied, setApplied] = useState({ ...f, page: 1 });
  const { data, loading } = useApi<any>(`/admin/audit${qs(applied)}`);
  const navigate = useNavigate();
  return (
    <>
      <PageHeader crumbs={CRUMB} title="Audit Trail" subtitle="Append-only. Nobody, including Super Admin, can edit or delete audit records." />
      <FilterBar onApply={() => setApplied({ ...f, page: 1 })}>
        <Input label="Search" placeholder="Action, entity or email" value={f.search} onChange={(e) => setF({ ...f, search: e.target.value })} />
        <Select label="Outcome" value={f.outcome} onChange={(e) => setF({ ...f, outcome: e.target.value })}><option value="all">All</option><option value="success">Success</option><option value="denied">Denied</option><option value="failure">Failure</option></Select>
        <Select label="Acting role" value={f.role} onChange={(e) => setF({ ...f, role: e.target.value })}><option value="all">All roles</option>{Object.entries(ROLE_LABEL).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select>
      </FilterBar>
      <Card title={data ? `${data.total} event(s)` : ""}>
        {loading && !data ? <Loading /> : <>
          <Table rowKey={(r: any) => r.audit_id} rows={data?.rows ?? []} onRow={(r: any) => navigate(`/admin/audit/${r.audit_id}`)} cols={[
            { key: "t", label: "Time", render: (r: any) => shortDateTime(r.created_at) }, { key: "a", label: "Action", render: (r: any) => <code className="text-[12px]">{r.action}</code> },
            { key: "e", label: "Entity", render: (r: any) => <span className="line-clamp-1 max-w-56 inline-block align-middle">{r.entity_name} {r.entity_key}</span> },
            { key: "u", label: "Actor", render: (r: any) => r.actor ?? "System" }, { key: "r", label: "Role", render: (r: any) => r.role ?? "—" }, { key: "o", label: "Outcome", render: (r: any) => outcomeBadge(r.outcome) }]} />
          {data && data.total > 50 && <div className="flex gap-2 items-center mt-4 text-[12px]">
            <Button disabled={applied.page <= 1} onClick={() => setApplied({ ...applied, page: applied.page - 1 })}>Previous</Button>
            <span>Page {applied.page} of {Math.ceil(data.total / 50)}</span>
            <Button disabled={applied.page >= Math.ceil(data.total / 50)} onClick={() => setApplied({ ...applied, page: applied.page + 1 })}>Next</Button>
          </div>}
        </>}
      </Card>
    </>
  );
}

export function AuditDetail() {
  const { id } = useParams();
  const { data: a, loading } = useApi<any>(`/admin/audit/${id}`);
  if (loading || !a) return <Loading />;
  return (
    <div className="max-w-3xl">
      <PageHeader crumbs={[...CRUMB, "Audit trail"]} title="Audit Event Details" subtitle={`#${a.audit_id}`} />
      <Card className="mb-6"><DL items={[["Action", <code>{a.action}</code>], ["Outcome", outcomeBadge(a.outcome)], ["Time", dateTime(a.created_at)], ["Actor", a.actor ?? "System"], ["Acting role", a.role ?? "—"], ["Actor type", a.actor_type], ["Entity", a.entity_name], ["Entity key", a.entity_key], ["IP address", a.ip]]} /></Card>
      <Card title="Recorded changes"><pre className="text-[12px] bg-paper rounded-md p-4 overflow-auto">{a.changes ? JSON.stringify(a.changes, null, 2) : "No change data recorded."}</pre></Card>
    </div>
  );
}

const SECTIONS: Record<string, { title: string; keys: string[] }> = {
  general: { title: "System Settings", keys: ["general", "delivery_fee"] },
  vat: { title: "VAT Configuration", keys: ["vat"] },
  security: { title: "Security Settings", keys: ["security"] },
};
const FIELD_LABEL: Record<string, string> = {
  company_name: "Company name", support_email: "Support email", support_phone: "Support phone", maintenance_mode: "Maintenance mode",
  B2C: "Retail delivery fee (₱)", B2B: "Wholesale delivery fee (₱)", rate: "VAT rate (e.g. 0.12 = 12%)", retail_prices_include_vat: "Retail prices include VAT", tin: "VAT registration TIN",
  password_min_length: "Minimum password length", session_hours: "Session length (hours)", max_login_attempts: "Max failed sign-ins before lockout",
};

/** System Settings / VAT Configuration / Security Settings. */
export function SettingsPage({ section }: { section: keyof typeof SECTIONS }) {
  const s = SECTIONS[section];
  const { data, loading, reload } = useApi<any>("/admin/settings");
  const [draft, setDraft] = useState<Record<string, any>>({});
  const { busy, run } = useAction();
  useEffect(() => { if (data) setDraft(Object.fromEntries(s.keys.map((k) => [k, { ...data[k]?.value }]))); }, [data, section]); // eslint-disable-line react-hooks/exhaustive-deps
  if (loading || !data || !Object.keys(draft).length) return <Loading />;
  return (
    <div className="max-w-3xl space-y-6">
      <PageHeader crumbs={CRUMB} title={s.title} subtitle={section === "vat" ? "Retail prices are VAT-inclusive; wholesale prices are shown before VAT and VAT is added at checkout. New orders use the rate in force when they are placed." : "Changes are written to the audit trail with before and after values."} />
      {s.keys.map((k) => (
        <Card key={k} title={k === "delivery_fee" ? "Delivery fees" : k === "general" ? "Company" : k === "vat" ? "VAT" : "Sign-in & sessions"}>
          <div className="grid sm:grid-cols-2 gap-4">
            {Object.entries(draft[k] ?? {}).map(([field, v]) => typeof v === "boolean"
              ? <div key={field} className="sm:col-span-2"><Checkbox label={FIELD_LABEL[field] ?? field} checked={v} onChange={(nv) => setDraft({ ...draft, [k]: { ...draft[k], [field]: nv } })} /></div>
              : <Input key={field} label={FIELD_LABEL[field] ?? field} value={String(v)} onChange={(e) => setDraft({ ...draft, [k]: { ...draft[k], [field]: typeof data[k].value[field] === "number" ? (e.target.value === "" ? "" : Number(e.target.value)) : e.target.value } })} />)}
          </div>
          <div className="flex items-center gap-4 mt-5 flex-wrap">
            <Button variant="primary" loading={busy} onClick={async () => { if (await run(() => api.put(`/admin/settings/${k}`, draft[k]), "Settings saved")) reload(); }}>Save</Button>
            <span className="text-[12px] text-muted">Last updated {dateTime(data[k]?.updatedAt)}{data[k]?.updatedBy ? ` by ${data[k].updatedBy}` : ""}</span>
          </div>
        </Card>
      ))}
    </div>
  );
}

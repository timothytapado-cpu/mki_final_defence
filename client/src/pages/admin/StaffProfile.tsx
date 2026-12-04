import { useState } from "react";
import { Badge, Button, Card, DL, Input, PageHeader, useAction } from "../../components/ui";
import { api } from "../../lib/api";
import { useAuth } from "../../lib/auth";
import { ROLE_LABEL } from "../../lib/format";

/** Profile page shared by Super Admin, Finance, Purchasing and Marketing. */
export function StaffProfile({ crumb }: { crumb: string }) {
  const { user } = useAuth();
  const { busy, run } = useAction();
  const [pw, setPw] = useState({ current: "", next: "" });
  if (!user) return null;
  return (
    <div className="max-w-3xl space-y-6">
      <PageHeader crumbs={[crumb, "Profile"]} title={`${ROLE_LABEL[user.role]} Profile`} />
      <Card title="Account">
        <DL items={[["Name", user.displayName], ["Email", user.email], ["Role", ROLE_LABEL[user.role]], ["Status", user.status]]} />
      </Card>
      <Card title="Assigned permissions">
        <p className="text-muted text-[13px] mb-3">Permissions come from your role and are managed by the Super Admin. Every action you take is recorded in the audit trail.</p>
        <div className="flex flex-wrap gap-2">{user.permissions.map((p) => <Badge key={p}>{p}</Badge>)}</div>
      </Card>
      <Card title="Change password">
        <form className="grid sm:grid-cols-2 gap-4" onSubmit={async (e) => { e.preventDefault(); if (await run(() => api.put("/shop/password", pw), "Password updated")) setPw({ current: "", next: "" }); }}>
          <Input label="Current password" type="password" value={pw.current} onChange={(e) => setPw({ ...pw, current: e.target.value })} />
          <Input label="New password" type="password" minLength={8} value={pw.next} onChange={(e) => setPw({ ...pw, next: e.target.value })} />
          <div><Button variant="primary" type="submit" loading={busy}>Update password</Button></div>
        </form>
      </Card>
    </div>
  );
}

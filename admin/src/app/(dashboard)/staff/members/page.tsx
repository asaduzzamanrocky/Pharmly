"use client";

import { useCallback, useEffect, useState } from "react";
import { Loader2, Plus } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Pagination, SearchBox, TableState, selectClass, thClass } from "@/components/ui/data-table-parts";
import { useAuth } from "@/components/providers/AuthProvider";
import { api } from "@/lib/api";
import { describeError, usePaginated } from "@/lib/useResource";
import { cn, formatDhakaTime } from "@/lib/utils";
import { useLang } from "@/lib/i18n";

const ROLES = ["Admin", "Manager", "Pharmacist", "Cashier", "Delivery"] as const;

interface Member {
  id: number;
  name: string;
  email: string;
  roles: string[];
  branch: { id: number; name: string } | null;
  is_active: boolean;
  must_change_password: boolean;
  last_login_at: string | null;
}

interface BranchOption {
  id: number;
  name: string;
  is_active: boolean;
}

function MemberDialog({ member, open, branches, onClose, onSaved }: { member: Member | null; open: boolean; branches: BranchOption[]; onClose: () => void; onSaved: () => void }) {
  const [form, setForm] = useState({ name: "", email: "", password: "", roles: ["Cashier"] as string[], branch_id: "", is_active: true });
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (!open) return;
    const t = setTimeout(() => {
      setError(null);
      setForm({ name: member?.name ?? "", email: member?.email ?? "", password: "", roles: member?.roles ?? ["Cashier"], branch_id: member?.branch ? String(member.branch.id) : "", is_active: member?.is_active ?? true });
    }, 0);
    return () => clearTimeout(t);
  }, [open, member]);

  const save = async () => {
    setSaving(true);
    setError(null);
    try {
      const body = { name: form.name, email: form.email, roles: form.roles, branch_id: form.branch_id ? Number(form.branch_id) : null, ...(member ? { is_active: form.is_active } : { password: form.password }) };
      if (member) await api.put(`/api/staff/${member.id}`, body);
      else await api.post("/api/staff", body);
      toast.success("Saved");
      onSaved();
    } catch (e) {
      setError(describeError(e).message);
    } finally {
      setSaving(false);
    }
  };

  const toggleRole = (r: string) => setForm((f) => ({ ...f, roles: f.roles.includes(r) ? f.roles.filter((x) => x !== r) : [...f.roles, r] }));

  return (
    <Dialog open={open} onOpenChange={(o) => !o && !saving && onClose()}>
      <DialogContent className="max-w-md">
        <DialogHeader>
          <DialogTitle>{member ? `Edit ${member.name}` : "New staff member"}</DialogTitle>
          <DialogDescription>{member ? "Change the role, branch or switch the account off." : "They must choose their own password at the first login."}</DialogDescription>
        </DialogHeader>
        <div className="space-y-3 text-sm">
          <label className="block">Name<input className={cn(selectClass, "mt-1 w-full")} value={form.name} onChange={(e) => setForm((f) => ({ ...f, name: e.target.value }))} maxLength={120} /></label>
          <label className="block">Email (their login)<input type="email" className={cn(selectClass, "mt-1 w-full")} value={form.email} onChange={(e) => setForm((f) => ({ ...f, email: e.target.value }))} /></label>
          {!member && <label className="block">Temporary password (10+ characters, letters and numbers)<input type="text" className={cn(selectClass, "mt-1 w-full")} value={form.password} onChange={(e) => setForm((f) => ({ ...f, password: e.target.value }))} autoComplete="off" /></label>}
          <fieldset>
            <legend className="mb-1">Role</legend>
            <div className="flex flex-wrap gap-3">{ROLES.map((r) => <label key={r} className="flex items-center gap-1.5"><input type="checkbox" checked={form.roles.includes(r)} onChange={() => toggleRole(r)} />{r}</label>)}</div>
          </fieldset>
          {branches.length > 1 && (
            <label className="block">Branch
              <select className={cn(selectClass, "mt-1 w-full")} value={form.branch_id} onChange={(e) => setForm((f) => ({ ...f, branch_id: e.target.value }))}>
                <option value="">Main branch</option>
                {branches.filter((b) => b.is_active).map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
              </select>
            </label>
          )}
          {member && <label className="flex items-center gap-2"><input type="checkbox" checked={form.is_active} onChange={(e) => setForm((f) => ({ ...f, is_active: e.target.checked }))} />Account is active (a switched-off account cannot log in)</label>}
          {error && <p role="alert" className="text-destructive">{error}</p>}
          <div className="flex justify-end"><Button disabled={saving || !form.name.trim() || !form.email.trim() || form.roles.length === 0 || (!member && form.password.length < 10)} onClick={save}>{saving && <Loader2 className="h-4 w-4 mr-2 animate-spin" />}Save</Button></div>
        </div>
      </DialogContent>
    </Dialog>
  );
}

export default function StaffMembersPage() {
  const { t } = useLang();
  const { user, hasRole } = useAuth();
  const allowed = hasRole("Admin", "Manager");
  const isAdmin = hasRole("Admin");
  const [role, setRole] = useState("");
  const [branches, setBranches] = useState<BranchOption[]>([]);
  const [editor, setEditor] = useState<{ open: boolean; member: Member | null }>({ open: false, member: null });
  const [temp, setTemp] = useState<{ name: string; password: string } | null>(null);
  const list = usePaginated<Member>("/api/staff", 10, { role });

  const loadBranches = useCallback(() => api.get<{ branches: BranchOption[] }>("/api/branches").then((r) => setBranches(r.branches)).catch(() => {}), []);
  useEffect(() => {
    const t = setTimeout(loadBranches, 0);
    return () => clearTimeout(t);
  }, [loadBranches]);

  if (!allowed) return <p className="text-muted-foreground">Only a Manager or Admin can see staff accounts.</p>;

  const reset = async (m: Member) => {
    if (!window.confirm(`Give ${m.name} a new temporary password? They will be signed out.`)) return;
    try {
      const r = await api.post<{ temporary_password: string }>(`/api/staff/${m.id}/reset-password`);
      setTemp({ name: m.name, password: r.temporary_password });
      list.reload();
    } catch (e) {
      toast.error(describeError(e).message);
    }
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold text-foreground">{t("Staff Members")}</h1>
          <p className="text-muted-foreground mt-1">People who can log in. Accounts are switched off, never deleted, because their sales and stock changes refer to them.</p>
        </div>
        {isAdmin && <Button onClick={() => setEditor({ open: true, member: null })}><Plus className="h-4 w-4 mr-2" />New staff member</Button>}
      </div>

      {temp && (
        <div className="rounded-lg border border-warning/40 bg-warning/10 p-4 text-sm space-y-1">
          <p>Temporary password for <b>{temp.name}</b> (shown once, write it down and give it to them):</p>
          <p className="font-mono text-base select-all">{temp.password}</p>
          <button className="text-xs underline" onClick={() => setTemp(null)}>Hide</button>
        </div>
      )}

      <div className="bg-card rounded-xl border border-border p-4 flex flex-col sm:flex-row gap-3">
        <SearchBox value={list.search} onChange={list.setSearch} placeholder="Search name or email..." />
        <select className={cn(selectClass, "sm:w-48")} value={role} onChange={(e) => { setRole(e.target.value); list.setPage(1); }} aria-label="Role">
          <option value="">All roles</option>
          {ROLES.map((r) => <option key={r} value={r}>{r}</option>)}
        </select>
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className={cn(thClass, "text-left")}>Name</th>
                <th className={cn(thClass, "text-left")}>Role</th>
                <th className={cn(thClass, "text-left hidden md:table-cell")}>Branch</th>
                <th className={cn(thClass, "text-left hidden lg:table-cell")}>Last login</th>
                <th className={cn(thClass, "text-right")} />
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              <TableState colSpan={5} loading={list.loading} error={list.error} empty={list.items.length === 0} emptyText="No staff found." onRetry={list.reload} />
              {!list.error && list.items.map((m) => (
                <tr key={m.id} className={cn(!m.is_active && "opacity-60")}>
                  <td className="px-5 py-3.5 text-sm"><span className="font-medium">{m.name}</span>{m.id === user.id && <span className="text-[11px] text-muted-foreground"> (you)</span>}{!m.is_active && <span className="ml-2 text-[11px] text-destructive">switched off</span>}{m.must_change_password && <span className="ml-2 text-[11px] text-warning">temporary password</span>}<p className="text-[11px] text-muted-foreground">{m.email}</p></td>
                  <td className="px-5 py-3.5 text-sm">{m.roles.join(", ")}</td>
                  <td className="px-5 py-3.5 text-sm hidden md:table-cell">{m.branch?.name ?? "Main branch"}</td>
                  <td className="px-5 py-3.5 text-sm hidden lg:table-cell">{m.last_login_at ? formatDhakaTime(m.last_login_at) : "Never"}</td>
                  <td className="px-5 py-3.5 text-sm text-right whitespace-nowrap">
                    {isAdmin && <><button className="text-xs underline mr-3" onClick={() => setEditor({ open: true, member: m })}>Edit</button><button className="text-xs underline" onClick={() => reset(m)}>Reset password</button></>}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <Pagination meta={list.meta} label="staff" onPage={list.setPage} />
      </div>
      <MemberDialog open={editor.open} member={editor.member} branches={branches} onClose={() => setEditor({ open: false, member: null })} onSaved={() => { setEditor({ open: false, member: null }); list.reload(); }} />
    </div>
  );
}

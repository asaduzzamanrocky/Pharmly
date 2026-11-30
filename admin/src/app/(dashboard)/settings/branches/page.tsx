"use client";

import { useCallback, useEffect, useState } from "react";
import { Loader2, Plus } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { selectClass, thClass } from "@/components/ui/data-table-parts";
import { useAuth } from "@/components/providers/AuthProvider";
import { api } from "@/lib/api";
import { describeError } from "@/lib/useResource";
import { cn } from "@/lib/utils";
import { useLang } from "@/lib/i18n";

interface Branch {
  id: number;
  name: string;
  code: string;
  address: string | null;
  phone: string | null;
  is_main: boolean;
  is_active: boolean;
  is_online: boolean;
  staff: number;
  district_id?: number | null;
  district?: string | null;
}

function BranchDialog({ branch, open, onClose, onSaved }: { branch: Branch | null; open: boolean; onClose: () => void; onSaved: () => void }) {
  const [form, setForm] = useState({ name: "", code: "", address: "", phone: "", is_active: true, district_id: "" });
  const [districts, setDistricts] = useState<{ id: number; name: string }[]>([]);
  useEffect(() => {
    if (!open || !branch) return;
    api.get<{ data: { id: number; name: string }[] }>("/api/delivery/locations", { type: "district", per_page: 100 }).then((r) => setDistricts(r.data)).catch(() => {});
  }, [open, branch]);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (!open) return;
    const t = setTimeout(() => {
      setError(null);
      setForm({ name: branch?.name ?? "", code: branch?.code ?? "", address: branch?.address ?? "", phone: branch?.phone ?? "", is_active: branch?.is_active ?? true, district_id: branch?.district_id ? String(branch.district_id) : "" });
    }, 0);
    return () => clearTimeout(t);
  }, [open, branch]);

  const save = async () => {
    setSaving(true);
    setError(null);
    try {
      const body = { ...form, address: form.address || null, phone: form.phone || null, district_id: form.district_id ? Number(form.district_id) : null };
      if (branch) await api.put(`/api/branches/${branch.id}`, body);
      else await api.post("/api/branches", body);
      toast.success("Branch saved");
      onSaved();
    } catch (e) {
      setError(describeError(e).message);
    } finally {
      setSaving(false);
    }
  };

  const set = (k: keyof typeof form) => (e: React.ChangeEvent<HTMLInputElement>) => setForm((f) => ({ ...f, [k]: e.target.value }));

  return (
    <Dialog open={open} onOpenChange={(o) => !o && !saving && onClose()}>
      <DialogContent className="max-w-md">
        <DialogHeader>
          <DialogTitle>{branch ? `Edit ${branch.name}` : "New branch"}</DialogTitle>
          <DialogDescription>Each branch has its own stock, sales and cash register shifts.</DialogDescription>
        </DialogHeader>
        <div className="space-y-3 text-sm">
          <label className="block">Name<input className={cn(selectClass, "mt-1 w-full")} value={form.name} onChange={set("name")} maxLength={120} /></label>
          <label className="block">Short code (letters and digits, e.g. GUL)<input className={cn(selectClass, "mt-1 w-full uppercase")} value={form.code} onChange={set("code")} maxLength={10} /></label>
          <label className="block">Address<input className={cn(selectClass, "mt-1 w-full")} value={form.address} onChange={set("address")} maxLength={255} /></label>
          <label className="block">Phone<input className={cn(selectClass, "mt-1 w-full")} value={form.phone} onChange={set("phone")} maxLength={40} /></label>
          {branch && (
            <label className="block">Shop district (for delivery zones: your own district is &quot;inside city&quot;)
              <select className={cn(selectClass, "mt-1 w-full")} aria-label="Shop district" value={form.district_id} onChange={(e) => setForm((f) => ({ ...f, district_id: e.target.value }))}>
                <option value="">Not set</option>
                {districts.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
              </select>
            </label>
          )}
          {branch && !branch.is_main && (
            <label className="flex items-center gap-2"><input type="checkbox" checked={form.is_active} onChange={(e) => setForm((f) => ({ ...f, is_active: e.target.checked }))} />Branch is active</label>
          )}
          {error && <p role="alert" className="text-destructive">{error}</p>}
          <div className="flex justify-end"><Button disabled={saving || !form.name.trim() || !form.code.trim()} onClick={save}>{saving && <Loader2 className="h-4 w-4 mr-2 animate-spin" />}Save</Button></div>
        </div>
      </DialogContent>
    </Dialog>
  );
}

export default function BranchesPage() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const [rows, setRows] = useState<Branch[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [editor, setEditor] = useState<{ open: boolean; branch: Branch | null }>({ open: false, branch: null });

  const load = useCallback(() => {
    api.get<{ branches: Branch[] }>("/api/branches").then((r) => setRows(r.branches)).catch((e) => setError(describeError(e).message));
  }, []);
  useEffect(() => {
    const t = setTimeout(load, 0);
    return () => clearTimeout(t);
  }, [load]);

  if (!hasRole("Admin")) return <p className="text-muted-foreground">Only an Admin can manage branches.</p>;

  const makeOnline = async (b: Branch) => {
    try {
      await api.post(`/api/branches/${b.id}/online`);
      toast.success(`The online store now sells ${b.name}'s stock`);
      load();
    } catch (e) {
      toast.error(describeError(e).message);
    }
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold text-foreground">{t("Branches")}</h1>
          <p className="text-muted-foreground mt-1">Assign staff to a branch under Staff Members. Stock moves between branches with a transfer that the sending branch&apos;s manager approves.</p>
        </div>
        <Button onClick={() => setEditor({ open: true, branch: null })}><Plus className="h-4 w-4 mr-2" />New branch</Button>
      </div>
      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <table className="w-full">
          <thead><tr className="border-b border-border"><th className={cn(thClass, "text-left")}>Branch</th><th className={cn(thClass, "text-left hidden md:table-cell")}>Staff</th><th className={cn(thClass, "text-left")}>Online store</th><th className={cn(thClass, "text-right")} /></tr></thead>
          <tbody className="divide-y divide-border">
            {error && <tr><td colSpan={4} className="px-5 py-6 text-destructive">{error}</td></tr>}
            {!error && rows === null && <tr><td colSpan={4} className="px-5 py-6 text-muted-foreground">Loading...</td></tr>}
            {rows?.map((b) => (
              <tr key={b.id} className={cn(!b.is_active && "opacity-60")}>
                <td className="px-5 py-3.5 text-sm"><span className="font-medium">{b.name}</span> <span className="font-mono text-xs text-muted-foreground">{b.code}</span>{b.is_main && <span className="ml-2 text-[11px] text-muted-foreground">(main)</span>}{!b.is_active && <span className="ml-2 text-[11px] text-destructive">switched off</span>}<p className="text-[11px] text-muted-foreground">{[b.address, b.phone].filter(Boolean).join(" · ")}</p></td>
                <td className="px-5 py-3.5 text-sm hidden md:table-cell">{b.staff}</td>
                <td className="px-5 py-3.5 text-sm">{b.is_online ? <span className="text-success font-medium">Sells from here</span> : b.is_active ? <button className="text-xs underline" onClick={() => makeOnline(b)}>Use for online store</button> : "-"}</td>
                <td className="px-5 py-3.5 text-sm text-right"><button className="text-xs underline" onClick={() => setEditor({ open: true, branch: b })}>Edit</button></td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <BranchDialog open={editor.open} branch={editor.branch} onClose={() => setEditor({ open: false, branch: null })} onSaved={() => { setEditor({ open: false, branch: null }); load(); }} />
    </div>
  );
}

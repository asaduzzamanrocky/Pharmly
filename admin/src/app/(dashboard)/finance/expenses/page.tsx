"use client";

import { useCallback, useEffect, useState } from "react";
import { Loader2, Pencil, Plus, Settings2, Trash2 } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Pagination, SearchBox, TableState, selectClass, thClass } from "@/components/ui/data-table-parts";
import { useAuth } from "@/components/providers/AuthProvider";
import { api } from "@/lib/api";
import { today } from "@/lib/purchasing";
import { describeError, usePaginated } from "@/lib/useResource";
import { cn, formatCurrency } from "@/lib/utils";
import { useLang } from "@/lib/i18n";

interface Category {
  id: number;
  name: string;
  expenses_count: number;
}

interface ExpenseRow {
  id: number;
  expense_date: string;
  category: { id: number; name: string };
  amount: string;
  method: string;
  note: string | null;
  recorded_by: string | null;
}

const METHODS = [
  ["cash", "Cash"],
  ["bank", "Bank"],
  ["bkash", "bKash"],
  ["nagad", "Nagad"],
  ["card", "Card"],
] as const;

function EntryDialog({ open, existing, categories, onClose, onSaved }: { open: boolean; existing: ExpenseRow | null; categories: Category[]; onClose: () => void; onSaved: () => void }) {
  const [categoryId, setCategoryId] = useState("");
  const [amount, setAmount] = useState("");
  const [method, setMethod] = useState("cash");
  const [date, setDate] = useState(today());
  const [note, setNote] = useState("");
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (!open) return;
    const t = setTimeout(() => {
      setError(null);
      setCategoryId(existing ? String(existing.category.id) : "");
      setAmount(existing?.amount ?? "");
      setMethod(existing?.method ?? "cash");
      setDate(existing?.expense_date ?? today());
      setNote(existing?.note ?? "");
    }, 0);
    return () => clearTimeout(t);
  }, [open, existing]);

  const save = async () => {
    setSaving(true);
    setError(null);
    const body = { expense_category_id: Number(categoryId), amount: Number(amount), method, expense_date: date, note: note || null };
    try {
      if (existing) await api.put(`/api/expenses/${existing.id}`, body);
      else await api.post("/api/expenses", body);
      toast.success("Expense saved");
      onSaved();
    } catch (e) {
      setError(describeError(e).message);
    } finally {
      setSaving(false);
    }
  };

  return (
    <Dialog open={open} onOpenChange={(o) => !o && !saving && onClose()}>
      <DialogContent className="max-w-md">
        <DialogHeader>
          <DialogTitle>{existing ? "Edit expense" : "New expense"}</DialogTitle>
          <DialogDescription>Money the shop spent on running costs.</DialogDescription>
        </DialogHeader>
        <div className="space-y-3 text-sm">
          <label className="block">Category
            <select className={cn(selectClass, "mt-1 w-full")} value={categoryId} onChange={(e) => setCategoryId(e.target.value)}>
              <option value="">Choose...</option>
              {categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
            </select>
          </label>
          <div className="grid grid-cols-2 gap-3">
            <label className="block">Amount (BDT)
              <input type="number" min={0} step="0.01" className={cn(selectClass, "mt-1 w-full")} value={amount} onChange={(e) => setAmount(e.target.value)} />
            </label>
            <label className="block">Paid by
              <select className={cn(selectClass, "mt-1 w-full")} value={method} onChange={(e) => setMethod(e.target.value)}>
                {METHODS.map(([k, l]) => <option key={k} value={k}>{l}</option>)}
              </select>
            </label>
          </div>
          <label className="block">Date
            <input type="date" className={cn(selectClass, "mt-1 w-full")} value={date} max={today()} onChange={(e) => setDate(e.target.value)} />
          </label>
          <label className="block">Note
            <input className={cn(selectClass, "mt-1 w-full")} value={note} onChange={(e) => setNote(e.target.value)} maxLength={255} placeholder="Optional" />
          </label>
          {error && <p role="alert" className="text-destructive">{error}</p>}
          <div className="flex justify-end">
            <Button disabled={saving || categoryId === "" || !(Number(amount) > 0)} onClick={save}>{saving && <Loader2 className="h-4 w-4 mr-2 animate-spin" />}Save</Button>
          </div>
        </div>
      </DialogContent>
    </Dialog>
  );
}

function CategoriesDialog({ open, categories, onClose, onChanged }: { open: boolean; categories: Category[]; onClose: () => void; onChanged: () => void }) {
  const [name, setName] = useState("");
  const [busy, setBusy] = useState(false);

  const run = async (fn: () => Promise<unknown>) => {
    setBusy(true);
    try {
      await fn();
      onChanged();
    } catch (e) {
      toast.error(describeError(e).message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="max-w-md">
        <DialogHeader>
          <DialogTitle>Expense categories</DialogTitle>
          <DialogDescription>Rename a category, or delete one that has no expenses.</DialogDescription>
        </DialogHeader>
        <div className="space-y-2 text-sm">
          {categories.map((c) => (
            <div key={c.id} className="flex items-center gap-2">
              <span className="flex-1">{c.name} <span className="text-[11px] text-muted-foreground">({c.expenses_count})</span></span>
              <button
                className="text-xs underline"
                onClick={() => {
                  const next = window.prompt("New name", c.name);
                  if (next && next.trim() && next.trim() !== c.name) run(() => api.put(`/api/expense-categories/${c.id}`, { name: next.trim() }));
                }}
              >
                Rename
              </button>
              <button className="text-destructive disabled:opacity-40" disabled={busy || c.expenses_count > 0} onClick={() => run(() => api.delete(`/api/expense-categories/${c.id}`))} aria-label={`Delete ${c.name}`}><Trash2 className="h-4 w-4" /></button>
            </div>
          ))}
          <div className="flex gap-2 pt-2">
            <input className={cn(selectClass, "flex-1")} placeholder="New category" value={name} onChange={(e) => setName(e.target.value)} maxLength={100} />
            <Button disabled={busy || !name.trim()} onClick={() => run(async () => { await api.post("/api/expense-categories", { name: name.trim() }); setName(""); })}>Add</Button>
          </div>
        </div>
      </DialogContent>
    </Dialog>
  );
}

export default function ExpensesPage() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const allowed = hasRole("Admin", "Manager");
  const [categories, setCategories] = useState<Category[]>([]);
  const [categoryFilter, setCategoryFilter] = useState("");
  const [range, setRange] = useState(() => ({ from: today().slice(0, 8) + "01", to: today() }));
  const [editor, setEditor] = useState<{ open: boolean; existing: ExpenseRow | null }>({ open: false, existing: null });
  const [managing, setManaging] = useState(false);
  const list = usePaginated<ExpenseRow>("/api/expenses", 10, { category_id: categoryFilter, from: range.from, to: range.to });

  const loadCategories = useCallback(() => api.get<Category[]>("/api/expense-categories").then(setCategories).catch(() => {}), []);
  useEffect(() => {
    const t = setTimeout(loadCategories, 0);
    return () => clearTimeout(t);
  }, [loadCategories]);

  if (!allowed) return <p className="text-muted-foreground">Only a Manager or Admin can see expenses.</p>;

  const total = (list.meta?.summary as { total: string } | undefined)?.total ?? "0.00";

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold text-foreground">{t("Expenses")}</h1>
          <p className="text-muted-foreground mt-1">Rent, salaries, electricity and other running costs.</p>
        </div>
        <div className="flex gap-2">
          <Button variant="outline" onClick={() => setManaging(true)}><Settings2 className="h-4 w-4 mr-2" />{t("Categories")}</Button>
          <Button onClick={() => setEditor({ open: true, existing: null })}><Plus className="h-4 w-4 mr-2" />New expense</Button>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border p-4 space-y-3">
        <div className="flex flex-col lg:flex-row gap-3 lg:items-end">
          <SearchBox value={list.search} onChange={list.setSearch} placeholder="Search notes..." />
          <select className={cn(selectClass, "lg:w-56")} value={categoryFilter} onChange={(e) => { setCategoryFilter(e.target.value); list.setPage(1); }} aria-label="Category">
            <option value="">All categories</option>
            {categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
          </select>
          <label className="text-xs text-muted-foreground">From
            <input type="date" className={cn(selectClass, "block mt-1")} value={range.from} max={range.to} onChange={(e) => { setRange((r) => ({ ...r, from: e.target.value })); list.setPage(1); }} />
          </label>
          <label className="text-xs text-muted-foreground">To
            <input type="date" className={cn(selectClass, "block mt-1")} value={range.to} min={range.from} onChange={(e) => { setRange((r) => ({ ...r, to: e.target.value })); list.setPage(1); }} />
          </label>
        </div>
        <p className="text-sm">Total for this selection: <b>{formatCurrency(total)}</b></p>
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className={cn(thClass, "text-left")}>Date</th>
                <th className={cn(thClass, "text-left")}>Category</th>
                <th className={cn(thClass, "text-left hidden md:table-cell")}>Paid by</th>
                <th className={cn(thClass, "text-right")}>Amount</th>
                <th className={cn(thClass, "text-right")} />
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              <TableState colSpan={5} loading={list.loading} error={list.error} empty={list.items.length === 0} emptyText="No expenses in this period." onRetry={list.reload} />
              {!list.error && list.items.map((e) => (
                <tr key={e.id}>
                  <td className="px-5 py-3.5 text-sm">{e.expense_date}</td>
                  <td className="px-5 py-3.5 text-sm">{e.category.name}{e.note && <p className="text-[11px] text-muted-foreground">{e.note}</p>}</td>
                  <td className="px-5 py-3.5 text-sm hidden md:table-cell capitalize">{e.method}{e.recorded_by ? <span className="text-[11px] text-muted-foreground"> · {e.recorded_by}</span> : null}</td>
                  <td className="px-5 py-3.5 text-sm text-right font-medium">{formatCurrency(e.amount)}</td>
                  <td className="px-5 py-3.5 text-sm text-right whitespace-nowrap">
                    <button className="p-1.5 text-muted-foreground hover:text-foreground" aria-label="Edit" onClick={() => setEditor({ open: true, existing: e })}><Pencil className="h-4 w-4" /></button>
                    <button className="p-1.5 text-destructive" aria-label="Delete" onClick={async () => { if (window.confirm("Delete this expense?")) { try { await api.delete(`/api/expenses/${e.id}`); toast.success("Deleted"); list.reload(); } catch (err) { toast.error(describeError(err).message); } } }}><Trash2 className="h-4 w-4" /></button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <Pagination meta={list.meta} label="expenses" onPage={list.setPage} />
      </div>

      <EntryDialog open={editor.open} existing={editor.existing} categories={categories} onClose={() => setEditor({ open: false, existing: null })} onSaved={() => { setEditor({ open: false, existing: null }); list.reload(); }} />
      <CategoriesDialog open={managing} categories={categories} onClose={() => setManaging(false)} onChanged={loadCategories} />
    </div>
  );
}

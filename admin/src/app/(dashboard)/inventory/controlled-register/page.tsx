"use client";

import { useState } from "react";
import { Lock } from "lucide-react";
import { Pagination, SearchBox, TableState, thClass } from "@/components/ui/data-table-parts";
import { useAuth } from "@/components/providers/AuthProvider";
import { breakdown, medicineLabel, type StockMedicine } from "@/lib/stock";
import { usePaginated } from "@/lib/useResource";
import { cn, formatDhakaTime } from "@/lib/utils";

interface RegisterRow {
  id: number;
  dispensed_at: string;
  invoice_no: string | null;
  medicine: StockMedicine;
  batch_no: string;
  expiry_date: string;
  quantity: number;
  patient_name: string;
  patient_phone: string;
  doctor_name: string;
  doctor_registration_no: string;
  pharmacist: string | null;
}

/** First day of this month and today, as Asia/Dhaka calendar dates (YYYY-MM-DD). */
function defaultRange() {
  const today = new Date().toLocaleDateString("en-CA", { timeZone: "Asia/Dhaka" });
  return { from: today.slice(0, 8) + "01", to: today };
}

export default function ControlledRegisterPage() {
  const { hasRole } = useAuth();
  const allowed = hasRole("Admin", "Manager", "Pharmacist");

  const [range, setRange] = useState(defaultRange);
  const list = usePaginated<RegisterRow>("/api/controlled-register", 10, { from: range.from, to: range.to });

  if (!allowed) {
    return (
      <div className="space-y-2">
        <h1 className="text-2xl font-bold text-foreground">Controlled Drug Register</h1>
        <p className="text-muted-foreground">Only an Admin, Manager or Pharmacist can see the register.</p>
      </div>
    );
  }

  const setDate = (key: "from" | "to", value: string) => {
    setRange((r) => ({ ...r, [key]: value }));
    list.setPage(1);
  };

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold text-foreground">Controlled Drug Register</h1>
        <p className="text-muted-foreground mt-1 flex items-center gap-1.5">
          <Lock className="h-3.5 w-3.5" /> Read-only. An entry is added automatically for every batch of a controlled medicine sold, and can never be changed or deleted.
        </p>
      </div>

      <div className="bg-card rounded-xl border border-border p-4">
        <div className="flex flex-col lg:flex-row gap-3 lg:items-end">
          <SearchBox value={list.search} onChange={list.setSearch} placeholder="Search patient, phone, doctor, registration no, medicine or invoice..." />
          <div className="flex gap-3">
            <label className="text-xs text-muted-foreground">
              From
              <input
                type="date" value={range.from} max={range.to || undefined} onChange={(e) => setDate("from", e.target.value)}
                className="block mt-1 px-3 py-2 rounded-lg border border-border bg-background text-sm text-foreground"
              />
            </label>
            <label className="text-xs text-muted-foreground">
              To
              <input
                type="date" value={range.to} min={range.from || undefined} onChange={(e) => setDate("to", e.target.value)}
                className="block mt-1 px-3 py-2 rounded-lg border border-border bg-background text-sm text-foreground"
              />
            </label>
          </div>
        </div>
        <p className="text-[11px] text-muted-foreground mt-2">Dates are Dhaka calendar days. Excel / PDF export for DGDA comes in Phase 3.</p>
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className={cn(thClass, "text-left")}>Date &amp; time</th>
                <th className={cn(thClass, "text-left")}>Medicine</th>
                <th className={cn(thClass, "text-left hidden md:table-cell")}>Batch</th>
                <th className={cn(thClass, "text-left")}>Quantity</th>
                <th className={cn(thClass, "text-left")}>Patient</th>
                <th className={cn(thClass, "text-left hidden lg:table-cell")}>Doctor</th>
                <th className={cn(thClass, "text-left hidden lg:table-cell")}>Pharmacist</th>
              </tr>
            </thead>
            <tbody className={cn("divide-y divide-border", list.loading && list.items.length > 0 && "opacity-60")}>
              <TableState
                colSpan={7}
                loading={list.loading}
                error={list.error}
                empty={list.items.length === 0}
                emptyText={list.search ? "No entries match your search." : "No controlled medicine was sold in this period."}
                onRetry={list.reload}
              />
              {!list.error &&
                list.items.map((r) => (
                  <tr key={r.id} className="hover:bg-muted/30 transition-colors align-top">
                    <td className="px-5 py-3.5 text-sm">
                      {formatDhakaTime(r.dispensed_at)}
                      {r.invoice_no && <p className="text-[11px] text-muted-foreground font-mono">{r.invoice_no}</p>}
                    </td>
                    <td className="px-5 py-3.5 text-sm font-medium">{medicineLabel(r.medicine)}</td>
                    <td className="px-5 py-3.5 text-sm hidden md:table-cell">
                      <span className="font-mono">{r.batch_no}</span>
                      <p className="text-[11px] text-muted-foreground">exp {r.expiry_date}</p>
                    </td>
                    <td className="px-5 py-3.5 text-sm">
                      {breakdown(r.quantity, r.medicine)}
                      <p className="text-[11px] text-muted-foreground">{r.quantity} in total</p>
                    </td>
                    <td className="px-5 py-3.5 text-sm">
                      {r.patient_name}
                      <p className="text-[11px] text-muted-foreground">{r.patient_phone}</p>
                    </td>
                    <td className="px-5 py-3.5 text-sm hidden lg:table-cell">
                      {r.doctor_name}
                      <p className="text-[11px] text-muted-foreground">Reg. no {r.doctor_registration_no}</p>
                    </td>
                    <td className="px-5 py-3.5 text-sm hidden lg:table-cell">{r.pharmacist ?? "-"}</td>
                  </tr>
                ))}
            </tbody>
          </table>
        </div>
        <Pagination meta={list.meta} label="entries" onPage={list.setPage} />
      </div>
    </div>
  );
}

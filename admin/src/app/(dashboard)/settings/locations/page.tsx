"use client";

import { useState } from "react";
import { Download } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Pagination, SearchBox, TableState, selectClass, thClass } from "@/components/ui/data-table-parts";
import { useAuth } from "@/components/providers/AuthProvider";
import { api } from "@/lib/api";
import { describeError, usePaginated } from "@/lib/useResource";
import { cn } from "@/lib/utils";

interface Loc {
  id: number;
  type: "division" | "district" | "area";
  name: string;
  name_bn: string | null;
  is_active: boolean;
  parent: string | null;
}

/** Admin only: correct the spelling of a division, district or area (audited with the old and the new name). */
export default function LocationsPage() {
  const { hasRole } = useAuth();
  const isAdmin = hasRole("Admin");
  const [type, setType] = useState("district");
  const list = usePaginated<Loc>("/api/delivery/locations", 20, { type });
  const [editing, setEditing] = useState<number | null>(null);
  const [name, setName] = useState("");
  const [nameBn, setNameBn] = useState("");
  const [busy, setBusy] = useState(false);

  if (!isAdmin) return <p className="text-muted-foreground">Only an Admin can correct locations.</p>;

  const start = (l: Loc) => {
    setEditing(l.id);
    setName(l.name);
    setNameBn(l.name_bn ?? "");
  };

  const save = async (l: Loc, patch?: Record<string, unknown>) => {
    setBusy(true);
    try {
      await api.put(`/api/delivery/locations/${l.id}`, patch ?? { name: name.trim(), name_bn: nameBn.trim() || null });
      toast.success("Saved (the old and new names are in the audit log)");
      setEditing(null);
      await list.reload();
    } catch (e) {
      toast.error(describeError(e).message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Locations</h1>
          <p className="text-muted-foreground mt-1">
            Correct the spelling of a division, district or area. Orders already placed keep the names they were given. Every change is audit-logged with the old and the new name.
          </p>
        </div>
        <a href="/api/delivery/locations/export" className="inline-flex items-center gap-1 text-sm text-accent underline"><Download className="h-4 w-4" />Download the list (CSV) to review</a>
      </div>

      <div className="bg-card rounded-xl border border-border p-4 flex flex-col sm:flex-row gap-3">
        <SearchBox value={list.search} onChange={list.setSearch} placeholder="Search a place..." />
        <select className={selectClass} aria-label="Kind of place" value={type} onChange={(e) => { setType(e.target.value); list.setPage(1); }}>
          <option value="division">Divisions</option>
          <option value="district">Districts</option>
          <option value="area">Areas</option>
        </select>
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className={cn(thClass, "text-left")}>Name</th>
                <th className={cn(thClass, "text-left hidden sm:table-cell")}>Under</th>
                <th className={cn(thClass, "text-left")}>Bangla name</th>
                <th className={cn(thClass, "text-right")}></th>
              </tr>
            </thead>
            <tbody className={cn("divide-y divide-border", list.loading && list.items.length > 0 && "opacity-60")}>
              <TableState colSpan={4} loading={list.loading} error={list.error} empty={list.items.length === 0} emptyText="Nothing here. Areas are imported from Settings > Delivery." onRetry={list.reload} />
              {!list.error &&
                list.items.map((l) => (
                  <tr key={l.id} className={cn(!l.is_active && "opacity-60")} data-testid={`loc-${l.id}`}>
                    <td className="px-5 py-3 text-sm">
                      {editing === l.id ? <input className={cn(selectClass, "w-full")} aria-label="Name" value={name} onChange={(e) => setName(e.target.value)} /> : l.name}
                      {!l.is_active && <span className="ml-2 text-[11px] text-destructive">switched off</span>}
                    </td>
                    <td className="px-5 py-3 text-sm hidden sm:table-cell text-muted-foreground">{l.parent ?? "-"}</td>
                    <td className="px-5 py-3 text-sm">
                      {editing === l.id ? <input className={cn(selectClass, "w-full")} aria-label="Bangla name" value={nameBn} onChange={(e) => setNameBn(e.target.value)} /> : l.name_bn ?? ""}
                    </td>
                    <td className="px-5 py-3 text-right whitespace-nowrap">
                      {editing === l.id ? (
                        <>
                          <Button size="sm" disabled={busy || !name.trim()} onClick={() => save(l)}>Save</Button>{" "}
                          <Button size="sm" variant="outline" onClick={() => setEditing(null)}>Cancel</Button>
                        </>
                      ) : (
                        <>
                          <Button size="sm" variant="outline" onClick={() => start(l)}>Rename</Button>{" "}
                          <Button size="sm" variant="outline" disabled={busy} onClick={() => save(l, { is_active: !l.is_active })}>{l.is_active ? "Switch off" : "Switch on"}</Button>
                        </>
                      )}
                    </td>
                  </tr>
                ))}
            </tbody>
          </table>
        </div>
        <Pagination meta={list.meta} label="places" onPage={list.setPage} />
      </div>
    </div>
  );
}

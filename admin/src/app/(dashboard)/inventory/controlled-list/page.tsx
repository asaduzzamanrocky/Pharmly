"use client";

import { useRef, useState } from "react";
import { Trash2 } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Pagination, SearchBox, TableState, selectClass, thClass } from "@/components/ui/data-table-parts";
import ControlledListWarning from "@/components/inventory/ControlledListWarning";
import DirectoryStatusBanner from "@/components/inventory/DirectoryStatusBanner";
import { useAuth } from "@/components/providers/AuthProvider";
import { api } from "@/lib/api";
import { describeError, usePaginated } from "@/lib/useResource";
import { cn, formatDhakaTime } from "@/lib/utils";

interface Entry {
  id: number;
  name: string;
  drug_class: { id: number; name: string } | null;
  in_catalogue: boolean;
  source: string;
  is_official: boolean;
  added_by: string;
  created_at: string | null;
}

interface ImportResult {
  rows_read: number;
  new: number;
  already_on_list: number;
  will_be_marked_official: number;
  duplicates_in_file: number;
  unknown_drug_class: number;
  error_count: number;
  errors: { line: number; reason: string }[];
  examples: string[];
  official: boolean;
  source_label: string;
  applied: boolean;
}

export default function ControlledListPage() {
  const { hasRole } = useAuth();
  const isAdmin = hasRole("Admin");
  const list = usePaginated<Entry>("/api/controlled-generics", 15);
  const [name, setName] = useState("");
  const [source, setSource] = useState("");
  const [busy, setBusy] = useState(false);
  const [statusKey, setStatusKey] = useState(0);

  // CSV import
  const fileRef = useRef<HTMLInputElement>(null);
  const [file, setFile] = useState<File | null>(null);
  const [official, setOfficial] = useState(false);
  const [label, setLabel] = useState("");
  const [preview, setPreview] = useState<ImportResult | null>(null);
  const [applied, setApplied] = useState<ImportResult | null>(null);

  if (!isAdmin) return <p className="text-muted-foreground">Only an Admin manages the controlled list.</p>;

  const refresh = async () => {
    setStatusKey((k) => k + 1);
    await list.reload();
  };

  const add = async (e: React.FormEvent) => {
    e.preventDefault();
    setBusy(true);
    try {
      await api.post("/api/controlled-generics", { name, source: source || undefined });
      toast.success("Added to the controlled list");
      setName("");
      setSource("");
      await refresh();
    } catch (err) {
      toast.error(describeError(err).message);
    } finally {
      setBusy(false);
    }
  };

  const remove = async (e: Entry) => {
    if (!window.confirm(`Remove ${e.name} from the controlled list? Medicines already marked controlled stay controlled.`)) return;
    try {
      await api.delete(`/api/controlled-generics/${e.id}`);
      toast.success("Removed");
      await refresh();
    } catch (err) {
      toast.error(describeError(err).message);
    }
  };

  const runImport = async (previewOnly: boolean) => {
    if (!file) return;
    setBusy(true);
    try {
      const fd = new FormData();
      fd.append("file", file);
      fd.append("official", official ? "1" : "0");
      fd.append("preview", previewOnly ? "1" : "0");
      if (label.trim()) fd.append("source_label", label.trim());
      const r = await api.post<ImportResult>("/api/controlled-generics/import", fd);
      if (previewOnly) {
        setPreview(r);
        setApplied(null);
      } else {
        setApplied(r);
        setPreview(null);
        setFile(null);
        if (fileRef.current) fileRef.current.value = "";
        toast.success(`${r.new} generics added`);
        await refresh();
      }
    } catch (err) {
      toast.error(describeError(err).message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold text-foreground">Controlled List</h1>
        <p className="text-muted-foreground mt-1">
          Generic names of controlled (narcotic, psychotropic) medicines. A medicine is controlled when its own flag is on or its generic is on this list. Controlled medicines are never shown for sale or requested online, and never switched on by the bulk Sell online tool. Nothing is pre-filled: load the list from an official source.
        </p>
      </div>

      <ControlledListWarning key={statusKey} link={false} />

      <DirectoryStatusBanner key={`dir-${statusKey}`} />

      <div className="grid lg:grid-cols-2 gap-4">
        <form onSubmit={add} className="bg-card rounded-xl border border-border p-4 space-y-3">
          <h2 className="font-semibold">Add one generic</h2>
          <input className={cn(selectClass, "w-full")} placeholder="Generic name" aria-label="Generic name" required value={name} onChange={(e) => setName(e.target.value)} />
          <input className={cn(selectClass, "w-full")} placeholder="Source note (optional)" aria-label="Source note" value={source} onChange={(e) => setSource(e.target.value)} />
          <Button disabled={busy || !name.trim()}>Add to the list</Button>
          <p className="text-xs text-muted-foreground">Added by hand: this does not count as an official source.</p>
        </form>

        <div className="bg-card rounded-xl border border-border p-4 space-y-3">
          <h2 className="font-semibold">Import a CSV</h2>
          <p className="text-xs text-muted-foreground">One column named name (or generic), or a file with only names. Optional column drug_class. Always preview first.</p>
          <input
            ref={fileRef}
            type="file"
            accept=".csv,text/csv,text/plain"
            aria-label="CSV file"
            onChange={(e) => {
              setFile(e.target.files?.[0] ?? null);
              setPreview(null);
              setApplied(null);
            }}
            className="text-sm"
          />
          <label className="flex items-center gap-2 text-sm">
            <input type="checkbox" checked={official} onChange={(e) => { setOfficial(e.target.checked); setPreview(null); }} />
            This file is an official list (for example from the DGDA)
          </label>
          {official && (
            <input className={cn(selectClass, "w-full")} placeholder="Where it comes from, e.g. DGDA narcotics list 2024" aria-label="Source of the official list" value={label} onChange={(e) => { setLabel(e.target.value); setPreview(null); }} />
          )}
          <div className="flex gap-2">
            <Button variant="outline" disabled={busy || !file} onClick={() => runImport(true)}>
              Preview
            </Button>
            <Button disabled={busy || !preview || preview.new + preview.will_be_marked_official === 0} onClick={() => runImport(false)}>
              Apply import
            </Button>
          </div>
          {preview && (
            <div className="rounded-lg border border-border bg-muted/40 p-3 text-sm space-y-1" data-testid="import-preview">
              <p>
                {preview.rows_read} rows read: <b>{preview.new}</b> new, {preview.already_on_list} already on the list
                {preview.will_be_marked_official > 0 ? ` (${preview.will_be_marked_official} will be marked official)` : ""}, {preview.duplicates_in_file} duplicates in the file, {preview.error_count} bad rows.
              </p>
              {preview.unknown_drug_class > 0 && <p className="text-muted-foreground">{preview.unknown_drug_class} drug classes are not in the system and are ignored.</p>}
              {preview.examples.length > 0 && <p className="text-muted-foreground">New: {preview.examples.join(", ")}{preview.new > preview.examples.length ? ", ..." : ""}</p>}
              {preview.errors.map((er) => (
                <p key={er.line} className="text-destructive text-xs">Line {er.line}: {er.reason}</p>
              ))}
              <p className="text-xs text-muted-foreground">Nothing is saved until you press Apply import.</p>
            </div>
          )}
          {applied && (
            <p className="rounded-lg border border-success/30 bg-success/5 p-3 text-sm" data-testid="import-done">
              Imported: {applied.new} added{applied.will_be_marked_official > 0 ? `, ${applied.will_be_marked_official} marked official` : ""}. One audit entry was written.
            </p>
          )}
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="p-4 border-b border-border">
          <SearchBox value={list.search} onChange={list.setSearch} placeholder="Search the controlled list..." />
        </div>
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className={cn(thClass, "text-left")}>Generic</th>
                <th className={cn(thClass, "text-left")}>Source</th>
                <th className={cn(thClass, "text-left hidden md:table-cell")}>Added</th>
                <th className={cn(thClass, "text-right")}></th>
              </tr>
            </thead>
            <tbody className={cn("divide-y divide-border", list.loading && list.items.length > 0 && "opacity-60")}>
              <TableState colSpan={4} loading={list.loading} error={list.error} empty={list.items.length === 0} emptyText="The list is empty." onRetry={list.reload} />
              {!list.error &&
                list.items.map((e) => (
                  <tr key={e.id}>
                    <td className="px-5 py-3 text-sm">
                      <span className="font-medium">{e.name}</span>
                      <p className="text-[11px] text-muted-foreground">
                        {e.drug_class?.name ?? "no drug class"} {e.in_catalogue ? "· linked to the catalogue" : ""}
                      </p>
                    </td>
                    <td className="px-5 py-3 text-sm">
                      {e.source}
                      {e.is_official && <span className="ml-2 inline-flex px-2 py-0.5 rounded-full text-[11px] font-medium border bg-success/10 text-success border-success/20">official</span>}
                    </td>
                    <td className="px-5 py-3 text-sm hidden md:table-cell text-muted-foreground">
                      {e.added_by}
                      {e.created_at ? ` · ${formatDhakaTime(e.created_at)}` : ""}
                    </td>
                    <td className="px-5 py-3 text-right">
                      <Button size="sm" variant="outline" aria-label={`Remove ${e.name}`} onClick={() => remove(e)}>
                        <Trash2 className="h-3.5 w-3.5" />
                      </Button>
                    </td>
                  </tr>
                ))}
            </tbody>
          </table>
        </div>
        <Pagination meta={list.meta} label="generics" onPage={list.setPage} />
      </div>
    </div>
  );
}

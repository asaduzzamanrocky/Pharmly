"use client";

import Link from "next/link";
import { useCallback, useEffect, useState } from "react";
import { Download, TriangleAlert } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { selectClass } from "@/components/ui/data-table-parts";
import CsvImport from "@/components/settings/CsvImport";
import { useAuth } from "@/components/providers/AuthProvider";
import { api } from "@/lib/api";
import { describeError } from "@/lib/useResource";
import { cn } from "@/lib/utils";

interface Status {
  enabled: boolean;
  shop_district: { id: number; name: string } | null;
  partners: number;
  zones: number;
  areas: number;
  warnings: string[];
}
interface Partner {
  id: number;
  name: string;
  type: "own_riders" | "courier";
  courier_key: string | null;
  is_active: boolean;
  zones: number;
}
interface Rate {
  id: number;
  base_charge: string;
  extra_per_item: string;
  effective_from: string;
}
interface Zone {
  id: number;
  name: string;
  kind: "inside" | "outside";
  is_serviceable: boolean;
  cod_allowed: boolean;
  is_active: boolean;
  free_delivery_threshold: string | null;
  estimated_time: string | null;
  partner: { id: number; name: string; type: string; is_active: boolean } | null;
  locations: { id: number; name: string; type: string }[];
  current_rate: Rate | null;
  upcoming_rate: Rate | null;
  deliverable: boolean;
}
interface Loc {
  id: number;
  name: string;
  type: string;
  parent_id: number | null;
}

const COURIERS = ["pathao", "steadfast", "redx", "manual"];

function ZoneDialog({ zone, partners, shopDistrict, onClose, onSaved }: { zone: Zone | "new" | null; partners: Partner[]; shopDistrict: Status["shop_district"]; onClose: () => void; onSaved: () => void }) {
  const [form, setForm] = useState({ name: "", kind: "outside", partner_id: "", is_serviceable: true, cod_allowed: true, is_active: true, threshold: "", eta: "" });
  const [places, setPlaces] = useState<{ id: number; name: string }[]>([]);
  const [districts, setDistricts] = useState<Loc[]>([]);
  const [areas, setAreas] = useState<Loc[]>([]);
  const [pickDistrict, setPickDistrict] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    if (!zone) return;
    api.get<{ data: Loc[] }>("/api/delivery/locations", { type: "district", per_page: 100 }).then((r) => setDistricts(r.data)).catch(() => {});
    const t = setTimeout(() => {
      setError(null);
      setPickDistrict("");
      setAreas([]);
      if (zone === "new") {
        setForm({ name: "", kind: "outside", partner_id: "", is_serviceable: true, cod_allowed: true, is_active: true, threshold: "", eta: "" });
        setPlaces([]);
      } else {
        setForm({ name: zone.name, kind: zone.kind, partner_id: zone.partner ? String(zone.partner.id) : "", is_serviceable: zone.is_serviceable, cod_allowed: zone.cod_allowed, is_active: zone.is_active, threshold: zone.free_delivery_threshold ?? "", eta: zone.estimated_time ?? "" });
        setPlaces(zone.locations.map((l) => ({ id: l.id, name: l.name })));
      }
    }, 0);
    return () => clearTimeout(t);
  }, [zone]);

  useEffect(() => {
    if (!pickDistrict) return;
    api.get<{ data: Loc[] }>("/api/delivery/locations", { type: "area", parent_id: pickDistrict, per_page: 200 }).then((r) => setAreas(r.data)).catch(() => {});
  }, [pickDistrict]);

  const add = (id: number, name: string) => setPlaces((p) => (p.some((x) => x.id === id) ? p : [...p, { id, name }]));

  const save = async () => {
    setBusy(true);
    setError(null);
    try {
      const body = {
        name: form.name, kind: form.kind, is_serviceable: form.is_serviceable, cod_allowed: form.cod_allowed, is_active: form.is_active,
        delivery_partner_id: form.partner_id ? Number(form.partner_id) : null, free_delivery_threshold: form.threshold === "" ? null : form.threshold,
        estimated_time: form.eta || null, location_ids: places.map((p) => p.id),
      };
      if (zone === "new") await api.post("/api/delivery/zones", body);
      else if (zone) await api.put(`/api/delivery/zones/${zone.id}`, body);
      toast.success("Zone saved");
      onSaved();
    } catch (e) {
      setError(describeError(e).message);
    } finally {
      setBusy(false);
    }
  };

  const wantedType = form.kind === "inside" ? "own_riders" : "courier";
  const choices = partners.filter((p) => p.type === wantedType && p.is_active);

  return (
    <Dialog open={zone !== null} onOpenChange={(o) => !o && !busy && onClose()}>
      <DialogContent className="max-w-xl max-h-[90vh] overflow-y-auto">
        <DialogHeader>
          <DialogTitle>{zone === "new" ? "New delivery zone" : "Edit delivery zone"}</DialogTitle>
          <DialogDescription>
            Inside city = your own district{shopDistrict ? ` (${shopDistrict.name})` : ""}, delivered by your own riders. Outside city = another district, delivered by a courier partner. A place belongs to one zone only.
          </DialogDescription>
        </DialogHeader>
        <div className="space-y-3 text-sm">
          <input className={cn(selectClass, "w-full")} placeholder="Zone name" aria-label="Zone name" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} />
          <div className="grid sm:grid-cols-2 gap-2">
            <select className={selectClass} aria-label="Zone kind" value={form.kind} onChange={(e) => setForm({ ...form, kind: e.target.value, partner_id: "" })}>
              <option value="inside">Inside city (own riders)</option>
              <option value="outside">Outside city (courier)</option>
            </select>
            <select className={selectClass} aria-label="Delivery partner" value={form.partner_id} onChange={(e) => setForm({ ...form, partner_id: e.target.value })}>
              <option value="">No partner yet</option>
              {choices.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
            </select>
            <input className={selectClass} placeholder="Estimated time, e.g. 1-2 days" aria-label="Estimated time" value={form.eta} onChange={(e) => setForm({ ...form, eta: e.target.value })} />
            <input className={selectClass} placeholder="Free delivery from (BDT, optional)" aria-label="Free delivery threshold" type="number" min="0" value={form.threshold} onChange={(e) => setForm({ ...form, threshold: e.target.value })} />
          </div>
          <div className="flex flex-wrap gap-4">
            <label className="flex items-center gap-2"><input type="checkbox" checked={form.is_serviceable} onChange={(e) => setForm({ ...form, is_serviceable: e.target.checked })} />We deliver here</label>
            <label className="flex items-center gap-2"><input type="checkbox" checked={form.cod_allowed} onChange={(e) => setForm({ ...form, cod_allowed: e.target.checked })} />Cash on delivery allowed</label>
            <label className="flex items-center gap-2"><input type="checkbox" checked={form.is_active} onChange={(e) => setForm({ ...form, is_active: e.target.checked })} />Zone is active</label>
          </div>

          <div className="space-y-2">
            <p className="font-medium">Places in this zone</p>
            <div className="flex flex-wrap gap-1.5">
              {places.length === 0 && <span className="text-muted-foreground text-xs">None yet.</span>}
              {places.map((p) => (
                <span key={p.id} className="inline-flex items-center gap-1 rounded-full border border-border px-2 py-0.5 text-xs">
                  {p.name}
                  <button type="button" aria-label={`Remove ${p.name}`} onClick={() => setPlaces((x) => x.filter((y) => y.id !== p.id))}>×</button>
                </span>
              ))}
            </div>
            <div className="grid sm:grid-cols-2 gap-2">
              <select className={selectClass} aria-label="Add a district" value={pickDistrict} onChange={(e) => { setPickDistrict(e.target.value); setAreas([]); }}>
                <option value="">Choose a district...</option>
                {districts.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
              </select>
              <Button type="button" variant="outline" size="sm" disabled={!pickDistrict} onClick={() => add(Number(pickDistrict), districts.find((d) => String(d.id) === pickDistrict)?.name ?? "")}>
                Add the whole district
              </Button>
            </div>
            {pickDistrict && areas.length > 0 && (
              <select className={cn(selectClass, "w-full")} aria-label="Add an area" value="" onChange={(e) => { const a = areas.find((x) => String(x.id) === e.target.value); if (a) add(a.id, a.name); }}>
                <option value="">Or add one area of this district...</option>
                {areas.map((a) => <option key={a.id} value={a.id}>{a.name}</option>)}
              </select>
            )}
          </div>
          {error && <p role="alert" className="text-destructive">{error}</p>}
          <div className="flex justify-end gap-2">
            <Button variant="outline" onClick={onClose} disabled={busy}>Cancel</Button>
            <Button onClick={save} disabled={busy || !form.name.trim() || places.length === 0}>Save zone</Button>
          </div>
        </div>
      </DialogContent>
    </Dialog>
  );
}

function RateDialog({ zone, onClose, onSaved }: { zone: Zone | null; onClose: () => void; onSaved: () => void }) {
  const today = new Date().toLocaleDateString("en-CA", { timeZone: "Asia/Dhaka" });
  const [history, setHistory] = useState<Rate[]>([]);
  const [base, setBase] = useState("");
  const [extra, setExtra] = useState("0");
  const [from, setFrom] = useState(today);
  const [busy, setBusy] = useState(false);

  const load = useCallback(() => {
    if (zone) api.get<Rate[]>(`/api/delivery/zones/${zone.id}/rates`).then(setHistory).catch(() => {});
  }, [zone]);
  useEffect(() => {
    const t = setTimeout(() => {
      load();
      setBase(zone?.current_rate?.base_charge ?? "");
      setExtra(zone?.current_rate?.extra_per_item ?? "0");
      setFrom(today);
    }, 0);
    return () => clearTimeout(t);
  }, [zone, load, today]);

  const save = async () => {
    if (!zone) return;
    setBusy(true);
    try {
      const r = await api.post<{ changed: boolean }>(`/api/delivery/zones/${zone.id}/rates`, { base_charge: base, extra_per_item: extra || 0, effective_from: from });
      toast.success(r.changed ? "Rate saved (the old rates are kept)" : "Nothing changed");
      load();
      onSaved();
    } catch (e) {
      toast.error(describeError(e).message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <Dialog open={zone !== null} onOpenChange={(o) => !o && !busy && onClose()}>
      <DialogContent className="max-w-lg">
        <DialogHeader>
          <DialogTitle>Rates: {zone?.name}</DialogTitle>
          <DialogDescription>A new rate starts on the day you choose (today or later). Old rates are kept, and orders already placed keep the charge they were given.</DialogDescription>
        </DialogHeader>
        <div className="space-y-3 text-sm">
          <div className="grid sm:grid-cols-3 gap-2">
            <input className={selectClass} type="number" min="0" step="0.01" placeholder="Base charge" aria-label="Base charge" value={base} onChange={(e) => setBase(e.target.value)} />
            <input className={selectClass} type="number" min="0" step="0.01" placeholder="Per extra item" aria-label="Extra per item" value={extra} onChange={(e) => setExtra(e.target.value)} />
            <input className={selectClass} type="date" aria-label="Starts on" min={today} value={from} onChange={(e) => setFrom(e.target.value)} />
          </div>
          <Button disabled={busy || base === ""} onClick={save}>Save rate</Button>
          <table className="w-full text-xs">
            <thead><tr className="text-left text-muted-foreground"><th className="py-1">Starts</th><th>Base</th><th>Per extra item</th></tr></thead>
            <tbody className="divide-y divide-border">
              {history.map((r) => (
                <tr key={r.id}><td className="py-1">{r.effective_from}</td><td>&#2547;{r.base_charge}</td><td>&#2547;{r.extra_per_item}</td></tr>
              ))}
            </tbody>
          </table>
        </div>
      </DialogContent>
    </Dialog>
  );
}

export default function DeliverySettingsPage() {
  const { hasRole } = useAuth();
  const isAdmin = hasRole("Admin");
  const [status, setStatus] = useState<Status | null>(null);
  const [partners, setPartners] = useState<Partner[]>([]);
  const [zones, setZones] = useState<Zone[]>([]);
  const [zoneDialog, setZoneDialog] = useState<Zone | "new" | null>(null);
  const [rateZone, setRateZone] = useState<Zone | null>(null);
  const [pForm, setPForm] = useState({ name: "", type: "own_riders", courier_key: "pathao" });
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async () => {
    try {
      const [s, p, z] = await Promise.all([api.get<Status>("/api/delivery/status"), api.get<Partner[]>("/api/delivery/partners"), api.get<Zone[]>("/api/delivery/zones")]);
      setStatus(s);
      setPartners(p);
      setZones(z);
      setError(null);
    } catch (e) {
      setError(describeError(e).message);
    }
  }, []);
  useEffect(() => {
    if (!isAdmin) return;
    const t = setTimeout(load, 0);
    return () => clearTimeout(t);
  }, [isAdmin, load]);

  if (!isAdmin) return <p className="text-muted-foreground">Only an Admin manages delivery settings.</p>;

  const addPartner = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      await api.post("/api/delivery/partners", { name: pForm.name, type: pForm.type, courier_key: pForm.type === "courier" ? pForm.courier_key : null });
      toast.success("Partner added");
      setPForm({ ...pForm, name: "" });
      load();
    } catch (err) {
      toast.error(describeError(err).message);
    }
  };

  const togglePartner = async (p: Partner) => {
    try {
      await api.put(`/api/delivery/partners/${p.id}`, { name: p.name, type: p.type, courier_key: p.courier_key, is_active: !p.is_active });
      load();
    } catch (err) {
      toast.error(describeError(err).message);
    }
  };

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold text-foreground">Delivery</h1>
        <p className="text-muted-foreground mt-1">
          Zones, delivery partners and charges for online orders. Every change is audit-logged. Turn zones on in <Link href="/settings/business" className="underline text-accent">Settings &gt; Business</Link> (&quot;Use delivery zones&quot;); until then the flat delivery fee is used.
        </p>
      </div>
      {error && <p role="alert" className="text-destructive text-sm">{error}</p>}

      {status && (
        <div className="bg-card rounded-xl border border-border p-4 text-sm space-y-2" data-testid="delivery-status">
          <p>
            Zones are <b>{status.enabled ? "ON" : "OFF"}</b> &middot; shop district: <b>{status.shop_district?.name ?? "not set"}</b> &middot; {status.partners} partners &middot; {status.zones} zones &middot; {status.areas} areas imported
          </p>
          {status.warnings.map((w) => (
            <p key={w} className="flex items-start gap-2 text-warning"><TriangleAlert className="h-4 w-4 mt-0.5 shrink-0" />{w}</p>
          ))}
          {!status.shop_district && <p className="text-xs text-muted-foreground">Set it in <Link href="/settings/branches" className="underline text-accent">Settings &gt; Branches</Link> (edit the branch that serves the online store).</p>}
        </div>
      )}

      <section className="bg-card rounded-xl border border-border p-4 space-y-3">
        <h2 className="font-semibold">Delivery partners</h2>
        <form onSubmit={addPartner} className="flex flex-wrap gap-2 items-end text-sm">
          <input className={selectClass} placeholder="Partner name" aria-label="Partner name" required value={pForm.name} onChange={(e) => setPForm({ ...pForm, name: e.target.value })} />
          <select className={selectClass} aria-label="Partner type" value={pForm.type} onChange={(e) => setPForm({ ...pForm, type: e.target.value })}>
            <option value="own_riders">Own riders</option>
            <option value="courier">Courier company</option>
          </select>
          {pForm.type === "courier" && (
            <select className={selectClass} aria-label="Courier" value={pForm.courier_key} onChange={(e) => setPForm({ ...pForm, courier_key: e.target.value })}>
              {COURIERS.map((c) => <option key={c} value={c}>{c}</option>)}
            </select>
          )}
          <Button size="sm" disabled={!pForm.name.trim()}>Add partner</Button>
        </form>
        <ul className="divide-y divide-border text-sm">
          {partners.map((p) => (
            <li key={p.id} className={cn("py-2 flex items-center justify-between gap-2", !p.is_active && "opacity-60")}>
              <span>{p.name} <span className="text-xs text-muted-foreground">{p.type === "own_riders" ? "own riders" : `courier: ${p.courier_key} (sandbox until verified)`} · {p.zones} zones</span></span>
              <Button size="sm" variant="outline" onClick={() => togglePartner(p)}>{p.is_active ? "Switch off" : "Switch on"}</Button>
            </li>
          ))}
          {partners.length === 0 && <li className="py-2 text-muted-foreground">No partners yet.</li>}
        </ul>
      </section>

      <section className="bg-card rounded-xl border border-border p-4 space-y-3">
        <div className="flex items-center justify-between">
          <h2 className="font-semibold">Zones and rates</h2>
          <Button size="sm" onClick={() => setZoneDialog("new")}>New zone</Button>
        </div>
        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead><tr className="text-left text-muted-foreground text-xs"><th className="py-2">Zone</th><th>Places</th><th>Partner</th><th>Rate now</th><th>Time</th><th></th></tr></thead>
            <tbody className="divide-y divide-border">
              {zones.map((z) => (
                <tr key={z.id} data-testid={`zone-${z.id}`} className={cn(!z.is_active && "opacity-60")}>
                  <td className="py-2 pr-2">
                    <span className="font-medium">{z.name}</span>
                    <p className="text-[11px] text-muted-foreground">{z.kind === "inside" ? "inside city" : "outside city"}{!z.is_serviceable ? " · not served" : ""}{!z.cod_allowed ? " · no COD" : ""}{!z.deliverable && z.is_active && z.is_serviceable ? " · cannot deliver yet (partner or rate missing)" : ""}</p>
                  </td>
                  <td className="pr-2 text-xs">{z.locations.map((l) => l.name).join(", ")}</td>
                  <td className="pr-2">{z.partner?.name ?? <span className="text-destructive">none</span>}</td>
                  <td className="pr-2">
                    {z.current_rate ? <>&#2547;{z.current_rate.base_charge} <span className="text-[11px] text-muted-foreground">+ &#2547;{z.current_rate.extra_per_item}/extra item</span></> : <span className="text-destructive">none</span>}
                    {z.upcoming_rate && <p className="text-[11px] text-muted-foreground">from {z.upcoming_rate.effective_from}: &#2547;{z.upcoming_rate.base_charge}</p>}
                    {z.free_delivery_threshold && <p className="text-[11px] text-muted-foreground">free from &#2547;{z.free_delivery_threshold}</p>}
                  </td>
                  <td className="pr-2 text-xs">{z.estimated_time ?? "-"}</td>
                  <td className="text-right whitespace-nowrap">
                    <Button size="sm" variant="outline" onClick={() => setRateZone(z)}>Rates</Button>{" "}
                    <Button size="sm" variant="outline" onClick={() => setZoneDialog(z)}>Edit</Button>
                  </td>
                </tr>
              ))}
              {zones.length === 0 && <tr><td colSpan={6} className="py-3 text-muted-foreground">No zones yet.</td></tr>}
            </tbody>
          </table>
        </div>
      </section>

      <section className="bg-card rounded-xl border border-border p-4 grid lg:grid-cols-2 gap-6">
        <div className="space-y-3">
          <CsvImport
            url="/api/delivery/rates/import"
            title="Import rates (CSV)"
            help="Columns: zone, base_charge, extra_per_item (optional), effective_from (optional, today or later). The zone must exist. All-or-nothing: one bad row and nothing is changed. Old rates are kept."
            summaryOf={(r) => `${r.rows_read} rows: ${r.will_add} to add, ${r.will_replace} to replace, ${r.unchanged} unchanged, ${r.error_count} bad`}
            onDone={load}
          />
          <a href="/api/delivery/rates/export" className="inline-flex items-center gap-1 text-sm text-accent underline"><Download className="h-4 w-4" />Download the current rate table (CSV)</a>
        </div>
        <CsvImport
          url="/api/delivery/locations/import-areas"
          title="Import areas / upazilas (CSV)"
          help="Columns: district, area (optionally division, area_bn). The 8 divisions and 64 districts are already loaded; areas are added under an existing district. All-or-nothing."
          summaryOf={(r) => `${r.rows_read} rows: ${r.new} new, ${r.already_present} already there, ${r.duplicates_in_file} duplicates in the file, ${r.error_count} bad`}
          onDone={load}
        />
      </section>

      <ZoneDialog zone={zoneDialog} partners={partners} shopDistrict={status?.shop_district ?? null} onClose={() => setZoneDialog(null)} onSaved={() => { setZoneDialog(null); load(); }} />
      <RateDialog zone={rateZone} onClose={() => setRateZone(null)} onSaved={load} />
    </div>
  );
}

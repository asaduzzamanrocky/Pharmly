"use client";

import { useEffect, useMemo, useState } from "react";
import Link from "next/link";
import { Eye, Loader2, Save } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { FieldError } from "@/components/ui/data-table-parts";
import ReceiptOptionsControl, { useReceiptOptions } from "@/components/pos/ReceiptOptions";
import IntegrationStatus from "@/components/settings/IntegrationStatus";
import { useAuth } from "@/components/providers/AuthProvider";
import { buildReceiptHtml, type ReceiptSale } from "@/lib/receipt";
import { FALLBACK_SETTINGS, getBusinessSettings, saveBusinessSettings, type BusinessSettings, saveReorderLevel } from "@/lib/settings";
import { describeError } from "@/lib/useResource";
import { useLang } from "@/lib/i18n";

/** A made-up sale, only to show what a receipt will look like. */
const SAMPLE_SALE: ReceiptSale = {
  invoice_no: "INV-20261119-000123",
  created_at: new Date().toISOString(),
  subtotal: "145.00",
  tax_total: "6.25",
  discount: "5.00",
  total: "146.25",
  amount_paid: "200.00",
  change_given: "53.75",
  cashier: "Sample Cashier",
  customer: { name: "Karim Uddin", phone: "01712345678" },
  items: [
    { line_no: 1, sale_unit: "strip", unit_size: 10, base_qty: 20, unit_price: "1.20", tax_amount: "0.00", tax_rate: "0.00", line_total: "24.00", medicine: { name: "Napa", strength: "500 mg" } },
    { line_no: 2, sale_unit: "box", unit_size: 30, base_qty: 30, unit_price: "4.00", tax_amount: "6.00", tax_rate: "5.00", line_total: "120.00", medicine: { name: "Seclo", strength: "20 mg" } },
    { line_no: 3, sale_unit: "unit", unit_size: 1, base_qty: 1, unit_price: "1.00", tax_amount: "0.25", tax_rate: "25.00", line_total: "1.00", medicine: { name: "Sample item" } },
  ],
  payments: [
    { method: "bkash", amount: "100.00", reference: "TRX9A81K2" },
    { method: "cash", amount: "46.25", reference: null },
  ],
};

export default function BusinessSettingsPage() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const canEdit = hasRole("Admin");
  const canEditStock = hasRole("Admin", "Manager");   // only the default reorder level
  const [savingStock, setSavingStock] = useState(false);

  const [form, setForm] = useState<BusinessSettings>(FALLBACK_SETTINGS);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [previewing, setPreviewing] = useState(false);
  const [receiptOptions, setReceiptOptions] = useReceiptOptions();

  useEffect(() => {
    let current = true;
    const t = setTimeout(async () => {
      try {
        const s = await getBusinessSettings(true);
        if (current) setForm(s);
      } catch (e) {
        if (current) toast.error(describeError(e).message);
      } finally {
        if (current) setLoading(false);
      }
    }, 0);
    return () => {
      current = false;
      clearTimeout(t);
    };
  }, []);

  const set = <K extends keyof BusinessSettings>(key: K, value: string) => setForm((f) => ({ ...f, [key]: value }));

  const save = async (e: React.FormEvent) => {
    e.preventDefault();
    setSaving(true);
    setErrors({});
    try {
      setForm(await saveBusinessSettings(form));
      toast.success("Business settings saved");
    } catch (err) {
      const { message, fields } = describeError(err);
      setErrors(fields);
      toast.error(message);
    } finally {
      setSaving(false);
    }
  };

  const saveStock = async () => {
    setSavingStock(true);
    setErrors({});
    try {
      const saved = await saveReorderLevel(form.default_reorder_level);
      setForm((f) => ({ ...f, default_reorder_level: saved.default_reorder_level }));
      toast.success("Default reorder level saved");
    } catch (err) {
      const { message, fields } = describeError(err);
      setErrors(fields);
      toast.error(message);
    } finally {
      setSavingStock(false);
    }
  };

  const previewHtml = useMemo(
    () => (previewing ? buildReceiptHtml(SAMPLE_SALE, form, receiptOptions) : ""),
    [previewing, form, receiptOptions],
  );

  if (loading) return <div className="flex justify-center py-16"><Loader2 className="h-5 w-5 animate-spin text-muted-foreground" /></div>;

  const field = (key: keyof BusinessSettings, label: string, props: React.ComponentProps<typeof Input> = {}, hint?: string) => (
    <div>
      <Label htmlFor={key}>{label}</Label>
      <Input id={key} value={form[key]} onChange={(e) => set(key, e.target.value)} disabled={!canEdit} {...props} />
      {hint && <p className="text-[11px] text-muted-foreground mt-1">{hint}</p>}
      <FieldError message={errors[key]} />
    </div>
  );

  return (
    <form onSubmit={save} className="space-y-6 max-w-3xl">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Business Settings</h1>
          <p className="text-muted-foreground mt-1">VAT, receipts and the other business settings (the shop&apos;s own details are in Shop identity)</p>
        </div>
        <div className="flex gap-2">
          <Button type="button" variant="outline" onClick={() => setPreviewing(true)}>
            <Eye className="h-4 w-4 mr-2" /> Preview receipt
          </Button>
          {canEdit && (
            <Button type="submit" disabled={saving}>
              {saving ? <Loader2 className="h-4 w-4 mr-2 animate-spin" /> : <Save className="h-4 w-4 mr-2" />}
              Save Changes
            </Button>
          )}
        </div>
      </div>

      {!canEdit && <p className="text-sm text-muted-foreground rounded-lg bg-muted/40 p-3">Only an Admin can change these (a Manager can change the default reorder level), and every change is written to the audit log. You can still preview the receipt.</p>}

      <section className="bg-card rounded-xl border border-border p-5 space-y-2" data-testid="identity-moved">
        <h2 className="font-semibold text-foreground text-lg">Shop</h2>
        <p className="text-sm text-muted-foreground">
          Shop name, address, phone, BIN and DGDA licence number: <Link href="/settings/identity" className="underline text-accent font-medium">Moved to Shop identity</Link>. Receipts and invoices read them from there.
        </p>
        <p className="text-sm">
          <span className="text-muted-foreground">Now:</span> <b>{form.shop_name}</b>{form.licence_no ? <> &middot; licence {form.licence_no}</> : null}{form.bin ? <> &middot; BIN {form.bin}</> : null}
        </p>
      </section>

      <section className="bg-card rounded-xl border border-border p-5 space-y-4">
        <h2 className="font-semibold text-foreground text-lg">VAT</h2>
        <div className="grid sm:grid-cols-2 gap-4">
          {field("vat_rate", "Standard VAT rate (%)", { type: "number", step: "0.01", min: "0", max: "100", required: true }, "The default for a new medicine. Each medicine keeps its own rate, and a receipt shows the rate each item was sold at.")}
        </div>
      </section>

      <section className="bg-card rounded-xl border border-border p-5 space-y-4">
        <h2 className="font-semibold text-foreground text-lg">Selling and stock defaults</h2>
        <div className="grid sm:grid-cols-2 gap-4">
          {field("max_discount_percent", "Largest discount without a manager (%)", { type: "number", step: "0.01", min: "0", max: "100", required: true }, "A cashier or pharmacist cannot give a bill discount above this. A Manager or Admin can.")}
          <div>
            <Label htmlFor="default_reorder_level">Default reorder level</Label>
            <div className="flex gap-2">
              <Input id="default_reorder_level" type="number" min="0" step="1" value={form.default_reorder_level} onChange={(e) => set("default_reorder_level", e.target.value)} disabled={!canEditStock} />
              {canEditStock && (
                <Button type="button" variant="outline" disabled={savingStock} onClick={saveStock}>
                  {savingStock ? <Loader2 className="h-4 w-4 animate-spin" /> : "Save"}
                </Button>
              )}
            </div>
            <p className="text-[11px] text-muted-foreground mt-1">Filled in for every new medicine (units in the smallest pack). An Admin or a Manager can change this one; it has its own Save button.</p>
            <FieldError message={errors.default_reorder_level} />
          </div>
        </div>
      </section>

      <section className="bg-card rounded-xl border border-border p-5 space-y-4">
        <h2 className="font-semibold text-foreground text-lg">{t("Security")}</h2>
        <div className="grid sm:grid-cols-2 gap-4">
          {field("session_timeout_minutes", "Sign out after idle minutes", { type: "number", min: "5", max: "1440", step: "1", required: true }, "A browser left alone for this long is signed out (5 to 1440 minutes).")}
        </div>
      </section>

      <section className="bg-card rounded-xl border border-border p-5 space-y-4">
        <h2 className="font-semibold text-foreground text-lg">Cash drawer</h2>
        <label className="flex items-start gap-3 text-sm">
          <input
            type="checkbox"
            className="mt-1"
            disabled={!canEdit}
            checked={form.cash_paid_affects_shift === "1"}
            onChange={(e) => setForm((f) => ({ ...f, cash_paid_affects_shift: e.target.checked ? "1" : "0" }))}
          />
          <span>
            <b>Cash paid to suppliers and for expenses comes out of the drawer</b>
            <span className="block text-[11px] text-muted-foreground">
              Off (default): payments to suppliers and expenses never change what the shift expects in the drawer. On: a payment made in <b>cash</b> while the
              person has a shift open is taken off that shift&apos;s expected cash and shown on its own line when the shift is closed. Card, bKash, Nagad and bank
              payments never touch the drawer. Only payments made after you switch this on are counted.
            </span>
          </span>
        </label>
      </section>

      <section className="bg-card rounded-xl border border-border p-5 space-y-4">
        <h2 className="font-semibold text-foreground text-lg">Customer credit (baki khata)</h2>
        <label className="flex items-start gap-3 text-sm">
          <input
            type="checkbox"
            className="mt-1"
            disabled={!canEdit}
            checked={form.credit_limit_enabled === "1"}
            onChange={(e) => setForm((f) => ({ ...f, credit_limit_enabled: e.target.checked ? "1" : "0" }))}
          />
          <span>
            <b>Limit how much a customer may owe</b>
            <span className="block text-[11px] text-muted-foreground">
              Off (default): any amount can be sold on account. On: a sale on account is refused when what the customer already owes plus the new amount is more
              than their limit. A Manager or Admin can allow one sale over the limit by typing a reason, which is written to the audit log; a Cashier cannot.
            </span>
          </span>
        </label>
        <div className="grid sm:grid-cols-2 gap-4">
          {field("default_credit_limit", "Default credit limit (৳)", { type: "number", step: "0.01", min: "0" }, "Used for customers who have no limit of their own. 0 means no credit unless the customer has their own limit. An Admin sets a customer's own limit on the Customers page.")}
        </div>
      </section>

      <section className="bg-card rounded-xl border border-border p-5 space-y-4">
        <h2 className="font-semibold text-foreground text-lg">Privacy: how long personal text is kept</h2>
        <div className="grid sm:grid-cols-2 gap-4">
          {field("audit_retention_days", "Remove personal text after (days)", { type: "number", min: "90", max: "3650", step: "1", required: true }, "Every night, audit entries older than this lose personal free text: customer chat text, phone numbers, e-mail addresses and notes. The entries themselves are never deleted: who, what, when and the old and new values stay. Not less than 90 days. Sales, returns, payments, stock movements and the controlled drug register are never touched.")}
          {field("chat_retention_days", "Customer chat messages: blank the text after (days)", { type: "number", min: "30", max: "3650", step: "1", required: true }, "Messages older than this keep their row, time and direction, but the text and the phone number are blanked. A customer whose prescription order is still waiting for a pharmacist keeps their conversation. Not less than 30 days.")}
          {field("task_note_retention_days", "Closed AI tasks: blank notes after (days)", { type: "number", min: "30", max: "3650", step: "1", required: true }, "Counted from the day a task was approved, rejected or finished. Its notes, free text, phone numbers and e-mail addresses are blanked; the row, ids, order links, times and status stay. Open tasks and tasks of a prescription order that is not verified yet are never touched. Not less than 30 days.")}
          {field("request_retention_days", "Closed medicine requests: blank name, phone and note after (days)", { type: "number", min: "30", max: "3650", step: "1", required: true }, "Counted from the day a request was fulfilled or cancelled. The customer name, phone number, notes and IP address are blanked; the row, medicine, quantity, status and times stay. Open requests are never touched. Not less than 30 days.")}
        </div>
      </section>

      <section className="bg-card rounded-xl border border-border p-5 space-y-3">
        <h2 className="font-semibold text-foreground text-lg">VAT on prices</h2>
        {([
          ["prices_include_vat", "Prices include VAT", "On (default): the price you set for a medicine is what the customer pays, and the VAT inside it is shown on the receipt. Off: VAT is added on top of the price. Past sales keep the mode they were made with."],
          ["vat_confirmed", "The accountant has confirmed the VAT settings", "Tick only after the accountant confirmed the VAT mode above and the VAT on the delivery charge. The go-live check (pharmaflow:preflight) fails until this is ticked."],
          ["catalogue_verified", "The medicine catalogue is the verified list", "Tick only after the development test catalogue was wiped and a verified list was imported. The go-live check fails until this is ticked."],
          ["bangla_digits", "Bangla numerals in Bangla screens and receipts", "Off (default): numbers stay 0-9 as today. On: when the language is Bangla, numbers, prices and dates are shown with ০-৯. Amounts stored and sent are never changed."],
          ["tax_invoice_enabled", "Receipts are tax invoices", "Off (default): the receipt is titled \"Receipt\". Turn on only when the shop may issue NBR tax invoices (Mushak 6.3)."],
        ] as const).map(([key, label, help]) => (
          <label key={key} className="flex items-start gap-3 text-sm">
            <input
              type="checkbox"
              className="mt-1"
              disabled={!canEdit}
              checked={form[key] === "1"}
              onChange={(e) => setForm((f) => ({ ...f, [key]: e.target.checked ? "1" : "0" }))}
            />
            <span>
              <b>{label}</b>
              <span className="block text-[11px] text-muted-foreground">{help}</span>
            </span>
          </label>
        ))}
      </section>

      <section className="bg-card rounded-xl border border-border p-5 space-y-4">
        <h2 className="font-semibold text-foreground text-lg">Receipt</h2>
        <div className="space-y-1">
          {field("receipt_footer", "Footer message", { maxLength: 200 })}
        </div>
        <p className="text-[11px] text-muted-foreground">
          Paper width (58 / 80 mm) and language (English / Bangla) are chosen when you print, and remembered for this computer.
        </p>
      </section>

      <section className="bg-card rounded-xl border border-border p-5 space-y-4">
        <h2 className="font-semibold text-foreground text-lg">Online store</h2>
        <div className="grid sm:grid-cols-2 gap-4">
          {field("delivery_fee", "Home delivery fee (৳)", { type: "number", step: "0.01", min: "0" }, "Added to every online order that is delivered. Pickup is free.")}
        </div>
        <label className="flex items-start gap-3 text-sm">
          <input
            type="checkbox"
            className="mt-1"
            aria-label="Use delivery zones"
            disabled={!canEdit}
            checked={form.delivery_zones_enabled === "1"}
            onChange={(e) => setForm((f) => ({ ...f, delivery_zones_enabled: e.target.checked ? "1" : "0" }))}
          />
          <span>
            <span className="font-medium text-foreground">Use delivery zones</span>
            <span className="block text-muted-foreground">
              On: the customer picks division, district and area; the charge, time and cash-on-delivery rule come from the zone (Settings &gt; Delivery), and an order with no deliverable area must use store pickup. Off: the flat fee above is used. Admin only, audited.
            </span>
          </span>
        </label>
        <label className="flex items-start gap-3 text-sm">
          <input
            type="checkbox"
            className="mt-1"
            disabled={!canEdit}
            checked={form.online_rx_enabled === "1"}
            onChange={(e) => setForm((f) => ({ ...f, online_rx_enabled: e.target.checked ? "1" : "0" }))}
          />
          <span>
            <b>Allow prescription medicines to be ordered online</b>
            <span className="block text-[11px] text-muted-foreground">
              Keep this off until the DGDA rules for online prescription sales are confirmed. Controlled medicines are never sold online. A prescription order waits on hold until a pharmacist verifies the uploaded prescription.
            </span>
          </span>
        </label>
        <label className="flex items-start gap-3 text-sm">
          <input
            type="checkbox"
            className="mt-1"
            disabled={!canEdit}
            checked={form.rx_image_to_ai_enabled === "1"}
            onChange={(e) => setForm((f) => ({ ...f, rx_image_to_ai_enabled: e.target.checked ? "1" : "0" }))}
          />
          <span>
            <b>Let the AI read uploaded prescription images</b>
            <span className="block text-[11px] text-muted-foreground">
              Off by default. When on, an uploaded prescription image is sent to the AI provider to be read; a pharmacist still checks every prescription. Decide this under your privacy duties and the DGDA rules.
            </span>
          </span>
        </label>
      </section>

      <Dialog open={previewing} onOpenChange={setPreviewing}>
        <DialogContent className="max-w-md">
          <DialogHeader>
            <DialogTitle>Receipt preview</DialogTitle>
            <DialogDescription>A sample sale with your current (unsaved) details.</DialogDescription>
          </DialogHeader>
          <ReceiptOptionsControl options={receiptOptions} onChange={setReceiptOptions} />
          <iframe
            title="Receipt preview"
            srcDoc={previewHtml}
            sandbox=""
            className="w-full h-[480px] rounded-lg border border-border bg-white"
          />
        </DialogContent>
      </Dialog>

      {canEdit && <IntegrationStatus />}
    </form>
  );
}

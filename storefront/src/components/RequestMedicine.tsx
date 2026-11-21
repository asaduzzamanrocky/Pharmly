"use client";

import { usePathname, useRouter } from "next/navigation";
import { useCallback, useEffect, useState } from "react";
import { api, ApiError } from "@/lib/api";
import { useAuth } from "@/lib/auth";
import { useI18n, type Key } from "@/lib/i18n";

interface MyRequest {
  id: number;
  name: string;
  strength: string | null;
  quantity: number;
  status: "new" | "contacted" | "available" | "cancelled" | "fulfilled";
  requested_at: string;
}

/**
 * "Request this medicine". Needs a login with a verified phone. A request reserves nothing and takes no payment.
 * With `medicine` it asks for that catalogue medicine; without it, it is the free-text form.
 */
export default function RequestMedicine({ medicine }: { medicine?: { id: number; name: string } }) {
  const { t } = useI18n();
  const { customer, ready } = useAuth();
  const router = useRouter();
  const path = usePathname();
  const [open, setOpen] = useState(!medicine);
  const [form, setForm] = useState({ name: "", strength: "", dosage_form: "", quantity: "1", note: "" });
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [sent, setSent] = useState(false);
  const [mine, setMine] = useState<MyRequest[]>([]);

  const loadMine = useCallback(() => {
    if (medicine || !customer) return;
    api.get<MyRequest[]>("requests").then(setMine).catch(() => {});
  }, [customer, medicine]);
  useEffect(() => {
    const t0 = setTimeout(loadMine, 0);
    return () => clearTimeout(t0);
  }, [loadMine]);

  const set = (k: keyof typeof form) => (e: React.ChangeEvent<HTMLInputElement | HTMLTextAreaElement>) => setForm((f) => ({ ...f, [k]: e.target.value }));

  const start = () => {
    if (!customer) return router.push(`/login?next=${encodeURIComponent(path)}`);
    if (!customer.phone_verified) return router.push(`/verify?next=${encodeURIComponent(path)}`);
    setOpen(true);
  };

  const submit = async (e: React.FormEvent) => {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      await api.post("requests", medicine
        ? { medicine_id: medicine.id, quantity: Number(form.quantity) || 1, note: form.note || null }
        : { name: form.name, strength: form.strength || null, dosage_form: form.dosage_form || null, quantity: Number(form.quantity) || 1, note: form.note || null });
      setSent(true);
      setForm({ name: "", strength: "", dosage_form: "", quantity: "1", note: "" });
      loadMine();
    } catch (err) {
      if (err instanceof ApiError && err.code === "phone_not_verified") router.push(`/verify?next=${encodeURIComponent(path)}`);
      else if (err instanceof ApiError && err.status === 429) setError(t("req.slow"));
      else setError(err instanceof ApiError ? (Object.values(err.errors)[0]?.[0] ?? err.message) : t("common.failed"));
    } finally {
      setBusy(false);
    }
  };

  const cancel = async (id: number) => {
    await api.post(`requests/${id}/cancel`).catch(() => {});
    loadMine();
  };

  if (!ready) return null;

  return (
    <div className="space-y-3" data-testid="request-medicine">
      {sent && <p className="bg-success/10 border border-success/30 p-3 text-sm flex gap-2 items-start" role="status" data-testid="request-sent"><span aria-hidden="true" className="font-bold text-success">✓</span><span>{t("req.sent")}</span></p>}

      {!open && !sent && (
        <button className="btn" onClick={start}>
          {t("req.button")}
        </button>
      )}

      {open && !sent && (
        <form onSubmit={submit} className="card p-4 space-y-3 max-w-lg">
          <p className="text-sm text-muted-foreground">{t("req.help")}</p>
          {!medicine && (
            <>
              <label className="block text-sm">
                {t("req.name")}
                <input className="field mt-1" required value={form.name} onChange={set("name")} />
              </label>
              <div className="grid grid-cols-2 gap-2">
                <label className="block text-sm">
                  {t("req.strength")}
                  <input className="field mt-1" value={form.strength} onChange={set("strength")} />
                </label>
                <label className="block text-sm">
                  {t("req.form")}
                  <input className="field mt-1" value={form.dosage_form} onChange={set("dosage_form")} />
                </label>
              </div>
            </>
          )}
          <label className="block text-sm">
            {t("p.qty")}
            <input className="field mt-1 w-24" type="number" min={1} max={1000} value={form.quantity} onChange={set("quantity")} />
          </label>
          <label className="block text-sm">
            {t("req.note")}
            <textarea className="field mt-1" rows={2} maxLength={500} value={form.note} onChange={set("note")} />
          </label>
          {error && <p className="text-sm text-destructive" role="alert">{error}</p>}
          <button className="btn" disabled={busy || (!medicine && !form.name.trim())}>
            {t("req.submit")}
          </button>
        </form>
      )}

      {!medicine && customer && mine.length > 0 && (
        <section className="space-y-2">
          <h2 className="font-bold">{t("req.mine")}</h2>
          <ul className="space-y-1 text-sm">
            {mine.map((r) => (
              <li key={r.id} className="card p-3 flex items-center justify-between gap-2">
                <span>
                  {r.name}
                  {r.strength ? ` ${r.strength}` : ""} × {r.quantity}
                </span>
                <span className="flex items-center gap-3">
                  <span className="text-xs font-medium">{t(`req.s.${r.status}` as Key)}</span>
                  {(r.status === "new" || r.status === "contacted" || r.status === "available") && (
                    <button className="text-xs underline" onClick={() => cancel(r.id)}>{t("cart.remove")}</button>
                  )}
                </span>
              </li>
            ))}
          </ul>
        </section>
      )}
    </div>
  );
}

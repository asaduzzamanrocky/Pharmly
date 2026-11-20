"use client";

import { useState } from "react";
import { api, ApiError } from "@/lib/api";
import { taka, useI18n, type Key } from "@/lib/i18n";

interface Tracked {
  order_no: string;
  status: "pending" | "on_hold" | "confirmed" | "packed" | "shipped" | "delivered" | "cancelled";
  placed_at: string;
  payment_method: string;
  payment_status: string;
  needs_prescription: boolean;
  items: { name: string; quantity: number; sale_unit: string; line_total: string }[];
  total: string;
  delivery_fee: string;
  delivery: { option: string; area: string | null; district: string | null; zone: string | null; estimated_time: string | null; courier: string | null; tracking_no: string | null; courier_status: string | null };
  invoice_url: string | null;
}

/** Find an order with the order number and the phone number it was placed with. No login. Nothing is shown unless both match. */
export default function TrackPage() {
  const { t, n } = useI18n();
  const [orderNo, setOrderNo] = useState("");
  const [phone, setPhone] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [order, setOrder] = useState<Tracked | null>(null);

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    setBusy(true);
    setError(null);
    setOrder(null);
    try {
      setOrder(await api.post<Tracked>("orders/track", { order_no: orderNo.trim(), phone: phone.trim() }));
    } catch (err) {
      if (err instanceof ApiError && err.status === 429) setError(t("track.tooMany"));
      else if (err instanceof ApiError && (err.status === 404 || err.status === 422)) setError(t("track.notFound"));
      else setError(t("common.wrong"));
    } finally {
      setBusy(false);
    }
  }

  const unit = (u: string) => t(`unit.${u}` as Key);

  return (
    <div className="max-w-2xl space-y-5" data-testid="track-page">
      <div>
        <h1 className="text-2xl font-bold">{t("track.title")}</h1>
        <p className="text-sm text-muted-foreground">{t("track.help")}</p>
      </div>

      <form onSubmit={submit} className="card p-4 grid gap-3 sm:grid-cols-[1fr_1fr_auto] items-end">
        <label className="text-sm space-y-1">
          <span>{t("track.orderNo")}</span>
          <input className="field" value={orderNo} onChange={(e) => setOrderNo(e.target.value)} placeholder="ON-20260101-000001" required autoComplete="off" data-testid="track-order-no" />
        </label>
        <label className="text-sm space-y-1">
          <span>{t("track.phone")}</span>
          <input className="field" value={phone} onChange={(e) => setPhone(e.target.value)} placeholder="01XXXXXXXXX" required inputMode="tel" autoComplete="tel" data-testid="track-phone" />
        </label>
        <button className="btn" disabled={busy} data-testid="track-submit">{busy ? t("common.loading") : t("track.find")}</button>
      </form>

      {error && <p role="alert" className="rounded-lg bg-destructive/5 border border-destructive/20 p-3 text-sm" data-testid="track-error">{error}</p>}

      {order && (
        <div className="card p-4 space-y-4" data-testid="track-result">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <p className="font-bold">{order.order_no}</p>
            <span className="rounded-full bg-muted px-3 py-1 text-sm font-semibold" data-testid="track-status">{t(`st.${order.status}` as Key)}</span>
          </div>
          {order.needs_prescription && <p className="text-sm rounded-lg bg-muted p-3">{t("track.needsRx")}</p>}

          <ul className="text-sm divide-y divide-border">
            {order.items.map((i, idx) => (
              <li key={idx} className="flex justify-between gap-3 py-1.5">
                <span>{i.name} × {n(i.quantity)} {unit(i.sale_unit)}</span>
                <span>{taka(i.line_total)}</span>
              </li>
            ))}
            <li className="flex justify-between gap-3 py-1.5 text-muted-foreground"><span>{t("track.deliveryFee")}</span><span>{taka(order.delivery_fee)}</span></li>
            <li className="flex justify-between gap-3 py-1.5 font-bold"><span>{t("co.total")}</span><span>{taka(order.total)}</span></li>
          </ul>

          <div className="text-sm space-y-1">
            <p className="font-semibold">{t("track.deliveryDetails")}</p>
            {order.delivery.option === "pickup" ? (
              <p>{t("co.pickup")}</p>
            ) : (
              <>
                <p>{[order.delivery.area, order.delivery.district].filter(Boolean).join(", ") || "-"}</p>
                {order.delivery.zone && <p>{order.delivery.zone}</p>}
                {order.delivery.estimated_time && <p>{t("track.eta")}: {order.delivery.estimated_time}</p>}
              </>
            )}
            {order.delivery.courier && (
              <p data-testid="track-courier">
                {t("track.courier")}: {order.delivery.courier}
                {order.delivery.tracking_no ? ` · ${order.delivery.tracking_no}` : ""}
                {order.delivery.courier_status ? ` · ${order.delivery.courier_status}` : ""}
              </p>
            )}
            <p className="text-muted-foreground">{t("track.payment")}: {t(`pay.${order.payment_method}` as Key)} · {order.payment_status}</p>
          </div>

          {order.invoice_url && (
            <a href={order.invoice_url} target="_blank" rel="noopener noreferrer" className="btn btn-outline inline-block" data-testid="track-invoice">{t("track.invoice")}</a>
          )}
          <p className="text-[11px] text-muted-foreground">{t("track.privacy")}</p>
        </div>
      )}
    </div>
  );
}

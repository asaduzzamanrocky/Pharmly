"use client";

import { useParams, useSearchParams } from "next/navigation";
import { Suspense, useCallback, useEffect, useState } from "react";
import RequireLogin from "@/components/RequireLogin";
import { api, ApiError, openInvoice } from "@/lib/api";
import { OrderSuccessArt } from "@/components/OrderSuccessArt";
import { taka, useI18n, type Key } from "@/lib/i18n";
import type { Order, PlacedOrder } from "@/lib/types";

const STEPS = ["placed", "confirmed", "packed", "shipped", "delivered"] as const;
const STEP_LABEL: Record<(typeof STEPS)[number], Key> = {
  placed: "st.pending",
  confirmed: "st.confirmed",
  packed: "st.packed",
  shipped: "st.shipped",
  delivered: "st.delivered",
};

function OrderPage() {
  const { t } = useI18n();
  const { orderNo } = useParams<{ orderNo: string }>();
  const params = useSearchParams();
  const [order, setOrder] = useState<Order | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [msg, setMsg] = useState<string | null>(params.get("payerr"));
  const [busy, setBusy] = useState(false);
  const [file, setFile] = useState<File | null>(null);

  const load = useCallback(
    () =>
      api
        .get<Order>(`orders/${orderNo}`)
        .then(setOrder)
        .catch((e) => setError(e instanceof ApiError ? e.message : t("common.loadFailed"))),
    [orderNo],
  );

  useEffect(() => {
    const t0 = setTimeout(load, 0);
    return () => clearTimeout(t0);
  }, [load]);

  const run = async (fn: () => Promise<void>) => {
    setBusy(true);
    setMsg(null);
    try {
      await fn();
      await load();
    } catch (e) {
      setMsg(e instanceof ApiError ? e.message : t("common.wrong"));
    } finally {
      setBusy(false);
    }
  };

  if (error) return <p className="text-destructive">{error}</p>;
  if (!order) return <p className="text-muted-foreground">{t("common.loading")}</p>;

  const pay = params.get("payment");
  const cancelled = order.status === "cancelled";

  return (
    <div className="space-y-4 max-w-3xl">
      <div>
        <h1 className="text-2xl font-bold">
          {t("ord.number")} <span className="font-mono">{order.order_no}</span>
        </h1>
        {params.get("placed") && (
          <div className="flex items-center gap-4" data-testid="order-placed">
            <OrderSuccessArt />
            <p className="text-success font-medium">{t("ord.thanks")}</p>
          </div>
        )}
        {pay === "success" && <p className="text-success font-medium">{t("ord.payOk")}</p>}
        {pay === "failed" && <p className="text-destructive font-medium">{t("ord.payFail")}</p>}
        {msg && <p role="alert" className="text-destructive">{msg}</p>}
      </div>

      <section className="card p-4">
        <p className="font-semibold mb-3">{t(`st.${order.status}` as Key)}</p>
        {cancelled ? (
          order.cancel_reason && <p className="text-sm text-muted-foreground">{order.cancel_reason}</p>
        ) : (
          <ol className="grid grid-cols-5 gap-1 text-center text-[11px]">
            {STEPS.map((s) => {
              const done = !!order.timeline[s];
              return (
                <li key={s} className={done ? "text-success font-semibold" : "text-muted-foreground"}>
                  <span className={`block h-1.5 rounded-full mb-1 ${done ? "bg-success" : "bg-border"}`} />
                  {t(STEP_LABEL[s])}
                </li>
              );
            })}
          </ol>
        )}
        {order.delivery && (
          <p className="text-sm mt-3">
            {t("ord.courier")}: <b>{order.delivery.courier}</b> · {t("ord.tracking")}: <b>{order.delivery.tracking_no ?? "-"}</b>
          </p>
        )}
      </section>

      {order.status === "on_hold" && <p className="bg-destructive/5 border border-destructive/20 p-3 text-sm">{t("ord.holdHelp")}</p>}

      {order.requires_prescription && !cancelled && (
        <section className="card p-4 space-y-2">
          <h2 className="font-bold">{t("co.rxTitle")}</h2>
          {order.prescriptions.map((p) => (
            <p key={p.id} className="text-sm">
              #{p.id} · {p.status === "rejected" ? `${t("ord.rejected")}: ${p.reject_reason ?? ""}` : p.status === "verified" ? "✓" : t("ord.uploaded")}
            </p>
          ))}
          {(order.needs_prescription_upload || order.prescriptions.every((p) => p.status === "rejected")) && order.status === "on_hold" && (
            <div className="space-y-2">
              <input type="file" accept="image/jpeg,image/png,application/pdf" onChange={(e) => setFile(e.target.files?.[0] ?? null)} aria-label={t("ord.upload")} />
              <button
                className="btn"
                disabled={busy || !file}
                onClick={() =>
                  run(async () => {
                    const fd = new FormData();
                    fd.append("file", file as File);
                    await api.post(`orders/${order.order_no}/prescriptions`, fd);
                    setFile(null);
                  })
                }
              >
                {t("ord.upload")}
              </button>
            </div>
          )}
        </section>
      )}

      <section className="card p-4 text-sm space-y-1">
        {order.items.map((i) => (
          <p key={i.id} className="flex justify-between gap-2">
            <span>{i.quantity} × {i.name} ({t(`unit.${i.sale_unit as "unit" | "strip" | "box"}` as Key)})</span>
            <span>{taka(order.prices_include_vat ? Number(i.line_total) + Number(i.tax_amount) : Number(i.line_total))}</span>
          </p>
        ))}
        <hr className="border-border my-2" />
        <p className="flex justify-between"><span>{t(order.prices_include_vat ? "co.vatIncl" : "co.vat")}</span><span>{taka(order.tax_total)}</span></p>
        <p className="flex justify-between"><span>{t("co.fee")}</span><span>{taka(order.delivery_fee)}</span></p>
        {order.delivery_zone && (
          <p className="text-xs text-muted-foreground">
            {t("co.zone")}: {order.delivery_zone.name}
            {order.delivery_zone.estimated_time ? ` · ${t("co.eta")}: ${order.delivery_zone.estimated_time}` : ""}
          </p>
        )}
        <p className="flex justify-between font-bold text-base"><span>{t("co.total")}</span><span>{taka(order.total)}</span></p>
        <p className="text-muted-foreground">
          {t(`pay.${order.payment.method}` as Key)} · {order.payment.status.replace("_", " ")}
        </p>
        {order.address && (
          <p className="text-muted-foreground">
            {order.address.recipient_name}, {order.address.address_line}, {order.address.area}, {order.address.city}
          </p>
        )}
      </section>

      <div className="flex flex-wrap gap-2">
        {order.can_pay && (
          <button
            className="btn"
            disabled={busy}
            onClick={() =>
              run(async () => {
                const res = await api.post<PlacedOrder>(`orders/${order.order_no}/pay`);
                if (res.payment.redirect_url) window.location.href = res.payment.redirect_url;
                else if (res.payment.error) setMsg(res.payment.error);
              })
            }
          >
            {t("ord.payNow")}
          </button>
        )}
        {!cancelled && (
          <button className="btn btn-outline" onClick={() => openInvoice(order.order_no).catch(() => setMsg(t("orders.invoiceUnavailable")))}>
            {t("ord.invoice")}
          </button>
        )}
        {order.can_cancel && (
          <button className="btn btn-outline" disabled={busy} onClick={() => run(async () => void (await api.post(`orders/${order.order_no}/cancel`)))}>
            {t("ord.cancel")}
          </button>
        )}
      </div>
    </div>
  );
}

export default function OrderDetailPage() {
  return (
    <RequireLogin>
      <Suspense>
        <OrderPage />
      </Suspense>
    </RequireLogin>
  );
}

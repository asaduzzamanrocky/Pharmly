"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { Loader2 } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Pagination, SearchBox, TableState, selectClass, thClass } from "@/components/ui/data-table-parts";
import { useAuth } from "@/components/providers/AuthProvider";
import { api } from "@/lib/api";
import { ORDER_STATUS, PAYMENT_LABEL, type OrderDetail, type OrderRow, type OrderStatus } from "@/lib/online";
import { describeError, usePaginated } from "@/lib/useResource";
import { cn, formatDhakaTime } from "@/lib/utils";
import { useLang } from "@/lib/i18n";

const TABS: { key: "" | OrderStatus; label: string }[] = [
  { key: "", label: "All" },
  { key: "on_hold", label: "On hold" },
  { key: "pending", label: "Pending" },
  { key: "confirmed", label: "Confirmed" },
  { key: "packed", label: "Packed" },
  { key: "shipped", label: "Shipped" },
  { key: "delivered", label: "Delivered" },
  { key: "cancelled", label: "Cancelled" },
];

function StatusBadge({ status }: { status: OrderStatus }) {
  const s = ORDER_STATUS[status];
  return <span className={cn("inline-flex px-2 py-0.5 rounded-full text-xs font-medium border", s.color)}>{s.label}</span>;
}

function OrderDialog({ id, onClose, onChanged }: { id: number | null; onClose: () => void; onChanged: () => void }) {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const canManage = hasRole("Admin", "Manager", "Pharmacist");
  const canDeliver = hasRole("Admin", "Manager", "Pharmacist", "Delivery");
  const canRefund = hasRole("Admin", "Manager");
  const [order, setOrder] = useState<OrderDetail | null>(null);
  const [busy, setBusy] = useState(false);
  const [courier, setCourier] = useState("manual");
  const [tracking, setTracking] = useState("");
  const [reason, setReason] = useState("");
  const [cancelling, setCancelling] = useState(false);
  const [refundMethod, setRefundMethod] = useState("bkash");
  const [refundRef, setRefundRef] = useState("");
  const [refundNote, setRefundNote] = useState("");

  useEffect(() => {
    const t = setTimeout(() => {
      setOrder(null);
      setCancelling(false);
      setReason("");
      setTracking("");
    }, 0);
    if (id === null) return () => clearTimeout(t);
    let current = true;
    api
      .get<OrderDetail>(`/api/online-orders/${id}`)
      .then((o) => current && setOrder(o))
      .catch((e) => toast.error(describeError(e).message));
    return () => {
      current = false;
      clearTimeout(t);
    };
  }, [id]);

  const act = async (action: string, body?: unknown) => {
    if (!order) return;
    setBusy(true);
    try {
      setOrder(await api.post<OrderDetail>(`/api/online-orders/${order.id}/${action}`, body));
      toast.success("Order updated");
      setCancelling(false);
      onChanged();
    } catch (e) {
      toast.error(describeError(e).message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <Dialog open={id !== null} onOpenChange={(open) => !open && !busy && onClose()}>
      <DialogContent className="max-w-2xl max-h-[90vh] overflow-y-auto">
        <DialogHeader>
          <DialogTitle>{order ? order.order_no : "Order"}</DialogTitle>
          <DialogDescription>{order ? `Placed ${formatDhakaTime(order.placed_at)}` : "Loading..."}</DialogDescription>
        </DialogHeader>
        {!order ? (
          <div className="py-10 flex justify-center">
            <Loader2 className="h-5 w-5 animate-spin text-muted-foreground" />
          </div>
        ) : (
          <div className="space-y-4 text-sm">
            <div className="flex flex-wrap items-center gap-2">
              <StatusBadge status={order.status} />
              <span className="text-muted-foreground">
                {PAYMENT_LABEL[order.payment.method] ?? order.payment.method} &middot; {order.payment.status.replace("_", " ")}
                {order.payment.reference ? ` (${order.payment.reference})` : ""}
              </span>
            </div>
            <div className="grid sm:grid-cols-2 gap-3">
              <div className="rounded-lg bg-muted/40 p-3">
                <p className="font-semibold">{order.customer.name}</p>
                <p className="text-muted-foreground">{order.customer.phone}</p>
              </div>
              <div className="rounded-lg bg-muted/40 p-3">
                {order.address ? (
                  <>
                    <p className="font-semibold">
                      {order.address.recipient_name} &middot; {order.address.recipient_phone}
                    </p>
                    <p className="text-muted-foreground">
                      {order.address.address_line}, {order.address.area}, {order.address.city}
                    </p>
                  </>
                ) : (
                  <p className="font-semibold">Pickup in the shop</p>
                )}
                {order.note && <p className="text-xs mt-1">Note: {order.note}</p>}
              </div>
            </div>

            <table className="w-full">
              <tbody className="divide-y divide-border">
                {order.items.map((i) => (
                  <tr key={i.id}>
                    <td className="py-2">
                      {i.name}
                      <p className="text-[11px] text-muted-foreground">
                        {i.quantity} {i.sale_unit} ({i.base_qty} in the smallest unit)
                      </p>
                    </td>
                    <td className="py-2 text-right">&#2547;{i.line_total}</td>
                  </tr>
                ))}
                <tr>
                  <td className="py-1.5 text-muted-foreground">VAT</td>
                  <td className="text-right">&#2547;{order.tax_total}</td>
                </tr>
                <tr>
                  <td className="py-1.5 text-muted-foreground">Delivery</td>
                  <td className="text-right">&#2547;{order.delivery_fee}</td>
                </tr>
                <tr className="font-semibold">
                  <td className="py-2">{t("Total")}</td>
                  <td className="text-right">&#2547;{order.total}</td>
                </tr>
              </tbody>
            </table>

            {order.cod_amount && Number(order.cod_amount) > 0 && (
              <p className="rounded-lg bg-warning/10 border border-warning/30 p-3 font-semibold">Collect cash on delivery: &#2547;{order.cod_amount}</p>
            )}

            {order.requires_prescription && (
              <div className="rounded-lg border border-destructive/30 bg-destructive/5 p-3">
                <p className="font-semibold">Prescription</p>
                {order.prescriptions.length === 0 ? (
                  <p className="text-muted-foreground">Nothing uploaded yet.</p>
                ) : (
                  order.prescriptions.map((p) => (
                    <p key={p.id}>
                      #{p.id} &middot; {p.status}
                      {p.reject_reason ? ` (${p.reject_reason})` : ""}
                    </p>
                  ))
                )}
                <Link href="/prescriptions/all" className="text-xs text-accent underline">
                  Open the prescriptions page to check and verify
                </Link>
              </div>
            )}

            {order.batches.length > 0 && (
              <p className="text-xs text-muted-foreground">
                Picked from: {order.batches.map((b) => `${b.item} batch ${b.batch_no} (${b.base_qty})`).join("; ")}
              </p>
            )}
            {order.delivery && (
              <p>
                Courier: <b>{order.delivery.courier}</b>, tracking <b>{order.delivery.tracking_no ?? "-"}</b> ({order.delivery.status})
              </p>
            )}
            {order.cancel_reason && <p className="text-destructive">Cancelled: {order.cancel_reason}</p>}

            {order.payment.status === "refund_due" && (
              <div className="rounded-lg border border-warning/30 bg-warning/5 p-3 space-y-2">
                <p className="font-semibold">Refund due: &#2547;{order.total} was paid online ({PAYMENT_LABEL[order.payment.method] ?? order.payment.method}).</p>
                {canRefund ? (
                  <>
                    <p className="text-xs text-muted-foreground">Pay the customer back outside this system, then record it here.</p>
                    <div className="grid sm:grid-cols-3 gap-2">
                      <select className={selectClass} value={refundMethod} onChange={(e) => setRefundMethod(e.target.value)} aria-label="Refund method">
                        <option value="bkash">bKash</option>
                        <option value="nagad">Nagad</option>
                        <option value="card">Card</option>
                        <option value="bank">Bank transfer</option>
                        <option value="cash">Cash</option>
                      </select>
                      <input className={selectClass} placeholder={refundMethod === "cash" ? "Reference (optional)" : "Transaction ID (required)"} value={refundRef} onChange={(e) => setRefundRef(e.target.value)} />
                      <input className={selectClass} placeholder="Note (optional)" value={refundNote} onChange={(e) => setRefundNote(e.target.value)} />
                    </div>
                    <Button
                      disabled={busy || (refundMethod !== "cash" && !refundRef.trim())}
                      onClick={() => act("refund", { method: refundMethod, reference: refundRef.trim() || undefined, note: refundNote.trim() || undefined })}
                    >
                      Mark refunded
                    </Button>
                  </>
                ) : (
                  <p className="text-xs text-muted-foreground">A Manager or Admin records the refund.</p>
                )}
              </div>
            )}
            {order.refund && (
              <p className="text-sm text-muted-foreground">
                Refunded &#2547;{order.refund.amount} by {order.refund.method}
                {order.refund.reference ? ` (${order.refund.reference})` : ""} &middot; {order.refund.by ?? "-"} &middot; {formatDhakaTime(order.refund.at)}
              </p>
            )}

            {order.status === "packed" && order.delivery_option === "delivery" && canManage && (
              <div className="grid sm:grid-cols-3 gap-2">
                <select className={selectClass} value={courier} onChange={(e) => setCourier(e.target.value)}>
                  <option value="manual">Manual / own rider</option>
                  <option value="steadfast">Steadfast (sandbox)</option>
                  <option value="pathao">Pathao (sandbox)</option>
                  <option value="redx">RedX (sandbox)</option>
                </select>
                {courier === "manual" && (
                  <input
                    className={cn(selectClass, "sm:col-span-2")}
                    placeholder="Tracking number (optional)"
                    value={tracking}
                    onChange={(e) => setTracking(e.target.value)}
                  />
                )}
              </div>
            )}

            {cancelling && (
              <input
                className={cn(selectClass, "w-full")}
                placeholder="Reason for cancelling (required)"
                value={reason}
                onChange={(e) => setReason(e.target.value)}
              />
            )}

            <div className="flex flex-wrap gap-2 justify-end">
              {order.restricted !== "delivery" && order.status !== "cancelled" && (
                <a href={`/api/online-orders/${order.id}/invoice`} target="_blank" rel="noreferrer" className="inline-flex items-center rounded-md border border-border px-3 py-2 text-sm hover:bg-muted">
                  Invoice (PDF)
                </a>
              )}
              {canManage && order.status === "pending" && (
                <Button disabled={busy} onClick={() => act("confirm")}>
                  Confirm &amp; reserve stock
                </Button>
              )}
              {canManage && order.status === "confirmed" && (
                <Button disabled={busy} onClick={() => act("pack")}>
                  Mark packed
                </Button>
              )}
              {canManage && order.status === "packed" && order.delivery_option === "delivery" && (
                <Button
                  disabled={busy}
                  onClick={() => act("ship", { courier, tracking_no: courier === "manual" ? tracking || undefined : undefined })}
                >
                  Hand to courier
                </Button>
              )}
              {canDeliver && (order.status === "shipped" || (order.status === "packed" && order.delivery_option === "pickup")) && (
                <Button disabled={busy} onClick={() => act("deliver")}>
                  {order.delivery_option === "pickup" ? "Collected by customer" : "Mark delivered"}
                </Button>
              )}
              {canManage &&
                ["pending", "on_hold", "confirmed", "packed"].includes(order.status) &&
                (cancelling ? (
                  <Button variant="destructive" disabled={busy || !reason.trim()} onClick={() => act("cancel", { reason: reason.trim() })}>
                    Cancel order
                  </Button>
                ) : (
                  <Button variant="outline" disabled={busy} onClick={() => setCancelling(true)}>
                    Cancel&hellip;
                  </Button>
                ))}
            </div>
          </div>
        )}
      </DialogContent>
    </Dialog>
  );
}

export default function OnlineOrdersPage() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const allowed = hasRole("Admin", "Manager", "Pharmacist", "Delivery");
  const [tab, setTab] = useState<"" | OrderStatus>("");
  const [openId, setOpenId] = useState<number | null>(null);
  const list = usePaginated<OrderRow>("/api/online-orders", 10, { status: tab });

  if (!allowed) {
    return <p className="text-muted-foreground">Only the pharmacy team and delivery staff can see online orders.</p>;
  }

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold text-foreground">{t("Online Orders")}</h1>
        <p className="text-muted-foreground mt-1">
          Orders from the online store. Confirming an order takes the stock from the earliest-expiring batches.
        </p>
      </div>

      <div className="bg-card rounded-xl border border-border p-4 space-y-3">
        <SearchBox value={list.search} onChange={list.setSearch} placeholder="Search order no, customer name or phone..." />
        <div className="flex flex-wrap gap-1.5">
          {TABS.map((t) => (
            <button
              key={t.key}
              onClick={() => {
                setTab(t.key);
                list.setPage(1);
              }}
              className={cn(
                "px-3 py-1.5 rounded-lg text-xs font-medium border",
                tab === t.key ? "bg-accent text-accent-foreground border-accent" : "border-border text-muted-foreground hover:bg-muted",
              )}
            >
              {t.label}
            </button>
          ))}
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className={cn(thClass, "text-left")}>Order</th>
                <th className={cn(thClass, "text-left")}>Customer</th>
                <th className={cn(thClass, "text-left hidden md:table-cell")}>{t("Payment")}</th>
                <th className={cn(thClass, "text-right")}>{t("Total")}</th>
                <th className={cn(thClass, "text-left")}>Status</th>
              </tr>
            </thead>
            <tbody className={cn("divide-y divide-border", list.loading && list.items.length > 0 && "opacity-60")}>
              <TableState
                colSpan={5}
                loading={list.loading}
                error={list.error}
                empty={list.items.length === 0}
                emptyText="No online orders here."
                onRetry={list.reload}
              />
              {!list.error &&
                list.items.map((o) => (
                  <tr key={o.id} className={cn("hover:bg-muted/30", o.restricted !== true && "cursor-pointer")} onClick={() => o.restricted !== true && setOpenId(o.id)}>
                    <td className="px-5 py-3.5 text-sm">
                      <span className="font-mono">{o.order_no}</span>
                      {o.restricted !== true && (
                        <p className="text-[11px] text-muted-foreground">
                          {formatDhakaTime(o.placed_at)} &middot; {o.delivery_option}
                        </p>
                      )}
                    </td>
                    {o.restricted === true ? (
                      <td colSpan={2} className="px-5 py-3.5 text-sm text-muted-foreground">
                        Prescription order: details are for a pharmacist or an Admin.
                      </td>
                    ) : (
                      <>
                        <td className="px-5 py-3.5 text-sm">
                          {o.customer.name}
                          <p className="text-[11px] text-muted-foreground">{o.customer.phone}</p>
                        </td>
                        <td className="px-5 py-3.5 text-sm hidden md:table-cell">
                          {PAYMENT_LABEL[o.payment_method] ?? o.payment_method}
                          <p className="text-[11px] text-muted-foreground">{o.payment_status.replace("_", " ")}</p>
                        </td>
                      </>
                    )}
                    <td className="px-5 py-3.5 text-sm text-right">&#2547;{o.total}</td>
                    <td className="px-5 py-3.5 text-sm">
                      <StatusBadge status={o.status} />
                    </td>
                  </tr>
                ))}
            </tbody>
          </table>
        </div>
        <Pagination meta={list.meta} label="orders" onPage={list.setPage} />
      </div>

      <OrderDialog id={openId} onClose={() => setOpenId(null)} onChanged={list.reload} />
    </div>
  );
}

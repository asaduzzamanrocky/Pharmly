"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { AlertTriangle, Ban, CalendarClock, Camera, ClipboardList, Globe, HandCoins, Package, ShoppingCart, Truck, Wallet } from "lucide-react";
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from "recharts";
import SetupWarning from "@/components/dashboard/SetupWarning";
import CatalogueReviewBanner, { type ReviewStatus } from "@/components/inventory/CatalogueReviewBanner";
import ControlledListWarning, { type ControlledStatus } from "@/components/inventory/ControlledListWarning";
import ExpiryAlertCard from "@/components/dashboard/ExpiryAlertCard";
import QuickActions from "@/components/dashboard/QuickActions";
import StatCard from "@/components/dashboard/StatCard";
import { useAuth } from "@/components/providers/AuthProvider";
import { api } from "@/lib/api";
import { useLang } from "@/lib/i18n";
import { breakdown } from "@/lib/stock";
import { describeError } from "@/lib/useResource";
import { cn, formatCurrency, formatDhakaTime } from "@/lib/utils";

interface Dashboard {
  sales: { today: { total: string; bills: number }; month: { total: string; bills: number }; yesterday_total: string; online_today: number } | null;
  chart: { date: string; total: string }[] | null;
  top_sellers: { name: string; qty: number; revenue: string; units_per_strip: number; strips_per_box: number }[] | null;
  dues: { customers_owe: string; suppliers_owed: string } | null;
  stock: { medicines: number; stocked: number; low: number; out: number; expiring_30: number; expired: number } | null;
  photo_coverage?: { stocked: number; stocked_with_photo: number; stocked_percent: number; catalogue_percent: number; pending: number } | null;
  orders: { pending: number; on_hold: number; to_pack: number; to_ship: number; on_the_way: number } | null;
  purchases: { open_orders: number } | null;
  requests: { new: number; available: number; top_missing: { medicine_id: number | null; name: string; requests: number; quantity: number }[] } | null;
  controlled_list: ControlledStatus | null;
  catalogue_review: ReviewStatus | null;
  setup_warnings: { missing: string[]; pages_to_review?: number; storefront_sample?: boolean } | null;
  recent_sales: { invoice_no: string; customer: string | null; total: string; at: string; status: string }[] | null;
}

/** The dashboard on real data. What shows depends on the signed-in user's role (the API decides). */
export default function DashboardView() {
  const { t } = useLang();
  const { user } = useAuth();
  const [data, setData] = useState<Dashboard | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    let current = true;
    const t = setTimeout(() => {
      api.get<Dashboard>("/api/dashboard").then((d) => current && setData(d)).catch((e) => current && setError(describeError(e).message));
    }, 0);
    return () => {
      current = false;
      clearTimeout(t);
    };
  }, []);

  const s = data?.sales;
  const stock = data?.stock;
  const orders = data?.orders;
  const yesterday = s ? Number(s.yesterday_total) : 0;
  const todayVsYesterday = s && yesterday > 0 ? Math.round(((Number(s.today.total) - yesterday) / yesterday) * 100) : undefined;

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold text-foreground">{t("Dashboard")}</h1>
        <p className="text-muted-foreground mt-1">Welcome back, {user.name}. Here&apos;s your pharmacy today.</p>
      </div>

      <QuickActions />

      {error && <p role="alert" className="text-destructive">{error}</p>}

      {data?.setup_warnings && <SetupWarning missing={data.setup_warnings.missing} pagesToReview={data.setup_warnings.pages_to_review ?? 0} storefrontSample={data.setup_warnings.storefront_sample ?? false} />}
      {data?.controlled_list && <ControlledListWarning status={data.controlled_list} />}
      {data?.catalogue_review && <CatalogueReviewBanner status={data.catalogue_review} />}

      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        {s && (
          <>
            <StatCard title="Today's sales" value={data ? formatCurrency(s.today.total) : "-"} icon={ShoppingCart} change={todayVsYesterday} changeLabel="vs yesterday" iconBg="bg-accent/15" iconColor="text-accent-foreground" />
            <StatCard title="This month" value={formatCurrency(s.month.total)} icon={Wallet} iconBg="bg-success/10" iconColor="text-success" hint={`${s.month.bills} bills · ${s.today.bills} today`} />
          </>
        )}
        {data?.dues && (
          <>
            <StatCard title="Customers owe" value={formatCurrency(data.dues.customers_owe)} icon={HandCoins} iconBg="bg-warning/10" iconColor="text-warning" hint="Baki khata" />
            <StatCard title="We owe suppliers" value={formatCurrency(data.dues.suppliers_owed)} icon={Truck} iconBg="bg-info/10" iconColor="text-info" hint="Delivered, not yet paid" />
          </>
        )}
        {stock && (
          <>
            <StatCard title="Low stock" value={stock.low} icon={AlertTriangle} iconBg="bg-warning/10" iconColor="text-warning" hint={`of ${stock.stocked} stocked medicines`} />
            <StatCard title="Out of stock" value={stock.out} icon={Ban} iconBg="bg-destructive/10" iconColor="text-destructive" hint="Stocked before, none left" />
            <StatCard title="Expiring in 30 days" value={stock.expiring_30} icon={CalendarClock} iconBg="bg-warning/10" iconColor="text-warning" hint={`${stock.expired} expired batches with stock`} />
            <StatCard title="Medicines" value={stock.medicines.toLocaleString("en-US")} icon={Package} iconBg="bg-primary/10" iconColor="text-primary" hint="Active in the catalogue" />
          </>
        )}
        {data?.photo_coverage && (
          <Link href={data.photo_coverage.pending > 0 ? "/inventory/images/review" : "/inventory/images/missing"} data-testid="photo-coverage">
            <StatCard title="Photo coverage" value={`${data.photo_coverage.stocked_percent}%`} icon={Camera} iconBg="bg-info/10" iconColor="text-info"
              hint={`${data.photo_coverage.stocked_with_photo} of ${data.photo_coverage.stocked} stocked · ${data.photo_coverage.catalogue_percent}% of the catalogue · ${data.photo_coverage.pending} waiting for review`} />
          </Link>
        )}
        {data?.purchases && <StatCard title="Open purchase orders" value={data.purchases.open_orders} icon={ClipboardList} iconBg="bg-info/10" iconColor="text-info" hint="Sent or partly received" />}
        {orders && (
          <StatCard title="Online orders to handle" value={orders.pending + orders.on_hold + orders.to_pack + orders.to_ship} icon={Globe} iconBg="bg-accent/15" iconColor="text-accent-foreground" hint={`${orders.pending} new · ${orders.on_hold} on hold · ${orders.to_pack} to pack · ${orders.to_ship} to ship`} />
        )}
      </div>

      {data?.chart && (
        <div className="bg-card rounded-xl border border-border p-4 sm:p-5">
          <h3 className="font-semibold text-foreground mb-4">Sales, last 14 days</h3>
          <div className="h-64">
            <ResponsiveContainer width="100%" height="100%">
              <BarChart data={data.chart.map((c) => ({ day: c.date.slice(5), total: Number(c.total) }))}>
                <CartesianGrid strokeDasharray="3 3" stroke="var(--border)" vertical={false} />
                <XAxis dataKey="day" tick={{ fontSize: 11, fill: "var(--muted-foreground)" }} />
                <YAxis tick={{ fontSize: 11, fill: "var(--muted-foreground)" }} width={55} />
                <Tooltip formatter={(v) => formatCurrency(Number(v))} labelFormatter={(l) => `Day ${l}`} contentStyle={{ background: "var(--card)", border: "1px solid var(--border)", borderRadius: 8 }} />
                <Bar dataKey="total" fill="var(--accent)" radius={[4, 4, 0, 0]} />
              </BarChart>
            </ResponsiveContainer>
          </div>
        </div>
      )}

      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {data?.recent_sales && (
          <div className={cn("bg-card rounded-xl border border-border p-4 sm:p-5", data.top_sellers ? "lg:col-span-2" : "lg:col-span-3")}>
            <div className="flex items-center justify-between mb-3">
              <h3 className="font-semibold text-foreground">Recent sales</h3>
              <Link href="/sales/all" className="text-xs text-accent underline">All sales</Link>
            </div>
            {data.recent_sales.length === 0 ? (
              <p className="text-sm text-muted-foreground">No sales yet.</p>
            ) : (
              <table className="w-full text-sm">
                <tbody className="divide-y divide-border">
                  {data.recent_sales.map((r) => (
                    <tr key={r.invoice_no}>
                      <td className="py-2"><span className="font-mono">{r.invoice_no}</span><p className="text-[11px] text-muted-foreground">{formatDhakaTime(r.at)}</p></td>
                      <td className="py-2">{r.customer ?? <span className="text-muted-foreground">Walk-in</span>}</td>
                      <td className="py-2 text-right font-medium">{formatCurrency(r.total)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            )}
          </div>
        )}
        {data?.top_sellers && (
          <div className="bg-card rounded-xl border border-border p-4 sm:p-5">
            <h3 className="font-semibold text-foreground mb-3">Top sellers (30 days)</h3>
            {data.top_sellers.length === 0 ? (
              <p className="text-sm text-muted-foreground">Nothing sold yet.</p>
            ) : (
              <ol className="space-y-2 text-sm">
                {data.top_sellers.map((t, i) => (
                  <li key={t.name} className="flex items-start justify-between gap-2">
                    <span><span className="text-muted-foreground mr-1.5">{i + 1}.</span>{t.name}<span className="block text-[11px] text-muted-foreground">{breakdown(t.qty, { units_per_strip: t.units_per_strip, strips_per_box: t.strips_per_box })}</span></span>
                    <span className="font-medium whitespace-nowrap">{formatCurrency(t.revenue)}</span>
                  </li>
                ))}
              </ol>
            )}
          </div>
        )}
      </div>

      {data?.requests && (data.requests.top_missing.length > 0 || data.requests.new > 0) && (
        <div className="bg-card rounded-xl border border-border p-4 sm:p-5" data-testid="requests-card">
          <div className="flex items-center justify-between mb-3">
            <h3 className="font-semibold text-foreground">Most requested missing medicines</h3>
            <Link href="/sales/requests" className="text-xs text-accent underline">
              {data.requests.new} new · {data.requests.available} available
            </Link>
          </div>
          <ol className="space-y-1.5 text-sm">
            {data.requests.top_missing.map((d, i) => (
              <li key={`${d.medicine_id}-${d.name}`} className="flex items-center justify-between gap-2">
                <span><span className="text-muted-foreground mr-1.5">{i + 1}.</span>{d.name}</span>
                <span className="text-muted-foreground">{d.requests} request{d.requests === 1 ? "" : "s"} · {d.quantity} units</span>
              </li>
            ))}
          </ol>
        </div>
      )}

      {stock && <ExpiryAlertCard />}
    </div>
  );
}

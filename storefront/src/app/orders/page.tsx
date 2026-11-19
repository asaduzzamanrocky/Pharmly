"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import RequireLogin from "@/components/RequireLogin";
import { api, ApiError } from "@/lib/api";
import { taka, useI18n, type Key } from "@/lib/i18n";
import type { Order, Page } from "@/lib/types";

function Orders() {
  const { t } = useI18n();
  const [page, setPage] = useState(1);
  const [data, setData] = useState<Page<Order> | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    let current = true;
    const t0 = setTimeout(() => {
      api
        .get<Page<Order>>("orders", { page })
        .then((d) => current && setData(d))
        .catch((e) => current && setError(e instanceof ApiError ? e.message : t("common.loadFailed")));
    }, 0);
    return () => {
      current = false;
      clearTimeout(t0);
    };
  }, [page]);

  return (
    <div className="space-y-4 max-w-3xl">
      <h1 className="text-2xl font-bold">{t("ord.title")}</h1>
      {error && <p className="text-destructive">{error}</p>}
      {!data && !error && <p className="text-muted-foreground">{t("common.loading")}</p>}
      {data && data.data.length === 0 && <p className="text-muted-foreground">{t("ord.none")}</p>}
      {data?.data.map((o) => (
        <Link key={o.id} href={`/orders/${o.order_no}`} className="card p-4 flex items-center justify-between gap-3 hover:shadow-md">
          <div>
            <p className="font-mono font-semibold">{o.order_no}</p>
            <p className="text-xs text-muted-foreground">{new Date(o.placed_at).toLocaleString("en-GB", { timeZone: "Asia/Dhaka" })}</p>
            <p className="text-sm">{t(`st.${o.status}` as Key)}</p>
          </div>
          <p className="font-bold">{taka(o.total)}</p>
        </Link>
      ))}
      {data && data.last_page > 1 && (
        <div className="flex items-center justify-center gap-3">
          <button className="btn btn-outline" disabled={page <= 1} onClick={() => setPage(page - 1)}>{t("list.prev")}</button>
          <span className="text-sm">{data.current_page} / {data.last_page}</span>
          <button className="btn btn-outline" disabled={page >= data.last_page} onClick={() => setPage(page + 1)}>{t("list.next")}</button>
        </div>
      )}
    </div>
  );
}

export default function OrdersPage() {
  return (
    <RequireLogin>
      <Orders />
    </RequireLogin>
  );
}

"use client";

import { useCallback, useEffect, useState } from "react";
import RequireLogin from "@/components/RequireLogin";
import Reminders from "@/components/Reminders";
import { api, ApiError } from "@/lib/api";
import Link from "next/link";
import { useAuth } from "@/lib/auth";
import { useI18n } from "@/lib/i18n";
import type { Address } from "@/lib/types";

interface History {
  linked: boolean;
  purchases: { invoice_no: string; date: string; total: string }[];
  dues: { balance: string; entries: { at: string; type: string; amount: string; invoice_no: string | null; balance: string }[] } | null;
}

const EMPTY = { label: "", recipient_name: "", recipient_phone: "", address_line: "", area: "", city: "" };

function Account() {
  const { t } = useI18n();
  const { customer } = useAuth();
  const [list, setList] = useState<Address[]>([]);
  const [form, setForm] = useState(EMPTY);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [history, setHistory] = useState<History | null>(null);

  const load = useCallback(() => api.get<Address[]>("addresses").then(setList).catch(() => {}), []);
  useEffect(() => {
    api.get<History>("me/history").then(setHistory).catch(() => {});
  }, [customer?.phone_verified]);

  useEffect(() => {
    const t0 = setTimeout(load, 0);
    return () => clearTimeout(t0);
  }, [load]);

  const add = async (e: React.FormEvent) => {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      await api.post("addresses", { ...form, label: form.label || null });
      setForm(EMPTY);
      await load();
    } catch (err) {
      setError(err instanceof ApiError ? err.message : t("common.failed"));
    } finally {
      setBusy(false);
    }
  };

  const set = (k: keyof typeof EMPTY) => (e: React.ChangeEvent<HTMLInputElement>) => setForm((f) => ({ ...f, [k]: e.target.value }));

  return (
    <div className="space-y-6 max-w-2xl">
      <div>
        <h1 className="text-2xl font-bold">{t("acct.title")}</h1>
        <p className="text-muted-foreground">{customer?.name} · {customer?.phone}</p>
        {customer?.phone_verified ? (
          <p className="text-sm text-success">{t("verify.badge")}</p>
        ) : (
          <p className="text-sm text-destructive">
            {t("verify.not")} · <Link href="/verify?next=%2Faccount" className="underline">{t("verify.now")}</Link>
          </p>
        )}
      </div>

      {history?.dues && Number(history.dues.balance) !== 0 && (
        <section className="card p-4 space-y-2">
          <h2 className="font-bold">{t("acct.dues")}</h2>
          <p className="text-lg font-bold">{Number(history.dues.balance) > 0 ? `৳${history.dues.balance}` : `৳${(-Number(history.dues.balance)).toFixed(2)} ${t("acct.credit")}`}</p>
          <p className="text-xs text-muted-foreground">{t("acct.duesHelp")}</p>
        </section>
      )}

      <section className="space-y-2">
        <h2 className="font-bold">{t("acct.history")}</h2>
        {!history?.linked ? (
          <p className="text-muted-foreground text-sm">{t("acct.historyUnlinked")}</p>
        ) : history.purchases.length === 0 ? (
          <p className="text-muted-foreground text-sm">{t("acct.historyNone")}</p>
        ) : (
          history.purchases.map((p) => (
            <p key={p.invoice_no} className="card p-3 text-sm flex justify-between">
              <span><span className="font-mono">{p.invoice_no}</span> · {new Date(p.date).toLocaleDateString("en-GB", { timeZone: "Asia/Dhaka" })}</span>
              <b>৳{p.total}</b>
            </p>
          ))
        )}
      </section>

      <Reminders />

      <section className="space-y-3">
        <h2 className="font-bold">{t("acct.addresses")}</h2>
        {list.length === 0 && <p className="text-muted-foreground">{t("acct.noAddresses")}</p>}
        {list.map((a) => (
          <div key={a.id} className="card p-3 flex items-start gap-3">
            <div className="flex-1 text-sm">
              <p className="font-semibold">
                {a.label || a.recipient_name} {a.is_default && <span className="text-xs text-success">({t("acct.default")})</span>}
              </p>
              <p>{a.recipient_name} · {a.recipient_phone}</p>
              <p className="text-muted-foreground">{a.address_line}, {a.area}, {a.city}</p>
            </div>
            <button
              className="text-sm text-destructive"
              onClick={async () => {
                await api.delete(`addresses/${a.id}`);
                load();
              }}
            >
              {t("acct.delete")}
            </button>
          </div>
        ))}
      </section>

      <form onSubmit={add} className="card p-4 grid sm:grid-cols-2 gap-3">
        <h2 className="font-bold sm:col-span-2">{t("acct.add")}</h2>
        <input className="field" placeholder={t("acct.label")} value={form.label} onChange={set("label")} maxLength={40} />
        <input className="field" placeholder={t("co.name")} value={form.recipient_name} onChange={set("recipient_name")} required />
        <input className="field" placeholder={t("co.phone")} value={form.recipient_phone} onChange={set("recipient_phone")} required inputMode="tel" />
        <input className="field" placeholder={t("co.line")} value={form.address_line} onChange={set("address_line")} required />
        <input className="field" placeholder={t("co.area")} value={form.area} onChange={set("area")} required />
        <input className="field" placeholder={t("co.city")} value={form.city} onChange={set("city")} required />
        {error && <p role="alert" className="text-sm text-destructive sm:col-span-2">{error}</p>}
        <button className="btn sm:col-span-2" disabled={busy}>{t("acct.save")}</button>
      </form>
    </div>
  );
}

export default function AccountPage() {
  return (
    <RequireLogin>
      <Account />
    </RequireLogin>
  );
}

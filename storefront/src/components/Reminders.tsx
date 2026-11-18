"use client";

import Link from "next/link";
import { useCallback, useEffect, useState } from "react";
import { api, ApiError } from "@/lib/api";
import { useI18n } from "@/lib/i18n";
import type { Page, Product } from "@/lib/types";

interface State {
  opt_in: boolean;
  can_opt_in: boolean;
  reminders: { id: number; medicine: { id: number; name: string }; interval_days: number; next_due_date: string }[];
}

/** Refill reminders: strictly opt-in, off until the customer switches them on, and easy to switch off. */
export default function Reminders() {
  const { t } = useI18n();
  const [state, setState] = useState<State | null>(null);
  const [term, setTerm] = useState("");
  const [found, setFound] = useState<Product[]>([]);
  const [days, setDays] = useState("30");
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(() => api.get<State>("reminders").then(setState).catch(() => {}), []);
  useEffect(() => {
    const t0 = setTimeout(load, 0);
    return () => clearTimeout(t0);
  }, [load]);

  useEffect(() => {
    const q = term.trim();
    if (q.length < 2) {
      const t0 = setTimeout(() => setFound([]), 0);
      return () => clearTimeout(t0);
    }
    let current = true;
    const t0 = setTimeout(() => {
      api.get<Page<Product>>("products", { search: q, per_page: 5 }).then((p) => current && setFound(p.data)).catch(() => current && setFound([]));
    }, 300);
    return () => {
      current = false;
      clearTimeout(t0);
    };
  }, [term]);

  const run = async (fn: () => Promise<unknown>) => {
    setError(null);
    try {
      await fn();
      await load();
    } catch (e) {
      setError(e instanceof ApiError ? e.message : "Something went wrong.");
    }
  };

  if (!state) return null;

  return (
    <section className="card p-4 space-y-3">
      <h2 className="font-bold">{t("rem.title")}</h2>
      {!state.can_opt_in ? (
        <p className="text-sm text-muted-foreground">
          {t("rem.verifyFirst")} <Link href="/verify?next=%2Faccount" className="underline">{t("verify.now")}</Link>
        </p>
      ) : (
        <label className="flex items-start gap-3 text-sm">
          <input type="checkbox" className="mt-1" checked={state.opt_in} onChange={(e) => run(() => api.put("reminders/consent", { opt_in: e.target.checked }))} />
          <span>{t("rem.consent")}</span>
        </label>
      )}

      {state.opt_in && (
        <>
          {state.reminders.length === 0 && <p className="text-sm text-muted-foreground">{t("rem.none")}</p>}
          {state.reminders.map((r) => (
            <div key={r.id} className="flex items-center justify-between gap-2 text-sm border-b border-border pb-2">
              <span>
                {r.medicine.name}
                <span className="block text-xs text-muted-foreground">{t("rem.every")} {r.interval_days} {t("rem.days")} · {t("rem.next")} {r.next_due_date}</span>
              </span>
              <button className="text-destructive" onClick={() => run(() => api.delete(`reminders/${r.id}`))}>{t("acct.delete")}</button>
            </div>
          ))}

          <div className="space-y-2">
            <input className="field" placeholder={t("rem.search")} value={term} onChange={(e) => setTerm(e.target.value)} aria-label={t("rem.search")} />
            {found.length > 0 && (
              <ul className="rounded-lg border border-border bg-card">
                {found.map((p) => (
                  <li key={p.id} className="flex items-center justify-between gap-2 px-3 py-2 text-sm">
                    <span>{p.name} {p.strength}</span>
                    <span className="flex items-center gap-2">
                      <select className="field !w-auto !py-1" value={days} onChange={(e) => setDays(e.target.value)} aria-label={t("rem.every")}>
                        {["14", "30", "45", "60", "90"].map((d) => <option key={d} value={d}>{d} {t("rem.days")}</option>)}
                      </select>
                      <button className="btn !py-1" onClick={() => run(async () => { await api.post("reminders", { medicine_id: p.id, interval_days: Number(days) }); setTerm(""); setFound([]); })}>{t("rem.add")}</button>
                    </span>
                  </li>
                ))}
              </ul>
            )}
            {error && <p role="alert" className="text-sm text-destructive">{error}</p>}
          </div>
        </>
      )}
      <p className="text-xs text-muted-foreground">{t("rem.note")}</p>
    </section>
  );
}

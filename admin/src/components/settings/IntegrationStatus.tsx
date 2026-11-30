"use client";

import { useEffect, useState } from "react";
import { api } from "@/lib/api";
import { useLang } from "@/lib/i18n";

interface Driver {
  key: string;
  name: string;
  configured: boolean;
  mode: string;
  verified: boolean;
}
interface Status {
  payments: Driver[];
  couriers: Driver[];
  webhooks: { key: string; name: string; enabled: boolean; url: string; check: string }[];
  no_webhook_docs: string[];
}

/** Admin: which payment and courier drivers exist, whether keys are filled in, and the honest label until each was run against its sandbox. */
export default function IntegrationStatus() {
  const { t } = useLang();
  const [s, setS] = useState<Status | null>(null);

  useEffect(() => {
    api.get<Status>("/api/settings/integrations").then(setS).catch(() => setS(null));
  }, []);

  if (!s) return null;
  const row = (d: Driver) => (
    <li key={d.key} className="flex flex-wrap items-center gap-2 py-1.5" data-testid={`driver-${d.key}`}>
      <span className="font-medium w-28">{d.name}</span>
      <span className="text-muted-foreground text-xs">{d.configured ? t("Keys filled in") : t("No keys")} · {t("sandbox only")}</span>
      {d.verified ? (
        <span className="rounded-full bg-success/15 text-success px-2 py-0.5 text-[11px] font-semibold">{t("Sandbox tested")}</span>
      ) : (
        <span className="rounded-full bg-warning/15 text-warning px-2 py-0.5 text-[11px] font-semibold">{t("Unverified until sandbox-tested")}</span>
      )}
    </li>
  );

  return (
    <section className="bg-card rounded-xl border border-border p-5 space-y-3 text-sm" data-testid="integration-status">
      <h2 className="font-semibold text-base">{t("Payment and courier drivers")}</h2>
      <p className="text-muted-foreground">{t("None has been run against a real sandbox yet. Keys are kept only in the server's .env file. Going live is a separate decision.")}</p>
      <div className="grid md:grid-cols-2 gap-4">
        <ul>{s.payments.map(row)}</ul>
        <ul>{s.couriers.map(row)}</ul>
      </div>
      <h3 className="font-semibold">{t("Payment notifications (webhooks)")}</h3>
      <ul className="space-y-1">
        {s.webhooks.map((w) => (
          <li key={w.key}>
            <span className="font-medium">{w.name}</span>: {w.enabled ? t("on") : t("off")} · <span className="text-muted-foreground">{w.check}</span>
          </li>
        ))}
      </ul>
      <p className="text-xs text-muted-foreground">{t("No public webhook documentation, so none is built:")} {s.no_webhook_docs.join(", ")}</p>
    </section>
  );
}

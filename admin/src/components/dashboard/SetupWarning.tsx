"use client";

import Link from "next/link";
import { TriangleAlert } from "lucide-react";
import { useLang } from "@/lib/i18n";

/** Shown on the dashboard until the shop name, phone, address, DGDA licence and opening hours are filled in (Settings > Shop identity). */
export default function SetupWarning({ missing }: { missing: string[] }) {
  const { t } = useLang();
  if (!missing.length) return null;
  return (
    <div role="alert" data-testid="setup-warning" className="flex items-start gap-3 rounded-xl border border-warning/40 bg-warning/10 px-4 py-3 text-sm">
      <TriangleAlert className="h-5 w-5 text-warning shrink-0 mt-0.5" />
      <div>
        <p className="font-semibold text-foreground">{t("The shop details are not complete yet")}</p>
        <p className="text-muted-foreground">
          {t("Still missing:")} <b>{missing.join(", ")}</b>. {t("Customers see these on the online store, the invoice and the receipt.")}{" "}
          <Link href="/settings/identity" className="underline text-accent">{t("Fill them in")}</Link>
        </p>
      </div>
    </div>
  );
}

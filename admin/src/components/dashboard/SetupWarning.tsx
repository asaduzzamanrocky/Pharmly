"use client";

import Link from "next/link";
import { TriangleAlert } from "lucide-react";
import { useLang } from "@/lib/i18n";

/** Shown on the dashboard until the shop name, phone, address, DGDA licence and opening hours are filled in (Settings > Shop identity). */
export default function SetupWarning({ missing, pagesToReview = 0, storefrontSample = false }: { missing: string[]; pagesToReview?: number; storefrontSample?: boolean }) {
  const { t } = useLang();
  if (!missing.length && !pagesToReview && !storefrontSample) return null;
  return (
    <div role="alert" data-testid="setup-warning" className="flex items-start gap-3 rounded-xl border border-warning/40 bg-warning/10 px-4 py-3 text-sm">
      <TriangleAlert className="h-5 w-5 text-warning shrink-0 mt-0.5" />
      <div>
        <p className="font-semibold text-foreground">{t("The shop is not ready for customers yet")}</p>
        {missing.length > 0 && (
          <p className="text-muted-foreground">
            {t("Still missing:")} <b>{missing.join(", ")}</b>. {t("Customers see these on the online store, the invoice and the receipt.")}{" "}
            <Link href="/settings/identity" className="underline text-accent">{t("Fill them in")}</Link>
          </p>
        )}
        {storefrontSample && (
          <p className="text-muted-foreground" data-testid="storefront-sample">
            {t("The online store still shows the sample starter content.")}{" "}
            <Link href="/storefront/home" className="underline text-accent">{t("Edit and publish the storefront")}</Link>
          </p>
        )}
        {pagesToReview > 0 && (
          <p className="text-muted-foreground" data-testid="pages-to-review">
            {t("Content pages still to edit and mark as reviewed:")} <b>{pagesToReview}</b>.{" "}
            <Link href="/settings/pages" className="underline text-accent">{t("Open the content pages")}</Link>
          </p>
        )}
      </div>
    </div>
  );
}

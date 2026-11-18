"use client";

import { useEffect, useState } from "react";
import { api } from "@/lib/api";
import { useI18n } from "@/lib/i18n";
import type { ShopSettings } from "@/lib/types";

/** About and contact pages. Shop name, address and phone come from the admin settings. */
export default function StaticPage({ kind }: { kind: "about" | "contact" }) {
  const { t } = useI18n();
  const [shop, setShop] = useState<ShopSettings | null>(null);

  useEffect(() => {
    api.get<ShopSettings>("settings").then(setShop).catch(() => {});
  }, []);

  return (
    <div className="card p-6 max-w-2xl space-y-3">
      <h1 className="text-2xl font-bold">{t(kind === "about" ? "about.title" : "contact.title")}</h1>
      {kind === "about" ? (
        <p>{t("about.body")}</p>
      ) : (
        <>
          <p>
            <b>{t("contact.visit")}:</b> {shop?.shop_address || "-"}
          </p>
          <p>
            <b>{t("contact.call")}:</b> {shop?.shop_phone || "-"}
          </p>
        </>
      )}
      <p className="text-sm text-muted-foreground">
        {t("footer.licence")}: {shop?.licence_no || "-"}
      </p>
    </div>
  );
}

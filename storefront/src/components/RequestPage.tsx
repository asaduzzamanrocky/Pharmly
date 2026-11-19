"use client";

import RequestMedicine from "@/components/RequestMedicine";
import RequireLogin from "@/components/RequireLogin";
import { useI18n } from "@/lib/i18n";

export default function RequestPage() {
  const { t } = useI18n();
  return (
    <div className="space-y-4">
      <h1 className="text-2xl font-bold">{t("req.title")}</h1>
      <p className="text-muted-foreground max-w-xl">{t("req.intro")}</p>
      <RequireLogin>
        <RequestMedicine />
      </RequireLogin>
    </div>
  );
}

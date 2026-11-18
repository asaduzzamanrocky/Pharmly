"use client";

import { usePathname, useRouter } from "next/navigation";
import { useEffect, type ReactNode } from "react";
import { useAuth } from "@/lib/auth";
import { useI18n } from "@/lib/i18n";

/** Shows the page only to a logged-in customer; others are sent to the login page and back. */
export default function RequireLogin({ children }: { children: ReactNode }) {
  const { customer, ready } = useAuth();
  const { t } = useI18n();
  const router = useRouter();
  const path = usePathname();

  useEffect(() => {
    if (ready && !customer) router.replace(`/login?next=${encodeURIComponent(path)}`);
  }, [ready, customer, router, path]);

  if (!ready || !customer) return <p className="text-muted-foreground">{ready ? t("co.loginFirst") : t("common.loading")}</p>;
  return <>{children}</>;
}

"use client";

import Link from "next/link";
import { useI18n } from "@/lib/i18n";

/** The text of the "not found" and "error" pages, in the visitor's language. */
export default function NotFoundText({ kind, onRetry }: { kind: "notFound" | "error"; onRetry?: () => void }) {
  const { t } = useI18n();
  return (
    <div className="max-w-xl mx-auto text-center py-16 space-y-4" data-testid={kind === "notFound" ? "not-found" : "error-page"}>
      <p className="text-6xl font-bold text-[var(--brand)]" aria-hidden="true">{kind === "notFound" ? "404" : "!"}</p>
      <h1>{t(kind === "notFound" ? "err.notFoundTitle" : "err.errorTitle")}</h1>
      <p className="text-[var(--ink-soft)]">{t(kind === "notFound" ? "err.notFoundText" : "err.errorText")}</p>
      <form role="search" action="/products" method="get" className="flex max-w-md mx-auto" data-testid="not-found-search">
        <input name="search" className="field flex-1 min-w-0" placeholder={t("search.placeholder")} aria-label={t("err.search")} />
        <button className="btn" type="submit">{t("hero.search")}</button>
      </form>
      <div className="flex flex-wrap justify-center gap-3 pt-2">
        {onRetry && <button className="btn" onClick={onRetry}>{t("err.retry")}</button>}
        <Link href="/" className="btn btn-outline">{t("err.home")}</Link>
        <Link href="/products" className="btn btn-outline">{t("err.medicines")}</Link>
      </div>
    </div>
  );
}

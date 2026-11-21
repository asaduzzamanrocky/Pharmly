"use client";

import { useI18n } from "@/lib/i18n";

/** Shown on every page while a staff member looks at the draft (preview cookie). Normal visitors never see it. */
export default function PreviewBanner() {
  const { t } = useI18n();
  return (
    <div className="bg-warning text-white text-center text-sm px-4 py-1.5" role="status" data-testid="preview-banner">
      {t("preview.banner")}{" "}
      {/* a plain link on purpose: it leaves the preview through a route handler, not a page */}
      {/* eslint-disable-next-line @next/next/no-html-link-for-pages */}
      <a href="/preview-exit" className="underline font-semibold" data-testid="preview-exit">{t("preview.exit")}</a>
    </div>
  );
}

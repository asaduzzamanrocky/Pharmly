"use client";

import NotFoundText from "@/components/NotFoundText";

/** Shown when a page breaks while it is drawn: a calm message and a way to try again or leave. */
export default function ErrorPage({ reset }: { error: Error; reset: () => void }) {
  return <NotFoundText kind="error" onRetry={reset} />;
}

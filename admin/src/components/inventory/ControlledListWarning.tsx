"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { TriangleAlert } from "lucide-react";
import { api } from "@/lib/api";

export interface ControlledStatus {
  official_loaded: boolean;
  entries: number;
  official_entries: number;
  warning: string | null;
}

/**
 * "Controlled list not loaded from an official source": shown to an Admin until a list marked as official has been imported.
 * Pass `status` when the caller already has it (the dashboard); otherwise it asks the API (Admin only).
 */
export default function ControlledListWarning({ status, link = true }: { status?: ControlledStatus | null; link?: boolean }) {
  const [fetched, setFetched] = useState<ControlledStatus | null>(null);

  useEffect(() => {
    if (status !== undefined) return;
    let current = true;
    api.get<ControlledStatus>("/api/controlled-generics/status").then((s) => current && setFetched(s)).catch(() => {});
    return () => {
      current = false;
    };
  }, [status]);

  const s = status ?? fetched;
  if (!s || s.official_loaded) return null;

  return (
    <div className="flex items-start gap-3 rounded-lg border border-warning/40 bg-warning/10 p-3 text-sm" role="alert" data-testid="controlled-warning">
      <TriangleAlert className="h-4 w-4 mt-0.5 text-warning shrink-0" />
      <p>
        <b>{s.warning ?? "Controlled list not loaded from an official source"}</b>
        <span className="block text-muted-foreground">
          {s.entries} generics are listed, none from an official source. Medicines marked controlled are still blocked.
          {link && (
            <>
              {" "}
              <Link href="/inventory/controlled-list" className="underline text-accent">
                Open the controlled list
              </Link>
            </>
          )}
        </span>
      </p>
    </div>
  );
}

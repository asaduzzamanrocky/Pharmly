"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { TriangleAlert } from "lucide-react";
import { api } from "@/lib/api";
import { useAuth } from "@/components/providers/AuthProvider";

export interface ReviewStatus {
  active: boolean;
  held: number;
  message: string | null;
}

/** "Catalogue under review": imported medicines are hidden from the online store until an official controlled list is imported. */
export default function CatalogueReviewBanner({ status }: { status?: ReviewStatus | null }) {
  const { hasRole } = useAuth();
  const [fetched, setFetched] = useState<ReviewStatus | null>(null);

  useEffect(() => {
    if (status !== undefined) return;
    let current = true;
    api.get<ReviewStatus>("/api/catalogue/review-status").then((s) => current && setFetched(s)).catch(() => {});
    return () => {
      current = false;
    };
  }, [status]);

  const s = status ?? fetched;
  if (!s || !s.active) return null;

  return (
    <div className="flex items-start gap-3 rounded-lg border border-warning/40 bg-warning/10 p-3 text-sm" role="alert" data-testid="catalogue-review">
      <TriangleAlert className="h-4 w-4 mt-0.5 text-warning shrink-0" />
      <p>
        <b>Catalogue under review</b>
        <span className="block text-muted-foreground">
          {s.held.toLocaleString("en-US")} imported medicines are hidden from the online store (and cannot be ordered or requested) until an official controlled list is imported. The POS is not affected.
          {hasRole("Admin") && (
            <>
              {" "}
              <Link href="/inventory/controlled-list" className="underline text-accent">Load the official controlled list</Link>
            </>
          )}
        </span>
      </p>
    </div>
  );
}

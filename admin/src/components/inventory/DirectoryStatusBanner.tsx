"use client";

import Link from "next/link";
import { BookOpen } from "lucide-react";
import { useDirectory, type DirectoryState } from "@/lib/directory";

/**
 * The three states in plain words, with counts: is the public Medicine directory visible, is online ordering held by the review gate, is the
 * controlled list official. Shown on the controlled-list page (Admin only).
 */
export default function DirectoryStatusBanner({ data }: { data?: DirectoryState | null }) {
  // pass `data` when the caller already holds the state (the settings page, so the banner follows a save); otherwise it asks the API itself
  const own = useDirectory(data === undefined);
  const state = data === undefined ? own.state : data;
  if (!state) return null;
  const { counts, states } = state;
  const d = states.directory;

  const directory = !d.enabled
    ? "The public Medicine directory is OFF: customers cannot see the catalogue."
    : d.verified
      ? "The directory is ON and verified: search engines may list it."
      : "The directory is ON but not marked verified: pages are hidden from search engines.";
  const gate = states.ordering_gate.active
    ? `Ordering and requests for catalogue-only medicines are HELD (${states.ordering_gate.held.toLocaleString("en-GB")} medicines) until an official controlled list is loaded. The directory is information only: no cart, no request, only "Ask the pharmacist".`
    : "The official list is loaded: ordering and requests follow the normal shop rules.";
  const list = states.controlled_list.official_loaded
    ? `The controlled list is OFFICIAL (${states.controlled_list.official_entries.toLocaleString("en-GB")} generics from an official source).`
    : `The controlled list is NOT official yet (${states.controlled_list.entries.toLocaleString("en-GB")} generics entered by hand). Controlled medicines are always hidden from the directory.`;

  const row = "rounded-lg border border-border bg-card p-3 space-y-1";
  const n = (v: number) => v.toLocaleString("en-GB");

  return (
    <section className="rounded-xl border border-border bg-card p-4 space-y-3" data-testid="directory-banner">
      <div className="flex items-center justify-between gap-2 flex-wrap">
        <h2 className="font-semibold flex items-center gap-2"><BookOpen className="h-4 w-4" />Medicine directory and ordering: where things stand</h2>
        <Link href="/storefront/directory" className="text-sm underline" data-testid="banner-directory-link">Directory settings</Link>
      </div>
      <div className="grid md:grid-cols-3 gap-3 text-sm">
        <div className={row} data-testid="state-directory"><p className="font-medium">1. Directory visibility</p><p className="text-muted-foreground">{directory}</p></div>
        <div className={row} data-testid="state-gate"><p className="font-medium">2. Ordering gate</p><p className="text-muted-foreground">{gate}</p></div>
        <div className={row} data-testid="state-list"><p className="font-medium">3. Controlled list</p><p className="text-muted-foreground">{list}</p></div>
      </div>
      <dl className="grid grid-cols-2 md:grid-cols-4 gap-3 text-sm" data-testid="directory-counts">
        <div><dt className="text-muted-foreground">Visible in the directory</dt><dd className="text-lg font-semibold" data-testid="count-visible">{n(counts.visible)}</dd></div>
        <div><dt className="text-muted-foreground">Hidden: controlled</dt><dd className="text-lg font-semibold" data-testid="count-controlled">{n(counts.controlled)}</dd></div>
        <div><dt className="text-muted-foreground">Hidden: held by the gate</dt><dd className="text-lg font-semibold" data-testid="count-gate">{n(counts.held_by_gate)}</dd></div>
        <div><dt className="text-muted-foreground">Hidden: interim screen</dt><dd className="text-lg font-semibold" data-testid="count-screen">{n(counts.held_by_screen)}</dd></div>
      </dl>
      <p className="text-xs text-muted-foreground">Of {n(counts.total)} active catalogue medicines. The numbers are what the directory would show if it were switched on.</p>
    </section>
  );
}

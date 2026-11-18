"use client";

import { useEffect, useState } from "react";
import { Building2 } from "lucide-react";
import { useAuth } from "@/components/providers/AuthProvider";
import { api } from "@/lib/api";

interface BranchRow {
  id: number;
  name: string;
  is_active: boolean;
}

export const BRANCH_KEY = "pf_branch";

/**
 * Shows which branch you work in. An Admin can switch to another branch or to "All branches" (the choice is sent with
 * every request as X-Branch-Id and the page reloads); everybody else just sees their own branch.
 */
export default function BranchSwitcher() {
  const { user, hasRole } = useAuth();
  const [branches, setBranches] = useState<BranchRow[]>([]);
  const [mine, setMine] = useState<number | null>(null);
  const [choice, setChoice] = useState("");

  useEffect(() => {
    let current = true;
    const t = setTimeout(() => {
      try {
        setChoice(localStorage.getItem(BRANCH_KEY) ?? "");
      } catch {
        /* private mode */
      }
      api
        .get<{ my_branch_id: number; branches: BranchRow[] }>("/api/branches")
        .then((r) => {
          if (!current) return;
          setBranches(r.branches);
          setMine(r.my_branch_id);
        })
        .catch(() => {});
    }, 0);
    return () => {
      current = false;
      clearTimeout(t);
    };
  }, []);

  if (branches.length <= 1) return null;       // a single-shop installation never sees branches

  const label = (id: number | null) => branches.find((b) => b.id === id)?.name ?? "Branch";

  if (!hasRole("Admin")) {
    return (
      <span className="hidden md:flex items-center gap-1.5 text-xs text-muted-foreground" title={`Signed in as ${user.name}`}>
        <Building2 className="h-4 w-4" />
        {label(mine)}
      </span>
    );
  }

  return (
    <label className="hidden md:flex items-center gap-1.5 text-xs text-muted-foreground">
      <Building2 className="h-4 w-4" />
      <select
        aria-label="Branch"
        className="rounded-md border border-border bg-background px-2 py-1 text-xs text-foreground"
        value={choice || String(mine ?? "")}
        onChange={(e) => {
          try {
            const v = e.target.value;
            if (v === String(mine)) localStorage.removeItem(BRANCH_KEY);
            else localStorage.setItem(BRANCH_KEY, v);
          } catch {
            /* ignore */
          }
          window.location.reload();
        }}
      >
        {branches.filter((b) => b.is_active).map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
        <option value="all">All branches</option>
      </select>
    </label>
  );
}

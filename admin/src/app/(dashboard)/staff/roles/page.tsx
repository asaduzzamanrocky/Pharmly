"use client";

import { useEffect, useState } from "react";
import { useAuth } from "@/components/providers/AuthProvider";
import { api } from "@/lib/api";
import { describeError } from "@/lib/useResource";
import { useLang } from "@/lib/i18n";

interface RolesResponse {
  roles: { name: string; users: number; summary: string }[];
  capabilities: { what: string; roles: string[] }[];
  note: string;
}

/** The five roles, how many people have each, and what each is for. Roles are fixed. */
export default function RolesPage() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const [data, setData] = useState<RolesResponse | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (!hasRole("Admin", "Manager")) return;
    const t = setTimeout(() => {
      api.get<RolesResponse>("/api/roles").then(setData).catch((e) => setError(describeError(e).message));
    }, 0);
    return () => clearTimeout(t);
  }, [hasRole]);

  if (!hasRole("Admin", "Manager")) return <p className="text-muted-foreground">Only a Manager or Admin can see roles.</p>;

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold text-foreground">{t("Roles")}</h1>
        <p className="text-muted-foreground mt-1">{data?.note ?? "What each role is for."}</p>
      </div>
      {error && <p role="alert" className="text-destructive">{error}</p>}
      <div className="grid sm:grid-cols-2 gap-4">
        {data?.roles.map((r) => (
          <div key={r.name} className="bg-card rounded-xl border border-border p-5 space-y-1">
            <div className="flex items-center justify-between"><h2 className="font-semibold text-foreground text-lg">{r.name}</h2><span className="text-xs text-muted-foreground">{r.users} {r.users === 1 ? "person" : "people"}</span></div>
            <p className="text-sm text-muted-foreground">{r.summary}</p>
          </div>
        ))}
      </div>
      <p className="text-sm text-muted-foreground">See the Permissions page for the full list of what each role can do. Give people their role under Staff Members.</p>
    </div>
  );
}

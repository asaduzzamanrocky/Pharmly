"use client";

import { useEffect, useState } from "react";
import { Check } from "lucide-react";
import { useAuth } from "@/components/providers/AuthProvider";
import { thClass } from "@/components/ui/data-table-parts";
import { api } from "@/lib/api";
import { describeError } from "@/lib/useResource";
import { cn } from "@/lib/utils";
import { useLang } from "@/lib/i18n";

const ROLES = ["Admin", "Manager", "Pharmacist", "Cashier", "Delivery"];

interface Capability {
  what: string;
  roles: string[];
}

/** Read-only: what each role may do. The rules live in the system's policies; this page only shows them. */
export default function PermissionsPage() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const [rows, setRows] = useState<Capability[] | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (!hasRole("Admin", "Manager")) return;
    const t = setTimeout(() => {
      api.get<{ capabilities: Capability[] }>("/api/roles").then((r) => setRows(r.capabilities)).catch((e) => setError(describeError(e).message));
    }, 0);
    return () => clearTimeout(t);
  }, [hasRole]);

  if (!hasRole("Admin", "Manager")) return <p className="text-muted-foreground">Only a Manager or Admin can see permissions.</p>;

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold text-foreground">{t("Permissions")}</h1>
        <p className="text-muted-foreground mt-1">What each role can do. Permissions are fixed by role in this version: to change what someone may do, give them a different role.</p>
      </div>
      {error && <p role="alert" className="text-destructive">{error}</p>}
      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className={cn(thClass, "text-left")}>What</th>
                {ROLES.map((r) => <th key={r} className={cn(thClass, "text-center")}>{r}</th>)}
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              {rows === null && !error && <tr><td colSpan={6} className="px-5 py-6 text-muted-foreground">Loading...</td></tr>}
              {rows?.map((c) => (
                <tr key={c.what}>
                  <td className="px-5 py-2.5 text-sm">{c.what}</td>
                  {ROLES.map((r) => <td key={r} className="px-3 py-2.5 text-center">{c.roles.includes(r) ? <Check className="h-4 w-4 text-success inline" aria-label="yes" /> : <span className="text-muted-foreground" aria-label="no">-</span>}</td>)}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  );
}

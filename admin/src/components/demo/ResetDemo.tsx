"use client";

import { useState } from "react";
import { Loader2, RotateCcw } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { useAuth } from "@/components/providers/AuthProvider";
import { DEMO_MODE } from "@/components/demo/DemoBanner";
import { api } from "@/lib/api";
import { withBase } from "@/lib/basePath";
import { describeError } from "@/lib/useResource";

/** "Reset demo": only in demo mode and only for an Admin. Wipes the fake data and the uploads and builds the fake pharmacy again (about a minute). */
export default function ResetDemo() {
  const { hasRole } = useAuth();
  const [busy, setBusy] = useState(false);
  if (!DEMO_MODE || !hasRole("Admin")) return null;

  async function reset() {
    if (!window.confirm("Reset the demo? Everything typed into it is deleted and the fake data is rebuilt. You will be signed out.")) return;
    setBusy(true);
    try {
      await api.post("/api/demo/reset", {});
      toast.success("The demo was reset. Please log in again.");
      window.location.href = withBase("/login");
    } catch (e) {
      toast.error(describeError(e).message);
      setBusy(false);
    }
  }

  return (
    <div className="mb-4 flex items-center justify-between gap-3 rounded-lg border border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-950" data-testid="reset-demo-bar">
      <span>This is a demo with fake data. A nightly reset also restores it.</span>
      <Button type="button" size="sm" variant="outline" onClick={reset} disabled={busy} data-testid="reset-demo">
        {busy ? <Loader2 className="h-4 w-4 mr-2 animate-spin" /> : <RotateCcw className="h-4 w-4 mr-2" />}
        Reset demo
      </Button>
    </div>
  );
}

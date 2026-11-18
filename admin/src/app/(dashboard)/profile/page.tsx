"use client";

import { useState } from "react";
import { Loader2 } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { selectClass } from "@/components/ui/data-table-parts";
import { useAuth } from "@/components/providers/AuthProvider";
import { api } from "@/lib/api";
import { describeError } from "@/lib/useResource";
import { cn } from "@/lib/utils";

/** Your account: who you are in the system, and changing your own password. */
export default function ProfilePage() {
  const { user } = useAuth();
  const [current, setCurrent] = useState("");
  const [next, setNext] = useState("");
  const [confirm, setConfirm] = useState("");
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const mismatch = confirm !== "" && next !== confirm;

  const save = async (e: React.FormEvent) => {
    e.preventDefault();
    setSaving(true);
    setError(null);
    try {
      await api.post("/api/auth/password", { current_password: current, password: next, password_confirmation: confirm });
      toast.success("Your password was changed");
      setCurrent("");
      setNext("");
      setConfirm("");
      if (user.must_change_password) window.location.reload();   // reload so the account is read again without the temporary-password flag
    } catch (err) {
      setError(describeError(err).message);
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="space-y-6 max-w-xl">
      <div>
        <h1 className="text-2xl font-bold text-foreground">My account</h1>
        <p className="text-muted-foreground mt-1">Your name, role and branch are set by an Admin under Staff Members.</p>
      </div>

      {user.must_change_password && (
        <p className="rounded-lg bg-warning/10 border border-warning/30 p-3 text-sm">You are using a temporary password. Choose your own below to continue.</p>
      )}

      <div className="bg-card rounded-xl border border-border p-5 space-y-1 text-sm">
        <p><span className="text-muted-foreground">Name:</span> <b>{user.name}</b></p>
        <p><span className="text-muted-foreground">Email:</span> {user.email}</p>
        <p><span className="text-muted-foreground">Role:</span> {user.roles.join(", ")}</p>
        {user.branch && <p><span className="text-muted-foreground">Branch:</span> {user.branch.name}</p>}
      </div>

      <form onSubmit={save} className="bg-card rounded-xl border border-border p-5 space-y-3 text-sm">
        <h2 className="font-semibold text-foreground text-lg">Change password</h2>
        <label className="block">Current password
          <input type="password" className={cn(selectClass, "mt-1 w-full")} value={current} onChange={(e) => setCurrent(e.target.value)} autoComplete="current-password" required />
        </label>
        <label className="block">New password (10 or more characters, with letters and numbers)
          <input type="password" className={cn(selectClass, "mt-1 w-full")} value={next} onChange={(e) => setNext(e.target.value)} autoComplete="new-password" minLength={10} required />
        </label>
        <label className="block">Repeat the new password
          <input type="password" className={cn(selectClass, "mt-1 w-full", mismatch && "border-destructive")} value={confirm} onChange={(e) => setConfirm(e.target.value)} autoComplete="new-password" required />
        </label>
        {mismatch && <p className="text-xs text-destructive">The two passwords are not the same.</p>}
        {error && <p role="alert" className="text-destructive">{error}</p>}
        <p className="text-xs text-muted-foreground">Other devices where you are signed in will be signed out.</p>
        <Button disabled={saving || !current || next.length < 10 || mismatch || !confirm}>{saving && <Loader2 className="h-4 w-4 mr-2 animate-spin" />}Change password</Button>
      </form>
    </div>
  );
}

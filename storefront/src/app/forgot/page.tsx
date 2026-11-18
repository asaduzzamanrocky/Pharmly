"use client";

import Link from "next/link";
import { useState } from "react";
import { api, ApiError } from "@/lib/api";
import { useI18n } from "@/lib/i18n";

export default function ForgotPage() {
  const { t } = useI18n();
  const [step, setStep] = useState<"phone" | "code" | "done">("phone");
  const [phone, setPhone] = useState("");
  const [code, setCode] = useState("");
  const [password, setPassword] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const run = async (fn: () => Promise<void>) => {
    setBusy(true);
    setError(null);
    try {
      await fn();
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Something went wrong.");
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="card p-5 max-w-md mx-auto space-y-4">
      <h1 className="text-xl font-bold">{t("forgot.title")}</h1>

      {step === "phone" && (
        <form
          className="space-y-4"
          onSubmit={(e) => {
            e.preventDefault();
            run(async () => {
              await api.post("auth/password/forgot", { phone });
              setStep("code");
            });
          }}
        >
          <label className="block text-sm">
            {t("auth.phone")}
            <input className="field mt-1" value={phone} onChange={(e) => setPhone(e.target.value)} required inputMode="tel" placeholder="01XXXXXXXXX" />
          </label>
          {error && <p role="alert" className="text-sm text-destructive">{error}</p>}
          <button className="btn w-full" disabled={busy}>{t("forgot.send")}</button>
        </form>
      )}

      {step === "code" && (
        <form
          className="space-y-4"
          onSubmit={(e) => {
            e.preventDefault();
            run(async () => {
              await api.post("auth/password/reset", { phone, code, password });
              setStep("done");
            });
          }}
        >
          <p className="text-sm text-muted-foreground">{t("forgot.sentInfo")}</p>
          <label className="block text-sm">
            {t("verify.code")}
            <input
              className="field mt-1 tracking-[0.4em] text-center text-lg"
              value={code}
              onChange={(e) => setCode(e.target.value.replace(/\D/g, "").slice(0, 6))}
              inputMode="numeric"
              autoComplete="one-time-code"
              required
            />
          </label>
          <label className="block text-sm">
            {t("forgot.newPassword")}
            <input className="field mt-1" type="password" value={password} onChange={(e) => setPassword(e.target.value)} required minLength={8} autoComplete="new-password" />
          </label>
          {error && <p role="alert" className="text-sm text-destructive">{error}</p>}
          <button className="btn w-full" disabled={busy || code.length !== 6}>{t("forgot.submit")}</button>
        </form>
      )}

      {step === "done" && (
        <div className="space-y-3">
          <p className="text-success font-medium">{t("forgot.done")}</p>
          <Link href="/login" className="btn">{t("nav.login")}</Link>
        </div>
      )}
    </div>
  );
}

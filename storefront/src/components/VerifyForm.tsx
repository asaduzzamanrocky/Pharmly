"use client";

import { useRouter, useSearchParams } from "next/navigation";
import { useState } from "react";
import RequireLogin from "@/components/RequireLogin";
import { api, ApiError } from "@/lib/api";
import { useAuth } from "@/lib/auth";
import { useI18n } from "@/lib/i18n";

function Verify() {
  const { t } = useI18n();
  const { customer, refresh } = useAuth();
  const router = useRouter();
  const params = useSearchParams();
  const rawNext = params.get("next") ?? "/";
  const next = rawNext.startsWith("/") && !rawNext.startsWith("//") ? rawNext : "/";

  const [code, setCode] = useState("");
  const [busy, setBusy] = useState(false);
  const [ok, setOk] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [info, setInfo] = useState<string | null>(null);

  if (customer?.phone_verified) {
    return (
      <div className="card p-5 max-w-md mx-auto space-y-3">
        <p className="text-success font-medium">{t("verify.done")}</p>
        <button className="btn" onClick={() => router.push(next)}>{t("common.ok")}</button>
      </div>
    );
  }

  const submit = async (e: React.FormEvent) => {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      await api.post("auth/otp/verify", { code });
      await refresh();
      setOk(true);   // a short success state on the button before leaving the page (none with reduced motion)
      const calm = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
      setTimeout(() => router.push(next), calm ? 0 : 400);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : t("common.wrong"));
    } finally {
      setBusy(false);
    }
  };

  const resend = async () => {
    setError(null);
    setInfo(null);
    try {
      await api.post("auth/otp/send");
      setInfo(t("verify.sent"));
    } catch (err) {
      setError(err instanceof ApiError ? err.message : t("common.wrong"));
    }
  };

  return (
    <form onSubmit={submit} className="card p-5 max-w-md mx-auto space-y-4">
      <h1 className="text-xl font-bold">{t("verify.title")}</h1>
      <p className="text-sm text-muted-foreground">
        {customer?.phone} &middot; {t("verify.help")}
      </p>
      <label className="block text-sm">
        {t("verify.code")}
        <input
          className="field mt-1 tracking-[0.4em] text-center text-lg"
          value={code}
          onChange={(e) => setCode(e.target.value.replace(/\D/g, "").slice(0, 6))}
          inputMode="numeric"
          autoComplete="one-time-code"
          maxLength={6}
          required
        />
      </label>
      {error && <p role="alert" className="text-sm text-destructive">{error}</p>}
      {info && <p className="text-sm text-success">{info}</p>}
      <button className={`btn w-full ${ok ? "is-success" : ""}`} disabled={busy || ok || code.length !== 6} data-testid="verify-submit">{ok ? "✓" : t("verify.submit")}</button>
      <button type="button" className="text-sm text-primary underline" onClick={resend}>{t("verify.resend")}</button>
    </form>
  );
}

export default function VerifyForm() {
  return (
    <RequireLogin>
      <Verify />
    </RequireLogin>
  );
}

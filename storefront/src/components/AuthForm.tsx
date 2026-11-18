"use client";

import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { useState } from "react";
import { ApiError } from "@/lib/api";
import { useAuth } from "@/lib/auth";
import { useI18n } from "@/lib/i18n";

export default function AuthForm({ mode }: { mode: "login" | "register" }) {
  const { t } = useI18n();
  const { login, register } = useAuth();
  const router = useRouter();
  const params = useSearchParams();
  const rawNext = params.get("next") ?? "/";
  const next = rawNext.startsWith("/") && !rawNext.startsWith("//") ? rawNext : "/";

  const [name, setName] = useState("");
  const [phone, setPhone] = useState("");
  const [password, setPassword] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const submit = async (e: React.FormEvent) => {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      if (mode === "login") await login(phone, password);
      else await register(name, phone, password);
      // A new account must prove its phone number first.
      router.push(mode === "register" ? `/verify?next=${encodeURIComponent(next)}` : next);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Something went wrong.");
    } finally {
      setBusy(false);
    }
  };

  const other = mode === "login" ? "/register" : "/login";

  return (
    <form onSubmit={submit} className="card p-5 max-w-md mx-auto space-y-4">
      <h1 className="text-xl font-bold">{t(mode === "login" ? "auth.loginTitle" : "auth.registerTitle")}</h1>
      {mode === "register" && (
        <label className="block text-sm">
          {t("auth.name")}
          <input className="field mt-1" value={name} onChange={(e) => setName(e.target.value)} required maxLength={120} autoComplete="name" />
        </label>
      )}
      <label className="block text-sm">
        {t("auth.phone")}
        <input className="field mt-1" value={phone} onChange={(e) => setPhone(e.target.value)} required inputMode="tel" placeholder="01XXXXXXXXX" autoComplete="tel" />
      </label>
      <label className="block text-sm">
        {t("auth.password")}
        <input
          className="field mt-1"
          type="password"
          value={password}
          onChange={(e) => setPassword(e.target.value)}
          required
          minLength={mode === "register" ? 8 : undefined}
          autoComplete={mode === "login" ? "current-password" : "new-password"}
        />
      </label>
      {error && <p role="alert" className="text-sm text-destructive">{error}</p>}
      {mode === "login" && (
        <Link href="/forgot" className="text-sm text-primary underline block">{t("auth.forgot")}</Link>
      )}
      <button className="btn w-full" disabled={busy}>{t(mode === "login" ? "nav.login" : "nav.register")}</button>
      <p className="text-sm text-center text-muted-foreground">
        {t(mode === "login" ? "auth.noAccount" : "auth.haveAccount")}{" "}
        <Link href={`${other}?next=${encodeURIComponent(next)}`} className="text-primary font-semibold underline">
          {t(mode === "login" ? "nav.register" : "nav.login")}
        </Link>
      </p>
    </form>
  );
}

"use client";

import { createContext, useCallback, useContext, useEffect, useState } from "react";
import { usePathname, useRouter } from "next/navigation";
import { Loader2 } from "lucide-react";
import { ApiError, AuthUser, currentUser, logout as apiLogout } from "@/lib/api";

interface AuthContextValue {
  /** Always set: dashboard pages only render after the user has loaded. */
  user: AuthUser;
  signOut: () => Promise<void>;
  hasRole: (...roles: string[]) => boolean;
}

const AuthContext = createContext<AuthContextValue | null>(null);

export function useAuth(): AuthContextValue {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error("useAuth must be used inside <AuthProvider>");
  return ctx;
}

/**
 * Protects every dashboard page: loads the logged-in user from the API and
 * sends visitors who are not logged in to /login.
 */
export default function AuthProvider({ children }: { children: React.ReactNode }) {
  const router = useRouter();
  const pathname = usePathname();
  const [user, setUser] = useState<AuthUser | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    let cancelled = false;
    currentUser()
      .then((u) => !cancelled && setUser(u))
      .catch((e: unknown) => {
        if (cancelled) return;
        if (e instanceof ApiError && e.status === 401) {
          const next = encodeURIComponent(window.location.pathname + window.location.search);
          router.replace(`/login?next=${next}`);
        } else {
          setError(e instanceof Error ? e.message : "Could not load your account.");
        }
      });
    return () => {
      cancelled = true;
    };
  }, [router]);

  // A temporary password has to be replaced first: only the profile page is usable until then.
  useEffect(() => {
    if (user?.must_change_password && pathname !== "/profile") router.replace("/profile");
  }, [user, pathname, router]);

  const signOut = useCallback(async () => {
    try {
      await apiLogout();
    } finally {
      router.replace("/login");
      router.refresh();
    }
  }, [router]);

  const hasRole = useCallback(
    (...roles: string[]) => !!user && user.roles.some((r) => roles.includes(r)),
    [user]
  );

  if (error) {
    return (
      <div className="min-h-screen flex items-center justify-center bg-soft-bg p-6">
        <div className="bg-card border border-border rounded-xl p-6 max-w-md text-center space-y-3">
          <p className="text-sm font-semibold text-foreground">Can&apos;t connect to the PharmaFlow API</p>
          <p className="text-sm text-muted-foreground">{error}</p>
          <button
            onClick={() => window.location.reload()}
            className="px-4 py-2 rounded-lg bg-primary text-primary-foreground text-sm"
          >
            Try again
          </button>
        </div>
      </div>
    );
  }

  if (!user) {
    return (
      <div className="min-h-screen flex items-center justify-center bg-soft-bg">
        <Loader2 className="h-6 w-6 animate-spin text-muted-foreground" />
      </div>
    );
  }

  return <AuthContext.Provider value={{ user, signOut, hasRole }}>{children}</AuthContext.Provider>;
}

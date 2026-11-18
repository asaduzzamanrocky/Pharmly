"use client";

import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from "react";
import { api, ApiError, getToken, setToken } from "@/lib/api";
import type { Customer } from "@/lib/types";

interface AuthCtx {
  customer: Customer | null;
  ready: boolean;
  login: (phone: string, password: string) => Promise<void>;
  register: (name: string, phone: string, password: string) => Promise<void>;
  logout: () => Promise<void>;
  /** Re-read the account (e.g. after the phone was verified). */
  refresh: () => Promise<void>;
}

const Ctx = createContext<AuthCtx | null>(null);

export function AuthProvider({ children }: { children: ReactNode }) {
  const [customer, setCustomer] = useState<Customer | null>(null);
  const [ready, setReady] = useState(false);

  useEffect(() => {
    let current = true;
    const t = setTimeout(async () => {
      if (getToken()) {
        try {
          const me = await api.get<Customer>("me");
          if (current) setCustomer(me);
        } catch (e) {
          // Only a refusal from the server means the login is no longer valid. A dropped connection
          // or an interrupted request must not log the customer out.
          if (e instanceof ApiError && (e.status === 401 || e.status === 403)) setToken(null);
        }
      }
      if (current) setReady(true);
    }, 0);
    return () => {
      current = false;
      clearTimeout(t);
    };
  }, []);

  const finish = (res: { token: string; customer: Customer }) => {
    setToken(res.token);
    setCustomer(res.customer);
  };

  const login = useCallback(async (phone: string, password: string) => {
    finish(await api.post("auth/login", { phone, password }));
  }, []);

  const register = useCallback(async (name: string, phone: string, password: string) => {
    finish(await api.post("auth/register", { name, phone, password }));
  }, []);

  const logout = useCallback(async () => {
    try {
      await api.post("auth/logout");
    } catch {
      /* the token is dropped either way */
    }
    setToken(null);
    setCustomer(null);
  }, []);

  const refresh = useCallback(async () => {
    try {
      setCustomer(await api.get<Customer>("me"));
    } catch {
      /* keep what we have */
    }
  }, []);

  return <Ctx.Provider value={{ customer, ready, login, register, logout, refresh }}>{children}</Ctx.Provider>;
}

export function useAuth(): AuthCtx {
  const v = useContext(Ctx);
  if (!v) throw new Error("useAuth outside AuthProvider");
  return v;
}

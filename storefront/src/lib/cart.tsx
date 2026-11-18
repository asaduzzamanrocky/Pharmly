"use client";

import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from "react";
import type { Product, SaleUnit } from "@/lib/types";

export interface CartLine {
  medicine_id: number;
  name: string;
  strength: string | null;
  sale_unit: SaleUnit;
  quantity: number;
  /** Price of one pack as shown when added. The server recalculates everything at checkout. */
  price: string;
  max_qty: number;
  requires_prescription: boolean;
}

interface CartCtx {
  lines: CartLine[];
  count: number;
  subtotal: number;
  add: (p: Product, unit: SaleUnit, qty: number) => void;
  setQty: (id: number, unit: SaleUnit, qty: number) => void;
  remove: (id: number, unit: SaleUnit) => void;
  clear: () => void;
  needsPrescription: boolean;
}

const Ctx = createContext<CartCtx | null>(null);
const KEY = "pf_cart";

export function CartProvider({ children }: { children: ReactNode }) {
  const [lines, setLines] = useState<CartLine[]>([]);
  const [loaded, setLoaded] = useState(false);

  useEffect(() => {
    const t = setTimeout(() => {
      try {
        const raw = localStorage.getItem(KEY);
        if (raw) setLines(JSON.parse(raw));
      } catch {
        /* ignore a broken cart */
      }
      setLoaded(true);
    }, 0);
    return () => clearTimeout(t);
  }, []);

  useEffect(() => {
    if (!loaded) return;
    try {
      localStorage.setItem(KEY, JSON.stringify(lines));
    } catch {
      /* private mode */
    }
  }, [lines, loaded]);

  const add = useCallback((p: Product, unit: SaleUnit, qty: number) => {
    const pack = p.packs.find((x) => x.unit === unit);
    if (!pack) return;
    setLines((cur) => {
      const found = cur.find((l) => l.medicine_id === p.id && l.sale_unit === unit);
      if (found) {
        return cur.map((l) => (l === found ? { ...l, quantity: Math.min(l.quantity + qty, pack.max_qty), price: pack.price, max_qty: pack.max_qty } : l));
      }
      return [
        ...cur,
        {
          medicine_id: p.id,
          name: p.name,
          strength: p.strength,
          sale_unit: unit,
          quantity: Math.min(qty, pack.max_qty),
          price: pack.price,
          max_qty: pack.max_qty,
          requires_prescription: p.requires_prescription,
        },
      ];
    });
  }, []);

  const setQty = useCallback((id: number, unit: SaleUnit, qty: number) => {
    setLines((cur) => cur.map((l) => (l.medicine_id === id && l.sale_unit === unit ? { ...l, quantity: Math.max(1, Math.min(qty, l.max_qty)) } : l)));
  }, []);

  const remove = useCallback((id: number, unit: SaleUnit) => {
    setLines((cur) => cur.filter((l) => !(l.medicine_id === id && l.sale_unit === unit)));
  }, []);

  const clear = useCallback(() => setLines([]), []);

  const value = useMemo<CartCtx>(
    () => ({
      lines,
      count: lines.reduce((n, l) => n + l.quantity, 0),
      subtotal: lines.reduce((n, l) => n + Math.round(Number(l.price) * 100) * l.quantity, 0) / 100,
      add,
      setQty,
      remove,
      clear,
      needsPrescription: lines.some((l) => l.requires_prescription),
    }),
    [lines, add, setQty, remove, clear],
  );

  return <Ctx.Provider value={value}>{children}</Ctx.Provider>;
}

export function useCart(): CartCtx {
  const v = useContext(Ctx);
  if (!v) throw new Error("useCart outside CartProvider");
  return v;
}

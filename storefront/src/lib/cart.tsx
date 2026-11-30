"use client";

import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from "react";
import { api } from "@/lib/api";
import { useAuth } from "@/lib/auth";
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
  /** False when the saved cart says it cannot be bought online right now (out of stock, not sold online). */
  available?: boolean;
}

interface CartCtx {
  lines: CartLine[];
  /** The lines that can be bought now (what the totals and the checkout use). */
  buyable: CartLine[];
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
const META = "pf_cart_meta";

/** Whose cart the browser holds (null = a guest's) and whether it has changes the server has not saved yet. */
interface Meta {
  owner: number | null;
  dirty: boolean;
}

const store = {
  read<T>(key: string, fallback: T): T {
    try {
      const raw = localStorage.getItem(key);
      return raw ? (JSON.parse(raw) as T) : fallback;
    } catch {
      return fallback; // private mode or a broken value
    }
  },
  write(key: string, value: unknown) {
    try {
      localStorage.setItem(key, JSON.stringify(value));
    } catch {
      /* private mode */
    }
  },
};

const toItems = (lines: CartLine[]) => lines.map((l) => ({ medicine_id: l.medicine_id, sale_unit: l.sale_unit, quantity: l.quantity }));

/**
 * The cart lives in the browser. For a signed-in customer it is also saved on the server, so it follows them between devices: signing in adds a
 * guest cart to the saved one, every change is saved, and signing out empties this browser (a cart shows what someone was looking for, and the
 * device may be shared). Prices, stock limits and rules always come from the server; the cart reserves nothing.
 */
export function CartProvider({ children }: { children: ReactNode }) {
  const { customer, ready } = useAuth();
  const [lines, setLines] = useState<CartLine[]>([]);
  const [loaded, setLoaded] = useState(false);
  const meta = useRef<Meta>({ owner: null, dirty: false });
  const synced = useRef(false);
  const signedIn = useRef<number | null>(null);
  const [revision, setRevision] = useState(0); // counts the customer's own changes

  const setMeta = useCallback((m: Meta) => {
    meta.current = m;
    store.write(META, m);
  }, []);

  useEffect(() => {
    const t = setTimeout(() => {
      const saved = store.read<CartLine[]>(KEY, []);
      setLines(Array.isArray(saved) ? saved : []);
      meta.current = store.read<Meta>(META, { owner: null, dirty: false });
      setLoaded(true);
    }, 0);
    return () => clearTimeout(t);
  }, []);

  useEffect(() => {
    if (loaded) store.write(KEY, lines);
  }, [lines, loaded]);

  const customerId = customer?.id ?? null;

  // Sign in: bring the browser and the saved cart together. Sign out: empty this browser.
  useEffect(() => {
    if (!loaded || !ready) return;
    let current = true;
    const t = setTimeout(async () => {
      if (customerId === null) {
        if (signedIn.current !== null) {
          signedIn.current = null;
          synced.current = false;
          setLines([]);
          setMeta({ owner: null, dirty: false });
        }
        return;
      }
      signedIn.current = customerId;
      synced.current = false;
      const local = store.read<CartLine[]>(KEY, []);
      try {
        const m = meta.current;
        const res =
          m.owner === null && local.length > 0
            ? await api.post<{ lines: CartLine[] }>("me/cart/merge", { items: toItems(local) }) // a guest's cart joins the saved one
            : m.owner === customerId && m.dirty
              ? await api.put<{ lines: CartLine[] }>("me/cart", { items: toItems(local) }) // changes made while the server was unreachable
              : await api.get<{ lines: CartLine[] }>("me/cart"); // the saved cart wins (also over another account's cart left here)
        if (!current) return;
        setLines(res.lines);
        setMeta({ owner: customerId, dirty: false });
        synced.current = true;
      } catch {
        // keep what the browser has (never another account's lines) and try again at the next sign-in or change
        if (current && meta.current.owner !== null && meta.current.owner !== customerId) {
          setLines([]);
          setMeta({ owner: customerId, dirty: false });
        }
        synced.current = current;
      }
    }, 0);
    return () => {
      current = false;
      clearTimeout(t);
    };
  }, [loaded, ready, customerId, setMeta]);

  // Save the customer's own changes (a moment after the last one).
  useEffect(() => {
    if (revision === 0 || customerId === null) return;
    const t = setTimeout(() => {
      if (!synced.current) return;
      const sent = JSON.stringify(toItems(store.read<CartLine[]>(KEY, [])));
      api
        .put("me/cart", { items: JSON.parse(sent) })
        .then(() => {
          if (JSON.stringify(toItems(store.read<CartLine[]>(KEY, []))) === sent) setMeta({ owner: customerId, dirty: false });
        })
        .catch(() => {}); // stays marked as not saved
    }, 600);
    return () => clearTimeout(t);
  }, [revision, customerId, setMeta]);

  const change = useCallback(
    (fn: (cur: CartLine[]) => CartLine[]) => {
      setLines(fn);
      if (meta.current.owner !== null) setMeta({ owner: meta.current.owner, dirty: true });
      setRevision((r) => r + 1);
    },
    [setMeta],
  );

  const add = useCallback(
    (p: Product, unit: SaleUnit, qty: number) => {
      const pack = p.packs.find((x) => x.unit === unit);
      if (!pack) return;
      change((cur) => {
        const found = cur.find((l) => l.medicine_id === p.id && l.sale_unit === unit);
        if (found) {
          return cur.map((l) => (l === found ? { ...l, quantity: Math.min(l.quantity + qty, pack.max_qty), price: pack.price, max_qty: pack.max_qty, available: true } : l));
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
    },
    [change],
  );

  const setQty = useCallback(
    (id: number, unit: SaleUnit, qty: number) => {
      change((cur) => cur.map((l) => (l.medicine_id === id && l.sale_unit === unit ? { ...l, quantity: Math.max(1, Math.min(qty, l.max_qty || 1)) } : l)));
    },
    [change],
  );

  const remove = useCallback((id: number, unit: SaleUnit) => change((cur) => cur.filter((l) => !(l.medicine_id === id && l.sale_unit === unit))), [change]);

  const clear = useCallback(() => change(() => []), [change]);

  const value = useMemo<CartCtx>(() => {
    // a saved line can ask for more than is in stock now: the totals use what can be bought
    const buyable = lines.filter((l) => l.available !== false).map((l) => (l.max_qty > 0 && l.quantity > l.max_qty ? { ...l, quantity: l.max_qty } : l));
    return {
      lines,
      buyable,
      count: buyable.reduce((n, l) => n + l.quantity, 0),
      subtotal: buyable.reduce((n, l) => n + Math.round(Number(l.price) * 100) * l.quantity, 0) / 100,
      add,
      setQty,
      remove,
      clear,
      needsPrescription: buyable.some((l) => l.requires_prescription),
    };
  }, [lines, add, setQty, remove, clear]);

  return <Ctx.Provider value={value}>{children}</Ctx.Provider>;
}

export function useCart(): CartCtx {
  const v = useContext(Ctx);
  if (!v) throw new Error("useCart outside CartProvider");
  return v;
}

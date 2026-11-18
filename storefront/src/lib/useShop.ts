"use client";

import { useEffect, useState } from "react";
import { api } from "@/lib/api";
import type { ShopSettings } from "@/lib/types";

let cached: ShopSettings | null = null;

/** The shop settings (VAT mode, delivery fee...), fetched once per page load. */
export function useShop(): ShopSettings | null {
  const [shop, setShop] = useState<ShopSettings | null>(cached);

  useEffect(() => {
    if (cached) return;
    let current = true;
    api
      .get<ShopSettings>("settings")
      .then((s) => {
        cached = s;
        if (current) setShop(s);
      })
      .catch(() => {});
    return () => {
      current = false;
    };
  }, []);

  return shop;
}

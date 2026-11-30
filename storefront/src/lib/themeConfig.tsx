"use client";

import { createContext, useContext } from "react";
import type { CfgImage } from "./types";
import type { PlaceholderKey } from "./placeholder";

/** The look settings the pages need besides the CSS variables: the chosen Lottie animation (or "none") and any replacement placeholder pictures. Set once by the layout. */
const Ctx = createContext<{ animation: string; placeholders?: Partial<Record<PlaceholderKey, CfgImage>> }>({ animation: "none" });

export const ThemeConfigProvider = Ctx.Provider;
export const useThemeConfig = () => useContext(Ctx);

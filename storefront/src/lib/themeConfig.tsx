"use client";

import { createContext, useContext } from "react";

/** The look settings the pages need besides the CSS variables: which Lottie animation the shop chose (or "none"). Set once by the layout. */
const Ctx = createContext<{ animation: string }>({ animation: "none" });

export const ThemeConfigProvider = Ctx.Provider;
export const useThemeConfig = () => useContext(Ctx);

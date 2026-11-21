"use client";

import { useCallback, useEffect, useState } from "react";
import { toast } from "sonner";
import { api } from "@/lib/api";
import { describeError } from "@/lib/useResource";

export interface DirectorySettings {
  enabled: boolean;
  show_prices: boolean;
  verified: boolean;
  interim_info_only: boolean;
  title_en: string;
  title_bn: string;
  intro_en: string;
  intro_bn: string;
  disclaimer_en: string;
  disclaimer_bn: string;
  hero_image: string | null;
  sections: Record<string, boolean>;
}

export interface DirectoryCounts {
  total: number;
  visible: number;
  controlled: number;
  held_by_gate: number;
  held_by_screen: number;
}

export interface DirectoryState {
  settings: DirectorySettings;
  counts: DirectoryCounts;
  states: {
    directory: { enabled: boolean; verified: boolean; interim_info_only: boolean; show_prices: boolean };
    ordering_gate: { active: boolean; held: number };
    controlled_list: { official_loaded: boolean; entries: number; official_entries: number };
  };
  interim_screen: { title: string; source: string; compiled_on: string; note: string; terms: number };
}

/** The directory settings, the three states and the counts (Admin only). `save` returns the field errors when the server refused. */
export function useDirectory(enabled = true) {
  const [state, setState] = useState<DirectoryState | null>(null);
  const [saving, setSaving] = useState(false);

  const reload = useCallback(async () => {
    try {
      setState(await api.get<DirectoryState>("/api/directory/settings"));
    } catch (e) {
      toast.error(describeError(e).message);
    }
  }, []);

  useEffect(() => {
    if (!enabled) return;
    const id = setTimeout(reload, 0);
    return () => clearTimeout(id);
  }, [reload, enabled]);

  async function save(part: Partial<DirectorySettings>): Promise<Record<string, string> | null> {
    setSaving(true);
    try {
      setState(await api.put<DirectoryState>("/api/directory/settings", part));
      return null;
    } catch (e) {
      const d = describeError(e);
      toast.error(d.message);
      return d.fields ?? {};
    } finally {
      setSaving(false);
    }
  }

  return { state, reload, save, saving };
}

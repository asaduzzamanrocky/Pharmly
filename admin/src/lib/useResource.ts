"use client";

import { useCallback, useEffect, useRef, useState } from "react";
import { api, ApiError, Paginated } from "@/lib/api";

type Filters = Record<string, string | number | boolean | null | undefined>;

/**
 * Loads a paginated list from the API with search, filters and paging.
 * Search is debounced so we don't hit the API on every key press.
 */
export function usePaginated<T>(endpoint: string, perPage = 10, filters: Filters = {}) {
  const [search, setSearchRaw] = useState("");
  const [debounced, setDebounced] = useState("");
  const [page, setPage] = useState(1);
  const [data, setData] = useState<Paginated<T> | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const filterKey = JSON.stringify(filters);
  const requestId = useRef(0);

  useEffect(() => {
    const t = setTimeout(() => setDebounced(search.trim()), 300);
    return () => clearTimeout(t);
  }, [search]);

  const load = useCallback(async () => {
    const id = ++requestId.current;
    setLoading(true);
    setError(null);
    try {
      const res = await api.get<Paginated<T>>(endpoint, {
        ...JSON.parse(filterKey),
        search: debounced,
        page,
        per_page: perPage,
      });
      if (id !== requestId.current) return; // a newer request finished first
      // If we deleted the last row on a page, step back a page.
      if (res.data.length === 0 && res.current_page > 1 && res.current_page > res.last_page) {
        setPage(res.last_page);
        return;
      }
      setData(res);
    } catch (e) {
      if (id !== requestId.current) return;
      setError(e instanceof ApiError ? e.message : "Failed to load data.");
    } finally {
      if (id === requestId.current) setLoading(false);
    }
  }, [endpoint, debounced, page, perPage, filterKey]);

  useEffect(() => {
    // Run after render (not synchronously inside the effect).
    const t = setTimeout(load, 0);
    return () => clearTimeout(t);
  }, [load]);

  const setSearch = (value: string) => {
    setSearchRaw(value);
    setPage(1);
  };

  return {
    items: data?.data ?? [],
    meta: data,
    search,
    setSearch,
    page,
    setPage,
    loading,
    error,
    reload: load,
  };
}

/** Loads a full (non-paginated) list for dropdowns, e.g. brands or units. */
export function useOptions<T>(endpoint: string) {
  const [options, setOptions] = useState<T[]>([]);

  const load = useCallback(async () => {
    try {
      setOptions(await api.get<T[]>(endpoint, { all: 1 }));
    } catch {
      setOptions([]);
    }
  }, [endpoint]);

  useEffect(() => {
    const t = setTimeout(load, 0);
    return () => clearTimeout(t);
  }, [load]);

  return { options, reload: load };
}

/** Turns an API error into a toast-friendly message and per-field errors. */
export function describeError(e: unknown): { message: string; fields: Record<string, string> } {
  if (e instanceof ApiError) {
    const fields: Record<string, string> = {};
    for (const [k, v] of Object.entries(e.errors)) fields[k] = v[0];
    if (e.status === 403) return { message: "You don't have permission to do that.", fields };
    return { message: e.message, fields };
  }
  return { message: "Something went wrong.", fields: {} };
}

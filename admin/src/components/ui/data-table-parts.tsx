"use client";

import { ChevronLeft, ChevronRight, Loader2, Search } from "lucide-react";
import { cn } from "@/lib/utils";
import type { Paginated } from "@/lib/api";

/** Search box in the template's toolbar style. */
export function SearchBox({
  value,
  onChange,
  placeholder,
}: {
  value: string;
  onChange: (v: string) => void;
  placeholder: string;
}) {
  return (
    <div className="relative flex-1">
      <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
      <input
        type="text"
        placeholder={placeholder}
        value={value}
        onChange={(e) => onChange(e.target.value)}
        className="w-full pl-9 pr-4 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all"
      />
    </div>
  );
}

/** Loading / error / empty row for a table. Returns null when there are rows. */
export function TableState({
  colSpan,
  loading,
  error,
  empty,
  emptyText,
  onRetry,
}: {
  colSpan: number;
  loading: boolean;
  error: string | null;
  empty: boolean;
  emptyText: string;
  onRetry: () => void;
}) {
  if (error) {
    return (
      <tr>
        <td colSpan={colSpan} className="px-5 py-10 text-center">
          <p className="text-sm text-destructive">{error}</p>
          <button onClick={onRetry} className="mt-2 text-sm font-medium text-foreground underline">
            Try again
          </button>
        </td>
      </tr>
    );
  }
  if (loading && empty) {
    return (
      <tr>
        <td colSpan={colSpan} className="px-5 py-10 text-center">
          <Loader2 className="h-5 w-5 animate-spin text-muted-foreground inline" />
        </td>
      </tr>
    );
  }
  if (empty) {
    return (
      <tr>
        <td colSpan={colSpan} className="px-5 py-10 text-center text-sm text-muted-foreground">
          {emptyText}
        </td>
      </tr>
    );
  }
  return null;
}

/** Pagination footer in the template's style, driven by Laravel's paginator. */
export function Pagination<T>({
  meta,
  label,
  onPage,
}: {
  meta: Paginated<T> | null;
  label: string;
  onPage: (page: number) => void;
}) {
  if (!meta || meta.total === 0) return null;
  const { current_page: current, last_page: last } = meta;

  // Show at most 5 page buttons around the current page.
  const start = Math.max(1, Math.min(current - 2, last - 4));
  const pages = Array.from({ length: Math.min(5, last) }, (_, i) => start + i);

  return (
    <div className="flex flex-col sm:flex-row items-center justify-between gap-3 px-5 py-3 border-t border-border">
      <p className="text-sm text-muted-foreground">
        Showing {meta.from ?? 0} to {meta.to ?? 0} of {meta.total} {label}
      </p>
      <div className="flex items-center gap-1">
        <button
          onClick={() => onPage(Math.max(1, current - 1))}
          disabled={current === 1}
          className="p-2 rounded-lg hover:bg-muted disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
          aria-label="Previous page"
        >
          <ChevronLeft className="h-4 w-4" />
        </button>
        {pages.map((p) => (
          <button
            key={p}
            onClick={() => onPage(p)}
            className={cn(
              "w-8 h-8 rounded-lg text-sm font-medium transition-colors",
              current === p ? "bg-accent text-accent-foreground" : "hover:bg-muted text-foreground"
            )}
          >
            {p}
          </button>
        ))}
        <button
          onClick={() => onPage(Math.min(last, current + 1))}
          disabled={current === last}
          className="p-2 rounded-lg hover:bg-muted disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
          aria-label="Next page"
        >
          <ChevronRight className="h-4 w-4" />
        </button>
      </div>
    </div>
  );
}

/** Small red validation message under a form field. */
export function FieldError({ message }: { message?: string }) {
  if (!message) return null;
  return <p className="text-xs text-destructive mt-1">{message}</p>;
}

export const selectClass =
  "w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30";

export const thClass = "text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3";

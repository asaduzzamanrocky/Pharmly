"use client";

import { cn } from "@/lib/utils";
import { TrendingUp, TrendingDown, Minus } from "lucide-react";
import type { LucideIcon } from "lucide-react";
import { useLang } from "@/lib/i18n";

interface StatCardProps {
  title: string;
  value: string | number;
  icon: LucideIcon;
  change?: number;
  changeLabel?: string;
  /** A short line under the value when there is no percentage change to show. */
  hint?: string;
  iconColor?: string;
  iconBg?: string;
}

export default function StatCard({
  title,
  value,
  icon: Icon,
  change,
  changeLabel = "vs last month",
  hint,
  iconColor = "text-accent-foreground",
  iconBg = "bg-accent/15",
}: StatCardProps) {
  const { t } = useLang();
  const isPositive = change && change > 0;
  const isNegative = change && change < 0;
  const isNeutral = !change || change === 0;

  return (
    <div className="bg-card rounded-xl border border-border p-5 hover:shadow-sm transition-shadow">
      <div className="flex items-start justify-between">
        <div className="flex-1">
          <p className="text-sm font-medium text-muted-foreground">{t(title)}</p>
          <p className="text-2xl font-bold text-foreground mt-1">{value}</p>
        </div>
        <div
          className={cn(
            "flex items-center justify-center w-11 h-11 rounded-xl",
            iconBg
          )}
        >
          <Icon className={cn("h-5 w-5", iconColor)} />
        </div>
      </div>
      {change === undefined && hint && <p className="text-xs text-muted-foreground mt-3">{hint}</p>}
      {change !== undefined && (
        <div className="flex items-center gap-1.5 mt-3">
          {isPositive && (
            <TrendingUp className="h-3.5 w-3.5 text-success" />
          )}
          {isNegative && (
            <TrendingDown className="h-3.5 w-3.5 text-destructive" />
          )}
          {isNeutral && <Minus className="h-3.5 w-3.5 text-muted-foreground" />}
          <span
            className={cn(
              "text-xs font-medium",
              isPositive && "text-success",
              isNegative && "text-destructive",
              isNeutral && "text-muted-foreground"
            )}
          >
            {isPositive && "+"}
            {change}%
          </span>
          <span className="text-xs text-muted-foreground">{changeLabel}</span>
        </div>
      )}
    </div>
  );
}

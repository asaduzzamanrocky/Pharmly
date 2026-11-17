"use client";

import {
  AreaChart,
  Area,
  XAxis,
  YAxis,
  CartesianGrid,
  Tooltip,
  ResponsiveContainer,
  Legend,
} from "recharts";
import { useState } from "react";
import { cn } from "@/lib/utils";
import { useTheme } from "@/components/providers/ThemeProvider";

interface ChartData {
  month: string;
  sales: number;
  purchases: number;
}

interface SalesChartProps {
  data: ChartData[];
}

const periods = ["Daily", "Weekly", "Monthly", "Yearly"];

export default function SalesChart({ data }: SalesChartProps) {
  const [activePeriod, setActivePeriod] = useState("Monthly");
  const { theme } = useTheme();
  const isDark = theme === "dark";

  return (
    <div className="bg-card rounded-xl border border-border p-4 sm:p-5">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4 sm:mb-6">
        <div>
          <h3 className="font-semibold text-foreground">
            Sales & Purchase Overview
          </h3>
          <p className="text-sm text-muted-foreground mt-0.5">
            Revenue and expenditure comparison
          </p>
        </div>
        <div className="flex items-center gap-1 bg-muted rounded-lg p-1">
          {periods.map((period) => (
            <button
              key={period}
              onClick={() => setActivePeriod(period)}
              className={cn(
                "px-2 sm:px-3 py-1.5 text-xs font-medium rounded-md transition-all",
                activePeriod === period
                  ? "bg-card text-foreground shadow-sm"
                  : "text-muted-foreground hover:text-foreground"
              )}
            >
              {period}
            </button>
          ))}
        </div>
      </div>
      <div className="h-64 sm:h-72">
        <ResponsiveContainer width="100%" height="100%">
          <AreaChart data={data} margin={{ top: 5, right: 10, left: -10, bottom: 0 }}>
            <defs>
              <linearGradient id="colorSales" x1="0" y1="0" x2="0" y2="1">
                <stop offset="5%" stopColor="#C9F15A" stopOpacity={0.3} />
                <stop offset="95%" stopColor="#C9F15A" stopOpacity={0} />
              </linearGradient>
              <linearGradient id="colorPurchases" x1="0" y1="0" x2="0" y2="1">
                <stop offset="5%" stopColor={isDark ? "#60A5FA" : "#003032"} stopOpacity={0.15} />
                <stop offset="95%" stopColor={isDark ? "#60A5FA" : "#003032"} stopOpacity={0} />
              </linearGradient>
            </defs>
            <CartesianGrid strokeDasharray="3 3" stroke={isDark ? "#253031" : "#E8ECEB"} />
            <XAxis
              dataKey="month"
              tick={{ fontSize: 12, fill: isDark ? "#8A9BA0" : "#7A8998" }}
              tickLine={false}
              axisLine={{ stroke: isDark ? "#253031" : "#E8ECEB" }}
            />
            <YAxis
              tick={{ fontSize: 12, fill: isDark ? "#8A9BA0" : "#7A8998" }}
              tickLine={false}
              axisLine={false}
              tickFormatter={(value) =>
                `$${(value / 1000).toFixed(0)}k`
              }
            />
            <Tooltip
              contentStyle={{
                backgroundColor: isDark ? "#161E1F" : "#fff",
                border: `1px solid ${isDark ? "#253031" : "#E8ECEB"}`,
                borderRadius: "8px",
                fontSize: "12px",
                color: isDark ? "#E8ECEB" : "#172B2C",
              }}
              formatter={(value) => [`$${Number(value).toLocaleString()}`, ""]}
            />
            <Legend />
            <Area
              type="monotone"
              dataKey="sales"
              name="Sales Revenue"
              stroke="#C9F15A"
              strokeWidth={2}
              fillOpacity={1}
              fill="url(#colorSales)"
            />
            <Area
              type="monotone"
              dataKey="purchases"
              name="Purchase Expenditure"
              stroke={isDark ? "#60A5FA" : "#003032"}
              strokeWidth={2}
              fillOpacity={1}
              fill="url(#colorPurchases)"
            />
          </AreaChart>
        </ResponsiveContainer>
      </div>
    </div>
  );
}

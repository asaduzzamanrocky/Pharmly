"use client";

import {
  PieChart,
  Pie,
  Cell,
  ResponsiveContainer,
  Tooltip,
  Legend,
} from "recharts";
import { useTheme } from "@/components/providers/ThemeProvider";

interface CategoryData {
  category: string;
  value: number;
}

interface InventoryChartProps {
  data: CategoryData[];
}

const COLORS = ["#C9F15A", "#2DBE68", "#3B82F6", "#F59E0B", "#EF4444", "#8B5CF6"];

export default function InventoryChart({ data }: InventoryChartProps) {
  const { theme } = useTheme();
  const isDark = theme === "dark";

  return (
    <div className="bg-card rounded-xl border border-border p-4 sm:p-5">
      <div className="mb-4 sm:mb-6">
        <h3 className="font-semibold text-foreground">Inventory by Category</h3>
        <p className="text-sm text-muted-foreground mt-0.5">
          Product distribution across categories
        </p>
      </div>
      <div className="h-56 sm:h-64">
        <ResponsiveContainer width="100%" height="100%">
          <PieChart>
            <Pie
              data={data}
              cx="50%"
              cy="50%"
              innerRadius={50}
              outerRadius={80}
              paddingAngle={3}
              dataKey="value"
            >
              {data.map((_, index) => (
                <Cell
                  key={`cell-${index}`}
                  fill={COLORS[index % COLORS.length]}
                />
              ))}
            </Pie>
            <Tooltip
              contentStyle={{
                backgroundColor: isDark ? "#161E1F" : "#fff",
                border: `1px solid ${isDark ? "#253031" : "#E8ECEB"}`,
                borderRadius: "8px",
                fontSize: "12px",
                color: isDark ? "#E8ECEB" : "#172B2C",
              }}
              formatter={(value) => [`${value} products`, ""]}
            />
            <Legend
              verticalAlign="bottom"
              height={36}
              iconType="circle"
              iconSize={8}
              formatter={(value) => (
                <span className="text-xs text-foreground">{value}</span>
              )}
            />
          </PieChart>
        </ResponsiveContainer>
      </div>
    </div>
  );
}

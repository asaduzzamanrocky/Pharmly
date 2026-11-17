import Image from "next/image";
import { cn, formatCurrency } from "@/lib/utils";

interface Medicine {
  id: string;
  name: string;
  category: string;
  unitsSold: number;
  revenue: number;
  stock: number;
  image: string;
}

interface TopSellingMedicinesProps {
  medicines: Medicine[];
}

export default function TopSellingMedicines({
  medicines,
}: TopSellingMedicinesProps) {
  return (
    <div className="bg-card rounded-xl border border-border overflow-hidden">
      <div className="px-5 py-4 border-b border-border">
        <h3 className="font-semibold text-foreground">Top Selling Medicines</h3>
        <p className="text-sm text-muted-foreground mt-0.5">
          Best performers this month
        </p>
      </div>
      <div className="divide-y divide-border">
        {medicines.map((med, index) => (
          <div
            key={med.id}
            className="flex items-center gap-3 sm:gap-4 px-4 sm:px-5 py-3.5 hover:bg-muted/30 transition-colors"
          >
            <span className="text-xs font-medium text-muted-foreground w-5 shrink-0">
              #{index + 1}
            </span>
            <div className="w-10 h-10 rounded-lg bg-muted/50 flex items-center justify-center shrink-0 overflow-hidden">
              <Image
                src={med.image}
                alt={med.name}
                width={40}
                height={40}
                className="w-full h-full object-contain"
              />
            </div>
            <div className="flex-1 min-w-0">
              <p className="text-sm font-medium text-foreground truncate">
                {med.name}
              </p>
              <p className="text-xs text-muted-foreground">{med.category}</p>
            </div>
            <div className="text-right shrink-0">
              <p className="text-sm font-semibold text-foreground">
                {formatCurrency(med.revenue)}
              </p>
              <p className="text-xs text-muted-foreground">
                {med.unitsSold} units
              </p>
            </div>
            <div className="shrink-0">
              <span
                className={cn(
                  "inline-flex items-center px-2 py-0.5 rounded text-xs font-medium",
                  med.stock > 50
                    ? "bg-success/10 text-success"
                    : med.stock > 10
                    ? "bg-warning/10 text-warning"
                    : "bg-destructive/10 text-destructive"
                )}
              >
                {med.stock} left
              </span>
            </div>
          </div>
        ))}
      </div>
    </div>
  );
}

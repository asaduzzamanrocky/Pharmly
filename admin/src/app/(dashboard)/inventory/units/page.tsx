"use client";

import SimpleCrudPage from "@/components/catalog/SimpleCrudPage";
import type { Unit } from "@/lib/api";

export default function UnitsPage() {
  return (
    <SimpleCrudPage<Unit & Record<string, unknown>>
      title="Units"
      description="Units medicines are sold in"
      singular="Unit"
      plural="Units"
      endpoint="/api/units"
      searchPlaceholder="Search units..."
      columns={[
        { header: "Unit", render: (u) => <span className="font-medium">{u.name}</span> },
        { header: "Abbreviation", render: (u) => <span className="font-mono text-muted-foreground">{u.abbreviation}</span> },
      ]}
      fields={[
        { name: "name", label: "Unit Name", required: true, placeholder: "e.g. Tablet" },
        { name: "abbreviation", label: "Abbreviation", required: true, placeholder: "e.g. tab" },
      ]}
    />
  );
}

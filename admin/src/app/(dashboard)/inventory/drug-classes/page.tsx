"use client";

import SimpleCrudPage from "@/components/catalog/SimpleCrudPage";
import type { DrugClass } from "@/lib/api";

export default function DrugClassesPage() {
  return (
    <SimpleCrudPage<DrugClass & Record<string, unknown>>
      title="Drug Classes"
      description="Therapeutic groups. Generics in the same class are shown as information-only alternatives"
      singular="Drug Class"
      plural="Drug Classes"
      endpoint="/api/drug-classes"
      searchPlaceholder="Search drug classes..."
      columns={[
        { header: "Drug class", render: (c) => <span className="font-medium">{c.name}</span> },
        { header: "Generics", className: "hidden md:table-cell", render: (c) => c.generics_count ?? 0 },
      ]}
      fields={[{ name: "name", label: "Drug Class Name", required: true, placeholder: "e.g. Analgesic / Antipyretic", wide: true }]}
    />
  );
}

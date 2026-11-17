"use client";

import SimpleCrudPage from "@/components/catalog/SimpleCrudPage";
import type { DrugClass, Generic } from "@/lib/api";
import { useOptions } from "@/lib/useResource";

export default function GenericsPage() {
  const classes = useOptions<DrugClass>("/api/drug-classes");

  return (
    <SimpleCrudPage<Generic & Record<string, unknown>>
      title="Generics"
      description="Active ingredients. Medicines with the same generic are offered as substitutes at the POS"
      singular="Generic"
      plural="Generics"
      endpoint="/api/generics"
      searchPlaceholder="Search generics..."
      columns={[
        { header: "Generic", render: (g) => <span className="font-medium">{g.name}</span> },
        {
          header: "Drug class",
          render: (g) =>
            g.drug_class ? (
              g.drug_class.name
            ) : (
              <span className="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-medium bg-warning/10 text-warning border border-warning/20">
                Not assigned
              </span>
            ),
        },
        { header: "Medicines", className: "hidden md:table-cell", render: (g) => g.medicines_count ?? 0 },
      ]}
      fields={[
        { name: "name", label: "Generic Name", required: true, placeholder: "e.g. Paracetamol", wide: true },
        {
          name: "drug_class_id",
          label: "Drug Class",
          type: "select",
          wide: true,
          options: classes.options.map((c) => ({ value: String(c.id), label: c.name })),
        },
      ]}
    />
  );
}

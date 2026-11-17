"use client";

import SimpleCrudPage from "@/components/catalog/SimpleCrudPage";
import type { Brand } from "@/lib/api";

export default function BrandsPage() {
  return (
    <SimpleCrudPage<Brand & Record<string, unknown>>
      title="Brands"
      description="Manage medicine brands and manufacturers"
      singular="Brand"
      plural="Brands"
      endpoint="/api/brands"
      searchPlaceholder="Search brands..."
      columns={[
        {
          header: "Brand",
          render: (b) => (
            <div className="flex items-center gap-3">
              <div className="w-9 h-9 rounded-lg bg-accent/15 flex items-center justify-center text-sm font-semibold text-accent-foreground shrink-0">
                {b.name.charAt(0).toUpperCase()}
              </div>
              <span className="font-medium">{b.name}</span>
            </div>
          ),
        },
        { header: "Country", className: "hidden md:table-cell", render: (b) => b.country_of_origin || "—" },
      ]}
      fields={[
        { name: "name", label: "Brand Name", required: true, placeholder: "e.g. Square Pharmaceuticals", wide: true },
        { name: "country_of_origin", label: "Country of Origin", placeholder: "e.g. Bangladesh", wide: true },
      ]}
    />
  );
}

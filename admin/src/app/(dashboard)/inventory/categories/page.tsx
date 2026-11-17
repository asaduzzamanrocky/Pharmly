"use client";

import SimpleCrudPage from "@/components/catalog/SimpleCrudPage";
import type { Category } from "@/lib/api";
import { useOptions } from "@/lib/useResource";

export default function CategoriesPage() {
  const parents = useOptions<Category>("/api/categories");

  return (
    <SimpleCrudPage<Category & Record<string, unknown>>
      title="Categories"
      description="Organise medicines into categories"
      singular="Category"
      plural="Categories"
      endpoint="/api/categories"
      searchPlaceholder="Search categories..."
      onChanged={parents.reload}
      columns={[
        { header: "Category", render: (c) => <span className="font-medium">{c.name}</span> },
        { header: "Parent", className: "hidden md:table-cell", render: (c) => c.parent?.name || "—" },
      ]}
      fields={[
        { name: "name", label: "Category Name", required: true, placeholder: "e.g. Pain Relief", wide: true },
        {
          name: "parent_id",
          label: "Parent Category",
          type: "select",
          wide: true,
          options: parents.options.map((p) => ({ value: String(p.id), label: p.name })),
        },
      ]}
    />
  );
}

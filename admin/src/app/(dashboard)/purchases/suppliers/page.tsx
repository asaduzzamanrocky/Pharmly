"use client";

import SimpleCrudPage from "@/components/catalog/SimpleCrudPage";
import type { Supplier } from "@/lib/api";
import { cn } from "@/lib/utils";

export default function SuppliersPage() {
  return (
    <SimpleCrudPage<Supplier & Record<string, unknown>>
      title="Suppliers"
      description="Companies and distributors you buy from"
      singular="Supplier"
      plural="Suppliers"
      endpoint="/api/suppliers"
      searchPlaceholder="Search by name, contact person, phone or email..."
      columns={[
        {
          header: "Supplier",
          render: (s) => (
            <div>
              <p className="font-medium">{s.name}</p>
              <p className="text-xs text-muted-foreground">{s.contact_person || "—"}</p>
            </div>
          ),
        },
        {
          header: "Contact",
          className: "hidden md:table-cell",
          render: (s) => (
            <div>
              <p>{s.phone || "—"}</p>
              <p className="text-xs text-muted-foreground">{s.email || ""}</p>
            </div>
          ),
        },
        {
          header: "Status",
          render: (s) => (
            <span
              className={cn(
                "inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border",
                s.is_active
                  ? "bg-success/10 text-success border-success/20"
                  : "bg-muted text-muted-foreground border-border"
              )}
            >
              {s.is_active ? "Active" : "Inactive"}
            </span>
          ),
        },
      ]}
      fields={[
        { name: "name", label: "Supplier Name", required: true, placeholder: "e.g. Dhaka Medical Supply", wide: true },
        { name: "contact_person", label: "Contact Person" },
        { name: "phone", label: "Phone", type: "tel", placeholder: "+8801XXXXXXXXX" },
        { name: "email", label: "Email", type: "email", wide: true },
        { name: "address", label: "Address", type: "textarea" },
        { name: "is_active", label: "Active supplier", type: "checkbox", defaultValue: true },
      ]}
    />
  );
}

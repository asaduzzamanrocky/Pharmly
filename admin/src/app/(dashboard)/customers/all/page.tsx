"use client";

import SimpleCrudPage from "@/components/catalog/SimpleCrudPage";
import type { Customer } from "@/lib/api";

export default function CustomersPage() {
  return (
    <SimpleCrudPage<Customer & Record<string, unknown>>
      title="Customers"
      description="People you sell to. The phone number identifies a customer"
      singular="Customer"
      plural="Customers"
      endpoint="/api/customers"
      searchPlaceholder="Search by name or phone..."
      columns={[
        { header: "Customer", render: (c) => <span className="font-medium">{c.name}</span> },
        { header: "Phone", render: (c) => c.phone },
        { header: "Address", className: "hidden md:table-cell", render: (c) => c.address || "-" },
        { header: "Sales", className: "hidden md:table-cell", render: (c) => c.sales_count ?? 0 },
      ]}
      fields={[
        { name: "name", label: "Full Name", required: true, placeholder: "e.g. Karim Uddin", wide: true },
        { name: "phone", label: "Phone", type: "tel", required: true, placeholder: "01712345678", wide: true },
        { name: "address", label: "Address", placeholder: "e.g. House 5, Road 3, Mirpur", wide: true },
      ]}
    />
  );
}

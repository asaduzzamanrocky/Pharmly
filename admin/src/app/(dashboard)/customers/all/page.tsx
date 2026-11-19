"use client";

import SimpleCrudPage from "@/components/catalog/SimpleCrudPage";
import { useAuth } from "@/components/providers/AuthProvider";
import type { Customer } from "@/lib/api";

import { useLang } from "@/lib/i18n";
export default function CustomersPage() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const isAdmin = hasRole("Admin");

  return (
    <SimpleCrudPage<Customer & Record<string, unknown>>
      title={t("Customers")}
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
        {
          header: "Credit",
          className: "hidden md:table-cell",
          render: (c) =>
            c.credit?.enabled ? (
              <span className="text-xs">
                {t("limit ৳{effective_limit}", { effective_limit: c.credit.effective_limit })}
                <br />
                <span className="text-muted-foreground">
                  {t("owes ৳{owed} · left ৳{remaining}", { owed: c.credit.owed, remaining: c.credit.remaining })}
                </span>
              </span>
            ) : (
              <span className="text-xs text-muted-foreground">{t("not limited")}</span>
            ),
        },
      ]}
      fields={[
        { name: "name", label: "Full Name", required: true, placeholder: "e.g. Karim Uddin", wide: true },
        { name: "phone", label: "Phone", type: "tel", required: true, placeholder: "01712345678", wide: true },
        { name: "address", label: "Address", placeholder: "e.g. House 5, Road 3, Mirpur", wide: true },
        // Only an Admin sees (and can change) the credit limit; everyone else sees the figures in the Credit column.
        ...(isAdmin
          ? [
              {
                name: "credit_limit",
                label: "Credit limit (৳)",
                type: "number" as const,
                step: "0.01",
                defaultValue: "0",
                wide: true,
                hint: "How much this customer may owe on account (baki khata). 0 = use the shop default. Only used when credit limits are switched on in Settings > Business.",
              },
            ]
          : []),
      ]}
    />
  );
}

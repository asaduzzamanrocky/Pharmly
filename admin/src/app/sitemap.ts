import type { MetadataRoute } from "next";

const BASE_URL = "https://pharmaly.com";

export default function sitemap(): MetadataRoute.Sitemap {
  const now = new Date();

  const staticPages = [
    { url: BASE_URL, lastModified: now, changeFrequency: "monthly" as const, priority: 1.0 },
    { url: `${BASE_URL}/login`, lastModified: now, changeFrequency: "monthly" as const, priority: 0.8 },
    { url: `${BASE_URL}/register`, lastModified: now, changeFrequency: "monthly" as const, priority: 0.7 },
    { url: `${BASE_URL}/forgot-password`, lastModified: now, changeFrequency: "yearly" as const, priority: 0.3 },
  ];

  const dashboardPages = [
    "/dashboard",
    "/inventory/medicines",
    "/inventory/categories",
    "/inventory/brands",
    "/inventory/units",
    "/inventory/batches",
    "/inventory/stock",
    "/inventory/expiry",
    "/inventory/adjustments",
    "/inventory/transfers",
    "/inventory/barcodes",
    "/sales/pos",
    "/sales/all",
    "/sales/returns",
    "/sales/invoices",
    "/sales/quotations",
    "/purchases/orders",
    "/purchases/all",
    "/purchases/returns",
    "/purchases/suppliers",
    "/purchases/goods-received",
    "/customers/all",
    "/customers/groups",
    "/customers/transactions",
    "/prescriptions/all",
    "/prescriptions/details",
    "/prescriptions/history",
    "/finance/payments",
    "/finance/expenses",
    "/finance/income",
    "/finance/cash-register",
    "/finance/transactions",
    "/reports/sales",
    "/reports/purchases",
    "/reports/inventory",
    "/reports/expiry",
    "/reports/profit-loss",
    "/reports/tax",
    "/reports/customers",
    "/staff/members",
    "/staff/roles",
    "/staff/permissions",
    "/notifications",
    "/settings/general",
    "/settings/profile",
    "/settings/business",
    "/settings/payment",
    "/settings/invoice",
    "/settings/security",
    "/settings/appearance",
    "/settings/notifications",
    "/settings/tax",
    "/help",
    "/profile",
  ];

  const dashboardSitemap: MetadataRoute.Sitemap = dashboardPages.map((path) => ({
    url: `${BASE_URL}${path}`,
    lastModified: now,
    changeFrequency: "weekly" as const,
    priority: 0.6,
  }));

  return [...staticPages, ...dashboardSitemap];
}

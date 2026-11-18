"use client";

import ReportView from "@/components/reports/ReportView";

export default function Page() {
  return <ReportView report="vat" title="Tax (VAT) Reports" intro="Output VAT per rate from counter sales and delivered online orders, less VAT on returns." dates />;
}

"use client";

import ReportView from "@/components/reports/ReportView";

export default function Page() {
  return <ReportView report="customer-dues" title="Customer Reports: Dues" intro="Customers who owe the shop money (baki khata)." />;
}

"use client";

import ReportView from "@/components/reports/ReportView";

export default function Page() {
  return <ReportView report="purchases" title="Purchase Reports" intro="Deliveries received from each supplier, less credits for returned stock." dates />;
}

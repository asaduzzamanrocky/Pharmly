"use client";

import ReportView from "@/components/reports/ReportView";

export default function Page() {
  return <ReportView report="expiry" title="Expiry Reports" intro="Batches that have expired or will expire soon, with their value." days roles={["Admin", "Manager", "Pharmacist"]} />;
}

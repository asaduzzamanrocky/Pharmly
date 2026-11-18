"use client";

import ReportView from "@/components/reports/ReportView";

export default function Page() {
  return <ReportView report="stock-value" title="Inventory Reports" intro="What the stock on the shelves is worth, at cost and at selling price." roles={["Admin", "Manager", "Pharmacist"]} />;
}

"use client";

import ReportView from "@/components/reports/ReportView";

export default function Page() {
  return <ReportView report="profit-loss" title="Profit & Loss" intro="Revenue minus the cost of goods and expenses for a period." dates />;
}

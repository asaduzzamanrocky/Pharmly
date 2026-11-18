"use client";

import ReportView from "@/components/reports/ReportView";

export default function Page() {
  return <ReportView report="sales" title="Sales Reports" intro="What was sold, by day, cashier, payment method or medicine. Counter sales only; online orders are in Profit and loss." dates groupBy />;
}

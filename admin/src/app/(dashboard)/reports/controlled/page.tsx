"use client";

import ReportView from "@/components/reports/ReportView";

export default function Page() {
  return <ReportView report="controlled-register" title="Controlled Drug Register Report" intro="Every controlled medicine sold, with patient and doctor, for DGDA inspection. Download as Excel or PDF." dates roles={["Admin", "Manager", "Pharmacist"]} />;
}

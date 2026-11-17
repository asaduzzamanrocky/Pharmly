"use client";

import { useState } from "react";
import { cn, formatDate, formatCurrency } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from "@/components/ui/dialog";
import { toast } from "sonner";
import { ArrowLeft, Printer, Download, FileText, User, Stethoscope, Calendar, Pill, CheckCircle, Clock, Receipt, FileSpreadsheet } from "lucide-react";
import Link from "next/link";

interface PrescriptionMedicine {
  id: string;
  name: string;
  dosage: string;
  frequency: string;
  duration: string;
  quantity: number;
  dispensed: boolean;
  price: number;
}

const initialMedicines: PrescriptionMedicine[] = [
  { id: "1", name: "Amoxicillin 500mg", dosage: "500mg", frequency: "3 times daily", duration: "7 days", quantity: 21, dispensed: true, price: 12.99 },
  { id: "2", name: "Omeprazole 20mg", dosage: "20mg", frequency: "Once daily (morning)", duration: "14 days", quantity: 14, dispensed: true, price: 18.50 },
  { id: "3", name: "Paracetamol 500mg", dosage: "500mg", frequency: "As needed", duration: "N/A", quantity: 10, dispensed: false, price: 5.99 },
];

const prescriptionDetails = {
  prescriptionNumber: "RX-2024-001",
  patientName: "John Smith",
  patientId: "CUS-001",
  patientPhone: "+1-555-1001",
  patientAge: 45,
  patientGender: "Male",
  doctorName: "Dr. Sarah Chen",
  doctorSpecialty: "General Physician",
  hospital: "City General Hospital",
  issueDate: "2024-12-15",
  validUntil: "2025-01-14",
  status: "active",
  notes: "Take medicines after food. Avoid dairy products with antibiotics. Follow up in 2 weeks.",
};

function generatePrescriptionPrintHTML(rx: typeof prescriptionDetails, medicines: PrescriptionMedicine[], style: "modern" | "thermal"): string {
  const totalAmount = medicines.reduce((sum, m) => sum + m.price * m.quantity, 0);
  const dispensedCount = medicines.filter(m => m.dispensed).length;

  if (style === "modern") {
    return `<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Prescription ${rx.prescriptionNumber}</title>
<style>
  @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap');
  * { margin: 0; padding: 0; box-sizing: border-box; }
  body { font-family: 'Plus Jakarta Sans', 'Segoe UI', system-ui, sans-serif; color: #1e293b; background: #fff; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  .rx-wrapper { max-width: 700px; margin: 0 auto; padding: 40px; }

  /* Header */
  .header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 28px; padding-bottom: 20px; border-bottom: 3px solid #003032; }
  .brand { flex: 1; }
  .brand-icon { width: 48px; height: 48px; background: #003032; border-radius: 12px; display: flex; align-items: center; justify-content: center; margin-bottom: 12px; }
  .brand-icon svg { width: 28px; height: 28px; }
  .brand h1 { font-size: 26px; font-weight: 800; color: #003032; letter-spacing: -0.5px; }
  .brand p { font-size: 12px; color: #64748b; line-height: 1.6; margin-top: 4px; }
  .rx-badge { text-align: right; }
  .rx-badge .rx-label { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; color: #94a3b8; margin-bottom: 6px; }
  .rx-badge .rx-number { font-size: 22px; font-weight: 800; color: #003032; }
  .rx-badge .rx-date { font-size: 12px; color: #64748b; margin-top: 4px; }
  .rx-badge .status-badge { display: inline-block; padding: 4px 14px; border-radius: 20px; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.8px; color: #16a34a; background: #f0fdf4; border: 1.5px solid #bbf7d0; margin-top: 10px; }

  /* Info Grid */
  .info-section { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 28px; }
  .info-card { background: #f8fafc; border-radius: 12px; padding: 16px 20px; border: 1px solid #e2e8f0; }
  .info-card h3 { font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 1.5px; color: #003032; margin-bottom: 10px; padding-bottom: 8px; border-bottom: 2px solid #C9F15A; display: inline-block; }
  .info-card .row { display: flex; justify-content: space-between; align-items: center; padding: 4px 0; }
  .info-card .row .label { font-size: 11px; color: #94a3b8; font-weight: 500; }
  .info-card .row .value { font-size: 12px; font-weight: 600; color: #1e293b; }

  /* Table */
  .table-section { margin-bottom: 24px; }
  .table-section table { width: 100%; border-collapse: separate; border-spacing: 0; border-radius: 12px; overflow: hidden; border: 1px solid #e2e8f0; }
  .table-section thead th { background: #003032; color: #fff; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; padding: 12px 14px; text-align: left; }
  .table-section thead th:first-child { border-radius: 12px 0 0 0; }
  .table-section thead th:last-child { border-radius: 0 12px 0 0; }
  .table-section tbody tr:nth-child(even) { background: #f8fafc; }
  .table-section tbody td { padding: 10px 14px; font-size: 12px; border-bottom: 1px solid #f1f5f9; }
  .table-section tbody td:first-child { font-weight: 600; }
  .table-section tbody td:last-child { border-radius: 0 0 12px 0; }
  .table-section tbody tr:last-child td { border-bottom: none; }
  .dispensed { color: #16a34a; font-weight: 600; }
  .pending { color: #ca8a04; font-weight: 600; }

  /* Notes */
  .notes { background: linear-gradient(135deg, #003032 0%, #004d4f 100%); border-radius: 12px; padding: 20px 24px; margin-bottom: 24px; }
  .notes h4 { font-size: 10px; font-weight: 700; color: #C9F15A; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 8px; }
  .notes p { font-size: 12px; color: #cbd5e1; line-height: 1.6; }

  /* Totals */
  .totals { display: flex; justify-content: flex-end; margin-bottom: 24px; }
  .totals-box { width: 280px; background: #f8fafc; border-radius: 12px; padding: 20px; border: 1px solid #e2e8f0; }
  .totals-row { display: flex; justify-content: space-between; padding: 5px 0; }
  .totals-row .label { font-size: 12px; color: #64748b; }
  .totals-row .value { font-size: 12px; font-weight: 600; color: #1e293b; }
  .totals-divider { height: 1px; background: #e2e8f0; margin: 8px 0; }
  .totals-row.grand .label { font-size: 14px; font-weight: 700; color: #003032; }
  .totals-row.grand .value { font-size: 20px; font-weight: 800; color: #003032; }

  /* Doctor Signature */
  .signature { display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 24px; padding-top: 20px; border-top: 2px solid #e2e8f0; }
  .sig-block { text-align: center; }
  .sig-line { width: 180px; border-bottom: 1px solid #94a3b8; margin-bottom: 6px; padding-bottom: 40px; }
  .sig-label { font-size: 10px; color: #94a3b8; font-weight: 500; text-transform: uppercase; letter-spacing: 0.5px; }
  .sig-name { font-size: 12px; font-weight: 700; color: #1e293b; margin-top: 4px; }

  /* Footer */
  .footer { text-align: center; padding-top: 16px; border-top: 2px solid #e2e8f0; }
  .footer .thankyou { font-size: 14px; font-weight: 700; color: #003032; margin-bottom: 4px; }
  .footer .sub { font-size: 10px; color: #94a3b8; }

  @media print {
    body { background: #fff; }
    .rx-wrapper { padding: 20px; }
    @page { margin: 12mm; size: A4; }
    .notes { background: #003032 !important; -webkit-print-color-adjust: exact; }
    .info-card { background: #f8fafc !important; -webkit-print-color-adjust: exact; }
  }
</style>
</head>
<body>
<div class="rx-wrapper">
  <div class="header">
    <div class="brand">
      <div class="brand-icon">
        <svg viewBox="0 0 24 24" fill="none" stroke="#C9F15A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 12h6m-3-3v6m-7 4h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
      </div>
      <h1>PharmaLy</h1>
      <p>123 Health Street, Medical District<br>New York, NY 10001, United States</p>
      <p style="margin-top:6px;font-size:11px;color:#64748b;">Phone: +1 (555) 010-0100 &nbsp;|&nbsp; Email: info@pharmaly.com</p>
    </div>
    <div class="rx-badge">
      <div class="rx-label">Prescription</div>
      <div class="rx-number">${rx.prescriptionNumber}</div>
      <div class="rx-date">Issue: ${formatDate(rx.issueDate)}</div>
      <div class="rx-date">Valid Until: ${formatDate(rx.validUntil)}</div>
      <div class="status-badge">${rx.status.toUpperCase()}</div>
    </div>
  </div>

  <div class="info-section">
    <div class="info-card">
      <h3>Patient Information</h3>
      <div class="row"><span class="label">Name</span><span class="value">${rx.patientName}</span></div>
      <div class="row"><span class="label">Patient ID</span><span class="value">${rx.patientId}</span></div>
      <div class="row"><span class="label">Phone</span><span class="value">${rx.patientPhone}</span></div>
      <div class="row"><span class="label">Age / Gender</span><span class="value">${rx.patientAge} / ${rx.patientGender}</span></div>
    </div>
    <div class="info-card">
      <h3>Prescribing Doctor</h3>
      <div class="row"><span class="label">Doctor</span><span class="value">${rx.doctorName}</span></div>
      <div class="row"><span class="label">Specialty</span><span class="value">${rx.doctorSpecialty}</span></div>
      <div class="row"><span class="label">Hospital</span><span class="value">${rx.hospital}</span></div>
    </div>
  </div>

  <div class="table-section">
    <table>
      <thead>
        <tr>
          <th>#</th>
          <th>Medicine</th>
          <th>Dosage</th>
          <th>Frequency</th>
          <th>Duration</th>
          <th>Qty</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        ${medicines.map((m, i) => `<tr>
          <td>${i + 1}</td>
          <td>${m.name}</td>
          <td>${m.dosage}</td>
          <td>${m.frequency}</td>
          <td>${m.duration}</td>
          <td>${m.quantity}</td>
          <td class="${m.dispensed ? 'dispensed' : 'pending'}">${m.dispensed ? 'Dispensed' : 'Pending'}</td>
        </tr>`).join("")}
      </tbody>
    </table>
  </div>

  <div class="notes">
    <h4>Clinical Notes</h4>
    <p>${rx.notes}</p>
  </div>

  <div class="totals">
    <div class="totals-box">
      <div class="totals-row"><span class="label">Total Medicines</span><span class="value">${medicines.length}</span></div>
      <div class="totals-row"><span class="label">Dispensed</span><span class="value" style="color:#16a34a">${dispensedCount}</span></div>
      <div class="totals-row"><span class="label">Pending</span><span class="value" style="color:#ca8a04">${medicines.length - dispensedCount}</span></div>
      <div class="totals-divider"></div>
      <div class="totals-row grand"><span class="label">Total Amount</span><span class="value">$${totalAmount.toFixed(2)}</span></div>
    </div>
  </div>

  <div class="signature">
    <div class="sig-block">
      <div class="sig-line"></div>
      <div class="sig-label">Patient Signature</div>
      <div class="sig-name">${rx.patientName}</div>
    </div>
    <div class="sig-block">
      <div class="sig-line"></div>
      <div class="sig-label">Doctor's Signature</div>
      <div class="sig-name">${rx.doctorName}</div>
    </div>
  </div>

  <div class="footer">
    <p class="thankyou">PharmaLy Pharmacy</p>
    <p class="sub">For queries: info@pharmaly.com | +1 (555) 010-0100</p>
  </div>
</div>
<script>window.onload = function() { setTimeout(function(){ window.print(); }, 400); }</script>
</body>
</html>`;
  }

  // Thermal style
  return `<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Rx ${rx.prescriptionNumber}</title>
<style>
  @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap');
  * { margin: 0; padding: 0; box-sizing: border-box; }
  body { font-family: 'Plus Jakarta Sans', 'Courier New', monospace; color: #000; background: #fff; -webkit-print-color-adjust: exact; }
  .rx { width: 280px; margin: 0 auto; padding: 16px; }
  .center { text-align: center; }
  .bold { font-weight: bold; }
  .divider { border-top: 1px dashed #000; margin: 8px 0; }
  .divider-double { border-top: 2px solid #000; margin: 8px 0; }
  h1 { font-size: 18px; letter-spacing: 2px; margin-bottom: 2px; }
  .subtitle { font-size: 9px; color: #555; margin-bottom: 2px; }
  .row { display: flex; justify-content: space-between; font-size: 10px; padding: 2px 0; }
  .items-header { display: flex; justify-content: space-between; font-size: 9px; font-weight: bold; text-transform: uppercase; border-bottom: 1px solid #000; padding-bottom: 4px; margin: 6px 0 4px; }
  .item { font-size: 10px; padding: 3px 0; border-bottom: 1px dotted #ddd; }
  .item-name { font-weight: bold; }
  .item-detail { font-size: 9px; color: #555; }
  .total-row { display: flex; justify-content: space-between; font-size: 10px; padding: 2px 0; }
  .total-row.grand { font-size: 13px; font-weight: bold; border-top: 2px solid #000; padding-top: 4px; margin-top: 4px; }
  .footer { font-size: 8px; color: #666; margin-top: 8px; text-align: center; line-height: 1.5; }
  @media print {
    body { margin: 0; }
    .rx { padding: 8px; width: 80mm; }
    @page { margin: 5mm; size: 80mm auto; }
  }
</style>
</head>
<body>
<div class="rx">
  <div class="center">
    <h1 class="bold">PHARMALY</h1>
    <div class="subtitle">123 Health Street, Medical District, NY 10001</div>
    <div class="subtitle">Tel: +1 (555) 010-0100</div>
  </div>
  <div class="divider-double"></div>
  <div class="center bold" style="font-size:11px;">PRESCRIPTION</div>
  <div class="divider"></div>
  <div class="row"><span>Rx #:</span><span class="bold">${rx.prescriptionNumber}</span></div>
  <div class="row"><span>Date:</span><span>${formatDate(rx.issueDate)}</span></div>
  <div class="row"><span>Valid Until:</span><span>${formatDate(rx.validUntil)}</span></div>
  <div class="divider"></div>
  <div class="row"><span>Patient:</span><span>${rx.patientName}</span></div>
  <div class="row"><span>Doctor:</span><span>${rx.doctorName}</span></div>
  <div class="row"><span>Hospital:</span><span>${rx.hospital}</span></div>
  <div class="divider-double"></div>
  <div class="items-header">
    <span style="flex:1">MEDICINE</span>
    <span style="width:35px;text-align:center">QTY</span>
    <span style="width:55px;text-align:right">STATUS</span>
  </div>
  ${medicines.map(m => `<div class="item">
    <div class="item-name">${m.name}</div>
    <div class="item-detail">${m.dosage} | ${m.frequency} | ${m.duration}</div>
    <div class="item-detail">
      <span>Qty: ${m.quantity}</span>
      <span style="float:right;font-weight:bold">${m.dispensed ? 'DONE' : 'PENDING'}</span>
    </div>
  </div>`).join("")}
  <div class="divider-double"></div>
  <div class="center bold" style="font-size:10px;">NOTES</div>
  <div style="font-size:9px;color:#333;margin:4px 0;line-height:1.4;">${rx.notes}</div>
  <div class="divider-double"></div>
  <div class="total-row grand"><span>TOTAL:</span><span>$${totalAmount.toFixed(2)}</span></div>
  <div class="divider-double"></div>
  <div class="center" style="margin-top:16px;">
    <div style="width:140px;border-bottom:1px solid #000;margin:0 auto 4px;padding-bottom:30px;"></div>
    <div style="font-size:9px;color:#555;">Doctor's Signature</div>
    <div style="font-size:10px;font-weight:bold;">${rx.doctorName}</div>
  </div>
  <div class="footer">www.pharmaly.com</div>
</div>
<script>window.onload = function() { setTimeout(function(){ window.print(); }, 300); }</script>
</body>
</html>`;
}

export default function PrescriptionDetailsPage() {
  const rx = prescriptionDetails;
  const [medicines, setMedicines] = useState(initialMedicines);
  const [showPrintOptions, setShowPrintOptions] = useState(false);
  const [showPrintDialog, setShowPrintDialog] = useState(false);
  const [showDispenseConfirm, setShowDispenseConfirm] = useState(false);
  const [showDispensedToast, setShowDispensedToast] = useState(false);

  const totalAmount = medicines.reduce((sum, m) => sum + m.price * m.quantity, 0);
  const dispensedCount = medicines.filter(m => m.dispensed).length;
  const allDispensed = medicines.every(m => m.dispensed);

  const handlePrint = (style: "modern" | "thermal") => {
    setShowPrintDialog(false);
    const html = generatePrescriptionPrintHTML(rx, medicines, style);
    const width = style === "modern" ? 700 : 340;
    const printWindow = window.open("", "_blank", `width=${width},height=900`);
    if (printWindow) {
      printWindow.document.write(html);
      printWindow.document.close();
    }
  };

  const handleDownload = async (style: "modern" | "thermal") => {
    setShowPrintOptions(false);
    toast.info("Generating PDF...");

    const html2canvas = (await import("html2canvas")).default;
    const jsPDF = (await import("jspdf")).default;

    // Create a temporary container with the correct style content
    const container = document.createElement("div");
    container.style.position = "fixed";
    container.style.left = "-9999px";
    container.style.top = "0";
    container.style.background = "#fff";
    container.style.fontFamily = "'Plus Jakarta Sans', Arial, sans-serif";
    container.style.color = "#1e293b";

    if (style === "modern") {
      container.style.width = "700px";
      container.style.padding = "30px";
      container.innerHTML = `
        <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:24px;padding-bottom:18px;border-bottom:3px solid #003032">
          <div>
            <h1 style="font-size:24px;font-weight:800;color:#003032;margin:0">PharmaLy</h1>
            <p style="font-size:11px;color:#64748b;line-height:1.5;margin-top:4px">123 Health Street, Medical District<br>New York, NY 10001, United States<br>Phone: +1 (555) 010-0100 | Email: info@pharmaly.com</p>
          </div>
          <div style="text-align:right">
            <div style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:2px;color:#94a3b8">Prescription</div>
            <div style="font-size:20px;font-weight:800;color:#003032">${rx.prescriptionNumber}</div>
            <div style="font-size:11px;color:#64748b;margin-top:2px">Issue: ${formatDate(rx.issueDate)}</div>
            <div style="font-size:11px;color:#64748b;margin-top:2px">Valid Until: ${formatDate(rx.validUntil)}</div>
            <span style="display:inline-block;padding:3px 12px;border-radius:16px;font-size:10px;font-weight:700;color:#16a34a;background:#f0fdf4;border:1px solid #bbf7d0;margin-top:6px">${rx.status.toUpperCase()}</span>
          </div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:20px">
          <div style="background:#f8fafc;border-radius:10px;padding:14px 16px;border:1px solid #e2e8f0">
            <h3 style="font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:1.5px;color:#003032;margin-bottom:8px;padding-bottom:6px;border-bottom:2px solid #C9F15A;display:inline-block">Patient Information</h3>
            <div style="display:flex;justify-content:space-between;padding:3px 0;font-size:11px"><span style="color:#94a3b8">Name</span><span style="font-weight:600">${rx.patientName}</span></div>
            <div style="display:flex;justify-content:space-between;padding:3px 0;font-size:11px"><span style="color:#94a3b8">Patient ID</span><span style="font-weight:600">${rx.patientId}</span></div>
            <div style="display:flex;justify-content:space-between;padding:3px 0;font-size:11px"><span style="color:#94a3b8">Phone</span><span style="font-weight:600">${rx.patientPhone}</span></div>
            <div style="display:flex;justify-content:space-between;padding:3px 0;font-size:11px"><span style="color:#94a3b8">Age / Gender</span><span style="font-weight:600">${rx.patientAge} / ${rx.patientGender}</span></div>
          </div>
          <div style="background:#f8fafc;border-radius:10px;padding:14px 16px;border:1px solid #e2e8f0">
            <h3 style="font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:1.5px;color:#003032;margin-bottom:8px;padding-bottom:6px;border-bottom:2px solid #C9F15A;display:inline-block">Prescribing Doctor</h3>
            <div style="display:flex;justify-content:space-between;padding:3px 0;font-size:11px"><span style="color:#94a3b8">Doctor</span><span style="font-weight:600">${rx.doctorName}</span></div>
            <div style="display:flex;justify-content:space-between;padding:3px 0;font-size:11px"><span style="color:#94a3b8">Specialty</span><span style="font-weight:600">${rx.doctorSpecialty}</span></div>
            <div style="display:flex;justify-content:space-between;padding:3px 0;font-size:11px"><span style="color:#94a3b8">Hospital</span><span style="font-weight:600">${rx.hospital}</span></div>
          </div>
        </div>
        <table style="width:100%;border-collapse:collapse;margin-bottom:16px;font-size:11px">
          <thead><tr>${["#","Medicine","Dosage","Frequency","Duration","Qty","Status"].map(h => `<th style="background:#003032;color:#fff;font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:0.8px;padding:10px 12px;text-align:left">${h}</th>`).join("")}</tr></thead>
          <tbody>${medicines.map((m, i) => `<tr><td style="padding:8px 12px;border-bottom:1px solid #f1f5f9">${i + 1}</td><td style="padding:8px 12px;border-bottom:1px solid #f1f5f9;font-weight:600">${m.name}</td><td style="padding:8px 12px;border-bottom:1px solid #f1f5f9">${m.dosage}</td><td style="padding:8px 12px;border-bottom:1px solid #f1f5f9">${m.frequency}</td><td style="padding:8px 12px;border-bottom:1px solid #f1f5f9">${m.duration}</td><td style="padding:8px 12px;border-bottom:1px solid #f1f5f9">${m.quantity}</td><td style="padding:8px 12px;border-bottom:1px solid #f1f5f9;color:${m.dispensed ? '#16a34a' : '#ca8a04'};font-weight:600">${m.dispensed ? 'Dispensed' : 'Pending'}</td></tr>`).join("")}</tbody>
        </table>
        <div style="background:#003032;border-radius:10px;padding:14px 18px;margin-bottom:16px">
          <h4 style="font-size:9px;font-weight:700;color:#C9F15A;text-transform:uppercase;letter-spacing:1px;margin-bottom:6px">Clinical Notes</h4>
          <p style="font-size:11px;color:#cbd5e1;line-height:1.5">${rx.notes}</p>
        </div>
        <div style="display:flex;justify-content:flex-end;margin-bottom:20px">
          <div style="width:240px;background:#f8fafc;border-radius:10px;padding:14px;border:1px solid #e2e8f0">
            <div style="display:flex;justify-content:space-between;font-size:11px;padding:3px 0"><span style="color:#64748b">Total Medicines</span><span style="font-weight:600">${medicines.length}</span></div>
            <div style="display:flex;justify-content:space-between;font-size:11px;padding:3px 0"><span style="color:#64748b">Dispensed</span><span style="font-weight:600;color:#16a34a">${dispensedCount}</span></div>
            <div style="display:flex;justify-content:space-between;font-size:11px;padding:3px 0"><span style="color:#64748b">Pending</span><span style="font-weight:600;color:#ca8a04">${medicines.length - dispensedCount}</span></div>
            <div style="height:1px;background:#e2e8f0;margin:6px 0"></div>
            <div style="display:flex;justify-content:space-between;padding:3px 0"><span style="font-weight:700;color:#003032;font-size:13px">Total Amount</span><span style="font-weight:800;color:#003032;font-size:16px">$${totalAmount.toFixed(2)}</span></div>
          </div>
        </div>
        <div style="display:flex;justify-content:space-between;margin-bottom:20px;padding-top:16px;border-top:2px solid #e2e8f0">
          <div style="text-align:center"><div style="width:160px;border-bottom:1px solid #94a3b8;margin-bottom:4px;padding-bottom:35px"></div><div style="font-size:9px;color:#94a3b8;text-transform:uppercase">Patient Signature</div><div style="font-size:11px;font-weight:700;margin-top:2px">${rx.patientName}</div></div>
          <div style="text-align:center"><div style="width:160px;border-bottom:1px solid #94a3b8;margin-bottom:4px;padding-bottom:35px"></div><div style="font-size:9px;color:#94a3b8;text-transform:uppercase">Doctor's Signature</div><div style="font-size:11px;font-weight:700;margin-top:2px">${rx.doctorName}</div></div>
        </div>
        <div style="text-align:center;padding-top:12px;border-top:2px solid #e2e8f0"><p style="font-size:10px;color:#94a3b8">PharmaLy Pharmacy | For queries: info@pharmaly.com | +1 (555) 010-0100</p></div>
      `;
    } else {
      // Thermal style - compact layout
      container.style.width = "320px";
      container.style.padding = "16px";
      container.innerHTML = `
        <div style="text-align:center;margin-bottom:8px">
          <div style="font-size:18px;font-weight:bold;letter-spacing:2px">PHARMALY</div>
          <div style="font-size:9px;color:#555;margin-bottom:2px">123 Health Street, Medical District, NY 10001</div>
          <div style="font-size:9px;color:#555">Tel: +1 (555) 010-0100</div>
        </div>
        <div style="border-top:2px solid #000;margin:8px 0"></div>
        <div style="text-align:center;font-weight:bold;font-size:11px">PRESCRIPTION</div>
        <div style="border-top:1px dashed #000;margin:8px 0"></div>
        <div style="display:flex;justify-content:space-between;font-size:10px;padding:2px 0"><span>Rx #:</span><span style="font-weight:bold">${rx.prescriptionNumber}</span></div>
        <div style="display:flex;justify-content:space-between;font-size:10px;padding:2px 0"><span>Date:</span><span>${formatDate(rx.issueDate)}</span></div>
        <div style="display:flex;justify-content:space-between;font-size:10px;padding:2px 0"><span>Valid Until:</span><span>${formatDate(rx.validUntil)}</span></div>
        <div style="border-top:1px dashed #000;margin:8px 0"></div>
        <div style="display:flex;justify-content:space-between;font-size:10px;padding:2px 0"><span>Patient:</span><span>${rx.patientName}</span></div>
        <div style="display:flex;justify-content:space-between;font-size:10px;padding:2px 0"><span>Doctor:</span><span>${rx.doctorName}</span></div>
        <div style="display:flex;justify-content:space-between;font-size:10px;padding:2px 0"><span>Hospital:</span><span>${rx.hospital}</span></div>
        <div style="border-top:2px solid #000;margin:8px 0"></div>
        <div style="display:flex;justify-content:space-between;font-size:9px;font-weight:bold;text-transform:uppercase;border-bottom:1px solid #000;padding-bottom:4px;margin:6px 0 4px">
          <span style="flex:1">MEDICINE</span><span style="width:35px;text-align:center">QTY</span><span style="width:55px;text-align:right">STATUS</span>
        </div>
        ${medicines.map(m => `
          <div style="font-size:10px;padding:3px 0;border-bottom:1px dotted #ddd">
            <div style="font-weight:bold">${m.name}</div>
            <div style="font-size:9px;color:#555">${m.dosage} | ${m.frequency} | ${m.duration}</div>
            <div style="font-size:9px;color:#555"><span>Qty: ${m.quantity}</span><span style="float:right;font-weight:bold">${m.dispensed ? 'DONE' : 'PENDING'}</span></div>
          </div>
        `).join("")}
        <div style="border-top:2px solid #000;margin:8px 0"></div>
        <div style="text-align:center;font-weight:bold;font-size:10px">NOTES</div>
        <div style="font-size:9px;color:#333;margin:4px 0;line-height:1.4">${rx.notes}</div>
        <div style="border-top:2px solid #000;margin:8px 0"></div>
        <div style="display:flex;justify-content:space-between;font-size:13px;font-weight:bold;border-top:2px solid #000;padding-top:4px;margin-top:4px"><span>TOTAL:</span><span>$${totalAmount.toFixed(2)}</span></div>
        <div style="border-top:2px solid #000;margin:8px 0"></div>
        <div style="text-align:center;margin-top:16px">
          <div style="width:140px;border-bottom:1px solid #000;margin:0 auto 4px;padding-bottom:30px"></div>
          <div style="font-size:9px;color:#555">Doctor's Signature</div>
          <div style="font-size:10px;font-weight:bold">${rx.doctorName}</div>
        </div>
        <div style="font-size:8px;color:#666;margin-top:8px;text-align:center;line-height:1.5">www.pharmaly.com</div>
      `;
    }

    document.body.appendChild(container);

    const canvas = await html2canvas(container, {
      scale: 2,
      useCORS: true,
      backgroundColor: "#ffffff",
    });

    document.body.removeChild(container);

    const imgData = canvas.toDataURL("image/png");
    const pdf = new jsPDF("p", "mm", "a4");
    const pdfWidth = pdf.internal.pageSize.getWidth();
    const pdfHeight = pdf.internal.pageSize.getHeight();
    const imgWidth = pdfWidth - 20;
    const imgHeight = (canvas.height * imgWidth) / canvas.width;
    let heightLeft = imgHeight;
    let position = 10;

    pdf.addImage(imgData, "PNG", 10, position, imgWidth, imgHeight);
    heightLeft -= pdfHeight - 20;

    while (heightLeft > 0) {
      position = heightLeft - imgHeight + 10;
      pdf.addPage();
      pdf.addImage(imgData, "PNG", 10, position, imgWidth, imgHeight);
      heightLeft -= pdfHeight - 20;
    }

    pdf.save(`Prescription-${rx.prescriptionNumber}-${style}.pdf`);
    toast.success("PDF downloaded successfully!");
  };

  const handleDispense = () => {
    setMedicines(prev => prev.map(m => ({ ...m, dispensed: true })));
    setShowDispenseConfirm(false);
    toast.success("All medicines dispensed successfully!");
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div className="flex items-center gap-3">
          <Link href="/prescriptions/all" className="p-2 rounded-lg hover:bg-muted transition-colors">
            <ArrowLeft className="h-5 w-5 text-muted-foreground" />
          </Link>
          <div>
            <h1 className="text-2xl font-bold text-foreground">Prescription {rx.prescriptionNumber}</h1>
            <p className="text-muted-foreground mt-1">Prescription details and dispensed medicines</p>
          </div>
        </div>
        <div className="flex gap-2">
          <Button variant="secondary" onClick={() => setShowPrintOptions(true)}>
            <Download className="h-4 w-4 mr-2" /> Download
          </Button>
          <Button onClick={() => setShowPrintDialog(true)}>
            <Printer className="h-4 w-4 mr-2" /> Print
          </Button>
          <Button
            variant={allDispensed ? "secondary" : "accent"}
            onClick={() => allDispensed ? toast.info("All medicines already dispensed") : setShowDispenseConfirm(true)}
            disabled={allDispensed}
          >
            <Pill className="h-4 w-4 mr-2" /> {allDispensed ? "Dispensed" : "Dispense"}
          </Button>
        </div>
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {/* Patient & Doctor Info */}
        <div className="lg:col-span-2 space-y-4">
          <div className="bg-card rounded-xl border border-border p-5">
            <div className="flex items-center gap-2 mb-4">
              <User className="h-5 w-5 text-primary" />
              <h2 className="font-semibold text-foreground">Patient Information</h2>
            </div>
            <div className="grid grid-cols-2 gap-4">
              <div><p className="text-xs text-muted-foreground">Name</p><p className="text-sm font-medium text-foreground">{rx.patientName}</p></div>
              <div><p className="text-xs text-muted-foreground">Patient ID</p><p className="text-sm font-medium text-foreground">{rx.patientId}</p></div>
              <div><p className="text-xs text-muted-foreground">Phone</p><p className="text-sm font-medium text-foreground">{rx.patientPhone}</p></div>
              <div><p className="text-xs text-muted-foreground">Age / Gender</p><p className="text-sm font-medium text-foreground">{rx.patientAge} / {rx.patientGender}</p></div>
            </div>
          </div>

          <div className="bg-card rounded-xl border border-border p-5">
            <div className="flex items-center gap-2 mb-4">
              <Stethoscope className="h-5 w-5 text-primary" />
              <h2 className="font-semibold text-foreground">Doctor Information</h2>
            </div>
            <div className="grid grid-cols-2 gap-4">
              <div><p className="text-xs text-muted-foreground">Doctor</p><p className="text-sm font-medium text-foreground">{rx.doctorName}</p></div>
              <div><p className="text-xs text-muted-foreground">Specialty</p><p className="text-sm font-medium text-foreground">{rx.doctorSpecialty}</p></div>
              <div><p className="text-xs text-muted-foreground">Hospital</p><p className="text-sm font-medium text-foreground">{rx.hospital}</p></div>
            </div>
          </div>

          {/* Medicines */}
          <div className="bg-card rounded-xl border border-border overflow-hidden">
            <div className="px-5 py-4 border-b border-border">
              <div className="flex items-center gap-2">
                <Pill className="h-5 w-5 text-primary" />
                <h2 className="font-semibold text-foreground">Prescribed Medicines</h2>
              </div>
            </div>
            <div className="overflow-x-auto">
              <table className="w-full">
                <thead>
                  <tr className="border-b border-border">
                    <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Medicine</th>
                    <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden md:table-cell">Dosage</th>
                    <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden md:table-cell">Frequency</th>
                    <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Qty</th>
                    <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden sm:table-cell">Price</th>
                    <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Status</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {medicines.map((m) => (
                    <tr key={m.id} className="hover:bg-muted/30 transition-colors">
                      <td className="px-5 py-3.5">
                        <p className="text-sm font-medium text-foreground">{m.name}</p>
                        <p className="text-xs text-muted-foreground md:hidden">{m.dosage}</p>
                      </td>
                      <td className="px-5 py-3.5 hidden md:table-cell"><span className="text-sm text-foreground">{m.dosage}</span></td>
                      <td className="px-5 py-3.5 hidden md:table-cell"><span className="text-sm text-foreground">{m.frequency}</span></td>
                      <td className="px-5 py-3.5 text-center"><span className="text-sm font-semibold text-foreground">{m.quantity}</span></td>
                      <td className="px-5 py-3.5 text-right hidden sm:table-cell"><span className="text-sm text-foreground">{formatCurrency(m.price * m.quantity)}</span></td>
                      <td className="px-5 py-3.5 text-center">
                        {m.dispensed ? (
                          <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-medium bg-success/10 text-success border border-success/20"><CheckCircle className="h-3 w-3" /> Dispensed</span>
                        ) : (
                          <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-medium bg-warning/10 text-warning border border-warning/20"><Clock className="h-3 w-3" /> Pending</span>
                        )}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </div>
        </div>

        {/* Sidebar */}
        <div className="space-y-4">
          <div className="bg-card rounded-xl border border-border p-5">
            <div className="flex items-center gap-2 mb-4">
              <Calendar className="h-5 w-5 text-primary" />
              <h2 className="font-semibold text-foreground">Dates</h2>
            </div>
            <div className="space-y-3">
              <div><p className="text-xs text-muted-foreground">Issue Date</p><p className="text-sm font-medium text-foreground">{formatDate(rx.issueDate)}</p></div>
              <div><p className="text-xs text-muted-foreground">Valid Until</p><p className="text-sm font-medium text-foreground">{formatDate(rx.validUntil)}</p></div>
              <div><p className="text-xs text-muted-foreground">Status</p><span className="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border bg-success/10 text-success border-success/20 capitalize">{rx.status}</span></div>
            </div>
          </div>

          <div className="bg-card rounded-xl border border-border p-5">
            <h2 className="font-semibold text-foreground mb-3">Clinical Notes</h2>
            <p className="text-sm text-muted-foreground leading-relaxed">{rx.notes}</p>
          </div>

          <div className="bg-card rounded-xl border border-border p-5">
            <h2 className="font-semibold text-foreground mb-3">Summary</h2>
            <div className="space-y-2">
              <div className="flex justify-between text-sm"><span className="text-muted-foreground">Total Medicines</span><span className="font-medium text-foreground">{medicines.length}</span></div>
              <div className="flex justify-between text-sm"><span className="text-muted-foreground">Dispensed</span><span className="font-medium text-success">{dispensedCount}</span></div>
              <div className="flex justify-between text-sm"><span className="text-muted-foreground">Pending</span><span className="font-medium text-warning">{medicines.length - dispensedCount}</span></div>
              <div className="flex justify-between text-sm pt-2 border-t border-border"><span className="text-muted-foreground">Total Amount</span><span className="font-bold text-foreground">{formatCurrency(totalAmount)}</span></div>
            </div>
          </div>
        </div>
      </div>

      {/* Download PDF Options Dialog */}
      <Dialog open={showPrintOptions} onOpenChange={setShowPrintOptions}>
        <DialogContent className="sm:max-w-md">
          <DialogHeader>
            <DialogTitle className="flex items-center gap-2">
              <Download className="h-5 w-5 text-primary" />
              Download Prescription as PDF
            </DialogTitle>
          </DialogHeader>
          <div className="space-y-3 py-2">
            <p className="text-sm text-muted-foreground">Choose a style for <span className="font-semibold text-foreground">{rx.prescriptionNumber}</span></p>

            <button
              onClick={() => handleDownload("modern")}
              className="w-full flex items-center gap-4 p-4 rounded-xl border-2 border-border hover:border-primary/50 hover:bg-primary/5 transition-all group cursor-pointer text-left"
            >
              <div className="w-14 h-14 rounded-xl bg-primary flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                <FileSpreadsheet className="h-7 w-7 text-accent" />
              </div>
              <div className="flex-1">
                <p className="text-sm font-bold text-foreground">Modern</p>
                <p className="text-xs text-muted-foreground mt-0.5">Professional A4 layout with branding, colors, and doctor signature area.</p>
              </div>
            </button>

            <button
              onClick={() => handleDownload("thermal")}
              className="w-full flex items-center gap-4 p-4 rounded-xl border-2 border-border hover:border-primary/50 hover:bg-primary/5 transition-all group cursor-pointer text-left"
            >
              <div className="w-14 h-14 rounded-xl bg-accent/20 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                <Receipt className="h-7 w-7 text-accent-foreground" />
              </div>
              <div className="flex-1">
                <p className="text-sm font-bold text-foreground">Thermal</p>
                <p className="text-xs text-muted-foreground mt-0.5">Compact receipt format for thermal printers (80mm). Quick counter print.</p>
              </div>
            </button>
          </div>
          <DialogFooter>
            <Button variant="outline" onClick={() => setShowPrintOptions(false)}>Cancel</Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* Print Options Dialog */}
      <Dialog open={showPrintDialog} onOpenChange={setShowPrintDialog}>
        <DialogContent className="sm:max-w-md">
          <DialogHeader>
            <DialogTitle className="flex items-center gap-2">
              <Printer className="h-5 w-5 text-primary" />
              Print Prescription
            </DialogTitle>
          </DialogHeader>
          <div className="space-y-3 py-2">
            <p className="text-sm text-muted-foreground">Choose a style for <span className="font-semibold text-foreground">{rx.prescriptionNumber}</span></p>

            <button
              onClick={() => handlePrint("modern")}
              className="w-full flex items-center gap-4 p-4 rounded-xl border-2 border-border hover:border-primary/50 hover:bg-primary/5 transition-all group cursor-pointer text-left"
            >
              <div className="w-14 h-14 rounded-xl bg-primary flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                <FileSpreadsheet className="h-7 w-7 text-accent" />
              </div>
              <div className="flex-1">
                <p className="text-sm font-bold text-foreground">Modern</p>
                <p className="text-xs text-muted-foreground mt-0.5">Professional A4 layout with branding, colors, and doctor signature area.</p>
              </div>
            </button>

            <button
              onClick={() => handlePrint("thermal")}
              className="w-full flex items-center gap-4 p-4 rounded-xl border-2 border-border hover:border-primary/50 hover:bg-primary/5 transition-all group cursor-pointer text-left"
            >
              <div className="w-14 h-14 rounded-xl bg-accent/20 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                <Receipt className="h-7 w-7 text-accent-foreground" />
              </div>
              <div className="flex-1">
                <p className="text-sm font-bold text-foreground">Thermal</p>
                <p className="text-xs text-muted-foreground mt-0.5">Compact receipt format for thermal printers (80mm). Quick counter print.</p>
              </div>
            </button>
          </div>
          <DialogFooter>
            <Button variant="outline" onClick={() => setShowPrintDialog(false)}>Cancel</Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* Dispense Confirmation Dialog */}
      <Dialog open={showDispenseConfirm} onOpenChange={setShowDispenseConfirm}>
        <DialogContent className="sm:max-w-md">
          <DialogHeader>
            <DialogTitle className="flex items-center gap-2">
              <Pill className="h-5 w-5 text-primary" />
              Dispense Prescription
            </DialogTitle>
          </DialogHeader>
          <div className="space-y-4 py-2">
            <p className="text-sm text-muted-foreground">
              Are you sure you want to dispense all medicines for <span className="font-semibold text-foreground">{rx.prescriptionNumber}</span>?
            </p>
            <div className="bg-muted/50 rounded-xl p-4 border border-border">
              <p className="text-xs text-muted-foreground mb-2">Medicines to dispense:</p>
              {medicines.filter(m => !m.dispensed).map(m => (
                <div key={m.id} className="flex justify-between text-sm py-1">
                  <span className="text-foreground">{m.name}</span>
                  <span className="text-muted-foreground">Qty: {m.quantity}</span>
                </div>
              ))}
              {medicines.filter(m => !m.dispensed).length === 0 && (
                <p className="text-sm text-success font-medium">All medicines already dispensed!</p>
              )}
            </div>
          </div>
          <DialogFooter>
            <Button variant="outline" onClick={() => setShowDispenseConfirm(false)}>Cancel</Button>
            <Button onClick={handleDispense} disabled={medicines.filter(m => !m.dispensed).length === 0}>
              <Pill className="h-4 w-4 mr-2" /> Confirm Dispense
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}

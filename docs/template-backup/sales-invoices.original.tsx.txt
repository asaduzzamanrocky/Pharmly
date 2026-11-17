"use client";

import { useState } from "react";
import { cn, formatCurrency, formatDate } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Search, Download, Eye, Printer, FileText, Receipt, FileSpreadsheet } from "lucide-react";
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from "@/components/ui/dialog";

interface Invoice {
  id: string;
  invoiceNumber: string;
  customerName: string;
  date: string;
  grandTotal: number;
  paymentStatus: string;
  items: number;
  medicines: { name: string; qty: number; price: number; total: number }[];
}

const demoInvoices: Invoice[] = [
  { id: "1", invoiceNumber: "PH2401-0001", customerName: "John Smith", date: "2024-12-15", grandTotal: 151.25, paymentStatus: "paid", items: 3, medicines: [
    { name: "Amoxicillin 500mg", qty: 2, price: 12.99, total: 25.98 },
    { name: "Paracetamol 500mg", qty: 1, price: 5.99, total: 5.99 },
    { name: "Omeprazole 20mg", qty: 6, price: 18.50, total: 111.00 },
  ]},
  { id: "2", invoiceNumber: "PH2401-0002", customerName: "Emily Davis", date: "2024-12-15", grandTotal: 93.50, paymentStatus: "paid", items: 2, medicines: [
    { name: "Cetirizine 10mg", qty: 5, price: 7.99, total: 39.95 },
    { name: "Montelukast 10mg", qty: 2, price: 21.50, total: 43.00 },
  ]},
  { id: "3", invoiceNumber: "PH2401-0003", customerName: "Robert Wilson", date: "2024-12-14", grandTotal: 231.00, paymentStatus: "partial", items: 5, medicines: [
    { name: "Metformin 500mg", qty: 3, price: 15.99, total: 47.97 },
    { name: "Amlodipine 5mg", qty: 2, price: 19.99, total: 39.98 },
    { name: "Atorvastatin 20mg", qty: 1, price: 23.99, total: 23.99 },
    { name: "Losartan 50mg", qty: 2, price: 17.50, total: 35.00 },
    { name: "Pantoprazole 40mg", qty: 4, price: 20.99, total: 83.96 },
  ]},
  { id: "4", invoiceNumber: "PH2401-0004", customerName: "Maria Garcia", date: "2024-12-14", grandTotal: 70.40, paymentStatus: "paid", items: 1, medicines: [
    { name: "Vitamin D3 1000IU", qty: 8, price: 9.99, total: 79.92 },
  ]},
  { id: "5", invoiceNumber: "PH2401-0005", customerName: "David Brown", date: "2024-12-13", grandTotal: 311.30, paymentStatus: "unpaid", items: 4, medicines: [
    { name: "Salbutamol Inhaler", qty: 2, price: 38.99, total: 77.98 },
    { name: "Omeprazole 20mg", qty: 3, price: 18.50, total: 55.50 },
    { name: "Cetirizine 10mg", qty: 10, price: 7.99, total: 79.90 },
    { name: "Amoxicillin 500mg", qty: 5, price: 12.99, total: 64.95 },
  ]},
  { id: "6", invoiceNumber: "PH2401-0006", customerName: "Sarah Johnson", date: "2024-12-13", grandTotal: 46.75, paymentStatus: "paid", items: 2, medicines: [
    { name: "Loratadine 10mg", qty: 3, price: 8.50, total: 25.50 },
    { name: "Vitamin C 1000mg", qty: 3, price: 8.99, total: 26.97 },
  ]},
  { id: "7", invoiceNumber: "PH2401-0007", customerName: "Michael Lee", date: "2024-12-12", grandTotal: 176.00, paymentStatus: "paid", items: 3, medicines: [
    { name: "Ibuprofen 400mg", qty: 10, price: 6.99, total: 69.90 },
    { name: "Gliclazide 80mg", qty: 4, price: 12.50, total: 50.00 },
    { name: "Pantoprazole 40mg", qty: 3, price: 20.99, total: 62.97 },
  ]},
  { id: "8", invoiceNumber: "PH2401-0008", customerName: "Jennifer White", date: "2024-12-12", grandTotal: 96.80, paymentStatus: "partial", items: 2, medicines: [
    { name: "Atorvastatin 20mg", qty: 2, price: 23.99, total: 47.98 },
    { name: "Cetirizine 10mg", qty: 6, price: 7.99, total: 47.94 },
  ]},
];

const statusColors: Record<string, string> = {
  paid: "bg-success/10 text-success border-success/20",
  partial: "bg-warning/10 text-warning border-warning/20",
  unpaid: "bg-destructive/10 text-destructive border-destructive/20",
};

function generatePrintHTML(inv: Invoice): string {
  const subtotal = inv.medicines.reduce((s, m) => s + m.total, 0);
  const taxRate = 10;
  const tax = subtotal * (taxRate / 100);
  const grandTotal = subtotal + tax;
  const statusColor = inv.paymentStatus === "paid" ? "#16a34a" : inv.paymentStatus === "partial" ? "#ca8a04" : "#dc2626";
  const statusBg = inv.paymentStatus === "paid" ? "#f0fdf4" : inv.paymentStatus === "partial" ? "#fefce8" : "#fef2f2";
  const statusBorder = inv.paymentStatus === "paid" ? "#bbf7d0" : inv.paymentStatus === "partial" ? "#fef08a" : "#fecaca";
  const rowBg = "#f8fafc";

  return `<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Invoice ${inv.invoiceNumber}</title>
<style>
  @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap');
  * { margin: 0; padding: 0; box-sizing: border-box; }
  body { font-family: 'Plus Jakarta Sans', 'Segoe UI', system-ui, -apple-system, sans-serif; color: #1e293b; background: #fff; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  .invoice-wrapper { max-width: 700px; margin: 0 auto; padding: 40px; }

  /* Header */
  .header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 32px; padding-bottom: 24px; border-bottom: 3px solid #003032; }
  .brand { flex: 1; }
  .brand-icon { width: 48px; height: 48px; background: #003032; border-radius: 12px; display: flex; align-items: center; justify-content: center; margin-bottom: 12px; }
  .brand-icon svg { width: 28px; height: 28px; }
  .brand h1 { font-size: 26px; font-weight: 800; color: #003032; letter-spacing: -0.5px; line-height: 1.2; }
  .brand p { font-size: 12px; color: #64748b; line-height: 1.6; margin-top: 4px; }
  .brand .tagline { font-size: 11px; color: #94a3b8; margin-top: 2px; font-style: italic; }
  .invoice-badge { text-align: right; }
  .invoice-badge .invoice-label { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; color: #94a3b8; margin-bottom: 6px; }
  .invoice-badge .invoice-number { font-size: 22px; font-weight: 800; color: #003032; letter-spacing: -0.3px; }
  .invoice-badge .invoice-date { font-size: 12px; color: #64748b; margin-top: 4px; }

  /* Status Badge */
  .status-badge { display: inline-block; padding: 4px 14px; border-radius: 20px; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.8px; color: ${statusColor}; background: ${statusBg}; border: 1.5px solid ${statusBorder}; margin-top: 10px; }

  /* Info Grid */
  .info-section { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-bottom: 32px; }
  .info-card { background: #f8fafc; border-radius: 12px; padding: 16px 20px; border: 1px solid #e2e8f0; }
  .info-card h3 { font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 1.5px; color: #003032; margin-bottom: 10px; padding-bottom: 8px; border-bottom: 2px solid #C9F15A; display: inline-block; }
  .info-card .row { display: flex; justify-content: space-between; align-items: center; padding: 5px 0; }
  .info-card .row .label { font-size: 11px; color: #94a3b8; font-weight: 500; }
  .info-card .row .value { font-size: 12px; font-weight: 600; color: #1e293b; }

  /* Table */
  .table-section { margin-bottom: 24px; }
  .table-section table { width: 100%; border-collapse: separate; border-spacing: 0; border-radius: 12px; overflow: hidden; border: 1px solid #e2e8f0; }
  .table-section thead th { background: #003032; color: #fff; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; padding: 12px 16px; text-align: left; }
  .table-section thead th:nth-child(1) { width: 5%; text-align: center; border-radius: 12px 0 0 0; }
  .table-section thead th:nth-child(2) { text-align: left; }
  .table-section thead th:nth-child(3) { text-align: center; width: 10%; }
  .table-section thead th:nth-child(4) { text-align: right; width: 15%; }
  .table-section thead th:nth-child(5) { text-align: right; width: 15%; border-radius: 0 12px 0 0; }
  .table-section tbody tr { transition: background 0.15s; }
  .table-section tbody tr:nth-child(even) { background: #f8fafc; }
  .table-section tbody td { padding: 10px 16px; font-size: 12px; border-bottom: 1px solid #f1f5f9; }
  .table-section tbody td:nth-child(1) { text-align: center; font-weight: 600; color: #94a3b8; }
  .table-section tbody td:nth-child(2) { font-weight: 500; color: #1e293b; }
  .table-section tbody td:nth-child(3) { text-align: center; }
  .table-section tbody td:nth-child(4) { text-align: right; color: #64748b; }
  .table-section tbody td:nth-child(5) { text-align: right; font-weight: 600; color: #1e293b; }
  .table-section tbody tr:last-child td { border-bottom: none; }
  .table-section tbody tr:last-child td:first-child { border-radius: 0 0 0 12px; }
  .table-section tbody tr:last-child td:last-child { border-radius: 0 0 12px 0; }

  /* Totals */
  .totals { display: flex; justify-content: flex-end; margin-bottom: 24px; }
  .totals-box { width: 280px; background: #f8fafc; border-radius: 12px; padding: 20px; border: 1px solid #e2e8f0; }
  .totals-row { display: flex; justify-content: space-between; align-items: center; padding: 6px 0; }
  .totals-row .label { font-size: 12px; color: #64748b; font-weight: 500; }
  .totals-row .value { font-size: 12px; font-weight: 600; color: #1e293b; }
  .totals-divider { height: 1px; background: #e2e8f0; margin: 8px 0; }
  .totals-row.grand .label { font-size: 14px; font-weight: 700; color: #003032; }
  .totals-row.grand .value { font-size: 20px; font-weight: 800; color: #003032; }
  .totals-row.discount .value { color: #16a34a; }

  /* Payment Info */
  .payment-info { background: linear-gradient(135deg, #003032 0%, #004d4f 100%); border-radius: 12px; padding: 20px 24px; margin-bottom: 24px; display: flex; align-items: center; gap: 16px; }
  .payment-info .icon { width: 44px; height: 44px; background: rgba(201, 241, 90, 0.15); border-radius: 10px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
  .payment-info .icon svg { width: 22px; height: 22px; fill: #C9F15A; }
  .payment-info .text h4 { font-size: 12px; font-weight: 700; color: #C9F15A; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 4px; }
  .payment-info .text p { font-size: 11px; color: #cbd5e1; line-height: 1.5; }

  /* Footer */
  .footer { text-align: center; padding-top: 20px; border-top: 2px solid #e2e8f0; }
  .footer .terms { font-size: 9px; color: #94a3b8; line-height: 1.6; margin-bottom: 12px; max-width: 500px; margin-left: auto; margin-right: auto; }
  .footer .thankyou { font-size: 14px; font-weight: 700; color: #003032; margin-bottom: 4px; }
  .footer .sub { font-size: 10px; color: #94a3b8; }
  .footer .barcode { margin-top: 12px; font-family: monospace; font-size: 10px; color: #94a3b8; letter-spacing: 3px; }

  @media print {
    body { background: #fff; }
    .invoice-wrapper { padding: 20px; }
    @page { margin: 12mm; size: A4; }
    .table-section tbody tr:nth-child(even) { background: #f8fafc !important; }
    .payment-info { background: #003032 !important; -webkit-print-color-adjust: exact; }
    .status-badge { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .info-card { background: #f8fafc !important; -webkit-print-color-adjust: exact; }
  }
</style>
</head>
<body>
<div class="invoice-wrapper">
  <!-- Header -->
  <div class="header">
    <div class="brand">
      <div class="brand-icon">
        <svg viewBox="0 0 24 24" fill="none" stroke="#C9F15A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="M9 12h6m-3-3v6m-7 4h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
        </svg>
      </div>
      <h1>PharmaLy</h1>
      <p>123 Health Street, Medical District<br>New York, NY 10001, United States</p>
      <p class="tagline">Your Trusted Pharmacy Partner</p>
      <p style="margin-top:6px;font-size:11px;color:#64748b;">Phone: +1 (555) 010-0100 &nbsp;|&nbsp; Email: info@pharmaly.com</p>
    </div>
    <div class="invoice-badge">
      <div class="invoice-label">Invoice</div>
      <div class="invoice-number">${inv.invoiceNumber}</div>
      <div class="invoice-date">Date: ${formatDate(inv.date)}</div>
      <div class="status-badge">${inv.paymentStatus.toUpperCase()}</div>
    </div>
  </div>

  <!-- Info Cards -->
  <div class="info-section">
    <div class="info-card">
      <h3>Bill To</h3>
      <div class="row"><span class="label">Customer</span><span class="value">${inv.customerName}</span></div>
      <div class="row"><span class="label">Invoice #</span><span class="value">${inv.invoiceNumber}</span></div>
      <div class="row"><span class="label">Items</span><span class="value">${inv.items} item${inv.items > 1 ? 's' : ''}</span></div>
    </div>
    <div class="info-card">
      <h3>Payment Details</h3>
      <div class="row"><span class="label">Status</span><span class="value" style="color:${statusColor}">${inv.paymentStatus.charAt(0).toUpperCase() + inv.paymentStatus.slice(1)}</span></div>
      <div class="row"><span class="label">Payment Date</span><span class="value">${formatDate(inv.date)}</span></div>
      <div class="row"><span class="label">Currency</span><span class="value">USD ($)</span></div>
    </div>
  </div>

  <!-- Items Table -->
  <div class="table-section">
    <table>
      <thead>
        <tr>
          <th>#</th>
          <th>Medicine / Item</th>
          <th>Qty</th>
          <th>Unit Price</th>
          <th>Amount</th>
        </tr>
      </thead>
      <tbody>
        ${inv.medicines.map((m, i) => `<tr>
          <td>${i + 1}</td>
          <td>${m.name}</td>
          <td>${m.qty}</td>
          <td>$${m.price.toFixed(2)}</td>
          <td>$${m.total.toFixed(2)}</td>
        </tr>`).join("")}
      </tbody>
    </table>
  </div>

  <!-- Totals -->
  <div class="totals">
    <div class="totals-box">
      <div class="totals-row"><span class="label">Subtotal</span><span class="value">$${subtotal.toFixed(2)}</span></div>
      <div class="totals-row"><span class="label">Tax (${taxRate}%)</span><span class="value">$${tax.toFixed(2)}</span></div>
      <div class="totals-divider"></div>
      <div class="totals-row grand"><span class="label">Grand Total</span><span class="value">$${grandTotal.toFixed(2)}</span></div>
    </div>
  </div>

  <!-- Payment Info Bar -->
  <div class="payment-info">
    <div class="icon">
      <svg viewBox="0 0 24 24"><path d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
    </div>
    <div class="text">
      <h4>Payment Confirmation</h4>
      <p>Payment status: <strong style="color:#C9F15A">${inv.paymentStatus.toUpperCase()}</strong>. ${inv.paymentStatus === "paid" ? "This invoice has been fully paid. Thank you!" : inv.paymentStatus === "partial" ? "Partial payment received. Remaining balance is due within 30 days." : "Payment is pending. Please settle within 30 days of invoice date."}</p>
    </div>
  </div>

  <!-- Footer -->
  <div class="footer">
    <p class="thankyou">Thank You for Choosing PharmaLy!</p>
    <p class="sub">We appreciate your business and look forward to serving you again.</p>
    <p class="terms" style="margin-top:12px;">For queries: info@pharmaly.com | +1 (555) 010-0100</p>
    <p class="barcode">||||| ${inv.invoiceNumber} |||||</p>
  </div>
</div>
<script>window.onload = function() { setTimeout(function(){ window.print(); }, 400); }</script>
</body>
</html>`;
}

function generateThermalHTML(inv: Invoice): string {
  const subtotal = inv.medicines.reduce((s, m) => s + m.total, 0);
  const taxRate = 10;
  const tax = subtotal * (taxRate / 100);
  const grandTotal = subtotal + tax;

  return `<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Receipt ${inv.invoiceNumber}</title>
<style>
  @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap');
  * { margin: 0; padding: 0; box-sizing: border-box; }
  body { font-family: 'Plus Jakarta Sans', 'Courier New', monospace; color: #000; background: #fff; -webkit-print-color-adjust: exact; }
  .receipt { width: 280px; margin: 0 auto; padding: 16px; }
  .center { text-align: center; }
  .bold { font-weight: bold; }
  .divider { border-top: 1px dashed #000; margin: 8px 0; }
  .divider-double { border-top: 2px solid #000; margin: 8px 0; }
  h1 { font-size: 18px; letter-spacing: 2px; margin-bottom: 2px; }
  .subtitle { font-size: 9px; color: #555; margin-bottom: 4px; }
  .info { font-size: 10px; margin: 3px 0; }
  .row { display: flex; justify-content: space-between; font-size: 10px; padding: 2px 0; }
  .items-header { display: flex; justify-content: space-between; font-size: 9px; font-weight: bold; text-transform: uppercase; border-bottom: 1px solid #000; padding-bottom: 4px; margin: 6px 0 4px; }
  .item { font-size: 10px; padding: 3px 0; border-bottom: 1px dotted #ddd; }
  .item-name { font-weight: bold; font-size: 10px; }
  .item-detail { font-size: 9px; color: #555; }
  .totals { margin-top: 6px; }
  .total-row { display: flex; justify-content: space-between; font-size: 10px; padding: 2px 0; }
  .total-row.grand { font-size: 13px; font-weight: bold; border-top: 2px solid #000; padding-top: 4px; margin-top: 4px; }
  .status { display: inline-block; padding: 2px 8px; border: 1.5px solid #000; font-size: 9px; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; margin-top: 4px; }
  .footer { font-size: 8px; color: #666; margin-top: 8px; text-align: center; line-height: 1.5; }
  .barcode { font-family: monospace; font-size: 12px; letter-spacing: 2px; margin-top: 6px; }
  @media print {
    body { margin: 0; }
    .receipt { padding: 8px; width: 80mm; }
    @page { margin: 5mm; size: 80mm auto; }
  }
</style>
</head>
<body>
<div class="receipt">
  <div class="center">
    <h1 class="bold">PHARMALY</h1>
    <div class="subtitle">123 Health Street, Medical District</div>
    <div class="subtitle">New York, NY 10001</div>
    <div class="subtitle">Tel: +1 (555) 010-0100</div>
  </div>

  <div class="divider-double"></div>

  <div class="center bold" style="font-size:11px;">SALES RECEIPT</div>

  <div class="divider"></div>

  <div class="row"><span>Invoice:</span><span class="bold">${inv.invoiceNumber}</span></div>
  <div class="row"><span>Date:</span><span>${formatDate(inv.date)}</span></div>
  <div class="row"><span>Customer:</span><span>${inv.customerName}</span></div>
  <div class="row"><span>Status:</span><span class="bold">${inv.paymentStatus.toUpperCase()}</span></div>

  <div class="divider-double"></div>

  <div class="items-header">
    <span style="flex:1">ITEM</span>
    <span style="width:30px;text-align:center">QTY</span>
    <span style="width:55px;text-align:right">PRICE</span>
    <span style="width:55px;text-align:right">TOTAL</span>
  </div>

  ${inv.medicines.map((m) => `<div class="item">
    <div class="item-name">${m.name}</div>
    <div class="item-detail">
      <span>${m.qty} x $${m.price.toFixed(2)}</span>
      <span style="float:right;font-weight:bold">$${m.total.toFixed(2)}</span>
    </div>
  </div>`).join("")}

  <div class="totals">
    <div class="divider"></div>
    <div class="total-row"><span>Subtotal:</span><span>$${subtotal.toFixed(2)}</span></div>
    <div class="total-row"><span>Tax (${taxRate}%):</span><span>$${tax.toFixed(2)}</span></div>
    <div class="total-row grand"><span>TOTAL:</span><span>$${grandTotal.toFixed(2)}</span></div>
  </div>

  <div class="divider-double"></div>

  <div class="center">
    <div class="status">${inv.paymentStatus.toUpperCase()}</div>
  </div>

  <div class="divider-double"></div>

  <div class="center">
    <div class="barcode">|||| ${inv.invoiceNumber} ||||</div>
  </div>

  <div class="footer">
    Thank you for your purchase!<br>
    Please keep this receipt for your records.<br>
    Returns accepted within 7 days with receipt.<br>
    www.pharmaly.com
  </div>
</div>
<script>window.onload = function() { setTimeout(function(){ window.print(); }, 300); }</script>
</body>
</html>`;
}

export default function InvoicesPage() {
  const [search, setSearch] = useState("");
  const [viewInvoice, setViewInvoice] = useState<Invoice | null>(null);
  const [printInvoice, setPrintInvoice] = useState<Invoice | null>(null);
  const [showPrintOptions, setShowPrintOptions] = useState(false);

  const filtered = demoInvoices.filter((inv) =>
    inv.invoiceNumber.toLowerCase().includes(search.toLowerCase()) || inv.customerName.toLowerCase().includes(search.toLowerCase())
  );

  const handlePrintClick = (inv: Invoice) => {
    setPrintInvoice(inv);
    setShowPrintOptions(true);
  };

  const handlePrint = (inv: Invoice, style: "modern" | "thermal") => {
    setShowPrintOptions(false);
    const html = style === "modern" ? generatePrintHTML(inv) : generateThermalHTML(inv);
    const width = style === "modern" ? 700 : 340;
    const printWindow = window.open("", "_blank", `width=${width},height=900`);
    if (printWindow) {
      printWindow.document.write(html);
      printWindow.document.close();
    }
    setTimeout(() => setPrintInvoice(null), 100);
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Invoices</h1>
          <p className="text-muted-foreground mt-1">Manage and print sales invoices</p>
        </div>
        <Button variant="outline"><Download className="h-4 w-4 mr-2" /> Export All</Button>
      </div>

      <div className="bg-card rounded-xl border border-border p-4">
        <div className="relative">
          <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
          <input type="text" placeholder="Search invoices..." value={search} onChange={(e) => setSearch(e.target.value)} className="w-full pl-9 pr-4 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30" />
        </div>
      </div>

      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        {filtered.map((inv) => (
          <div key={inv.id} className="bg-card rounded-xl border border-border p-5 hover:shadow-sm transition-shadow">
            <div className="flex items-start justify-between mb-3">
              <div className="flex items-center gap-3">
                <div className="w-10 h-10 rounded-lg bg-primary/10 flex items-center justify-center">
                  <FileText className="h-5 w-5 text-primary" />
                </div>
                <div>
                  <p className="text-sm font-semibold text-foreground">{inv.invoiceNumber}</p>
                  <p className="text-xs text-muted-foreground">{formatDate(inv.date)}</p>
                </div>
              </div>
              <span className={cn("inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border capitalize", statusColors[inv.paymentStatus])}>{inv.paymentStatus}</span>
            </div>
            <div className="space-y-2">
              <div className="flex justify-between text-sm"><span className="text-muted-foreground">Customer</span><span className="text-foreground">{inv.customerName}</span></div>
              <div className="flex justify-between text-sm"><span className="text-muted-foreground">Items</span><span className="text-foreground">{inv.items}</span></div>
              <div className="flex justify-between text-sm font-semibold border-t border-border pt-2"><span className="text-foreground">Total</span><span className="text-foreground">{formatCurrency(inv.grandTotal)}</span></div>
            </div>
            <div className="flex gap-2 mt-4">
              <Button variant="secondary" size="sm" className="flex-1" onClick={() => setViewInvoice(inv)}>
                <Eye className="h-3.5 w-3.5 mr-1" /> View
              </Button>
              <Button size="sm" className="flex-1" onClick={() => handlePrintClick(inv)}>
                <Printer className="h-3.5 w-3.5 mr-1" /> Print
              </Button>
            </div>
          </div>
        ))}
      </div>

      {/* Invoice View Dialog (on-screen preview) */}
      <Dialog open={!!viewInvoice} onOpenChange={() => setViewInvoice(null)}>
        <DialogContent className="max-w-2xl max-h-[90vh] overflow-y-auto">
          <DialogHeader>
            <DialogTitle className="flex items-center gap-2">
              <FileText className="h-5 w-5 text-primary" />
              Invoice {viewInvoice?.invoiceNumber}
            </DialogTitle>
          </DialogHeader>
          {viewInvoice && (
            <div className="space-y-5">
              {/* Professional Header */}
              <div className="flex items-start justify-between pb-4 border-b-2 border-primary">
                <div>
                  <div className="flex items-center gap-3 mb-2">
                    <div className="w-10 h-10 rounded-lg bg-primary flex items-center justify-center">
                      <FileText className="h-5 w-5 text-accent" />
                    </div>
                    <div>
                      <h2 className="text-xl font-bold text-primary">PharmaLy</h2>
                      <p className="text-[10px] text-muted-foreground">Your Trusted Pharmacy Partner</p>
                    </div>
                  </div>
                  <p className="text-xs text-muted-foreground mt-1">123 Health Street, Medical District, NY 10001</p>
                  <p className="text-xs text-muted-foreground">Phone: +1-555-0100 | Email: info@pharmaly.com</p>
                </div>
                <div className="text-right">
                  <p className="text-[10px] font-bold uppercase tracking-widest text-muted-foreground">Invoice</p>
                  <p className="text-lg font-extrabold text-primary">{viewInvoice.invoiceNumber}</p>
                  <p className="text-xs text-muted-foreground mt-1">{formatDate(viewInvoice.date)}</p>
                  <span className={cn(
                    "inline-flex items-center px-3 py-1 rounded-full text-xs font-bold uppercase mt-2",
                    viewInvoice.paymentStatus === "paid" ? "bg-success/10 text-success border border-success/20" :
                    viewInvoice.paymentStatus === "partial" ? "bg-warning/10 text-warning border border-warning/20" :
                    "bg-destructive/10 text-destructive border border-destructive/20"
                  )}>{viewInvoice.paymentStatus}</span>
                </div>
              </div>

              {/* Info Cards */}
              <div className="grid grid-cols-2 gap-4">
                <div className="bg-muted/50 rounded-xl p-4 border border-border">
                  <h4 className="text-[10px] font-bold uppercase tracking-wider text-primary mb-3 pb-2 border-b-2 border-accent inline-block">Bill To</h4>
                  <div className="space-y-1.5 text-sm">
                    <div className="flex justify-between"><span className="text-muted-foreground text-xs">Customer</span><span className="font-semibold">{viewInvoice.customerName}</span></div>
                    <div className="flex justify-between"><span className="text-muted-foreground text-xs">Items</span><span className="font-semibold">{viewInvoice.items}</span></div>
                  </div>
                </div>
                <div className="bg-muted/50 rounded-xl p-4 border border-border">
                  <h4 className="text-[10px] font-bold uppercase tracking-wider text-primary mb-3 pb-2 border-b-2 border-accent inline-block">Payment</h4>
                  <div className="space-y-1.5 text-sm">
                    <div className="flex justify-between"><span className="text-muted-foreground text-xs">Status</span><span className={cn("font-semibold", viewInvoice.paymentStatus === "paid" ? "text-success" : viewInvoice.paymentStatus === "partial" ? "text-warning" : "text-destructive")}>{viewInvoice.paymentStatus.charAt(0).toUpperCase() + viewInvoice.paymentStatus.slice(1)}</span></div>
                    <div className="flex justify-between"><span className="text-muted-foreground text-xs">Currency</span><span className="font-semibold">USD ($)</span></div>
                  </div>
                </div>
              </div>

              {/* Items Table */}
              <div className="rounded-xl border border-border overflow-hidden">
                <table className="w-full text-sm">
                  <thead>
                    <tr className="bg-primary">
                      <th className="text-left text-[10px] font-bold uppercase tracking-wider text-primary-foreground px-4 py-2.5 w-8">#</th>
                      <th className="text-left text-[10px] font-bold uppercase tracking-wider text-primary-foreground px-4 py-2.5">Item</th>
                      <th className="text-center text-[10px] font-bold uppercase tracking-wider text-primary-foreground px-4 py-2.5">Qty</th>
                      <th className="text-right text-[10px] font-bold uppercase tracking-wider text-primary-foreground px-4 py-2.5">Price</th>
                      <th className="text-right text-[10px] font-bold uppercase tracking-wider text-primary-foreground px-4 py-2.5">Total</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {viewInvoice.medicines.map((m, i) => (
                      <tr key={i} className={cn("hover:bg-muted/30", i % 2 === 1 && "bg-muted/20")}>
                        <td className="px-4 py-2.5 text-xs font-semibold text-muted-foreground">{i + 1}</td>
                        <td className="px-4 py-2.5 font-medium">{m.name}</td>
                        <td className="px-4 py-2.5 text-center">{m.qty}</td>
                        <td className="px-4 py-2.5 text-right text-muted-foreground">{formatCurrency(m.price)}</td>
                        <td className="px-4 py-2.5 text-right font-semibold">{formatCurrency(m.total)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>

              {/* Totals */}
              <div className="flex justify-end">
                <div className="w-64 bg-muted/50 rounded-xl p-4 border border-border space-y-1.5">
                  <div className="flex justify-between text-sm"><span className="text-muted-foreground">Subtotal</span><span className="font-medium">{formatCurrency(viewInvoice.medicines.reduce((s, m) => s + m.total, 0))}</span></div>
                  <div className="flex justify-between text-sm"><span className="text-muted-foreground">Tax (10%)</span><span className="font-medium">{formatCurrency(viewInvoice.medicines.reduce((s, m) => s + m.total, 0) * 0.1)}</span></div>
                  <div className="border-t border-border my-1"></div>
                  <div className="flex justify-between text-base font-bold"><span className="text-primary">Grand Total</span><span className="text-primary text-lg">{formatCurrency(viewInvoice.grandTotal)}</span></div>
                </div>
              </div>

              {/* Footer */}
              <div className="text-center pt-3 border-t border-border">
                <p className="text-sm font-bold text-primary">Thank You for Choosing PharmaLy!</p>
                <p className="text-[10px] text-muted-foreground mt-1">For queries: info@pharmaly.com | +1 (555) 010-0100</p>
              </div>

              <DialogFooter>
                <Button variant="outline" onClick={() => setViewInvoice(null)}>Close</Button>
                <Button onClick={() => { setViewInvoice(null); handlePrintClick(viewInvoice); }} className="bg-primary text-primary-foreground hover:bg-primary/90">
                  <Printer className="h-4 w-4 mr-2" /> Print Invoice
                </Button>
              </DialogFooter>
            </div>
          )}
        </DialogContent>
      </Dialog>

      {/* Print Options Dialog */}
      <Dialog open={showPrintOptions} onOpenChange={setShowPrintOptions}>
        <DialogContent className="sm:max-w-md">
          <DialogHeader>
            <DialogTitle className="flex items-center gap-2">
              <Printer className="h-5 w-5 text-primary" />
              Print Invoice
            </DialogTitle>
          </DialogHeader>
          <div className="space-y-3 py-2">
            <p className="text-sm text-muted-foreground">Choose a print style for <span className="font-semibold text-foreground">{printInvoice?.invoiceNumber}</span></p>

            {/* Modern Option */}
            <button
              onClick={() => printInvoice && handlePrint(printInvoice, "modern")}
              className="w-full flex items-center gap-4 p-4 rounded-xl border-2 border-border hover:border-primary/50 hover:bg-primary/5 transition-all group cursor-pointer text-left"
            >
              <div className="w-14 h-14 rounded-xl bg-primary flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                <FileSpreadsheet className="h-7 w-7 text-accent" />
              </div>
              <div className="flex-1">
                <p className="text-sm font-bold text-foreground">Modern</p>
                <p className="text-xs text-muted-foreground mt-0.5">Professional A4 layout with branding, colors, and detailed sections. Best for official records and emailing to customers.</p>
              </div>
            </button>

            {/* Thermal Option */}
            <button
              onClick={() => printInvoice && handlePrint(printInvoice, "thermal")}
              className="w-full flex items-center gap-4 p-4 rounded-xl border-2 border-border hover:border-primary/50 hover:bg-primary/5 transition-all group cursor-pointer text-left"
            >
              <div className="w-14 h-14 rounded-xl bg-accent/20 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                <Receipt className="h-7 w-7 text-accent-foreground" />
              </div>
              <div className="flex-1">
                <p className="text-sm font-bold text-foreground">Thermal</p>
                <p className="text-xs text-muted-foreground mt-0.5">Compact receipt format for thermal printers (80mm). Ideal for point-of-sale counter receipts.</p>
              </div>
            </button>
          </div>
          <DialogFooter>
            <Button variant="outline" onClick={() => setShowPrintOptions(false)}>Cancel</Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}

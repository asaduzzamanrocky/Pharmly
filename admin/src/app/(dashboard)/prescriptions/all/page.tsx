"use client";

import { useState } from "react";
import { cn, formatDate } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Plus, Search, Download, Eye, ChevronLeft, ChevronRight, FileText, Printer } from "lucide-react";
import ActionMenu from "@/components/ui/action-menu";
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { toast } from "sonner";

interface Prescription {
  id: string;
  prescriptionNumber: string;
  patientName: string;
  doctorName: string;
  hospital: string;
  medicines: number;
  issueDate: string;
  validUntil: string;
  status: string;
  dispensed: boolean;
}

const demoPrescriptions: Prescription[] = [
  { id: "1", prescriptionNumber: "RX-2024-001", patientName: "John Smith", doctorName: "Dr. Sarah Chen", hospital: "City General Hospital", medicines: 3, issueDate: "2024-12-15", validUntil: "2025-01-14", status: "active", dispensed: true },
  { id: "2", prescriptionNumber: "RX-2024-002", patientName: "Emily Davis", doctorName: "Dr. Michael Park", hospital: "St. Mary Medical Center", medicines: 2, issueDate: "2024-12-14", validUntil: "2025-01-13", status: "active", dispensed: false },
  { id: "3", prescriptionNumber: "RX-2024-003", patientName: "Robert Wilson", doctorName: "Dr. James Lee", hospital: "City General Hospital", medicines: 5, issueDate: "2024-12-13", validUntil: "2025-01-12", status: "active", dispensed: true },
  { id: "4", prescriptionNumber: "RX-2024-004", patientName: "Maria Garcia", doctorName: "Dr. Sarah Chen", hospital: "HealthFirst Clinic", medicines: 1, issueDate: "2024-12-10", validUntil: "2025-01-09", status: "expired", dispensed: false },
  { id: "5", prescriptionNumber: "RX-2024-005", patientName: "David Brown", doctorName: "Dr. Emily Ross", hospital: "Metro Hospital", medicines: 4, issueDate: "2024-12-12", validUntil: "2025-01-11", status: "active", dispensed: true },
  { id: "6", prescriptionNumber: "RX-2024-006", patientName: "Sarah Johnson", doctorName: "Dr. Michael Park", hospital: "St. Mary Medical Center", medicines: 2, issueDate: "2024-12-11", validUntil: "2025-01-10", status: "active", dispensed: false },
  { id: "7", prescriptionNumber: "RX-2024-007", patientName: "Michael Lee", doctorName: "Dr. James Lee", hospital: "City General Hospital", medicines: 3, issueDate: "2024-12-08", validUntil: "2025-01-07", status: "expired", dispensed: true },
  { id: "8", prescriptionNumber: "RX-2024-008", patientName: "Jennifer White", doctorName: "Dr. Emily Ross", hospital: "HealthFirst Clinic", medicines: 2, issueDate: "2024-12-15", validUntil: "2025-01-14", status: "active", dispensed: false },
];

const statusColors: Record<string, string> = {
  active: "bg-success/10 text-success border-success/20",
  expired: "bg-muted text-muted-foreground border-border",
  cancelled: "bg-destructive/10 text-destructive border-destructive/20",
};

export default function AllPrescriptionsPage() {
  const [search, setSearch] = useState("");
  const [statusFilter, setStatusFilter] = useState("all");
  const [currentPage, setCurrentPage] = useState(1);
  const [openMenu, setOpenMenu] = useState<string | null>(null);
  const [openAdd, setOpenAdd] = useState(false);
  const [viewItem, setViewItem] = useState<Prescription | null>(null);
  const itemsPerPage = 8;

  const handleSubmit = (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    toast.success("Prescription created successfully!");
    setOpenAdd(false);
  };

  const filtered = demoPrescriptions.filter((p) => {
    const matchSearch =
      p.prescriptionNumber.toLowerCase().includes(search.toLowerCase()) ||
      p.patientName.toLowerCase().includes(search.toLowerCase()) ||
      p.doctorName.toLowerCase().includes(search.toLowerCase());
    const matchStatus = statusFilter === "all" || p.status === statusFilter;
    return matchSearch && matchStatus;
  });

  const totalPages = Math.ceil(filtered.length / itemsPerPage);
  const paginated = filtered.slice((currentPage - 1) * itemsPerPage, currentPage * itemsPerPage);

  const handlePrint = (rx: Prescription) => {
    const printHTML = `<!DOCTYPE html><html><head><meta charset="utf-8"><title>Prescription ${rx.prescriptionNumber}</title>
    <style>
      *{margin:0;padding:0;box-sizing:border-box}
      body{font-family:'Segoe UI',Arial,sans-serif;color:#1a1a1a;padding:30px;max-width:600px;margin:0 auto}
      .header{text-align:center;border-bottom:2px solid #003032;padding-bottom:15px;margin-bottom:20px}
      .header h1{font-size:22px;color:#003032;margin-bottom:4px}
      .header p{font-size:11px;color:#666;line-height:1.5}
      .info{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:20px;font-size:13px}
      .info .label{font-size:10px;color:#999;text-transform:uppercase;letter-spacing:0.5px}
      .info .value{font-weight:600}
      .info .value.active{color:#16a34a}
      .info .value.expired{color:#999}
      .footer{text-align:center;margin-top:20px;padding-top:12px;border-top:1px solid #eee;font-size:10px;color:#999}
      @media print{body{padding:15px}@page{margin:15mm}}
    </style></head><body>
      <div class="header"><h1>PharmaLy Pharmacy</h1><p>123 Health Street, Medical District, NY 10001<br>Phone: +1-555-0100</p></div>
      <div class="info">
        <div><div class="label">Prescription #</div><div class="value">${rx.prescriptionNumber}</div></div>
        <div><div class="label">Issue Date</div><div class="value">${rx.issueDate}</div></div>
        <div><div class="label">Patient</div><div class="value">${rx.patientName}</div></div>
        <div><div class="label">Doctor</div><div class="value">${rx.doctorName}</div></div>
        <div><div class="label">Hospital</div><div class="value">${rx.hospital}</div></div>
        <div><div class="label">Medicines</div><div class="value">${rx.medicines} items</div></div>
        <div><div class="label">Valid Until</div><div class="value">${rx.validUntil}</div></div>
        <div><div class="label">Status</div><div class="value ${rx.status}">${rx.status.charAt(0).toUpperCase() + rx.status.slice(1)}</div></div>
        <div><div class="label">Dispensed</div><div class="value">${rx.dispensed ? "Yes" : "No"}</div></div>
      </div>
      <div class="footer">This is a system-generated prescription record.</div>
      <script>window.onload=function(){window.print()}</script>
    </body></html>`;
    const printWindow = window.open("", "_blank", "width=700,height=800");
    if (printWindow) {
      printWindow.document.write(printHTML);
      printWindow.document.close();
    }
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">All Prescriptions</h1>
          <p className="text-muted-foreground mt-1">Manage and track patient prescriptions ({filtered.length} prescriptions)</p>
        </div>
        <div className="flex gap-2">
          <Button variant="outline"><Download className="h-4 w-4 mr-2" /> Export</Button>
          <Button onClick={() => setOpenAdd(true)}><Plus className="h-4 w-4 mr-2" /> New Prescription</Button>
        </div>
      </div>

      <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div className="bg-card rounded-xl border border-border p-4"><p className="text-xs font-medium text-muted-foreground">Total</p><p className="text-2xl font-bold text-foreground mt-1">{demoPrescriptions.length}</p></div>
        <div className="bg-card rounded-xl border border-border p-4"><p className="text-xs font-medium text-muted-foreground">Active</p><p className="text-2xl font-bold text-success mt-1">{demoPrescriptions.filter((p) => p.status === "active").length}</p></div>
        <div className="bg-card rounded-xl border border-border p-4"><p className="text-xs font-medium text-muted-foreground">Dispensed</p><p className="text-2xl font-bold text-info mt-1">{demoPrescriptions.filter((p) => p.dispensed).length}</p></div>
        <div className="bg-card rounded-xl border border-border p-4"><p className="text-xs font-medium text-muted-foreground">Pending</p><p className="text-2xl font-bold text-warning mt-1">{demoPrescriptions.filter((p) => !p.dispensed && p.status === "active").length}</p></div>
      </div>

      <div className="bg-card rounded-xl border border-border p-4">
        <div className="flex flex-col sm:flex-row gap-3">
          <div className="relative flex-1"><Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" /><input type="text" placeholder="Search by RX #, patient, or doctor..." value={search} onChange={(e) => { setSearch(e.target.value); setCurrentPage(1); }} className="w-full pl-9 pr-4 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all" /></div>
          <select value={statusFilter} onChange={(e) => { setStatusFilter(e.target.value); setCurrentPage(1); }} className="px-3 py-2.5 rounded-lg border border-border bg-background text-sm">
            <option value="all">All Status</option><option value="active">Active</option><option value="expired">Expired</option>
          </select>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead><tr className="border-b border-border">
              <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">RX #</th>
              <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Patient</th>
              <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden md:table-cell">Doctor</th>
              <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden sm:table-cell">Meds</th>
              <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden lg:table-cell">Issue Date</th>
              <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Status</th>
              <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden sm:table-cell">Dispensed</th>
              <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Actions</th>
            </tr></thead>
            <tbody className="divide-y divide-border">
              {paginated.map((p) => (
                <tr key={p.id} className="hover:bg-muted/30 transition-colors">
                  <td className="px-5 py-3.5"><div className="flex items-center gap-2"><FileText className="h-4 w-4 text-muted-foreground" /><span className="text-sm font-medium text-foreground">{p.prescriptionNumber}</span></div></td>
                  <td className="px-5 py-3.5"><span className="text-sm text-foreground">{p.patientName}</span></td>
                  <td className="px-5 py-3.5 hidden md:table-cell"><div><p className="text-sm text-foreground">{p.doctorName}</p><p className="text-xs text-muted-foreground">{p.hospital}</p></div></td>
                  <td className="px-5 py-3.5 text-center hidden sm:table-cell"><span className="text-sm font-semibold text-foreground">{p.medicines}</span></td>
                  <td className="px-5 py-3.5 hidden lg:table-cell"><span className="text-sm text-muted-foreground">{formatDate(p.issueDate)}</span></td>
                  <td className="px-5 py-3.5 text-center"><span className={cn("inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border capitalize", statusColors[p.status])}>{p.status}</span></td>
                  <td className="px-5 py-3.5 text-center hidden sm:table-cell">
                    {p.dispensed ? (<span className="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-success/10 text-success border border-success/20">Yes</span>) : (<span className="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-warning/10 text-warning border border-warning/20">No</span>)}
                  </td>
                  <td className="px-5 py-3.5 text-right">
                    <ActionMenu activeMenu={openMenu} menuId={p.id} setActiveMenu={setOpenMenu} items={[
                      { label: "View", icon: Eye, onClick: () => setViewItem(p) },
                      { label: "Print", icon: Printer, onClick: () => handlePrint(p) },
                    ]} />
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <div className="flex items-center justify-between px-5 py-3 border-t border-border">
          <p className="text-sm text-muted-foreground">Showing {(currentPage - 1) * itemsPerPage + 1} to {Math.min(currentPage * itemsPerPage, filtered.length)} of {filtered.length}</p>
          <div className="flex items-center gap-1">
            <button onClick={() => setCurrentPage(Math.max(1, currentPage - 1))} disabled={currentPage === 1} className="p-2 rounded-lg hover:bg-muted disabled:opacity-50"><ChevronLeft className="h-4 w-4" /></button>
            {Array.from({ length: totalPages }, (_, i) => i + 1).map((page) => (
              <button key={page} onClick={() => setCurrentPage(page)} className={cn("w-8 h-8 rounded-lg text-sm font-medium transition-colors", currentPage === page ? "bg-accent text-accent-foreground" : "hover:bg-muted text-foreground")}>{page}</button>
            ))}
            <button onClick={() => setCurrentPage(Math.min(totalPages, currentPage + 1))} disabled={currentPage === totalPages} className="p-2 rounded-lg hover:bg-muted disabled:opacity-50"><ChevronRight className="h-4 w-4" /></button>
          </div>
        </div>
      </div>

      {/* View Dialog */}
      <Dialog open={!!viewItem} onOpenChange={() => setViewItem(null)}>
        <DialogContent className="max-w-lg">
          <DialogHeader><DialogTitle>Prescription {viewItem?.prescriptionNumber}</DialogTitle></DialogHeader>
          {viewItem && (
            <div className="space-y-4">
              <div className="text-center border-b border-border pb-4">
                <h2 className="text-lg font-bold text-primary">PharmaLy Pharmacy</h2>
                <p className="text-xs text-muted-foreground">123 Health Street, Medical District, NY 10001</p>
              </div>
              <div className="grid grid-cols-2 gap-4 text-sm">
                <div><p className="text-xs text-muted-foreground">Patient</p><p className="font-semibold">{viewItem.patientName}</p></div>
                <div><p className="text-xs text-muted-foreground">Doctor</p><p className="font-medium">{viewItem.doctorName}</p></div>
                <div><p className="text-xs text-muted-foreground">Hospital</p><p className="font-medium">{viewItem.hospital}</p></div>
                <div><p className="text-xs text-muted-foreground">Medicines</p><p className="font-semibold">{viewItem.medicines} items</p></div>
                <div><p className="text-xs text-muted-foreground">Issue Date</p><p className="font-medium">{formatDate(viewItem.issueDate)}</p></div>
                <div><p className="text-xs text-muted-foreground">Valid Until</p><p className="font-medium">{formatDate(viewItem.validUntil)}</p></div>
                <div><p className="text-xs text-muted-foreground">Status</p><p className="font-medium capitalize">{viewItem.status}</p></div>
                <div><p className="text-xs text-muted-foreground">Dispensed</p><p className="font-medium">{viewItem.dispensed ? "Yes" : "No"}</p></div>
              </div>
              <DialogFooter><Button variant="outline" onClick={() => setViewItem(null)}>Close</Button><Button onClick={() => viewItem && handlePrint(viewItem)}><Printer className="h-4 w-4 mr-2" /> Print</Button></DialogFooter>
            </div>
          )}
        </DialogContent>
      </Dialog>

      {/* Add Dialog */}
      <Dialog open={openAdd} onOpenChange={setOpenAdd}>
        <DialogContent className="max-w-2xl">
          <DialogHeader><DialogTitle>Add New Prescription</DialogTitle></DialogHeader>
          <form onSubmit={handleSubmit} className="space-y-4">
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div className="space-y-1.5"><Label>Patient Name</Label><Input name="patientName" required placeholder="Enter patient name" /></div>
              <div className="space-y-1.5"><Label>Doctor Name</Label><Input name="doctorName" required placeholder="Enter doctor name" /></div>
              <div className="space-y-1.5"><Label>Hospital</Label><Input name="hospital" required placeholder="Enter hospital name" /></div>
              <div className="space-y-1.5"><Label>Number of Medicines</Label><Input name="medicines" type="number" required placeholder="0" /></div>
              <div className="space-y-1.5"><Label>Valid Until</Label><Input name="validUntil" type="date" required /></div>
            </div>
            <DialogFooter><Button type="button" variant="outline" onClick={() => setOpenAdd(false)}>Cancel</Button><Button type="submit">Create Prescription</Button></DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </div>
  );
}

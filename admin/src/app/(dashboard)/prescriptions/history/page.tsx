"use client";

import { useState } from "react";
import { cn, formatDate } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Search, Download, Eye, ChevronLeft, ChevronRight, Clock, FileText } from "lucide-react";

interface HistoryEntry {
  id: string;
  action: string;
  prescriptionNumber: string;
  patientName: string;
  performedBy: string;
  details: string;
  date: string;
  timestamp: string;
}

const demoHistory: HistoryEntry[] = [
  { id: "1", action: "created", prescriptionNumber: "RX-2024-008", patientName: "Jennifer White", performedBy: "System", details: "New prescription received from Dr. Emily Ross", date: "2024-12-15", timestamp: "10:30 AM" },
  { id: "2", action: "dispensed", prescriptionNumber: "RX-2024-001", patientName: "John Smith", performedBy: "Sarah Wilson", details: "All medicines dispensed - Amoxicillin, Omeprazole, Paracetamol", date: "2024-12-15", timestamp: "11:15 AM" },
  { id: "3", action: "created", prescriptionNumber: "RX-2024-002", patientName: "Emily Davis", performedBy: "System", details: "New prescription received from Dr. Michael Park", date: "2024-12-14", timestamp: "09:45 AM" },
  { id: "4", action: "partial", prescriptionNumber: "RX-2024-006", patientName: "Sarah Johnson", performedBy: "Mike Johnson", details: "Partially dispensed - 1 of 2 medicines given", date: "2024-12-13", timestamp: "02:30 PM" },
  { id: "5", action: "dispensed", prescriptionNumber: "RX-2024-005", patientName: "David Brown", performedBy: "Sarah Wilson", details: "All medicines dispensed - 4 items processed", date: "2024-12-12", timestamp: "03:45 PM" },
  { id: "6", action: "expired", prescriptionNumber: "RX-2024-004", patientName: "Maria Garcia", performedBy: "System", details: "Prescription expired - validity period ended", date: "2024-12-11", timestamp: "12:00 AM" },
  { id: "7", action: "dispensed", prescriptionNumber: "RX-2024-007", patientName: "Michael Lee", performedBy: "Mike Johnson", details: "All medicines dispensed - 3 items processed", date: "2024-12-10", timestamp: "04:20 PM" },
  { id: "8", action: "created", prescriptionNumber: "RX-2024-003", patientName: "Robert Wilson", performedBy: "System", details: "New prescription received from Dr. James Lee", date: "2024-12-10", timestamp: "08:00 AM" },
  { id: "9", action: "modified", prescriptionNumber: "RX-2024-003", patientName: "Robert Wilson", performedBy: "Admin", details: "Dosage updated for Amoxicillin from 250mg to 500mg", date: "2024-12-09", timestamp: "01:15 PM" },
  { id: "10", action: "dispensed", prescriptionNumber: "RX-2024-003", patientName: "Robert Wilson", performedBy: "Sarah Wilson", details: "All medicines dispensed - 5 items processed", date: "2024-12-09", timestamp: "03:00 PM" },
];

const actionColors: Record<string, string> = {
  created: "bg-info/10 text-info border-info/20",
  dispensed: "bg-success/10 text-success border-success/20",
  partial: "bg-warning/10 text-warning border-warning/20",
  expired: "bg-muted text-muted-foreground border-border",
  modified: "bg-primary/10 text-primary border-primary/20",
  cancelled: "bg-destructive/10 text-destructive border-destructive/20",
};

export default function PrescriptionHistoryPage() {
  const [search, setSearch] = useState("");
  const [actionFilter, setActionFilter] = useState("all");
  const [currentPage, setCurrentPage] = useState(1);
  const itemsPerPage = 8;

  const filtered = demoHistory.filter((h) => {
    const matchSearch =
      h.prescriptionNumber.toLowerCase().includes(search.toLowerCase()) ||
      h.patientName.toLowerCase().includes(search.toLowerCase()) ||
      h.performedBy.toLowerCase().includes(search.toLowerCase());
    const matchAction = actionFilter === "all" || h.action === actionFilter;
    return matchSearch && matchAction;
  });

  const totalPages = Math.ceil(filtered.length / itemsPerPage);
  const paginated = filtered.slice((currentPage - 1) * itemsPerPage, currentPage * itemsPerPage);

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Prescription History</h1>
          <p className="text-muted-foreground mt-1">Track all prescription activities and changes ({filtered.length} entries)</p>
        </div>
        <Button variant="outline"><Download className="h-4 w-4 mr-2" /> Export History</Button>
      </div>

      <div className="bg-card rounded-xl border border-border p-4">
        <div className="flex flex-col sm:flex-row gap-3">
          <div className="relative flex-1">
            <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
            <input type="text" placeholder="Search history..." value={search} onChange={(e) => { setSearch(e.target.value); setCurrentPage(1); }} className="w-full pl-9 pr-4 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all" />
          </div>
          <select value={actionFilter} onChange={(e) => { setActionFilter(e.target.value); setCurrentPage(1); }} className="px-3 py-2.5 rounded-lg border border-border bg-background text-sm">
            <option value="all">All Actions</option>
            <option value="created">Created</option>
            <option value="dispensed">Dispensed</option>
            <option value="partial">Partial</option>
            <option value="expired">Expired</option>
            <option value="modified">Modified</option>
          </select>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Action</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Prescription</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden md:table-cell">Patient</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden lg:table-cell">Details</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden sm:table-cell">By</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Date</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              {paginated.map((h) => (
                <tr key={h.id} className="hover:bg-muted/30 transition-colors">
                  <td className="px-5 py-3.5"><span className={cn("inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-medium border capitalize", actionColors[h.action])}>{h.action}</span></td>
                  <td className="px-5 py-3.5"><span className="text-sm font-medium text-foreground">{h.prescriptionNumber}</span></td>
                  <td className="px-5 py-3.5 hidden md:table-cell"><span className="text-sm text-foreground">{h.patientName}</span></td>
                  <td className="px-5 py-3.5 hidden lg:table-cell"><span className="text-sm text-muted-foreground truncate max-w-[250px] block">{h.details}</span></td>
                  <td className="px-5 py-3.5 hidden sm:table-cell"><span className="text-sm text-foreground">{h.performedBy}</span></td>
                  <td className="px-5 py-3.5">
                    <div>
                      <p className="text-sm text-foreground">{formatDate(h.date)}</p>
                      <p className="text-xs text-muted-foreground">{h.timestamp}</p>
                    </div>
                  </td>
                  <td className="px-5 py-3.5 text-right"><button className="p-1 rounded-lg hover:bg-muted transition-colors"><Eye className="h-4 w-4 text-muted-foreground" /></button></td>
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
    </div>
  );
}

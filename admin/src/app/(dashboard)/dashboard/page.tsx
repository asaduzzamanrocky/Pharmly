import StatCard from "@/components/dashboard/StatCard";
import SalesChart from "@/components/charts/SalesChart";
import InventoryChart from "@/components/charts/InventoryChart";
import RecentSalesTable from "@/components/dashboard/RecentSalesTable";
import TopSellingMedicines from "@/components/dashboard/TopSellingMedicines";
import ExpiryAlertCard from "@/components/dashboard/ExpiryAlertCard";
import QuickActions from "@/components/dashboard/QuickActions";
import { formatCurrency } from "@/lib/utils";
import {
  DollarSign,
  ShoppingCart,
  Package,
  AlertTriangle,
  Clock,
  Ban,
  ClipboardList,
  TrendingUp,
} from "lucide-react";

// Demo data
const statCards = [
  {
    title: "Today's Sales",
    value: "$4,280",
    icon: ShoppingCart,
    change: 12.5,
    changeLabel: "vs yesterday",
    iconBg: "bg-accent/15",
    iconColor: "text-accent-foreground",
  },
  {
    title: "Total Revenue",
    value: "$128,450",
    icon: DollarSign,
    change: 8.2,
    changeLabel: "vs last month",
    iconBg: "bg-success/10",
    iconColor: "text-success",
  },
  {
    title: "Total Purchases",
    value: "$89,320",
    icon: TrendingUp,
    change: -3.1,
    changeLabel: "vs last month",
    iconBg: "bg-info/10",
    iconColor: "text-info",
  },
  {
    title: "Total Medicines",
    value: "1,248",
    icon: Package,
    change: 5,
    changeLabel: "new this month",
    iconBg: "bg-primary/10",
    iconColor: "text-primary",
  },
  {
    title: "Low Stock",
    value: "23",
    icon: AlertTriangle,
    change: 15,
    changeLabel: "needs attention",
    iconBg: "bg-warning/10",
    iconColor: "text-warning",
  },
  {
    title: "Expiring Soon",
    value: "18",
    icon: Clock,
    change: -5,
    changeLabel: "vs last week",
    iconBg: "bg-warning/10",
    iconColor: "text-warning",
  },
  {
    title: "Out of Stock",
    value: "7",
    icon: Ban,
    change: 2,
    changeLabel: "new items",
    iconBg: "bg-destructive/10",
    iconColor: "text-destructive",
  },
  {
    title: "Pending POs",
    value: "5",
    icon: ClipboardList,
    change: 0,
    changeLabel: "no change",
    iconBg: "bg-info/10",
    iconColor: "text-info",
  },
];

const salesData = [
  { month: "Jan", sales: 18500, purchases: 12400 },
  { month: "Feb", sales: 22300, purchases: 15600 },
  { month: "Mar", sales: 19800, purchases: 13200 },
  { month: "Apr", sales: 25400, purchases: 17800 },
  { month: "May", sales: 23100, purchases: 16100 },
  { month: "Jun", sales: 28900, purchases: 19500 },
  { month: "Jul", sales: 26700, purchases: 18200 },
  { month: "Aug", sales: 31200, purchases: 21400 },
  { month: "Sep", sales: 29800, purchases: 20100 },
  { month: "Oct", sales: 33500, purchases: 22800 },
  { month: "Nov", sales: 35200, purchases: 24100 },
  { month: "Dec", sales: 38100, purchases: 26300 },
];

const categoryData = [
  { category: "Antibiotics", value: 320 },
  { category: "Analgesics", value: 280 },
  { category: "Cardiovascular", value: 195 },
  { category: "Diabetes", value: 165 },
  { category: "Respiratory", value: 145 },
  { category: "Vitamins", value: 143 },
];

const recentSales = [
  { id: "1", invoiceNumber: "PH2401-0001", customerName: "John Smith", date: "2024-12-15", grandTotal: 156.80, paymentStatus: "paid", saleStatus: "completed", items: [{ quantity: 3 }] },
  { id: "2", invoiceNumber: "PH2401-0002", customerName: "Emily Davis", date: "2024-12-15", grandTotal: 89.50, paymentStatus: "paid", saleStatus: "completed", items: [{ quantity: 2 }] },
  { id: "3", invoiceNumber: "PH2401-0003", customerName: "Robert Wilson", date: "2024-12-14", grandTotal: 234.00, paymentStatus: "partial", saleStatus: "completed", items: [{ quantity: 5 }] },
  { id: "4", invoiceNumber: "PH2401-0004", customerName: "Maria Garcia", date: "2024-12-14", grandTotal: 67.25, paymentStatus: "paid", saleStatus: "completed", items: [{ quantity: 1 }] },
  { id: "5", invoiceNumber: "PH2401-0005", customerName: "David Brown", date: "2024-12-13", grandTotal: 312.00, paymentStatus: "unpaid", saleStatus: "pending", items: [{ quantity: 4 }] },
  { id: "6", invoiceNumber: "PH2401-0006", customerName: "Sarah Johnson", date: "2024-12-13", grandTotal: 45.75, paymentStatus: "paid", saleStatus: "completed", items: [{ quantity: 2 }] },
  { id: "7", invoiceNumber: "PH2401-0007", customerName: "Michael Lee", date: "2024-12-12", grandTotal: 178.50, paymentStatus: "paid", saleStatus: "completed", items: [{ quantity: 3 }] },
  { id: "8", invoiceNumber: "PH2401-0008", customerName: "Jennifer White", date: "2024-12-12", grandTotal: 92.00, paymentStatus: "partial", saleStatus: "completed", items: [{ quantity: 2 }] },
];

const topSelling = [
  { id: "1", name: "Amoxicillin 500mg", category: "Antibiotics", unitsSold: 245, revenue: 2450, stock: 156, image: "/img/products/amoxicillin.png" },
  { id: "2", name: "Paracetamol 500mg", category: "Analgesics", unitsSold: 312, revenue: 1560, stock: 420, image: "/img/products/paracetamol.png" },
  { id: "3", name: "Omeprazole 20mg", category: "Gastrointestinal", unitsSold: 189, revenue: 2835, stock: 89, image: "/img/products/omeprazole.png" },
  { id: "4", name: "Metformin 500mg", category: "Diabetes", unitsSold: 167, revenue: 2004, stock: 45, image: "/img/products/metformin.png" },
  { id: "5", name: "Amlodipine 5mg", category: "Cardiovascular", unitsSold: 143, revenue: 2145, stock: 78, image: "/img/products/amlodipine.png" },
  { id: "6", name: "Cetirizine 10mg", category: "Antihistamines", unitsSold: 198, revenue: 1188, stock: 210, image: "/img/products/cetirizine.png" },
  { id: "7", name: "Salbutamol Inhaler", category: "Respiratory", unitsSold: 87, revenue: 2610, stock: 34, image: "/img/products/salbutamol.png" },
  { id: "8", name: "Vitamin D3 1000IU", category: "Vitamins", unitsSold: 234, revenue: 1872, stock: 167, image: "/img/products/vitamin-d.png" },
];

const expiryAlerts = [
  { id: "1", medicineName: "Amoxicillin 250mg", batchNumber: "BAT-2024-015", expiryDate: "2024-12-22", quantity: 45 },
  { id: "2", medicineName: "Paracetamol Syrup", batchNumber: "BAT-2024-008", expiryDate: "2024-12-28", quantity: 30 },
  { id: "3", medicineName: "Ibuprofen 400mg", batchNumber: "BAT-2024-022", expiryDate: "2025-01-05", quantity: 67 },
  { id: "4", medicineName: "Cough Syrup DX", batchNumber: "BAT-2024-011", expiryDate: "2025-01-12", quantity: 23 },
  { id: "5", medicineName: "Vitamin B Complex", batchNumber: "BAT-2024-019", expiryDate: "2025-01-18", quantity: 89 },
];

export default function DashboardPage() {
  return (
    <div className="space-y-6">
      {/* Page Header */}
      <div>
        <h1 className="text-2xl font-bold text-foreground">Dashboard</h1>
        <p className="text-muted-foreground mt-1">
          Welcome back, Sarah. Here&apos;s your pharmacy overview.
        </p>
      </div>

      {/* Quick Actions */}
      <QuickActions />

      {/* Stat Cards */}
      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        {statCards.map((card) => (
          <StatCard
            key={card.title}
            title={card.title}
            value={card.value}
            icon={card.icon}
            change={card.change}
            changeLabel={card.changeLabel}
            iconBg={card.iconBg}
            iconColor={card.iconColor}
          />
        ))}
      </div>

      {/* Charts Row */}
      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div className="lg:col-span-2">
          <SalesChart data={salesData} />
        </div>
        <div>
          <InventoryChart data={categoryData} />
        </div>
      </div>

      {/* Recent Sales & Top Selling */}
      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div className="lg:col-span-2">
          <RecentSalesTable sales={recentSales} />
        </div>
        <div>
          <TopSellingMedicines medicines={topSelling} />
        </div>
      </div>

      {/* Expiry Alerts */}
      <ExpiryAlertCard alerts={expiryAlerts} />
    </div>
  );
}

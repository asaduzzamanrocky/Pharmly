export const dashboardStats = {
  todaySales: 4280,
  totalRevenue: 128450,
  totalPurchases: 89320,
  totalMedicines: 1248,
  lowStockMedicines: 23,
  expiringMedicines: 18,
  outOfStockMedicines: 7,
  pendingPurchaseOrders: 5,
};

export const salesChartData = [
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

export const salesByCategory = [
  { category: "Antibiotics", value: 32000 },
  { category: "Analgesics", value: 28000 },
  { category: "Cardiovascular", value: 19500 },
  { category: "Diabetes", value: 16500 },
  { category: "Respiratory", value: 14500 },
  { category: "Vitamins", value: 14300 },
];

export const recentSales = [
  { id: "1", invoiceNumber: "PH2401-0001", customerName: "John Smith", date: "2024-12-15", grandTotal: 156.80, paymentStatus: "paid", saleStatus: "completed", items: [{ quantity: 3 }] },
  { id: "2", invoiceNumber: "PH2401-0002", customerName: "Emily Davis", date: "2024-12-15", grandTotal: 89.50, paymentStatus: "paid", saleStatus: "completed", items: [{ quantity: 2 }] },
  { id: "3", invoiceNumber: "PH2401-0003", customerName: "Robert Wilson", date: "2024-12-14", grandTotal: 234.00, paymentStatus: "partial", saleStatus: "completed", items: [{ quantity: 5 }] },
  { id: "4", invoiceNumber: "PH2401-0004", customerName: "Maria Garcia", date: "2024-12-14", grandTotal: 67.25, paymentStatus: "paid", saleStatus: "completed", items: [{ quantity: 1 }] },
  { id: "5", invoiceNumber: "PH2401-0005", customerName: "David Brown", date: "2024-12-13", grandTotal: 312.00, paymentStatus: "unpaid", saleStatus: "pending", items: [{ quantity: 4 }] },
  { id: "6", invoiceNumber: "PH2401-0006", customerName: "Sarah Johnson", date: "2024-12-13", grandTotal: 45.75, paymentStatus: "paid", saleStatus: "completed", items: [{ quantity: 2 }] },
  { id: "7", invoiceNumber: "PH2401-0007", customerName: "Michael Lee", date: "2024-12-12", grandTotal: 178.50, paymentStatus: "paid", saleStatus: "completed", items: [{ quantity: 3 }] },
  { id: "8", invoiceNumber: "PH2401-0008", customerName: "Jennifer White", date: "2024-12-12", grandTotal: 92.00, paymentStatus: "partial", saleStatus: "completed", items: [{ quantity: 2 }] },
];

export const topSellingMedicines = [
  { id: "1", name: "Amoxicillin 500mg", category: "Antibiotics", unitsSold: 245, revenue: 2450, stock: 156 },
  { id: "2", name: "Paracetamol 500mg", category: "Analgesics", unitsSold: 312, revenue: 1560, stock: 420 },
  { id: "3", name: "Omeprazole 20mg", category: "Gastrointestinal", unitsSold: 189, revenue: 2835, stock: 89 },
  { id: "4", name: "Metformin 500mg", category: "Diabetes", unitsSold: 167, revenue: 2004, stock: 45 },
  { id: "5", name: "Amlodipine 5mg", category: "Cardiovascular", unitsSold: 143, revenue: 2145, stock: 78 },
  { id: "6", name: "Cetirizine 10mg", category: "Antihistamines", unitsSold: 198, revenue: 1188, stock: 210 },
  { id: "7", name: "Salbutamol Inhaler", category: "Respiratory", unitsSold: 87, revenue: 2610, stock: 34 },
  { id: "8", name: "Vitamin D3 1000IU", category: "Vitamins", unitsSold: 234, revenue: 1872, stock: 167 },
];

export const expiryAlerts = [
  { id: "1", medicineName: "Amoxicillin 250mg", batchNumber: "BAT-2024-015", expiryDate: "2024-12-22", quantity: 45 },
  { id: "2", medicineName: "Paracetamol Syrup", batchNumber: "BAT-2024-008", expiryDate: "2024-12-28", quantity: 30 },
  { id: "3", medicineName: "Ibuprofen 400mg", batchNumber: "BAT-2024-022", expiryDate: "2025-01-05", quantity: 67 },
  { id: "4", medicineName: "Cough Syrup DX", batchNumber: "BAT-2024-011", expiryDate: "2025-01-12", quantity: 23 },
  { id: "5", medicineName: "Vitamin B Complex", batchNumber: "BAT-2024-019", expiryDate: "2025-01-18", quantity: 89 },
];

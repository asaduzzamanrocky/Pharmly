export interface Medicine {
  id: string;
  name: string;
  genericName: string;
  sku: string;
  barcode: string;
  categoryId: string;
  brandId: string;
  dosageForm: string;
  strength: string;
  manufacturer: string;
  composition: string;
  packSize: string;
  unit: string;
  requiresPrescription: boolean;
  isControlled: boolean;
  storageInstructions: string;
  purchasePrice: number;
  sellingPrice: number;
  wholesalePrice: number;
  taxCategory: string;
  discountEligible: boolean;
  openingStock: number;
  currentStock: number;
  reorderLevel: number;
  minimumStock: number;
  maximumStock: number;
  defaultSupplierId: string;
  storageLocation: string;
  status: "active" | "inactive";
  image?: string;
  description: string;
  internalNotes: string;
  createdAt: string;
  updatedAt: string;
}

export interface MedicineCategory {
  id: string;
  name: string;
  description: string;
  icon: string;
  medicineCount: number;
}

export interface MedicineBrand {
  id: string;
  name: string;
  manufacturer: string;
  description: string;
  medicineCount: number;
}

export interface MedicineBatch {
  id: string;
  medicineId: string;
  batchNumber: string;
  manufacturer: string;
  supplierId: string;
  manufacturingDate: string;
  expiryDate: string;
  purchaseQuantity: number;
  remainingQuantity: number;
  purchasePrice: number;
  sellingPrice: number;
  status: "active" | "expired" | "depleted" | "quarantined";
}

export interface StockLevel {
  id: string;
  medicineId: string;
  location: string;
  availableQuantity: number;
  reservedQuantity: number;
  reorderLevel: number;
  lastUpdated: string;
}

export interface StockMovement {
  id: string;
  medicineId: string;
  batchId: string;
  type: "purchase" | "sale" | "sales-return" | "purchase-return" | "adjustment" | "transfer" | "opening-balance";
  quantity: number;
  quantityBefore: number;
  quantityAfter: number;
  reference: string;
  notes: string;
  date: string;
  userId: string;
}

export interface StockAdjustment {
  id: string;
  medicineId: string;
  batchId: string;
  currentQuantity: number;
  adjustmentType: "damaged" | "expired" | "lost" | "correction" | "opening-balance" | "other";
  quantityChange: number;
  reason: string;
  notes: string;
  date: string;
  authorizedBy: string;
}

export interface StockTransfer {
  id: string;
  medicineId: string;
  batchId: string;
  sourceLocation: string;
  destinationLocation: string;
  quantity: number;
  transferDate: string;
  reference: string;
  notes: string;
  status: "draft" | "pending" | "approved" | "in-transit" | "received" | "cancelled";
}

export interface Supplier {
  id: string;
  name: string;
  companyName: string;
  contactPerson: string;
  phone: string;
  email: string;
  address: string;
  city: string;
  country: string;
  taxId: string;
  paymentTerms: string;
  openingBalance: number;
  notes: string;
  status: "active" | "inactive";
}

export interface Customer {
  id: string;
  name: string;
  customerId: string;
  phone: string;
  email: string;
  address: string;
  groupId: string;
  dateOfBirth: string;
  notes: string;
  totalPurchases: number;
  outstandingBalance: number;
  status: "active" | "inactive";
}

export interface CustomerGroup {
  id: string;
  name: string;
  description: string;
  discountPercentage: number;
  customerCount: number;
}

export interface Prescription {
  id: string;
  reference: string;
  customerId: string;
  prescriberName: string;
  prescriberLicense: string;
  prescriptionDate: string;
  expiryDate: string;
  verificationStatus: "pending" | "verified" | "rejected" | "dispensed" | "partially-dispensed" | "cancelled";
  items: PrescriptionItem[];
  notes: string;
  relatedSaleId?: string;
  verifiedBy?: string;
  verifiedAt?: string;
}

export interface PrescriptionItem {
  id: string;
  medicineId: string;
  medicineName: string;
  dosage: string;
  quantity: number;
  refills: number;
  dispensedQuantity: number;
}

export interface Sale {
  id: string;
  invoiceNumber: string;
  customerId: string;
  customerName: string;
  items: SaleItem[];
  subtotal: number;
  discount: number;
  tax: number;
  grandTotal: number;
  paymentMethod: "cash" | "card" | "bank-transfer" | "mobile" | "other";
  paymentStatus: "paid" | "partial" | "unpaid" | "refunded";
  saleStatus: "completed" | "pending" | "cancelled" | "returned";
  prescriptionId?: string;
  createdAt: string;
  createdBy: string;
}

export interface SaleItem {
  id: string;
  medicineId: string;
  medicineName: string;
  batchId: string;
  batchNumber: string;
  quantity: number;
  unitPrice: number;
  discount: number;
  tax: number;
  total: number;
}

export interface SalesReturn {
  id: string;
  returnNumber: string;
  originalSaleId: string;
  originalInvoiceNumber: string;
  customerId: string;
  customerName: string;
  items: SalesReturnItem[];
  refundAmount: number;
  returnReason: string;
  returnDate: string;
  approvalStatus: "pending" | "approved" | "rejected";
  processedBy: string;
}

export interface SalesReturnItem {
  id: string;
  saleItemId: string;
  medicineId: string;
  medicineName: string;
  batchId: string;
  batchNumber: string;
  returnQuantity: number;
  unitPrice: number;
  refundAmount: number;
  restockable: boolean;
}

export interface PurchaseOrder {
  id: string;
  orderNumber: string;
  supplierId: string;
  supplierName: string;
  orderDate: string;
  expectedDeliveryDate: string;
  items: PurchaseOrderItem[];
  subtotal: number;
  discount: number;
  tax: number;
  shippingCost: number;
  totalAmount: number;
  paymentStatus: "unpaid" | "partial" | "paid";
  orderStatus: "draft" | "pending-approval" | "approved" | "ordered" | "partially-received" | "received" | "cancelled";
  notes: string;
  createdBy: string;
  createdAt: string;
}

export interface PurchaseOrderItem {
  id: string;
  medicineId: string;
  medicineName: string;
  batchNumber?: string;
  quantity: number;
  receivedQuantity: number;
  purchasePrice: number;
  discount: number;
  tax: number;
  total: number;
}

export interface GoodsReceipt {
  id: string;
  receiptNumber: string;
  purchaseOrderId: string;
  purchaseOrderNumber: string;
  supplierId: string;
  supplierName: string;
  receivedDate: string;
  items: GoodsReceiptItem[];
  totalReceived: number;
  totalDamaged: number;
  receivedBy: string;
  notes: string;
}

export interface GoodsReceiptItem {
  id: string;
  purchaseOrderItemId: string;
  medicineId: string;
  medicineName: string;
  batchNumber: string;
  manufacturingDate: string;
  expiryDate: string;
  orderedQuantity: number;
  receivedQuantity: number;
  damagedQuantity: number;
  purchasePrice: number;
}

export interface Payment {
  id: string;
  reference: string;
  type: "incoming" | "outgoing";
  relatedInvoice: string;
  customerId?: string;
  customerName?: string;
  supplierId?: string;
  supplierName?: string;
  date: string;
  amount: number;
  paymentMethod: "cash" | "card" | "bank-transfer" | "mobile" | "other";
  status: "completed" | "pending" | "failed" | "refunded";
  notes: string;
}

export interface Expense {
  id: string;
  title: string;
  category: string;
  amount: number;
  date: string;
  paymentMethod: "cash" | "card" | "bank-transfer" | "mobile" | "other";
  reference: string;
  description: string;
  createdBy: string;
}

export interface Income {
  id: string;
  source: string;
  category: string;
  amount: number;
  date: string;
  paymentMethod: "cash" | "card" | "bank-transfer" | "mobile" | "other";
  reference: string;
  notes: string;
}

export interface CashRegister {
  id: string;
  cashierId: string;
  cashierName: string;
  openingBalance: number;
  cashSales: number;
  cashExpenses: number;
  cashRefunds: number;
  expectedClosingBalance: number;
  actualClosingBalance: number;
  difference: number;
  status: "open" | "closed";
  openedAt: string;
  closedAt?: string;
}

export interface StaffMember {
  id: string;
  name: string;
  email: string;
  phone: string;
  roleId: string;
  roleName: string;
  status: "active" | "inactive";
  lastActive: string;
  avatar?: string;
}

export interface Role {
  id: string;
  name: string;
  description: string;
  permissions: string[];
  staffCount: number;
}

export interface Permission {
  id: string;
  name: string;
  description: string;
  module: string;
}

export interface Notification {
  id: string;
  title: string;
  message: string;
  type: "info" | "warning" | "success" | "error";
  category: string;
  isRead: boolean;
  link?: string;
  createdAt: string;
}

export interface PharmacySettings {
  general: {
    applicationName: string;
    language: string;
    dateFormat: string;
    timeFormat: string;
    timezone: string;
    currency: string;
    numberFormat: string;
  };
  profile: {
    pharmacyName: string;
    logo: string;
    address: string;
    phone: string;
    email: string;
    website: string;
    registrationInfo: string;
    licenseInfo: string;
  };
  business: {
    defaultWarehouse: string;
    defaultStockLocation: string;
    defaultUnit: string;
    defaultCustomer: string;
  };
  tax: {
    taxName: string;
    taxRate: number;
    calculationMethod: string;
    inclusivePricing: boolean;
  };
  payment: {
    cashEnabled: boolean;
    cardEnabled: boolean;
    bankTransferEnabled: boolean;
    mobileEnabled: boolean;
    otherEnabled: boolean;
  };
  invoice: {
    prefix: string;
    nextNumber: number;
    footerText: string;
    showLogo: boolean;
  };
}

export interface NavItem {
  title: string;
  href: string;
  icon: string;
  children?: NavItem[];
}

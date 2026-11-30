import {
  Upload,
  MapPin,
  MessageSquare,
  LayoutDashboard,
  Globe,
  Bot,
  Pill,
  Tags,
  Building2,
  FlaskConical,
  Layers,
  PackagePlus,
  Lock,
  History,
  Stethoscope as DoctorIcon,
  Boxes,
  PackageSearch,
  CalendarClock,
  AlertTriangle,
  ArrowLeftRight,
  ShoppingCart,
  Receipt,
  RotateCcw,
  FileText,
  PackageCheck,
  Truck,
  Users,
  UserCog,
  CircleDollarSign,
  Wallet,
  Landmark,
  BarChart3,
  TrendingUp,
  TrendingDown,
  ClipboardList,
  PieChart,
  ReceiptText,
  Shield,
  UserCog as StaffIcon,
  Settings,
  Stethoscope,
  type LucideIcon,
} from "lucide-react";

export interface NavItem {
  title: string;
  href: string;
  icon: LucideIcon;
  children?: NavItem[];
  badge?: string;
  /** Only these roles see the entry (and its children). Missing = everyone who can sign in. */
  roles?: string[];
}

/** The menu without the entries the current user cannot open (the API still enforces access). */
export function visibleNavigation(hasRole: (...roles: string[]) => boolean): NavItem[] {
  const ok = (n: NavItem) => !n.roles || hasRole(...n.roles);
  return navigation.filter(ok).map((n) => (n.children ? { ...n, children: n.children.filter(ok) } : n));
}

export const navigation: NavItem[] = [
  {
    title: "Dashboard",
    href: "/dashboard",
    icon: LayoutDashboard,
  },
  {
    title: "Inventory",
    href: "/inventory",
    icon: Pill,
    children: [
      { title: "Medicines", href: "/inventory/medicines", icon: Pill },
      { title: "Controlled List", href: "/inventory/controlled-list", icon: Lock, roles: ["Admin"] },
      { title: "Import Catalogue", href: "/inventory/import", icon: Upload, roles: ["Admin"] },
      { title: "Medicine photos", href: "/inventory/images", icon: Upload, roles: ["Admin", "Manager"] },
      { title: "Photos missing", href: "/inventory/images/missing", icon: Upload, roles: ["Admin", "Manager"] },
      { title: "Picture review", href: "/inventory/images/review", icon: PackageCheck, roles: ["Admin", "Manager", "Pharmacist"] },
      { title: "Import images (ZIP)", href: "/inventory/images/zip", icon: Upload, roles: ["Admin"] },
      { title: "Medicine descriptions", href: "/inventory/monographs", icon: FileText, roles: ["Admin", "Manager", "Pharmacist"] },
      { title: "Pack Sizes to Review", href: "/inventory/pack-review", icon: PackageCheck, roles: ["Admin"] },
      { title: "Categories", href: "/inventory/categories", icon: Tags },
      { title: "Generics", href: "/inventory/generics", icon: FlaskConical },
      { title: "Drug Classes", href: "/inventory/drug-classes", icon: Layers },
      { title: "Brands", href: "/inventory/brands", icon: Building2 },
      { title: "Units", href: "/inventory/units", icon: Boxes },
      { title: "Receive Stock", href: "/inventory/receive-stock", icon: PackagePlus },
      { title: "Batches", href: "/inventory/batches", icon: PackageSearch },
      { title: "Controlled Drugs", href: "/inventory/controlled-register", icon: Lock },
      { title: "Stock Levels", href: "/inventory/stock", icon: Boxes },
      { title: "Expiry Management", href: "/inventory/expiry", icon: CalendarClock },
      { title: "Stock Adjustments", href: "/inventory/adjustments", icon: AlertTriangle },
      { title: "Stock Transfers", href: "/inventory/transfers", icon: ArrowLeftRight },
    ],
  },
  {
    title: "Sales",
    href: "/sales",
    icon: ShoppingCart,
    children: [
      { title: "Point of Sale", href: "/sales/pos", icon: ShoppingCart },
      { title: "All Sales", href: "/sales/all", icon: Receipt },
      { title: "Online Orders", href: "/sales/online-orders", icon: Globe },
      { title: "Medicine Requests", href: "/sales/requests", icon: MessageSquare, roles: ["Admin", "Manager", "Pharmacist"] },
      { title: "Sales Returns", href: "/sales/returns", icon: RotateCcw },
      { title: "Invoices", href: "/sales/invoices", icon: FileText },
    ],
  },
  {
    title: "Purchases",
    href: "/purchases",
    icon: PackageCheck,
    children: [
      { title: "Purchase Orders", href: "/purchases/orders", icon: ClipboardList },
      { title: "All Purchases", href: "/purchases/all", icon: PackageCheck },
      { title: "Purchase Returns", href: "/purchases/returns", icon: RotateCcw },
      { title: "Suppliers", href: "/purchases/suppliers", icon: Truck },
      { title: "Supplier Dues", href: "/purchases/dues", icon: Landmark },
      { title: "Goods Received", href: "/purchases/goods-received", icon: PackageCheck },
    ],
  },
  {
    title: "Customers",
    href: "/customers",
    icon: Users,
    children: [
      { title: "All Customers", href: "/customers/all", icon: Users },
      { title: "Doctors", href: "/customers/doctors", icon: DoctorIcon },
      { title: "Customer Dues", href: "/customers/dues", icon: Wallet },
    ],
  },
  {
    title: "Prescriptions",
    href: "/prescriptions",
    icon: Stethoscope,
    roles: ["Admin", "Pharmacist"],   // health records: a Manager, Cashier or Delivery user cannot open them
    children: [
      { title: "Prescription Queue", href: "/prescriptions/all", icon: FileText },
    ],
  },
  {
    title: "Finance",
    href: "/finance",
    icon: CircleDollarSign,
    children: [
      { title: "Expenses", href: "/finance/expenses", icon: TrendingDown },
      { title: "Cash Register", href: "/finance/cash-register", icon: Wallet },
      { title: "Shift History", href: "/finance/shifts", icon: History },
    ],
  },
  {
    title: "Reports",
    href: "/reports",
    icon: BarChart3,
    children: [
      { title: "Sales Reports", href: "/reports/sales", icon: TrendingUp },
      { title: "Purchase Reports", href: "/reports/purchases", icon: TrendingDown },
      { title: "Inventory Reports", href: "/reports/inventory", icon: PieChart },
      { title: "Expiry Reports", href: "/reports/expiry", icon: CalendarClock },
      { title: "Profit & Loss", href: "/reports/profit-loss", icon: BarChart3 },
      { title: "Tax Reports", href: "/reports/tax", icon: ReceiptText },
      { title: "Customer Dues Report", href: "/reports/customers", icon: Users },
      { title: "Supplier Dues Report", href: "/reports/supplier-dues", icon: Truck },
      { title: "Controlled Drug Report", href: "/reports/controlled", icon: Lock },
    ],
  },
  {
    title: "Storefront",
    href: "/storefront",
    icon: Globe,
    roles: ["Admin", "Manager"],
    children: [
      { title: "Overview", href: "/storefront", icon: Globe },
      { title: "Home page", href: "/storefront/home", icon: LayoutDashboard },
      { title: "Header and footer", href: "/storefront/menus", icon: Layers },
      { title: "Theme and sharing", href: "/storefront/theme", icon: Tags, roles: ["Admin"] },
    ],
  },
  {
    title: "AI Agents",
    href: "/agents",
    icon: Bot,
    children: [{ title: "Agent Inbox", href: "/agents/inbox", icon: Bot }],
  },
  {
    title: "Staff & Access",
    href: "/staff",
    icon: StaffIcon,
    children: [
      { title: "Staff Members", href: "/staff/members", icon: Users },
      { title: "Roles", href: "/staff/roles", icon: Shield },
      { title: "Permissions", href: "/staff/permissions", icon: UserCog },
    ],
  },
  {
    title: "Settings",
    href: "/settings",
    icon: Settings,
    children: [
      { title: "Business", href: "/settings/business", icon: Landmark },
      { title: "Shop identity", href: "/settings/identity", icon: Landmark, roles: ["Admin"] },
      { title: "Content pages", href: "/settings/pages", icon: FileText, roles: ["Admin", "Manager"] },
      { title: "Branches", href: "/settings/branches", icon: Building2 },
      { title: "Delivery", href: "/settings/delivery", icon: Truck, roles: ["Admin"] },
      { title: "Locations", href: "/settings/locations", icon: MapPin, roles: ["Admin"] },
      { title: "Audit Log", href: "/settings/audit-log", icon: History },
    ],
  },
];

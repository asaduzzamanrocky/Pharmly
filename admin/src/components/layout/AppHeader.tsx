"use client";

import BranchSwitcher from "@/components/layout/BranchSwitcher";
import { useLang } from "@/lib/i18n";
import { useState } from "react";
import { usePathname } from "next/navigation";
import Link from "next/link";
import Image from "next/image";
import {
  Menu,
  Search,
  ChevronRight,
  Moon,
  Sun,
  X,
  User,
  LogOut,
  ChevronDown,
} from "lucide-react";
import { cn } from "@/lib/utils";
import { useTheme } from "@/components/providers/ThemeProvider";
import { useAuth } from "@/components/providers/AuthProvider";

interface AppHeaderProps {
  onMobileMenuToggle: () => void;
}

const breadcrumbMap: Record<string, string> = {
  dashboard: "Dashboard",
  inventory: "Inventory",
  medicines: "Medicines",
  categories: "Categories",
  generics: "Generics",
  doctors: "Doctors",
  shifts: "Shift History",
  "online-orders": "Online Orders",
  dues: "Dues",
  agents: "AI Agents",
  branches: "Branches",
  "audit-log": "Audit Log",
  inbox: "Agent Inbox",
  controlled: "Controlled Drug Report",
  "supplier-dues": "Supplier Dues Report",
  "controlled-register": "Controlled Drug Register",
  "drug-classes": "Drug Classes",
  "receive-stock": "Receive Stock",
  brands: "Brands",
  units: "Units",
  batches: "Batches",
  stock: "Stock Levels",
  expiry: "Expiry Management",
  adjustments: "Stock Adjustments",
  transfers: "Stock Transfers",
  barcodes: "Barcode Management",
  sales: "Sales",
  pos: "Point of Sale",
  all: "All",
  returns: "Returns",
  invoices: "Invoices",
  purchases: "Purchases",
  orders: "Purchase Orders",
  suppliers: "Suppliers",
  "goods-received": "Goods Received",
  customers: "Customers",
  prescriptions: "Prescriptions",
  details: "Details",
  history: "History",
  finance: "Finance",
  expenses: "Expenses",
  "cash-register": "Cash Register",
  reports: "Reports",
  "sales-reports": "Sales Reports",
  "purchase-reports": "Purchase Reports",
  "inventory-reports": "Inventory Reports",
  "expiry-reports": "Expiry Reports",
  "profit-loss": "Profit & Loss",
  tax: "Tax Reports",
  staff: "Staff & Access",
  members: "Staff Members",
  roles: "Roles",
  permissions: "Permissions",
  settings: "Settings",
  business: "Business",
};

export default function AppHeader({ onMobileMenuToggle }: AppHeaderProps) {
  const pathname = usePathname();
  const { theme, toggleTheme } = useTheme();
  const { lang, setLang, t } = useLang();
  const { user, signOut } = useAuth();
  const [searchOpen, setSearchOpen] = useState(false);
  const [userMenuOpen, setUserMenuOpen] = useState(false);

  const segments = pathname.split("/").filter(Boolean);
  const breadcrumbs = segments.map((segment, index) => ({
    label: t(breadcrumbMap[segment] || segment),
    href: "/" + segments.slice(0, index + 1).join("/"),
    isLast: index === segments.length - 1,
  }));

  return (
    <header className="sticky top-0 z-30 h-14 sm:h-16 bg-card border-b border-border flex items-center px-3 sm:px-4 lg:px-6 gap-2 sm:gap-4" role="banner">
      {/* Mobile menu toggle */}
      <button
        onClick={onMobileMenuToggle}
        className="lg:hidden p-2 rounded-lg hover:bg-muted transition-colors"
        aria-label="Open navigation menu"
        type="button"
      >
        <Menu className="h-5 w-5 text-foreground" />
      </button>

      {/* Breadcrumbs */}
      <nav className="hidden md:flex items-center gap-1 text-sm min-w-0" aria-label="Breadcrumb">
        <Link
          href="/dashboard"
          className="text-muted-foreground hover:text-foreground transition-colors shrink-0"
        >
          {t("Home")}
        </Link>
        {breadcrumbs.map((crumb) => (
          <span key={crumb.href} className="flex items-center gap-1 min-w-0">
            <ChevronRight className="h-3.5 w-3.5 text-muted-foreground shrink-0" />
            {crumb.isLast ? (
              <span className="text-foreground font-medium truncate">{crumb.label}</span>
            ) : (
              <Link
                href={crumb.href}
                className="text-muted-foreground hover:text-foreground transition-colors truncate"
              >
                {crumb.label}
              </Link>
            )}
          </span>
        ))}
      </nav>

      <div className="flex-1" />

      {/* Search */}
      <div className="relative hidden sm:block flex-1 max-w-md">
        <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" aria-hidden="true" />
        <input
          type="search"
          placeholder="Search medicines, sales..."
          aria-label="Search medicines, sales, and more"
          className="pl-9 pr-4 py-2 w-full rounded-lg border border-border bg-muted/50 text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all"
        />
      </div>

      {/* Mobile search */}
      <button
        onClick={() => setSearchOpen(!searchOpen)}
        className="sm:hidden p-2 rounded-lg hover:bg-muted transition-colors"
        aria-label="Open search"
        type="button"
      >
        <Search className="h-5 w-5 text-foreground" />
      </button>

      {/* Mobile search overlay */}
      {searchOpen && (
        <>
          <div
            className="fixed inset-0 z-40 bg-black/50 sm:hidden"
            onClick={() => setSearchOpen(false)}
            aria-hidden="true"
          />
          <div className="fixed top-0 left-0 right-0 z-50 p-4 bg-card border-b border-border sm:hidden" role="dialog" aria-label="Search">
            <div className="relative">
              <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" aria-hidden="true" />
              <input
                type="search"
                placeholder="Search medicines, sales..."
                aria-label="Search medicines, sales, and more"
                autoFocus
                className="w-full pl-9 pr-10 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all"
              />
              <button
                onClick={() => setSearchOpen(false)}
                className="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                aria-label="Close search"
                type="button"
              >
                <X className="h-4 w-4" />
              </button>
            </div>
          </div>
        </>
      )}

      {/* Language toggle */}
      <button
        onClick={() => setLang(lang === "en" ? "bn" : "en")}
        className="px-2 py-1.5 rounded-lg hover:bg-muted transition-colors text-sm font-medium text-foreground"
        aria-label={t("Switch language")}
        title={t("Switch language")}
        type="button"
      >
        {lang === "en" ? "বাংলা" : "English"}
      </button>

      {/* Theme toggle */}
      <button
        onClick={toggleTheme}
        className="p-2 rounded-lg hover:bg-muted transition-colors"
        aria-label="Toggle theme"
      >
        {theme === "dark" ? (
          <Sun className="h-5 w-5 text-foreground" />
        ) : (
          <Moon className="h-5 w-5 text-foreground" />
        )}
      </button>

      <BranchSwitcher />

      {/* User */}
      <div className="relative">
        <button
          onClick={() => setUserMenuOpen(!userMenuOpen)}
          className="hidden md:flex items-center gap-2 pl-3 border-l border-border hover:bg-muted/50 rounded-lg py-1.5 pr-2 transition-colors"
        >
          <div className="w-8 h-8 rounded-full overflow-hidden bg-primary flex items-center justify-center shrink-0">
            <Image src="/img/avatar/default.jpg" alt={user.name} width={32} height={32} className="w-full h-full object-cover" />
          </div>
          <div className="hidden lg:block text-left">
            <p className="text-sm font-medium text-foreground leading-tight">
              {user.name}
            </p>
            <p className="text-xs text-muted-foreground">{user.roles[0] ?? "Staff"}</p>
          </div>
          <ChevronDown className={cn("h-4 w-4 text-muted-foreground transition-transform duration-200", userMenuOpen && "rotate-180")} />
        </button>

        {/* Mobile user icon */}
        <button
          onClick={() => setUserMenuOpen(!userMenuOpen)}
          className="md:hidden p-1 rounded-full overflow-hidden hover:bg-muted transition-colors"
          aria-label="User menu"
          type="button"
        >
          <div className="w-8 h-8 rounded-full overflow-hidden bg-primary flex items-center justify-center">
            <Image src="/img/avatar/default.jpg" alt={user.name} width={32} height={32} className="w-full h-full object-cover" />
          </div>
        </button>

        {userMenuOpen && (
          <>
            <div className="fixed inset-0 z-40" onClick={() => setUserMenuOpen(false)} />
            <div className="absolute right-0 top-full mt-2 w-64 bg-card rounded-xl border border-border shadow-lg z-50 overflow-hidden">
              {/* User info */}
              <div className="p-4 border-b border-border bg-muted/30">
                <div className="flex items-center gap-3">
                  <div className="w-10 h-10 rounded-full overflow-hidden bg-primary flex items-center justify-center shrink-0">
                    <Image src="/img/avatar/default.jpg" alt={user.name} width={40} height={40} className="w-full h-full object-cover" />
                  </div>
                  <div className="min-w-0">
                    <p className="text-sm font-semibold text-foreground truncate">{user.name}</p>
                    <p className="text-xs text-muted-foreground truncate">{user.email}</p>
                    <span className="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-accent/15 text-accent-foreground mt-1">{user.roles[0] ?? "Staff"}</span>
                  </div>
                </div>
              </div>

              {/* Menu items */}
              <div className="py-2">
                <Link
                  href="/profile"
                  onClick={() => setUserMenuOpen(false)}
                  className="flex items-center gap-3 px-4 py-2.5 text-sm text-foreground hover:bg-muted transition-colors"
                >
                  <User className="h-4 w-4 text-muted-foreground" />
                  My Profile
                </Link>
              </div>

              {/* Logout */}
              <div className="border-t border-border py-2">
                <button
                  type="button"
                  onClick={() => { setUserMenuOpen(false); signOut(); }}
                  className="w-full flex items-center gap-3 px-4 py-2.5 text-sm text-destructive hover:bg-destructive/5 transition-colors"
                >
                  <LogOut className="h-4 w-4" />
                  Sign Out
                </button>
              </div>
            </div>
          </>
        )}
      </div>
    </header>
  );
}

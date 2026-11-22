"use client";

import { withBase } from "@/lib/basePath";
import { useState } from "react";
import { useLang } from "@/lib/i18n";
import Link from "next/link";
import Image from "next/image";
import { usePathname } from "next/navigation";
import { cn } from "@/lib/utils";
import { visibleNavigation, type NavItem as NavItemType } from "@/config/navigation";
import { ChevronDown, LogOut, Pill } from "lucide-react";
import { useAuth } from "@/components/providers/AuthProvider";

interface SidebarNavItemProps {
  item: NavItemType;
  openMenu: string | null;
  setOpenMenu: (href: string | null) => void;
}

function SidebarNavItem({ item, openMenu, setOpenMenu }: SidebarNavItemProps) {
  const { t } = useLang();
  const pathname = usePathname();
  const isOpen = openMenu === item.href;
  const isActive =
    pathname === item.href || pathname.startsWith(item.href + "/");
  const hasChildren = item.children && item.children.length > 0;

  if (hasChildren) {
    return (
      <div>
        <button
          onClick={() => setOpenMenu(isOpen ? null : item.href)}
          className={cn(
            "flex items-center gap-3 w-full rounded-lg px-3 py-2.5 text-sm font-medium transition-all duration-200",
            isActive
              ? "bg-accent/10 text-accent"
              : "text-sidebar-foreground/70 hover:bg-white/5 hover:text-sidebar-foreground"
          )}
        >
          <item.icon className="h-5 w-5 shrink-0" />
          <span className="flex-1 text-left">{t(item.title)}</span>
          <ChevronDown
            className={cn(
              "h-4 w-4 transition-transform duration-200",
              isOpen && "rotate-180"
            )}
          />
        </button>
        {isOpen && (
          <div className="ml-4 mt-1 space-y-0.5 border-l border-white/10 pl-3">
            {item.children!.map((child) => (
              <Link
                key={child.href}
                href={child.href}
                className={cn(
                  "flex items-center gap-3 rounded-lg px-3 py-2 text-sm transition-all duration-200",
                  pathname === child.href
                    ? "bg-accent/15 text-accent font-medium"
                    : "text-sidebar-foreground/60 hover:bg-white/5 hover:text-sidebar-foreground"
                )}
              >
                <child.icon className="h-4 w-4 shrink-0" />
                <span>{t(child.title)}</span>
              </Link>
            ))}
          </div>
        )}
      </div>
    );
  }

  return (
    <Link
      href={item.href}
      className={cn(
        "flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition-all duration-200",
        isActive
          ? "bg-accent/10 text-accent"
          : "text-sidebar-foreground/70 hover:bg-white/5 hover:text-sidebar-foreground"
      )}
    >
      <item.icon className="h-5 w-5 shrink-0" />
      <span>{t(item.title)}</span>
    </Link>
  );
}

export default function AppSidebar() {
  const { user, signOut, hasRole } = useAuth();
  const navigation = visibleNavigation(hasRole);
  const { t } = useLang();
  const pathname = usePathname();
  // The menu group of the current page is open. A click opens or closes another one, but only for the page it was made on,
  // so moving to another page shows that page's group again. (Derived from the route: no state set inside an effect.)
  const activeParent =
    navigation.find((item) =>
      item.children?.some((child) => pathname === child.href || pathname.startsWith(child.href + "/"))
    )?.href ?? null;
  const [choice, setChoice] = useState<{ path: string; href: string | null } | null>(null);
  const openMenu = choice && choice.path === pathname ? choice.href : activeParent;
  const setOpenMenu = (href: string | null) => setChoice({ path: pathname, href });

  return (
    <aside className="fixed left-0 top-0 z-40 h-screen w-64 bg-sidebar flex flex-col">
      {/* Logo */}
      <Link href="/dashboard" className="flex items-center gap-3 px-4 h-16 shrink-0 border-b border-white/10 hover:bg-white/5 transition-colors">
        <div className="flex items-center justify-center w-9 h-9 rounded-lg bg-accent shrink-0">
          <Pill className="h-5 w-5 text-sidebar" />
        </div>
        <div className="flex flex-col">
          <span className="text-white font-bold text-lg leading-tight">
            PharmaFlow
          </span>
          <span className="text-sidebar-foreground/50 text-xs">
            Inventory Management
          </span>
        </div>
      </Link>

      {/* Navigation */}
      <nav className="flex-1 min-h-0 overflow-y-auto py-4 px-3 space-y-1 scrollbar-thin">
        {navigation.map((item) => (
          <SidebarNavItem
            key={item.href}
            item={item}
            openMenu={openMenu}
            setOpenMenu={setOpenMenu}
          />
        ))}
      </nav>

      {/* User */}
      <div className="shrink-0 border-t border-white/10 p-4">
        <Link href="/profile" className="flex items-center gap-3 hover:bg-white/5 rounded-lg p-1.5 transition-colors">
          <div className="w-9 h-9 rounded-full overflow-hidden bg-accent/20 flex items-center justify-center shrink-0">
            <Image src={withBase("/img/avatar/default.jpg")} alt={user.name} width={36} height={36} className="w-full h-full object-cover" />
          </div>
          <div className="flex-1 min-w-0">
            <p className="text-white text-sm font-medium truncate">
              {user.name}
            </p>
            <p className="text-sidebar-foreground/50 text-xs truncate">
              {user.roles[0] ?? "Staff"}
            </p>
          </div>
          <button
            onClick={(e) => {
              e.preventDefault();
              e.stopPropagation();
              signOut();
            }}
            className="text-sidebar-foreground/40 hover:text-red-400 transition-colors"
            title={t("Sign Out")}
          >
            <LogOut className="h-4 w-4" />
          </button>
        </Link>
      </div>
    </aside>
  );
}

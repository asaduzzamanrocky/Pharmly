"use client";

import { withBase } from "@/lib/basePath";
import { useState } from "react";
import { useLang } from "@/lib/i18n";
import Link from "next/link";
import Image from "next/image";
import { usePathname } from "next/navigation";
import { cn } from "@/lib/utils";
import { visibleNavigation, type NavItem as NavItemType } from "@/config/navigation";
import { ChevronDown, X, Pill } from "lucide-react";
import { useAuth } from "@/components/providers/AuthProvider";

interface MobileSidebarProps {
  open: boolean;
  onClose: () => void;
}

interface MobileNavItemProps {
  item: NavItemType;
  onClose: () => void;
  openMenu: string | null;
  setOpenMenu: (href: string | null) => void;
}

function MobileNavItem({
  item,
  onClose,
  openMenu,
  setOpenMenu,
}: MobileNavItemProps) {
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
            "flex items-center gap-3 w-full rounded-lg px-3 py-2.5 text-sm font-medium transition-all",
            isActive
              ? "bg-accent/10 text-accent"
              : "text-sidebar-foreground/70 hover:bg-white/5"
          )}
        >
          <item.icon className="h-5 w-5 shrink-0" />
          <span className="flex-1 text-left">{t(item.title)}</span>
          <ChevronDown
            className={cn(
              "h-4 w-4 transition-transform",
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
                onClick={onClose}
                className={cn(
                  "flex items-center gap-3 rounded-lg px-3 py-2 text-sm transition-all",
                  pathname === child.href
                    ? "bg-accent/15 text-accent font-medium"
                    : "text-sidebar-foreground/60 hover:bg-white/5"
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
      onClick={onClose}
      className={cn(
        "flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition-all",
        isActive
          ? "bg-accent/10 text-accent"
          : "text-sidebar-foreground/70 hover:bg-white/5"
      )}
    >
      <item.icon className="h-5 w-5 shrink-0" />
      <span>{t(item.title)}</span>
    </Link>
  );
}

export default function MobileSidebar({ open, onClose }: MobileSidebarProps) {
  const { user, hasRole } = useAuth();
  const navigation = visibleNavigation(hasRole);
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
    <>
      {/* Overlay */}
      {open && (
        <div
          className="fixed inset-0 bg-black/50 z-50 lg:hidden"
          onClick={onClose}
        />
      )}

      {/* Sidebar */}
      <div
        className={cn(
          "fixed left-0 top-0 z-50 h-screen w-72 bg-sidebar flex flex-col transform transition-transform duration-300 lg:hidden",
          open ? "translate-x-0" : "-translate-x-full"
        )}
      >
        {/* Logo */}
        <div className="flex items-center justify-between px-4 h-16 shrink-0 border-b border-white/10">
          <div className="flex items-center gap-3">
            <div className="flex items-center justify-center w-9 h-9 rounded-lg bg-accent">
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
          </div>
          <button
            onClick={onClose}
            className="text-sidebar-foreground/60 hover:text-white"
            aria-label="Close menu"
            type="button"
          >
            <X className="h-5 w-5" />
          </button>
        </div>

        {/* Navigation — scrollable */}
        <nav className="flex-1 min-h-0 overflow-y-auto py-4 px-3 space-y-1 scrollbar-thin">
          {navigation.map((item) => (
            <MobileNavItem
              key={item.href}
              item={item}
              onClose={onClose}
              openMenu={openMenu}
              setOpenMenu={setOpenMenu}
            />
          ))}
        </nav>

        {/* User — pinned at bottom */}
        <div className="shrink-0 border-t border-white/10 p-4">
          <Link href="/profile" onClick={onClose} className="flex items-center gap-3 hover:bg-white/5 rounded-lg p-1.5 transition-colors">
            <div className="w-9 h-9 rounded-full overflow-hidden bg-accent/20 flex items-center justify-center shrink-0">
              <Image src={withBase("/img/avatar/default.jpg")} alt={user.name} width={36} height={36} className="w-full h-full object-cover" />
            </div>
            <div>
              <p className="text-white text-sm font-medium">{user.name}</p>
              <p className="text-sidebar-foreground/50 text-xs">
                {user.roles[0] ?? "Staff"}
              </p>
            </div>
          </Link>
        </div>
      </div>
    </>
  );
}

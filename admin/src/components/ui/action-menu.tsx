"use client";

import { useState, useEffect, useRef } from "react";
import { cn } from "@/lib/utils";
import { MoreHorizontal } from "lucide-react";

interface ActionMenuItem {
  label: string;
  icon: React.ComponentType<{ className?: string }>;
  onClick: () => void;
  destructive?: boolean;
}

interface ActionMenuProps {
  items: ActionMenuItem[];
  /** Global key to ensure only one menu is open at a page level */
  activeMenu: string | null;
  /** Unique ID for this menu instance */
  menuId: string;
  /** Callback to set the active menu globally */
  setActiveMenu: (id: string | null) => void;
}

export default function ActionMenu({
  items,
  activeMenu,
  menuId,
  setActiveMenu,
}: ActionMenuProps) {
  const isOpen = activeMenu === menuId;
  const menuRef = useRef<HTMLDivElement>(null);

  // Close on click outside
  useEffect(() => {
    if (!isOpen) return;

    const handleClickOutside = (e: MouseEvent) => {
      if (menuRef.current && !menuRef.current.contains(e.target as Node)) {
        setActiveMenu(null);
      }
    };

    // Delay adding listener to avoid immediate close
    const timer = setTimeout(() => {
      document.addEventListener("mousedown", handleClickOutside);
    }, 0);

    return () => {
      clearTimeout(timer);
      document.removeEventListener("mousedown", handleClickOutside);
    };
  }, [isOpen, setActiveMenu]);

  // Close on Escape key
  useEffect(() => {
    if (!isOpen) return;

    const handleEscape = (e: KeyboardEvent) => {
      if (e.key === "Escape") {
        setActiveMenu(null);
      }
    };

    document.addEventListener("keydown", handleEscape);
    return () => document.removeEventListener("keydown", handleEscape);
  }, [isOpen, setActiveMenu]);

  const toggle = () => {
    setActiveMenu(isOpen ? null : menuId);
  };

  return (
    <div className="relative" ref={menuRef}>
      <button
        onClick={toggle}
        className="p-1.5 rounded-lg hover:bg-muted transition-colors"
        aria-label="Actions"
      >
        <MoreHorizontal className="h-4 w-4 text-muted-foreground" />
      </button>

      {isOpen && (
        <div className="absolute right-0 top-full mt-1 w-44 bg-card rounded-lg border border-border shadow-lg z-50 py-1 max-h-60 overflow-y-auto scrollbar-thin">
          {items.map((item, index) => (
            <button
              key={index}
              onClick={() => {
                item.onClick();
                setActiveMenu(null);
              }}
              className={cn(
                "flex items-center gap-2 w-full px-3 py-2.5 text-sm transition-colors",
                item.destructive
                  ? "text-destructive hover:bg-destructive/5"
                  : "text-foreground hover:bg-muted"
              )}
            >
              <item.icon className="h-4 w-4 shrink-0" />
              <span>{item.label}</span>
            </button>
          ))}
        </div>
      )}
    </div>
  );
}

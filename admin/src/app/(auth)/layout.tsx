"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { cn } from "@/lib/utils";
import { ArrowLeft } from "lucide-react";

const authLinks = [
  { label: "Login", href: "/login" },
  { label: "Register", href: "/register" },
  { label: "Forgot Password", href: "/forgot-password" },
];

export default function AuthLayout({
  children,
}: {
  children: React.ReactNode;
}) {
  const pathname = usePathname();

  return (
    <div className="min-h-screen bg-[#003032] flex flex-col">
      {/* Top Navigation */}
      <div className="w-full px-4 py-3 sm:py-4">
        <div className="max-w-md mx-auto flex items-center justify-between">
          <Link
            href="/dashboard"
            className="inline-flex items-center gap-2 text-xs sm:text-sm text-slate-400 hover:text-white transition-colors"
          >
            <ArrowLeft className="h-3.5 w-3.5 sm:h-4 sm:w-4" />
            Back to Dashboard
          </Link>
        </div>
      </div>

      {/* Auth Tab Navigation */}
      <div className="w-full px-4">
        <div className="max-w-md mx-auto">
          <div className="flex bg-white/5 rounded-xl p-1 mb-4 sm:mb-6">
            {authLinks.map((link) => (
              <Link
                key={link.href}
                href={link.href}
                className={cn(
                  "flex-1 text-center py-2 px-2 sm:px-3 text-xs sm:text-sm font-medium rounded-lg transition-all duration-200",
                  pathname === link.href
                    ? "bg-[#C9F15A] text-[#003032] shadow-sm"
                    : "text-slate-400 hover:text-white hover:bg-white/5"
                )}
              >
                {link.label}
              </Link>
            ))}
          </div>
        </div>
      </div>

      {/* Page Content */}
      <div className="flex-1 flex items-center justify-center p-4 sm:p-6">
        <div className="w-full max-w-md">
          {children}
        </div>
      </div>

      {/* Footer */}
      <div className="w-full px-4 py-3 sm:py-4 text-center">
        <p className="text-xs text-slate-500">
          &copy; {new Date().getFullYear()} PharmaLy. All rights reserved.
        </p>
      </div>
    </div>
  );
}

"use client";

import Link from "next/link";
import { ArrowLeft } from "lucide-react";

export default function AuthLayout({
  children,
}: {
  children: React.ReactNode;
}) {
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

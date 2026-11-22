"use client";

import { useState } from "react";
import AppSidebar from "./AppSidebar";
import AppHeader from "./AppHeader";
import MobileSidebar from "./MobileSidebar";
import ResetDemo from "@/components/demo/ResetDemo";

export default function AppLayout({ children }: { children: React.ReactNode }) {
  const [mobileMenuOpen, setMobileMenuOpen] = useState(false);

  return (
    <div className="min-h-screen bg-soft-bg">
      {/* Skip to content — accessibility & SEO */}
      <a href="#main-content" className="skip-link">
        Skip to main content
      </a>

      {/* Desktop Sidebar */}
      <div className="hidden lg:block">
        <AppSidebar />
      </div>

      {/* Mobile Sidebar */}
      <MobileSidebar
        open={mobileMenuOpen}
        onClose={() => setMobileMenuOpen(false)}
      />

      {/* Main Content */}
      <div className="lg:ml-64 min-h-screen transition-all duration-300">
        <AppHeader onMobileMenuToggle={() => setMobileMenuOpen(true)} />
        <main id="main-content" className="p-3 sm:p-4 lg:p-6 xl:p-8" role="main">
          <ResetDemo />
          {children}
        </main>
      </div>
    </div>
  );
}

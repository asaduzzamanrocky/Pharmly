"use client";

import { Button } from "@/components/ui/button";
import { Pill, Home, ArrowLeft } from "lucide-react";
import Link from "next/link";

export default function NotFoundPage() {
  return (
    <div className="min-h-screen bg-[#003032] flex items-center justify-center p-4">
      <div className="text-center space-y-6">
        <div className="inline-flex items-center gap-2 mb-2">
          <div className="w-10 h-10 rounded-xl bg-[#C9F15A] flex items-center justify-center">
            <Pill className="h-5 w-5 text-[#003032]" />
          </div>
          <span className="text-2xl font-bold text-white">PharmaLy</span>
        </div>

        <div className="py-8">
          <p className="text-7xl font-bold text-[#C9F15A]">404</p>
          <h1 className="text-2xl font-bold text-white mt-4">Page Not Found</h1>
          <p className="text-slate-400 mt-2 max-w-md mx-auto">
            Sorry, the page you are looking for doesn&apos;t exist or has been moved.
          </p>
        </div>

        <div className="flex items-center justify-center gap-3">
          <Link href="/dashboard">
            <Button variant="accent">
              <Home className="h-4 w-4 mr-2" />
              Go to Dashboard
            </Button>
          </Link>
          <Button
            variant="outline"
            onClick={() => window.history.back()}
          >
            <ArrowLeft className="h-4 w-4 mr-2" />
            Go Back
          </Button>
        </div>
      </div>
    </div>
  );
}

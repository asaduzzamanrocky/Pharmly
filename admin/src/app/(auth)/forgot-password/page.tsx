"use client";

import { useState } from "react";
import { Button } from "@/components/ui/button";
import { Pill, Mail, ArrowLeft, CheckCircle } from "lucide-react";

export default function ForgotPasswordPage() {
  const [email, setEmail] = useState("");
  const [isSubmitted, setIsSubmitted] = useState(false);
  const [isLoading, setIsLoading] = useState(false);

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    setIsLoading(true);
    setTimeout(() => {
      setIsLoading(false);
      setIsSubmitted(true);
    }, 1500);
  };

  return (
    <div className="space-y-4 sm:space-y-6">
      {/* Logo */}
      <div className="text-center">
        <div className="inline-flex items-center gap-2 mb-3 sm:mb-4">
          <div className="w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-[#C9F15A] flex items-center justify-center">
            <Pill className="h-4 w-4 sm:h-5 sm:w-5 text-[#003032]" />
          </div>
          <span className="text-xl sm:text-2xl font-bold text-white">PharmaLy</span>
        </div>
        <h1 className="text-lg sm:text-xl font-semibold text-white">Forgot password?</h1>
        <p className="text-xs sm:text-sm text-slate-400 mt-1">
          Enter your email and we&apos;ll send you a reset link
        </p>
      </div>

      {/* Card */}
      <div className="bg-white rounded-2xl p-5 sm:p-8 shadow-xl">
        {isSubmitted ? (
          <div className="text-center space-y-4 py-4">
            <div className="w-16 h-16 rounded-full bg-success/10 flex items-center justify-center mx-auto">
              <CheckCircle className="h-8 w-8 text-success" />
            </div>
            <h2 className="text-lg font-semibold text-gray-900">Check your email</h2>
            <p className="text-sm text-gray-500">
              We&apos;ve sent a password reset link to <span className="font-medium text-gray-700">{email}</span>
            </p>
            <p className="text-xs text-gray-400">
              Didn&apos;t receive the email? Check your spam folder or try again.
            </p>
            <div className="pt-4">
              <a href="/login" className="inline-flex items-center gap-2 text-sm font-medium text-[#003032] hover:underline">
                <ArrowLeft className="h-4 w-4" />
                Back to login
              </a>
            </div>
          </div>
        ) : (
          <form onSubmit={handleSubmit} className="space-y-5">
            <div>
              <label className="text-sm font-medium text-gray-700 mb-1.5 block">Email Address</label>
              <div className="relative">
                <Mail className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-gray-400" />
                <input
                  type="email"
                  placeholder="admin@pharmaly.com"
                  value={email}
                  onChange={(e) => setEmail(e.target.value)}
                  required
                  className="w-full pl-10 pr-4 py-2.5 rounded-lg border border-gray-200 bg-gray-50 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#C9F15A]/30 focus:border-[#C9F15A] transition-all"
                />
              </div>
            </div>

            <Button
              type="submit"
              variant="accent"
              className="w-full"
              size="lg"
              disabled={isLoading}
            >
              {isLoading ? "Sending reset link..." : "Send Reset Link"}
            </Button>

            <div className="text-center pt-2">
              <a href="/login" className="inline-flex items-center gap-2 text-sm font-medium text-gray-500 hover:text-[#003032]">
                <ArrowLeft className="h-4 w-4" />
                Back to login
              </a>
            </div>
          </form>
        )}
      </div>
    </div>
  );
}

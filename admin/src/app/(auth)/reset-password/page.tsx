"use client";

import { useState } from "react";
import { Button } from "@/components/ui/button";
import { Pill, Lock, Eye, EyeOff, CheckCircle, ArrowLeft } from "lucide-react";

export default function ResetPasswordPage() {
  const [password, setPassword] = useState("");
  const [confirmPassword, setConfirmPassword] = useState("");
  const [showPassword, setShowPassword] = useState(false);
  const [showConfirm, setShowConfirm] = useState(false);
  const [isSuccess, setIsSuccess] = useState(false);
  const [isLoading, setIsLoading] = useState(false);

  const passwordChecks = [
    { label: "At least 8 characters", valid: password.length >= 8 },
    { label: "Contains uppercase letter", valid: /[A-Z]/.test(password) },
    { label: "Contains lowercase letter", valid: /[a-z]/.test(password) },
    { label: "Contains a number", valid: /\d/.test(password) },
    { label: "Passwords match", valid: password === confirmPassword && confirmPassword.length > 0 },
  ];

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    setIsLoading(true);
    setTimeout(() => {
      setIsLoading(false);
      setIsSuccess(true);
    }, 1500);
  };

  return (
    <div className="space-y-6">
      {/* Logo */}
      <div className="text-center">
        <div className="inline-flex items-center gap-2 mb-4">
          <div className="w-10 h-10 rounded-xl bg-[#C9F15A] flex items-center justify-center">
            <Pill className="h-5 w-5 text-[#003032]" />
          </div>
          <span className="text-2xl font-bold text-white">PharmaLy</span>
        </div>
        <h1 className="text-xl font-semibold text-white">Reset your password</h1>
        <p className="text-sm text-slate-400 mt-1">Create a new strong password</p>
      </div>

      {/* Card */}
      <div className="bg-white rounded-2xl p-8 shadow-xl">
        {isSuccess ? (
          <div className="text-center space-y-4 py-4">
            <div className="w-16 h-16 rounded-full bg-success/10 flex items-center justify-center mx-auto">
              <CheckCircle className="h-8 w-8 text-success" />
            </div>
            <h2 className="text-lg font-semibold text-gray-900">Password reset successful!</h2>
            <p className="text-sm text-gray-500">
              Your password has been updated. You can now sign in with your new password.
            </p>
            <div className="pt-4">
              <a href="/login">
                <Button variant="accent" size="lg">
                  Sign In
                </Button>
              </a>
            </div>
          </div>
        ) : (
          <form onSubmit={handleSubmit} className="space-y-5">
            <div>
              <label className="text-sm font-medium text-gray-700 mb-1.5 block">New Password</label>
              <div className="relative">
                <Lock className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-gray-400" />
                <input
                  type={showPassword ? "text" : "password"}
                  placeholder="Enter new password"
                  value={password}
                  onChange={(e) => setPassword(e.target.value)}
                  className="w-full pl-10 pr-11 py-2.5 rounded-lg border border-gray-200 bg-gray-50 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#C9F15A]/30 focus:border-[#C9F15A] transition-all"
                />
                <button
                  type="button"
                  onClick={() => setShowPassword(!showPassword)}
                  className="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600"
                >
                  {showPassword ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
                </button>
              </div>
            </div>

            <div>
              <label className="text-sm font-medium text-gray-700 mb-1.5 block">Confirm Password</label>
              <div className="relative">
                <Lock className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-gray-400" />
                <input
                  type={showConfirm ? "text" : "password"}
                  placeholder="Confirm new password"
                  value={confirmPassword}
                  onChange={(e) => setConfirmPassword(e.target.value)}
                  className="w-full pl-10 pr-11 py-2.5 rounded-lg border border-gray-200 bg-gray-50 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#C9F15A]/30 focus:border-[#C9F15A] transition-all"
                />
                <button
                  type="button"
                  onClick={() => setShowConfirm(!showConfirm)}
                  className="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600"
                >
                  {showConfirm ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
                </button>
              </div>
            </div>

            {/* Password requirements */}
            <div className="space-y-2">
              <p className="text-xs font-medium text-gray-500">Password requirements:</p>
              {passwordChecks.map((check) => (
                <div key={check.label} className="flex items-center gap-2">
                  <div className={`w-1.5 h-1.5 rounded-full ${check.valid ? "bg-success" : "bg-gray-300"}`} />
                  <span className={`text-xs ${check.valid ? "text-success" : "text-gray-400"}`}>{check.label}</span>
                </div>
              ))}
            </div>

            <Button
              type="submit"
              variant="accent"
              className="w-full"
              size="lg"
              disabled={isLoading || !passwordChecks.every((c) => c.valid)}
            >
              {isLoading ? "Resetting password..." : "Reset Password"}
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

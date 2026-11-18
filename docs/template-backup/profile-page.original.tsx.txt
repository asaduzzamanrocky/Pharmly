"use client";

import { useState, useRef } from "react";
import Image from "next/image";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from "@/components/ui/dialog";
import { toast } from "sonner";
import { useTheme } from "@/components/providers/ThemeProvider";
import {
  Save, Camera, Lock, Eye, EyeOff, Bell, Mail, Smartphone,
  Upload, X, RotateCcw, CheckCircle,
} from "lucide-react";

export default function ProfilePage() {
  const { theme } = useTheme();
  const [name, setName] = useState("Sarah Wilson");
  const [email, setEmail] = useState("sarah@pharmaly.com");
  const [phone, setPhone] = useState("+1-555-2001");
  const [role, setRole] = useState("Pharmacist");
  const [department, setDepartment] = useState("Pharmacy");
  const [currentPassword, setCurrentPassword] = useState("");
  const [newPassword, setNewPassword] = useState("");
  const [confirmPassword, setConfirmPassword] = useState("");
  const [showCurrent, setShowCurrent] = useState(false);
  const [showNew, setShowNew] = useState(false);
  const [emailNotif, setEmailNotif] = useState(true);
  const [pushNotif, setPushNotif] = useState(true);
  const [smsNotif, setSmsNotif] = useState(false);

  // Avatar state
  const [avatarSrc, setAvatarSrc] = useState<string>("/img/avatar/default.jpg");
  const [showUploadDialog, setShowUploadDialog] = useState(false);
  const [previewImage, setPreviewImage] = useState<string | null>(null);
  const [uploading, setUploading] = useState(false);
  const fileInputRef = useRef<HTMLInputElement>(null);

  const handleFileSelect = (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;
    if (!file.type.startsWith("image/")) {
      toast.error("Please select an image file");
      return;
    }
    if (file.size > 5 * 1024 * 1024) {
      toast.error("Image must be under 5MB");
      return;
    }
    const reader = new FileReader();
    reader.onload = (ev) => {
      setPreviewImage(ev.target?.result as string);
      setShowUploadDialog(true);
    };
    reader.readAsDataURL(file);
    e.target.value = "";
  };

  const handleUploadConfirm = () => {
    if (!previewImage) return;
    setUploading(true);
    setTimeout(() => {
      setAvatarSrc(previewImage);
      setShowUploadDialog(false);
      setPreviewImage(null);
      setUploading(false);
      toast.success("Profile photo updated!");
    }, 600);
  };

  const handleRemoveAvatar = () => {
    const defaultImg = theme === "dark" ? "/img/avatar/default-dark.jpg" : "/img/avatar/default.jpg";
    setAvatarSrc(defaultImg);
    toast.success("Photo removed — using default avatar");
  };

  const initials = name.split(" ").map(n => n[0]).join("").toUpperCase().slice(0, 2);

  return (
    <div className="space-y-4 sm:space-y-6">
      <div className="page-header">
        <div>
          <h1 className="page-title">My Profile</h1>
          <p className="page-subtitle">Manage your personal information and preferences</p>
        </div>
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-3 gap-4 sm:gap-6">
        {/* Avatar Card */}
        <div className="bg-card rounded-xl border border-border p-6 text-center">
          <div className="relative w-28 h-28 mx-auto group">
            {/* Avatar Image */}
            <div className="w-28 h-28 rounded-full overflow-hidden border-4 border-border bg-muted flex items-center justify-center">
              {avatarSrc ? (
                <Image
                  src={avatarSrc}
                  alt={`${name}'s profile photo`}
                  width={112}
                  height={112}
                  className="w-full h-full object-cover"
                  priority
                />
              ) : (
                <span className="text-3xl font-bold text-primary">{initials}</span>
              )}
            </div>

            {/* Camera overlay on hover */}
            <button
              onClick={() => fileInputRef.current?.click()}
              className="absolute inset-0 rounded-full bg-black/50 opacity-0 group-hover:opacity-100 flex flex-col items-center justify-center transition-opacity"
              aria-label="Change profile photo"
              type="button"
            >
              <Camera className="h-6 w-6 text-white mb-1" />
              <span className="text-[10px] font-medium text-white">Change</span>
            </button>

            {/* Status dot */}
            <div className="absolute bottom-1 right-1 w-5 h-5 rounded-full bg-success border-2 border-card flex items-center justify-center">
              <CheckCircle className="h-3 w-3 text-white" />
            </div>
          </div>

          {/* Hidden file input */}
          <input
            ref={fileInputRef}
            type="file"
            accept="image/*"
            onChange={handleFileSelect}
            className="hidden"
            aria-label="Upload profile photo"
          />

          <h2 className="text-lg font-semibold text-foreground mt-4">{name}</h2>
          <p className="text-sm text-muted-foreground">{role} &middot; {department}</p>

          {/* Action buttons */}
          <div className="mt-4 flex flex-col gap-2">
            <Button variant="accent" size="sm" onClick={() => fileInputRef.current?.click()}>
              <Upload className="h-4 w-4 mr-1.5" /> Upload Photo
            </Button>
            {avatarSrc !== "/img/avatar/default.jpg" && avatarSrc !== "/img/avatar/default-dark.jpg" && (
              <Button variant="outline" size="sm" onClick={handleRemoveAvatar}>
                <X className="h-4 w-4 mr-1.5" /> Remove Photo
              </Button>
            )}
          </div>

          <div className="mt-4 pt-4 border-t border-border space-y-2 text-left">
            <div className="flex justify-between text-sm">
              <span className="text-muted-foreground">Status</span>
              <span className="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-success/10 text-success">Active</span>
            </div>
            <div className="flex justify-between text-sm">
              <span className="text-muted-foreground">Joined</span>
              <span className="text-foreground">Mar 15, 2022</span>
            </div>
            <div className="flex justify-between text-sm">
              <span className="text-muted-foreground">Last Active</span>
              <span className="text-foreground">Today</span>
            </div>
          </div>
        </div>

        {/* Right column */}
        <div className="lg:col-span-2 space-y-4 sm:space-y-6">
          {/* Personal Info */}
          <div className="bg-card rounded-xl border border-border p-4 sm:p-6 space-y-4">
            <h2 className="font-semibold text-foreground text-lg">Personal Information</h2>
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label htmlFor="profile-name" className="text-sm font-medium text-foreground mb-1.5 block">Full Name</label>
                <input
                  id="profile-name"
                  type="text"
                  value={name}
                  onChange={(e) => setName(e.target.value)}
                  className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all"
                />
              </div>
              <div>
                <label htmlFor="profile-email" className="text-sm font-medium text-foreground mb-1.5 block">Email</label>
                <input
                  id="profile-email"
                  type="email"
                  value={email}
                  onChange={(e) => setEmail(e.target.value)}
                  className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all"
                />
              </div>
              <div>
                <label htmlFor="profile-phone" className="text-sm font-medium text-foreground mb-1.5 block">Phone</label>
                <input
                  id="profile-phone"
                  type="tel"
                  value={phone}
                  onChange={(e) => setPhone(e.target.value)}
                  className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all"
                />
              </div>
              <div>
                <label htmlFor="profile-role" className="text-sm font-medium text-foreground mb-1.5 block">Role</label>
                <input
                  id="profile-role"
                  type="text"
                  value={role}
                  disabled
                  className="w-full px-3 py-2.5 rounded-lg border border-border bg-muted text-sm text-muted-foreground"
                />
              </div>
            </div>
            <div className="flex justify-end">
              <Button variant="accent" onClick={() => toast.success("Profile updated!")}>
                <Save className="h-4 w-4 mr-2" /> Save Changes
              </Button>
            </div>
          </div>

          {/* Change Password */}
          <div className="bg-card rounded-xl border border-border p-4 sm:p-6 space-y-4">
            <div className="flex items-center gap-2">
              <Lock className="h-5 w-5 text-primary" />
              <h2 className="font-semibold text-foreground text-lg">Change Password</h2>
            </div>
            <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
              <div>
                <label htmlFor="current-pw" className="text-sm font-medium text-foreground mb-1.5 block">Current Password</label>
                <div className="relative">
                  <input
                    id="current-pw"
                    type={showCurrent ? "text" : "password"}
                    value={currentPassword}
                    onChange={(e) => setCurrentPassword(e.target.value)}
                    className="w-full px-3 py-2.5 pr-10 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30"
                    placeholder="Current password"
                  />
                  <button type="button" onClick={() => setShowCurrent(!showCurrent)} className="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground" aria-label={showCurrent ? "Hide current password" : "Show current password"}>
                    {showCurrent ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
                  </button>
                </div>
              </div>
              <div>
                <label htmlFor="new-pw" className="text-sm font-medium text-foreground mb-1.5 block">New Password</label>
                <div className="relative">
                  <input
                    id="new-pw"
                    type={showNew ? "text" : "password"}
                    value={newPassword}
                    onChange={(e) => setNewPassword(e.target.value)}
                    className="w-full px-3 py-2.5 pr-10 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30"
                    placeholder="New password"
                  />
                  <button type="button" onClick={() => setShowNew(!showNew)} className="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground" aria-label={showNew ? "Hide new password" : "Show new password"}>
                    {showNew ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
                  </button>
                </div>
              </div>
              <div>
                <label htmlFor="confirm-pw" className="text-sm font-medium text-foreground mb-1.5 block">Confirm Password</label>
                <input
                  id="confirm-pw"
                  type="password"
                  value={confirmPassword}
                  onChange={(e) => setConfirmPassword(e.target.value)}
                  className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30"
                  placeholder="Confirm password"
                />
              </div>
            </div>
            <div className="flex justify-end">
              <Button variant="accent" onClick={() => {
                if (!currentPassword || !newPassword) { toast.error("Please fill in password fields"); return; }
                if (newPassword !== confirmPassword) { toast.error("Passwords do not match"); return; }
                toast.success("Password updated!");
                setCurrentPassword(""); setNewPassword(""); setConfirmPassword("");
              }}>
                <Lock className="h-4 w-4 mr-2" /> Update Password
              </Button>
            </div>
          </div>

          {/* Notification Preferences */}
          <div className="bg-card rounded-xl border border-border p-4 sm:p-6 space-y-4">
            <div className="flex items-center gap-2">
              <Bell className="h-5 w-5 text-primary" />
              <h2 className="font-semibold text-foreground text-lg">Notification Preferences</h2>
            </div>
            <div className="space-y-3">
              {[
                { label: "Email Notifications", desc: "Receive notifications via email", icon: Mail, enabled: emailNotif, setEnabled: setEmailNotif },
                { label: "Push Notifications", desc: "Receive browser push notifications", icon: Bell, enabled: pushNotif, setEnabled: setPushNotif },
                { label: "SMS Notifications", desc: "Receive text message alerts", icon: Smartphone, enabled: smsNotif, setEnabled: setSmsNotif },
              ].map((opt) => (
                <div key={opt.label} className="flex items-center justify-between p-3 rounded-lg hover:bg-muted/30 transition-colors">
                  <div className="flex items-center gap-3">
                    <opt.icon className="h-4 w-4 text-muted-foreground" />
                    <div>
                      <p className="text-sm font-medium text-foreground">{opt.label}</p>
                      <p className="text-xs text-muted-foreground">{opt.desc}</p>
                    </div>
                  </div>
                  <button onClick={() => opt.setEnabled(!opt.enabled)} className="relative" aria-label={`Toggle ${opt.label}`}>
                    <div className={`w-11 h-6 rounded-full transition-colors ${opt.enabled ? "bg-primary" : "bg-border"}`} />
                    <div className={`absolute left-0.5 top-0.5 w-5 h-5 rounded-full bg-white transition-transform ${opt.enabled ? "translate-x-5" : ""}`} />
                  </button>
                </div>
              ))}
            </div>
          </div>
        </div>
      </div>

      {/* Upload Preview Dialog */}
      <Dialog open={showUploadDialog} onOpenChange={setShowUploadDialog}>
        <DialogContent className="dialog-responsive max-w-md">
          <DialogHeader>
            <DialogTitle className="flex items-center gap-2">
              <Camera className="h-5 w-5 text-primary" />
              Update Profile Photo
            </DialogTitle>
          </DialogHeader>

          <div className="space-y-4">
            {/* Preview */}
            <div className="flex justify-center">
              <div className="relative w-40 h-40 rounded-full overflow-hidden border-4 border-border bg-muted">
                {previewImage && (
                  <Image
                    src={previewImage}
                    alt="Avatar preview"
                    width={160}
                    height={160}
                    className="w-full h-full object-cover"
                  />
                )}
              </div>
            </div>

            <p className="text-center text-sm text-muted-foreground">
              Your new photo will be displayed on your profile and in the header.
            </p>

            {/* Re-select */}
            <div className="flex justify-center">
              <Button variant="outline" size="sm" onClick={() => fileInputRef.current?.click()}>
                <RotateCcw className="h-4 w-4 mr-1.5" /> Choose Different Photo
              </Button>
            </div>
          </div>

          <DialogFooter>
            <Button variant="outline" onClick={() => { setShowUploadDialog(false); setPreviewImage(null); }}>Cancel</Button>
            <Button onClick={handleUploadConfirm} disabled={uploading}>
              {uploading ? (
                <>
                  <div className="w-4 h-4 border-2 border-accent-foreground/30 border-t-accent-foreground rounded-full animate-spin mr-1.5" />
                  Uploading...
                </>
              ) : (
                <>
                  <CheckCircle className="h-4 w-4 mr-1.5" /> Save Photo
                </>
              )}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}

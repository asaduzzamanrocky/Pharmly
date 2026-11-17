"use client";

import { useState } from "react";
import { Button } from "@/components/ui/button";
import { Save, Camera, Shield } from "lucide-react";

export default function PharmacyProfilePage() {
  const [pharmacyName, setPharmacyName] = useState("PharmaLy Pharmacy");
  const [licenseNumber, setLicenseNumber] = useState("PH-2024-NYC-00123");
  const [licenseExpiry, setLicenseExpiry] = useState("2025-12-31");
  const [taxId, setTaxId] = useState("12-3456789");
  const [registrationNumber, setRegistrationNumber] = useState("REG-NY-2024-0456");
  const [description, setDescription] = useState("Full-service pharmacy providing prescription medications, over-the-counter products, and health consultations.");
  const [ownerName, setOwnerName] = useState("Dr. James Taylor");
  const [establishedYear, setEstablishedYear] = useState("2020");

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Pharmacy Profile</h1>
          <p className="text-muted-foreground mt-1">Manage your pharmacy profile and licensing information</p>
        </div>
        <Button><Save className="h-4 w-4 mr-2" /> Save Changes</Button>
      </div>

      <div className="bg-card rounded-xl border border-border p-6 space-y-6">
        <h2 className="font-semibold text-foreground text-lg">Logo &amp; Branding</h2>
        <div className="flex items-center gap-6">
          <div className="w-24 h-24 rounded-2xl bg-primary/10 flex items-center justify-center border-2 border-dashed border-border">
            <Camera className="h-8 w-8 text-muted-foreground" />
          </div>
          <div>
            <Button variant="outline" size="sm">Upload Logo</Button>
            <p className="text-xs text-muted-foreground mt-2">Recommended: 200x200px, PNG or JPG</p>
          </div>
        </div>
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label className="text-sm font-medium text-foreground mb-1.5 block">Pharmacy Name</label>
            <input type="text" value={pharmacyName} onChange={(e) => setPharmacyName(e.target.value)} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all" />
          </div>
          <div>
            <label className="text-sm font-medium text-foreground mb-1.5 block">Owner / Director</label>
            <input type="text" value={ownerName} onChange={(e) => setOwnerName(e.target.value)} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all" />
          </div>
          <div>
            <label className="text-sm font-medium text-foreground mb-1.5 block">Established Year</label>
            <input type="text" value={establishedYear} onChange={(e) => setEstablishedYear(e.target.value)} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all" />
          </div>
          <div className="sm:col-span-2">
            <label className="text-sm font-medium text-foreground mb-1.5 block">Description</label>
            <textarea value={description} onChange={(e) => setDescription(e.target.value)} rows={3} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all resize-none" />
          </div>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border p-6 space-y-6">
        <div className="flex items-center gap-2">
          <Shield className="h-5 w-5 text-primary" />
          <h2 className="font-semibold text-foreground text-lg">Licensing Information</h2>
        </div>
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label className="text-sm font-medium text-foreground mb-1.5 block">License Number</label>
            <input type="text" value={licenseNumber} onChange={(e) => setLicenseNumber(e.target.value)} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all" />
          </div>
          <div>
            <label className="text-sm font-medium text-foreground mb-1.5 block">License Expiry</label>
            <input type="date" value={licenseExpiry} onChange={(e) => setLicenseExpiry(e.target.value)} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all" />
          </div>
          <div>
            <label className="text-sm font-medium text-foreground mb-1.5 block">Tax ID / EIN</label>
            <input type="text" value={taxId} onChange={(e) => setTaxId(e.target.value)} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all" />
          </div>
          <div>
            <label className="text-sm font-medium text-foreground mb-1.5 block">Registration Number</label>
            <input type="text" value={registrationNumber} onChange={(e) => setRegistrationNumber(e.target.value)} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all" />
          </div>
        </div>
      </div>
    </div>
  );
}

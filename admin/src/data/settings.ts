import type { PharmacySettings } from "@/types";

export const defaultSettings: PharmacySettings = {
  general: {
    applicationName: "PharmaLy",
    language: "en",
    dateFormat: "YYYY-MM-DD",
    timeFormat: "24h",
    timezone: "America/New_York",
    currency: "USD",
    numberFormat: "1,234.56",
  },
  profile: {
    pharmacyName: "MediCare Plus",
    logo: "/logo.png",
    address: "456 Health Avenue, Medical District, New York, NY 10001",
    phone: "+1-555-100-2000",
    email: "info@medicareplus.com",
    website: "www.medicareplus.com",
    registrationInfo: "PH-REG-2024-5678",
    licenseInfo: "PH-LIC-2024-1234 | Expires: 2026-12-31",
  },
  business: {
    defaultWarehouse: "Main Warehouse",
    defaultStockLocation: "Shelf A-1",
    defaultUnit: "strip",
    defaultCustomer: "Walk-in Customer",
  },
  tax: {
    taxName: "Sales Tax",
    taxRate: 10,
    calculationMethod: "exclusive",
    inclusivePricing: false,
  },
  payment: {
    cashEnabled: true,
    cardEnabled: true,
    bankTransferEnabled: true,
    mobileEnabled: true,
    otherEnabled: true,
  },
  invoice: {
    prefix: "INV",
    nextNumber: 20251001,
    footerText: "Thank you for your purchase! For queries, contact us at info@medicareplus.com",
    showLogo: true,
  },
};

// Picture review, open-licence fetch and ZIP import (the API: api/medicine-images/*).

export const FORM_KINDS = ["tablet", "capsule", "syrup", "suspension", "drops", "injection", "cream", "ointment", "gel", "inhaler", "sachet", "other"] as const;
export type FormKind = (typeof FORM_KINDS)[number];

export interface ReviewImage {
  id: number;
  status: "pending" | "approved" | "rejected";
  source: string;
  level: "medicine" | "generic";
  confidence: "high" | "medium" | "manual" | null;
  match_note: string | null;
  match_form: FormKind | null;
  match_strength: string | null;
  review_note: string | null;
  licence_name: string | null;
  licence_code: string | null;
  licence_url: string | null;
  licence_allowed: boolean;
  source_url: string | null;
  author: string | null;
  attribution_text: string | null;
  retrieved_at: string | null;
  width: number;
  height: number;
  batch_id: number | null;
  file: string;
  approved_by: string | null;
  approved_at: string | null;
  medicine: { id: number; name: string; strength: string | null; dosage_form: string | null; brand: string | null; barcode: string | null; generic: string | null; generic_id: number | null; has_approved_photo: boolean } | null;
  generic: { id: number; name: string } | null;
}

export interface BatchCounts {
  [key: string]: unknown;
}

export interface ImageBatch {
  id: number;
  kind: "zip" | "fetch";
  status: "preview" | "applied" | "undone";
  source_name: string;
  permission_note: string;
  licence_note: string;
  approve_all: boolean;
  counts: BatchCounts | null;
  created_by: string | null;
  created_at: string;
  pictures: number;
  has_csv: boolean;
  report?: Record<string, unknown>[];
}

export interface ImageSettingsData {
  allow_cc_by: boolean;
  allow_cc_by_sa: boolean;
  dailymed_cleared: boolean;
  dailymed_note: string;
  fetch_contact: string;
  contact_set: boolean;
  demo: boolean;
}

export const SOURCE_LABEL: Record<string, string> = {
  own_photo: "Own photo",
  manufacturer_permission: "Manufacturer (permission)",
  wikimedia_commons: "Wikimedia Commons",
  dailymed: "DailyMed (US)",
  zip_import: "ZIP import",
};

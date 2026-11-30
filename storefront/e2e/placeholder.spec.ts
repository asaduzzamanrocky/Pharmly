import { expect, test } from "@playwright/test";
import { PLACEHOLDER_KINDS, placeholderKey } from "../src/lib/placeholder";

// Which drawing a dosage form gets when a medicine has no photo. Pure function: no browser needed.

test("common dosage forms and their many spellings map to the right drawing", () => {
  const cases: [string | null | undefined, string][] = [
    ["Tablet", "tablet"], ["Tablet (Enteric Coated)", "tablet"], ["Chewable Tablet", "tablet"], ["TAB", "tablet"], ["Lozenge", "tablet"],
    ["Capsule", "capsule"], ["Soft Gelatin Capsule", "capsule"], ["Softgel", "capsule"],
    ["Syrup", "syrup"], ["Oral Solution", "syrup"], ["Elixir", "syrup"], ["Emulsion", "syrup"],
    ["Oral Suspension", "suspension"], ["Suspension", "suspension"], ["Powder for Suspension", "suspension"],
    ["Injection", "injection"], ["IV Infusion", "injection"], ["Vial", "injection"], ["Ampoule", "injection"], ["Powder for Injection", "injection"],
    ["Cream", "cream"], ["Lotion", "cream"], ["Ointment", "ointment"], ["Eye Ointment", "ointment"], ["Gel", "gel"], ["Oral Gel", "gel"],
    ["Eye Drops", "drops"], ["Ear Drops", "drops"], ["Nasal Drops", "drops"], ["Drops", "drops"], ["Oral Drops", "drops"],
    ["Inhaler", "inhaler"], ["Rotacap", "inhaler"], ["Nebuliser Solution", "inhaler"],
    ["Sachet", "sachet"], ["Oral Powder Sachet", "sachet"], ["Powder", "other"], ["Suppository", "other"], ["Nasal Spray", "other"], ["Other", "other"], ["", "other"], [null, "other"], [undefined, "other"],
  ];
  for (const [form, key] of cases) expect(placeholderKey(form), String(form)).toBe(key);
});

test("there is a drawing for every one of the twelve kinds", () => {
  const kinds = new Set(["Tablet", "Capsule", "Syrup", "Suspension", "Eye Drops", "Injection", "Cream", "Ointment", "Gel", "Inhaler", "Sachet", "Suppository"].map(placeholderKey));
  expect([...kinds].sort()).toEqual([...PLACEHOLDER_KINDS].sort());
});

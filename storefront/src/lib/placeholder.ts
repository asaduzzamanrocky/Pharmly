export type PlaceholderKey = "tablet" | "capsule" | "syrup" | "injection" | "cream" | "drops" | "inhaler" | "other";

/** Which drawing a dosage form gets (the catalogue has many spellings: "Tablet (Enteric Coated)", "Eye Drops", "Oral Suspension" ...). */
export function placeholderKey(form: string | null | undefined): PlaceholderKey {
  const f = (form ?? "").toLowerCase();
  if (!f) return "other";
  if (/inhal|nebul|rotacap|aerosol|puffer/.test(f)) return "inhaler";
  if (/drop/.test(f)) return "drops";
  if (/inject|infus|vial|ampoule|ampule|\biv\b/.test(f)) return "injection";
  if (/capsule|softgel|\bcap\b/.test(f)) return "capsule";
  if (/tablet|\btab\b|caplet|lozenge|chewable/.test(f)) return "tablet";
  if (/syrup|suspension|solution|elixir|liquid|emulsion|oral\s+drop/.test(f)) return "syrup";
  if (/cream|ointment|gel|lotion|paste|balm/.test(f)) return "cream";
  return "other";
}

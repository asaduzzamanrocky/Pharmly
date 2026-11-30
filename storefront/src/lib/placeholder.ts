/** The kinds of dosage form that have their own drawing. The same rules and order as api/app/Services/Images/DosageForm.php. */
export const PLACEHOLDER_KINDS = ["tablet", "capsule", "syrup", "suspension", "drops", "injection", "cream", "ointment", "gel", "inhaler", "sachet", "other"] as const;

export type PlaceholderKey = (typeof PLACEHOLDER_KINDS)[number];

/** First match wins. */
const RULES: [PlaceholderKey, RegExp][] = [
  ["inhaler", /inhal|nebul|rotacap|aerosol|puffer/],
  ["drops", /drop/],
  ["injection", /inject|infus|vial|ampoule|ampule|\biv\b/],
  ["sachet", /sachet/],
  ["capsule", /capsule|softgel|soft gel|\bcap\b/],
  ["tablet", /tablet|\btab\b|caplet|lozenge|chewable/],
  ["suspension", /suspension/],
  ["syrup", /syrup|solution|elixir|liquid|emulsion/],
  ["ointment", /ointment/],
  ["gel", /\bgel\b/],
  ["cream", /cream|lotion|paste|balm/],
];

/** Which drawing a dosage form gets (the catalogue has many spellings: "Tablet (Enteric Coated)", "Eye Drops", "Oral Suspension" ...). */
export function placeholderKey(form: string | null | undefined): PlaceholderKey {
  const f = (form ?? "").toLowerCase().trim();
  if (!f) return "other";
  return RULES.find(([, re]) => re.test(f))?.[0] ?? "other";
}

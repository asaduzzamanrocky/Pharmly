// The line shown BEFORE saving when a pack size was corrected: "You are receiving 3 strips = 30 tablets (10 per strip)".
// Pure functions (no imports) so they can be tested on their own.

export type PackUnit = "unit" | "strip" | "box";

export interface PackSizes {
  units_per_strip: number;
  strips_per_box: number;
}

/** A line whose total changes by more than this factor (up or down) compared with the old reading gets the warning. */
export const VERY_DIFFERENT_FACTOR = 5;

/** The pack sizes a medicine can be counted in: a strip exists when it has more than 1 unit, a box when it is bigger than a strip. */
export function packUnits(s: PackSizes): Partial<Record<PackUnit, number>> {
  const strip = Math.max(1, s.units_per_strip || 1);
  const box = strip * Math.max(1, s.strips_per_box || 1);
  const sizes: Partial<Record<PackUnit, number>> = { unit: 1 };
  if (strip > 1) sizes.strip = strip;
  if (box > 1 && box !== strip) sizes.box = box;
  return sizes;
}

/** "Tablet", "Capsule (Delayed Release)" -> "tablet" / "capsule"; anything else is just "unit". */
export function nounFor(dosageForm: string): string {
  const f = (dosageForm || "").toLowerCase();
  if (f.includes("tablet")) return "tablet";
  if (f.includes("capsule")) return "capsule";
  return "unit";
}

const plural = (n: number, word: string) => (n === 1 ? word : word.endsWith("x") ? `${word}es` : `${word}s`);
const num = (n: number) => n.toLocaleString("en-US");

/**
 * If the pack the receiver chose no longer exists with the confirmed sizes (a "box" that is no longer bigger than a strip), the same count is
 * kept and the unit steps down to the next pack that exists: box, then strip, then unit. The quantity is never cleared or retyped.
 */
export function effectiveUnit(unit: PackUnit, next: PackSizes): PackUnit {
  const sizes = packUnits(next);
  if (sizes[unit] !== undefined) return unit;
  if (unit === "box" && sizes.strip !== undefined) return "strip";
  return "unit";
}

export interface PackSummary {
  /** The unit the line is counted in after the correction (the chosen one, or the next smaller pack if it no longer exists). */
  unit: PackUnit;
  unitChanged: boolean;
  quantity: number;
  oldTotal: number;
  newTotal: number;
  ratio: number;
  veryDifferent: boolean;
  /** "You are receiving 3 strips = 30 tablets (10 per strip)" */
  text: string;
  /** "Before: 3 strips = 1,200 tablets (400 per strip)" */
  before: string;
  /** Why the unit changed, if it did. */
  note: string | null;
}

function describe(verb: string | null, quantity: number, unit: PackUnit, sizes: PackSizes, noun: string): string {
  const total = quantity * (packUnits(sizes)[unit] ?? 1);
  const head = verb ? `You are ${verb} ` : "";
  if (unit === "unit") return `${head}${num(quantity)} ${plural(quantity, noun)}`;
  const strip = Math.max(1, sizes.units_per_strip || 1);
  if (unit === "strip") return `${head}${num(quantity)} ${plural(quantity, "strip")} = ${num(total)} ${plural(total, noun)} (${num(strip)} per strip)`;
  const perBox = packUnits(sizes).box ?? strip;
  return `${head}${num(quantity)} ${plural(quantity, "box")} = ${num(total)} ${plural(total, noun)} (${num(perBox)} per box: ${num(Math.max(1, sizes.strips_per_box || 1))} ${plural(sizes.strips_per_box || 1, "strip")} of ${num(strip)})`;
}

export function summarize(args: { quantity: number; unit: PackUnit; old: PackSizes; next: PackSizes; dosageForm: string; verb: "receiving" | "adding" }): PackSummary {
  const noun = nounFor(args.dosageForm);
  const unit = effectiveUnit(args.unit, args.next);
  const oldTotal = args.quantity * (packUnits(args.old)[args.unit] ?? 1);
  const newTotal = args.quantity * (packUnits(args.next)[unit] ?? 1);
  const ratio = oldTotal > 0 ? newTotal / oldTotal : 1;
  const unitChanged = unit !== args.unit;
  return {
    unit,
    unitChanged,
    quantity: args.quantity,
    oldTotal,
    newTotal,
    ratio,
    veryDifferent: ratio > VERY_DIFFERENT_FACTOR || ratio < 1 / VERY_DIFFERENT_FACTOR,
    text: describe(args.verb, args.quantity, unit, args.next, noun),
    before: `Before: ${describe(null, args.quantity, args.unit, args.old, noun)}`,
    note: unitChanged ? `A ${args.unit} no longer exists with these sizes, so the same count is kept as ${plural(args.quantity, unit)}.` : null,
  };
}

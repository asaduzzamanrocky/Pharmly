import { expect, test } from "@playwright/test";
import { effectiveUnit, nounFor, packUnits, summarize, VERY_DIFFERENT_FACTOR } from "../src/lib/packSummary";

// The summary line shown after a pack-size correction: pure functions, no browser needed.

const old = { units_per_strip: 400, strips_per_box: 1 };
const sizes = (u: number, s: number) => ({ units_per_strip: u, strips_per_box: s });

test("the summary line reads like the example: 3 strips = 30 tablets (10 per strip)", () => {
  const s = summarize({ quantity: 3, unit: "strip", old: sizes(100, 1), next: sizes(10, 5), dosageForm: "Tablet", verb: "receiving" });
  expect(s.text).toBe("You are receiving 3 strips = 30 tablets (10 per strip)");
  expect(s.before).toBe("Before: 3 strips = 300 tablets (100 per strip)");
  expect([s.oldTotal, s.newTotal]).toEqual([300, 30]);
});

test("singular, plural, boxes, units and the 'adding' wording", () => {
  const base = { old: sizes(10, 1), dosageForm: "Capsule" };
  expect(summarize({ ...base, quantity: 1, unit: "strip", next: sizes(10, 1), verb: "receiving" }).text).toBe("You are receiving 1 strip = 10 capsules (10 per strip)");
  expect(summarize({ ...base, quantity: 2, unit: "box", old: sizes(10, 5), next: sizes(10, 5), verb: "receiving" }).text).toBe("You are receiving 2 boxes = 100 capsules (50 per box: 5 strips of 10)");
  expect(summarize({ ...base, quantity: 1, unit: "unit", next: sizes(10, 1), verb: "receiving" }).text).toBe("You are receiving 1 capsule");
  expect(summarize({ ...base, quantity: 25, unit: "unit", next: sizes(10, 1), verb: "adding" }).text).toBe("You are adding 25 capsules");
  expect(summarize({ quantity: 2, unit: "strip", old: sizes(10, 1), next: sizes(10, 1), dosageForm: "Syrup", verb: "receiving" }).text).toBe("You are receiving 2 strips = 20 units (10 per strip)");
  expect(nounFor("Tablet (Enteric Coated)")).toBe("tablet");
  expect(nounFor("Injection")).toBe("unit");
});

test("more than 5 times, or less than a fifth, of the old reading is very different; exactly 5 times or a fifth is not", () => {
  const run = (u: number) => summarize({ quantity: 1, unit: "strip", old: sizes(100, 1), next: sizes(u, 1), dosageForm: "Tablet", verb: "receiving" });
  expect(VERY_DIFFERENT_FACTOR).toBe(5);
  expect(run(500).veryDifferent).toBe(false);   // exactly 5 times
  expect(run(501).veryDifferent).toBe(true);    // just over 5 times
  expect(run(20).veryDifferent).toBe(false);    // exactly a fifth
  expect(run(19).veryDifferent).toBe(true);     // just under a fifth
  expect(run(100).veryDifferent).toBe(false);   // unchanged
  expect(run(150).veryDifferent).toBe(false);
  expect(run(10).veryDifferent).toBe(true);     // a tenth
  expect(run(1000).veryDifferent).toBe(true);   // ten times
  expect(run(20).ratio).toBeCloseTo(0.2, 5);
});

test("the typed count is kept; a unit that no longer exists steps down to the next pack", () => {
  // a box of 10 x 5 stops being a box when the receiver says there is 1 strip per box
  expect(effectiveUnit("box", sizes(10, 1))).toBe("strip");
  expect(effectiveUnit("box", sizes(1, 1))).toBe("unit");
  expect(effectiveUnit("strip", sizes(1, 7))).toBe("unit");
  expect(effectiveUnit("strip", sizes(10, 5))).toBe("strip");
  expect(effectiveUnit("unit", sizes(10, 5))).toBe("unit");

  const s = summarize({ quantity: 2, unit: "box", old: sizes(10, 5), next: sizes(10, 1), dosageForm: "Tablet", verb: "receiving" });
  expect(s.unit).toBe("strip");
  expect(s.unitChanged).toBe(true);
  expect(s.quantity).toBe(2);                    // never cleared or retyped
  expect(s.text).toBe("You are receiving 2 strips = 20 tablets (10 per strip)");
  expect(s.note).toContain("no longer exists");
  expect([s.oldTotal, s.newTotal]).toEqual([100, 20]);   // 2 boxes of 50 became 2 strips of 10: a fifth, so very different
  expect(s.veryDifferent).toBe(false);                   // exactly a fifth is not "less than a fifth"
});

test("pack units: a strip exists above 1 unit, a box only when it is bigger than a strip", () => {
  expect(packUnits(sizes(1, 1))).toEqual({ unit: 1 });
  expect(packUnits(sizes(10, 1))).toEqual({ unit: 1, strip: 10 });
  expect(packUnits(sizes(10, 5))).toEqual({ unit: 1, strip: 10, box: 50 });
  expect(packUnits(sizes(1, 5))).toEqual({ unit: 1, box: 5 });
  expect(summarize({ quantity: 1, unit: "strip", old, next: sizes(10, 20), dosageForm: "Tablet", verb: "receiving" }).veryDifferent).toBe(true);
});

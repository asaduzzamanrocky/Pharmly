import { expect, test } from "@playwright/test";
import { closesNextDay, groupHours, isOpenNow, time12 } from "../src/lib/shop";
import type { ShopSettings } from "../src/lib/types";

// Opening hours: 12-hour times, two ranges a day, closing after midnight, and "open now" in the shop's own timezone (Asia/Dhaka, UTC+6).
// Pure functions: no browser needed. 2026-11-20 is a Friday.

type Hours = NonNullable<ShopSettings["opening_hours"]>;
const closed = { mode: "closed" as const };
const day = (...r: [string, string][]) => ({ mode: "hours" as const, ranges: r.map(([open, close]) => ({ open, close })) });
const week = (over: Partial<Hours>): Hours => ({ sat: closed, sun: closed, mon: closed, tue: closed, wed: closed, thu: closed, fri: closed, ...over });
// a moment given in Dhaka time
const at = (isoDhaka: string) => new Date(`${isoDhaka}+06:00`);

test("times are shown in 12-hour form and a close before the open means the next day", () => {
  expect(time12("09:00")).toBe("9:00 AM");
  expect(time12("14:05")).toBe("2:05 PM");
  expect(time12("00:00")).toBe("12:00 AM");
  expect(time12("12:30")).toBe("12:30 PM");
  expect(time12("23:59")).toBe("11:59 PM");
  expect(closesNextDay({ open: "22:00", close: "02:00" })).toBe(true);
  expect(closesNextDay({ open: "09:00", close: "21:00" })).toBe(false);
});

test("days with the same hours are joined, Closed and 24 hours stay, two ranges stay together", () => {
  const h = week({ sat: day(["09:00", "21:00"]), sun: day(["09:00", "21:00"]), mon: day(["09:00", "14:00"], ["17:00", "21:00"]), tue: { mode: "24h" }, wed: { mode: "24h" }, fri: closed });
  const g = groupHours(h);
  expect(g.map((x) => [x.from, x.to, x.mode])).toEqual([
    ["sat", "sun", "hours"],
    ["mon", "mon", "hours"],
    ["tue", "wed", "24h"],
    ["thu", "fri", "closed"],
  ]);
  expect(g[1].ranges).toHaveLength(2);
});

test("open now: ordinary hours, a gap between two ranges, 24 hours, closed days", () => {
  const h = week({ sat: day(["09:00", "14:00"], ["17:00", "21:00"]), sun: { mode: "24h" }, mon: closed });
  expect(isOpenNow(h, at("2026-11-21T10:00:00"))).toBe(true);    // Saturday 10 AM
  expect(isOpenNow(h, at("2026-11-21T08:59:00"))).toBe(false);   // before opening
  expect(isOpenNow(h, at("2026-11-21T14:00:00"))).toBe(false);   // the afternoon break starts at 2 PM sharp
  expect(isOpenNow(h, at("2026-11-21T15:30:00"))).toBe(false);
  expect(isOpenNow(h, at("2026-11-21T17:00:00"))).toBe(true);
  expect(isOpenNow(h, at("2026-11-21T21:00:00"))).toBe(false);   // closing time itself is closed
  expect(isOpenNow(h, at("2026-11-22T03:00:00"))).toBe(true);    // Sunday, 24 hours
  expect(isOpenNow(h, at("2026-11-23T12:00:00"))).toBe(false);   // Monday, closed
});

test("open now: a range that closes after midnight is still open the next morning, and only until its closing time", () => {
  const h = week({ fri: day(["22:00", "02:00"]), sat: day(["09:00", "21:00"]) });
  expect(isOpenNow(h, at("2026-11-20T21:59:00"))).toBe(false);   // Friday before 10 PM
  expect(isOpenNow(h, at("2026-11-20T22:00:00"))).toBe(true);    // Friday 10 PM
  expect(isOpenNow(h, at("2026-11-20T23:59:00"))).toBe(true);
  expect(isOpenNow(h, at("2026-11-21T01:59:00"))).toBe(true);    // Saturday 1:59 AM: still Friday's night
  expect(isOpenNow(h, at("2026-11-21T02:00:00"))).toBe(false);   // closed at 2 AM
  expect(isOpenNow(h, at("2026-11-21T08:00:00"))).toBe(false);
  expect(isOpenNow(h, at("2026-11-21T09:00:00"))).toBe(true);    // Saturday's own hours
  // the week wraps: Friday's night belongs to Saturday morning, not Thursday's
  expect(isOpenNow(h, at("2026-11-19T01:00:00"))).toBe(false);   // Thursday 1 AM
});

test("the visitor's own clock does not matter: the shop's timezone decides", () => {
  const h = week({ sat: day(["09:00", "21:00"]) });
  // 2026-11-21 04:00 UTC is 10:00 in Dhaka (open); 2026-11-21 16:00 UTC is 22:00 in Dhaka (closed)
  expect(isOpenNow(h, new Date("2026-11-21T04:00:00Z"), "Asia/Dhaka")).toBe(true);
  expect(isOpenNow(h, new Date("2026-11-21T16:00:00Z"), "Asia/Dhaka")).toBe(false);
  expect(isOpenNow(undefined, new Date())).toBe(false);
});

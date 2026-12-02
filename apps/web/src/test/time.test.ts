import { describe, expect, it } from "vitest";
import { formatFull, formatWhen, fromLocalInput, localTimeZone, toLocalInput } from "../lib/time";

describe("time helpers", () => {
  it("round-trips a typed local time through UTC without drifting", () => {
    for (const typed of ["2026-12-05T19:00", "2026-01-01T00:00", "2026-06-30T23:59", "2026-03-08T02:30"]) {
      const iso = fromLocalInput(typed);
      expect(iso).toMatch(/Z$/);
      expect(toLocalInput(iso)).toBe(typed);
    }
  });

  it("returns empty strings for empty or invalid input instead of throwing", () => {
    expect(fromLocalInput("")).toBe("");
    expect(fromLocalInput("not a date")).toBe("");
    expect(toLocalInput("")).toBe("");
    expect(formatWhen("nope")).toBe("");
    expect(formatFull("nope")).toBe("");
  });

  it("formats without throwing, names the year and a time zone, and reports the local zone", () => {
    const iso = "2026-12-05T11:00:00Z";
    expect(formatWhen(iso)).not.toBe("");
    expect(formatFull(iso)).toContain("2026");
    expect(formatFull(iso)).toMatch(/[A-Z]{2,5}|GMT[+-]?\d*/); // e.g. "UTC", "PST", "GMT+8"
    expect(localTimeZone().length).toBeGreaterThan(0);
  });
});

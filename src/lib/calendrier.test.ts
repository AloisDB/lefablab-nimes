import { describe, expect, test } from "vitest";
import { joursDuMois, moisEntre } from "./calendrier";

describe("calendrier", () => {
  test("a month has its days, each under its weekday, Monday first", () => {
    const janvier = joursDuMois("2027-01");
    expect(janvier).toHaveLength(31);
    expect(janvier[0]).toEqual({ jour: "2027-01-01", numero: 1, colonne: 5 });
    expect(joursDuMois("2027-02")).toHaveLength(28);
    expect(joursDuMois("2028-02")).toHaveLength(29);
  });

  test("months run from one day to another across the year, without skipping the short ones", () => {
    expect(moisEntre("2026-12-24", "2027-03-01")).toEqual(["2026-12", "2027-01", "2027-02", "2027-03"]);
    expect(moisEntre("2027-01-31", "2027-01-02")).toEqual(["2027-01"]);
  });
});

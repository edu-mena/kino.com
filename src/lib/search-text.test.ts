import { describe, expect, it } from "vitest";
import { foldSearchText, matchesSearch } from "./search-text";

describe("foldSearchText", () => {
  it("removes accents and lowercases", () => {
    expect(foldSearchText("Camarão à Moçambicana")).toBe("camarao a mocambicana");
  });
});

describe("matchesSearch", () => {
  it("matches regardless of accents on either side", () => {
    expect(matchesSearch("camarao", "Camarão grelhado")).toBe(true);
    expect(matchesSearch("CAMARÃO", "camarao grelhado")).toBe(true);
  });

  it("matches if any of the texts contains the query", () => {
    expect(matchesSearch("antónia", "Muamba", undefined, "Dona Antonia")).toBe(true);
  });

  it("returns false when no text contains the query", () => {
    expect(matchesSearch("lagosta", "Camarão", null)).toBe(false);
  });

  it("does not filter on an empty or blank query", () => {
    expect(matchesSearch("", "Camarão")).toBe(true);
    expect(matchesSearch("   ")).toBe(true);
  });
});

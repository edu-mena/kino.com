import { describe, expect, it } from "vitest";
import { en } from "./en";
import { fr } from "./fr";
import { interpolate, lookup, lookupPlural } from "./index";
import { pt } from "./pt";

/** Flattens a nested dictionary into dot-path keys, e.g. {a: {b: 1}} -> ["a.b"]. */
function keyPaths(obj: unknown, prefix = ""): string[] {
  if (typeof obj !== "object" || obj === null) return [prefix];
  return Object.entries(obj as Record<string, unknown>).flatMap(([key, value]) =>
    keyPaths(value, prefix ? `${prefix}.${key}` : key),
  );
}

describe("i18n dictionaries", () => {
  const ptKeys = keyPaths(pt).sort();

  it.each([
    ["en", en],
    ["fr", fr],
  ])("%s has exactly the same keys as pt (the source of truth)", (_locale, dict) => {
    const keys = keyPaths(dict).sort();
    expect(keys).toEqual(ptKeys);
  });

  it.each([
    ["pt", pt],
    ["en", en],
    ["fr", fr],
  ])("%s has no empty string values", (_locale, dict) => {
    const emptyKeys = keyPaths(dict).filter((path) => {
      const value = path
        .split(".")
        .reduce<unknown>((node, key) => (node as Record<string, unknown> | undefined)?.[key], dict);
      return typeof value === "string" && value.trim() === "";
    });
    expect(emptyKeys).toEqual([]);
  });
});

describe("lookup", () => {
  it("resolves a nested dot-path key", () => {
    expect(lookup(pt, "common.cancel")).toBe(pt.common.cancel);
  });

  it("returns undefined for a key that doesn't exist", () => {
    expect(lookup(pt, "does.not.exist")).toBeUndefined();
  });

  it("returns undefined when the path resolves through a non-object", () => {
    expect(lookup(pt, "common.cancel.nope")).toBeUndefined();
  });
});

describe("lookupPlural", () => {
  it("uses the _one variant when count is 1", () => {
    expect(lookupPlural(pt, "search.resultsCount", { count: 1 })).toBe(pt.search.resultsCount_one);
  });

  it("uses the regular key for any other count", () => {
    expect(lookupPlural(pt, "search.resultsCount", { count: 0 })).toBe(pt.search.resultsCount);
    expect(lookupPlural(pt, "search.resultsCount", { count: 2 })).toBe(pt.search.resultsCount);
    expect(lookupPlural(pt, "search.resultsCount")).toBe(pt.search.resultsCount);
  });

  it("falls back to the regular key when there is no _one variant", () => {
    expect(lookupPlural(pt, "common.cancel", { count: 1 })).toBe(pt.common.cancel);
  });
});

describe("interpolate", () => {
  it("substitutes a {var} placeholder", () => {
    expect(interpolate("Olá, {name}!", { name: "Ana" })).toBe("Olá, Ana!");
  });

  it("substitutes multiple placeholders", () => {
    expect(interpolate("{a} + {b}", { a: 1, b: 2 })).toBe("1 + 2");
  });

  it("leaves an unmatched placeholder untouched", () => {
    expect(interpolate("Olá, {name}!", {})).toBe("Olá, {name}!");
  });

  it("returns the text unchanged when there are no vars", () => {
    expect(interpolate("plain text")).toBe("plain text");
  });
});

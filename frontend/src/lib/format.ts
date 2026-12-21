import type { BankCode } from "./types";

// Categorical colours follow the bank, never its rank (validated palette slots 1-4).
export const BANK_COLORS: Record<BankCode, string> = {
  CBE: "#257de0",
  AWASH: "#f47230",
  BOA: "#00b894",
  DASHEN: "#f2a600",
};

export const BANK_SHORT: Record<BankCode, string> = {
  CBE: "CBE",
  AWASH: "Awash",
  BOA: "Abyssinia",
  DASHEN: "Dashen",
};

/** ETB 22.02 bn / ETB 1.44 tn / ETB 850.3 m */
export function etb(value: number | null | undefined, digits = 2): string {
  if (value === null || value === undefined || Number.isNaN(value)) return "n/a";
  const abs = Math.abs(value);
  if (abs >= 1e12) return `ETB ${(value / 1e12).toFixed(digits)} tn`;
  if (abs >= 1e9) return `ETB ${(value / 1e9).toFixed(digits)} bn`;
  if (abs >= 1e6) return `ETB ${(value / 1e6).toFixed(1)} m`;
  return `ETB ${value.toLocaleString("en-US")}`;
}

export function billions(value: number): number {
  return Math.round((value / 1e9) * 100) / 100;
}

export function pct(value: number | null | undefined, digits = 1): string {
  if (value === null || value === undefined || Number.isNaN(value)) return "n/a";
  return `${(value * 100).toFixed(digits)}%`;
}

export function signedPct(value: number | null | undefined, digits = 1): string {
  if (value === null || value === undefined || Number.isNaN(value)) return "n/a";
  return `${value >= 0 ? "+" : ""}${(value * 100).toFixed(digits)}%`;
}

/** Link to the original PDF, opened at the cited page (served by Laravel). */
export function pdfLink(reportId: number, page?: number): string {
  return `/api/reports/${reportId}/pdf${page ? `#page=${page}` : ""}`;
}

export function fyLabel(fy: string): string {
  return `FY${fy}`;
}

export function fyEnd(fy: string): string {
  return `30 Jun 20${fy.slice(5, 7)}`;
}

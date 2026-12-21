export type BankCode = "CBE" | "AWASH" | "BOA" | "DASHEN";

export type MetricKey =
  | "interest_income"
  | "interest_expense"
  | "net_interest_income"
  | "profit_before_tax"
  | "income_tax"
  | "net_profit"
  | "total_assets"
  | "loans_net"
  | "customer_deposits"
  | "total_liabilities"
  | "total_equity";

export type RatioKey =
  | "loan_to_deposit"
  | "roa"
  | "roe"
  | "equity_to_assets"
  | "nii_to_assets"
  | "cost_of_deposits"
  | "effective_tax_rate";

export interface MetricValue {
  value: number; // whole Birr
  label: string;
  reported_value: number; // as printed in the report
  reported_unit: number; // 1 = Birr, 1000 = Birr'000
  unit_label: string;
  scope: string;
  page: number;
  report_id: number;
  source_file: string;
  source_column: "current" | "prior_year_comparative";
  note: string | null;
}

export interface Bank {
  id: number;
  code: BankCode;
  name: string;
  ownership: string;
  website: string;
}

export interface ReportInfo {
  id: number;
  bank: BankCode;
  fiscal_year: string;
  period_start: string;
  period_end: string;
  file_name: string;
  page_count: number;
  source_url: string;
}

export interface Dataset {
  currency: string;
  fiscal_year_note: string;
  banks: Bank[];
  years: string[];
  metric_labels: Record<MetricKey, string>;
  ratio_definitions: Record<RatioKey, { label: string; formula: string }>;
  values: Record<BankCode, Record<string, Record<MetricKey, MetricValue>>>;
  ratios: Record<BankCode, Record<string, Record<RatioKey, number | null>>>;
  growth: Record<BankCode, Record<string, Partial<Record<MetricKey, number | null>>>>;
  reports: ReportInfo[];
}

export interface ChatSource {
  id: string;
  type: "passage" | "financial_statements";
  bank: BankCode;
  fiscal_year: string;
  file_name: string;
  page: number;
  pages?: number[];
  excerpt: string;
}

export interface ChatAnswer {
  answer: string;
  grounded: boolean;
  sources: ChatSource[];
  retrieval: { banks_filter: string[]; passages_considered: number; mode: string };
}

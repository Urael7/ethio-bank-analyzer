"use client";

import {
  Bar,
  BarChart,
  CartesianGrid,
  Legend,
  Line,
  LineChart,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from "recharts";
import type { BankCode, Dataset, MetricKey, RatioKey } from "@/lib/types";
import { BANK_COLORS, BANK_SHORT, etb, fyLabel, pct } from "@/lib/format";

const axisProps = { stroke: "#9ca3af", fontSize: 12, tickLine: false } as const;

type Row = { fy: string } & Record<string, number | null | string>;

function ChartTooltip({
  active,
  payload,
  label,
  formatter,
  detail,
}: {
  active?: boolean;
  payload?: { dataKey: string; value: number; color: string }[];
  label?: string;
  formatter: (v: number) => string;
  detail?: (bank: BankCode, fy: string) => string | null;
}) {
  if (!active || !payload?.length) return null;
  return (
    <div className="rounded-lg border border-gray-200 bg-white px-3 py-2 text-xs shadow-lg">
      <div className="mb-1 font-semibold text-gray-900">{fyLabel(String(label))}</div>
      {payload.map((p) => (
        <div key={p.dataKey} className="flex items-center gap-2 py-0.5 text-gray-700">
          <span className="inline-block h-2.5 w-2.5 rounded-sm" style={{ background: p.color }} />
          <span className="w-16">{BANK_SHORT[p.dataKey as BankCode] ?? p.dataKey}</span>
          <span className="font-medium text-gray-900">{formatter(p.value)}</span>
          {detail && <span className="text-gray-400">{detail(p.dataKey as BankCode, String(label))}</span>}
        </div>
      ))}
    </div>
  );
}

function sourceDetail(data: Dataset, metric: MetricKey) {
  return (bank: BankCode, fy: string) => {
    const m = data.values[bank]?.[fy]?.[metric];
    return m ? `p.${m.page}` : null;
  };
}

/** Grouped bars: one metric (in ETB bn) per bank and fiscal year. */
export function MetricBars({ data, banks, metric }: { data: Dataset; banks: BankCode[]; metric: MetricKey }) {
  const rows: Row[] = data.years.map((fy) => {
    const row: Row = { fy };
    banks.forEach((b) => (row[b] = data.values[b]?.[fy]?.[metric]?.value ?? null));
    return row;
  });
  return (
    <ResponsiveContainer width="100%" height={280}>
      <BarChart data={rows} barGap={2} barCategoryGap="22%">
        <CartesianGrid vertical={false} stroke="#eef0f3" />
        <XAxis dataKey="fy" tickFormatter={fyLabel} {...axisProps} />
        <YAxis tickFormatter={(v) => `${(v / 1e9).toFixed(0)}bn`} {...axisProps} width={48} />
        <Tooltip
          cursor={{ fill: "rgba(0,0,0,0.04)" }}
          content={<ChartTooltip formatter={(v) => etb(v)} detail={sourceDetail(data, metric)} />}
        />
        <Legend formatter={(v) => BANK_SHORT[v as BankCode]} wrapperStyle={{ fontSize: 12 }} />
        {banks.map((b) => (
          <Bar key={b} isAnimationActive={false} dataKey={b} fill={BANK_COLORS[b]} radius={[4, 4, 0, 0]} maxBarSize={36} />
        ))}
      </BarChart>
    </ResponsiveContainer>
  );
}

/** Lines over time; "indexed" rebases each bank to 100 in the first year so growth is comparable. */
export function MetricTrend({
  data,
  banks,
  metric,
  indexed,
}: {
  data: Dataset;
  banks: BankCode[];
  metric: MetricKey;
  indexed: boolean;
}) {
  const base = (b: BankCode) => data.values[b]?.[data.years[0]]?.[metric]?.value ?? null;
  const rows: Row[] = data.years.map((fy) => {
    const row: Row = { fy };
    banks.forEach((b) => {
      const v = data.values[b]?.[fy]?.[metric]?.value ?? null;
      const b0 = base(b);
      row[b] = v === null ? null : indexed ? (b0 ? (v / b0) * 100 : null) : v;
    });
    return row;
  });
  const fmt = indexed ? (v: number) => v.toFixed(1) : (v: number) => etb(v);
  return (
    <ResponsiveContainer width="100%" height={280}>
      <LineChart data={rows}>
        <CartesianGrid vertical={false} stroke="#eef0f3" />
        <XAxis dataKey="fy" tickFormatter={fyLabel} {...axisProps} padding={{ left: 24, right: 24 }} />
        <YAxis
          tickFormatter={(v) => (indexed ? String(v) : `${(v / 1e9).toFixed(0)}bn`)}
          {...axisProps}
          width={52}
          domain={indexed ? [(min: number) => Math.floor((min - 5) / 10) * 10, (max: number) => Math.ceil((max + 5) / 10) * 10] : [0, "auto"]}
          allowDecimals={false}
        />
        <Tooltip content={<ChartTooltip formatter={fmt} detail={sourceDetail(data, metric)} />} />
        <Legend formatter={(v) => BANK_SHORT[v as BankCode]} wrapperStyle={{ fontSize: 12 }} />
        {banks.map((b) => (
          <Line
            key={b}
            type="monotone"
            isAnimationActive={false}
            dataKey={b}
            stroke={BANK_COLORS[b]}
            strokeWidth={2}
            dot={{ r: 4, strokeWidth: 2, fill: "#fff" }}
            activeDot={{ r: 6 }}
          />
        ))}
      </LineChart>
    </ResponsiveContainer>
  );
}

/** Grouped bars of a computed ratio (percent). */
export function RatioBars({ data, banks, ratio }: { data: Dataset; banks: BankCode[]; ratio: RatioKey }) {
  const rows: Row[] = data.years.map((fy) => {
    const row: Row = { fy };
    banks.forEach((b) => (row[b] = data.ratios[b]?.[fy]?.[ratio] ?? null));
    return row;
  });
  return (
    <ResponsiveContainer width="100%" height={280}>
      <BarChart data={rows} barGap={2} barCategoryGap="22%">
        <CartesianGrid vertical={false} stroke="#eef0f3" />
        <XAxis dataKey="fy" tickFormatter={fyLabel} {...axisProps} />
        <YAxis tickFormatter={(v) => `${(v * 100).toFixed(0)}%`} {...axisProps} width={44} />
        <Tooltip cursor={{ fill: "rgba(0,0,0,0.04)" }} content={<ChartTooltip formatter={(v) => pct(v, 2)} />} />
        <Legend formatter={(v) => BANK_SHORT[v as BankCode]} wrapperStyle={{ fontSize: 12 }} />
        {banks.map((b) => (
          <Bar key={b} isAnimationActive={false} dataKey={b} fill={BANK_COLORS[b]} radius={[4, 4, 0, 0]} maxBarSize={36} />
        ))}
      </BarChart>
    </ResponsiveContainer>
  );
}

/** From interest income to net profit for one bank and year (single series, neutral colour). */
export function ProfitBridge({ data, bank, fy }: { data: Dataset; bank: BankCode; fy: string }) {
  const v = data.values[bank]?.[fy];
  if (!v) return <p className="text-sm text-gray-500">No data.</p>;
  const steps: { name: string; value: number; page: number }[] = [
    { name: "Interest income", value: v.interest_income.value, page: v.interest_income.page },
    { name: "Interest expense", value: -v.interest_expense.value, page: v.interest_expense.page },
    { name: "Net interest income", value: v.net_interest_income.value, page: v.net_interest_income.page },
    { name: "Profit before tax", value: v.profit_before_tax.value, page: v.profit_before_tax.page },
    { name: "Income tax", value: -v.income_tax.value, page: v.income_tax.page },
    { name: "Net profit", value: v.net_profit.value, page: v.net_profit.page },
  ];
  return (
    <ResponsiveContainer width="100%" height={280}>
      <BarChart data={steps} layout="vertical" margin={{ left: 8, right: 16 }}>
        <CartesianGrid horizontal={false} stroke="#eef0f3" />
        <XAxis type="number" tickFormatter={(x) => `${(x / 1e9).toFixed(0)}bn`} {...axisProps} />
        <YAxis type="category" dataKey="name" width={128} {...axisProps} />
        <Tooltip
          cursor={{ fill: "rgba(0,0,0,0.04)" }}
          formatter={(x, _n, item) => [`${etb(Number(x))} (p.${(item.payload as { page: number }).page})`, ""]}
          separator=""
        />
        <Bar isAnimationActive={false} dataKey="value" fill={BANK_COLORS[bank]} radius={[0, 4, 4, 0]} maxBarSize={24} />
      </BarChart>
    </ResponsiveContainer>
  );
}

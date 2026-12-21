"use client";

import { useMemo, useState } from "react";
import type { BankCode, Dataset, MetricKey, RatioKey } from "@/lib/types";
import { BANK_COLORS, BANK_SHORT, etb, fyEnd, fyLabel, pct, pdfLink, signedPct } from "@/lib/format";
import { MetricBars, MetricTrend, ProfitBridge, RatioBars } from "./Charts";
import ChatPanel from "./ChatPanel";

const TABLE_METRICS: MetricKey[] = [
  "total_assets", "loans_net", "customer_deposits", "total_liabilities", "total_equity",
  "interest_income", "interest_expense", "net_interest_income", "profit_before_tax", "income_tax", "net_profit",
];
const RATIO_KEYS: RatioKey[] = ["loan_to_deposit", "roa", "roe", "equity_to_assets", "nii_to_assets", "cost_of_deposits", "effective_tax_rate"];
const GROWTH_KEYS: MetricKey[] = ["net_profit", "total_assets", "loans_net", "customer_deposits", "total_equity"];

function Card({ title, subtitle, children, action }: { title: string; subtitle?: string; children: React.ReactNode; action?: React.ReactNode }) {
  return (
    <section className="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
      <div className="mb-3 flex flex-wrap items-start justify-between gap-2">
        <div>
          <h3 className="text-sm font-semibold text-gray-900">{title}</h3>
          {subtitle && <p className="text-xs text-gray-500">{subtitle}</p>}
        </div>
        {action}
      </div>
      {children}
    </section>
  );
}

function Segmented<T extends string>({ value, options, onChange }: { value: T; options: { value: T; label: string }[]; onChange: (v: T) => void }) {
  return (
    <div className="inline-flex rounded-lg border border-gray-200 bg-gray-50 p-0.5 text-xs">
      {options.map((o) => (
        <button
          key={o.value}
          onClick={() => onChange(o.value)}
          className={`rounded-md px-2.5 py-1 ${value === o.value ? "bg-white font-medium text-gray-900 shadow-sm" : "text-gray-500"}`}
        >
          {o.label}
        </button>
      ))}
    </div>
  );
}

function Select<T extends string>({ value, options, onChange, label }: { value: T; options: { value: T; label: string }[]; onChange: (v: T) => void; label: string }) {
  return (
    <select
      aria-label={label}
      value={value}
      onChange={(e) => onChange(e.target.value as T)}
      className="rounded-lg border border-gray-200 bg-white px-2 py-1 text-xs text-gray-700"
    >
      {options.map((o) => (
        <option key={o.value} value={o.value}>{o.label}</option>
      ))}
    </select>
  );
}

export default function Dashboard({ data }: { data: Dataset }) {
  const allBanks = data.banks.map((b) => b.code);
  const latest = data.years[data.years.length - 1];
  const [banks, setBanks] = useState<BankCode[]>(allBanks);
  const [year, setYear] = useState(latest);
  const [trendMetric, setTrendMetric] = useState<MetricKey>("total_assets");
  const [indexed, setIndexed] = useState(true);
  const [barMetric, setBarMetric] = useState<MetricKey>("net_profit");
  const [ratio, setRatio] = useState<RatioKey>("loan_to_deposit");
  const [bridgeBank, setBridgeBank] = useState<BankCode>(allBanks[0]);
  const [tableBank, setTableBank] = useState<BankCode>(allBanks[0]);
  const [chatOpen, setChatOpen] = useState(false);

  const toggleBank = (b: BankCode) =>
    setBanks((cur) => (cur.includes(b) ? (cur.length > 1 ? cur.filter((x) => x !== b) : cur) : allBanks.filter((x) => cur.includes(x) || x === b)));

  const metricOptions = TABLE_METRICS.map((m) => ({ value: m, label: data.metric_labels[m] }));
  const ratioOptions = RATIO_KEYS.map((r) => ({ value: r, label: data.ratio_definitions[r].label }));
  const bankOptions = allBanks.map((b) => ({ value: b, label: BANK_SHORT[b] }));

  // Headline insights for the selected year, computed from the stored figures.
  const insights = useMemo(() => {
    const pick = (score: (b: BankCode) => number | null | undefined) =>
      banks
        .map((b) => ({ b, v: score(b) }))
        .filter((x): x is { b: BankCode; v: number } => x.v !== null && x.v !== undefined)
        .sort((a, z) => z.v - a.v)[0];
    const total3y = (b: BankCode) => data.years.reduce((s, fy) => s + (data.values[b]?.[fy]?.net_profit?.value ?? 0), 0);
    return [
      { title: "Largest balance sheet", item: pick((b) => data.values[b]?.[year]?.total_assets?.value), fmt: (v: number) => etb(v), metric: "total_assets" as MetricKey, note: `Total assets, ${fyLabel(year)}` },
      { title: "Highest net profit", item: pick((b) => data.values[b]?.[year]?.net_profit?.value), fmt: (v: number) => etb(v), metric: "net_profit" as MetricKey, note: `Profit after tax, ${fyLabel(year)}` },
      { title: "Highest return on equity", item: pick((b) => data.ratios[b]?.[year]?.roe), fmt: (v: number) => pct(v), metric: null, note: `Net profit / equity, ${fyLabel(year)}` },
      { title: "Fastest profit growth", item: pick((b) => data.growth[b]?.[year]?.net_profit), fmt: (v: number) => signedPct(v), metric: null, note: year === data.years[0] ? "Needs a prior year" : `Net profit vs previous FY` },
      { title: "Most profit over 3 years", item: pick(total3y), fmt: (v: number) => etb(v), metric: null, note: `Sum of ${data.years.map(fyLabel).join(", ")}` },
    ];
  }, [banks, year, data]);

  return (
    <div className="lg:grid lg:grid-cols-[1fr_400px]">
      <main className="min-w-0 space-y-5 px-4 py-5 sm:px-6">
        {/* Header */}
        <header className="space-y-3">
          <div>
            <h1 className="text-xl font-bold text-gray-900 sm:text-2xl">Ethiopian Banks: Financial Performance</h1>
            <p className="mt-1 text-sm text-gray-500">
              {data.banks.length} banks · {data.years.map(fyLabel).join(", ")} · all amounts in Ethiopian Birr (ETB). {data.fiscal_year_note}
            </p>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            {data.banks.map((b) => {
              const on = banks.includes(b.code);
              return (
                <button
                  key={b.code}
                  onClick={() => toggleBank(b.code)}
                  aria-pressed={on}
                  className={`flex items-center gap-2 rounded-full border px-3 py-1 text-xs ${on ? "border-gray-300 bg-white text-gray-900" : "border-gray-200 bg-gray-50 text-gray-400"}`}
                >
                  <span className="h-2.5 w-2.5 rounded-full" style={{ background: on ? BANK_COLORS[b.code] : "#d1d5db" }} />
                  {b.name} <span className="text-gray-400">({b.ownership})</span>
                </button>
              );
            })}
            <span className="ml-auto">
              <Segmented value={year} onChange={setYear} options={data.years.map((y) => ({ value: y, label: fyLabel(y) }))} />
            </span>
          </div>
        </header>

        {/* Insight tiles */}
        <div className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5">
          {insights.map(({ title, item, fmt, note, metric }) => (
            <div key={title} className="rounded-xl border border-gray-200 bg-white p-3 shadow-sm">
              <p className="text-xs text-gray-500">{title}</p>
              {item ? (
                <>
                  <p className="mt-1 flex items-center gap-1.5 text-sm font-semibold text-gray-900">
                    <span className="h-2.5 w-2.5 rounded-full" style={{ background: BANK_COLORS[item.b] }} />
                    {BANK_SHORT[item.b]}
                  </p>
                  <p className="text-lg font-bold text-gray-900">{fmt(item.v)}</p>
                </>
              ) : (
                <p className="mt-1 text-lg font-bold text-gray-300">n/a</p>
              )}
              <p className="text-[11px] text-gray-400">
                {note}
                {item && metric && data.values[item.b]?.[year]?.[metric] && (
                  <>
                    {" · "}
                    <a className="underline" target="_blank" rel="noreferrer" href={pdfLink(data.values[item.b][year][metric].report_id, data.values[item.b][year][metric].page)}>
                      source p.{data.values[item.b][year][metric].page}
                    </a>
                  </>
                )}
              </p>
            </div>
          ))}
        </div>

        {/* Charts */}
        <div className="grid gap-5 xl:grid-cols-2">
          <Card
            title="Growth over time"
            subtitle={indexed ? "Indexed: FY2021/22 = 100, so banks of very different size can be compared" : "Absolute values in ETB"}
            action={
              <div className="flex flex-wrap gap-2">
                <Select label="Metric" value={trendMetric} onChange={setTrendMetric} options={metricOptions} />
                <Segmented value={indexed ? "i" : "a"} onChange={(v) => setIndexed(v === "i")} options={[{ value: "i", label: "Indexed" }, { value: "a", label: "ETB" }]} />
              </div>
            }
          >
            <MetricTrend data={data} banks={banks} metric={trendMetric} indexed={indexed} />
          </Card>

          <Card
            title="Compare banks by year"
            subtitle="ETB, as reported in the audited statements · hover for the source page"
            action={<Select label="Metric" value={barMetric} onChange={setBarMetric} options={metricOptions} />}
          >
            <MetricBars data={data} banks={banks} metric={barMetric} />
          </Card>

          <Card
            title="Financial ratios"
            subtitle={`${data.ratio_definitions[ratio].formula} · computed from the stored figures`}
            action={<Select label="Ratio" value={ratio} onChange={setRatio} options={ratioOptions} />}
          >
            <RatioBars data={data} banks={banks} ratio={ratio} />
            {ratio === "loan_to_deposit" && banks.includes("CBE") && data.values.CBE?.["2023/24"] && (
              <p className="mt-2 rounded-md bg-gray-50 px-3 py-2 text-xs text-gray-600">
                <strong className="font-semibold text-gray-800">Analyst note:</strong> CBE holds more in debt &amp; equity
                securities (ETB 765.9 bn at 30 Jun 2024) than in customer loans (ETB 421.5 bn), so its loan-to-deposit ratio is
                structurally lower than the private banks&apos;.{" "}
                <a
                  className="underline"
                  target="_blank"
                  rel="noreferrer"
                  href={pdfLink(data.values.CBE["2023/24"].total_assets.report_id, 33)}
                >
                  Source: CBE FY2023/24 report, p.33
                </a>
              </p>
            )}
          </Card>

          <Card
            title={`From interest income to net profit · ${fyLabel(year)}`}
            subtitle="Where the income goes: funding cost, other income/expenses and tax"
            action={<Select label="Bank" value={bridgeBank} onChange={setBridgeBank} options={bankOptions} />}
          >
            <ProfitBridge data={data} bank={bridgeBank} fy={year} />
          </Card>
        </div>

        {/* Ratio + growth table */}
        <Card title={`Ratios and growth · ${fyLabel(year)} (year ended ${fyEnd(year)})`} subtitle="Growth compares with the previous fiscal year">
          <div className="-mx-4 overflow-x-auto px-4">
            <table className="w-full min-w-[640px] text-left text-xs">
              <thead>
                <tr className="border-b border-gray-200 text-gray-500">
                  <th className="py-2 pr-3 font-medium">Bank</th>
                  {RATIO_KEYS.map((r) => (
                    <th key={r} className="py-2 pr-3 text-right font-medium" title={data.ratio_definitions[r].formula}>
                      {data.ratio_definitions[r].label}
                    </th>
                  ))}
                  {GROWTH_KEYS.map((g) => (
                    <th key={g} className="py-2 pr-3 text-right font-medium">Δ {data.metric_labels[g].replace(" (after tax)", "").replace(" to customers (net)", "")}</th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {banks.map((b) => (
                  <tr key={b} className="border-b border-gray-100">
                    <td className="whitespace-nowrap py-2 pr-3 font-medium text-gray-900">
                      <span className="mr-1.5 inline-block h-2 w-2 rounded-full" style={{ background: BANK_COLORS[b] }} />
                      {BANK_SHORT[b]}
                    </td>
                    {RATIO_KEYS.map((r) => (
                      <td key={r} className="py-2 pr-3 text-right tabular-nums text-gray-700">{pct(data.ratios[b]?.[year]?.[r], 2)}</td>
                    ))}
                    {GROWTH_KEYS.map((g) => {
                      const v = data.growth[b]?.[year]?.[g];
                      return (
                        <td key={g} className={`py-2 pr-3 text-right tabular-nums ${v === undefined || v === null ? "text-gray-300" : v < 0 ? "text-red-600" : "text-gray-700"}`}>
                          {signedPct(v)}
                        </td>
                      );
                    })}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </Card>

        {/* Traceable data table */}
        <Card
          title="Financial statements data (traceable)"
          subtitle="Every figure links to the exact page of the original annual report PDF"
          action={<Select label="Bank" value={tableBank} onChange={setTableBank} options={bankOptions} />}
        >
          <div className="-mx-4 overflow-x-auto px-4">
            <table className="w-full min-w-[560px] text-left text-xs">
              <thead>
                <tr className="border-b border-gray-200 text-gray-500">
                  <th className="py-2 pr-3 font-medium">Line item</th>
                  {data.years.map((fy) => (
                    <th key={fy} className="py-2 pr-3 text-right font-medium">
                      {fyLabel(fy)}
                      <span className="block font-normal text-gray-400">ended {fyEnd(fy)}</span>
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {TABLE_METRICS.map((m) => (
                  <tr key={m} className="border-b border-gray-100">
                    <td className="py-2 pr-3 text-gray-700">{data.metric_labels[m]}</td>
                    {data.years.map((fy) => {
                      const v = data.values[tableBank]?.[fy]?.[m];
                      return (
                        <td key={fy} className="py-2 pr-3 text-right tabular-nums">
                          {v ? (
                            <a
                              href={pdfLink(v.report_id, v.page)}
                              target="_blank"
                              rel="noreferrer"
                              title={`As printed: ${v.reported_value.toLocaleString("en-US")} (${v.unit_label}) · ${v.source_file} p.${v.page}${v.note ? ` · ${v.note}` : ""}`}
                              className="text-gray-900 hover:underline"
                            >
                              {etb(v.value)}
                              <span className="ml-1 text-[10px] text-gray-400">p.{v.page}{v.source_column === "prior_year_comparative" ? "*" : ""}</span>
                            </a>
                          ) : (
                            <span className="text-gray-300">n/a</span>
                          )}
                        </td>
                      );
                    })}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <p className="mt-2 text-[11px] text-gray-400">
            Scope: {data.values[tableBank]?.[latest]?.total_assets?.scope} statements. Hover a figure to see it exactly as printed and its unit.
            {data.years.some((fy) => data.values[tableBank]?.[fy]?.total_assets?.source_column === "prior_year_comparative") &&
              " * Taken from the prior-year comparative column of the following year's audited report."}
          </p>
        </Card>

        {/* Sources */}
        <Card title="Source documents" subtitle="Annual reports collected from the banks' official websites">
          <div className="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
            {data.reports.map((r) => (
              <div key={r.id} className="rounded-lg border border-gray-100 px-3 py-2 text-xs">
                <p className="font-medium text-gray-900">
                  <span className="mr-1.5 inline-block h-2 w-2 rounded-full" style={{ background: BANK_COLORS[r.bank] }} />
                  {BANK_SHORT[r.bank]} · {fyLabel(r.fiscal_year)}
                </p>
                <p className="text-gray-500">{r.period_start} to {r.period_end} · {r.page_count} pages</p>
                <p className="mt-1 space-x-3">
                  <a className="text-blue-700 hover:underline" href={pdfLink(r.id)} target="_blank" rel="noreferrer">Open PDF</a>
                  <a className="text-blue-700 hover:underline" href={r.source_url} target="_blank" rel="noreferrer">Original link</a>
                </p>
              </div>
            ))}
          </div>
        </Card>
      </main>

      {/* Chat: side panel on large screens, full-screen sheet on phones */}
      <aside className="hidden border-l border-gray-200 lg:sticky lg:top-0 lg:block lg:h-screen">
        <ChatPanel data={data} />
      </aside>
      <button
        onClick={() => setChatOpen(true)}
        className="fixed bottom-5 right-5 z-20 rounded-full bg-gray-900 px-5 py-3 text-sm font-medium text-white shadow-lg lg:hidden"
      >
        Ask AI
      </button>
      {chatOpen && (
        <div className="fixed inset-0 z-30 lg:hidden">
          <ChatPanel data={data} onClose={() => setChatOpen(false)} />
        </div>
      )}
    </div>
  );
}

<?php

namespace App\Services;

use App\Models\Bank;
use App\Models\FinancialMetric;
use App\Models\Report;

/**
 * Builds the analysis dataset: raw figures (with sources), ratios computed
 * from those figures, and year-over-year growth. All ratios are calculated
 * here in code, never by the language model, so they are reproducible.
 */
class FinancialDataService
{
    public const RATIOS = [
        'loan_to_deposit' => ['label' => 'Loan-to-deposit ratio', 'formula' => 'Loans and advances (net) / Customer deposits'],
        'roa' => ['label' => 'Return on assets (ROA)', 'formula' => 'Net profit / Total assets (year end)'],
        'roe' => ['label' => 'Return on equity (ROE)', 'formula' => 'Net profit / Total equity (year end)'],
        'equity_to_assets' => ['label' => 'Equity-to-assets', 'formula' => 'Total equity / Total assets'],
        'nii_to_assets' => ['label' => 'Net interest income / assets', 'formula' => 'Net interest income / Total assets'],
        'cost_of_deposits' => ['label' => 'Interest expense / deposits', 'formula' => 'Interest expense / Customer deposits'],
        'effective_tax_rate' => ['label' => 'Effective tax rate', 'formula' => 'Income tax / Profit before tax'],
    ];

    public const GROWTH_METRICS = ['net_profit', 'profit_before_tax', 'total_assets', 'loans_net', 'customer_deposits', 'total_equity', 'net_interest_income'];

    public function dataset(): array
    {
        $banks = Bank::orderBy('id')->get();
        $metrics = FinancialMetric::with('sourceReport')->get();
        $years = $metrics->pluck('fiscal_year')->unique()->sort()->values()->all();

        $codeById = $banks->pluck('code', 'id');
        $values = [];
        foreach ($metrics as $m) {
            $values[$codeById[$m->bank_id]][$m->fiscal_year][$m->metric_key] = $this->present($m);
        }

        $ratios = [];
        $growth = [];
        foreach ($values as $code => $byYear) {
            foreach ($years as $i => $fy) {
                $v = fn ($k) => $byYear[$fy][$k]['value'] ?? null;
                $ratios[$code][$fy] = [
                    'loan_to_deposit' => $this->div($v('loans_net'), $v('customer_deposits')),
                    'roa' => $this->div($v('net_profit'), $v('total_assets')),
                    'roe' => $this->div($v('net_profit'), $v('total_equity')),
                    'equity_to_assets' => $this->div($v('total_equity'), $v('total_assets')),
                    'nii_to_assets' => $this->div($v('net_interest_income'), $v('total_assets')),
                    'cost_of_deposits' => $this->div($v('interest_expense'), $v('customer_deposits')),
                    'effective_tax_rate' => $this->div($v('income_tax'), $v('profit_before_tax')),
                ];
                if ($i > 0) {
                    $prev = $years[$i - 1];
                    foreach (self::GROWTH_METRICS as $k) {
                        $now = $byYear[$fy][$k]['value'] ?? null;
                        $before = $byYear[$prev][$k]['value'] ?? null;
                        $growth[$code][$fy][$k] = ($now !== null && $before) ? ($now - $before) / abs($before) : null;
                    }
                }
            }
        }

        return [
            'currency' => 'ETB',
            'fiscal_year_note' => 'Ethiopian banks report on a July-June fiscal year. FY2023/24 = 1 July 2023 to 30 June 2024.',
            'banks' => $banks->map(fn ($b) => $b->only(['id', 'code', 'name', 'ownership', 'website']))->all(),
            'years' => $years,
            'metric_labels' => FinancialMetric::LABELS,
            'ratio_definitions' => self::RATIOS,
            'values' => $values,
            'ratios' => $ratios,
            'growth' => $growth,
            'reports' => Report::with('bank:id,code')->orderBy('bank_id')->orderBy('fiscal_year')->get()
                ->map(fn ($r) => [
                    'id' => $r->id, 'bank' => $r->bank->code, 'fiscal_year' => $r->fiscal_year,
                    'period_start' => $r->period_start->format('Y-m-d'), 'period_end' => $r->period_end->format('Y-m-d'),
                    'file_name' => $r->file_name, 'page_count' => $r->page_count,
                    'source_url' => $r->source_url, 'pdf_url' => $r->pdfUrl(),
                ])->all(),
        ];
    }

    /**
     * Compact, citable text version of all figures and ratios for the chatbot prompt.
     * Each bank-year block gets an ID like [M:CBE:2023/24] that the model must cite.
     */
    public function promptContext(?array $onlyBanks = null): string
    {
        $d = $this->dataset();
        $names = collect($d['banks'])->pluck('name', 'code');
        $lines = ["All amounts are in Ethiopian Birr (ETB), converted to whole Birr from the statements. Fiscal years end 30 June."];
        foreach ($d['values'] as $code => $byYear) {
            if ($onlyBanks && ! in_array($code, $onlyBanks, true)) {
                continue;
            }
            foreach ($byYear as $fy => $metrics) {
                $first = reset($metrics);
                $src = "{$first['source_file']}".($first['source_column'] === 'prior_year_comparative' ? ' (prior-year comparative column)' : '');
                $lines[] = "\n[M:{$code}:{$fy}] {$names[$code]} - FY{$fy} (year ended 30 June 20".substr($fy, 5, 2)."), source: {$src}, {$first['scope']} statements";
                foreach ($metrics as $key => $m) {
                    $lines[] = "  - {$m['label']}: ETB ".number_format($m['value'], 0)." (page {$m['page']})";
                }
                $r = $d['ratios'][$code][$fy] ?? [];
                $ratioText = collect($r)->filter(fn ($x) => $x !== null)
                    ->map(fn ($x, $k) => self::RATIOS[$k]['label'].' '.number_format($x * 100, 2).'%')->implode('; ');
                $lines[] = "  - Computed ratios: {$ratioText}";
                if (! empty($d['growth'][$code][$fy])) {
                    $g = collect($d['growth'][$code][$fy])->filter(fn ($x) => $x !== null)
                        ->map(fn ($x, $k) => FinancialMetric::LABELS[$k].' '.($x >= 0 ? '+' : '').number_format($x * 100, 2).'%')->implode('; ');
                    $lines[] = "  - Year-over-year growth vs previous FY: {$g}";
                }
            }
        }

        $lines[] = "\nPRE-COMPUTED RANKINGS (highest first; derived from the figures above - cite the [M:...] IDs of the banks you mention):";
        $codes = collect(array_keys($d['values']))->filter(fn ($c) => ! $onlyBanks || in_array($c, $onlyBanks, true));
        // $fy: one fiscal year to cite, or '*' to cite every year of that bank (period totals).
        $rank = function (string $title, callable $get, string $mode, ?string $fy = null, int $decimals = 2) use ($codes, $names, $d, &$lines) {
            $cite = fn ($c) => $fy === '*'
                ? ' ['.collect(array_keys($d['values'][$c]))->map(fn ($y) => "M:{$c}:{$y}")->implode(', ').']'
                : ($fy ? " [M:{$c}:{$fy}]" : '');
            $rows = $codes->map(fn ($c) => [$c, $get($c)])->filter(fn ($r) => $r[1] !== null)->sortByDesc(fn ($r) => $r[1])->values();
            if ($rows->count() < 2) {
                return;
            }
            $txt = $rows->map(fn ($r, $i) => ($i + 1).". {$names[$r[0]]} ".($mode !== 'amt'
                ? ($mode === 'growth' && $r[1] >= 0 ? '+' : '').number_format($r[1] * 100, 2).'%'
                : 'ETB '.number_format($r[1] / 1e9, $decimals).' bn').$cite($r[0]))->implode('; ');
            $lines[] = "  - {$title}: {$txt}";
        };
        foreach ($d['years'] as $fy) {
            foreach (['net_profit', 'total_assets', 'customer_deposits', 'loans_net', 'total_equity'] as $k) {
                $rank(FinancialMetric::LABELS[$k]." FY{$fy}", fn ($c) => $d['values'][$c][$fy][$k]['value'] ?? null, 'amt', $fy);
            }
            foreach (['loan_to_deposit', 'roa', 'roe'] as $k) {
                $rank(self::RATIOS[$k]['label']." FY{$fy}", fn ($c) => $d['ratios'][$c][$fy][$k] ?? null, 'pct', $fy);
            }
            foreach (['net_profit', 'total_assets', 'customer_deposits'] as $k) {
                $rank("YoY growth in ".FinancialMetric::LABELS[$k]." FY{$fy}", fn ($c) => $d['growth'][$c][$fy][$k] ?? null, 'growth', $fy);
            }
        }
        $first = reset($d['years']);
        $last = end($d['years']);
        $rank("Total net profit summed over FY{$first} to FY{$last}", fn ($c) => array_sum(array_map(fn ($y) => $y['net_profit']['value'] ?? 0, $d['values'][$c])), 'amt', '*', 3);
        $rank("Net profit growth over the whole period FY{$first} to FY{$last}", function ($c) use ($d, $first, $last) {
            $a = $d['values'][$c][$first]['net_profit']['value'] ?? null;
            $b = $d['values'][$c][$last]['net_profit']['value'] ?? null;

            return ($a && $b !== null) ? ($b - $a) / abs($a) : null;
        }, 'growth', '*');

        return implode("\n", $lines);
    }

    private function present(FinancialMetric $m): array
    {
        return [
            'value' => (float) $m->value,
            'label' => FinancialMetric::LABELS[$m->metric_key],
            'reported_value' => (int) $m->reported_value,
            'reported_unit' => (int) $m->reported_unit,
            'unit_label' => (int) $m->reported_unit === 1000 ? "ETB '000" : 'ETB',
            'scope' => $m->scope,
            'page' => $m->source_page,
            'report_id' => $m->source_report_id,
            'source_file' => $m->sourceReport->file_name,
            'source_column' => $m->source_column,
            'pdf_url' => $m->sourceReport->pdfUrl($m->source_page),
            'note' => $m->note,
        ];
    }

    private function div(?float $a, ?float $b): ?float
    {
        return ($a === null || ! $b) ? null : round($a / $b, 6);
    }
}

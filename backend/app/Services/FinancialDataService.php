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

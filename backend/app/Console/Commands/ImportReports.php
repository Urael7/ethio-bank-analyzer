<?php

namespace App\Console\Commands;

use App\Models\Bank;
use App\Models\DocumentChunk;
use App\Models\FinancialMetric;
use App\Models\Report;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Loads the output of the Python extraction step into the database:
 *   data/reports.json  -> banks, reports
 *   data/metrics.json  -> financial_metrics (with source page for every figure)
 *   data/pages/*.json  -> document_chunks (text used by the RAG chatbot)
 *
 * Safe to run again: rows are upserted and chunks are rebuilt.
 */
class ImportReports extends Command
{
    protected $signature = 'reports:import {--skip-chunks : Only import banks, reports and metrics}';

    protected $description = 'Import banks, annual reports, extracted financial metrics and report text chunks';

    private const CHUNK_CHARS = 1500;

    private const CHUNK_OVERLAP = 200;

    public function handle(): int
    {
        $dataDir = config('financial.data_path');
        $manifest = $this->readJson("{$dataDir}/reports.json");
        $metrics = $this->readJson("{$dataDir}/metrics.json");

        DB::transaction(function () use ($manifest, $metrics, $dataDir) {
            $banks = [];
            foreach ($manifest['banks'] as $b) {
                $banks[$b['code']] = Bank::updateOrCreate(['code' => $b['code']], $b);
            }

            $reports = [];
            foreach ($manifest['reports'] as $r) {
                $pagesFile = "{$dataDir}/pages/".pathinfo($r['file'], PATHINFO_FILENAME).'.json';
                if (! is_file($pagesFile)) {
                    $this->warn("Skipping {$r['file']}: no extracted pages (run extraction/extract_pages.py)");

                    continue;
                }
                $report = Report::updateOrCreate(
                    ['bank_id' => $banks[$r['bank']]->id, 'fiscal_year' => $r['fiscal_year']],
                    [
                        'period_start' => $r['period_start'],
                        'period_end' => $r['period_end'],
                        'currency' => 'ETB',
                        'file_name' => $r['file'],
                        'source_url' => $r['source_url'],
                    ]
                );
                $reports[$r['file']] = $report;
            }

            $count = 0;
            foreach ($metrics['entries'] as $e) {
                $bank = $banks[$e['bank']] ?? throw new RuntimeException("Unknown bank {$e['bank']}");
                $source = $reports[$e['source_file']] ?? throw new RuntimeException("Unknown source report {$e['source_file']}");
                $periodEnd = $this->periodEnd($e['fiscal_year']);
                foreach ($e['values'] as $key => $spec) {
                    if (! array_key_exists($key, FinancialMetric::LABELS)) {
                        throw new RuntimeException("Unknown metric {$key}");
                    }
                    [$amount, $page] = $spec;
                    $note = $spec[2]['note'] ?? ($e['note'] ?? null);
                    FinancialMetric::updateOrCreate(
                        ['bank_id' => $bank->id, 'fiscal_year' => $e['fiscal_year'], 'metric_key' => $key],
                        [
                            'period_end' => $periodEnd,
                            'value' => $amount * $e['unit'],
                            'currency' => $e['currency'],
                            'reported_value' => $amount,
                            'reported_unit' => $e['unit'],
                            'scope' => $e['scope'],
                            'source_report_id' => $source->id,
                            'source_page' => $page,
                            'source_column' => $e['column'],
                            'note' => $note,
                        ]
                    );
                    $count++;
                }
            }
            $this->info("Imported ".count($banks).' banks, '.count($reports)." reports, {$count} metric values.");
        });

        if (! $this->option('skip-chunks')) {
            $this->importChunks($dataDir);
        }

        return self::SUCCESS;
    }

    private function importChunks(string $dataDir): void
    {
        $total = 0;
        foreach (Report::all() as $report) {
            $doc = $this->readJson("{$dataDir}/pages/".pathinfo($report->file_name, PATHINFO_FILENAME).'.json');
            $report->update(['page_count' => count($doc['pages'])]);
            DocumentChunk::where('report_id', $report->id)->delete();

            $rows = [];
            foreach ($doc['pages'] as $page) {
                $text = $this->clean($page['text']);
                if (mb_strlen($text) < 120) {
                    continue; // covers, photos, blank pages
                }
                foreach ($this->split($text) as $i => $piece) {
                    $rows[] = [
                        'report_id' => $report->id,
                        'page' => $page['page'],
                        'chunk_index' => $i,
                        'content' => $piece,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
            }
            foreach (array_chunk($rows, 200) as $batch) {
                DocumentChunk::insert($batch);
            }
            $total += count($rows);
            $this->line("  {$report->file_name}: ".count($rows).' chunks');
        }
        $this->info("Created {$total} text chunks. Run `php artisan reports:embed` to add Gemini embeddings.");
    }

    private function clean(string $text): string
    {
        $text = preg_replace('/[ \t]{2,}/u', '  ', $text);

        return trim(preg_replace("/\n{3,}/u", "\n\n", $text));
    }

    /** Split long pages into overlapping pieces so each chunk stays focused. */
    private function split(string $text): array
    {
        if (mb_strlen($text) <= self::CHUNK_CHARS) {
            return [$text];
        }
        $pieces = [];
        $start = 0;
        $len = mb_strlen($text);
        while ($start < $len) {
            $piece = mb_substr($text, $start, self::CHUNK_CHARS);
            if ($start + self::CHUNK_CHARS < $len) {
                $cut = mb_strrpos($piece, "\n");
                if ($cut !== false && $cut > self::CHUNK_CHARS / 2) {
                    $piece = mb_substr($piece, 0, $cut);
                }
            }
            $pieces[] = trim($piece);
            if ($start + mb_strlen($piece) >= $len) {
                break;
            }
            $start += max(1, mb_strlen($piece) - self::CHUNK_OVERLAP);
        }

        return $pieces;
    }

    private function periodEnd(string $fiscalYear): string
    {
        // "2023/24" -> fiscal year ended 30 June 2024
        return '20'.substr($fiscalYear, 5, 2).'-06-30';
    }

    private function readJson(string $path): array
    {
        if (! is_file($path)) {
            throw new RuntimeException("Missing file: {$path}");
        }

        return json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    }
}

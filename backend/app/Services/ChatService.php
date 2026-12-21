<?php

namespace App\Services;

use App\Models\ChatLog;
use App\Models\FinancialMetric;
use App\Models\Report;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Retrieval-Augmented Generation:
 *  1. retrieve the structured figures (always) and the most relevant report passages,
 *  2. give them to Gemini with strict "answer only from these sources" rules,
 *  3. map the IDs the model cites back to the report, page and PDF link.
 */
class ChatService
{
    private const SYSTEM_PROMPT = <<<'TXT'
You are a financial analyst assistant for a platform that analyses the annual reports of Ethiopian banks
(Commercial Bank of Ethiopia, Awash Bank, Bank of Abyssinia, Dashen Bank) for fiscal years 2021/22 to 2023/24.

Strict rules:
1. Use ONLY the information inside <figures> and <passages>. Never use outside knowledge, news, or estimates.
2. Every number you state must come from those sources. Cite each fact with its ID in square brackets,
   e.g. [M:CBE:2023/24] for a figure block or [S3] for a report passage. Use the exact IDs given.
3. Prefer the <figures> block for amounts, ratios and growth: these were extracted from the audited statements
   and the ratios were computed by the platform. Do not recompute ratios differently.
   For "which bank is highest / lowest / grew most" questions, read the PRE-COMPUTED RANKINGS section and
   report its order exactly; when no year is named, give the ranking for every fiscal year available.
4. Always state the currency (ETB / Birr) and the fiscal year (e.g. FY2023/24, year ended 30 June 2024).
   Write large amounts in a readable way, e.g. "ETB 22.02 billion".
5. If the sources do not contain the answer, say clearly that the collected reports do not contain that information,
   and set "grounded" to false. Never guess.
6. Be concise: a direct answer first, then a short comparison or bullet list if useful. Use Markdown.
TXT;

    public function __construct(
        private readonly GeminiClient $gemini,
        private readonly RetrievalService $retrieval,
        private readonly FinancialDataService $data,
    ) {}

    public function answer(string $question): array
    {
        $banks = $this->retrieval->banksMentioned($question);
        $passages = $this->retrieval->search($question, config('financial.rag.top_k'), $banks);

        $figures = $this->data->promptContext($banks ?: null);
        $passageText = $passages->values()->map(fn ($c, $i) => sprintf(
            "[S%d] %s FY%s, %s, page %d:\n%s",
            $i + 1, $c->report->bank->name, $c->report->fiscal_year, $c->report->file_name, $c->page, mb_substr($c->content, 0, 1800)
        ))->implode("\n\n");

        $prompt = "<figures>\n{$figures}\n</figures>\n\n<passages>\n{$passageText}\n</passages>\n\nQuestion: {$question}";

        try {
            $result = $this->gemini->generateJson(self::SYSTEM_PROMPT, $prompt, [
                'type' => 'OBJECT',
                'properties' => [
                    'answer' => ['type' => 'STRING', 'description' => 'Markdown answer with inline [ID] citations'],
                    'citations' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING'], 'description' => 'IDs cited in the answer'],
                    'grounded' => ['type' => 'BOOLEAN', 'description' => 'false if the sources did not contain the answer'],
                ],
                'required' => ['answer', 'citations', 'grounded'],
            ]);
        } catch (Throwable $e) {
            ChatLog::create(['question' => $question, 'answer' => $e->getMessage(), 'status' => 'error']);
            throw $e;
        }

        $answer = (string) ($result['answer'] ?? '');
        // Collect IDs both from the citation list and from inline markers in the text.
        preg_match_all('/\[(M:[A-Z]+:\d{4}\/\d{2}|S\d+)\]/', $answer, $inline);
        $ids = collect($result['citations'] ?? [])->merge($inline[1])
            ->map(fn ($id) => trim($id, '[] '))->unique()->values();

        $sources = $this->resolveSources($ids, $passages);
        ChatLog::create(['question' => $question, 'answer' => $answer, 'sources' => $sources, 'status' => 'ok']);

        return [
            'answer' => $answer,
            'grounded' => (bool) ($result['grounded'] ?? false),
            'sources' => $sources,
            'retrieval' => [
                'banks_filter' => $banks,
                'passages_considered' => $passages->count(),
                'mode' => \App\Models\DocumentChunk::whereNotNull('embedding')->exists() ? 'hybrid (semantic + keyword)' : 'keyword',
            ],
        ];
    }

    /** Turn cited IDs into verifiable references (report, page, PDF link). */
    private function resolveSources(Collection $ids, Collection $passages): array
    {
        $sources = [];
        foreach ($ids as $id) {
            if (preg_match('/^S(\d+)$/', $id, $m)) {
                $chunk = $passages->values()->get((int) $m[1] - 1);
                if (! $chunk) {
                    continue; // model cited something that was not provided: drop it
                }
                $sources[] = [
                    'id' => $id, 'type' => 'passage',
                    'bank' => $chunk->report->bank->code, 'fiscal_year' => $chunk->report->fiscal_year,
                    'file_name' => $chunk->report->file_name, 'page' => $chunk->page,
                    'pdf_url' => $chunk->report->pdfUrl($chunk->page),
                    'excerpt' => mb_substr(preg_replace('/\s+/', ' ', $chunk->content), 0, 280),
                ];
            } elseif (preg_match('/^M:([A-Z]+):(\d{4}\/\d{2})$/', $id, $m)) {
                $metrics = FinancialMetric::with('sourceReport')
                    ->whereHas('bank', fn ($q) => $q->where('code', $m[1]))
                    ->where('fiscal_year', $m[2])->get();
                if ($metrics->isEmpty()) {
                    continue;
                }
                /** @var Report $report */
                $report = $metrics->first()->sourceReport;
                $pages = $metrics->pluck('source_page')->unique()->sort()->values()->all();
                // Link to the statement page that holds most of the figures (the main statement),
                // not to a note page that happens to come first.
                $counts = $metrics->countBy('source_page');
                $main = (int) $counts->filter(fn ($n) => $n === $counts->max())->keys()->min();
                $sources[] = [
                    'id' => $id, 'type' => 'financial_statements',
                    'bank' => $m[1], 'fiscal_year' => $m[2],
                    'file_name' => $report->file_name, 'page' => $main, 'pages' => $pages,
                    'pdf_url' => $report->pdfUrl($main),
                    'excerpt' => 'Audited financial statements, pages '.implode(', ', $pages)
                        .($metrics->first()->source_column === 'prior_year_comparative' ? ' (prior-year comparative column)' : ''),
                ];
            }
        }

        return $sources;
    }
}

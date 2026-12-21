<?php

namespace App\Services;

use App\Models\DocumentChunk;
use App\Models\Report;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Finds the report passages most relevant to a question.
 * Hybrid search: semantic (Gemini embeddings + cosine similarity) when
 * embeddings exist, plus MySQL FULLTEXT keyword search. Results from both are
 * merged, so the chatbot still works with keyword search alone.
 */
class RetrievalService
{
    private const BANK_ALIASES = [
        'CBE' => ['cbe', 'commercial bank'],
        'AWASH' => ['awash'],
        'BOA' => ['abyssinia', 'boa'],
        'DASHEN' => ['dashen'],
    ];

    public function __construct(private readonly GeminiClient $gemini) {}

    /** Bank codes named in the question, e.g. ["CBE", "DASHEN"]. Empty = all banks. */
    public function banksMentioned(string $question): array
    {
        $q = mb_strtolower($question);
        $found = [];
        foreach (self::BANK_ALIASES as $code => $aliases) {
            foreach ($aliases as $alias) {
                if (preg_match('/\b'.preg_quote($alias, '/').'\b/u', $q)) {
                    $found[] = $code;
                    break;
                }
            }
        }

        return $found;
    }

    /** @return Collection<int, DocumentChunk> */
    public function search(string $question, int $topK, array $bankCodes = []): Collection
    {
        $reportIds = Report::query()
            ->when($bankCodes, fn ($q) => $q->whereHas('bank', fn ($b) => $b->whereIn('code', $bankCodes)))
            ->pluck('id')->all();

        $semantic = $this->semantic($question, $reportIds, $topK);
        $keyword = $this->keyword($question, $reportIds, $topK);

        // Interleave the two lists, dropping duplicates, until topK passages are chosen.
        $merged = collect();
        $max = max($semantic->count(), $keyword->count());
        for ($i = 0; $i < $max && $merged->count() < $topK; $i++) {
            foreach ([$semantic->get($i), $keyword->get($i)] as $id) {
                if ($id !== null && ! $merged->contains($id) && $merged->count() < $topK) {
                    $merged->push($id);
                }
            }
        }

        $chunks = DocumentChunk::with('report.bank')->whereIn('id', $merged)->get()->keyBy('id');

        return $merged->map(fn ($id) => $chunks->get($id))->filter()->values();
    }

    /** @return Collection<int, int> chunk ids, best first */
    private function semantic(string $question, array $reportIds, int $topK): Collection
    {
        if (! $this->gemini->isConfigured() || ! DocumentChunk::whereNotNull('embedding')->exists()) {
            return collect();
        }
        try {
            $query = $this->gemini->embed([$question], 'RETRIEVAL_QUERY')[0] ?? null;
        } catch (Throwable $e) {
            report($e);

            return collect();
        }
        if (! $query) {
            return collect();
        }
        $qNorm = sqrt(array_sum(array_map(fn ($x) => $x * $x, $query)));

        $scores = [];
        DocumentChunk::select(['id', 'embedding'])
            ->whereIn('report_id', $reportIds)
            ->whereNotNull('embedding')
            ->chunkById(500, function ($rows) use (&$scores, $query, $qNorm) {
                foreach ($rows as $row) {
                    $vec = json_decode($row->embedding, true);
                    $dot = 0.0;
                    $norm = 0.0;
                    foreach ($vec as $i => $x) {
                        $dot += $x * ($query[$i] ?? 0);
                        $norm += $x * $x;
                    }
                    $scores[$row->id] = $norm > 0 ? $dot / (sqrt($norm) * $qNorm) : 0;
                }
            });
        arsort($scores);

        return collect(array_slice(array_keys($scores), 0, $topK));
    }

    /** @return Collection<int, int> */
    private function keyword(string $question, array $reportIds, int $topK): Collection
    {
        $terms = trim(preg_replace('/[^\p{L}\p{N}\s\/]+/u', ' ', $question));
        if ($terms === '') {
            return collect();
        }
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return DocumentChunk::whereIn('report_id', $reportIds)
                ->whereRaw('MATCH(content) AGAINST (? IN NATURAL LANGUAGE MODE)', [$terms])
                ->orderByRaw('MATCH(content) AGAINST (? IN NATURAL LANGUAGE MODE) DESC', [$terms])
                ->limit($topK)->pluck('id');
        }
        $words = collect(explode(' ', mb_strtolower($terms)))->filter(fn ($w) => mb_strlen($w) > 3)->take(5);

        return DocumentChunk::whereIn('report_id', $reportIds)
            ->where(fn ($q) => $words->each(fn ($w) => $q->orWhere('content', 'like', "%{$w}%")))
            ->limit($topK)->pluck('id');
    }
}

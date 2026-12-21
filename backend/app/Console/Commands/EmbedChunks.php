<?php

namespace App\Console\Commands;

use App\Models\DocumentChunk;
use App\Services\GeminiClient;
use Illuminate\Console\Command;
use Throwable;

/**
 * Adds Gemini embeddings to report chunks that do not have one yet.
 * Resumable: if the free-tier rate limit stops it, just run it again.
 */
class EmbedChunks extends Command
{
    protected $signature = 'reports:embed {--batch=100} {--pause=700 : Milliseconds to wait between API calls}';

    protected $description = 'Create Gemini embeddings for report text chunks (semantic search for the chatbot)';

    public function handle(GeminiClient $gemini): int
    {
        if (! $gemini->isConfigured()) {
            $this->error('Set GEMINI_API_KEY in backend/.env first.');

            return self::FAILURE;
        }
        $todo = DocumentChunk::whereNull('embedding')->count();
        $this->info("{$todo} chunks need embeddings.");
        $bar = $this->output->createProgressBar($todo);

        $failed = false;
        DocumentChunk::whereNull('embedding')->select(['id', 'content'])
            ->chunkById((int) $this->option('batch'), function ($chunks) use ($gemini, $bar, &$failed) {
                $vectors = null;
                for ($attempt = 1; $attempt <= 5 && $vectors === null; $attempt++) {
                    try {
                        $vectors = $gemini->embed($chunks->pluck('content')->all());
                    } catch (Throwable $e) {
                        $rateLimited = str_contains($e->getMessage(), '(429)');
                        if (! $rateLimited || $attempt === 5) {
                            $this->newLine();
                            $this->error(mb_substr($e->getMessage(), 0, 200));
                            $failed = true;

                            return false; // stop; run the command again later to continue
                        }
                        // Free tier: per-minute quota. Wait for the window to reset, then retry.
                        sleep(65);
                    }
                }
                foreach ($chunks->values() as $i => $chunk) {
                    if (isset($vectors[$i])) {
                        DocumentChunk::whereKey($chunk->id)->update(['embedding' => json_encode(array_map(fn ($x) => round($x, 6), $vectors[$i]))]);
                    }
                }
                $bar->advance($chunks->count());
                usleep((int) $this->option('pause') * 1000);
            });

        $bar->finish();
        $this->newLine();
        $left = DocumentChunk::whereNull('embedding')->count();
        $this->info($left ? "{$left} chunks still without embeddings: run the command again." : 'All chunks are embedded.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}

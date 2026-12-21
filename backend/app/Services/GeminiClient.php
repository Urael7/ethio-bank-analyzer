<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Thin wrapper around the Google Gemini REST API (AI Studio key).
 * Used for two things: text embeddings (retrieval) and answer generation.
 */
class GeminiClient
{
    public function __construct(private readonly array $config) {}

    public static function fromConfig(): self
    {
        return new self(config('financial.gemini'));
    }

    public function isConfigured(): bool
    {
        return ! empty($this->config['api_key']);
    }

    /**
     * Embed many texts at once. Returns one float vector per input text.
     *
     * @param  string[]  $texts
     * @return array<int, float[]>
     */
    public function embed(array $texts, string $taskType = 'RETRIEVAL_DOCUMENT'): array
    {
        $model = 'models/'.$this->config['embedding_model'];
        $requests = array_map(fn ($t) => [
            'model' => $model,
            'content' => ['parts' => [['text' => mb_substr($t, 0, 8000)]]],
            'taskType' => $taskType,
            'outputDimensionality' => $this->config['embedding_dimensions'],
        ], array_values($texts));

        $json = $this->post("{$model}:batchEmbedContents", ['requests' => $requests]);

        return array_map(fn ($e) => $e['values'], $json['embeddings'] ?? []);
    }

    /**
     * Generate a JSON answer that follows the given response schema.
     */
    public function generateJson(string $systemPrompt, string $userPrompt, array $schema): array
    {
        $body = [
            'systemInstruction' => ['parts' => [['text' => $systemPrompt]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $userPrompt]]]],
            'generationConfig' => [
                'temperature' => 0.1,
                'responseMimeType' => 'application/json',
                'responseSchema' => $schema,
            ],
        ];
        // Try the main model, then the fallbacks: free-tier models are sometimes
        // overloaded (503) or rate-limited (429) for a short while.
        $models = array_values(array_unique(array_filter(array_merge(
            [$this->config['model']],
            array_map('trim', explode(',', (string) ($this->config['fallback_models'] ?? '')))
        ))));
        foreach ($models as $i => $model) {
            try {
                $json = $this->post('models/'.$model.':generateContent', $body);
                break;
            } catch (RuntimeException $e) {
                $retryable = preg_match('/\((429|500|503|404)\)/', $e->getMessage());
                if (! $retryable || $i === count($models) - 1) {
                    throw $e;
                }
            }
        }

        $text = $json['candidates'][0]['content']['parts'][0]['text'] ?? null;
        if ($text === null) {
            $reason = $json['candidates'][0]['finishReason'] ?? ($json['promptFeedback']['blockReason'] ?? 'unknown');
            throw new RuntimeException("Gemini returned no answer (reason: {$reason}).");
        }
        $decoded = json_decode($text, true);
        if (! is_array($decoded)) {
            throw new RuntimeException('Gemini returned an answer that is not valid JSON.');
        }

        return $decoded;
    }

    private function post(string $path, array $body): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('GEMINI_API_KEY is not set in backend/.env');
        }
        $response = $this->http()->post($path, $body);
        if ($response->failed()) {
            $message = $response->json('error.message') ?? $response->body();
            throw new RuntimeException("Gemini API error ({$response->status()}): ".mb_substr($message, 0, 300));
        }

        return $response->json();
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl($this->config['base_url'])
            ->withHeaders(['x-goog-api-key' => $this->config['api_key']])
            ->timeout($this->config['timeout'])
            ->retry(3, 2000, fn ($e) => in_array(optional($e->response ?? null)->status(), [429, 500, 503], true), throw: false)
            ->acceptJson();
    }
}

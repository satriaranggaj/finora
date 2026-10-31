<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OpenAICompatibleProvider implements AIProviderInterface
{
    public function __construct(
        protected string $baseUrl,
        protected string $model,
        protected int $timeout,
        protected int $maxTokens,
        protected float $temperature,
        protected string $apiKey = '',
    ) {
    }

    public function chat(array $messages, array $options = []): array
    {
        $payload = array_filter([
            'model' => $this->model,
            'messages' => $messages,
            'stream' => false,
            'max_tokens' => $this->maxTokens,
            'temperature' => $this->temperature,
            'seed' => $options['seed'] ?? null,
        ], fn ($value) => $value !== null);

        $client = Http::timeout($this->timeout);

        if ($this->apiKey) {
            $client = $client->withToken($this->apiKey);
        }

        try {
            $response = $client
                ->post("{$this->baseUrl}/v1/chat/completions", $payload);
        } catch (\Throwable $e) {
            Log::warning('OpenAI-compatible provider connection error: ' . $e->getMessage());

            throw new AIProviderException(
                'Gagal menghubungi penyedia AI OpenAI-compatible.'
            );
        }

        if (! $response->successful()) {
            Log::error('OpenAI-compatible provider error', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            throw new AIProviderException(
                'Gagal menghubungi penyedia AI OpenAI-compatible.'
            );
        }

        $data = $response->json();

        $content = $data['choices'][0]['message']['content'] ?? '';

        return [
            'content' => $content,
            'raw' => $data,
        ];
    }

    public function isAvailable(): bool
    {
        try {
            $client = Http::timeout(5);

            if ($this->apiKey) {
                $client = $client->withToken($this->apiKey);
            }

            $response = $client->get("{$this->baseUrl}/v1/models");

            return $response->successful();
        } catch (\Throwable $e) {
            return false;
        }
    }
}

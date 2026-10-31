<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OllamaProvider implements AIProviderInterface
{
    public function __construct(
        protected string $baseUrl,
        protected string $model,
        protected int $timeout,
        protected int $maxTokens,
        protected float $temperature,
    ) {
    }

    public function chat(array $messages, array $options = []): array
    {
        $payload = array_filter([
            'model' => $this->model,
            'messages' => $messages,
            'stream' => false,
            'options' => array_filter([
                'num_predict' => $this->maxTokens,
                'temperature' => $this->temperature,
                'seed' => $options['seed'] ?? null,
            ], fn ($value) => $value !== null),
        ], fn ($value) => $value !== null);

        $response = Http::timeout($this->timeout)
            ->post("{$this->baseUrl}/api/chat", $payload);

        if (! $response->successful()) {
            Log::error('Ollama provider error', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            throw new AIProviderException(
                'Gagal menghubungi Ollama. Pastikan Ollama berjalan dan model tersedia.'
            );
        }

        $data = $response->json();

        $content = $data['message']['content'] ?? '';

        return [
            'content' => $content,
            'raw' => $data,
        ];
    }

    public function isAvailable(): bool
    {
        try {
            $response = Http::timeout(5)->get("{$this->baseUrl}/api/tags");

            return $response->successful();
        } catch (\Throwable $e) {
            return false;
        }
    }
}

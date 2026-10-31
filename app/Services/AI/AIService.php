<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AIService
{
    public function __construct(
        protected AIProviderInterface $provider,
        protected FinancialContextService $contextService,
        protected bool $enabled,
        protected string $systemPrompt,
    ) {
    }

    /**
     * Chat dengan asisten AI untuk mencatat transaksi atau bertanya keuangan.
     *
     * @param  array<int, array{role: string, content: string}>  $messages
     * @param  int|null  $userId
     * @return array{content: string, available: boolean, raw: array<string, mixed>}
     */
    public function chat(array $messages, ?int $userId = null): array
    {
        if (! $this->enabled) {
            return [
                'content' => 'Maaf, fitur AI advisor saat ini tidak diaktifkan. Anda tetap dapat mencatat transaksi secara manual melalui formulir.',
                'available' => false,
                'raw' => [],
            ];
        }

        if (! $this->provider->isAvailable()) {
            return [
                'content' => 'Maaf, layanan AI tidak dapat diakses saat ini. Pastikan FastAPI AI service berjalan. Pencatatan manual tetap tersedia.',
                'available' => false,
                'raw' => [],
            ];
        }

        try {
            $context = $this->contextService->buildContext($userId ?? 0);

            $systemMessages = [
                [
                    'role' => 'system',
                    'content' => $this->systemPrompt . "\n\n" . $context,
                ],
            ];

            $allMessages = array_merge($systemMessages, $messages);

            $result = $this->provider->chat($allMessages, [
                'temperature' => 0.2,
            ]);

            return [
                'content' => $this->sanitizeResponse($result['content']),
                'available' => true,
                'raw' => $result['raw'],
            ];
        } catch (AIProviderException $e) {
            Log::warning('AI provider error: ' . $e->getMessage());

            return [
                'content' => 'Maaf, layanan AI mengalami gangguan. Silakan coba lagi nanti atau catat transaksi secara manual.',
                'available' => false,
                'raw' => [],
            ];
        }
    }

    /**
     * Ekstraksi transaksi draft dari pesan pengguna (untuk input chat transaksi).
     *
     * @param  string  $userMessage
     * @param  int|null  $userId
     * @return array{transaction: array<string, mixed>, clarifications: array<string>, content: string}
     */
    public function extractTransactionDraft(string $userMessage, ?int $userId = null): array
    {
        $prompt = [
            [
                'role' => 'user',
                'content' => $this->buildExtractionPrompt($userMessage),
            ],
        ];

        $result = $this->chat($prompt, $userId);

        if (! $result['available']) {
            return [
                'transaction' => [],
                'clarifications' => [],
                'content' => $result['content'],
            ];
        }

        $decoded = $this->safeJsonDecode($result['content']);

        return [
            'transaction' => $decoded['transaction'] ?? [],
            'clarifications' => $decoded['clarifications'] ?? [],
            'content' => $result['content'],
        ];
    }

    /**
     * Bangun prompt ekstraksi transaksi.
     */
    protected function buildExtractionPrompt(string $userMessage): string
    {
        return <<<PROMPT
        Ekstrak informasi transaksi keuangan dari pesan berikut dalam Bahasa Indonesia:
        
        "{$userMessage}"
        
        Kembalikan hasil dalam format JSON mentah (tanpa markdown code block) dengan kunci:
        - type: "income", "expense", atau "transfer"
        - amount: integer (nominal Rupiah, tanpa titik/koma)
        - date: "YYYY-MM-DD" (default hari ini jika tidak disebutkan)
        - category: string (kategori saran, contoh: Makanan, Transportasi, Gaji)
        - description: string
        - money_location: string (nama money location, boleh null)
        
        Jika type transfer, tambahkan:
        - source_money_location: string
        - destination_money_location: string
        
        Jika informasi penting tidak jelas atau belum cukup, tambahkan kunci:
        - clarifications: array of string (pertanyaan untuk pengguna)
        
        Jangan mengarang nominal, tanggal, kategori, atau sumber uang.
        Hanya kembalikan JSON, tanpa teks tambahan.
        PROMPT;
    }

    /**
     * Bersihkan respons AI dari data sensitif (PII) sebelum ditampilkan.
     */
    protected function sanitizeResponse(string $content): string
    {
        $content = preg_replace('/\b\d{10,}\b/', '[nomor disembunyikan]', $content);
        $content = preg_replace('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', '[email disembunyikan]', $content);

        return $content;
    }

    /**
     * Decode JSON dengan aman, menangani markdown code block.
     *
     * @return array<string, mixed>
     */
    protected function safeJsonDecode(string $json): array
    {
        // Hapus markdown code block jika ada
        $cleaned = preg_replace('/```(?:json)?\s*/i', '', $json);
        $cleaned = str_replace('```', '', $cleaned);

        // Ambil antara first { dan last }
        $start = strpos($cleaned, '{');
        $end = strrpos($cleaned, '}');

        if ($start === false || $end === false || $end < $start) {
            return [];
        }

        $jsonSubstr = substr($cleaned, $start, $end - $start + 1);

        $decoded = json_decode($jsonSubstr, true);

        return is_array($decoded) ? $decoded : [];
    }
}

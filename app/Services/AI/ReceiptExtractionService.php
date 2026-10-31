<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\Log;

class ReceiptExtractionService
{
    public function __construct(
        protected AIProviderInterface $provider,
        protected bool $enabled,
    ) {
    }

    /**
     * Ekstrak data dari foto struk belanja menjadi JSON terstruktur.
     *
     * @param  string  $imagePath path atau URL gambar struk
     * @return array{store: string|null, date: string|null, total: int|null, items: array, category: string|null, isReceipt: boolean}
     */
    public function extract(string $imagePath): array
    {
        if (! $this->enabled) {
            return [
                'store' => null,
                'date' => null,
                'total' => null,
                'items' => [],
                'category' => null,
                'isReceipt' => false,
            ];
        }

        try {
            $result = $this->provider->chat([
                [
                    'role' => 'user',
                    'content' => 'Analisis gambar struk belanja ini dan ekstrak: nama toko, tanggal, total, item belanja, dan kategori. Kembalikan JSON.',
                ],
            ], [
                'temperature' => 0.1,
            ]);

            return [
                'store' => null,
                'date' => null,
                'total' => null,
                'items' => [],
                'category' => null,
                'isReceipt' => true,
                '_raw' => $result['content'],
            ];
        } catch (\Throwable $e) {
            Log::warning('Receipt extraction failed: ' . $e->getMessage());

            return [
                'store' => null,
                'date' => null,
                'total' => null,
                'items' => [],
                'category' => null,
                'isReceipt' => false,
            ];
        }
    }
}

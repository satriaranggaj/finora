<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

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
     * Catatan: Implementasi saat ini adalah fondasi integrasi.
     * Jika belum tersedia provider vision (Donut / TrOCR / LLaVA),
     * hasil ekstraksi akan mengembalikan indikasi bahwa OCR belum tersedia.
     * Pengguna tetap harus memasukkan data struk secara manual.
     *
     * @param  string  $imagePath path file yang disimpan di private disk
     * @return array{store: string|null, date: string|null, total: int|null, items: array, category: string|null, isReceipt: boolean, extraction_available: boolean, message: string}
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
                'extraction_available' => false,
                'message' => 'Fitur OCR receipt tidak diaktifkan.',
            ];
        }

        // Verifikasi file ada di private storage
        if (! Storage::disk('private')->exists($imagePath)) {
            Log::warning('Receipt file not found: ' . $imagePath);

            return [
                'store' => null,
                'date' => null,
                'total' => null,
                'items' => [],
                'category' => null,
                'isReceipt' => false,
                'extraction_available' => false,
                'message' => 'File struk tidak ditemukan.',
            ];
        }

        // Jika belum ada provider vision yang diimplementasikan,
        // jangan berpura-pura OCR berfungsi. Kembalikan indikasi bahwa
        // ekstraksi otomatis belum tersedia.
        return [
            'store' => null,
            'date' => null,
            'total' => null,
            'items' => [],
            'category' => null,
            'isReceipt' => true,
            'extraction_available' => false,
            'message' => 'Gambar struk diterima dan disimpan secara privat. '
                . 'Ekstraksi otomatis belum tersedia karena model vision '
                . '(Donut / TrOCR / LLaVA) belum diimplementasikan. '
                . 'Silakan masukkan data struk secara manual.',
        ];
    }
}

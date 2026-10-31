<?php

namespace App\Http\Controllers\AI;

use App\Actions\Transactions\CreateTransaction;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\MoneyLocation;
use App\Services\AI\AIService;
use App\Services\AI\ReceiptExtractionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class AIController extends Controller
{
    public function __construct(
        protected AIService $aiService,
        protected ReceiptExtractionService $receiptService,
        protected CreateTransaction $createTransaction,
    ) {
        // Auth middleware already applied at route group level
    }

    /**
     * Chat dengan asisten AI Finora.
     */
    public function chat(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
        ]);

        $messages = [
            [
                'role' => 'user',
                'content' => $validated['message'],
            ],
        ];

        $result = $this->aiService->chat($messages, Auth::id());

        return response()->json([
            'available' => $result['available'],
            'content' => $result['content'],
        ]);
    }

    /**
     * Ekstrak draft transaksi dari pesan pengguna (input chat transaksi).
     * Hasilnya berupa draft yang harus dikonfirmasi pengguna sebelum disimpan.
     */
    public function transactionDraft(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
        ]);

        $result = $this->aiService->extractTransactionDraft(
            $validated['message'],
            Auth::id()
        );

        return response()->json([
            'available' => ! empty($result['content']),
            'transaction' => $result['transaction'],
            'clarifications' => $result['clarifications'],
            'content' => $result['content'],
        ]);
    }

    /**
     * Simpan draft transaksi dari AI setelah dikonfirmasi pengguna.
     */
    public function saveDraft(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'in:income,expense,transfer'],
            'amount' => ['required', 'integer', 'min:1'],
            'date' => ['required', 'date'],
            'description' => ['required', 'string', 'max:255'],
            'money_location' => ['nullable', 'string'],
            'category' => ['nullable', 'string'],
            'source_money_location' => ['nullable', 'string'],
            'destination_money_location' => ['nullable', 'string'],
            'clarifications' => ['sometimes', 'array'],
        ]);

        if (! empty($validated['clarifications'])) {
            return response()->json([
                'message' => 'Mohon lengkapi klarifikasi sebelum menyimpan draft.',
                'clarifications' => $validated['clarifications'],
            ], 422);
        }

        $userId = Auth::id();

        // Resolve money location ID berdasarkan tipe transaksi:
        // - income/expense: gunakan 'money_location' sebagai sumber
        // - transfer: gunakan 'source_money_location' sebagai sumber
        $sourceLocationName = $validated['type'] === 'transfer'
            ? ($validated['source_money_location'] ?? null)
            : ($validated['money_location'] ?? null);

        $data = [
            'user_id' => $userId,
            'type' => $validated['type'],
            'amount' => (int) $validated['amount'],
            'transaction_date' => $validated['date'],
            'description' => $validated['description'],
            'money_location_id' => null,
            'category_id' => null,
            'destination_money_location_id' => null,
        ];

        // Resolve sumber money location by name (case-insensitive, exact match)
        if (! empty($sourceLocationName)) {
            $name = strtolower(trim($sourceLocationName));

            // Cek apakah nama ambigu (lebih dari satu lokasi dengan nama sama)
            $matchingCount = MoneyLocation::forUser($userId)
                ->whereRaw('LOWER(name) = ?', [$name])
                ->count();

            if ($matchingCount > 1) {
                return response()->json([
                    'message' => 'Nama lokasi uang ambigu. Silakan pilih lokasi yang lebih spesifik.',
                    'clarifications' => [
                        "Ditemukan {$matchingCount} lokasi uang dengan nama '{$sourceLocationName}'.",
                    ],
                ], 422);
            }

            $ml = MoneyLocation::forUser($userId)
                ->whereRaw('LOWER(name) = ?', [$name])
                ->first();

            if (! $ml) {
                return response()->json([
                    'message' => "Lokasi uang '{$sourceLocationName}' tidak ditemukan.",
                    'clarifications' => [
                        "Silakan sebutkan nama lokasi uang yang valid atau tambahkan terlebih dahulu.",
                    ],
                ], 422);
            }

            $data['money_location_id'] = $ml->id;
        }

        // Validasi money_location_id wajib untuk income/expense/transfer (sumber)
        if (! $data['money_location_id']) {
            $label = $validated['type'] === 'transfer' ? 'sumber' : 'lokasi uang';
            return response()->json([
                'message' => "Lokasi uang {$label} wajib diisi untuk {$validated['type']}.",
                'clarifications' => [
                    'Silakan sebutkan nama lokasi uang yang valid.',
                ],
            ], 422);
        }

        // Resolve destinasi untuk transfer
        if ($validated['type'] === 'transfer') {
            $destNameRaw = $validated['destination_money_location'] ?? null;
            if (! empty($destNameRaw)) {
                $destName = strtolower(trim($destNameRaw));

                $destMatchingCount = MoneyLocation::forUser($userId)
                    ->whereRaw('LOWER(name) = ?', [$destName])
                    ->count();

                if ($destMatchingCount > 1) {
                    return response()->json([
                        'message' => 'Nama lokasi tujuan ambigu. Silakan pilih lokasi yang lebih spesifik.',
                        'clarifications' => [
                            "Ditemukan {$destMatchingCount} lokasi uang dengan nama '{$destNameRaw}'.",
                        ],
                    ], 422);
                }

                $dest = MoneyLocation::forUser($userId)
                    ->whereRaw('LOWER(name) = ?', [$destName])
                    ->first();

                if (! $dest) {
                    return response()->json([
                        'message' => "Lokasi tujuan '{$destNameRaw}' tidak ditemukan.",
                        'clarifications' => [
                            "Silakan sebutkan nama lokasi tujuan yang valid.",
                        ],
                    ], 422);
                }

                $data['destination_money_location_id'] = $dest->id;
            }

            if (! $data['destination_money_location_id']) {
                return response()->json([
                    'message' => 'Lokasi tujuan wajib diisi untuk transfer.',
                    'clarifications' => [
                        'Silakan sebutkan lokasi uang tujuan transfer.',
                    ],
                ], 422);
            }

            // Validasi sumber dan tujuan tidak sama
            if ($data['money_location_id'] === $data['destination_money_location_id']) {
                return response()->json([
                    'message' => 'Sumber dan tujuan transfer harus berbeda.',
                    'clarifications' => [
                        'Silakan pilih lokasi sumber dan tujuan yang berbeda.',
                    ],
                ], 422);
            }
        }

        // Resolve kategori untuk income/expense
        $categoryName = $validated['category'] ?? null;
        if ($validated['type'] !== 'transfer' && ! empty($categoryName)) {
            $catName = strtolower(trim($categoryName));

            $cat = Category::forUser($userId)
                ->whereRaw('LOWER(name) = ?', [$catName])
                ->where('type', $validated['type'])
                ->first();

            if ($cat) {
                $data['category_id'] = $cat->id;
            } else {
                return response()->json([
                    'message' => "Kategori '{$categoryName}' tidak ditemukan untuk jenis transaksi ini.",
                    'clarifications' => [
                        'Silakan sebutkan kategori yang valid atau biarkan kosong.',
                    ],
                ], 422);
            }
        }

        try {
            $transaction = $this->createTransaction->execute($data);

            return response()->json([
                'message' => 'Draft transaksi berhasil disimpan.',
                'transaction' => $transaction,
            ], 201);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Gagal menyimpan draft transaksi.',
                'clarifications' => array_values($e->errors()),
            ], 422);
        } catch (\Throwable $e) {
            Log::error('AI save draft failed: ' . $e->getMessage());

            return response()->json([
                'message' => 'Gagal menyimpan draft transaksi. Silakan coba lagi.',
            ], 400);
        }
    }

    /**
     * Ekstrak data struk belanja dari foto (OCR/vision).
     */
    public function receiptExtract(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'image' => ['required', 'image', 'max:10240'], // maks 10 MB
        ]);

        $path = $request->file('image')->store('receipts', 'private');

        $result = $this->receiptService->extract($path);

        return response()->json([
            'is_receipt' => $result['isReceipt'],
            'store' => $result['store'],
            'date' => $result['date'],
            'total' => $result['total'],
            'items' => $result['items'],
            'category' => $result['category'],
            'content' => $result['content'] ?? null,
        ]);
    }

    /**
     * Cek ketersediaan layanan AI.
     */
    public function status(): JsonResponse
    {
        return response()->json([
            'enabled' => config('ai.enabled', false),
            'provider' => config('ai.provider', 'openai-compatible'),
            'model' => config('ai.model', 'TinyLlama/TinyLlama-1.1B-Chat-v1.0'),
        ]);
    }
}

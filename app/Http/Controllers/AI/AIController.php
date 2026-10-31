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
        $request->validate([
            'message' => ['required', 'string', 'max:2000'],
        ]);

        $messages = [
            [
                'role' => 'user',
                'content' => $request->string('message'),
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
        $request->validate([
            'message' => ['required', 'string', 'max:2000'],
        ]);

        $result = $this->aiService->extractTransactionDraft(
            $request->string('message'),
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
        $request->validate([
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

        if (! empty($request->validated()['clarifications'])) {
            return response()->json([
                'message' => 'Mohon lengkapi klarifikasi sebelum menyimpan draft.',
                'clarifications' => $request->validated()['clarifications'],
            ], 422);
        }

        $validated = $request->validated();
        $userId = Auth::id();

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

        // Resolve money location by name (case-insensitive, exact match)
        if (! empty($validated['money_location'])) {
            $name = strtolower(trim($validated['money_location']));

            // Cek apakah nama ambigu (lebih dari satu lokasi dengan nama sama)
            $matchingCount = MoneyLocation::forUser($userId)
                ->whereRaw('LOWER(name) = ?', [$name])
                ->count();

            if ($matchingCount > 1) {
                return response()->json([
                    'message' => 'Nama lokasi uang ambigu. Silakan pilih lokasi yang lebih spesifik.',
                    'clarifications' => [
                        "Ditemukan {$matchingCount} lokasi uang dengan nama '{$validated['money_location']}'.",
                    ],
                ], 422);
            }

            $ml = MoneyLocation::forUser($userId)
                ->whereRaw('LOWER(name) = ?', [$name])
                ->first();

            if (! $ml) {
                return response()->json([
                    'message' => "Lokasi uang '{$validated['money_location']}' tidak ditemukan.",
                    'clarifications' => [
                        "Silakan sebutkan nama lokasi uang yang valid atau tambahkan terlebih dahulu.",
                    ],
                ], 422);
            }

            $data['money_location_id'] = $ml->id;
        }

        // Validasi money_location_id wajib untuk income/expense
        if (in_array($validated['type'], ['income', 'expense']) && ! $data['money_location_id']) {
            return response()->json([
                'message' => 'Lokasi uang wajib diisi untuk pemasukan atau pengeluaran.',
                'clarifications' => [
                    'Silakan sebutkan lokasi uang tempat uang masuk atau keluar.',
                ],
            ], 422);
        }

        // Resolve destination for transfer
        if ($validated['type'] === 'transfer') {
            if (! empty($validated['destination_money_location'])) {
                $destName = strtolower(trim($validated['destination_money_location']));

                $destMatchingCount = MoneyLocation::forUser($userId)
                    ->whereRaw('LOWER(name) = ?', [$destName])
                    ->count();

                if ($destMatchingCount > 1) {
                    return response()->json([
                        'message' => 'Nama lokasi tujuan ambigu. Silakan pilih lokasi yang lebih spesifik.',
                        'clarifications' => [
                            "Ditemukan {$destMatchingCount} lokasi uang dengan nama '{$validated['destination_money_location']}'.",
                        ],
                    ], 422);
                }

                $dest = MoneyLocation::forUser($userId)
                    ->whereRaw('LOWER(name) = ?', [$destName])
                    ->first();

                if (! $dest) {
                    return response()->json([
                        'message' => "Lokasi tujuan '{$validated['destination_money_location']}' tidak ditemukan.",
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
        }

        // Resolve category by name
        if (! empty($validated['category'])) {
            $catName = strtolower(trim($validated['category']));

            $cat = Category::forUser($userId)
                ->whereRaw('LOWER(name) = ?', [$catName])
                ->where('type', $validated['type'])
                ->first();

            if ($cat) {
                $data['category_id'] = $cat->id;
            } elseif ($validated['type'] !== 'transfer') {
                // Kategori opsional untuk income/expense, tapi jika disebutkan harus valid
                return response()->json([
                    'message' => "Kategori '{$validated['category']}' tidak ditemukan untuk jenis transaksi ini.",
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
        $request->validate([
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

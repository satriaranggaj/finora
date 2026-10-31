<?php

namespace App\Http\Controllers\AI;

use App\Actions\Transactions\CreateTransaction;
use App\Http\Controllers\Controller;
use App\Services\AI\AIService;
use App\Services\AI\ReceiptExtractionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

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

        // Resolve money location by name (case-insensitive)
        if (! empty($validated['money_location'])) {
            $ml = \App\Models\MoneyLocation::where('user_id', $userId)
                ->whereRaw('LOWER(name) = ?', [strtolower($validated['money_location'])])
                ->first();
            if ($ml) {
                $data['money_location_id'] = $ml->id;
            }
        }

        // Resolve destination for transfer
        if ($validated['type'] === 'transfer' && ! empty($validated['destination_money_location'])) {
            $dest = \App\Models\MoneyLocation::where('user_id', $userId)
                ->whereRaw('LOWER(name) = ?', [strtolower($validated['destination_money_location'])])
                ->first();
            if ($dest) {
                $data['destination_money_location_id'] = $dest->id;
            }
        }

        // Resolve category by name
        if (! empty($validated['category'])) {
            $cat = \App\Models\Category::where('user_id', $userId)
                ->whereRaw('LOWER(name) = ?', [strtolower($validated['category'])])
                ->first();
            if ($cat) {
                $data['category_id'] = $cat->id;
            }
        }

        try {
            $transaction = $this->createTransaction->execute($data);

            return response()->json([
                'message' => 'Draft transaksi berhasil disimpan.',
                'transaction' => $transaction,
            ], 201);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Gagal menyimpan draft: ' . $e->getMessage(),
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

        $path = $request->file('image')->store('receipts', 'public');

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

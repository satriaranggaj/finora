<?php

namespace App\Http\Controllers;

use App\Models\MoneyLocation;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Cache;

class MoneyLocationController extends Controller
{
    public function __construct()
    {
        // Auth middleware already applied at route group level
    }

    public function index(): JsonResponse
    {
        $locations = MoneyLocation::forUser(auth()->id())->orderBy('name')->get();
        return response()->json($locations);
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['nullable', 'string', 'max:50'],
            'initial_balance' => ['required', 'integer', 'min:0'],
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $location = MoneyLocation::create(array_merge($validator->validated(), [
            'user_id' => auth()->id(),
        ]));

        Cache::forget("finora.dashboard_summary." . auth()->id());

        return response()->json(['message' => 'Lokasi uang ditambahkan.', 'location' => $location], 201);
    }

    public function destroy(MoneyLocation $moneyLocation): JsonResponse
    {
        if ($moneyLocation->user_id !== auth()->id()) {
            return response()->json(['message' => 'Tidak diizinkan.'], 403);
        }

        // Cek apakah ada transaksi yang terkait
        $hasTransactions = \App\Models\Transaction::where('money_location_id', $moneyLocation->id)
            ->orWhere('destination_money_location_id', $moneyLocation->id)
            ->exists();

        if ($hasTransactions) {
            return response()->json([
                'message' => 'Tidak dapat menghapus lokasi uang yang memiliki transaksi terkait.',
            ], 422);
        }

        $moneyLocation->delete();

        Cache::forget("finora.dashboard_summary." . auth()->id());

        return response()->json(['message' => 'Lokasi uang berhasil dihapus.']);
    }
}

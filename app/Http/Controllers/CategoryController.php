<?php

namespace App\Http\Controllers;

use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Cache;

class CategoryController extends Controller
{
    public function __construct()
    {
        // Auth middleware already applied at route group level
    }

    public function index(): JsonResponse
    {
        $categories = Category::forUser(auth()->id())->orderBy('type')->orderBy('name')->get();
        return response()->json($categories);
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'in:income,expense'],
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $category = Category::create(array_merge($validator->validated(), [
            'user_id' => auth()->id(),
        ]));

        Cache::forget("finora.dashboard_summary." . auth()->id());

        return response()->json(['message' => 'Kategori ditambahkan.', 'category' => $category], 201);
    }

    public function destroy(Category $category): JsonResponse
    {
        if ($category->user_id !== auth()->id()) {
            return response()->json(['message' => 'Tidak diizinkan.'], 403);
        }

        // Cek apakah ada transaksi yang terkait
        $hasTransactions = \App\Models\Transaction::where('category_id', $category->id)->exists();

        if ($hasTransactions) {
            return response()->json([
                'message' => 'Tidak dapat menghapus kategori yang memiliki transaksi terkait.',
            ], 422);
        }

        $category->delete();

        Cache::forget("finora.dashboard_summary." . auth()->id());

        return response()->json(['message' => 'Kategori berhasil dihapus.']);
    }
}

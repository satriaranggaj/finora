<?php

use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
    Route::inertia('transactions', 'Transactions/Index')->name('transactions');
    Route::inertia('money-locations', 'MoneyLocations/Index')->name('money-locations');
    Route::inertia('categories', 'Categories/Index')->name('categories');

    Route::prefix('ai')->name('ai.')->group(function () {
        Route::post('chat', [\App\Http\Controllers\AI\AIController::class, 'chat'])->name('chat');
        Route::post('transaction-draft', [\App\Http\Controllers\AI\AIController::class, 'transactionDraft'])->name('transaction-draft');
        Route::post('receipt-extract', [\App\Http\Controllers\AI\AIController::class, 'receiptExtract'])->name('receipt-extract');
        Route::get('status', [\App\Http\Controllers\AI\AIController::class, 'status'])->name('status');
        Route::post('transaction-draft/save', [\App\Http\Controllers\AI\AIController::class, 'saveDraft'])->name('transaction-draft.save');
    });

    Route::prefix('api')->name('api.')->group(function () {
        Route::get('transactions', [\App\Http\Controllers\Transactions\TransactionController::class, 'index'])->name('transactions.index');
        Route::post('transactions', [\App\Http\Controllers\Transactions\TransactionController::class, 'store'])->name('transactions.store');
        Route::patch('transactions/{transaction}', [\App\Http\Controllers\Transactions\TransactionController::class, 'update'])->name('transactions.update');
        Route::delete('transactions/{transaction}', [\App\Http\Controllers\Transactions\TransactionController::class, 'destroy'])->name('transactions.destroy');

        Route::get('money-locations', [\App\Http\Controllers\MoneyLocationController::class, 'index'])->name('money-locations.index');
        Route::post('money-locations', [\App\Http\Controllers\MoneyLocationController::class, 'store'])->name('money-locations.store');
        Route::delete('money-locations/{moneyLocation}', [\App\Http\Controllers\MoneyLocationController::class, 'destroy'])->name('money-locations.destroy');

        Route::get('categories', [\App\Http\Controllers\CategoryController::class, 'index'])->name('categories.index');
        Route::post('categories', [\App\Http\Controllers\CategoryController::class, 'store'])->name('categories.store');
        Route::delete('categories/{category}', [\App\Http\Controllers\CategoryController::class, 'destroy'])->name('categories.destroy');
    });
});

require __DIR__.'/settings.php';

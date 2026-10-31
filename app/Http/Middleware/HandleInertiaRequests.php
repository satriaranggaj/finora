<?php

namespace App\Http\Middleware;

use App\Models\MoneyLocation;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @return ?string
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'dashboard' => $this->dashboardSummary($request),
        ];
    }

    /**
     * Ringkasan keuangan untuk dashboard (read-only, graceful jika tabel belum ada).
     * Hasil di-cache 5 menit untuk mengurangi query berulang.
     *
     * @return array<string, mixed>
     */
    protected function dashboardSummary(Request $request): array
    {
        $user = $request->user();

        if (! $user) {
            return $this->emptyDashboard();
        }

        $cacheKey = "finora.dashboard_summary.{$user->id}";

        return \Illuminate\Support\Facades\Cache::remember($cacheKey, 300, function () use ($user) {
            try {
                $moneyLocations = MoneyLocation::forUser($user->id)
                    ->orderBy('name')
                    ->get();

                $totalMoney = (int) $moneyLocations->sum(fn ($l) => (int) $l->currentBalance());

                $startOfMonth = now()->timezone('Asia/Jakarta')->startOfMonth()->format('Y-m-d');
                $endOfMonth = now()->timezone('Asia/Jakarta')->endOfMonth()->format('Y-m-d');

                $monthlyIncome = (int) Transaction::where('user_id', $user->id)
                    ->where('type', 'income')
                    ->whereBetween('transaction_date', [$startOfMonth, $endOfMonth])
                    ->sum('amount');

                $monthlyExpense = (int) Transaction::where('user_id', $user->id)
                    ->where('type', 'expense')
                    ->whereBetween('transaction_date', [$startOfMonth, $endOfMonth])
                    ->sum('amount');

                $recentTransactions = Transaction::where('user_id', $user->id)
                    ->orderBy('transaction_date', 'desc')
                    ->limit(5)
                    ->get(['type', 'amount', 'transaction_date', 'description']);

                $moneyLocationsData = $moneyLocations->map(function ($l) {
                    return [
                        'id' => $l->id,
                        'name' => $l->name,
                        'type' => $l->type,
                        'initial_balance' => (int) $l->initial_balance,
                        'current_balance' => (int) $l->currentBalance(),
                    ];
                });

                return [
                    'total_money' => $totalMoney,
                    'monthly_income' => $monthlyIncome,
                    'monthly_expense' => $monthlyExpense,
                    'difference' => $monthlyIncome - $monthlyExpense,
                    'money_locations' => $moneyLocationsData,
                    'recent_transactions' => $recentTransactions,
                ];
            } catch (\Throwable $e) {
                return $this->emptyDashboard();
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    protected function emptyDashboard(): array
    {
        return [
            'total_money' => 0,
            'monthly_income' => 0,
            'monthly_expense' => 0,
            'difference' => 0,
            'money_locations' => [],
            'recent_transactions' => [],
        ];
    }
}

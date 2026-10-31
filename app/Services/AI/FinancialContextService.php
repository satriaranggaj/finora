<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FinancialContextService
{
    /**
     * Bangun konteks keuangan read-only untuk disertakan dalam prompt AI.
     * Hanya mencakup data yang diperlukan dan milik workspace pengguna aktif.
     *
     * @return string
     */
    public function buildContext(?int $userId = null): string
    {
        $userId = $userId ?? auth()->id();

        if (! $userId) {
            return 'Data pengguna tidak tersedia.';
        }

        $parts = [];

        $parts[] = $this->moneyLocationSummary($userId);
        $parts[] = $this->categorySummary($userId);
        $parts[] = $this->recentTransactions($userId);

        return implode("\n\n", array_filter($parts));
    }

    /**
     * Ringkasan money location (nama dan saldo) — read-only.
     *
     * @return string
     */
    protected function moneyLocationSummary(int $userId): string
    {
        try {
            $rows = DB::table('money_locations')
                ->where('user_id', $userId)
                ->select('name', 'type', 'initial_balance')
                ->get();

            if ($rows->isEmpty()) {
                return 'Money Location: belum ada.';
            }

            $lines = ['Money Location yang tersedia:'];
            foreach ($rows as $row) {
                $lines[] = sprintf(
                    '- %s (%s): saldo awal Rp%s',
                    $row->name,
                    $row->type ?? '-',
                    number_format((int) $row->initial_balance, 0, ',', '.')
                );
            }

            return implode("\n", $lines);
        } catch (\Throwable $e) {
            return 'Money Location: data tidak tersedia saat ini.';
        }
    }

    /**
     * Daftar kategori pemasukan dan pengeluaran — read-only.
     *
     * @return string
     */
    protected function categorySummary(int $userId): string
    {
        try {
            $rows = DB::table('categories')
                ->where('user_id', $userId)
                ->select('name', 'type')
                ->get();

            if ($rows->isEmpty()) {
                return 'Kategori: belum ada.';
            }

            $lines = ['Kategori yang tersedia:'];
            foreach ($rows as $row) {
                $lines[] = sprintf('- %s (%s)', $row->name, $row->type);
            }

            return implode("\n", $lines);
        } catch (\Throwable $e) {
            return 'Kategori: data tidak tersedia saat ini.';
        }
    }

    /**
     * Transaksi terbaru (maksimal 10) — read-only, SELECT saja.
     *
     * @return string
     */
    protected function recentTransactions(int $userId): string
    {
        try {
            $rows = DB::table('transactions')
                ->where('user_id', $userId)
                ->orderBy('transaction_date', 'desc')
                ->limit(10)
                ->get(['type', 'amount', 'transaction_date', 'description']);

            if ($rows->isEmpty()) {
                return 'Transaksi terbaru: belum ada.';
            }

            $lines = ['Transaksi terbaru:'];
            foreach ($rows as $row) {
                $label = match ($row->type) {
                    'income' => '+',
                    'expense' => '-',
                    default => '↔',
                };
                $lines[] = sprintf(
                    '%s %s Rp%s — %s',
                    $label,
                    $row->transaction_date,
                    number_format((int) $row->amount, 0, ',', '.'),
                    $row->description
                );
            }

            return implode("\n", $lines);
        } catch (\Throwable $e) {
            return 'Transaksi terbaru: data tidak tersedia saat ini.';
        }
    }

    /**
     * Ambil daftar nama money location untuk validasi klaster AI (read-only).
     *
     * @return array<int, string>
     */
    public function moneyLocationNames(int $userId): array
    {
        try {
            return DB::table('money_locations')
                ->where('user_id', $userId)
                ->pluck('name')
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Ambil daftar nama kategori untuk validasi klaster AI (read-only).
     *
     * @return array<int, string>
     */
    public function categoryNames(int $userId): array
    {
        try {
            return DB::table('categories')
                ->where('user_id', $userId)
                ->pluck('name')
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }
}

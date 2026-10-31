<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\MoneyLocation;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $user = User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        // Money locations default (Indonesia)
        foreach (['Dompet', 'Rekening Gaji', 'BCA', 'BRI', 'Mandiri', 'GoPay', 'OVO', 'DANA', 'Tabungan'] as $name) {
            MoneyLocation::factory()->create([
                'user_id' => $user->id,
                'name' => $name,
                'type' => in_array($name, ['BCA', 'BRI', 'Mandiri', 'Tabungan']) ? 'bank' :
                    (in_array($name, ['GoPay', 'OVO', 'DANA', 'LinkAja']) ? 'e-wallet' : 'cash'),
                'initial_balance' => match ($name) {
                    'Dompet' => 200000,
                    'Rekening Gaji' => 5000000,
                    'BCA', 'BRI', 'Mandiri', 'Tabungan' => 1000000,
                    default => 500000,
                },
            ]);
        }

        // Categories default (Indonesia)
        $expenseCategories = ['Makanan', 'Transportasi', 'Hiburan', 'Tagihan', 'Kesehatan', 'Pendidikan', 'Belanja'];
        $incomeCategories = ['Gaji', 'Sampingan', 'Hadiah'];

        foreach ($expenseCategories as $name) {
            Category::factory()->create([
                'user_id' => $user->id,
                'name' => $name,
                'type' => 'expense',
            ]);
        }

        foreach ($incomeCategories as $name) {
            Category::factory()->create([
                'user_id' => $user->id,
                'name' => $name,
                'type' => 'income',
            ]);
        }
    }
}

<?php

namespace Tests\Feature\Transactions;

use App\Models\Category;
use App\Models\MoneyLocation;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransactionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->otherUser = User::factory()->create();

        $this->mlSource = MoneyLocation::factory()->create([
            'user_id' => $this->user->id,
            'name' => 'Dompet',
            'initial_balance' => 1000000,
        ]);

        $this->mlDest = MoneyLocation::factory()->create([
            'user_id' => $this->user->id,
            'name' => 'BCA',
            'initial_balance' => 500000,
        ]);

        $this->otherUserMl = MoneyLocation::factory()->create([
            'user_id' => $this->otherUser->id,
            'name' => 'Dompet Lain',
            'initial_balance' => 200000,
        ]);

        $this->categoryIncome = Category::factory()->create([
            'user_id' => $this->user->id,
            'name' => 'Gaji',
            'type' => 'income',
        ]);

        $this->categoryExpense = Category::factory()->create([
            'user_id' => $this->user->id,
            'name' => 'Makanan',
            'type' => 'expense',
        ]);

        $this->actingAs($this->user);
    }

    /** @test */
    public function income_berhasil_dibuat_dan_menambah_saldo(): void
    {
        $response = $this->postJson('/api/transactions', [
            'type' => 'income',
            'amount' => 5000000,
            'transaction_date' => '2026-10-30',
            'money_location_id' => $this->mlSource->id,
            'category_id' => $this->categoryIncome->id,
            'description' => 'Gaji Oktober',
        ]);

        $response->assertStatus(201);
        $response->assertJsonStructure([
            'message',
            'transaction' => ['id', 'type', 'amount', 'money_location_id', 'category_id'],
        ]);

        $this->assertDatabaseHas('transactions', [
            'user_id' => $this->user->id,
            'type' => 'income',
            'amount' => 5000000,
            'money_location_id' => $this->mlSource->id,
        ]);

        // Saldo harus bertambah
        $this->assertEquals(
            1000000 + 5000000,
            $this->mlSource->fresh()->currentBalance()
        );
    }

    /** @test */
    public function income_tidak_dapat_menggunakan_lokasi_milik_pengguna_lain(): void
    {
        $response = $this->postJson('/api/transactions', [
            'type' => 'income',
            'amount' => 1000000,
            'transaction_date' => '2026-10-30',
            'money_location_id' => $this->otherUserMl->id,
            'category_id' => $this->categoryIncome->id,
            'description' => 'Transfer ilegal',
        ]);

        $response->assertStatus(422);
    }

    /** @test */
    public function income_nominal_nol_ditolak(): void
    {
        $response = $this->postJson('/api/transactions', [
            'type' => 'income',
            'amount' => 0,
            'transaction_date' => '2026-10-30',
            'money_location_id' => $this->mlSource->id,
            'category_id' => $this->categoryIncome->id,
        ]);

        $response->assertStatus(422);
    }

    /** @test */
    public function expense_berhasil_dibuat_dan_mengurangi_saldo(): void
    {
        $response = $this->postJson('/api/transactions', [
            'type' => 'expense',
            'amount' => 200000,
            'transaction_date' => '2026-10-30',
            'money_location_id' => $this->mlSource->id,
            'category_id' => $this->categoryExpense->id,
            'description' => 'Makan siang',
        ]);

        $response->assertStatus(201);

        $this->assertEquals(
            1000000 - 200000,
            $this->mlSource->fresh()->currentBalance()
        );
    }

    /** @test */
    public function expense_melebihi_saldo_ditolak_jika_saldo_negatif(): void
    {
        // Coba keluarkan lebih dari saldo
        $response = $this->postJson('/api/transactions', [
            'type' => 'expense',
            'amount' => 2000000,
            'transaction_date' => '2026-10-30',
            'money_location_id' => $this->mlSource->id,
            'category_id' => $this->categoryExpense->id,
            'description' => 'Belanja mahal',
        ]);

        // currentBalance = 1000000, expense 2000000 akan membuat saldo negatif
        // Per aturan aplikasi, saldo tidak boleh negatif secara default
        $response->assertStatus(422);
    }

    /** @test */
    public function transfer_berhasil_saldo_sumber_berkurang_dan_tujuan_bertambah(): void
    {
        $response = $this->postJson('/api/transactions', [
            'type' => 'transfer',
            'amount' => 300000,
            'transaction_date' => '2026-10-30',
            'money_location_id' => $this->mlSource->id,
            'destination_money_location_id' => $this->mlDest->id,
            'description' => 'Top-up BCA',
        ]);

        $response->assertStatus(201);

        // Sumber berkurang
        $this->assertEquals(
            1000000 - 300000,
            $this->mlSource->fresh()->currentBalance()
        );

        // Tujuan bertambah
        $this->assertEquals(
            500000 + 300000,
            $this->mlDest->fresh()->currentBalance()
        );

        // Total saldo keseluruhan tidak berubah
        $totalBefore = 1000000 + 500000; // 1.500.000
        $totalAfter = $this->mlSource->fresh()->currentBalance() + $this->mlDest->fresh()->currentBalance();
        $this->assertEquals($totalBefore, $totalAfter);
    }

    /** @test */
    public function transfer_tidak_dihitung_sebagai_income(): void
    {
        $this->postJson('/api/transactions', [
            'type' => 'transfer',
            'amount' => 300000,
            'transaction_date' => '2026-10-30',
            'money_location_id' => $this->mlSource->id,
            'destination_money_location_id' => $this->mlDest->id,
            'description' => 'Transfer',
        ]);

        $incomeCount = Transaction::where('user_id', $this->user->id)
            ->where('type', 'income')
            ->count();

        $this->assertEquals(0, $incomeCount);
    }

    /** @test */
    public function transfer_tidak_dihitung_sebagai_expense(): void
    {
        $this->postJson('/api/transactions', [
            'type' => 'transfer',
            'amount' => 300000,
            'transaction_date' => '2026-10-30',
            'money_location_id' => $this->mlSource->id,
            'destination_money_location_id' => $this->mlDest->id,
            'description' => 'Transfer',
        ]);

        $expenseCount = Transaction::where('user_id', $this->user->id)
            ->where('type', 'expense')
            ->count();

        $this->assertEquals(0, $expenseCount);
    }

    /** @test */
    public function transfer_dengan_sumber_dan_tujuan_sama_ditolak(): void
    {
        $response = $this->postJson('/api/transactions', [
            'type' => 'transfer',
            'amount' => 100000,
            'transaction_date' => '2026-10-30',
            'money_location_id' => $this->mlSource->id,
            'destination_money_location_id' => $this->mlSource->id,
            'description' => 'Transfer sendiri',
        ]);

        $response->assertStatus(422);
    }

    /** @test */
    public function transfer_dengan_saldo_tidak_mencukupi_ditolak(): void
    {
        $response = $this->postJson('/api/transactions', [
            'type' => 'transfer',
            'amount' => 2000000, // Lebih dari saldo 1.000.000
            'transaction_date' => '2026-10-30',
            'money_location_id' => $this->mlSource->id,
            'destination_money_location_id' => $this->mlDest->id,
            'description' => 'Transfer melampaui saldo',
        ]);

        $response->assertStatus(422);
    }

    /** @test */
    public function transfer_lintas_pengguna_ditolak(): void
    {
        $response = $this->postJson('/api/transactions', [
            'type' => 'transfer',
            'amount' => 100000,
            'transaction_date' => '2026-10-30',
            'money_location_id' => $this->mlSource->id,
            'destination_money_location_id' => $this->otherUserMl->id,
            'description' => 'Transfer ke orang lain',
        ]);

        $response->assertStatus(422);
    }

    /** @test */
    public function update_transfer_menghasilkan_saldo_yang_konsisten(): void
    {
        // Buat transfer dulu
        $transaction = Transaction::factory()->create([
            'user_id' => $this->user->id,
            'type' => 'transfer',
            'amount' => 100000,
            'money_location_id' => $this->mlSource->id,
            'destination_money_location_id' => $this->mlDest->id,
        ]);

        $balanceSourceBefore = $this->mlSource->fresh()->currentBalance();
        $balanceDestBefore = $this->mlDest->fresh()->currentBalance();

        // Update jumlah transfer
        $response = $this->patchJson('/api/transactions/' . $transaction->id, [
            'type' => 'transfer',
            'amount' => 50000, // Kurangi dari 100.000 menjadi 50.000
            'transaction_date' => '2026-10-30',
            'money_location_id' => $this->mlSource->id,
            'destination_money_location_id' => $this->mlDest->id,
            'description' => 'Update transfer',
        ]);

        $response->assertStatus(200);

        // Sumber harus kembali ke saldo sebelum transfer + selisih
        $this->assertEquals(
            $balanceSourceBefore + 50000, // Dikembalikan 50.000
            $this->mlSource->fresh()->currentBalance()
        );

        $this->assertEquals(
            $balanceDestBefore - 50000, // Kurang 50.000
            $this->mlDest->fresh()->currentBalance()
        );
    }

    /** @test */
    public function hapus_transfer_mengembalikan_saldo(): void
    {
        $transaction = Transaction::factory()->create([
            'user_id' => $this->user->id,
            'type' => 'transfer',
            'amount' => 100000,
            'money_location_id' => $this->mlSource->id,
            'destination_money_location_id' => $this->mlDest->id,
        ]);

        $balanceSourceBefore = $this->mlSource->fresh()->currentBalance();
        $balanceDestBefore = $this->mlDest->fresh()->currentBalance();

        $response = $this->deleteJson('/api/transactions/' . $transaction->id);
        $response->assertStatus(200);

        // Saldo harus kembali seperti sebelum transfer dibuat
        $this->assertEquals(
            $balanceSourceBefore + 100000,
            $this->mlSource->fresh()->currentBalance()
        );

        $this->assertEquals(
            $balanceDestBefore - 100000,
            $this->mlDest->fresh()->currentBalance()
        );
    }

    /** @test */
    public function pengguna_tidak_dapat_mengakses_transaksi_pengguna_lain(): void
    {
        $otherTransaction = Transaction::factory()->create([
            'user_id' => $this->otherUser->id,
            'type' => 'expense',
            'amount' => 50000,
            'money_location_id' => $this->otherUserMl->id,
        ]);

        $response = $this->getJson('/api/transactions/' . $otherTransaction->id);
        // Route tidak ada untuk GET single, tapi coba update/delete
        $response = $this->patchJson('/api/transactions/' . $otherTransaction->id, [
            'amount' => 999999,
        ]);

        $response->assertStatus(403);
    }

    /** @test */
    public function daftar_transaksi_hanya_milik_pengguna_yang_login(): void
    {
        Transaction::factory()->create([
            'user_id' => $this->otherUser->id,
            'type' => 'expense',
            'amount' => 50000,
            'money_location_id' => $this->otherUserMl->id,
        ]);

        Transaction::factory()->create([
            'user_id' => $this->user->id,
            'type' => 'income',
            'amount' => 100000,
            'money_location_id' => $this->mlSource->id,
        ]);

        $response = $this->getJson('/api/transactions');
        $response->assertStatus(200);

        $data = $response->json('data') ?? $response->json();
        $transactions = $data['data'] ?? $data;

        foreach ($transactions as $t) {
            $this->assertEquals($this->user->id, $t['user_id']);
        }
    }
}

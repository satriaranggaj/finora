<?php

namespace Tests\Feature\Transactions;

use App\Models\MoneyLocation;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MoneyLocationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->otherUser = User::factory()->create();

        $this->actingAs($this->user);
    }

    /** @test */
    public function test_money_location_berhasil_ditambahkan(): void
    {
        $response = $this->postJson('/api/money-locations', [
            'name' => 'Dompet Baru',
            'type' => 'cash',
            'initial_balance' => 500000,
        ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('money_locations', [
            'user_id' => $this->user->id,
            'name' => 'Dompet Baru',
            'type' => 'cash',
            'initial_balance' => 500000,
        ]);
    }

    /** @test */
    public function test_daftar_money_location_hanya_milik_pengguna_yang_login(): void
    {
        MoneyLocation::factory()->create([
            'user_id' => $this->user->id,
            'name' => 'Dompet Saya',
        ]);

        MoneyLocation::factory()->create([
            'user_id' => $this->otherUser->id,
            'name' => 'Dompet Orang Lain',
        ]);

        $response = $this->getJson('/api/money-locations');
        $response->assertStatus(200);

        $data = $response->json();
        foreach ($data as $ml) {
            $this->assertEquals($this->user->id, $ml['user_id']);
        }
    }

    /** @test */
    public function test_money_location_dengan_transaksi_tidak_dapat_dihapus(): void
    {
        $ml = MoneyLocation::factory()->create([
            'user_id' => $this->user->id,
            'name' => 'Dompet Dengan Transaksi',
        ]);

        Transaction::factory()->create([
            'user_id' => $this->user->id,
            'money_location_id' => $ml->id,
            'type' => 'expense',
            'amount' => 50000,
        ]);

        $response = $this->deleteJson('/api/money-locations/' . $ml->id);
        $response->assertStatus(422);
        $response->assertJson([
            'message' => 'Tidak dapat menghapus lokasi uang yang memiliki transaksi terkait.',
        ]);

        // Histori transaksi harus tetap ada
        $this->assertDatabaseHas('transactions', [
            'money_location_id' => $ml->id,
        ]);

        $this->assertDatabaseHas('money_locations', [
            'id' => $ml->id,
        ]);
    }

    /** @test */
    public function test_money_location_tanpa_transaksi_dapat_dihapus(): void
    {
        $ml = MoneyLocation::factory()->create([
            'user_id' => $this->user->id,
            'name' => 'Dompet Kosong',
        ]);

        $response = $this->deleteJson('/api/money-locations/' . $ml->id);
        $response->assertStatus(200);

        $this->assertDatabaseMissing('money_locations', [
            'id' => $ml->id,
        ]);
    }

    /** @test */
    public function test_pengguna_tidak_dapat_menghapus_money_location_pengguna_lain(): void
    {
        $ml = MoneyLocation::factory()->create([
            'user_id' => $this->otherUser->id,
            'name' => 'Dompet Orang Lain',
        ]);

        $response = $this->deleteJson('/api/money-locations/' . $ml->id);
        $response->assertStatus(403);
    }
}

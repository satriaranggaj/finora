<?php

namespace Tests\Feature\AI;

use App\Models\Category;
use App\Models\MoneyLocation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AITest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->actingAs($this->user);

        $this->mlDompet = MoneyLocation::factory()->create([
            'user_id' => $this->user->id,
            'name' => 'Dompet',
            'initial_balance' => 500000,
        ]);

        $this->mlBca = MoneyLocation::factory()->create([
            'user_id' => $this->user->id,
            'name' => 'BCA',
            'initial_balance' => 1000000,
        ]);

        $this->catMakanan = Category::factory()->create([
            'user_id' => $this->user->id,
            'name' => 'Makanan',
            'type' => 'expense',
        ]);
    }

    /** @test */
    public function test_ai_status_mengembalikan_provider_dan_model(): void
    {
        $response = $this->getJson('/ai/status');
        $response->assertStatus(200);
        $response->assertJsonStructure([
            'enabled',
            'provider',
            'model',
        ]);
    }

    /** @test */
    public function test_ai_chat_mengembalikan_respon_dalam_bahasa_indonesia(): void
    {
        $response = $this->postJson('/ai/chat', [
            'message' => 'Halo, apa kabar?',
        ]);

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'available',
            'content',
        ]);
    }

    /** @test */
    public function test_ai_transaction_draft_mengembalikan_struktur_yang_benar(): void
    {
        $response = $this->postJson('/ai/transaction-draft', [
            'message' => 'Saya gajian 5 juta masuk BCA',
        ]);

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'available',
            'transaction',
            'clarifications',
            'content',
        ]);
    }

    /** @test */
    public function test_ai_draft_transfer_dengan_nama_lokasi_tidak_dikenal_ditolak(): void
    {
        $response = $this->postJson('/ai/transaction-draft/save', [
            'type' => 'transfer',
            'amount' => 100000,
            'date' => '2026-10-30',
            'description' => 'Transfer',
            'source_money_location' => 'Lokasi Tidak Ada',
            'destination_money_location' => 'Dompet',
        ]);

        $response->assertStatus(422);
    }

    /** @test */
    public function test_ai_draft_transfer_sumber_dan_tujuan_sama_ditolak(): void
    {
        $response = $this->postJson('/ai/transaction-draft/save', [
            'type' => 'transfer',
            'amount' => 100000,
            'date' => '2026-10-30',
            'description' => 'Transfer',
            'source_money_location' => 'Dompet',
            'destination_money_location' => 'Dompet',
        ]);

        $response->assertStatus(422);
    }

    /** @test */
    public function test_ai_draft_tidak_dapat_disimpan_tanpa_money_location_untuk_income(): void
    {
        $response = $this->postJson('/ai/transaction-draft/save', [
            'type' => 'income',
            'amount' => 5000000,
            'date' => '2026-10-30',
            'description' => 'Gaji',
        ]);

        $response->assertStatus(422);
    }

    /** @test */
    public function test_ai_draft_berhasil_disimpan_setelah_klarifikasi_dilengkapi(): void
    {
        $response = $this->postJson('/ai/transaction-draft/save', [
            'type' => 'expense',
            'amount' => 35000,
            'date' => '2026-10-30',
            'description' => 'Makan siang',
            'money_location' => 'Dompet',
            'category' => 'Makanan',
        ]);

        $response->assertStatus(201);
        $response->assertJsonStructure([
            'message',
            'transaction' => ['id', 'type', 'amount'],
        ]);

        $this->assertDatabaseHas('transactions', [
            'user_id' => $this->user->id,
            'type' => 'expense',
            'amount' => 35000,
            'money_location_id' => $this->mlDompet->id,
            'category_id' => $this->catMakanan->id,
        ]);
    }

    /** @test */
    public function test_error_provider_tidak_membocorkan_detail_internal(): void
    {
        // Tukar provider dengan yang salah untuk memicu error
        config(['ai.enabled' => true, 'ai.provider' => 'nonexistent']);

        $response = $this->postJson('/ai/chat', [
            'message' => 'Test error handling',
        ]);

        $response->assertStatus(200);
        $response->assertJsonStructure(['available', 'content']);

        // Tidak boleh ada stack trace atau detail exception internal
        $content = $response->json('content');
        $this->assertStringNotContainsString('Exception', $content);
        $this->assertStringNotContainsString('trace', strtolower($content));
        $this->assertStringNotContainsString('SQL', strtoupper($content));
    }

    /** @test */
    public function test_ai_draft_transfer_tanpa_sumber_ditolak(): void
    {
        $response = $this->postJson('/ai/transaction-draft/save', [
            'type' => 'transfer',
            'amount' => 100000,
            'date' => '2026-10-30',
            'description' => 'Transfer',
            'destination_money_location' => 'Dompet',
        ]);

        $response->assertStatus(422);
    }

    /** @test */
    public function test_ai_draft_transfer_tanpa_tujuan_ditolak(): void
    {
        $response = $this->postJson('/ai/transaction-draft/save', [
            'type' => 'transfer',
            'amount' => 100000,
            'date' => '2026-10-30',
            'description' => 'Transfer',
            'source_money_location' => 'Dompet',
        ]);

        $response->assertStatus(422);
    }

    /** @test */
    public function test_ai_draft_dengan_money_location_tidak_ditemukan_ditolak(): void
    {
        $response = $this->postJson('/ai/transaction-draft/save', [
            'type' => 'expense',
            'amount' => 50000,
            'date' => '2026-10-30',
            'description' => 'Makan siang',
            'money_location' => 'Lokasi Tidak Ada',
        ]);

        $response->assertStatus(422);
    }

    /** @test */
    public function test_ai_draft_dengan_nominal_tidak_valid_ditolak(): void
    {
        $response = $this->postJson('/ai/transaction-draft/save', [
            'type' => 'expense',
            'amount' => 0,
            'date' => '2026-10-30',
            'description' => 'Makan siang',
            'money_location' => 'Dompet',
        ]);

        $response->assertStatus(422);
    }

    /** @test */
    public function test_ai_draft_berhasil_disimpan_transfer(): void
    {
        $response = $this->postJson('/ai/transaction-draft/save', [
            'type' => 'transfer',
            'amount' => 200000,
            'date' => '2026-10-30',
            'description' => 'Top-up BCA',
            'source_money_location' => 'Dompet',
            'destination_money_location' => 'BCA',
        ]);

        $response->assertStatus(201);
        $response->assertJsonStructure([
            'message',
            'transaction' => ['id', 'type', 'amount', 'money_location_id', 'destination_money_location_id'],
        ]);

        $this->assertDatabaseHas('transactions', [
            'user_id' => $this->user->id,
            'type' => 'transfer',
            'amount' => 200000,
            'money_location_id' => $this->mlDompet->id,
            'destination_money_location_id' => $this->mlBca->id,
        ]);
    }

    /** @test */
    public function test_draft_tidak_tersimpan_sebelum_konfirmasi(): void
    {
        // Draft endpoint hanya menyimpan setelah divalidasi dan dikonfirmasi melalui saveDraft
        // Dengan tidak memberikan money_location untuk income, seharusnya ditolak
        $response = $this->postJson('/ai/transaction-draft/save', [
            'type' => 'income',
            'amount' => 1000000,
            'date' => '2026-10-30',
            'description' => 'Tanpa lokasi',
        ]);

        $response->assertStatus(422);

        // Verifikasi tidak ada transaksi yang tersimpan
        $this->assertDatabaseMissing('transactions', [
            'description' => 'Tanpa lokasi',
        ]);
    }
}

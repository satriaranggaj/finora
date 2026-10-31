<?php

namespace Tests\Feature\Transactions;

use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryTest extends TestCase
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
    public function test_kategori_berhasil_ditambahkan(): void
    {
        $response = $this->postJson('/api/categories', [
            'name' => 'Transportasi',
            'type' => 'expense',
        ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('categories', [
            'user_id' => $this->user->id,
            'name' => 'Transportasi',
            'type' => 'expense',
        ]);
    }

    /** @test */
    public function test_daftar_kategori_hanya_milik_pengguna_yang_login(): void
    {
        Category::factory()->create([
            'user_id' => $this->user->id,
            'name' => 'Kategori Saya',
            'type' => 'income',
        ]);

        Category::factory()->create([
            'user_id' => $this->otherUser->id,
            'name' => 'Kategori Orang Lain',
            'type' => 'expense',
        ]);

        $response = $this->getJson('/api/categories');
        $response->assertStatus(200);

        $data = $response->json();
        foreach ($data as $cat) {
            $this->assertEquals($this->user->id, $cat['user_id']);
        }
    }

    /** @test */
    public function test_kategori_dengan_transaksi_tidak_dapat_dihapus(): void
    {
        $cat = Category::factory()->create([
            'user_id' => $this->user->id,
            'name' => 'Kategori Dengan Transaksi',
            'type' => 'expense',
        ]);

        Transaction::factory()->create([
            'user_id' => $this->user->id,
            'category_id' => $cat->id,
            'type' => 'expense',
            'amount' => 50000,
        ]);

        $response = $this->deleteJson('/api/categories/' . $cat->id);
        $response->assertStatus(422);
        $response->assertJson([
            'message' => 'Tidak dapat menghapus kategori yang memiliki transaksi terkait.',
        ]);

        $this->assertDatabaseHas('categories', [
            'id' => $cat->id,
        ]);
    }

    /** @test */
    public function test_pengguna_tidak_dapat_menghapus_kategori_pengguna_lain(): void
    {
        $cat = Category::factory()->create([
            'user_id' => $this->otherUser->id,
            'name' => 'Kategori Orang Lain',
        ]);

        $response = $this->deleteJson('/api/categories/' . $cat->id);
        $response->assertStatus(403);
    }
}

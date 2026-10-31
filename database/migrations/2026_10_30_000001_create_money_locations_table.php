<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('money_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('name'); // Dompet, Rekening Gaji, BCA, GoPay, OVO, dll.
            $table->string('type')->nullable(); // cash, bank, e-wallet, tabungan
            $table->unsignedBigInteger('initial_balance')->default(0); // saldo awal, integer IDR
            $table->timestamps();

            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('money_locations');
    }
};

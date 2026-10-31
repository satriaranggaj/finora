<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('money_location_id')->nullable()->constrained('money_locations')->onDelete('cascade'); // sumber / tujuan menerima
            $table->foreignId('destination_money_location_id')->nullable()->constrained('money_locations')->onDelete('cascade'); // hanya untuk transfer
            $table->foreignId('category_id')->nullable()->constrained('categories')->onDelete('set null'); // hanya untuk income/expense
            $table->enum('type', ['income', 'expense', 'transfer']);
            $table->unsignedBigInteger('amount'); // nominal Rupiah, integer BIGINT
            $table->date('transaction_date');
            $table->string('description')->nullable();
            $table->timestamps();

            $table->index('user_id');
            $table->index('type');
            $table->index('transaction_date');
            $table->index('money_location_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};

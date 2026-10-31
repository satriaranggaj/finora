<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MoneyLocation extends Model
{
    use HasFactory;

    #[Fillable(['user_id', 'name', 'type', 'initial_balance'])]
    #[Hidden(['user_id', 'created_at', 'updated_at'])]

    /**
     * The attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'initial_balance' => 'integer',
        ];
    }

    /**
     * The accessors to append to the model's array form.
     *
     * @return array<int, string>
     */
    protected $appends = ['formatted_initial_balance'];

    /**
     * Interaksi dengan atribut initial_balance sebagai rupiah integer.
     */
    protected function formattedInitialBalance(): Attribute
    {
        return Attribute::make(
            get: fn (): string => 'Rp' . number_format((int) $this->initial_balance, 0, ',', '.'),
        );
    }

    /**
     * Get the user that owns the money location.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the transactions for the money location.
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class, 'money_location_id');
    }

    /**
     * Scope untuk user tertentu (isolasi data per user).
     */
    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Menghitung saldo saat ini berdasarkan transaksi terkait.
     *
     * Rumus: initial_balance + income - expense - transfer_out + transfer_in
     */
    public function currentBalance(): int
    {
        $userId = $this->user_id;

        $income = (int) $this->transactions()->where('type', 'income')->sum('amount');
        $expense = (int) $this->transactions()->where('type', 'expense')->sum('amount');
        $transferOut = (int) $this->transactions()->where('type', 'transfer')->sum('amount');
        $transferIn = (int) Transaction::where('user_id', $userId)
            ->where('destination_money_location_id', $this->id)
            ->where('type', 'transfer')
            ->sum('amount');

        return (int) $this->initial_balance
            + $income
            - $expense
            - $transferOut
            + $transferIn;
    }
}

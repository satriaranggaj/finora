<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class Transaction extends Model
{
    use HasFactory;

    #[Fillable(['user_id', 'money_location_id', 'destination_money_location_id', 'category_id', 'type', 'amount', 'transaction_date', 'description'])]
    #[Hidden(['user_id', 'created_at', 'updated_at'])]

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'user_id',
        'money_location_id',
        'destination_money_location_id',
        'category_id',
        'type',
        'amount',
        'transaction_date',
        'description',
    ];

    /**
     * The attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'transaction_date' => 'date',
        ];
    }

    /**
     * The accessors to append to the model's array form.
     *
     * @return array<int, string>
     */
    protected $appends = ['formatted_amount'];

    /**
     * Interaksi dengan atribut amount sebagai rupiah integer.
     */
    protected function formattedAmount(): Attribute
    {
        return Attribute::make(
            get: fn (): string => 'Rp' . number_format((int) $this->amount, 0, ',', '.'),
        );
    }

    /**
     * Get the user that owns the transaction.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the money location associated with the transaction.
     */
    public function moneyLocation(): BelongsTo
    {
        return $this->belongsTo(MoneyLocation::class, 'money_location_id');
    }

    /**
     * Get the destination money location (hanya untuk transfer).
     */
    public function destinationMoneyLocation(): BelongsTo
    {
        return $this->belongsTo(MoneyLocation::class, 'destination_money_location_id');
    }

    /**
     * Get the category associated with the transaction.
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Scope untuk user tertentu (isolasi data per user).
     */
    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Scope untuk jenis transaksi tertentu.
     */
    public function scopeType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }

    /**
     * Scope untuk rentang tanggal.
     */
    public function scopeBetweenDates(Builder $query, string $start, string $end): Builder
    {
        return $query->whereBetween('transaction_date', [$start, $end]);
    }
}

<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\MoneyLocation;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class TransactionFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<\App\Models\Transaction>
     */
    protected $model = Transaction::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $type = $this->faker->randomElement(['income', 'expense', 'transfer']);
        $moneyLocation = MoneyLocation::factory()->create();
        $category = Category::factory()->create(['type' => 'income']);

        return [
            'user_id' => User::factory(),
            'money_location_id' => $moneyLocation->id,
            'destination_money_location_id' => $type === 'transfer' ? MoneyLocation::factory()->create()->id : null,
            'category_id' => $type !== 'transfer' ? $category->id : null,
            'type' => $type,
            'amount' => $this->faker->numberBetween(10000, 1000000),
            'transaction_date' => $this->faker->dateTimeBetween('-1 month', 'now')->format('Y-m-d'),
            'description' => $this->faker->sentence(6),
        ];
    }
}

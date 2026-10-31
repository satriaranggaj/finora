<?php

namespace Database\Factories;

use App\Models\MoneyLocation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class MoneyLocationFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<\App\Models\MoneyLocation>
     */
    protected $model = MoneyLocation::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => $this->faker->randomElement([
                'Dompet', 'Rekening Gaji', 'BCA', 'BRI', 'Mandiri',
                'GoPay', 'OVO', 'DANA', 'Tabungan', 'LinkAja',
            ]),
            'type' => $this->faker->randomElement(['cash', 'bank', 'e-wallet', 'tabungan']),
            'initial_balance' => $this->faker->randomElement([0, 100000, 500000, 1000000, 5000000]),
        ];
    }
}

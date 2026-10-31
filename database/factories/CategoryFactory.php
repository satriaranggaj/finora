<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class CategoryFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<\App\Models\Category>
     */
    protected $model = Category::class;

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
                'Makanan', 'Transportasi', 'Hiburan', 'Tagihan', 'Kesehatan',
                'Pendidikan', 'Belanja', 'Gaji', 'Sampingan', 'Hadiah',
            ]),
            'type' => $this->faker->randomElement(['income', 'expense']),
        ];
    }
}

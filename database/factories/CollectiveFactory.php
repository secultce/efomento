<?php

namespace Database\Factories;

use App\Models\Collective;
use Illuminate\Database\Eloquent\Factories\Factory;

class CollectiveFactory extends Factory
{
    protected $model = Collective::class;

    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'external_id' => null,
        ];
    }
}

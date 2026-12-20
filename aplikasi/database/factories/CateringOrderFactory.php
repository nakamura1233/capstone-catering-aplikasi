<?php

namespace Database\Factories;

use App\Models\CateringOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CateringOrder> */
class CateringOrderFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'mandor_id' => User::factory()->state(['catering_role' => 'mandor']),
            'service_date' => now('Asia/Jakarta')->addDays(fake()->numberBetween(1, 3650))->toDateString(),
            'meal_session' => fake()->randomElement(CateringOrder::MEAL_SESSIONS),
            'portions' => fake()->numberBetween(1, 50),
            'status' => CateringOrder::SUBMITTED,
        ];
    }
}

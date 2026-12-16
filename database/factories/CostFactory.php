<?php

namespace Database\Factories;

use App\Models\Cost;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Named, dated charges. The default is VAT at 19% for every tariff,
 * open-ended from 2026-01-01.
 *
 * @extends Factory<Cost>
 */
class CostFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'start_date' => '2026-01-01',
            'end_date' => null,
            'name' => 'VAT',
            'code' => null,
            'value' => 0.19,
            'source' => 'https://example.test',
            'source_name' => 'Test source',
        ];
    }

    public function vat(): static
    {
        return $this->state(['name' => 'VAT', 'value' => 0.19]);
    }

    public function publicServiceObligation(): static
    {
        return $this->state(['name' => 'Public Service Obligation', 'value' => 0.00051]);
    }

    public function resEsFund(): static
    {
        return $this->state(['name' => 'RES and ES Fund', 'value' => 0.005]);
    }
}

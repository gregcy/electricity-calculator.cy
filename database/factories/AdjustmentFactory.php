<?php

namespace Database\Factories;

use App\Models\Adjustment;
use App\Models\User;
use DateTime;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Monthly fuel adjustments, as the importer saves them (Bi-Monthly / LOW).
 *
 * @extends Factory<Adjustment>
 */
class AdjustmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
            'consumer_type' => 'Bi-Monthly',
            'voltage_type' => 'LOW',
            'weighted_average_fuel_price' => 650.00,
            'fuel_adjustment_coefficient' => 0.000150000,
            'total' => 0.101,
            'fuel' => 0.08,
            'co2_emissions' => 0.02,
            'cosmos' => 0.001,
            'revised_fuel_adjustment_price' => null,
            'source' => 'https://example.test',
            'source_name' => 'Test source',
        ];
    }

    /**
     * The adjustment for one month, first to last day, with the given total (€/kWh).
     */
    public function forMonth(string $yearMonth, float $total): static
    {
        $start = DateTime::createFromFormat('!Y-m', $yearMonth);

        return $this->state([
            'start_date' => $start->format('Y-m-d'),
            'end_date' => $start->format('Y-m-t'),
            'total' => $total,
        ]);
    }
}

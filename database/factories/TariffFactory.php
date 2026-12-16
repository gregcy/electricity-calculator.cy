<?php

namespace Database\Factories;

use App\Models\Tariff;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Tariff prices with realistic EAC values. The default is single-rate tariff 01,
 * open-ended from 2026-01-01.
 *
 * @extends Factory<Tariff>
 */
class TariffFactory extends Factory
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
            'code' => '01',
            'recurring_supply_charge' => 3.95,
            'recurring_meter_reading' => 0.98,
            'energy_charge_normal' => 0.1789,
            'energy_charge_reduced' => null,
            'network_charge_normal' => 0.0393,
            'network_charge_reduced' => null,
            'ancillary_services_normal' => 0.0070,
            'ancillary_services_reduced' => null,
            'energy_charge_subsidy_first' => 0,
            'energy_charge_subsidy_second' => 0,
            'energy_charge_subsidy_third' => 0,
            'supply_subsidy_first' => 0,
            'supply_subsidy_second' => 0,
            'supply_subsidy_third' => 0,
            'source' => 'https://example.test',
            'source_name' => 'Test source',
        ];
    }

    /**
     * Tariff 01, the single-rate domestic tariff.
     */
    public function singleRate(): static
    {
        return $this->state(['code' => '01']);
    }

    /**
     * Tariff 02, the two-rate (standard/economy) domestic tariff.
     */
    public function twoRate(): static
    {
        return $this->state([
            'code' => '02',
            'energy_charge_normal' => 0.1909,
            'energy_charge_reduced' => 0.1239,
            'network_charge_normal' => 0.0429,
            'network_charge_reduced' => 0.0170,
            'ancillary_services_normal' => 0.0070,
            'ancillary_services_reduced' => 0.0070,
        ]);
    }

    /**
     * Tariff 08, vulnerable customers: energy and supply are priced in three
     * consumption bands from the subsidy columns.
     */
    public function vulnerable(): static
    {
        return $this->state([
            'code' => '08',
            'energy_charge_normal' => 0.1500,
            'energy_charge_subsidy_first' => 0.1300,
            'energy_charge_subsidy_second' => 0.1500,
            'energy_charge_subsidy_third' => 0.1789,
            'supply_subsidy_first' => 2.00,
            'supply_subsidy_second' => 3.00,
            'supply_subsidy_third' => 3.95,
        ]);
    }
}

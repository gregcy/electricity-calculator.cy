<?php

use App\Models\Adjustment;
use App\Models\Cost;
use App\Models\Tariff;
use App\Models\User;
use Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature');

/**
 * Seed a full, realistic set of EAC prices: tariffs 01, 02 and 08, VAT 19%,
 * Public Service Obligation and RES and ES Fund, all open-ended from 2026-01-01,
 * and one fuel adjustment per month for 2026-01 to 2026-11 with
 * total = 0.09 + month / 1000 (February 0.092, November 0.101).
 * The latest valid period is therefore 2026-11.
 */
function seedEacPrices(): void
{
    $user = User::factory()->create(['id' => 1]);

    Tariff::factory()->for($user)->singleRate()->create();
    Tariff::factory()->for($user)->twoRate()->create();
    Tariff::factory()->for($user)->vulnerable()->create();

    Cost::factory()->for($user)->vat()->create();
    Cost::factory()->for($user)->publicServiceObligation()->create();
    Cost::factory()->for($user)->resEsFund()->create();

    foreach (range(1, 11) as $month) {
        Adjustment::factory()->for($user)
            ->forMonth(sprintf('2026-%02d', $month), 0.09 + $month / 1000)
            ->create();
    }
}

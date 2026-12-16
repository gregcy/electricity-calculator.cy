<?php

use App\Models\Adjustment;
use App\Models\Tariff;
use App\Traits\EACTrait;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

/**
 * getCurrentRate's answers for the seeded prices (seedEacPrices). Home Assistant
 * reads these. Recorded before the agent-friendly API work, then corrected once
 * when calculateTotal stopped rounding VAT to cents at 6 decimals, and for tariff
 * 02 when its fuel adjustment stopped being lost in months with no revised price.
 */
const RATE_GOLDENS = [
    '01/0' => ['measurement' => '€/kWh', 'total' => 0.393785, 'breakdown' => ['electricityGeneration' => 0.1789, 'networkUsage' => 0.0393, 'ancillaryServices' => 0.007, 'fuelAdjustment' => 0.101, 'publicServiceObligation' => 0.00051, 'resEsFund' => 0.005, 'vat' => 0.062075]],
    '01/1' => ['measurement' => '€/kWh', 'total' => 0.055704, 'breakdown' => ['networkUsage' => 0.0393, 'ancillaryServices' => 0.007, 'publicServiceObligation' => 0.00051, 'vat' => 0.008894]],
    '08/0' => ['measurement' => '€/kWh', 'total' => 0.27489, 'breakdown' => ['electricityGeneration' => 0.13, 'fuelAdjustment' => 0.101, 'vat' => 0.04389]],
    '08/1' => ['measurement' => '€/kWh', 'total' => 0, 'breakdown' => ['vat' => 0]],
    '02/standard' => ['measurement' => '€/kWh', 'total' => 0.412349, 'breakdown' => ['electricityGeneration' => 0.1909, 'networkUsage' => 0.0429, 'ancillaryServices' => 0.007, 'fuelAdjustment' => 0.101, 'publicServiceObligation' => 0.00051, 'resEsFund' => 0.005, 'vat' => 0.065039]],
    '02/economy' => ['measurement' => '€/kWh', 'total' => 0.301798, 'breakdown' => ['electricityGeneration' => 0.1239, 'networkUsage' => 0.017, 'ancillaryServices' => 0.007, 'fuelAdjustment' => 0.101, 'publicServiceObligation' => 0.00051, 'resEsFund' => 0.005, 'vat' => 0.047388]],
];

it('answers 503 with a JSON error when there is no tariff data', function () {
    $this->getJson('/api/getCurrentRate?tariffCode=01')
        ->assertStatus(503)
        ->assertExactJson(['error' => 'No tariff data is available yet.']);
});

describe('with prices', function () {
    beforeEach(function () {
        seedEacPrices();
    });

    it('answers tariffs 01 and 08 exactly as before', function (string $tariff, string $credit) {
        $this->getJson("/api/getCurrentRate?tariffCode={$tariff}&creditUnits={$credit}")
            ->assertOk()
            ->assertExactJson(RATE_GOLDENS["{$tariff}/{$credit}"]);
    })->with(['01', '08'])->with(['0', '1']);

    it('accepts creditUnits=true and false', function (string $word, string $digit) {
        $this->getJson("/api/getCurrentRate?tariffCode=01&creditUnits={$word}")
            ->assertOk()
            ->assertExactJson(RATE_GOLDENS["01/{$digit}"]);
    })->with([['true', '1'], ['false', '0'], ['TRUE', '1']]);

    it('uses the economy rate at 08:30 Cyprus time', function () {
        $this->travelTo(Carbon::parse('2026-01-15 08:30', 'Asia/Nicosia'));

        $this->getJson('/api/getCurrentRate?tariffCode=02')
            ->assertOk()
            ->assertExactJson(RATE_GOLDENS['02/economy']);
    });

    it('uses the standard rate at 09:30 Cyprus time', function () {
        $this->travelTo(Carbon::parse('2026-07-15 09:30', 'Asia/Nicosia'));

        $this->getJson('/api/getCurrentRate?tariffCode=02')
            ->assertOk()
            ->assertExactJson(RATE_GOLDENS['02/standard']);
    });

    it('uses the economy rate from 23:00 Cyprus time', function () {
        $this->travelTo(Carbon::parse('2026-07-15 23:00', 'Asia/Nicosia'));

        $this->getJson('/api/getCurrentRate?tariffCode=02')
            ->assertOk()
            ->assertExactJson(RATE_GOLDENS['02/economy']);
    });

    it('answers 503 for a tariff with no data', function () {
        Tariff::where('code', '08')->delete();

        $this->getJson('/api/getCurrentRate?tariffCode=08')
            ->assertStatus(503)
            ->assertExactJson(['error' => 'No tariff data is available for tariff 08 yet.']);
    });

    it('serves the API only under /api, rate-limited', function () {
        $this->getJson('/api/getCurrentRate')->assertHeader('X-RateLimit-Limit', 60);

        expect($this->get('/getCurrentRate')->headers->get('Content-Type'))
            ->not->toContain('application/json');
    });

    it('leaves out a tariff with no data from currentRates', function () {
        Tariff::where('code', '08')->delete();
        $eac = new class
        {
            use EACTrait;
        };

        $current = $eac->currentRates();

        expect($current['period'])->toBe('2026-11')
            ->and(array_keys($current['rates']))->toEqualCanonicalizing(['01', '02'])
            ->and($current['rates']['01'])->toBe(['full' => 0.393785, 'withCredits' => 0.055704])
            ->and($current['rates']['02'])->toBe(['standard' => 0.412349, 'economy' => 0.301798]);
    });

    it('updates the cached current rates when prices change', function () {
        $eac = new class
        {
            use EACTrait;
        };
        $before = $eac->currentRates()['rates']['01']['full'];

        Adjustment::where('start_date', '2026-11-01')->first()->update(['total' => 0.2]);

        expect($eac->currentRates()['rates']['01']['full'])->not->toBe($before);
    });
});

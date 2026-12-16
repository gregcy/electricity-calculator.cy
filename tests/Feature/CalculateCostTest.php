<?php

use App\Models\Tariff;
use App\Traits\EACTrait;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function eacForTest(): object
{
    return new class
    {
        use EACTrait;
    };
}

it('answers 503 when there is no data', function () {
    $this->getJson('/api/calculateCost?consumption=600')
        ->assertStatus(503)
        ->assertExactJson(['error' => 'No tariff data is available yet.']);
});

it('answers 503 when there is no data, even with an unknown parameter', function () {
    $this->getJson('/api/calculateCost?consumption=600&solar=200')
        ->assertStatus(503)
        ->assertExactJson(['error' => 'No tariff data is available yet.']);
});

describe('with prices', function () {
    beforeEach(function () {
        seedEacPrices();
    });

    it('bills 600 kWh on tariff 01 for the latest month by default', function () {
        $this->getJson('/api/calculateCost?consumption=600')
            ->assertOk()
            ->assertJson([
                'tariffCode' => '01',
                'period' => '2026-11',
                'currency' => 'EUR',
                'includesFixedCharges' => true,
                'consumption' => 600,
                'returned' => 0,
                'total' => 242.14,
                'breakdown' => ['electricityGeneration' => 107.34, 'vat' => 38.18],
            ])
            ->assertJsonMissingPath('consumptionStandard');
    });

    it('echoes the tariff 02 inputs', function () {
        $this->getJson('/api/calculateCost?tariffCode=02&consumptionStandard=400&consumptionEconomy=200')
            ->assertOk()
            ->assertJson(['tariffCode' => '02', 'consumptionStandard' => 400, 'consumptionEconomy' => 200, 'total' => 231.17])
            ->assertJsonMissingPath('consumption')
            ->assertJsonMissingPath('returned');
    });

    it('matches the web form', function (string $tariff, array $query, array $form) {
        $bill = eacForTest()->calculateBill(
            $tariff,
            $query['consumption'] ?? 0,
            $query['returned'] ?? 0,
            $query['consumptionStandard'] ?? 0,
            $query['consumptionEconomy'] ?? 0,
            true,
            '2026-11'
        );
        $total = $bill->calculateTotal(2);

        $this->getJson('/api/calculateCost?'.http_build_query(['tariffCode' => $tariff] + $query))
            ->assertOk()
            ->assertJsonPath('total', $total);

        $this->post('/en', ['tariff' => $tariff, 'period' => '2026-11', 'include-fixed' => 1] + $form)
            ->assertOk()
            ->assertSee('€'.number_format($total, 2));
    })->with([
        '01 with credits' => ['01', ['consumption' => 600, 'returned' => 200], ['consumption' => 600, 'credit-amount' => 200]],
        '02' => ['02', ['consumptionStandard' => 400, 'consumptionEconomy' => 200], ['consumption-standard' => 400, 'consumption-economy' => 200]],
        '08 second band' => ['08', ['consumption' => 1500], ['consumption' => 1500]],
    ]);

    it('accepts includeFixed=false', function () {
        $withoutFixed = eacForTest()->calculateBill('01', 600, 0, 0, 0, false, '2026-11')->calculateTotal(2);

        $this->getJson('/api/calculateCost?consumption=600&includeFixed=false')
            ->assertOk()
            ->assertJsonPath('includesFixedCharges', false)
            ->assertJsonPath('total', $withoutFixed);

        expect($withoutFixed)->toBeLessThan(242.14);
    });

    it('bills an older period', function () {
        $this->getJson('/api/calculateCost?consumption=600&period=2026-02')
            ->assertOk()
            ->assertJsonPath('period', '2026-02')
            ->assertJsonPath('breakdown.fuelAdjustment', 55.2);
    });

    it('rejects a request an agent can fix, saying how', function (string $query, string $expected) {
        $response = $this->getJson('/api/calculateCost?'.$query)->assertStatus(400);

        expect($response->json('error'))->toContain($expected);
    })->with([
        'tariff without leading zero' => ['tariffCode=1&consumption=600', '01, 02 or 08'],
        'decimal comma' => ['consumption=600,5', 'consumption'],
        'not a number' => ['consumption=abc', 'consumption'],
        'no consumption' => ['', 'consumption'],
        'consumption on tariff 02' => ['tariffCode=02&consumption=5', 'consumptionStandard'],
        'tariff 02 without kWh' => ['tariffCode=02', 'consumptionStandard'],
        'returned on tariff 02' => ['tariffCode=02&consumptionStandard=1&returned=5', 'returned'],
        'standard kWh on tariff 01' => ['consumption=600&consumptionStandard=5', 'consumptionStandard'],
        'month without zero' => ['consumption=600&period=2026-1', '2026-01 to 2026-11'],
        'month as words' => ['consumption=600&period=November 2026', '2026-01 to 2026-11'],
        'month with no data' => ['consumption=600&period=2027-01', '2026-01 to 2026-11'],
        'includeFixed not a boolean' => ['consumption=600&includeFixed=maybe', 'includeFixed'],
        'negative consumption' => ['consumption=-5', 'consumption'],
        'consumption too large to be a number' => ['consumption=1e400', 'consumption'],
        'consumption over a million kWh' => ['consumption=1000001', 'consumption'],
        'returned too large to be a number' => ['consumption=600&returned=1e400', 'returned'],
        'standard kWh too large to be a number' => ['tariffCode=02&consumptionStandard=1e400', 'consumptionStandard'],
        'economy kWh too large to be a number' => ['tariffCode=02&consumptionEconomy=1e400', 'consumptionEconomy'],
    ]);

    it('rejects parameters it does not know, listing the ones it does', function (string $query, string $unknown) {
        $this->getJson('/api/calculateCost?'.$query)
            ->assertStatus(400)
            ->assertExactJson(['error' => "Unknown parameter: {$unknown}. Valid parameters are tariffCode, consumption, returned, consumptionStandard, consumptionEconomy, period, includeFixed."]);
    })->with([
        'a guessed name' => ['tariffCode=01&consumption=600&solar=200', 'solar'],
        'the wrong case' => ['tariffcode=02&consumption=600', 'tariffcode'],
        'in place of a required one' => ['kwh=600', 'kwh'],
        'more than one' => ['consumption=600&solar=200&month=2026-11', 'solar, month'],
    ]);

    it('handles a very large consumption', function () {
        $response = $this->getJson('/api/calculateCost?consumption=1000000')->assertOk();

        expect(is_finite($response->json('total')))->toBeTrue();
    });

    it('answers 503 for a tariff with no data', function () {
        Tariff::where('code', '08')->delete();

        $this->getJson('/api/calculateCost?tariffCode=08&consumption=600')
            ->assertStatus(503)
            ->assertExactJson(['error' => 'No tariff data is available for tariff 08 yet.']);
    });

    it('is rate-limited', function () {
        $this->getJson('/api/calculateCost?consumption=600')->assertHeader('X-RateLimit-Limit', 60);
    });
});

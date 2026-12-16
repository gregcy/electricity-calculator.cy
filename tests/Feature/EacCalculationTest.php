<?php

use App\Models\Adjustment;
use App\Models\Cost;
use App\Models\Tariff;
use App\Traits\EACTrait;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    seedEacPrices();
    $this->eac = new class
    {
        use EACTrait;
    };
    $this->date = new DateTime('2026-11-01');
});

it('prices 600 kWh on tariff 01 with fixed charges', function () {
    $costs = $this->eac->calculateEACCost01(600, 0, true, $this->date, $this->date);

    expect(round($costs->electricityGeneration, 6))->toBe(107.34)
        ->and(round($costs->networkUsage, 6))->toBe(23.58)
        ->and(round($costs->ancillaryServices, 6))->toBe(4.2)
        ->and(round($costs->fuelAdjustment, 6))->toBe(60.6)
        ->and(round($costs->publicServiceObligation, 6))->toBe(0.306)
        ->and(round($costs->resEsFund, 6))->toBe(3.0)
        ->and($costs->calculateVat(2))->toBe(38.18)
        ->and($costs->calculateTotal(2))->toBe(242.14);
});

it('gives the same bill as before', function (string $tariff, float $first, float $second, bool $includeFixed, float $total, float $vat) {
    $costs = $this->eac->{'calculateEACCost'.$tariff}($first, $second, $includeFixed, $this->date, $this->date);

    expect($costs->calculateTotal(2))->toBe($total)
        ->and($costs->calculateVat(2))->toBe($vat);
})->with([
    '01: 600 kWh, 200 returned, fixed' => ['01', 600, 200, true, 174.53, 27.55],
    '01: 600 kWh, 800 returned, fixed' => ['01', 600, 800, true, 39.29, 6.27],
    '01: 600 kWh, no fixed' => ['01', 600, 0, false, 236.27, 37.24],
    '02: 400 standard, 200 economy, fixed' => ['02', 400, 200, true, 231.17, 36.43],
    '02: 300 economy only, no fixed' => ['02', 0, 300, false, 90.54, 14.22],
    '08: 600 kWh (first band), fixed' => ['08', 600, 0, true, 167.31, 26.71],
    '08: 1500 kWh (second band), fixed' => ['08', 1500, 0, true, 427.81, 68.31],
    '08: 2500 kWh (third band), fixed' => ['08', 2500, 0, true, 744.82, 118.92],
    '08: 600 kWh, 200 returned, fixed' => ['08', 600, 200, true, 112.34, 17.94],
]);

it('charges tariff 02 the month\'s fuel adjustment total when there is no revised price', function () {
    $costs = $this->eac->calculateEACCost02(400, 200, false, $this->date, $this->date);

    expect(round($costs->fuelAdjustment, 6))->toBe(60.6);
});

it('charges tariff 02 the revised fuel adjustment price when there is one', function () {
    Adjustment::query()->where('start_date', '2026-11-01')->update(['revised_fuel_adjustment_price' => 0.095]);

    $costs = $this->eac->calculateEACCost02(400, 200, false, $this->date, $this->date);

    expect(round($costs->fuelAdjustment, 6))->toBe(57.0);
});

it('charges tariff 08 the month\'s fuel adjustment total when there is no revised price', function () {
    $costs = $this->eac->calculateEACCost08(600, 0, false, $this->date, $this->date);

    expect(round($costs->fuelAdjustment, 6))->toBe(60.6);
});

it('charges tariff 08 the revised fuel adjustment price when there is one', function () {
    Adjustment::query()->where('start_date', '2026-11-01')->update(['revised_fuel_adjustment_price' => 0.095]);

    $costs = $this->eac->calculateEACCost08(600, 0, false, $this->date, $this->date);

    expect(round($costs->fuelAdjustment, 6))->toBe(57.0);
});

it('charges tariff 08 units 1001 to 2000 at the second band rate once a bill passes 2000 kWh', function () {
    $costs = $this->eac->calculateEACCost08(2500, 0, false, $this->date, $this->date);

    expect(round($costs->electricityGeneration, 6))->toBe(round(1000 * 0.13 + 1000 * 0.15 + 500 * 0.1789, 6));
});

it('starts a period on the first of the month', function () {
    expect($this->eac->periodStart('2026-02')->format('Y-m-d H:i:s'))->toBe('2026-02-01 00:00:00');
});

it('bills through calculateBill the same as calling calculateEACCost01 directly', function () {
    $direct = $this->eac->calculateEACCost01(600, 200, true, $this->date, $this->date);
    $bill = $this->eac->calculateBill('01', 600, 200, 0, 0, true, '2026-11');

    expect($bill->calculateTotal(2))->toBe($direct->calculateTotal(2));
});

it('adds VAT at the same precision as the other parts', function () {
    $costs = $this->eac->calculateEACCost01(1, 0, false, $this->date, $this->date);

    expect($costs->calculateTotal(6))->toBe(0.393785)
        ->and($costs->calculateVat(6))->toBe(0.062075);
});

/**
 * EAC's "Bill explanation" page, the bill of 16 January 2026:
 * https://pilot.eac.com.cy/en/supply/for-the-house/household-account-explanation/
 */
it('matches the net-metering bill EAC publishes as an example', function () {
    Tariff::query()->where('code', '01')->update([
        'energy_charge_normal' => 0.1034,
        'network_charge_normal' => 0.0366,
        'ancillary_services_normal' => 0.0065,
        'recurring_meter_reading' => 0.96,
        'recurring_supply_charge' => 6.88,
    ]);
    Cost::query()->where('name', 'VAT')->update(['value' => 0.09]);
    Adjustment::query()->where('start_date', '2026-01-01')->update([
        'total' => 0.109754,
        'revised_fuel_adjustment_price' => 0.099308,
    ]);

    $bill = $this->eac->calculateBill('01', 803, 322, 0, 0, true, '2026-01');

    expect($this->eac->formatCostsBill($bill))->toBe([
        'total' => 155.41,
        'breakdown' => [
            'electricityGeneration' => 49.74,
            'networkUsage' => 29.39,
            'ancillaryServices' => 5.22,
            'meterReading' => 0.96,
            'electricitySupply' => 6.88,
            'fuelAdjustment' => 47.77,
            'publicServiceObligation' => 0.41,
            'resEsFund' => 2.41,
            'vat' => 12.63,
        ],
    ]);
});

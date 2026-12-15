<?php

use App\Models\Adjustment;
use App\Models\Cost;
use App\Models\Tariff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * One month (November 2026) of tariff 01 data, enough for the calculator to show results.
 */
function seedNovember2026(): void
{
    User::factory()->create(['id' => 1]);

    $dates = ['start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'user_id' => 1, 'source' => 'https://example.test', 'source_name' => 'Test source'];

    Tariff::create($dates + [
        'code' => '01',
        'recurring_supply_charge' => 1.2,
        'recurring_meter_reading' => 0.5,
        'energy_charge_normal' => 0.1,
        'energy_charge_reduced' => 0.08,
        'network_charge_normal' => 0.03,
        'network_charge_reduced' => 0.02,
        'ancillary_services_normal' => 0.007,
        'ancillary_services_reduced' => 0.005,
        'energy_charge_subsidy_first' => 0,
        'energy_charge_subsidy_second' => 0,
        'energy_charge_subsidy_third' => 0,
        'supply_subsidy_first' => 0,
        'supply_subsidy_second' => 0,
        'supply_subsidy_third' => 0,
    ]);

    foreach (['VAT' => 0.19, 'Public Service Obligation' => 0.0005, 'RES and ES Fund' => 0.005] as $name => $value) {
        (new Cost)->forceFill($dates + ['name' => $name, 'value' => $value, 'public_service_obligation' => 0])->save();
    }

    Adjustment::create([
        'start_date' => '2026-11-01',
        'end_date' => '2026-11-30',
        'consumer_type' => 'Bi-Monthly',
        'voltage_type' => 'LOW',
        'weighted_average_fuel_price' => 700,
        'fuel_adjustment_coefficient' => 0.0002,
        'total' => 0.05,
        'fuel' => 0.04,
        'co2_emissions' => 0.01,
        'cosmos' => 0,
        'user_id' => 1,
        'source' => 'https://example.test',
        'source_name' => 'Test source',
    ]);
}

/**
 * @return array<string, string>
 */
function validCalculation(array $overrides = []): array
{
    return $overrides + [
        'tariff' => '01',
        'period' => '2026-11',
        'consumption' => '650',
        'credit-amount' => '0',
        'include-fixed' => '1',
    ];
}

it('marks up the page with header and main landmarks', function () {
    $this->get('/en/')->assertSuccessful()
        ->assertSee('<header', false)
        ->assertSee('<main', false)
        ->assertSee('<footer', false);
});

it('opens the tour from a real button', function () {
    $this->get('/en/')->assertSuccessful()
        ->assertSee('<button type="button" id="tour"', false);
});

it('describes the tour screenshots and leaves the decorative icon unnamed', function () {
    $this->get('/en/')->assertSuccessful()
        ->assertDontSee('alt="Date"', false)
        ->assertDontSee('alt="Calculator"', false)
        ->assertSee('alt="Meter Readings section of a bill, with the IMP line"', false)
        ->assertSee('alt="Meter Readings section of a bill, with the EXP line and the credit units brought forward"', false);
});

it('shows each validation error next to its field and in a summary', function () {
    seedNovember2026();

    $this->from('/en/')
        ->followingRedirects()
        ->post('/en', validCalculation(['consumption' => '-5', 'period' => 'November']))
        ->assertSuccessful()
        ->assertSee('<div id="error-summary" tabindex="-1" role="region" aria-labelledby="error-summary-title"', false)
        ->assertSee('Fix these to calculate your cost:')
        ->assertSee('href="#consumption"', false)
        ->assertSee('id="consumption-error"', false)
        ->assertSee('aria-describedby="consumption-error"', false)
        ->assertSee('aria-invalid="true"', false)
        ->assertSee('Enter your consumption in kWh, as a number of 0 or more.')
        ->assertSee('Choose the month your bill was issued.');
});

it('shows validation errors in Greek on the Greek page', function () {
    seedNovember2026();

    $this->from('/el/')
        ->followingRedirects()
        ->post('/el', validCalculation(['consumption' => '-5']))
        ->assertSuccessful()
        ->assertSee('Διορθώστε τα παρακάτω για να υπολογιστεί το κόστος σας:')
        ->assertSee('Εισαγάγετε την κατανάλωσή σας σε kWh, ως αριθμό 0 ή μεγαλύτερο.');
});

it('shows no error markup on a valid calculation', function () {
    seedNovember2026();

    $this->post('/en', validCalculation())
        ->assertSuccessful()
        ->assertDontSee('id="error-summary"', false)
        ->assertDontSee('aria-invalid="true"', false);
});

it('labels the results for assistive technology', function () {
    seedNovember2026();

    $this->post('/en', validCalculation())
        ->assertSuccessful()
        ->assertSee('<h2 id="results" tabindex="-1"', false)
        ->assertSee('<canvas id="myChart" aria-hidden="true"', false)
        ->assertSee('<caption class="sr-only">Cost breakdown</caption>', false)
        ->assertSee('<th scope="row"', false);
});

it('takes the visitor to the results after calculating', function () {
    $this->get('/en/')->assertSuccessful()
        ->assertSee('/en#results"', false);
});

it('keeps the two-rate fields showing when a tariff 02 form comes back with errors', function () {
    seedNovember2026();

    $this->from('/en/')
        ->followingRedirects()
        ->post('/en', ['tariff' => '02', 'period' => '2026-11', 'consumption-standard' => '-1', 'consumption-economy' => '10'])
        ->assertSuccessful()
        ->assertSee('<fieldset id="tariff02" class="block"', false)
        ->assertSee('<fieldset id="tariff01" class="hidden" disabled', false)
        ->assertSee('id="consumption-standard-error"', false);
});

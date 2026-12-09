<?php

use App\Classes\EacAdjustmentParser;
use App\Models\Adjustment;
use App\Models\Parserlog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function savedEacPage(): string
{
    return file_get_contents(base_path('tests/Fixtures/eac-fuel-adjustment-2026-12-09.html'));
}

function fakeEac(?string $html = null, int $status = 200): void
{
    Http::fake([config('app.eac_adjustment_url') => Http::response($html ?? savedEacPage(), $status)]);
}

beforeEach(function () {
    User::factory()->create(['id' => 1, 'password' => 'password']);
    $this->travelTo('2026-12-09 12:00');
});

it('imports the twelve months of 2026', function () {
    fakeEac();
    $this->artisan('app:import-eac-data')->assertSuccessful();

    expect(Adjustment::count())->toBe(12);
    $february = Adjustment::where('start_date', '2026-02-01')->sole();
    expect($february->end_date)->toBe('2026-02-28')
        ->and($february->consumer_type)->toBe('Bi-Monthly')
        ->and($february->voltage_type)->toBe('LOW')
        ->and((float) $february->total)->toBe(0.101461)
        ->and((float) $february->revised_fuel_adjustment_price)->toBe(0.091808)
        ->and($february->source)->toBe('https://www.eac.com.cy/en/supply/for-the-house/electricity-tariffs/fuel-price-adjustment/')
        ->and($february->source_name)->toBe('EAC - Fuel Price Adjustment');
    expect(Parserlog::where('type', 'Fuel Adjustment Import')->latest('id')->value('message'))
        ->toBe('12 new Fuel Adjustment records created.');
});

it('updates months already there instead of adding them again', function () {
    Adjustment::create([
        'user_id' => 1,
        'start_date' => '2026-09-01',
        'end_date' => '2026-09-30',
        'consumer_type' => 'Bi-Monthly',
        'voltage_type' => 'LOW',
        'weighted_average_fuel_price' => 868.83,
        'fuel_adjustment_coefficient' => 0.00026557,
        'total' => 0.071340,
        'fuel' => 0.050362,
        'co2_emissions' => 0.020562,
        'cosmos' => 0.000416,
        'revised_fuel_adjustment_price' => 0.067552,
        'source' => 'manual',
        'source_name' => 'manual',
    ]);

    fakeEac();
    $this->artisan('app:import-eac-data');
    $this->artisan('app:import-eac-data');

    expect(Adjustment::count())->toBe(12)
        ->and((float) Adjustment::where('start_date', '2026-09-01')->value('weighted_average_fuel_price'))->toBe(868.63)
        ->and(Parserlog::where('type', 'Fuel Adjustment Import')->latest('id')->value('message'))
        ->toBe('No new Fuel Adjustment records created.');
});

it('logs a rejected month and saves the rest', function () {
    fakeEac(str_replace('<td>2,6701</td>', '<td>267,01</td>', savedEacPage()));

    $this->artisan('app:import-eac-data');

    expect(Adjustment::count())->toBe(11)
        ->and(Parserlog::where('status', 'error')->sole()->message)->toStartWith('Rejected fuel adjustment month: 2026-05');
});

it('logs an error and saves nothing when EAC fails', function () {
    fakeEac('', 500);

    $this->artisan('app:import-eac-data');

    expect(Adjustment::count())->toBe(0)
        ->and(Parserlog::where('type', 'Fuel Adjustment Parse')->sole()->status)->toBe('error');
});

it('fails the run when EAC fails', function () {
    fakeEac('', 500);

    $this->artisan('app:import-eac-data')->assertFailed();
});

it('logs an error when the parser hits a PHP error', function () {
    fakeEac();
    $this->mock(EacAdjustmentParser::class)
        ->shouldReceive('parse')
        ->andThrow(new TypeError('boom'));

    $this->artisan('app:import-eac-data')->assertFailed();

    expect(Parserlog::where('status', 'error')->sole()->message)->toContain('boom');
});

it('reports a successful parse', function () {
    fakeEac();

    $this->artisan('app:import-eac-data')
        ->expectsOutput('EAC Fuel Adjustment data parsed successfully.')
        ->assertSuccessful();
});

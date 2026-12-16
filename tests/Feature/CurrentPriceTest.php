<?php

use App\Models\Adjustment;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('hides the price when there is no data', function () {
    $this->get('/en/')
        ->assertOk()
        ->assertDontSee('Current price');
});

it('links the API spec and llms.txt in the head', function () {
    $this->get('/en/')
        ->assertOk()
        ->assertSee('<link rel="service-desc" type="application/json" href="/api/openapi.json">', false)
        ->assertSee('<link rel="alternate" type="text/markdown" title="llms.txt" href="/llms.txt">', false);
});

describe('with prices', function () {
    beforeEach(function () {
        seedEacPrices();
    });

    it('shows the current tariff 01 price on /en/', function () {
        $this->get('/en/')
            ->assertOk()
            ->assertSee('Current price (November 2026, tariff 01): €0.394 per kWh, €0.056 per kWh covered by solar credits');
    });

    it('shows it in Greek on /el/', function () {
        $this->get('/el/')
            ->assertOk()
            ->assertSee('Τρέχουσα τιμή (Νοέμβριος 2026, διατίμηση 01)')
            ->assertSee('0,394');
    });

    it('shows it on the results page too', function () {
        $this->post('/en', ['tariff' => '01', 'consumption' => 600, 'period' => '2026-11', 'include-fixed' => 1])
            ->assertOk()
            ->assertSee('Current price (November 2026, tariff 01)');
    });

    it('shows a new price straight after an import', function () {
        $this->get('/en/')->assertSee('€0.394 per kWh');

        Adjustment::where('start_date', '2026-11-01')->first()->update(['total' => 0.2]);

        $this->get('/en/')
            ->assertDontSee('€0.394 per kWh')
            ->assertSee('€0.512 per kWh');
    });
});

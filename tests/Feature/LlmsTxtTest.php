<?php

use App\Models\Tariff;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('still serves llms.txt with no data', function () {
    $this->get('/llms.txt')
        ->assertOk()
        ->assertSee('# Cyprus Electricity Calculator', false)
        ->assertSee('Prices are not available yet.');
});

describe('with prices', function () {
    beforeEach(function () {
        seedEacPrices();
    });

    it('serves llms.txt as markdown with today’s prices', function () {
        $response = $this->get('/llms.txt')->assertOk();

        expect($response->headers->get('Content-Type'))->toStartWith('text/markdown');
        $response->assertSee('# Cyprus Electricity Calculator', false)
            ->assertSee('## Current prices (November 2026)', false)
            ->assertSee('Tariff 01: €0.3938 per kWh', false)
            ->assertSee('€0.0557 per kWh covered by solar credits', false)
            ->assertSee('Tariff 02: €0.4123 per kWh standard', false)
            ->assertSee('https://electricity-calculator.cy/api/calculateCost?', false)
            ->assertSee('https://electricity-calculator.cy/api/openapi.json', false);
    });

    it('gives no tariff 08 price with solar credits, which are charged per kW of solar panels', function () {
        $this->get('/llms.txt')
            ->assertOk()
            ->assertSee("- Tariff 08: €0.2749 per kWh\n", false)
            ->assertSee('net metering on tariff 08 is charged per kW of solar panels (CERA decision 16/2019), not per kWh', false)
            ->assertDontSee('28.97')
            ->assertSee('on tariff 08 the charge per kW of solar panels is not included', false);
    });

    it('explains what the current rate applies to and the mistakes to avoid', function () {
        $this->get('/llms.txt')
            ->assertOk()
            ->assertSee('standard 09:00-23:00, economy 23:00-09:00', false)
            ->assertSee('means "not available", not free electricity', false)
            ->assertSee('the latest month with data', false)
            ->assertSee('EAC does not offer net metering on tariff 02', false)
            ->assertSee('ignores parameters it does not know', false)
            ->assertSee('## Common mistakes', false)
            ->assertSee('`returned` above `consumption`', false);
    });

    it('leaves out a tariff with no data', function () {
        Tariff::where('code', '08')->delete();

        $this->get('/llms.txt')
            ->assertOk()
            ->assertSee('Tariff 01: €', false)
            ->assertDontSee('Tariff 08: €', false);
    });

    it('serves llms.txt in English on the Greek site too', function () {
        $this->withCookie('locale', 'el')
            ->get('/llms.txt')
            ->assertOk()
            ->assertSee('## Current prices (November 2026)', false)
            ->assertDontSee('Νοέμβριος');
    });
});

<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

it('prices the chosen month on the 31st', function () {
    seedEacPrices();
    $this->travelTo(Carbon::parse('2026-03-31 12:00', 'Asia/Nicosia'));

    $this->post('/en', [
        'tariff' => '01',
        'consumption' => 600,
        'period' => '2026-02',
        'include-fixed' => 1,
    ])->assertOk()->assertSee('€55.20');
});

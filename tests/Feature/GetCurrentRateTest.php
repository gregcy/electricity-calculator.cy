<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('answers 503 with a JSON error when there is no tariff data', function () {
    $this->getJson('/api/getCurrentRate?tariffCode=01')
        ->assertStatus(503)
        ->assertExactJson(['error' => 'No tariff data is available yet.']);
});

<?php

use App\Models\Cost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

it('saves a cost with only the fields the model fills', function () {
    $user = User::factory()->create();

    $cost = Cost::create([
        'user_id' => $user->id,
        'start_date' => '2025-01-01',
        'name' => 'Public Service Obligation',
        'value' => 0.00051,
        'source_name' => 'EAC - Public Service Obligations',
    ]);

    expect($cost->exists)->toBeTrue()
        ->and(Schema::hasColumn('costs', 'public_service_obligation'))->toBeFalse();
});

it('drops the stray column only where it exists, as on production', function () {
    $migration = require database_path('migrations/2026_12_16_080931_drop_public_service_obligation_from_costs.php');

    expect(Schema::hasColumn('costs', 'public_service_obligation'))->toBeFalse();

    $migration->up();

    expect(Schema::hasColumn('costs', 'public_service_obligation'))->toBeFalse();
});

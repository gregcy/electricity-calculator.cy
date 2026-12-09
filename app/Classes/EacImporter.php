<?php

namespace App\Classes;

use App\Models\Adjustment;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

/**
 * Fetches EAC's fuel adjustment page and saves its months as bimonthly,
 * low voltage adjustments.
 *
 * @phpstan-import-type AdjustmentRow from EacAdjustmentParser
 */
class EacImporter
{
    public function __construct(private EacAdjustmentParser $parser) {}

    /**
     * @return array{adjustments: list<AdjustmentRow>, rejected: list<string>}
     */
    public function importAdjustmentData(): array
    {
        $html = Http::timeout(30)
            ->get(Config::get('app.eac_adjustment_url'))
            ->throw()
            ->body();

        return $this->parser->parse($html, now());
    }

    /**
     * @param  list<AdjustmentRow>  $adjustments
     * @return int The number of records created.
     */
    public function saveAdjustmentData(array $adjustments): int
    {
        $created = 0;
        $adjustmentUrl = Config::get('app.eac_adjustment_url');

        foreach ($adjustments as $adjustment) {
            $record = Adjustment::updateOrCreate(
                [
                    'start_date' => $adjustment['start_date'],
                    'end_date' => $adjustment['end_date'],
                    'consumer_type' => 'Bi-Monthly',
                    'voltage_type' => 'LOW',
                ],
                [
                    'user_id' => 1,
                    'weighted_average_fuel_price' => $adjustment['weighted_average_fuel_price'],
                    'fuel_adjustment_coefficient' => $adjustment['fuel_adjustment_coefficient'],
                    'total' => $adjustment['total'],
                    'fuel' => $adjustment['fuel'],
                    'co2_emissions' => $adjustment['co2_emissions'],
                    'cosmos' => $adjustment['cosmos'],
                    'revised_fuel_adjustment_price' => $adjustment['revised_fuel_adjustment_price'],
                    'source' => $adjustmentUrl,
                    'source_name' => 'EAC - Fuel Price Adjustment',
                ]
            );

            if ($record->wasRecentlyCreated) {
                $created++;
            }
        }

        return $created;
    }
}

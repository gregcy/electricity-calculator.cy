<?php

namespace App\Http\Controllers;

use App\Http\Concerns\NormalizesBooleanStrings;
use App\Traits\EACTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * EAC Get Current Rate Controller
 * {@inheritdoc}
 */
class GetCurrentRate extends Controller
{
    use EACTrait;
    use NormalizesBooleanStrings;

    /**
     * Display the current EAC rate in Json format for API.
     */
    public function index(Request $request): JsonResponse
    {
        $this->normalizeBooleanStrings($request, ['creditUnits']);

        try {
            $request->validate(
                [
                    'tariffCode' => [Rule::in(['01', '02', '08'])],
                    'unitsConsumed' => 'numeric|gte:0',
                    'creditUnits' => 'boolean',
                ]
            );
        } catch (ValidationException $e) {
            return response()->json(['error' => $e->getMessage()], 400);
        }
        $tariffCode = $request->input('tariffCode', '01');
        $creditUnits = (bool) $request->input('creditUnits', 0);

        $latestDataDate = $this->getCurrentValidPeriod();

        if ($latestDataDate === null) {
            return response()->json(['error' => 'No tariff data is available yet.'], 503);
        }

        $hour = now('Europe/Nicosia')->hour;
        $economyHour = $hour < 9 || $hour >= 23;

        $cost = $this->unitRateCosts(
            $tariffCode,
            $creditUnits,
            $economyHour,
            $this->periodStart($latestDataDate)
        );

        if ($cost === null) {
            return response()->json(['error' => "No tariff data is available for tariff {$tariffCode} yet."], 503);
        }

        $cost = $this->formatCostsAPI($cost);
        $total = $cost['total'];
        unset($cost['total']);

        return response()->json(
            ['measurement' => '€/kWh', 'total' => $total, 'breakdown' => $cost],
            200
        );
    }
}

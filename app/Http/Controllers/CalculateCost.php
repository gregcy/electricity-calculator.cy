<?php

namespace App\Http\Controllers;

use App\Http\Requests\CalculateCostApiRequest;
use App\Traits\EACTrait;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/calculateCost: the cost of one electricity bill, worked out by the
 * same code as the web calculator.
 */
class CalculateCost extends Controller
{
    use EACTrait;

    public function index(CalculateCostApiRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $tariffCode = $validated['tariffCode'];
        $period = $validated['period'];
        $includeFixed = (bool) $validated['includeFixed'];

        if (! $this->hasTariff($tariffCode, $this->periodStart($period))) {
            return response()->json(['error' => "No tariff data is available for tariff {$tariffCode} yet."], 503);
        }

        $inputs = $tariffCode === '02'
            ? [
                'consumptionStandard' => (float) ($validated['consumptionStandard'] ?? 0),
                'consumptionEconomy' => (float) ($validated['consumptionEconomy'] ?? 0),
            ]
            : [
                'consumption' => (float) $validated['consumption'],
                'returned' => (float) ($validated['returned'] ?? 0),
            ];

        $costs = $this->calculateBill(
            $tariffCode,
            $inputs['consumption'] ?? 0,
            $inputs['returned'] ?? 0,
            $inputs['consumptionStandard'] ?? 0,
            $inputs['consumptionEconomy'] ?? 0,
            $includeFixed,
            $period
        );

        return response()->json([
            'tariffCode' => $tariffCode,
            'period' => $period,
            'currency' => 'EUR',
            'includesFixedCharges' => $includeFixed,
            ...$inputs,
            ...$this->formatCostsBill($costs),
        ]);
    }
}

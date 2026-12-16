<?php

namespace App\Http\Controllers;

use App\Http\Requests\CalculateCostRequest;
use App\Traits\EACTrait;
use Illuminate\View\View;
use NumberFormatter;

/**
 * Caclculator Controller
 * {@inheritdoc}
 */
class CalculatorController extends Controller
{
    use EACTrait;

    /**
     * Display the elctricity cost calculator.
     */
    public function index(): View
    {
        return view('calculator.page', [
            'periods' => $this->getValidPeriods(),
        ]);
    }

    public function calculate(CalculateCostRequest $request): View
    {
        $validated = $request->validated();

        $values = [
            'tariff' => $validated['tariff'],
            'consumption' => $validated['consumption'] ?? 0,
            'credit-amount' => $validated['credit-amount'] ?? 0,
            'consumption-standard' => $validated['consumption-standard'] ?? 0,
            'consumption-economy' => $validated['consumption-economy'] ?? 0,
            'include-fixed' => $validated['include-fixed'] ?? 0,
            'date-start' => $this->periodStart($validated['period']),
            'date-end' => $this->periodStart($validated['period']),
            'period' => $validated['period'],
        ];

        $cost = $this->calculateBill(
            $values['tariff'],
            (float) $values['consumption'],
            (float) $values['credit-amount'],
            (float) $values['consumption-standard'],
            (float) $values['consumption-economy'],
            (bool) $values['include-fixed'],
            $values['period']
        );
        $sources = $cost->getSourceList();
        $formattedCost = $this->formatCostsCalculator($cost);
        $currencyFormatter = numfmt_create('en', NumberFormatter::CURRENCY);
        foreach ($formattedCost as $key => $value) {
            if (isset($value->value)) {
                $formattedCost[$key]->value = numfmt_format_currency(
                    $currencyFormatter,
                    $value->value,
                    'EUR'
                );
            }
        }
        $vat_rate = $this->getVatRate(
            $values['date-start'],
            $values['date-end'],
            $validated['tariff']
        );
        $vat_rate = number_format($vat_rate->value * 100, 0, '.', '');

        return view(
            'calculator.page',
            [
                'cost' => $formattedCost,
                'values' => $values,
                'vat_rate' => $vat_rate,
                'sources' => $sources,
                'periods' => $this->getValidPeriods(),
            ]
        );
    }
}

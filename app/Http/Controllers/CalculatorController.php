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
            'date-start' => date_create_from_format(
                'Y-m',
                $validated['period']
            )
            ?? date_create('now'),
            'date-end' => date_create_from_format(
                'Y-m',
                $validated['period']
            )
            ?? date_create('now'),
            'period' => $validated['period'],
        ];

        if ($validated['tariff'] == '01') {
            $cost = $this->calculateEACCost01(
                $values['consumption'],
                $values['credit-amount'],
                $values['include-fixed'],
                $values['date-start'],
                $values['date-end']
            );
        } elseif ($validated['tariff'] == '02') {
            $cost = $this->calculateEACCost02(
                $values['consumption-standard'],
                $values['consumption-economy'],
                $values['include-fixed'],
                $values['date-start'],
                $values['date-end']
            );
        } elseif ($validated['tariff'] == '08') {
            $cost = $this->calculateEACCost08(
                $values['consumption'],
                $values['credit-amount'],
                $values['include-fixed'],
                $values['date-start'],
                $values['date-end']
            );
        }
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

<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The calculator form: tariff 01 (single rate), 02 (two rate) or 08 (vulnerable customers).
 */
class CalculateCostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'tariff' => 'required|in:01,02,08',
            'consumption' => 'nullable|numeric|gte:0',
            'credit-amount' => 'nullable|numeric|gte:0',
            'consumption-standard' => 'nullable|numeric|gte:0',
            'consumption-economy' => 'nullable|numeric|gte:0',
            'period' => 'required|date_format:Y-m',
            'include-fixed' => 'nullable|boolean',
        ];
    }

    /**
     * One message per field, whichever rule failed: each says what to enter.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        $fieldMessages = [
            'tariff' => __('Choose a tariff from the list.'),
            'consumption' => __('Enter your consumption in kWh, as a number of 0 or more.'),
            'credit-amount' => __('Enter the returned solar power in kWh, as a number of 0 or more.'),
            'consumption-standard' => __('Enter your consumption during the standard period in kWh, as a number of 0 or more.'),
            'consumption-economy' => __('Enter your consumption during the economy period in kWh, as a number of 0 or more.'),
            'period' => __('Choose the month your bill was issued.'),
            'include-fixed' => __('Tick the box to include fixed costs, or leave it empty.'),
        ];

        $messages = [];
        foreach ($fieldMessages as $field => $message) {
            $messages[$field.'.*'] = $message;
        }

        return $messages;
    }
}

<?php

namespace App\Http\Requests;

use App\Http\Concerns\NormalizesBooleanStrings;
use App\Traits\EACTrait;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/**
 * GET /api/calculateCost: a bill for one period. Defaults: tariff 01, the
 * latest month with data, fixed charges included. Errors answer 400 with
 * {"error": "..."}, worded so an agent can fix its call.
 */
class CalculateCostApiRequest extends FormRequest
{
    use EACTrait;
    use NormalizesBooleanStrings;

    private const PARAMETERS = [
        'tariffCode',
        'consumption',
        'returned',
        'consumptionStandard',
        'consumptionEconomy',
        'period',
        'includeFixed',
    ];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->rejectUnknownParameters();

        $defaults = [];
        if (! $this->has('tariffCode')) {
            $defaults['tariffCode'] = '01';
        }
        if (! $this->has('period')) {
            $defaults['period'] = $this->getCurrentValidPeriod();
        }
        if (! $this->has('includeFixed')) {
            $defaults['includeFixed'] = true;
        }
        $this->merge($defaults);

        $this->normalizeBooleanStrings($this, ['includeFixed']);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $tariffCode = $this->input('tariffCode');
        $isSingleRate = in_array($tariffCode, ['01', '08'], true);

        return [
            'tariffCode' => ['required', Rule::in(['01', '02', '08'])],
            'consumption' => [Rule::requiredIf($isSingleRate), 'prohibited_if:tariffCode,02', 'numeric', 'gte:0', 'lte:1000000'],
            'returned' => ['prohibited_if:tariffCode,02', 'numeric', 'gte:0', 'lte:1000000'],
            'consumptionStandard' => [
                Rule::requiredIf($tariffCode === '02' && ! $this->filled('consumptionEconomy')),
                'prohibited_unless:tariffCode,02',
                'numeric',
                'gte:0',
                'lte:1000000',
            ],
            'consumptionEconomy' => [
                Rule::requiredIf($tariffCode === '02' && ! $this->filled('consumptionStandard')),
                'prohibited_unless:tariffCode,02',
                'numeric',
                'gte:0',
                'lte:1000000',
            ],
            'period' => ['required', Rule::in(array_keys($this->getValidPeriods()))],
            'includeFixed' => ['boolean'],
        ];
    }

    /**
     * One message per field, whichever rule failed.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        $periods = array_keys($this->getValidPeriods());
        $twoRate = 'For tariff 02 give consumptionStandard and/or consumptionEconomy in kWh (numbers from 0 to 1000000); they are not used for 01 or 08.';

        $fieldMessages = [
            'tariffCode' => 'tariffCode must be 01, 02 or 08.',
            'consumption' => "consumption is the bill's kWh from the grid, a number from 0 to 1000000 (use a dot for decimals); it is required for tariffs 01 and 08 and not used for 02. ".$twoRate,
            'returned' => 'returned is the kWh your solar panels exported, a number from 0 to 1000000; it is not used for tariff 02.',
            'consumptionStandard' => $twoRate,
            'consumptionEconomy' => $twoRate,
            'period' => 'period must be a month with data, as YYYY-MM, from '.($periods[0] ?? '').' to '.(end($periods) ?: '').'.',
            'includeFixed' => 'includeFixed must be true or false.',
        ];

        $messages = [];
        foreach ($fieldMessages as $field => $message) {
            $messages[$field.'.*'] = $message;
        }

        return $messages;
    }

    /**
     * A guessed parameter name would otherwise be ignored and give a believable
     * wrong bill. With no data at all, validation answers 503 as usual.
     */
    private function rejectUnknownParameters(): void
    {
        $unknown = array_diff(array_keys($this->query()), self::PARAMETERS);

        if ($unknown === [] || $this->getCurrentValidPeriod() === null) {
            return;
        }

        throw new HttpResponseException(response()->json([
            'error' => 'Unknown parameter: '.implode(', ', $unknown).'. Valid parameters are '.implode(', ', self::PARAMETERS).'.',
        ], 400));
    }

    protected function failedValidation(Validator $validator): void
    {
        if ($this->getCurrentValidPeriod() === null) {
            throw new HttpResponseException(response()->json(['error' => 'No tariff data is available yet.'], 503));
        }

        throw new HttpResponseException(response()->json(['error' => $validator->errors()->first()], 400));
    }
}

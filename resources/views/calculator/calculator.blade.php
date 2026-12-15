<div class="p-5">
    <form id="eac-calculator" class="mb-2" method="POST" action="{{ route('calculator.calculate',['lang' => app()->getLocale()]) }}#results">
        @csrf
        @if ($errors->any())
            @php
                $fieldIds = ['tariff' => 'tariff-select'];
            @endphp
            <div id="error-summary" tabindex="-1" role="region" aria-labelledby="error-summary-title"
                 class="mt-4 rounded-md border-2 border-red-700 bg-white p-4 focus:outline-2 focus:outline-offset-2 focus:outline-red-700 dark:border-red-400 dark:bg-night-900 dark:focus:outline-red-400">
                <h2 id="error-summary-title" class="font-bold">{{ __('Fix these to calculate your cost:') }}</h2>
                <ul class="mt-2 list-disc pl-5">
                    @foreach ($errors->keys() as $field)
                        <li><a href="#{{ $fieldIds[$field] ?? $field }}" class="underline text-red-700 dark:text-red-300">{{ $errors->first($field) }}</a></li>
                    @endforeach
                </ul>
            </div>
            <script>
                document.getElementById('error-summary').focus();
            </script>
        @endif
        <fieldset class="py-4 w-full">
            <label for="tariff-select" id="tariff" class="text-lg font-medium pr-2 w-full block md:inline-block md:w-24">{{ __('Tariff') }}:</label>
            <select id="tariff-select" name="tariff" @error('tariff') aria-invalid="true" aria-describedby="tariff-error" @enderror
                class="inline-block grow border-gray-500 focus:border-indigo-500 focus:ring-3 focus:ring-indigo-200 focus:ring-opacity-50 dark:bg-night-700 dark:border-night-400 dark:text-night-100 dark:placeholder-night-300 dark:focus:border-night-link dark:focus:ring-night-link/40 aria-invalid:border-red-700 dark:aria-invalid:border-red-400 rounded-md shadow-md w-full md:w-[340px]">
                @php
                    $options = [
                        '01' => __('01 - Single Rate Domestic Use'),
                        '02' => __('02 - Two Rate Domestic Use'),
                        '08' => __('08 - Special for Vulnerable Customers'),
                    ];
                    $selectedValue = old('tariff', $values['tariff'] ?? '01');
                @endphp

                @foreach($options as $value => $label)
                    <option value="{{ $value }}" @if($selectedValue == $value) selected @endif>{{ $label }}</option>
                @endforeach
            </select>
            <label for="period" class="text-lg font-medium pr-2 pl-2 mt-4 w-full block md:inline md:w-auto">{{ __('Month') }}:</label>
            <select id="period" name="period" @error('period') aria-invalid="true" aria-describedby="period-error" @enderror
                class="inline-block grow border-gray-500 focus:border-indigo-500 focus:ring-3 focus:ring-indigo-200 focus:ring-opacity-50 dark:bg-night-700 dark:border-night-400 dark:text-night-100 dark:placeholder-night-300 dark:focus:border-night-link dark:focus:ring-night-link/40 aria-invalid:border-red-700 dark:aria-invalid:border-red-400 rounded-md shadow-md w-full md:inline md:w-44">
                @php
                    $selectedValue = old('period', $values['period'] ?? array_key_last($periods));
                @endphp
  
                @foreach($periods as $value => $label)
                    <option value="{{ $value }}" @if($selectedValue == $value) selected @endif>{{ $label }}</option>
                @endforeach
            </select>
            <x-field-error for="tariff" />
            <x-field-error for="period" />
        </fieldset>
        @php
            $selectedTariff = old('tariff', $values['tariff'] ?? '01');
            $isTwoRate = $selectedTariff === '02';
        @endphp
        <fieldset id="tariff01" class="{{ $isTwoRate ? 'hidden' : 'block' }}" @disabled($isTwoRate)>
            <div class="w-full">
                    <label for="consumption" class="text-lg font-medium pr-20 w-full block md:inline-block md:w-96">{{ __('Consumption') }} (kWh):</label>
                <input id="consumption" type="number" name="consumption" @error('consumption') aria-invalid="true" aria-describedby="consumption-error" @enderror step="0.01" min="0" placeholder="0" value="{{ old('consumption', $values['consumption'] ?? 0) }}"
                class="inline-block grow border-gray-500 focus:border-indigo-500 focus:ring-3 focus:ring-indigo-200 focus:ring-opacity-50 dark:bg-night-700 dark:border-night-400 dark:text-night-100 dark:placeholder-night-300 dark:focus:border-night-link dark:focus:ring-night-link/40 aria-invalid:border-red-700 dark:aria-invalid:border-red-400 rounded-md shadow-md w-full md:w-[311px]">
                <x-field-error for="consumption" class="md:ml-96" />
            </div>
            <div class="w-full py-4">
                    <label for="credit-amount" class="text-lg font-medium pr-4 w-full block md:inline-block md:w-96">{{ __('Returned Solar Power') }} (kWh):</label>
                <input id="credit-amount" type="number" name="credit-amount" @error('credit-amount') aria-invalid="true" aria-describedby="credit-amount-error" @enderror step="0.01" min="0" placeholder="0" value="{{ old('credit-amount', $values['credit-amount'] ?? 0) }}"
                class="inline-block grow border-gray-500 focus:border-indigo-500 focus:ring-3 focus:ring-indigo-200 focus:ring-opacity-50 dark:bg-night-700 dark:border-night-400 dark:text-night-100 dark:placeholder-night-300 dark:focus:border-night-link dark:focus:ring-night-link/40 aria-invalid:border-red-700 dark:aria-invalid:border-red-400 rounded-md shadow-md w-full md:w-[311px]">
                <x-field-error for="credit-amount" class="md:ml-96" />
            </div>
        </fieldset>
        <fieldset id="tariff02" class="{{ $isTwoRate ? 'block' : 'hidden' }}" @disabled(! $isTwoRate)>
            <div class="w-full">
                    <label for="consumption-standard" class="text-lg font-medium pr-5 w-full block md:inline-block md:w-[495px]">{{ __('Consumption During Standard Period') }} 09:00-23:00 (kWh):</label>
                <input id="consumption-standard" type="number" name="consumption-standard" @error('consumption-standard') aria-invalid="true" aria-describedby="consumption-standard-error" @enderror step="0.01" min="0" placeholder="0" value="{{ old('consumption-standard', $values['consumption-standard'] ?? 0) }}"
                class="inline-block grow border-gray-500 focus:border-indigo-500 focus:ring-3 focus:ring-indigo-200 focus:ring-opacity-50 dark:bg-night-700 dark:border-night-400 dark:text-night-100 dark:placeholder-night-300 dark:focus:border-night-link dark:focus:ring-night-link/40 aria-invalid:border-red-700 dark:aria-invalid:border-red-400 rounded-md shadow-md w-full md:w-[200px]">
                <x-field-error for="consumption-standard" class="md:ml-[495px]" />
            </div>
            <div class="w-full py-4">
                    <label for="consumption-economy" class="text-lg font-medium pr-4 w-full block md:inline-block md:w-[495px]">{{ __('Consumption During Economy Period') }} 23:00-09:00 (kWh):</label>
                <input id="consumption-economy" type="number" name="consumption-economy" @error('consumption-economy') aria-invalid="true" aria-describedby="consumption-economy-error" @enderror step="0.01" min="0" placeholder="0" value="{{ old('consumption-economy', $values['consumption-economy'] ?? 0) }}"
                class="inline-block grow border-gray-500 focus:border-indigo-500 focus:ring-3 focus:ring-indigo-200 focus:ring-opacity-50 dark:bg-night-700 dark:border-night-400 dark:text-night-100 dark:placeholder-night-300 dark:focus:border-night-link dark:focus:ring-night-link/40 aria-invalid:border-red-700 dark:aria-invalid:border-red-400 rounded-md shadow-md w-full md:w-[200px]">
                <x-field-error for="consumption-economy" class="md:ml-[495px]" />
            </div>
        </fieldset>
        <fieldset class="py-1">
            <label for="include-fixed" class="text-lg font-medium pr-4 inline-block">{{ __("Include Fixed Costs") }}:</label>
            <input id="include-fixed" type="checkbox" name="include-fixed" @error('include-fixed') aria-invalid="true" aria-describedby="include-fixed-error" @enderror value="1" @if(old('include-fixed', $values['include-fixed'] ?? 1)) checked @endif
            class="inline-block grow border-gray-500 focus:border-indigo-500 focus:ring-3 focus:ring-indigo-200 focus:ring-opacity-50 dark:bg-night-700 dark:border-night-400 dark:text-night-100 dark:placeholder-night-300 dark:focus:border-night-link dark:focus:ring-night-link/40 aria-invalid:border-red-700 dark:aria-invalid:border-red-400 dark:checked:bg-blue-500 dark:checked:border-transparent shadow-md">
            <x-field-error for="include-fixed" />
        </fieldset>
        <x-primary-button class="mt-4">{{ __('Calculate') }}</x-primary-button>
    </form>
    <script type="module">
            const tour = introJs();
            tour.setOptions({
                nextLabel: '{{ __('Next') }}',
                prevLabel: '{{ __('Back') }}',
                doneLabel: '{{ __('Done') }}',
                steps: [
                    {
                        element: document.querySelector('#tariff-select'),
                        title: '{{ __('Tariff') }}',
                        intro: '{{ __('The tariff is in the top left corner of your bill') }}: <br/><img src="{{ __('/images/EAC-Tariff-en.png') }}" alt="{{ __('Top left corner of a bill, with the tariff code') }}" class="mt-4"/>'
                    },
                    {
                        title: '{{ __('Month') }}',
                        element: document.querySelector('#period'),
                        intro: '{{ __('Select the month your bill was issued. This is the second date of the period') }}:<br/><img src="{{ __('/images/EAC-Period-en.png') }}" alt="{{ __('Billing period on a bill') }}"/>'
                    },
                    {
                        title: '{{ __('Consumption') }}',
                        element: document.querySelector('#consumption'),
                        intro: '{{ __('Consumption is on the left hand side of the bill under the Meter Readings (kWh) heading.  If you have solar panels you should input the third number on the IMP line. Without Solar Panels you should input the Total Consumption') }}:<br/><img src="{{ __('/images/EAC-Consumption-en.png') }}" alt="{{ __('Meter Readings section of a bill, with the IMP line') }}"/>'
                    },
                    {
                        title: '{{ __('Returned Solar Power') }}',
                        element: document.querySelector('#credit-amount'),
                        intro: '{{ __('Your total returned power is the sum of credit units brought forward and the third number on the EXP line') }}:<br/><img src="{{ __('/images/EAC-Credit-en.png') }}" alt="{{ __('Meter Readings section of a bill, with the EXP line and the credit units brought forward') }}"/>'
                    },
                    {
                        title: '{{ __('Include Fixed Costs') }}',
                        element: document.querySelector('#include-fixed'),
                        intro: '{{ __('Select to include the fixed costs charged by EAC in the calculation') }}'
                    },
                ]
            });
            document.querySelector('#tour').addEventListener('click', () => {
                tour.start();
            });
        </script>
    <button type="button" id="tour" class="cursor-pointer mt-4 text-left rounded-md focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-blue-700 dark:focus-visible:outline-night-link">
        <span aria-hidden="true" class="font-bold text-white bg-blue-700 dark:bg-night-link dark:text-night-900 inline-block py-1 px-3 rounded-full text-xl shadow-md ml-0 mb-2 md:mb-0 leading-none">?</span>
        <span class="text-lg text-blue-700 dark:text-night-link font-bold underline pl-2">{{ __('How to use the Calculator') }}</span>
    </button>
</div>
<script>
    const selectElement = document.getElementById('tariff-select');
    const tariff01 = document.getElementById('tariff01');
    const tariff02 = document.getElementById('tariff02');
    selectElement.addEventListener('change', function() {
        const isTwoRate = selectElement.value === '02';
        tariff01.classList.toggle('hidden', isTwoRate);
        tariff01.classList.toggle('block', !isTwoRate);
        tariff01.disabled = isTwoRate;
        tariff02.classList.toggle('hidden', !isTwoRate);
        tariff02.classList.toggle('block', isTwoRate);
        tariff02.disabled = !isTwoRate;
    });
</script>

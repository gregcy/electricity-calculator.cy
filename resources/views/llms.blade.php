@php
    $price = fn (float $rate): string => '€'.number_format($rate, 4);
    $rates = $current['rates'] ?? [];
@endphp
# Cyprus Electricity Calculator

> Works out what electricity costs in Cyprus from the Electricity Authority of Cyprus (EAC) tariffs: today's price per kWh, and the cost of a whole bill through a free JSON API. Not affiliated with EAC.

@if ($current === null)
## Current prices

Prices are not available yet.
@else
## Current prices ({{ $periodLabel }})

Per kWh, including every charge and VAT, for bills issued in {{ $periodLabel }}. Fixed meter-reading and supply charges are not included.

@isset($rates['01'])
- Tariff 01: {{ $price($rates['01']['full']) }} per kWh; {{ $price($rates['01']['withCredits']) }} per kWh covered by solar credits
@endisset
@isset($rates['02'])
- Tariff 02: {{ $price($rates['02']['standard']) }} per kWh standard; {{ $price($rates['02']['economy']) }} per kWh economy
@endisset
@isset($rates['08'])
- Tariff 08: {{ $price($rates['08']['full']) }} per kWh
@endisset
@isset($rates['08'])

No price with credits is given for tariff 08: net metering on tariff 08 is charged by the size of the solar system, not per kWh (€28.97 per kW in 2019, CERA decision 16/2019; it may have changed since).
@endisset
@endif

## Which tariff

- 01: single-rate domestic. Most homes.
- 02: two-rate domestic, for meters that record standard and economy periods separately. Cyprus time: standard 09:00-23:00, economy 23:00-09:00.
- 08: vulnerable customers (the special tariff for eligible households).

## Calculate a bill

Use `GET https://electricity-calculator.cy/api/calculateCost`. An EAC bill normally covers two months: pass the bill's kWh and the month the bill was issued.

- `consumption`: kWh taken from the grid (tariffs 01 and 08). Use a dot for decimals.
- `returned`: kWh exported by solar panels under net metering (tariffs 01 and 08; on tariff 08 the result leaves out the charge per kW of solar panels, so the real bill is probably higher). If `returned` is more than `consumption`, only the kWh up to `consumption` lower the bill; the answer does not mention the rest.
- `consumptionStandard`, `consumptionEconomy`: kWh in each period (tariff 02).
- `period`: the month the bill was issued, `YYYY-MM`. Defaults to the latest month with data.
- `includeFixed`: include the fixed meter-reading and supply charges, `true` (default) or `false`.

The answer is JSON with `total` in euro and a `breakdown`. A 400 answer's `error` says how to fix the request.

Examples:

- 600 kWh on tariff 01: https://electricity-calculator.cy/api/calculateCost?tariffCode=01&consumption=600
- 600 kWh with 200 kWh returned by solar panels: https://electricity-calculator.cy/api/calculateCost?tariffCode=01&consumption=600&returned=200
- Tariff 02, 400 kWh standard and 200 kWh economy: https://electricity-calculator.cy/api/calculateCost?tariffCode=02&consumptionStandard=400&consumptionEconomy=200
- Today's price of one kWh on tariff 01: https://electricity-calculator.cy/api/getCurrentRate?tariffCode=01

## Common mistakes

These answer 400. Some fetch tools hide the error text, so check them first:

- `tariffCode=1`: use two digits, `01`, `02` or `08`.
- `consumption=600,5`: use a dot, `600.5`.
- `period=2026-1` or `period=November 2026`: use `YYYY-MM`, and only a month with data.
- `consumption` or `returned` on tariff 02: use `consumptionStandard` and `consumptionEconomy`.
- `consumptionStandard` or `consumptionEconomy` on tariff 01 or 08: use `consumption`.
- Any parameter not listed above, such as `solar` or `kwh`. Names are case-sensitive.

This one answers 200, so check it yourself: `returned` above `consumption` (see `returned` above).

## Today's price of one kWh

Use `GET https://electricity-calculator.cy/api/getCurrentRate`, with `tariffCode` and, for solar on tariff 01, `creditUnits=true`. The answer does not say what its price applies to:

- The month is the latest month with data{{ $periodLabel ? ", now {$periodLabel}" : '' }}.
- On tariff 02 it is the rate for the current hour in Cyprus, standard or economy (hours above). Both prices are under Current prices.
- `tariffCode=08&creditUnits=true` answers `total: 0`. That means "not available", not free electricity: net metering on that tariff is charged per kW of solar panels, not per kWh.
- EAC does not offer net metering on tariff 02 (customers must move to tariff 01), so `creditUnits` has no effect there: the answer is the full price.
- Unlike `calculateCost`, it ignores parameters it does not know and answers the normal price, so check the names.
- Fixed charges are not included.

## Links

- [OpenAPI specification](https://electricity-calculator.cy/api/openapi.json)
- [API documentation](https://electricity-calculator.cy/api)
- [Calculator in English](https://electricity-calculator.cy/en/)
- [Calculator in Greek](https://electricity-calculator.cy/el/)

## Data

Fuel adjustments are imported from EAC twice a day. Tariffs and other charges are entered by hand when EAC changes them.

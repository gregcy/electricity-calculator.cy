# Agent-friendly API Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let AI assistants work out Cyprus electricity bills and current prices with a single GET: a new `/api/calculateCost`, a dynamic `/llms.txt`, `/api/openapi.json`, and today's price on the homepage.

**Architecture:** The bill and per-kWh logic stay in `App\Traits\EACTrait`. Two new methods (`calculateBill`, `unitRateCosts`) become the only entry points that the form, both API controllers, llms.txt and the homepage call, so the numbers can't drift apart. The new endpoint is a Form Request plus a thin controller, following the `GetCurrentRate` conventions (400 `{"error"}` and 503 when there is no data).

**Tech Stack:** Laravel 13 (Laravel 10 layout), Pest 4, Blade, `@redocly/cli`, Sail. All commands run through `vendor/bin/sail`.

**Spec:** `docs/specs/2026-12-16-agent-friendly-api-design.md`

## Global Constraints

- `GET /api/getCurrentRate` responses stay exactly the same for every request that works today (Greg's Home Assistant sends `tariffCode=01&creditUnits=0` and `…creditUnits=1`). The only allowed changes are the tariff-02 hour fix and accepting `true`/`false`.
- No new Composer or npm dependencies (`symfony/yaml` and `@redocly/cli` are already installed).
- Every user-facing string gets a Greek entry in `lang/el.json`. llms.txt is English only.
- The homepage keeps WCAG 2.2 AA in both themes (the existing `CalculatorAccessibilityTest` must still pass).
- Error bodies are `{"error": "<message>"}` with status 400. No data at all gives 503 `{"error": "No tariff data is available yet."}`.
- Bill amounts are in euro, rounded to 2 decimals via `EacCosts::calculateTotal(2)`/`calculateVat(2)`. Per-kWh rates use 6 decimals, as `formatCostsAPI` does.
- Booleans accept `true`, `false`, `1`, `0`.
- The period is a `YYYY-MM` key of `getValidPeriods()`, and its date is the first of that month.
- PHP: run `vendor/bin/sail bin pint --dirty --format agent` before each commit.

## Review Focus

1. **`tariffCode=1` (no leading zero)**: an agent drops the zero. Expect a 400 whose message says `01, 02 or 08`. Test in Task 4.
2. **`consumption=600,5`** (decimal comma) or `consumption=abc`: expect a 400 that names `consumption`. Test in Task 4.
3. **`period=2026-1` or `period=November 2026`**: expect a 400 that gives the earliest and latest valid `YYYY-MM`. Test in Task 4.
4. **The latest period has tariff 01 but no 08 (or no 02) row**: `getTariff()` is typed to return a `Tariff`, so a missing row throws. Both API endpoints answer 503 `{"error": "No tariff data is available for tariff 08 yet."}` for that tariff instead of a 500, and llms.txt and the homepage still render without it. Tests in Tasks 3, 4 and 6.
5. **Very large inputs** (`consumption=1000000`): expect a 200 with a finite total, not a 500. Test in Task 4.

---

### Task 0: Branch and tracking

- [ ] **Step 1:** `git switch -c agent-friendly-api`, then commit `docs/specs/2026-12-16-agent-friendly-api-design.md` and this plan: `git commit -m "Add the agent-friendly API design and plan"`.
- [ ] **Step 2:** In Plane (ELEC, module "Agent-friendly API"), create one work item per task 1–7, assigned to `claude`. Move each to In Progress when its task starts and to Done when its tests pass and it is committed.

---

### Task 1: Price factories and characterization tests for the calculation

**Files:**
- Create: `database/factories/TariffFactory.php`, `database/factories/CostFactory.php`, `database/factories/AdjustmentFactory.php`
- Modify: `tests/Pest.php` (add the global helper `seedEacPrices()`)
- Test: `tests/Feature/EacCalculationTest.php`

**Interfaces:**
- Produces: `seedEacPrices(): void`. It creates user id 1 and, from 2026-01-01 with no end date, tariffs `01`, `02` and `08` with the values below; `VAT` 0.19 (`code` null); `Public Service Obligation` 0.00051; `RES and ES Fund` 0.005. It also creates one `Adjustment` per month for 2026-01 to 2026-11 (first to last day of the month, `revised_fuel_adjustment_price` null), with `total = 0.09 + month/1000` (so February is 0.092 and November 0.101), which lets tests tell months apart. The latest valid period is therefore `2026-11`.
- Produces factory states: `Tariff::factory()->singleRate()|twoRate()|vulnerable()`, `Cost::factory()->vat()|publicServiceObligation()|resEsFund()`, `Adjustment::factory()->forMonth(string $yearMonth, float $total)`.

Tariff values (`recurring_meter_reading` 0.98 and `recurring_supply_charge` 3.95 for all three):

| code | energy normal | energy reduced | network normal | network reduced | ancillary normal | ancillary reduced |
|---|---|---|---|---|---|---|
| 01 | 0.1789 | — | 0.0393 | — | 0.0070 | — |
| 02 | 0.1909 | 0.1239 | 0.0429 | 0.0170 | 0.0070 | 0.0070 |
| 08 | 0.1500 | — | 0.0393 | — | 0.0070 | — |

`calculateEACCost08` doesn't use `energy_charge_normal`. It prices energy from the subsidy columns in three bands (up to 1,000 kWh, 1,000–2,000, over 2,000 of consumption minus returned), with a supply charge for each band. So tariff 08 gets `energy_charge_subsidy_first/second/third` = 0.1300 / 0.1500 / 0.1789 and `supply_subsidy_first/second/third` = 2.00 / 3.00 / 3.95. For 01 and 02 the subsidy columns are 0. `source` is `https://example.test` and `source_name` is `Test source`.

- [ ] **Step 1: Write the tests in `tests/Feature/EacCalculationTest.php`**

Use a small anonymous class (`new class { use \App\Traits\EACTrait; }`) to call the trait, with `seedEacPrices()` in `beforeEach`. The date is `new DateTime('2026-11-01')` for start and end.

- `it('prices 600 kWh on tariff 01 with fixed charges')`: assert `calculateTotal(2)` is `242.14` (VAT 38.18), and the parts are `electricityGeneration` 107.34, `networkUsage` 23.58, `ancillaryServices` 4.2, `fuelAdjustment` 60.6 (600 × 0.101), `publicServiceObligation` 0.306 and `resEsFund` 3.0. Hand-check the total against these parts before fixing it, because it is the one value worked out by hand (VAT is 0.19 × the sum of every part except `resEsFund`).
- Golden-master cases. Run each once against the current code, paste the printed `calculateTotal(2)` and `calculateVat(2)` into the assertion, and name the test after its inputs:
  - 01: `(600, 200, true)`, `(600, 800, true)`, `(600, 0, false)`
  - 02: `(400, 200, true)`, `(0, 300, false)`
  - 08 (one case per band, plus credits): `(600, 0, true)`, `(1500, 0, true)`, `(2500, 0, true)`, `(600, 200, true)`

- [ ] **Step 2: Run and check they fail only because there are no factories yet**

Run: `vendor/bin/sail artisan test --compact tests/Feature/EacCalculationTest.php`
Expected: FAIL (`Class "Database\Factories\TariffFactory" not found` or similar).

- [ ] **Step 3: Write the three factories and `seedEacPrices()` with the values above**

- [ ] **Step 4: Run the tests, fill in the golden values and run again**

Expected: PASS. If the hand-checked 01 total isn't 242.14, stop and report it rather than changing the expected value: either the hand arithmetic or the code is wrong.

- [ ] **Step 5: Commit**: `git commit -m "Add price factories and pin today's calculation results"`

---

### Task 2: One bill entry point, and the first-of-month fix for the form

**Files:**
- Modify: `app/Traits/EACTrait.php` (add two methods), `app/Http/Controllers/CalculatorController.php:28-79`
- Test: `tests/Feature/EacCalculationTest.php`, `tests/Feature/CalculatorBillTest.php`

**Interfaces:**
- Produces: `EACTrait::periodStart(string $period): DateTime`, which returns the first of the `Y-m` month at 00:00 (`DateTime::createFromFormat('!Y-m', $period)`).
- Produces: `EACTrait::calculateBill(string $tariffCode, float $consumption, float $returned, float $consumptionStandard, float $consumptionEconomy, bool $includeFixed, string $period): EacCosts`. It dispatches to `calculateEACCost01/08($consumption, $returned, …)` or `calculateEACCost02($consumptionStandard, $consumptionEconomy, …)`, using `periodStart($period)` as both dates.

- [ ] **Step 1: Write the failing tests**
  - In `EacCalculationTest`: `it('starts a period on the first of the month')`, checking that `periodStart('2026-02')->format('Y-m-d H:i:s')` is `2026-02-01 00:00:00`.
  - In `EacCalculationTest`: `it('bills through calculateBill the same as calling calculateEACCost01 directly')`, checking that the totals are equal for `('01', 600, 200, 0, 0, true, '2026-11')`.
  - In `CalculatorBillTest`: `it('prices the chosen month on the 31st')`. Use `seedEacPrices()` and `$this->travelTo(Carbon::parse('2026-03-31 12:00', 'Asia/Nicosia'))`. POST `/en` with `tariff=01, consumption=600, period=2026-02, include-fixed=1`, then assert the page shows the February fuel adjustment, €55.20 (600 × 0.092), formatted as the page formats currency. This is a regression guard. The old code reads the real clock (`date_create_from_format`), not `travelTo`, so it only fails before the fix when run on the 29th to 31st. The red step comes from the two tests above.

- [ ] **Step 2: Run them**: `vendor/bin/sail artisan test --compact --filter='first of the month|calculateBill|31st'`. Expected: the first two FAIL (undefined method). The 31st test may pass.

- [ ] **Step 3: Add the two trait methods and make `CalculatorController::calculate` use `calculateBill`**

Keep `$values['date-start']`/`['date-end']` (the view uses them), but set them from `periodStart()`.

- [ ] **Step 4: Run `tests/Feature/EacCalculationTest.php tests/Feature/CalculatorBillTest.php tests/Feature/CalculatorAccessibilityTest.php`**. Expected: PASS.

- [ ] **Step 5: Commit**: `git commit -m "Price the chosen month on the form, through one calculateBill entry point"`

---

### Task 3: getCurrentRate fixes, a shared per-kWh helper, and one set of API routes

**Files:**
- Create: `app/Http/Concerns/NormalizesBooleanStrings.php`
- Modify: `app/Traits/EACTrait.php`, `app/Http/Controllers/GetCurrentRate.php`, `routes/web.php:17`
- Test: `tests/Feature/GetCurrentRateTest.php`

**Interfaces:**
- Produces: trait `App\Http\Concerns\NormalizesBooleanStrings` with `normalizeBooleanStrings(Request $request, array $keys): void`. It rewrites `'true'`/`'false'` (case-insensitive) to `true`/`false` for the given keys and leaves every other value alone.
- Produces: `EACTrait::hasTariff(string $tariffCode, DateTime $date): bool`, using the same date conditions as `getTariff()` with `->exists()`. Callers check it before calculating, instead of catching the type error a missing row causes.
- Produces: `EACTrait::unitRateCosts(string $tariffCode, bool $creditUnits, bool $economyHour, DateTime $date): ?EacCosts`. This is the per-kWh `EacCosts` that `GetCurrentRate` builds today: `(1,0)`/`(1,1)` for 01 and 08, and standard `(1,0)` or economy `(0,1)` for 02. It returns `null` when `hasTariff()` is false.
- Produces: `EACTrait::currentRates(): ?array`, shaped as `{period: string, rates: array<string, array<string, float>>}`. Its rates are `'01' => ['full' => …, 'withCredits' => …]`, `'08' => [same]` and `'02' => ['standard' => …, 'economy' => …]`. Each value is `formatCostsAPI(...)['total']`, and a tariff whose `unitRateCosts` is null is left out. It returns `null` when `getCurrentValidPeriod()` is null. The result is cached with `Cache::remember('current-rates', 3600, …)`.
- Produces: `saved` and `deleted` model events on `Tariff`, `Cost` and `Adjustment` (in each model's `booted()`) that call `Cache::forget('current-rates')`, so an EAC import or an admin edit shows up straight away.
- `GetCurrentRate` answers 503 `{"error": "No tariff data is available for tariff <code> yet."}` when `unitRateCosts` returns null. Before, that request was a 500.
- `GetCurrentRate` computes its economy hour as `now('Europe/Nicosia')->hour` outside 9–22.

- [ ] **Step 1: Write the failing tests in `GetCurrentRateTest.php`** (`seedEacPrices()` except for the existing 503 test)
  - `it('answers tariff 01 and 08 exactly as before', …)` with a dataset of `tariffCode` `01`/`08` × `creditUnits` `'0'`/`'1'`. Use `assertExactJson`. Get the golden JSON by calling the endpoint once before making any change, and paste it in. These four don't depend on the clock.
  - Tariff-02 goldens: the old endpoint reads the real clock (`date('H')`), not `travelTo`, so don't record them from the endpoint. Record the standard and economy JSON by building `['measurement' => '€/kWh', 'total' => …, 'breakdown' => …]` from `formatCostsAPI(calculateEACCost02(1, 0, false, …))` and `(0, 1, …)` for 2026-11-01, the way `GetCurrentRate` assembles it, and paste the printed values in.
  - `it('accepts creditUnits=true and false')`: these give the same JSON as `1` and `0`.
  - `it('uses the economy rate at 08:30 Cyprus time')`: `travelTo('2026-01-15 08:30 Asia/Nicosia')`, then assert the tariff-02 JSON equals the economy golden. Add `it('uses the standard rate at 09:30')` against the standard golden.
  - `it('answers 503 for a tariff with no data')`: delete the 08 tariff, then `tariffCode=08` gives 503 `{"error": "No tariff data is available for tariff 08 yet."}`.
  - `it('updates the cached current rates when prices change')`: call `currentRates()`, update November's `Adjustment` `total` to 0.2, then check that `currentRates()['rates']['01']['full']` has changed.
  - `it('serves the API only under /api, rate-limited')`: `/api/getCurrentRate` has the header `X-RateLimit-Limit: 60`, and `GET /getCurrentRate`'s `Content-Type` does not contain `application/json`.
  - `it('leaves out a tariff with no data from currentRates')`: delete the `08` tariff, then assert `currentRates()['rates']` has keys `01` and `02` only.

- [ ] **Step 2: Run**: `vendor/bin/sail artisan test --compact tests/Feature/GetCurrentRateTest.php`. Expected: the new tests FAIL (true/false, hour, route), and the goldens PASS.

- [ ] **Step 3: Implement**: add the concern, the three trait methods and the model events, rewrite `GetCurrentRate::index` on top of `unitRateCosts` (keeping the response building as it is), and delete `require __DIR__.'/api.php';` from `routes/web.php`.

- [ ] **Step 4: Run `GetCurrentRateTest.php`**. Expected: PASS, with the goldens unchanged.

- [ ] **Step 5: Commit**: `git commit -m "getCurrentRate: Cyprus hour, true/false booleans, one set of API routes"`

---

### Task 4: `GET /api/calculateCost`

**Files:**
- Create: `app/Http/Requests/CalculateCostApiRequest.php`, `app/Http/Controllers/CalculateCost.php`
- Modify: `routes/api.php`, `app/Traits/EACTrait.php` (add `formatCostsBill`)
- Test: `tests/Feature/CalculateCostTest.php`

**Interfaces:**
- Consumes: `calculateBill`, `getValidPeriods`, `getCurrentValidPeriod`, `NormalizesBooleanStrings`.
- Produces: `EACTrait::formatCostsBill(EacCosts $costs): array`. It returns `['total' => float, 'breakdown' => array<string, float>]`, with the same keys and zero-omission as `formatCostsAPI` and parts rounded to 2 decimals. `vat` is `calculateVat(2)` and `total` is `calculateTotal(2)`.
- Route: `Route::get('/calculateCost', [CalculateCost::class, 'index']);` in `routes/api.php`.

Request behaviour:
- In `prepareForValidation`, default `tariffCode` to `'01'`, `period` to `getCurrentValidPeriod()` and `includeFixed` to `true`, then normalize the boolean `includeFixed`.
- Rules:
  - `tariffCode` `in:01,02,08`.
  - `consumption` `numeric|gte:0`: required for 01/08 and prohibited for 02.
  - `returned` `numeric|gte:0`: prohibited for 02.
  - `consumptionStandard` and `consumptionEconomy` `numeric|gte:0`: prohibited for 01/08. For 02, at least one is required.
  - `period` `required|in:<keys of getValidPeriods()>`.
  - `includeFixed` `boolean`.
- In `failedValidation`, throw an `HttpResponseException`: a 503 with the no-data JSON if `getCurrentValidPeriod()` is null, otherwise a 400 with `{"error": $validator->errors()->first()}`.
- In the controller, if `hasTariff($tariffCode, periodStart($period))` is false, answer 503 `{"error": "No tariff data is available for tariff <code> yet."}`.
- Messages, one per field, worded so an agent can fix its call:
  - `tariffCode`: "tariffCode must be 01, 02 or 08."
  - `consumption`: "consumption is the bill's kWh from the grid, a number of 0 or more (use a dot for decimals); it is required for tariffs 01 and 08 and not used for 02."
  - `returned`: "returned is the kWh your solar panels exported, a number of 0 or more; it is not used for tariff 02."
  - `consumptionStandard` and `consumptionEconomy`: "For tariff 02 give consumptionStandard and/or consumptionEconomy in kWh (numbers of 0 or more); they are not used for 01 or 08."
  - `period`: "period must be a month with data, as YYYY-MM, from :first to :last." (the first and last keys of `getValidPeriods()`)
  - `includeFixed`: "includeFixed must be true or false."

Response 200: `tariffCode`, `period`, `currency: "EUR"`, `includesFixedCharges`, then the inputs that apply (`consumption` and `returned` for 01/08, `consumptionStandard` and `consumptionEconomy` for 02, as floats), then `total` and `breakdown` from `formatCostsBill`.

- [ ] **Step 1: Write the failing tests in `CalculateCostTest.php`** (`seedEacPrices()` in `beforeEach`)
  - `it('bills 600 kWh on tariff 01 for the latest month by default')`: 200, `total` 242.14, `period` `2026-11`, `includesFixedCharges` true, `breakdown.electricityGeneration` 107.34, `currency` `EUR`.
  - `it('matches the web form')`: dataset of the Task 1 cases. Assert `total` equals `calculateBill(...)->calculateTotal(2)`, and that POSTing the same inputs to `/en` shows the same total formatted.
  - `it('accepts includeFixed=false')`: the total equals `calculateBill('01', 600, 0, 0, 0, false, '2026-11')->calculateTotal(2)` and is lower than with fixed charges.
  - `it('bills an older period')`: `period=2026-02` gives `fuelAdjustment` 55.2.
  - Dataset of invalid requests, each giving 400 with an error containing the quoted text:
    - `tariffCode=1` → `01, 02 or 08`
    - `consumption=600,5` → `consumption`
    - `consumption=abc` → `consumption`
    - no consumption → `consumption`
    - `tariffCode=02&consumption=5` → `consumptionStandard`
    - `tariffCode=02` alone → `consumptionStandard`
    - `tariffCode=02&consumptionStandard=1&returned=5` → `returned`
    - `period=2026-1` → `2026-01 to 2026-11`
    - `period=November 2026` → `2026-01 to 2026-11`
    - `period=2027-01` → `2026-01 to 2026-11`
    - `includeFixed=maybe` → `includeFixed`
  - `it('handles a very large consumption')`: `consumption=1000000` gives 200 and an `is_finite` total.
  - `it('answers 503 when there is no data')`: no seed, `consumption=600` gives 503 with the exact no-data JSON.
  - `it('answers 503 for a tariff with no data')`: delete the 08 tariff, then `tariffCode=08&consumption=600` gives 503 with the tariff-08 message.
  - `it('is rate-limited')`: header `X-RateLimit-Limit: 60`.

- [ ] **Step 2: Run**: `vendor/bin/sail artisan test --compact tests/Feature/CalculateCostTest.php`. Expected: FAIL (404).

- [ ] **Step 3: Implement** the request, the controller (`index(CalculateCostApiRequest $request): JsonResponse`), `formatCostsBill` and the route.

- [ ] **Step 4: Run `CalculateCostTest.php` and `GetCurrentRateTest.php`**. Expected: PASS.

- [ ] **Step 5: Commit**: `git commit -m "Add GET /api/calculateCost for bill calculations"`

---

### Task 5: OpenAPI at `/api/openapi.json`, and the API docs

**Files:**
- Modify: `api.yaml`, `package.json` (`build:api-docs`), `README.md` (API section), `CLAUDE.md` (Public API section)
- Create (generated, committed): `public/api/openapi.json`
- Test: `tests/Feature/OpenApiSpecTest.php`

**Interfaces:**
- `build:api-docs` becomes `redocly build-docs api.yaml --output public/api/index.php && redocly bundle api.yaml --ext json --output public/api/openapi.json`.

- [ ] **Step 1: Write the failing tests**
  - `it('publishes openapi.json matching api.yaml')`: `json_decode(file_get_contents(public_path('api/openapi.json')), true)` `toEqual` `Symfony\Component\Yaml\Yaml::parseFile(base_path('api.yaml'))`.
  - `it('documents every API route')`: the keys of `paths` are exactly `['/getCurrentRate', '/calculateCost']`.

- [ ] **Step 2: Run**: `vendor/bin/sail artisan test --compact tests/Feature/OpenApiSpecTest.php`. Expected: FAIL (file missing).

- [ ] **Step 3: Write `/calculateCost` into `api.yaml`**
  - Its parameters, with defaults and descriptions, taken from the spec's table and the Task 4 rules.
  - Its 200 example, using real output from Task 4's 600 kWh test, and its 400 and 503 examples.
  - `creditUnits` on `/getCurrentRate` is described as accepting `true`/`false`/`1`/`0`.
  - Also update `info.description`.
  - Then run `vendor/bin/sail npm run build:api-docs`.

  If `redocly bundle` changes the content, for example by dropping `x-logo`, compare `paths` and `info.title` only, and note that in the test.

- [ ] **Step 4: Run the test**. Expected: PASS. Open `/api/openapi.json` on the Sail site (`curl -sI`) and check that the `Content-Type` is `application/json`.

- [ ] **Step 5: Update the README API section** (two endpoints, `openapi.json`, an example `calculateCost` URL). Update CLAUDE.md's Public API section: `calculateCost`, `public/api/openapi.json` built by `build:api-docs` and committed, and the rule that `getCurrentRate` must not change for existing clients.

- [ ] **Step 6: Commit** `api.yaml package.json public/api/ README.md CLAUDE.md tests/Feature/OpenApiSpecTest.php`: `git commit -m "Document calculateCost and publish the spec at /api/openapi.json"`

---

### Task 6: Dynamic `/llms.txt`, robots and sitemap

**Files:**
- Create: `app/Http/Controllers/LlmsTxtController.php`, `resources/views/llms.blade.php`
- Modify: `routes/web.php` (put `Route::get('/llms.txt', [LlmsTxtController::class, 'show'])` before `/{lang?}`), `public/robots.txt`, `public/sitemap.xml`
- Test: `tests/Feature/LlmsTxtTest.php`

**Interfaces:**
- Consumes: `currentRates()`, `getValidPeriods()`.
- `show(): Response` sets `App::setLocale('en')`, renders the view from `currentRates()` (already cached, so there's no separate llms.txt cache) and sets the header `Content-Type: text/markdown; charset=utf-8`.

Content (wording is the builder's; the sections are fixed):
1. `# Cyprus Electricity Calculator`
2. A `>` summary saying it isn't affiliated with EAC.
3. `## Current prices (<Month YYYY>)`: per-kWh prices including all charges and VAT, from `currentRates()` (01 full and with solar credits, 02 standard and economy, 08 full and with credits), or "Prices are not available yet." when it is null.
4. `## Which tariff`: 01 most homes, 02 two-rate meters, 08 vulnerable customers.
5. `## Calculate a bill`: an EAC bill normally covers two months, `consumption` is the bill's kWh from the grid, `returned` is the solar export, and `period` is the month the bill was issued. Give three full example URLs (01 plain, 01 with `returned`, 02), each with `https://electricity-calculator.cy/api/calculateCost?...`, and one `getCurrentRate` URL.
6. `## Links`: `/api/openapi.json`, `/api`, `/en/`, `/el/`.
7. `## Data`: fuel adjustments are imported from EAC twice a day and tariffs are kept by hand.

- [ ] **Step 1: Write the failing tests**
  - `it('serves llms.txt as markdown with today’s prices')`: 200, `Content-Type` starts with `text/markdown`, and it sees `# Cyprus Electricity Calculator`, `November 2026`, the 01 full rate formatted as in the view (assert against `currentRates()['rates']['01']['full']`), and `/api/calculateCost?`.
  - `it('still serves llms.txt with no data')`: 200, sees `Prices are not available yet.`
  - `it('leaves out a tariff with no data')`: delete tariff 08, then 200 with no `08` price line.
  - `it('serves llms.txt in English on the Greek site too')`: set the `locale` cookie to `el`, then it doesn't see `Νοέμβριος`.

- [ ] **Step 2: Run**: `vendor/bin/sail artisan test --compact tests/Feature/LlmsTxtTest.php`. Expected: FAIL.

- [ ] **Step 3: Implement** the route, controller and view. Add `Sitemap: https://electricity-calculator.cy/sitemap.xml` to `robots.txt`. In `sitemap.xml`, set every `lastmod` to the commit date and add `https://electricity-calculator.cy/llms.txt`.

- [ ] **Step 4: Run `LlmsTxtTest.php`**. Expected: PASS.

- [ ] **Step 5: Add `/llms.txt` to CLAUDE.md's Public API section** (dynamic, built from `currentRates()`, which is cached under `current-rates` and cleared when a `Tariff`, `Cost` or `Adjustment` is saved or deleted). Commit: `git commit -m "Serve /llms.txt with current prices and API examples"`

---

### Task 7: Current price on the homepage, and discovery links

**Files:**
- Create: `resources/views/components/current-price.blade.php`
- Modify: `app/Http/Controllers/CalculatorController.php` (pass `currentPrice` from `index` and `calculate`), `resources/views/calculator/page.blade.php` (header below the intro text, and `<head>`), `lang/el.json`
- Test: `tests/Feature/CurrentPriceTest.php`

**Interfaces:**
- Consumes: `currentRates()`, `localizeDates()`.
- The view gets `currentPrice: ?array{periodLabel: string, full: float, withCredits: float}` (tariff 01 only), or `null` when there is no data or no tariff 01.
- The prices are formatted as euro with 3 decimals (for example `€0.340`), Claude's call: 2 decimals would hide the per-kWh credit rate.
- Translation key, English: `"Current price (:month, tariff 01): :full per kWh, :credit per kWh covered by solar credits"`. Greek: `"Τρέχουσα τιμή (:month, διατίμηση 01): :full ανά kWh, :credit ανά kWh που καλύπτεται από ηλιακές πιστωτικές μονάδες"`.
- In `<head>`: `<link rel="service-desc" type="application/json" href="/api/openapi.json">` and `<link rel="alternate" type="text/markdown" title="llms.txt" href="/llms.txt">`.

- [ ] **Step 1: Write the failing tests**
  - `it('shows the current tariff 01 price on /en/')`: sees `Current price (November 2026, tariff 01)` and both formatted rates.
  - `it('shows it in Greek on /el/')`: sees `Τρέχουσα τιμή (Νοέμβριος 2026`.
  - `it('shows it on the results page too')`: POST `/en` with a valid bill shows it.
  - `it('hides the price when there is no data')`: no seed, and `/en/` doesn't see `Current price`.
  - `it('shows a new price straight after an import')`: load `/en/`, update November's `Adjustment` `total`, then load `/en/` again and see the new formatted rate.
  - `it('links the API spec and llms.txt in the head')`: sees both `<link>` tags (`assertSee(…, false)`).

- [ ] **Step 2: Run**: `vendor/bin/sail artisan test --compact tests/Feature/CurrentPriceTest.php`. Expected: FAIL.

- [ ] **Step 3: Implement** the component, controller data, head links and Greek entry. Use the header's existing text classes so contrast matches the WCAG work (white on `blue-700` and `night-950`).

- [ ] **Step 4: Run `CurrentPriceTest.php CalculatorAccessibilityTest.php HeaderSwitchersTest.php`**. Expected: PASS. Then run `vendor/bin/sail npm run build`, look at `/en/` and `/el/` in light and dark themes, and check that the line wraps cleanly at 320 px width.

- [ ] **Step 5: Run the whole suite**: `vendor/bin/sail artisan test --compact`. Expected: PASS.

- [ ] **Step 6: Commit**: `git commit -m "Show the current price on the homepage and link the spec and llms.txt"`

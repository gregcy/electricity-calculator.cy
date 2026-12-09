# Fuel Adjustment Importer Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** `app:import-eac-data` reads EAC's new fuel price adjustment page and saves one bimonthly, low-voltage `Adjustment` per month.

**Architecture:** A new pure parser class (`EacAdjustmentParser`) turns the page HTML into month rows plus a list of rejected months, and throws `EacPageException` when the page itself can't be trusted. `EacImporter` keeps the fetch and the save; the command logs one `Parserlog` per rejected month.

**Tech Stack:** Laravel 13 (Laravel 10 layout), PHP 8.4, `DOMDocument`/`DOMXPath`, Carbon, Pest 4, Sail.

**Spec:** `docs/specs/2026-12-09-fuel-adjustment-importer-design.md`

## Global Constraints

- Run everything through Sail: `vendor/bin/sail artisan test --compact <file>`, `vendor/bin/sail bin pint --dirty --format agent`.
- Don't run the whole suite as a gate: 19 auth/profile tests already fail (ELEC-5). Run the files named in each task.
- No new dependencies.
- Saved rows: `consumer_type` `Bi-Monthly`, `voltage_type` `LOW`, `source_name` `EAC - Fuel Price Adjustment`, `source` = the page URL, `user_id` 1.
- Cent/kWh values are stored divided by 100 (€/kWh), rounded to 6 decimals; fuel price and coefficient as they are.
- Range checks: fuel price 100–3000; coefficient > 0 and < 0.01; Total and Revised (when present) −50 to 50 cent/kWh. No Total = Fuel + CO2 + COSMOS check.
- Default URL: `https://www.eac.com.cy/en/supply/for-the-house/electricity-tariffs/fuel-price-adjustment/`.
- PHP style: return types on every method, curly braces always, PHPDoc array shapes, no inline comments.
- The fixture `tests/Fixtures/eac-fuel-adjustment-2026-12-09.html` (EAC's table as of 2026-12-09) already exists. Don't regenerate it: the live page will change.

## Review Focus

1. A month label with a non-breaking space or zero-width space (`January&nbsp;2027`, `March\u{200B}`) must still parse. Test in Task 1.
2. A month whose Revised cell is empty but Total is set is saved with `revised_fuel_adjustment_price` null, not rejected. Test in Task 1.
3. A negative adjustment (fuel price under the basic price) parses as negative (`-1,2345` → `-0.012345`), not rejected. Test in Task 1.
4. Another `<table>` before EAC's must not be picked up (the old code took the first `<table>`). Test in Task 1.
5. Re-running over months already in the database updates them in place, including a hand-entered row with wrong values. Test in Task 2.

---

### Task 0: Branch and commit the design

- [ ] **Step 1:** `git switch -c fuel-adjustment-importer`
- [ ] **Step 2: Commit**

```bash
git add docs/specs/2026-12-09-fuel-adjustment-importer-design.md docs/plans/2026-12-09-fuel-adjustment-importer.md tests/Fixtures/eac-fuel-adjustment-2026-12-09.html
git commit -m "Design and plan for the fuel adjustment importer on EAC's new page"
```

### Task 1: The page parser

**Files:**
- Create: `tests/Pest.php`
- Create: `app/Exceptions/EacPageException.php`
- Create: `app/Classes/EacAdjustmentParser.php`
- Test: `tests/Unit/EacAdjustmentParserTest.php`

**Interfaces:**
- Produces:
  - `App\Exceptions\EacPageException extends \RuntimeException` (no extra members).
  - `App\Classes\EacAdjustmentParser::parse(string $html, \Carbon\CarbonInterface $today): array` returning
    `array{adjustments: list<array{start_date: string, end_date: string, weighted_average_fuel_price: float, fuel_adjustment_coefficient: float, total: float, fuel: float, co2_emissions: float, cosmos: float, revised_fuel_adjustment_price: ?float}>, rejected: list<string>}`.
    Dates are `Y-m-d` (first and last day of the month). Each `rejected` entry starts with the month as `Y-m` and names the field and the value, e.g. `2026-05: total 267.01 cent/kWh is outside -50 to 50`. Throws `EacPageException` for page-level problems.

- [ ] **Step 1: Create `tests/Pest.php`**

```php
<?php

pest()->extend(Tests\TestCase::class)->in('Feature');
```

(Unit tests stay plain Pest: the parser needs no app.)

- [ ] **Step 2: Write the failing tests** in `tests/Unit/EacAdjustmentParserTest.php`. Helper: `fixture(): string` returns the fixture's contents; `parseAt(string $html, string $today)` calls `(new EacAdjustmentParser)->parse($html, Carbon::parse($today))`.

```php
it('reads the twelve published months of 2026, LOW voltage', function () {
    $result = parseAt(fixture(), '2026-12-09');
    $months = collect($result['adjustments'])->keyBy('start_date');

    expect($result['rejected'])->toBe([])
        ->and($months)->toHaveCount(12)
        ->and($months->keys()->first())->toBe('2026-01-01')
        ->and($months->keys()->last())->toBe('2026-12-01');

    expect($months['2026-01-01'])->toBe([
        'start_date' => '2026-01-01', 'end_date' => '2026-01-31',
        'weighted_average_fuel_price' => 727.89, 'fuel_adjustment_coefficient' => 0.0002565,
        'total' => 0.109754, 'fuel' => 0.040961, 'co2_emissions' => 0.067431, 'cosmos' => 0.001362,
        'revised_fuel_adjustment_price' => 0.099308,
    ]);
    expect($months['2026-02-01'])->toMatchArray(['end_date' => '2026-02-28', 'weighted_average_fuel_price' => 695.56, 'total' => 0.101461, 'revised_fuel_adjustment_price' => 0.091808]);
    expect($months['2026-05-01'])->toMatchArray(['fuel_adjustment_coefficient' => 0.00026244, 'total' => 0.026701, 'revised_fuel_adjustment_price' => 0.023796]);
    expect($months['2026-12-01'])->toMatchArray(['weighted_average_fuel_price' => 983.33, 'fuel_adjustment_coefficient' => 0.00026557, 'total' => 0.101801, 'revised_fuel_adjustment_price' => 0.096314]);
});

it('works out the year when no label carries one', function (string $today) {
    $html = str_replace('January 2027', 'January', fixture());
    $months = collect(parseAt($html, $today)['adjustments'])->pluck('start_date');

    expect($months->first())->toBe('2026-01-01')->and($months->last())->toBe('2026-12-01');
})->with(['in December' => '2026-12-09', 'in January' => '2027-01-15']);

it('rejects only the month that is out of range', function (string $from, string $to, string $field) {
    $result = parseAt(str_replace($from, $to, fixture()), '2026-12-09');

    expect($result['adjustments'])->toHaveCount(11)
        ->and(collect($result['adjustments'])->pluck('start_date'))->not->toContain('2026-05-01')
        ->and($result['rejected'])->toHaveCount(1)
        ->and($result['rejected'][0])->toStartWith('2026-05')->toContain($field);
})->with([
    'total' => ['<td>2,6701</td>', '<td>267,01</td>', 'total'],
    'fuel price' => ['>701,74<', '>0,00026244<', 'price'],
]);

it('throws when the months are out of order', function () {
    $html = str_replace(
        "<td class=\"month\" rowspan=\"3\">March</td>\n<td class=\"price\"",
        "<td class=\"month\" rowspan=\"3\">July</td>\n<td class=\"price\"",
        fixture(),
    );

    parseAt($html, '2026-12-09');
})->throws(EacPageException::class);

it('throws when there is no EAC table', function () {
    parseAt('<html><body><p>Page moved</p></body></html>', '2026-12-09');
})->throws(EacPageException::class);

it('throws when the table has no months', function () {
    parseAt('<html><body><table class="eac-table"><thead><tr><th>VOLTAGE</th></tr></thead><tbody></tbody></table></body></html>', '2026-12-09');
})->throws(EacPageException::class);

it('throws on a month label that is not a month', function () {
    parseAt(str_replace('>January 2027<', '>Soon<', fixture()), '2026-12-09');
})->throws(EacPageException::class);

it('copes with non-breaking and zero-width spaces in labels', function () {
    $html = str_replace(['January 2027', '>March<'], ['January&nbsp;2027', ">March\u{200B}<"], fixture());

    expect(parseAt($html, '2026-12-09')['adjustments'])->toHaveCount(12);
});

it('saves a month with an empty Revised cell, with revised null', function () {
    $html = str_replace('<strong>9,6314</strong>', '', fixture());
    $december = collect(parseAt($html, '2026-12-09')['adjustments'])->firstWhere('start_date', '2026-12-01');

    expect($december['revised_fuel_adjustment_price'])->toBeNull();
});

it('keeps a negative adjustment', function () {
    $html = str_replace('<td>2,6701</td>', '<td>-1,2345</td>', fixture());
    $may = collect(parseAt($html, '2026-12-09')['adjustments'])->firstWhere('start_date', '2026-05-01');

    expect($may['total'])->toBe(-0.012345);
});

it('ignores other tables on the page', function () {
    $html = str_replace('<body>', '<body><table><tr><td>LOW</td><td>1</td></tr></table>', fixture());

    expect(parseAt($html, '2026-12-09')['adjustments'])->toHaveCount(12);
});
```

- [ ] **Step 3: Run them to see them fail**

Run: `vendor/bin/sail artisan test --compact tests/Unit/EacAdjustmentParserTest.php`
Expected: FAIL, class `App\Classes\EacAdjustmentParser` not found.

- [ ] **Step 4: Implement `EacPageException` and `EacAdjustmentParser::parse()`**

Approach:
- Load with `libxml_use_internal_errors(true)` and `$doc->loadHTML('<?xml encoding="UTF-8">' . $html)` (the page has stray `<p>` inside `<tbody>`; libxml must not warn, and must read UTF-8).
- Table: XPath `//table[contains(concat(' ', normalize-space(@class), ' '), ' eac-table ')]`; none → throw.
- Walk `tbody/tr` (or all `tr` with `td`s) in order. A row with `td[contains(@class,'month')]` starts a block: its second `td.month` is the Bimonthly label, `td.price` the fuel price. In the block, the row whose first `td.level` reads `LOW` gives the values: its `td` cells without class `level`, in order, are coefficient, Total, Fuel, CO2, COSMOS, Revised.
- Text cleanup for every cell: replace `\u{00A0}` and `\u{200B}` with a space, collapse whitespace, trim. Numbers: `,` → `.`; empty → null.
- Labels match `/^(January|…|December)(?: (\d{4}))?$/`; anything else throws. No blocks → throw.
- A block whose LOW Total is empty takes part in the year sequence but is not returned (the coming month).
- Range checks per the Global Constraints, in cent before dividing; a failing month goes into `rejected`, not `adjustments`. Then cent values `round($cent / 100, 6)`.

Year assignment (the part the tests don't fully determine):

```text
anchor = last block whose label has a year → (that year, its month)
         otherwise the newest block: next = $today->copy()->startOfMonth()->addMonth();
                   year = month <= next->month ? next->year : next->year - 1
for each block i: expected = anchor shifted by (i - anchorIndex) months
                  label month must equal expected month, and a label's own year must equal expected year;
                  otherwise throw EacPageException('months out of order at …')
```

- [ ] **Step 5: Run the tests and see them pass**

Run: `vendor/bin/sail artisan test --compact tests/Unit/EacAdjustmentParserTest.php`
Expected: all pass (13 tests counting the dataset rows).

- [ ] **Step 6: Pint and commit**

```bash
vendor/bin/sail bin pint --dirty --format agent
git add tests/Pest.php tests/Unit/EacAdjustmentParserTest.php app/Classes/EacAdjustmentParser.php app/Exceptions/EacPageException.php
git commit -m "Parse EAC's new fuel adjustment table"
```

### Task 2: Fetch, save and log through the command

**Files:**
- Modify: `app/Classes/EacImporter.php` (rewrite `importAdjustmentData()`, adjust `saveAdjustmentData()`, drop `getFirstLastDayOfMonth()`)
- Modify: `app/Console/Commands/ImportEacData.php` (log rejected months)
- Modify: `config/app.php:84` (default URL)
- Modify: `.env.example` (comment: optional, defaults to the new page)
- Modify: `CLAUDE.md` (Data import section)
- Test: `tests/Feature/ImportEacDataTest.php`

**Interfaces:**
- Consumes: `EacAdjustmentParser::parse()` and `EacPageException` from Task 1.
- Produces:
  - `EacImporter::importAdjustmentData(): array` — same return shape as `parse()`. `Http::timeout(30)->get(config('app.eac_adjustment_url'))->throw()`, then `parse($body, now())`. The parser can be a constructor-promoted dependency.
  - `EacImporter::saveAdjustmentData(array $adjustments): int` — takes the `adjustments` list; returns the number created. `updateOrCreate` keyed on `start_date`, `end_date`, `consumer_type` `Bi-Monthly`, `voltage_type` `LOW`; values from the row plus `user_id` 1, `source`, `source_name`.
  - Command: for each `rejected` entry, `Parserlog` `type` `Fuel Adjustment Parse`, `status` `error`, `message` = `Rejected fuel adjustment month: ` + the entry. Everything else in `handle()` (types, messages, the parse-error path) stays as it is.

- [ ] **Step 1: Write the failing tests** in `tests/Feature/ImportEacDataTest.php`. `uses(RefreshDatabase::class)`. `beforeEach`: `User::factory()->create()` (rows need `user_id` 1) and `$this->travelTo('2026-12-09 12:00')`. Helper `fakeEac(?string $html = null, int $status = 200): void` fakes `config('app.eac_adjustment_url')` with the fixture's contents (or `$html`); each test calls it once, before running the command.

```php
it('imports the twelve months of 2026', function () {
    fakeEac();
    $this->artisan('app:import-eac-data')->assertSuccessful();

    expect(Adjustment::count())->toBe(12);
    $february = Adjustment::where('start_date', '2026-02-01')->sole();
    expect($february->end_date)->toBe('2026-02-28')
        ->and($february->consumer_type)->toBe('Bi-Monthly')
        ->and($february->voltage_type)->toBe('LOW')
        ->and((float) $february->total)->toBe(0.101461)
        ->and((float) $february->revised_fuel_adjustment_price)->toBe(0.091808)
        ->and($february->source)->toBe('https://www.eac.com.cy/en/supply/for-the-house/electricity-tariffs/fuel-price-adjustment/')
        ->and($february->source_name)->toBe('EAC - Fuel Price Adjustment');
    expect(Parserlog::where('type', 'Fuel Adjustment Import')->latest('id')->value('message'))
        ->toBe('12 new Fuel Adjustment records created.');
});

it('updates months already there instead of adding them again', function () {
    Adjustment::create([/* 2026-09 Bi-Monthly LOW row with weighted_average_fuel_price 868.83 and the rest valid, user_id 1, source 'manual', source_name 'manual' */]);

    fakeEac();
    $this->artisan('app:import-eac-data');
    $this->artisan('app:import-eac-data');

    expect(Adjustment::count())->toBe(12)
        ->and((float) Adjustment::where('start_date', '2026-09-01')->value('weighted_average_fuel_price'))->toBe(868.63)
        ->and(Parserlog::where('type', 'Fuel Adjustment Import')->latest('id')->value('message'))
        ->toBe('No new Fuel Adjustment records created.');
});

it('logs a rejected month and saves the rest', function () {
    fakeEac(str_replace('<td>2,6701</td>', '<td>267,01</td>', file_get_contents(base_path('tests/Fixtures/eac-fuel-adjustment-2026-12-09.html'))));

    $this->artisan('app:import-eac-data');

    expect(Adjustment::count())->toBe(11)
        ->and(Parserlog::where('status', 'error')->sole()->message)->toStartWith('Rejected fuel adjustment month: 2026-05');
});

it('logs an error and saves nothing when EAC fails', function () {
    fakeEac('', 500);

    $this->artisan('app:import-eac-data');

    expect(Adjustment::count())->toBe(0)
        ->and(Parserlog::where('type', 'Fuel Adjustment Parse')->sole()->status)->toBe('error');
});
```

- [ ] **Step 2: Run them to see them fail**

Run: `vendor/bin/sail artisan test --compact tests/Feature/ImportEacDataTest.php`
Expected: FAIL (old parser saves nothing from this page; the config default is null).

- [ ] **Step 3: Implement** the `EacImporter` and command changes above, and in `config/app.php` set `'eac_adjustment_url' => env('EAC_ADJUSTMENT_URL', 'https://www.eac.com.cy/en/supply/for-the-house/electricity-tariffs/fuel-price-adjustment/')`.

- [ ] **Step 4: Run the tests and see them pass**

Run: `vendor/bin/sail artisan test --compact tests/Feature/ImportEacDataTest.php tests/Unit/EacAdjustmentParserTest.php`
Expected: all pass.

- [ ] **Step 5: Check against the live page.** On a database you don't mind changing (local, after a `User` with id 1 exists): `vendor/bin/sail artisan app:import-eac-data`, then confirm the newest `Parserlog` rows are successes and `Adjustment` has the 2026 months with the values in Task 1's first test.

- [ ] **Step 6: Docs.** `.env.example`: say `EAC_ADJUSTMENT_URL` is optional and defaults to the new page. `CLAUDE.md` Data import: the importer reads `table.eac-table` on the new page by CSS class, takes the LOW row and the Bimonthly label, works out the year itself (no more hard-coded year), rejects out-of-range months one by one with an error `Parserlog`, and fails the whole run on page-level problems; to fix a broken import, start in `EacAdjustmentParser`. Remove the "year is hard-coded" quirk.

- [ ] **Step 7: Pint and commit**

```bash
vendor/bin/sail bin pint --dirty --format agent
git add app/Classes/EacImporter.php app/Console/Commands/ImportEacData.php config/app.php .env.example CLAUDE.md tests/Feature/ImportEacDataTest.php
git commit -m "Import fuel adjustments from EAC's new page"
```

## After the branch (Greg)

- Merge, then on prod: remove `EAC_ADJUSTMENT_URL` from `.env` or set it to the new URL, before or right after `git push prod master` (the hook rebuilds the config cache).
- Check the first scheduled run (12:00 or 17:00) in the admin's Parserlog.

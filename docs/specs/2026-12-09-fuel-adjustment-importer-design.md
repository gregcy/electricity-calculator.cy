# Fuel adjustment importer for EAC's new page

Plane: ELEC, module "Fuel adjustment importer (new EAC page)".

## Why

EAC moved the fuel price adjustment to a new page:
<https://www.eac.com.cy/en/supply/for-the-house/electricity-tariffs/fuel-price-adjustment/>.
The old page blocked non-Cyprus IPs, so `app:import-eac-data` has not worked
from prod (Hetzner, Helsinki) and the monthly values have been typed in by
hand, with mistakes (fixed on 2026-12-09, ELEC-8). The new page is reachable
from prod (checked with wget). The importer must read it so the adjustment
arrives on its own again.

## Goals

- `app:import-eac-data` reads the new page and saves one `Adjustment` per
  month: bimonthly consumers, low voltage.
- It works through a year change without anyone touching it.
- When EAC changes the page again, the import fails loudly (an error
  `Parserlog`) rather than saving nonsense or reporting success with nothing
  saved.

## Non-goals

- Monthly consumers, and medium and high voltage. The calculator only handles
  bimonthly bills at low voltage.
- Backfilling from EAC's history spreadsheet. The live data was checked and
  is complete from 2023-01 to 2026-12.
- Importing tariffs or costs, which are still entered in the admin.
- Fixing `EACTrait::getAdjustment()`, which filters only by date. That is
  harmless while there is one row per month.

## Approaches

1. **Rewrite the HTML parser in place (chosen).** Same command, same save
   path, a new parser keyed to the page's CSS classes, tested against a
   saved copy of the page. No new dependencies.
2. **Read EAC's xlsx instead.** It has history back to 2013, but its URL
   changes with each upload (so the page has to be scraped anyway), and it
   needs a spreadsheet library.
3. **Option 1 plus a one-off xlsx backfill.** Not needed: the live data has
   no gaps.

## The page

One `<table class="eac-table">`. Each month is a block of three `<tr>`
rows: HIGH, MEDIUM, LOW. The first (HIGH) row of a block carries
`rowspan="3"` cells: `td.month` (Monthly consumers), `td.month` (Bimonthly
consumers) and `td.price` (weighted average fuel price, € per tonne). Every
row has `td.level` twice (the voltage) and plain cells for the coefficient,
Total, Fuel, CO2 emissions, COSMOS and Revised (cent/kWh, Revised in
`<strong>`). Numbers use a decimal comma. Month labels are English month
names. A label has a year only where the table crosses into the next year
("January 2027"). The newest block can be present with empty values (the
coming month). A saved copy of the page from 2026-12-09 is the test fixture.

## Design

- **Parsing** (`EacImporter::importAdjustmentData()`). Load the page with
  `DOMDocument`/`DOMXPath`. Find the table by its class, not by being the
  first `<table>`. Walk the `tbody` rows in blocks. The second `td.month` of
  the HIGH row (Bimonthly) gives the month, `td.price` the fuel price. From
  the LOW row, the cells that aren't `td.level` give, in order: coefficient,
  Total, Fuel, CO2, COSMOS, Revised. Comma becomes a point. The cent/kWh
  values are divided by 100 (stored in €/kWh, as now). The coefficient and
  price are stored as they are.
- **Skip** blocks whose LOW Total is empty, as now (the month not yet
  published).
- **Year.** A label with a year uses it. Otherwise, work backwards from the
  newest block, one month per block. The newest block's year is the one that
  puts it no later than next month, as of the import date. The blocks must
  run in consecutive months; if they don't, the parse fails. This replaces
  the hard-coded `date('Y')`, which goes wrong every January.
- **Checks on each month** (range checks, to catch a shifted column or a
  misread number): fuel price 100 to 3000 €/t, coefficient above 0 and below
  0.01, Total and Revised (when present) −50 to 50 cent/kWh. A month that
  fails is skipped and gets its own error `Parserlog` naming the month and
  the value; the other months are saved. Total is *not* checked against
  Fuel + CO2 + COSMOS: EAC's own May 2026 row doesn't add up (Total 2.6701,
  the parts 2.3796).
- **Checks on the page:** no table, no months, a month label that isn't a
  month, or months out of order fail the whole parse (no date can be trusted
  then). The command logs the error `Parserlog` it already logs for
  exceptions, and saves nothing.
- **Saving** (`saveAdjustmentData()`): unchanged in shape. `updateOrCreate`
  on start date, end date, `consumer_type` = `Bi-Monthly` and
  `voltage_type` = `LOW`. EAC's values overwrite whatever is there.
  `source` is the page URL and `source_name` stays
  "EAC - Fuel Price Adjustment". `user_id` stays 1 (the known quirk).
- **HTTP.** Throw on a non-2xx response, with a timeout. EAC answers
  Guzzle's default user agent (checked 2026-12-09), so no custom one.
- **Config.** `config('app.eac_adjustment_url')` defaults to the new URL.
  Prod's `.env` may still set `EAC_ADJUSTMENT_URL` to the old page: Greg
  updates or removes it before deploying.

## Tests (Pest)

- The parser against the saved page with `Http::fake`: 12 months of 2026,
  with known values for some (for example 2026-02 LOW: price 695.56,
  Total 0.101461, Revised 0.091808), and the empty December/January block
  skipped.
- Year inference: the page as saved; the same page with no year in any label,
  imported in December 2026 and in January 2027; months out of order fail.
- Checks: a month out of range is rejected and the rest saved; a page with
  no table, or no months, throws.
- The command: creates and then updates rows (running it twice creates no
  duplicates), and writes the success and error `Parserlog` rows.

## Left to the builder

Class and method layout inside `EacImporter` (for example a separate year
resolver), the fixture's path, and how exceptions are named. Update the Data
import section of `CLAUDE.md` to match.

# Agent-friendly API and discovery: design

Date: 2026-12-16. Plane: project Electricity Calculator (ELEC), module "Agent-friendly API".

## Intent

People ask AI assistants (ChatGPT, Claude, Perplexity and the like) things like "what does electricity cost in Cyprus?" or "how much will 600 kWh cost me?". When an assistant finds this site, it should be able to work out the bill with the current EAC tariffs and answer with real figures instead of guessing.

Today it can't. The bill calculation is only reachable through the web form, a POST that needs a CSRF token, and an assistant's fetch tool can only send GET requests. `GET /api/getCurrentRate` returns only the per-kWh rate, and the API spec is reachable only as a rendered Redoc page.

## Goals

- An assistant can calculate a bill with one GET request: tariff, consumption, returned (net-metering) kWh, the bill month and whether fixed charges are included.
- An assistant that lands on the site, or on `/llms.txt`, can find out how to do that without any help.
- The numbers match the web calculator exactly, because both use the same `calculateEACCost01/02/08` code.

## Non-goals

- An MCP server (`/mcp`) and WebMCP. They were considered and deferred (see Approaches). Nothing here should make either harder to add later.
- Changing how the calculation itself works.
- Structured data (JSON-LD) and other SEO work.

## Anti-goals

- **Any change to `GET /api/getCurrentRate`'s behaviour or response.** Greg's Home Assistant REST sensors (`homeassistant/configuration.yaml`) and possibly other clients depend on it. The only changes are the two fixes in section 2: the tariff-02 time of day (which corrects wrong output) and accepting `true`/`false` (which only affects requests that fail today). `creditUnits` keeps its meaning.
- A second copy of the pricing logic that could drift from the web calculator.

## Approaches considered

1. **A: Agent-readable API with discovery** (chosen). A GET bill-calculation endpoint, `/llms.txt`, the raw OpenAPI spec at a fixed URL, discovery links and rate limiting. No new dependencies. This reaches any assistant that comes across the site, which is what the goal needs.
2. **B: A plus a remote MCP server** on `laravel/mcp` (already in the repo as a dev dependency). It gives typed tools to people who add the site as a connector, but most people asking about prices won't have done that. It costs a production dependency and one more public endpoint. Deferred: it would wrap the same calculation code and could be added later without redoing A.
3. **C: A plus WebMCP** (`document.modelContext`). Only Chrome supports it, in an origin trial to Chrome 156, and the API was renamed in 2026. Deferred until a second browser supports it.

Greg chose A only, for now.

## Design

### 1. `GET /api/calculateCost` (new)

A separate endpoint rather than new parameters on `getCurrentRate` (Claude's call). A clear name helps an agent pick the right endpoint, and `getCurrentRate` stays exactly as it is.

Query parameters (names are Claude's call; camelCase, like the existing API):

| Parameter | Type | Default | Applies to | Meaning |
|---|---|---|---|---|
| `tariffCode` | `01`, `02`, `08` | `01` | all | Same as `getCurrentRate` |
| `consumption` | number ≥ 0, kWh | required for 01 and 08 | 01, 08 | kWh imported from the grid on the bill |
| `returned` | number ≥ 0, kWh | 0 | 01, 08 | kWh exported to the grid by solar panels under net metering (the form's "credit-amount"). Named so as not to clash with `getCurrentRate`'s `creditUnits`, which is a flag there and is unchanged |
| `consumptionStandard` | number ≥ 0, kWh | 0 | 02 | Standard-period kWh. At least one of the two is required |
| `consumptionEconomy` | number ≥ 0, kWh | 0 | 02 | Economy-period kWh |
| `period` | `YYYY-MM` | latest month with data | all | The month the bill was issued. Must be one of `getValidPeriods()` |
| `includeFixed` | boolean | `true` | all | Include the meter-reading and supply charges |

Booleans accept `true`/`false` as well as `1`/`0` (see section 2).

- **Calculation.** Call the same `calculateEACCost01/02/08` the form calls, with the first day of the period's month as both start and end (`'!Y-m'` or Carbon `startOfMonth`). `CalculatorController` gets the same fix: today it uses `date_create_from_format('Y-m', …)`, which fills in today's day, so on the 29th to 31st it can price the next month. A test with time frozen on the 31st covers both.
- **Response 200:**

  ```json
  {
    "tariffCode": "01",
    "period": "2026-11",
    "currency": "EUR",
    "includesFixedCharges": true,
    "consumption": 600,
    "returned": 0,
    "total": 189.42,
    "breakdown": { "electricityGeneration": 107.34, "networkUsage": 23.58, "...": 0, "vat": 15.12 }
  }
  ```

  Only the inputs that apply to the tariff are echoed (`consumptionStandard`/`consumptionEconomy` for 02). Amounts are in euro and rounded to 2 decimals, with total and VAT from `EacCosts::calculateTotal(2)`/`calculateVat(2)`, so they match the web page. The breakdown uses the same keys as `formatCostsAPI` and leaves out zero parts in the same way. The builder may add a small `formatCostsBill`-style helper, or give `formatCostsAPI` a decimals argument, without changing what `getCurrentRate` outputs.
- **Errors:**
  - 400 `{"error": "..."}` for invalid input, the same form as `getCurrentRate`. The message names the parameter and what it accepts, for example "consumption is required for tariff 01". An agent reads it to fix its call, so it must be specific.
  - 400 for a period with no data. The message lists the earliest and latest valid periods.
  - 503 `{"error": "No tariff data is available yet."}` when there is no data at all, the same as `getCurrentRate`.
  - 503 `{"error": "No tariff data is available for tariff 08 yet."}` when the period has data but not for that tariff. Today a missing tariff row is a 500, because `getTariff()` is typed to return a `Tariff`. `getCurrentRate` gets the same 503.
- **Validation:** a Form Request (`CalculateCostApiRequest`) whose `failedValidation` returns the 400 JSON. Conditional requirements by tariff follow the table above. `returned` with tariff 02 is a 400 error, since the calculator has no credit for 02.
- **Rate limit:** the `api` group already has `throttle:api` at 60 a minute per IP in `RouteServiceProvider`. A 429 is fine for agents.
- **Duplicate routes:** `routes/web.php` does `require __DIR__.'/api.php'`, which registers the API routes a second time with no `/api` prefix, under the `web` group and with no throttle. Remove that line (a leftover from e8eb3d0). Tests: `/api/calculateCost` is throttled, and `/calculateCost` is not served as an API route.
- **CORS:** `config/cors.php` already allows any origin on `api/*`, so there's nothing to change.

### 2. Fixes in `getCurrentRate` (no change for requests that work today)

- **Tariff-02 time:** `date('H') + 3` treats the hour as UTC, but `config('app.timezone')` is already `Asia/Nicosia`, so the result is 3 hours out all year (and can go past 23). Use `now('Europe/Nicosia')->hour` instead. A test freezes the time at a summer and a winter boundary.
- **Booleans:** Laravel's `boolean` rule rejects the strings `true`/`false`, so `?creditUnits=true` gets a 400 today (Greg's Home Assistant config has a comment working around it). Before validation, turn the strings `true`/`false` into booleans, in both endpoints. Only requests that fail today change. A test checks that `creditUnits=0` and `creditUnits=1` give exactly the same answers as before.

### 3. Tests first, for the calculation

The calculation has no tests. Before the new endpoint exists:

- Add factories for `Tariff`, `Cost` (VAT, Public Service Obligation, RES and ES Fund) and `Adjustment`, with realistic values.
- Write tests that pin down today's results for `calculateEACCost01/02/08`, covering: plain consumption, returned below consumption, returned above consumption (01/08), standard plus economy (02), and fixed charges on and off.
- Write a regression test that `getCurrentRate`'s JSON for each tariff is unchanged.
- Write a test that the web form's POST and `calculateCost` give the same total for the same inputs.

### 4. `/llms.txt`

A Laravel route (`GET /llms.txt`, `text/markdown; charset=utf-8`, with no locale prefix) rendering a Blade markdown template in English. It follows the llms.txt format (H1, a summary blockquote, sections of links). Its prices come from the same cached current-rates data as the homepage line: cached for an hour, and cleared whenever a `Tariff`, `Cost` or `Adjustment` is saved or deleted, so an import or admin edit shows up straight away. It covers:

- **Today's prices**, per kWh with all charges, for the latest period, worked out by the same code as `getCurrentRate`: tariff 01 and 08 at the full price and the price with credits, and tariff 02 at the standard and economy rates. With no data yet, this section says prices aren't available yet and the rest of the page still renders.

- What the site is and that it isn't affiliated with EAC.
- How to pick a tariff: 01 for most homes, 02 for two-rate (standard/economy) meters, 08 for vulnerable customers.
- That an EAC bill normally covers two months, so `consumption` is the bill's kWh and `period` is the month the bill was issued.
- Ready-to-copy example URLs for `calculateCost` (01 plain, 01 with solar, 02) and `getCurrentRate`.
- Links to the OpenAPI spec, the human API docs (`/api`) and the calculator (`/en/`, `/el/`).
- How fresh the data is: fuel adjustments are imported from EAC twice a day, and tariffs are kept by hand.

### 5. The OpenAPI spec at a fixed URL

- `api.yaml` documents `calculateCost` fully: parameters, the 200 example, and 400/503 examples. It stays the single source.
- `npm run build:api-docs` also writes `public/api/openapi.json` (`redocly bundle api.yaml --ext json`). It's JSON because nginx's default MIME types have no `.yaml`, and some agent fetch tools refuse `application/octet-stream`. The file is committed, like `public/api/index.php`.
- A test checks that `public/api/openapi.json` matches `api.yaml` once parsed, so they can't drift.

### 6. Discovery on the site

- In the page `<head>`: `<link rel="service-desc" type="application/json" href="/api/openapi.json">` (RFC 8631) and `<link rel="alternate" type="text/markdown" title="llms.txt" href="/llms.txt">`.
- **The current price on the homepage**, so an assistant (or a person) reading the page sees a figure without submitting the form. In the header, for tariff 01, per kWh with all charges, for the latest period: the full price and the price with credits, for example "Current price (November 2026, tariff 01): €0.34 per kWh, €0.06 per kWh covered by solar credits". Both use the same code as `getCurrentRate`. It's translated (`lang/el.json`), meets WCAG 2.2 AA in both themes, and is hidden when there's no data.
- There is no visible "AI assistants" line. The two `<link>` tags are enough.
- `robots.txt` gets a `Sitemap:` line. `sitemap.xml` gets fresh `lastmod` dates and `/llms.txt`.

### 7. Docs

- Update CLAUDE.md's Public API section (both endpoints, `public/api/openapi.json`, llms.txt, the homepage price).
- Add the new endpoint to the README.

## Left to the builder

- Where the shared "run the right `calculateEACCost0x` for these inputs" code lives (a trait method or a small class), as long as the form and the API both use it.
- The exact wording of `llms.txt`, the homepage price line and the error messages.
- Factory values, within realistic EAC ranges.

<table>
<tr>
    <td>
        <img src="public/images/calculator.webp" width="100" alt="Cyprus Electricity Calculator">
    </td>
    <td>
        <h1>Cyprus Electricity Calculator</h1>
    </td>
</tr>
</table>

## About the Cyprus Electricity Calculator

The Cyprus Electricity Calculator is a web application that works out the cost of electricity in Cyprus from the tariffs, charges and fuel adjustments of the Electricity Authority of Cyprus (EAC). It is built with Laravel, and it is available in Greek and English.

You can get the cost of electricity in two ways:

1. Use the calculator on the website.
2. Call the API (see [API](#api) below).

The tariffs and charges are managed in a [Filament](https://filamentphp.com) admin interface at `/admin`.

You can see a live version of the application at [https://electricity-calculator.cy/](https://electricity-calculator.cy/).

## Where the numbers come from

- **Fuel adjustments** are imported from the EAC website by the `app:import-eac-data` command, which the scheduler runs twice a day (12:00 and 17:00). Each run is logged and you can see the log in the admin.
- **Tariffs** (per tariff code) and **charges** such as VAT, the Public Service Obligation and the RES and ES Fund are entered in the admin.

## API

The API has two endpoints. Both are `GET`, need no key and are limited to 60 requests a minute per IP.

### `GET /api/getCurrentRate`

The current cost of one kWh in euro, with a breakdown. Parameters:

- `tariffCode`: `01` single-rate domestic (default), `02` two-rate domestic, `08` vulnerable customers.
- `creditUnits`: `true`/`1` if the kWh is covered by credit units from net metering (default `false`).

```bash
curl "https://electricity-calculator.cy/api/getCurrentRate?tariffCode=01"
```

```json
{
  "measurement": "€/kWh",
  "total": 0.335775,
  "breakdown": {
    "electricityGeneration": 0.1789,
    "networkUsage": 0.0393,
    "fuelAdjustment": 0.096314,
    "publicServiceObligation": 0.00051,
    "resEsFund": 0.005,
    "vat": 0.015751
  }
}
```

### `GET /api/calculateCost`

The cost of a whole bill, worked out the same way as the web calculator. Parameters:

- `tariffCode`: as above (default `01`).
- `consumption`: kWh from the grid on the bill (tariffs 01 and 08).
- `returned`: kWh exported by solar panels under net metering (tariffs 01 and 08, default 0).
- `consumptionStandard`, `consumptionEconomy`: kWh in each period (tariff 02).
- `period`: the month the bill was issued, `YYYY-MM` (default: the latest month with data).
- `includeFixed`: include the meter-reading and supply charges (default `true`).

```bash
curl "https://electricity-calculator.cy/api/calculateCost?tariffCode=01&consumption=600&returned=200"
```

The answer has the tariff, period, the inputs, `total` in euro and a `breakdown`. Invalid input, including a parameter not listed above, answers `400` with `{"error": "..."}` saying what to change.

The full specification is in [`api.yaml`](api.yaml) (OpenAPI 3), published as JSON at [electricity-calculator.cy/api/openapi.json](https://electricity-calculator.cy/api/openapi.json). The rendered documentation is at [electricity-calculator.cy/api](https://electricity-calculator.cy/api).

## Installation/Setup

### With Laravel Sail (Docker)

The repository includes a Sail `compose.yaml` with MySQL and Redis.

1. Clone the repository.
2. Copy `.env.example` to `.env`, set `DB_HOST=mysql` and `REDIS_HOST=redis`, and customise the rest. `EAC_ADJUSTMENT_URL` is optional: it defaults to EAC's fuel price adjustment page.
3. Install the PHP dependencies (this needs PHP and Composer on the host, or see the [Sail documentation](https://laravel.com/docs/sail#installing-composer-dependencies-for-existing-projects)): `composer install`
4. Start the containers: `vendor/bin/sail up -d`
5. Generate an application key and run the migrations: `vendor/bin/sail artisan key:generate` and `vendor/bin/sail artisan migrate`
6. Create an admin user: `vendor/bin/sail artisan make:filament-user`
7. Install and build the front end: `vendor/bin/sail npm install` and `vendor/bin/sail npm run dev`
8. Enter the tariffs and charges in the admin, then import the fuel adjustments once: `vendor/bin/sail artisan app:import-eac-data`

### Without Docker

You need PHP 8.4, Composer, Node.js and a MySQL database.

1. Clone the repository.
2. Run `composer install` and `npm install`.
3. Copy `.env.example` to `.env`, then set the database credentials.
4. Run `php artisan key:generate`, `php artisan migrate` and `php artisan make:filament-user`.
5. Run `php artisan serve` and `npm run dev`.
6. Enter the tariffs and charges in the admin, then run `php artisan app:import-eac-data` once.

To keep the fuel adjustments current, run the Laravel scheduler (`php artisan schedule:run` every minute from cron).

There is no public sign-up. Admin users are created with `php artisan make:filament-user`, sign in at `/admin/login` and change their password on the admin's profile page.

## Deployment

The live site is deployed by a git push to the server.

## License

The Cyprus Electricity Calculator is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

<?php

use App\Classes\EacAdjustmentParser;
use App\Exceptions\EacPageException;
use Carbon\Carbon;

function eacPage(): string
{
    return file_get_contents(__DIR__.'/../Fixtures/eac-fuel-adjustment-2026-12-09.html');
}

/**
 * @return array{adjustments: list<array<string, mixed>>, rejected: list<string>}
 */
function parseAt(string $html, string $today): array
{
    return (new EacAdjustmentParser)->parse($html, Carbon::parse($today));
}

it('reads the twelve published months of 2026, LOW voltage', function () {
    $result = parseAt(eacPage(), '2026-12-09');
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
    $html = str_replace('January 2027', 'January', eacPage());
    $months = collect(parseAt($html, $today)['adjustments'])->pluck('start_date');

    expect($months->first())->toBe('2026-01-01')->and($months->last())->toBe('2026-12-01');
})->with(['in December' => '2026-12-09', 'in January' => '2027-01-15']);

it('rejects only the month that is out of range', function (string $from, string $to, string $field) {
    $result = parseAt(str_replace($from, $to, eacPage()), '2026-12-09');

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
        eacPage(),
    );

    expect($html)->not->toBe(eacPage());

    parseAt($html, '2026-12-09');
})->throws(EacPageException::class);

it('throws when there is no EAC table', function () {
    parseAt('<html><body><p>Page moved</p></body></html>', '2026-12-09');
})->throws(EacPageException::class);

it('throws when the table has no months', function () {
    parseAt('<html><body><table class="eac-table"><thead><tr><th>VOLTAGE</th></tr></thead><tbody></tbody></table></body></html>', '2026-12-09');
})->throws(EacPageException::class);

it('throws on a month label that is not a month', function () {
    parseAt(str_replace('>January 2027<', '>Soon<', eacPage()), '2026-12-09');
})->throws(EacPageException::class);

it('copes with non-breaking and zero-width spaces in labels', function () {
    $html = str_replace(['January 2027', '>March<'], ['January&nbsp;2027', ">March\u{200B}<"], eacPage());

    expect(parseAt($html, '2026-12-09')['adjustments'])->toHaveCount(12);
});

it('saves a month with an empty Revised cell, with revised null', function () {
    $html = str_replace('<strong>9,6314</strong>', '', eacPage());
    $december = collect(parseAt($html, '2026-12-09')['adjustments'])->firstWhere('start_date', '2026-12-01');

    expect($december['revised_fuel_adjustment_price'])->toBeNull();
});

it('keeps a negative adjustment', function () {
    $html = str_replace('<td>2,6701</td>', '<td>-1,2345</td>', eacPage());
    $may = collect(parseAt($html, '2026-12-09')['adjustments'])->firstWhere('start_date', '2026-05-01');

    expect($may['total'])->toBe(-0.012345);
});

it('ignores other tables on the page', function () {
    $html = str_replace('<body>', '<body><table><tr><td>LOW</td><td>1</td></tr></table>', eacPage());

    expect(parseAt($html, '2026-12-09')['adjustments'])->toHaveCount(12);
});

it('throws when EAC adds a column to the rows', function () {
    $html = str_replace('<td class="level">LOW</td>', '<td class="level">LOW</td><td>1,0000</td>', eacPage());

    parseAt($html, '2026-12-09');
})->throws(EacPageException::class);

it('throws when the Monthly and Bimonthly columns swap', function () {
    $html = preg_replace(
        '/Monthly<br \/>\s*Consumers(.*?)Bimonthly<br \/>\s*Consumers/s',
        'Bimonthly<br /> Consumers$1Monthly<br /> Consumers',
        eacPage(),
        1,
    );

    expect($html)->not->toBe(eacPage());

    parseAt($html, '2026-12-09');
})->throws(EacPageException::class);

it('throws when a month has no LOW row', function () {
    parseAt(str_replace('>LOW<', '>LV<', eacPage()), '2026-12-09');
})->throws(EacPageException::class);

it('reads a fuel price with a thousands separator', function (string $price) {
    $html = str_replace('>983,33<', ">{$price}<", eacPage());
    $december = collect(parseAt($html, '2026-12-09')['adjustments'])->firstWhere('start_date', '2026-12-01');

    expect($december['weighted_average_fuel_price'])->toBe(1003.25);
})->with(['dot' => '1.003,25', 'space' => "1\u{00A0}003,25"]);

it('rejects a month with a cell that is not a number', function () {
    $result = parseAt(str_replace('<td>2,6701</td>', '<td>–</td>', eacPage()), '2026-12-09');

    expect($result['adjustments'])->toHaveCount(11)
        ->and($result['rejected'][0])->toStartWith('2026-05');
});

it('throws when a guessed year would put the table a year early', function () {
    $html = str_replace('January 2027', 'January', eacPage());

    parseAt($html, '2026-11-30');
})->throws(EacPageException::class);

it('trusts a written year even when the page is months old', function () {
    $months = collect(parseAt(eacPage(), '2027-06-01')['adjustments'])->pluck('start_date');

    expect($months->last())->toBe('2026-12-01');
});

it('skips an eac-table without months', function () {
    $html = str_replace('<body>', '<body><table class="eac-table"><tr><td>Other</td></tr></table>', eacPage());

    expect(parseAt($html, '2026-12-09')['adjustments'])->toHaveCount(12);
});

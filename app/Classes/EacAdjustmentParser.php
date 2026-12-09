<?php

namespace App\Classes;

use App\Exceptions\EacPageException;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Reads the fuel adjustment table on EAC's fuel price adjustment page.
 *
 * Each month is a block of three rows (HIGH, MEDIUM, LOW). Only the LOW row
 * is read, and the month comes from the Bimonthly consumers label.
 *
 * @phpstan-type AdjustmentRow array{start_date: string, end_date: string, weighted_average_fuel_price: float, fuel_adjustment_coefficient: float, total: float, fuel: float, co2_emissions: float, cosmos: float, revised_fuel_adjustment_price: ?float}
 */
class EacAdjustmentParser
{
    private const MONTHS = [
        'January', 'February', 'March', 'April', 'May', 'June',
        'July', 'August', 'September', 'October', 'November', 'December',
    ];

    /**
     * @return array{adjustments: list<AdjustmentRow>, rejected: list<string>}
     */
    public function parse(string $html, CarbonInterface $today): array
    {
        $blocks = $this->readBlocks($html);
        $months = $this->resolveMonths($blocks, $today);

        $adjustments = [];
        $rejected = [];

        foreach ($blocks as $index => $block) {
            if ($block['total'] === null) {
                continue;
            }

            $month = $months[$index];
            $problem = $this->rangeProblem($block);

            if ($problem !== null) {
                $rejected[] = $month->format('Y-m').': '.$problem;

                continue;
            }

            $adjustments[] = [
                'start_date' => $month->copy()->startOfMonth()->toDateString(),
                'end_date' => $month->copy()->endOfMonth()->toDateString(),
                'weighted_average_fuel_price' => $block['price'],
                'fuel_adjustment_coefficient' => $block['coefficient'],
                'total' => $this->centToEuro($block['total']),
                'fuel' => $this->centToEuro($block['fuel'] ?? 0.0),
                'co2_emissions' => $this->centToEuro($block['co2'] ?? 0.0),
                'cosmos' => $this->centToEuro($block['cosmos'] ?? 0.0),
                'revised_fuel_adjustment_price' => $block['revised'] === null ? null : $this->centToEuro($block['revised']),
            ];
        }

        return ['adjustments' => $adjustments, 'rejected' => $rejected];
    }

    /**
     * @return list<array{month: int, year: ?int, label: string, price: ?float, coefficient: ?float, total: ?float, fuel: ?float, co2: ?float, cosmos: ?float, revised: ?float}>
     */
    private function readBlocks(string $html): array
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($document);
        $table = $xpath->query("//table[contains(concat(' ', normalize-space(@class), ' '), ' eac-table ')][.//td[contains(concat(' ', normalize-space(@class), ' '), ' month ')]]")->item(0);

        if (! $table instanceof DOMElement) {
            throw new EacPageException('The fuel adjustment table (table.eac-table) is not on the page.');
        }

        $this->checkHeader($xpath, $table);

        $blocks = [];
        $current = null;

        foreach ($xpath->query('.//tr[td]', $table) as $row) {
            $monthCells = $xpath->query("td[contains(concat(' ', normalize-space(@class), ' '), ' month ')]", $row);

            if ($monthCells->length > 0) {
                if ($current !== null) {
                    $blocks[] = $this->closeBlock($current);
                }

                $label = $this->text($monthCells->item($monthCells->length - 1));
                $priceCell = $xpath->query("td[contains(concat(' ', normalize-space(@class), ' '), ' price ')]", $row)->item(0);
                $current = [
                    ...$this->readLabel($label),
                    'label' => $label,
                    'price' => $priceCell === null ? null : $this->number($this->text($priceCell)),
                    'coefficient' => null, 'total' => null, 'fuel' => null, 'co2' => null, 'cosmos' => null, 'revised' => null,
                    'has_low_row' => false,
                ];
            }

            $levelCell = $xpath->query("td[contains(concat(' ', normalize-space(@class), ' '), ' level ')]", $row)->item(0);

            if ($current === null || $levelCell === null || strtoupper($this->text($levelCell)) !== 'LOW') {
                continue;
            }

            $values = [];
            foreach ($xpath->query("td[not(contains(concat(' ', normalize-space(@class), ' '), ' level '))]", $row) as $cell) {
                $values[] = $this->number($this->text($cell));
            }

            if (count($values) !== 6) {
                throw new EacPageException(sprintf(
                    'The LOW row for "%s" has %d value cells, expected 6 (coefficient, Total, Fuel, CO2, COSMOS, Revised).',
                    $current['label'],
                    count($values),
                ));
            }

            [$current['coefficient'], $current['total'], $current['fuel'], $current['co2'], $current['cosmos'], $current['revised']] = $values;
            $current['has_low_row'] = true;
        }

        if ($current !== null) {
            $blocks[] = $this->closeBlock($current);
        }

        if ($blocks === []) {
            throw new EacPageException('The fuel adjustment table has no months.');
        }

        return $blocks;
    }

    /**
     * Checks the header still has the columns in the order the rows are read in.
     */
    private function checkHeader(DOMXPath $xpath, DOMElement $table): void
    {
        $headers = [];
        foreach ($xpath->query('.//th', $table) as $cell) {
            $headers[] = strtolower($this->text($cell));
        }

        $expected = ['monthly consumers', 'bimonthly consumers', 'total', 'fuel', 'co2 emissions', 'cosmos'];
        $position = -1;
        foreach ($expected as $label) {
            $found = array_search($label, array_slice($headers, $position + 1), true);

            if ($found === false) {
                throw new EacPageException(sprintf(
                    'The fuel adjustment table header has changed: "%s" is missing or out of order.',
                    $label,
                ));
            }

            $position += $found + 1;
        }
    }

    /**
     * @template T of array{label: string, has_low_row: bool}
     *
     * @param  T  $block
     * @return T
     */
    private function closeBlock(array $block): array
    {
        if (! $block['has_low_row']) {
            throw new EacPageException(sprintf('The block for "%s" has no LOW voltage row.', $block['label']));
        }

        return $block;
    }

    /**
     * Gives each block its month. A label with a year anchors the sequence;
     * otherwise the newest block is taken to be no later than next month.
     * Blocks must run one month apart.
     *
     * When no label has a year, the newest published month must also fall
     * between three months ago and next month, or the guess is not trusted.
     *
     * @param  list<array{month: int, year: ?int, label: string, total: ?float}>  $blocks
     * @return list<Carbon>
     */
    private function resolveMonths(array $blocks, CarbonInterface $today): array
    {
        $anchorIndex = array_key_last($blocks);
        foreach ($blocks as $index => $block) {
            if ($block['year'] !== null) {
                $anchorIndex = $index;
            }
        }

        $anchor = $blocks[$anchorIndex];
        $year = $anchor['year'];
        if ($year === null) {
            $nextMonth = Carbon::instance($today)->startOfMonth()->addMonth();
            $year = $anchor['month'] <= $nextMonth->month ? $nextMonth->year : $nextMonth->year - 1;
        }
        $anchorMonth = Carbon::create($year, $anchor['month'], 1);

        $months = [];
        foreach ($blocks as $index => $block) {
            $expected = $anchorMonth->copy()->addMonths($index - $anchorIndex);

            if ($block['month'] !== $expected->month || ($block['year'] !== null && $block['year'] !== $expected->year)) {
                throw new EacPageException(sprintf(
                    'The fuel adjustment months are out of order: expected %s, found "%s".',
                    $expected->format('F Y'),
                    $block['label'],
                ));
            }

            $months[] = $expected;
        }

        if ($anchor['year'] === null) {
            $this->checkGuessedYear($blocks, $months, $today);
        }

        return $months;
    }

    /**
     * @param  list<array{total: ?float}>  $blocks
     * @param  list<Carbon>  $months
     */
    private function checkGuessedYear(array $blocks, array $months, CarbonInterface $today): void
    {
        $published = array_keys(array_filter($blocks, fn (array $block): bool => $block['total'] !== null));

        if ($published === []) {
            return;
        }

        $newest = $months[end($published)];
        $thisMonth = Carbon::instance($today)->startOfMonth();

        if ($newest->lt($thisMonth->copy()->subMonths(3)) || $newest->gt($thisMonth->copy()->addMonth())) {
            throw new EacPageException(sprintf(
                'No month on the page has a year, and the newest published month works out as %s, too far from today to trust.',
                $newest->format('F Y'),
            ));
        }
    }

    /**
     * @return array{month: int, year: ?int}
     */
    private function readLabel(string $label): array
    {
        if (! preg_match('/^('.implode('|', self::MONTHS).')(?: (\d{4}))?$/i', $label, $matches)) {
            throw new EacPageException(sprintf('"%s" is not a month.', $label));
        }

        $month = array_search(ucfirst(strtolower($matches[1])), self::MONTHS, true) + 1;

        return ['month' => $month, 'year' => isset($matches[2]) ? (int) $matches[2] : null];
    }

    /**
     * @param  array{price: ?float, coefficient: ?float, total: ?float, revised: ?float}  $block
     */
    private function rangeProblem(array $block): ?string
    {
        foreach ($block as $field => $value) {
            if (is_float($value) && is_nan($value)) {
                return sprintf('%s is not a number', $field);
            }
        }

        $price = $block['price'];
        if ($price === null || $price < 100 || $price > 3000) {
            return sprintf('weighted average fuel price %s is outside 100 to 3000', $price ?? 'missing');
        }

        $coefficient = $block['coefficient'];
        if ($coefficient === null || $coefficient <= 0 || $coefficient >= 0.01) {
            return sprintf('fuel adjustment coefficient %s is outside 0 to 0.01', $coefficient ?? 'missing');
        }

        foreach (['total' => $block['total'], 'revised' => $block['revised']] as $field => $cent) {
            if ($cent !== null && ($cent < -50 || $cent > 50)) {
                return sprintf('%s %s cent/kWh is outside -50 to 50', $field, $cent);
            }
        }

        return null;
    }

    private function text(DOMElement $cell): string
    {
        $text = str_replace(["\u{00A0}", "\u{200B}"], ' ', $cell->textContent);

        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * Reads a number written with a decimal comma, and maybe a thousands
     * separator (1.003,25 or 1 003,25). Returns NAN for text that isn't one.
     */
    private function number(string $text): ?float
    {
        if ($text === '') {
            return null;
        }

        if (str_contains($text, ',')) {
            $text = str_replace(['.', ' '], '', $text);
        }

        $text = str_replace(',', '.', $text);

        return is_numeric($text) ? (float) $text : NAN;
    }

    private function centToEuro(float $cent): float
    {
        return round($cent / 100, 6);
    }
}

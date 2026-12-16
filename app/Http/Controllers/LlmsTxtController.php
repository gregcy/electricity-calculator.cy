<?php

namespace App\Http\Controllers;

use App\Traits\EACTrait;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\App;

/**
 * /llms.txt: a markdown guide for AI assistants, with today's prices and
 * ready-to-use API examples. Always in English.
 */
class LlmsTxtController extends Controller
{
    use EACTrait;

    public function show(): Response
    {
        App::setLocale('en');

        $current = $this->currentRates();
        $periodLabel = $current === null
            ? null
            : $this->localizeDates([$current['period']])[$current['period']];

        return response()
            ->view('llms', [
                'current' => $current,
                'periodLabel' => $periodLabel,
            ])
            ->header('Content-Type', 'text/markdown; charset=utf-8');
    }
}

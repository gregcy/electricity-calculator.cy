<?php

namespace App\Http\Concerns;

use Illuminate\Http\Request;

/**
 * Laravel's boolean rule accepts 1/0 but not the strings "true"/"false",
 * which is what most API clients (and agents) send for a boolean.
 */
trait NormalizesBooleanStrings
{
    /**
     * Rewrite "true"/"false" (any case) to real booleans for the given keys.
     *
     * @param  array<int, string>  $keys
     */
    public function normalizeBooleanStrings(Request $request, array $keys): void
    {
        foreach ($keys as $key) {
            $value = $request->input($key);
            if (is_string($value) && in_array(strtolower($value), ['true', 'false'], true)) {
                $request->merge([$key => strtolower($value) === 'true']);
            }
        }
    }
}

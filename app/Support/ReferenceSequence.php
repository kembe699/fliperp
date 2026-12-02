<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

/**
 * The next number in a PREFIX-0001 style sequence: one more than the highest
 * PREFIX-<digits> already used in the given (company-scoped) query, so hand-
 * typed numbers like "JE-093" are continued and odd ones ("j3") are ignored.
 */
class ReferenceSequence
{
    public static function next(Builder $query, string $column, string $prefix, int $pad): string
    {
        $pattern = '^'.preg_quote($prefix, '/').'-([0-9]+)$';
        $max = (int) (clone $query)
            ->whereRaw("{$column} ~ ?", [$pattern])
            ->selectRaw("MAX(CAST(SUBSTRING({$column} FROM ?) AS BIGINT)) AS max_number", [$pattern])
            ->value('max_number');

        $n = $max + 1;
        do {
            $candidate = $prefix.'-'.str_pad((string) $n++, $pad, '0', STR_PAD_LEFT);
        } while ((clone $query)->where($column, $candidate)->exists());

        return $candidate;
    }
}

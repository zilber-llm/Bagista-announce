<?php

namespace Norea\Announce\Tests\Support;

final class Sql
{
    /** Ignore database-driver-specific quoting and whitespace when checking query shape. */
    private static function normalize(string $query): string
    {
        return trim(preg_replace('/\s+/', ' ', str_replace(['`', '"', '[', ']'], '', strtolower($query))));
    }

    /** Count reads scoped to any of the specified table name patterns. */
    public static function reads(string $query, string $tablePattern): bool
    {
        $query = self::normalize($query);

        return str_starts_with($query, 'select ') && preg_match('/\b(?:from|join) (?:[a-z0-9_]+\.)?(?:'.$tablePattern.')\b/i', $query) === 1;
    }

    /** Count inserts by target table, independent of quoting convention. */
    public static function inserts(string $query, string $table): bool
    {
        return preg_match('/^insert into (?:[a-z0-9_]+\.)?'.preg_quote($table, '/').'\b/i', self::normalize($query)) === 1;
    }
}

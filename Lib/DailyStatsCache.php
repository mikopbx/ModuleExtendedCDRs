<?php
/*
 * MikoPBX - free phone system for small business
 * Copyright © 2017-2026 Alexey Portnov and Nikolay Beketov
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along with this program.
 * If not, see <https://www.gnu.org/licenses/>.
 */

namespace Modules\ModuleExtendedCDRs\Lib;

/**
 * Keeps the per-day statistics cache (daily_call_stats) consistent with cdr_general.
 *
 * A completed day was cached once and never recomputed, but calls of that day keep arriving
 * later (initial/back-fill synchronization, sync lag, worker downtime). The cache then
 * undercounted the unfiltered statistics (boffart, November: 3602 cached vs 11940 real).
 * Now every batch that writes call legs drops the cache of the days those legs belong to,
 * in the same transaction, and caches built by older module versions are discarded once.
 *
 * $db is a Phalcon DB adapter (execute(), fetchOne()); the same interface is stubbed in tests.
 */
final class DailyStatsCache
{
    /** Bump to discard every cached day built by an older algorithm. */
    public const VERSION = '2';

    private const META_TABLE = 'daily_call_stats_meta';

    /**
     * Distinct 'YYYY-MM-DD' days of the given call legs (objects or arrays with 'start').
     *
     * @param iterable $records
     * @return string[]
     */
    public static function datesOf(iterable $records): array
    {
        $dates = [];
        foreach ($records as $record) {
            $start = is_array($record) ? ($record['start'] ?? '') : ($record->start ?? '');
            $date = substr((string)$start, 0, 10);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1) {
                $dates[$date] = true;
            }
        }
        $dates = array_keys($dates);
        sort($dates);
        return $dates;
    }

    /**
     * Drops the cached statistics of the given days; they are recomputed on the next request.
     *
     * @param object   $db
     * @param string[] $dates
     */
    public static function invalidate($db, array $dates): int
    {
        $dropped = 0;
        foreach (array_chunk(array_values(array_unique($dates)), 500) as $chunk) {
            $placeholders = implode(', ', array_fill(0, count($chunk), '?'));
            if ($db->execute("DELETE FROM daily_call_stats WHERE date IN ($placeholders)", $chunk) !== true) {
                throw new \RuntimeException('daily_stats_invalidate_failed');
            }
            $dropped += count($chunk);
        }
        return $dropped;
    }

    /**
     * Discards the whole cache once when it was built by an older module version.
     *
     * @param object $db
     * @return bool True when the cache was discarded.
     */
    public static function upgrade($db): bool
    {
        $db->execute('CREATE TABLE IF NOT EXISTS ' . self::META_TABLE . ' (key TEXT PRIMARY KEY, value TEXT)');
        $row = $db->fetchOne('SELECT value FROM ' . self::META_TABLE . " WHERE key = 'version'");
        $current = is_array($row) ? (string)($row['value'] ?? $row[0] ?? '') : '';
        if ($current === self::VERSION) {
            return false;
        }
        $db->execute('DELETE FROM daily_call_stats');
        $db->execute('INSERT OR REPLACE INTO ' . self::META_TABLE . " (key, value) VALUES ('version', ?)", [self::VERSION]);
        return true;
    }
}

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

use PDO;

/**
 * Corrects call types stored before CallDirection existed, once per VERSION. A large history takes
 * about a minute, so ConnectorDB advances steps() for a few seconds per cycle. Every step is a small
 * transaction or a bounded read; after an interruption the upgrade starts over and skips what is done.
 */
final class CallTypeUpgrade
{
    /** A new version re-examines incoming calls only: a wrong "outgoing" or "internal" is not reverted. */
    public const VERSION = '2';

    private const META_TABLE = 'call_type_upgrade_meta';
    private const BATCH = 500;
    private const SCAN = 20000;
    private const RECALL_WINDOW = 3600;

    /** @return int|null Number of corrected calls; null when the upgrade is already done. */
    public static function run(PDO $db): ?int
    {
        $steps = self::steps($db);
        foreach ($steps as $ignored) {
            continue;
        }
        return $steps->getReturn();
    }

    /** Yields after every step; returns the same as run(). */
    public static function steps(PDO $db): \Generator
    {
        $db->exec('CREATE TABLE IF NOT EXISTS ' . self::META_TABLE . ' (key TEXT PRIMARY KEY, value TEXT)');
        if ($db->query('SELECT value FROM ' . self::META_TABLE . " WHERE key = 'version'")->fetchColumn() === self::VERSION) {
            return null;
        }
        [$changes, $phones] = yield from self::plan($db);
        foreach ($changes as $type => $linkedIds) {
            foreach (array_chunk($linkedIds, self::BATCH) as $batch) {
                self::transaction($db, static function () use ($db, $type, $batch): void {
                    self::apply($db, (string)$type, $batch);
                });
                yield;
            }
        }
        yield from self::refreshRecalls($db, $phones);
        self::transaction($db, static function () use ($db): void {
            $db->exec('DELETE FROM daily_call_stats');
            $db->prepare('INSERT OR REPLACE INTO ' . self::META_TABLE . " (key, value) VALUES ('version', ?)")->execute([self::VERSION]);
        });
        return array_sum(array_map('count', $changes));
    }

    /** Gives the calls a new type and the states ConnectorDB would give to new calls of this type. */
    private static function apply(PDO $db, string $type, array $linkedIds): void
    {
        $in = implode(',', array_fill(0, count($linkedIds), '?'));
        // See ConnectorDB::setBasicCallType() and the transfer rule of updateRecallTransferStates().
        $db->prepare("UPDATE cdr_general SET typeCall = ?, stateCall = CASE
                WHEN CAST(billsec AS INTEGER) = 0 THEN '4'
                WHEN EXISTS (SELECT 1 FROM cdr_general AS e WHERE e.linkedid = cdr_general.linkedid
                    AND CAST(e.billsec AS INTEGER) > 0 AND e.start < cdr_general.start) THEN '2'
                ELSE '1' END WHERE linkedid IN ($in)")->execute(array_merge([$type], $linkedIds));
        self::deleteQueueRows($db, $linkedIds);
    }

    /** The queue report holds incoming calls only. */
    public static function deleteQueueRows(PDO $db, array $linkedIds): void
    {
        foreach (array_chunk($linkedIds, self::BATCH) as $batch) {
            $db->prepare('DELETE FROM cdr_queue WHERE linkedid IN (' . implode(',', array_fill(0, count($batch), '?')) . ')')->execute($batch);
        }
    }

    /**
     * An outgoing call reveals an employee of an external PBX: calls from this number stored earlier
     * as incoming become internal, and missed calls they closed are examined again. Works inside the
     * caller's transaction, after the states of the current batch are stored.
     *
     * @param array $leg First leg of the outgoing call.
     * @return string[] Days (YYYY-MM-DD) of the corrected calls.
     */
    public static function correctCallsOfEmployee(PDO $db, array $leg): array
    {
        $rows = $db->prepare("SELECT linkedid, start, src_num, dst_num, src_chan, dst_chan, did, from_account FROM cdr_general AS c
            WHERE srcIndex = ? AND src_num = ? AND from_account = ? AND +typeCall IN (2, 3) AND linkedid <> ''
              AND id = (SELECT id FROM cdr_general AS f WHERE f.linkedid = c.linkedid ORDER BY f.start, f.id LIMIT 1)");
        $rows->execute([(string)($leg['srcIndex'] ?? ''), (string)$leg['src_num'], (string)$leg['from_account']]);
        $linkedIds = $days = $times = [];
        foreach ($rows->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (CallDirection::detect($row) === CallDirection::INCOMING) {
                $linkedIds[] = $row['linkedid'];
                $days[substr((string)$row['start'], 0, 10)] = true;
                $times[] = (int)strtotime((string)$row['start']);
            }
        }
        if ($linkedIds === []) {
            return [];
        }
        foreach (array_chunk($linkedIds, self::BATCH) as $batch) {
            self::apply($db, CallDirection::INNER, $batch);
        }
        return array_keys($days + self::repairRecalls($db, (string)$leg['srcIndex'], min($times), max($times)));
    }

    /**
     * Calls of an employee taken for a client marked missed calls of his number as "client called back".
     * Replays the hours around such missed calls.
     *
     * @return array<string,true> Days of the changed missed calls.
     */
    private static function repairRecalls(PDO $db, string $phone, int $from, int $to): array
    {
        if ($phone === '') {
            return [];
        }
        $rows = $db->prepare('SELECT start, srcIndex, dstIndex FROM cdr_general
            WHERE (srcIndex = ? OR dstIndex = ?) AND +typeCall = 3 AND stateCall = 5 AND +start >= ? AND +start <= ? ORDER BY start');
        $rows->execute([$phone, $phone, self::time($from - self::RECALL_WINDOW), self::time($to + 1)]);
        $windows = [];
        foreach ($rows->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $time = (int)strtotime((string)$row['start']);
            $last = count($windows) - 1;
            if ($last < 0 || $time - $windows[$last]['to'] > 2 * self::RECALL_WINDOW) {
                $windows[++$last] = ['from' => $time, 'to' => $time, 'phones' => []];
            }
            $windows[$last]['to'] = $time;
            $windows[$last]['phones'] += [(string)$row['srcIndex'] => true, (string)$row['dstIndex'] => true];
        }
        $days = [];
        $rows = $db->prepare('SELECT id, linkedid, start, typeCall, stateCall, srcIndex, dstIndex FROM cdr_general
            WHERE start >= ? AND start <= ? ORDER BY start, id');
        foreach ($windows as $window) {
            unset($window['phones']['']);
            // The mark of a missed call depends only on calls of the next hour.
            $rows->execute([self::time($window['from'] - self::RECALL_WINDOW), self::time($window['to'] + 2 * self::RECALL_WINDOW)]);
            $open = $states = $stored = $times = $related = $updates = [];
            while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
                if (isset($window['phones'][$row['srcIndex']]) || isset($window['phones'][$row['dstIndex']])) {
                    $related[(string)$row['linkedid']] = true;
                }
                self::replay($row, (int)strtotime((string)$row['start']), null, $open, $states, $stored, $times);
            }
            $rows->closeCursor();
            foreach ($states as $id => $state) {
                if (isset($related[$id]) && $stored[$id] !== $state && $times[$id] <= $window['to'] + self::RECALL_WINDOW) {
                    $updates[$state][] = (string)$id;
                    $days[date('Y-m-d', $times[$id])] = true;
                }
            }
            foreach ($updates as $state => $linkedIds) {
                foreach (array_chunk($linkedIds, self::BATCH) as $batch) {
                    self::setMissedState($db, (string)$state, $batch);
                }
            }
        }
        return $days;
    }

    private static function time(int $timestamp): string
    {
        return date('Y-m-d H:i:s', $timestamp);
    }

    /**
     * An incoming call from a number that is itself an employee of the same external PBX.
     */
    public static function isCallFromEmployee(PDO $db, array $leg): bool
    {
        if (!CallDirection::isImported($leg) || (string)$leg['src_num'] === '') {
            return false;
        }
        $rows = $db->prepare('SELECT src_num, dst_num, src_chan, dst_chan, did, from_account FROM cdr_general WHERE srcIndex = ? AND src_num = ? AND from_account = ?');
        $rows->execute([(string)($leg['srcIndex'] ?? ''), (string)$leg['src_num'], (string)$leg['from_account']]);
        while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
            if (CallDirection::detect($row) === CallDirection::OUTGOING) {
                $rows->closeCursor();
                return true;
            }
        }
        return false;
    }

    /** Returns array{0:array<string,string[]>,1:array<string,true>}: new type => calls, and phones they touch. */
    private static function plan(PDO $db): \Generator
    {
        $employees = $phones = [];
        foreach (self::firstLegs($db) as $row) {
            if ($row === null) {
                yield;
                continue;
            }
            if (CallDirection::isImported($row) && CallDirection::detect($row) === CallDirection::OUTGOING) {
                $employees[$row['from_account'] . '|' . $row['src_num']] = true;
            }
            // All imported phones, not only the changed ones: an interrupted run may have left states behind.
            $phones[(string)$row['srcIndex']] = $phones[(string)$row['dstIndex']] = true;
        }
        $changes = [];
        foreach (self::firstLegs($db) as $row) {
            if ($row === null) {
                yield;
                continue;
            }
            if (!in_array((string)$row['typeCall'], ['2', '3'], true)) {
                // Recognized by HistoryParser or corrected by an interrupted run; an older module
                // version may have left it the states of a missed call.
                if (in_array((string)$row['stateCall'], ['3', '5', '6', '7'], true)) {
                    $changes[(string)$row['typeCall']][] = $row['linkedid'];
                }
                continue;
            }
            $type = CallDirection::detect($row);
            if ($type === CallDirection::INCOMING && isset($employees[$row['from_account'] . '|' . $row['src_num']])) {
                $type = CallDirection::INNER;
            }
            if ($type === CallDirection::OUTGOING || $type === CallDirection::INNER) {
                $changes[$type][] = $row['linkedid'];
            }
        }
        unset($phones['']);
        return [$changes, $phones];
    }

    /** First legs of imported and PBX-originated calls; null marks a pause between portions. */
    private static function firstLegs(PDO $db): \Generator
    {
        $last = (int)$db->query('SELECT MAX(id) FROM cdr_general')->fetchColumn();
        $rows = $db->prepare("SELECT linkedid, src_num, dst_num, src_chan, dst_chan, did, from_account, typeCall, stateCall, srcIndex, dstIndex
            FROM cdr_general AS c
            WHERE id > ? AND id <= ? AND linkedid <> '' AND (from_account LIKE 'fs-%' OR (src_chan LIKE 'Local/%' AND did = '' AND from_account = ''))
              AND id = (SELECT id FROM cdr_general AS f WHERE f.linkedid = c.linkedid ORDER BY f.start, f.id LIMIT 1)");
        for ($from = 0; $from < $last; $from += self::SCAN) {
            $rows->execute([$from, $from + self::SCAN]);
            while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
                yield $row;
            }
            $rows->closeCursor(); // Nothing stays open while the worker does its own work.
            yield null;
        }
    }

    /**
     * Replays "called back" marks of missed calls for the given phones, as
     * ConnectorDB::resolveMissedByCallback() does: a call closes the latest open missed call of the
     * phone within an hour. Before the correction outgoing calls closed them on behalf of clients.
     */
    private static function refreshRecalls(PDO $db, array $phones): \Generator
    {
        $open = $states = $stored = $times = [];
        // The unary plus keeps SQLite on the start index: no sorting of the whole history.
        $rows = $db->prepare('SELECT id, linkedid, start, typeCall, stateCall, srcIndex, dstIndex FROM cdr_general
            WHERE start >= ? AND (start > ? OR +id > ?) ORDER BY start, id LIMIT ' . self::SCAN);
        [$lastStart, $lastId, $time] = ['', 0, 0];
        while (true) {
            $rows->execute([$lastStart, $lastStart, $lastId]);
            $count = 0;
            while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
                $count++;
                [$lastStart, $lastId] = [(string)$row['start'], (int)$row['id']];
                $time = (int)strtotime($lastStart) ?: $time;
                self::replay($row, $time, $phones, $open, $states, $stored, $times);
            }
            $rows->closeCursor();
            if ($count < self::SCAN) {
                break;
            }
            yield;
        }
        $recent = $old = [];
        foreach ($states as $id => $state) {
            if ($stored[$id] !== $state) {
                // A callback stored from now on can close only a missed call of the last hour.
                if ($times[$id] >= $time - 2 * self::RECALL_WINDOW) {
                    $recent[$state][] = (string)$id;
                } else {
                    $old[$state][] = (string)$id;
                }
            }
        }
        // No pause between the end of the reading and this write: a callback would be lost in it.
        self::transaction($db, static function () use ($db, $recent): void {
            foreach ($recent as $state => $linkedIds) {
                foreach (array_chunk($linkedIds, self::BATCH) as $batch) {
                    self::setMissedState($db, (string)$state, $batch);
                }
            }
        });
        yield;
        foreach ($old as $state => $linkedIds) {
            foreach (array_chunk($linkedIds, self::BATCH) as $batch) {
                self::transaction($db, static function () use ($db, $state, $batch): void {
                    self::setMissedState($db, (string)$state, $batch);
                });
                yield;
            }
        }
    }

    /** @param array|null $phones Phones whose missed calls are replayed; null means all. */
    private static function replay(array $row, int $time, ?array $phones, array &$open, array &$states, array &$stored, array &$times): void
    {
        $id = (string)$row['linkedid'];
        // Integer columns come as integers since PHP 8.1.
        [$type, $state] = [(string)$row['typeCall'], (string)$row['stateCall']];
        if ($id === '') {
            return;
        }
        if ($type === '3') {
            if (in_array($state, ['3', '5', '6'], true) && ($phones === null || isset($phones[$row['srcIndex']]) || isset($phones[$row['dstIndex']]))) {
                $states[$id] = $states[$id] ?? '3';
                // Legs that disagree are always written.
                $stored[$id] = ($stored[$id] ?? $state) === $state ? $state : '';
                $times[$id] = $time;
                foreach (array_unique([$row['srcIndex'], $row['dstIndex']]) as $phone) {
                    if ((string)$phone !== '') {
                        unset($open[$phone][$id]); // The latest leg goes last.
                        $open[$phone][$id] = $time;
                    }
                }
            }
            return;
        }
        if ($type !== '1' && $type !== '2') {
            return;
        }
        $phone = $type === '2' ? $row['srcIndex'] : $row['dstIndex'];
        if ((string)$phone === '' || empty($open[$phone])) {
            return;
        }
        foreach (array_reverse($open[$phone], true) as $missed => $missedTime) {
            if ($time - $missedTime > self::RECALL_WINDOW) {
                unset($open[$phone]); // Older ones are out of the window too.
                return;
            }
            if ((string)$missed !== $id && $states[$missed] === '3') {
                $states[$missed] = $type === '2' ? '5' : '6';
                unset($open[$phone][$missed]);
                return;
            }
        }
    }

    private static function setMissedState(PDO $db, string $state, array $linkedIds): void
    {
        $db->prepare("UPDATE cdr_general SET stateCall = ? WHERE stateCall IN ('3','5','6') AND linkedid IN (" . implode(',', array_fill(0, count($linkedIds), '?')) . ')')
            ->execute(array_merge([$state], $linkedIds));
    }

    private static function transaction(PDO $db, callable $work): void
    {
        $db->beginTransaction();
        try {
            $work();
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }
}

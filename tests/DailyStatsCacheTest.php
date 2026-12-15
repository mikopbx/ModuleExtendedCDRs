<?php
// Late-arriving calls must drop the cached statistics of their day; old caches are discarded once.

declare(strict_types=1);

require_once dirname(__DIR__) . '/Lib/DailyStatsCache.php';

use Modules\ModuleExtendedCDRs\Lib\DailyStatsCache;

/** Minimal Phalcon-adapter double over PDO SQLite. */
final class StatsDb
{
    public PDO $pdo;
    public function __construct() { $this->pdo = new PDO('sqlite::memory:'); $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); }
    public function execute(string $sql, array $params = []): bool { return $this->pdo->prepare($sql)->execute($params); }
    public function fetchOne(string $sql) { $row = $this->pdo->query($sql)->fetch(PDO::FETCH_ASSOC); return $row === false ? false : $row; }
    public function dates(): array { return $this->pdo->query('SELECT date FROM daily_call_stats ORDER BY date')->fetchAll(PDO::FETCH_COLUMN); }
}

function checkCache($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . ': ' . json_encode($actual));
    }
}

$db = new StatsDb();
$db->execute('CREATE TABLE daily_call_stats (id INTEGER PRIMARY KEY, date TEXT UNIQUE, cTotal INTEGER)');
foreach (['2026-11-01', '2026-11-02', '2026-11-05', '2026-11-27'] as $d) {
    $db->execute('INSERT INTO daily_call_stats (date, cTotal) VALUES (?, 1)', [$d]);
}

// First start after the upgrade discards stale days built by the old algorithm, once.
checkCache(true, DailyStatsCache::upgrade($db), 'Old cache is discarded');
checkCache([], $db->dates(), 'Nothing left after upgrade');
$db->execute("INSERT INTO daily_call_stats (date, cTotal) VALUES ('2026-11-01', 32), ('2026-11-02', 834), ('2026-11-05', 1076)");
checkCache(false, DailyStatsCache::upgrade($db), 'Second start keeps the new cache');
checkCache(['2026-11-01', '2026-11-02', '2026-11-05'], $db->dates(), 'New cache survives a restart');

// A sync batch with legs of 1 and 5 November (objects and arrays, garbage ignored).
$legs = [
    (object)['start' => '2026-11-05 10:00:01.123'],
    ['start' => '2026-11-01 23:59:59'],
    (object)['start' => '2026-11-05 11:00:00'],
    (object)['start' => ''],
    ['start' => 'not a date'],
];
checkCache(['2026-11-01', '2026-11-05'], DailyStatsCache::datesOf($legs), 'Distinct days of the batch');
DailyStatsCache::invalidate($db, DailyStatsCache::datesOf($legs));
checkCache(['2026-11-02'], $db->dates(), 'Only the touched days are dropped');
checkCache(0, DailyStatsCache::invalidate($db, []), 'Empty batch is a no-op');

// Large back-fill batches are chunked below SQLite's parameter limit.
$many = [];
for ($i = 0; $i < 1200; $i++) { $many[] = ['start' => date('Y-m-d', 1700000000 + $i * 86400) . ' 00:00:00']; }
checkCache(1200, DailyStatsCache::invalidate($db, DailyStatsCache::datesOf($many)), 'Chunked invalidation');

echo "DailyStatsCacheTest: OK (one-time discard, per-day invalidation, chunking)\n";

<?php
// Archive over a period where older recordings left the local disk (Core S3 upload).
// Core without S3 (2024.1.x): only local files are packed, the rest is counted as missing.
// Core with S3: missing local files are fetched through Core (seam injected here), never for
// paths outside the recording root, and the downloaded copies are cleaned up afterwards.
namespace MikoPBX\Core\System {
    class Util { public static function sysLogMsg($id, $msg) {} }
    class Directories {
        const AST_MONITOR_DIR = 'monitor';
        public static $dirs = [];
        public static function getDir($name) { return self::$dirs[$name]; }
    }
}
namespace Modules\ModuleExtendedCDRs\Lib {
    class GetReport {
        public static $legs = [];
        public function __construct($acl) {}
        public function history($search, $offset, $limit, $stats) { return (object)['data' => [['4' => self::$legs]]]; }
    }
}
namespace {
    foreach (['RecordingPathResult', 'RecordingPathPolicy', 'RecordingArchiveResult', 'RecordingArchiveBuilder', 'RecordingArchiveJobs', 'RecordingArchiveService'] as $class) {
        require_once dirname(__DIR__) . '/Lib/' . $class . '.php';
    }
    use MikoPBX\Core\System\Directories;
    use Modules\ModuleExtendedCDRs\Lib\GetReport;
    use Modules\ModuleExtendedCDRs\Lib\RecordingArchiveJobs;
    use Modules\ModuleExtendedCDRs\Lib\RecordingArchiveService;

    function externalArchive(string $root, ?callable $fetch): array
    {
        $jobs = new RecordingArchiveJobs("$root/jobs");
        $job = $jobs->request('alice', ['search' => '{}', 'acl' => [], 'n' => microtime(true)], 'rev', static function () {});
        $jobs->run($job['id'], static function ($input, $progress, $target) use ($fetch) {
            return RecordingArchiveService::build($input, $progress, $target, $fetch);
        });
        $state = $jobs->status($job['id'], 'alice');
        if ($state['state'] !== 'ready') throw new RuntimeException('Archive failed: ' . json_encode($state));
        $fp = $jobs->openDownload($job['id'], $jobs->ticket($job['id'], 'alice'));
        // Unique name per run: PHP caches PharData manifests by path within the process.
        $tar = "$root/received-" . $job['id'] . '.tar';
        file_put_contents($tar, stream_get_contents($fp)); fclose($fp);
        $names = []; foreach (new PharData($tar) as $file) $names[$file->getFilename()] = $file->getContent();
        ksort($names); unlink($tar);
        $leftovers = glob("$root/jobs/*.fetch") ?: [];
        return [$names, $state, $leftovers, $jobs, $job['id']];
    }

    $root = sys_get_temp_dir() . '/archive-external-' . bin2hex(random_bytes(6));
    foreach (['monitor/2026/11/03', 'monitor/2026/11/30', 'jobs'] as $dir) mkdir("$root/$dir", 0700, true);
    Directories::$dirs = ['monitor' => "$root/monitor"];
    file_put_contents("$root/monitor/2026/11/30/today.webm", 'local recording');
    file_put_contents("$root/elsewhere.webm", 'outside');
    GetReport::$legs = [
        ['recordingfile' => "$root/monitor/2026/11/30/today.webm", 'prettyFilename' => 'today', 'core_cdr_id' => 10],
        ['recordingfile' => "$root/monitor/2026/11/03/old.webm", 'prettyFilename' => 'old', 'core_cdr_id' => 11],
        ['recordingfile' => "$root/monitor/2026/11/03/gone.webm", 'prettyFilename' => 'gone', 'core_cdr_id' => 12],
        ['recordingfile' => "$root/monitor/2026/11/03/no-core-id.webm", 'prettyFilename' => 'nocore', 'core_cdr_id' => 0],
        ['recordingfile' => '/etc/passwd.webm', 'prettyFilename' => 'outside', 'core_cdr_id' => 13],
        ['recordingfile' => "$root/monitor/../elsewhere.webm", 'prettyFilename' => 'traversal', 'core_cdr_id' => 14],
    ];

    // 1. Core without S3: StorageAdapter does not exist, nothing is fetched.
    [$names, $state, $leftovers] = externalArchive($root, null);
    if ($names !== ['today.webm' => 'local recording']) throw new RuntimeException('No-S3 content: ' . json_encode($names));
    if (($state['missing'] ?? null) !== 5) throw new RuntimeException('No-S3 missing: ' . json_encode($state));

    // 2. Core with S3: Core returns id 11 (offloaded), 404 for id 12.
    $asked = [];
    $fetch = static function (int $core, string $ext, string $dir) use (&$asked) {
        $asked[] = $core;
        if ($core !== 11) return null;
        $path = "$dir/" . bin2hex(random_bytes(4)) . ".$ext";
        file_put_contents($path, 'from s3');
        return $path;
    };
    [$names, $state, $leftovers, $jobs, $id] = externalArchive($root, $fetch);
    if ($names !== ['old.webm' => 'from s3', 'today.webm' => 'local recording']) throw new RuntimeException('S3 content: ' . json_encode($names));
    if (($state['missing'] ?? null) !== 4) throw new RuntimeException('S3 missing: ' . json_encode($state));
    sort($asked);
    if ($asked !== [11, 12]) throw new RuntimeException('Fetched outside the recording root or without a Core id: ' . json_encode($asked));
    if ($leftovers !== []) throw new RuntimeException('Downloaded copies were not cleaned up');
    // The archive stays downloadable although its fetched copy is gone (not part of the manifest).
    $jobs->status($id, 'alice');

    // 3. A fetcher returning a path outside its own directory is rejected.
    $evil = static function (int $core, string $ext, string $dir) use ($root) { return "$root/elsewhere.webm"; };
    [$names, $state] = externalArchive($root, $evil);
    if ($names !== ['today.webm' => 'local recording']) throw new RuntimeException('Foreign fetch result accepted: ' . json_encode($names));

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) { $f->isDir() ? rmdir($f) : unlink($f); }
    rmdir($root);
    echo "RecordingArchiveExternalStorageTest: OK (no-S3 core, S3 fetch via Core, root confinement, cleanup, missing count)\n";
}

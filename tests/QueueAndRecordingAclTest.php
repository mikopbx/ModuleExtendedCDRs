<?php
// Queue report and single-recording download obey the same ACL scope as the call history.
namespace MikoPBX\Common\Providers { class PBXConfModulesProvider { public static function hookModulesMethod($m, $a) { return []; } } }
namespace MikoPBX\Modules\Config { interface CDRConfigInterface { const APPLY_ACL_FILTERS_TO_CDR_QUERY = 'applyACLFiltersToCDRQuery'; } }
namespace Modules\ModuleExtendedCDRs\bin {
    class ConnectorDB {
        public static $calls = []; public static $result = [];
        public static function invoke($method, $args) { self::$calls[] = [$method, $args[0]]; return self::$result; }
        public static function getPhoneIndex($n) { return $n; }
    }
}
namespace {
    require dirname(__DIR__) . '/Lib/AclScope.php';
    require dirname(__DIR__) . '/Lib/GetReport.php';
    use Modules\ModuleExtendedCDRs\Lib\GetReport;
    use Modules\ModuleExtendedCDRs\bin\ConnectorDB;

    function checkAcl($expected, $actual, string $message): void
    {
        if ($expected !== $actual) throw new RuntimeException($message . ': ' . var_export($actual, true));
    }
    $allow = ['conditions' => '(src_num IN ({filteredExtensions:array}) OR dst_num IN ({filteredExtensions:array}))',
        'bind' => ['filteredExtensions' => ['201']]];
    $search = json_encode(['dateRangeSelector' => '01/11/2026 - 30/11/2026', 'additionalFilter' => '']);

    // Column qualification keeps bind placeholders intact.
    $qualify = new ReflectionMethod(GetReport::class, 'qualifyAclColumns'); $qualify->setAccessible(true);
    checkAcl('(A.src_num IN ({filteredExtensions:array}) OR A.dst_num IN ({filteredExtensions:array}))', $qualify->invoke(null, $allow['conditions'], 'A'), 'Qualified ACL');
    checkAcl('A.linkedid = :linkedid: AND x.src_num = 1', $qualify->invoke(null, 'linkedid = :linkedid: AND x.src_num = 1', 'A'), 'Placeholders and qualified columns untouched');

    // Queue report, restricted user: limited to calls visible in cdr_general.
    ConnectorDB::$calls = [];
    (new GetReport($allow))->historyQueue($search);
    [$method, $params] = ConnectorDB::$calls[0];
    checkAcl('getCdrQueue', $method, 'Queue query');
    $expected = ' AND linkedid IN (SELECT AclCdr.linkedid FROM Modules\ModuleExtendedCDRs\Models\CallHistory AS AclCdr WHERE ((AclCdr.src_num IN ({filteredExtensions:array}) OR AclCdr.dst_num IN ({filteredExtensions:array}))) AND AclCdr.start BETWEEN :aclQueueFrom: AND :aclQueueTo:)';
    checkAcl(true, substr($params['conditions'], -strlen($expected)) === $expected, 'Queue ACL sub-query: ' . $params['conditions']);
    checkAcl(['201'], $params['bind']['filteredExtensions'] ?? null, 'Queue ACL bind');
    checkAcl(true, isset($params['bind']['dateFromPhrase1']), 'Date filter kept');
    // The unindexed ACL sub-query is bounded to the report period (+1 day for calls crossing midnight).
    checkAcl(['2026-11-01', '2026-12-01 23:59:59'], [$params['bind']['aclQueueFrom'] ?? null, $params['bind']['aclQueueTo'] ?? null], 'Sub-query period');

    // Deny-all: no query at all. No restriction: query unchanged.
    ConnectorDB::$calls = [];
    checkAcl([], (new GetReport(['conditions' => '1=0']))->historyQueue($search), 'Deny-all queue report');
    checkAcl([], ConnectorDB::$calls, 'Deny-all does not query');
    (new GetReport([]))->historyQueue($search);
    checkAcl(false, strpos(ConnectorDB::$calls[0][1]['conditions'], 'AclCdr') !== false, 'Unrestricted queue report unchanged');

    // Single recording download.
    ConnectorDB::$calls = []; ConnectorDB::$result = [];
    checkAcl(true, (new GetReport([]))->recordingAllowed('uid-1'), 'Unrestricted caller');
    checkAcl([], ConnectorDB::$calls, 'Unrestricted caller needs no lookup');
    checkAcl(false, (new GetReport(['conditions' => '1=0']))->recordingAllowed('uid-1'), 'Deny-all caller');
    checkAcl(false, (new GetReport($allow))->recordingAllowed('uid-1'), 'Call outside the scope');
    [$method, $params] = ConnectorDB::$calls[0];
    checkAcl('getCdr', $method, 'Recording lookup');
    checkAcl(true, strpos($params['conditions'], 'UNIQUEID = :aclRecordId:') !== false && strpos($params['conditions'], 'src_num IN ({filteredExtensions:array})') !== false, 'Lookup carries id and ACL: ' . $params['conditions']);
    ConnectorDB::$result = [['id' => 5]];
    checkAcl(true, (new GetReport($allow))->recordingAllowed('uid-1'), 'Call inside the scope');
    ConnectorDB::$calls = [];
    (new GetReport($allow))->recordingAllowed('', '/monitor/x.webm');
    checkAcl(true, strpos(ConnectorDB::$calls[0][1]['conditions'], 'recordingfile = :aclRecordPath:') !== false, 'Legacy path lookup');
    checkAcl(false, (new GetReport($allow))->recordingAllowed(''), 'Nothing to identify');

    echo "QueueAndRecordingAclTest: OK (queue sub-query, deny-all, unrestricted, recording by id and path)\n";
}

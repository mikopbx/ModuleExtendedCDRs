<?php
// Statistics (ConnectorDB::getCountCdr) must apply the same ACL as the table, including "1=0".
namespace Modules\ModuleExtendedCDRs\bin {
    class ConnectorDB {
        public static function getPhoneIndex($number) { return substr(preg_replace('/\D+/', '', (string)$number), -9); }
    }
}
namespace {
    require_once dirname(__DIR__) . '/Lib/CdrQueryBuilder.php';
    use Modules\ModuleExtendedCDRs\Lib\CdrQueryBuilder;

    $db = new PDO('sqlite::memory:');
    $db->exec('CREATE TABLE cdr_general (linkedid TEXT, srcIndex TEXT, dstIndex TEXT)');
    $insert = $db->prepare('INSERT INTO cdr_general VALUES (?, ?, ?)');
    foreach ([['a', '202', '79001112233'], ['b', '79001112233', '203'], ['c', '204', '205'], ['d', '202', '204']] as $row) {
        $insert->execute($row);
    }
    function statsCalls(PDO $db, array $acl): array
    {
        $builder = (new CdrQueryBuilder())->whereFilteredExtensions($acl);
        $stmt = $db->prepare('SELECT DISTINCT linkedid FROM cdr_general WHERE ' . ($builder->getCondition() ?: '1=1') . ' ORDER BY linkedid');
        $stmt->execute($builder->getBindParams());
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }
    function checkStats($expected, $actual, string $message): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException($message . ': ' . json_encode($actual));
        }
    }
    $list = ['bind' => ['filteredExtensions' => ['202', '203']]];
    checkStats(['a', 'b', 'c', 'd'], statsCalls($db, []), 'No ACL counts everything');
    checkStats([], statsCalls($db, ['conditions' => '1=0']), 'Deny-all counts nothing (was: everything)');
    checkStats(['a', 'b', 'd'], statsCalls($db, $list + ['conditions' => '(src_num IN ({filteredExtensions:array}) OR dst_num IN ({filteredExtensions:array}))']), 'selected');
    checkStats(['a', 'd'], statsCalls($db, $list + ['conditions' => 'src_num IN ({filteredExtensions:array})']), 'outgoing-selected');
    checkStats(['c'], statsCalls($db, $list + ['conditions' => '(src_num NOT IN ({filteredExtensions:array}) AND dst_num NOT IN ({filteredExtensions:array}))']), 'not-selected');
    checkStats([], statsCalls($db, ['conditions' => '(src_num IN ({filteredExtensions:array}) OR dst_num IN ({filteredExtensions:array}))']), 'Empty allow-list counts nothing');
    checkStats([], statsCalls($db, ['conditions' => '(src_num NOT IN ({filteredExtensions:array}) AND dst_num NOT IN ({filteredExtensions:array}))']), 'Empty exclusion list fails closed');
    echo "AclStatsFilterTest: OK (deny-all, selected, outgoing, not-selected, empty lists)\n";
}

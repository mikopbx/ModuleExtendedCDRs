<?php

require dirname(__DIR__) . '/Lib/CallDirection.php';
require dirname(__DIR__) . '/Lib/CallTypeUpgrade.php';

use Modules\ModuleExtendedCDRs\Lib\CallDirection;
use Modules\ModuleExtendedCDRs\Lib\CallTypeUpgrade;

function expectDirection($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . ': ' . var_export($actual, true));
    }
}

$leg = static fn (string $account, string $srcChan, string $src, string $dstChan, string $dst, string $did = ''): array => [
    'from_account' => $account, 'src_chan' => $srcChan, 'src_num' => $src, 'dst_chan' => $dstChan, 'dst_num' => $dst, 'did' => $did,
];
[$employee, $colleague, $client, $did] = ['79100000001', '79100000002', '74950000003', '74950000004'];
foreach ([
    ['1', 'МТС исходящий', $leg('fs-mts', 'PJSIP/mts_9-a', $employee, 'PJSIP/mts-a', $client)],
    ['0', 'МТС внутренний', $leg('fs-mts', 'PJSIP/mts-b', $employee, 'PJSIP/mts_9-b', $colleague)],
    ['2', 'МТС входящий', $leg('fs-mts', 'PJSIP/mts-c', $client, 'PJSIP/mts_9-c', $employee, $employee)],
    ['1', 'Телфин исходящий', $leg('fs-telfin', 'PJSIP/telfin-501-d', '501', 'PJSIP/telfin-d', $client)],
    ['1', 'Телфин исходящий с DID', $leg('fs-telfin', 'PJSIP/telfin-501-d', '501', 'PJSIP/telfin-d', $client, $did)],
    ['2', 'Телфин входящий', $leg('fs-telfin', 'PJSIP/telfin-e', $client, 'PJSIP/telfin-501-e', '501', $did)],
    ['2', 'Билайн входящий без DID', $leg('fs-beeline', 'PJSIP/beeline-f', $client, 'PJSIP/beeline-501-f', '501')],
    ['0', 'Билайн между добавочными', $leg('fs-beeline', 'PJSIP/beeline-501-g', '501', 'PJSIP/beeline-g', '502')],
    ['2', 'Мегафон входящий', $leg('fs-megapbx', 'PJSIP/megapbx-h', $client, 'PJSIP/701-h', '701', $did)],
    ['2', 'Мегафон входящий без DID', $leg('fs-megapbx', 'PJSIP/megapbx-h', $client, 'PJSIP/701-h', '701')],
    ['1', 'Мегафон исходящий', $leg('fs-megapbx', 'PJSIP/701-h', '701', 'PJSIP/megapbx-h', $client, $did)],
    ['0', 'Мегафон внутренний с DID', $leg('fs-megapbx', 'PJSIP/megapbx-h', '702', 'PJSIP/701-h', '701', $did)],
    [null, 'Короткий номер без признаков', $leg('fs-other', 'PJSIP/x-1', '702', 'PJSIP/y-1', '701', $did)],
    ['1', 'Автообзвон', $leg('', 'Local/1@dialer-1;1', '1234', '', $client)],
    [null, 'Звонок с линии этой АТС', $leg('SIP-TRUNK-1', 'PJSIP/SIP-TRUNK-1-1', $client, 'PJSIP/201-1', '201', $did)],
    [null, 'Local с DID', $leg('', 'Local/1@internal-1;1', '1234', '', $client, $did)],
    ['0', 'Внутренний через Local', $leg('', 'Local/202@internal-1;1', '201', 'PJSIP/202-1', '202')],
    ['0', 'Внутренний через Local без ответа', $leg('', 'Local/202@internal-1;1', '201', '', '202')],
    [null, 'Клиент через Local на добавочный', $leg('', 'Local/202@internal-1;1', $client, 'PJSIP/202-1', '202')],
    [null, 'Local с линии', $leg('000078', 'Local/201@all_peers-1;1', '000078', 'PJSIP/201-1', '201')],
    [null, 'Нет признаков', $leg('fs-other', 'PJSIP/x-1', $client, 'PJSIP/y-1', $employee)],
] as [$expected, $name, $call]) {
    expectDirection($expected, CallDirection::detect($call), $name);
}

$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->exec("CREATE TABLE cdr_general (id INTEGER PRIMARY KEY, linkedid TEXT, start TEXT, src_num TEXT, dst_num TEXT, src_chan TEXT, dst_chan TEXT, did TEXT, from_account TEXT, typeCall INTEGER, stateCall INTEGER, billsec INTEGER, srcIndex TEXT, dstIndex TEXT);
CREATE INDEX li ON cdr_general(linkedid); CREATE TABLE cdr_queue (linkedid TEXT); CREATE TABLE daily_call_stats (date TEXT);
INSERT INTO daily_call_stats VALUES ('2026-12-01');");
$add = static function (string $id, string $time, array $call, string $type, string $state, int $billsec) use ($db): void {
    $db->prepare('INSERT INTO cdr_general (linkedid,start,src_num,dst_num,src_chan,dst_chan,did,from_account,typeCall,stateCall,billsec,srcIndex,dstIndex) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$id, "2026-12-01 $time", $call['src_num'], $call['dst_num'], $call['src_chan'], $call['dst_chan'], $call['did'], $call['from_account'], $type, $state, (string)$billsec, substr($call['src_num'], -9), substr($call['dst_num'], -9)]);
    $db->prepare('INSERT INTO cdr_queue VALUES (?)')->execute([$id]);
};
$out = $leg('fs-mts', 'PJSIP/mts_9-a', $employee, 'PJSIP/mts-a', $client);
$in = $leg('fs-mts', 'PJSIP/mts-c', $client, 'PJSIP/mts_9-c', $employee, $employee);
$add('missed', '10:00:00.100', $in, '3', '5', 0);            // Закрыт «клиентом», хотя перезвонил сотрудник.
$add('callback', '10:20:00.100', $out, '2', '1', 30);
$add('missedLate', '12:00:00.100', $in, '3', '3', 0);
$add('outLate', '13:30:00.100', $out, '3', '3', 0);          // Позже часа: не перезвон.
$add('in', '14:00:00.100', $in, '2', '1', 40);
$add('colleague', '15:00:00.100', $leg('fs-mts', 'PJSIP/mts-k', $employee, 'PJSIP/mts_8-k', $colleague, $colleague), '2', '1', 20);
$line = $leg('SIP-TRUNK-1', 'PJSIP/SIP-TRUNK-1-1', $client, 'PJSIP/201-1', '201', $did);
$add('line', '16:00:00.100', $line, '2', '1', 40);
$add('line', '16:00:01.100', $leg('', 'Local/1@internal-1;1', $client, '', $did), '2', '1', 40); // Не первое плечо.
$add('local', '17:00:00.100', $leg('', 'Local/202@internal-1;1', '201', 'PJSIP/202-1', '202'), '3', '5', 0);

expectDirection(4, CallTypeUpgrade::run($db), 'Исправлено звонков');
$state = $db->query('SELECT linkedid, typeCall || stateCall FROM cdr_general GROUP BY linkedid')->fetchAll(PDO::FETCH_KEY_PAIR);
ksort($state);
expectDirection(['callback' => '11', 'colleague' => '01', 'in' => '21', 'line' => '21', 'local' => '04', 'missed' => '36', 'missedLate' => '33', 'outLate' => '14'], $state, 'Типы и статусы');
expectDirection(['in', 'line', 'line', 'missed', 'missedLate'], $db->query('SELECT linkedid FROM cdr_queue ORDER BY 1')->fetchAll(PDO::FETCH_COLUMN), 'Отчёт по очередям без исходящих');
expectDirection(0, (int)$db->query('SELECT count(*) FROM daily_call_stats')->fetchColumn(), 'Кэш статистики сброшен');
expectDirection(null, CallTypeUpgrade::run($db), 'Повторно не выполняется');
expectDirection(true, CallTypeUpgrade::isCallFromEmployee($db, $leg('fs-mts', 'PJSIP/mts-z', $employee, 'PJSIP/mts_8-z', $colleague, $colleague) + ['srcIndex' => substr($employee, -9)]), 'Номер сотрудника');
expectDirection(false, CallTypeUpgrade::isCallFromEmployee($db, $in + ['srcIndex' => substr($client, -9)]), 'Номер клиента');

// Дальше каждый случай на своей базе.
$fresh = static function () use ($db): void {
    $db->exec('DELETE FROM cdr_general; DELETE FROM cdr_queue; DROP TABLE IF EXISTS call_type_upgrade_meta');
};
$states = static fn (): array => $db->query('SELECT typeCall || stateCall FROM cdr_general ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);

$fresh(); // Перевод внутри исправленного звонка сохраняется, ложный перевод одиночного — нет.
$add('transfer', '10:00:00', $out, '2', '1', 30);
$add('transfer', '10:01:00', $out, '2', '2', 20);
$add('single', '11:00:00', $out, '2', '2', 20);
CallTypeUpgrade::run($db);
expectDirection(['11', '12', '11'], $states(), 'Перевод');

$fresh(); // Звонок уже перечитан новым кодом: тип верный, статус и очередь старые.
$add('half', '10:00:00', $out, '1', '3', 0);
CallTypeUpgrade::run($db);
expectDirection(['14'], $states(), 'Наполовину исправленный');
expectDirection(0, (int)$db->query('SELECT count(*) FROM cdr_queue')->fetchColumn(), 'Очередь наполовину исправленного');

$fresh(); // Плечи одного пропущенного вперемешку с другим; у плеч разные статусы.
$add('a', '10:00:00', $in, '3', '6', 0);
$add('b', '10:02:00', $in, '3', '3', 0);
$add('a', '10:05:00', $in, '3', '3', 0);
$add('back', '11:03:00', $out, '1', '1', 10);
CallTypeUpgrade::run($db);
expectDirection(['36', '33', '36', '11'], $states(), 'Последнее плечо и выравнивание');

$fresh(); // База занята посреди пересчёта: повтор доводит его до конца.
$add('x', '10:00:00', $out, '2', '1', 30);
$db->exec("CREATE TRIGGER busy BEFORE UPDATE ON cdr_general BEGIN SELECT RAISE(ABORT, 'locked'); END");
try {
    CallTypeUpgrade::run($db);
    throw new LogicException('Ожидалась ошибка');
} catch (PDOException $e) {
    expectDirection(false, $db->inTransaction(), 'Транзакция закрыта');
}
$db->exec('DROP TRIGGER busy');
expectDirection(1, CallTypeUpgrade::run($db), 'Повтор после ошибки');

$fresh(); // Перезвон, пришедший между шагами, не теряется.
$add('m', '10:00:00', $in, '3', '5', 0);
$add('o', '09:00:00', $out, '2', '1', 30);
$steps = CallTypeUpgrade::steps($db);
$added = false;
while ($steps->valid()) {
    if (!$added && $db->query("SELECT stateCall FROM cdr_general WHERE linkedid = 'm'")->fetchColumn() == 3) {
        // Так поступает ConnectorDB::resolveMissedByCallback().
        $add('real', '10:30:00', $out, '1', '1', 30);
        $db->exec("UPDATE cdr_general SET stateCall = 6 WHERE linkedid = 'm' AND stateCall = 3");
        $added = true;
    }
    $steps->next();
}
expectDirection([true, '36'], [$added, $states()[0]], 'Перезвон между шагами');

$fresh(); // Исходящий сотрудника загружен позже его звонка коллеге.
$inner = $leg('fs-mts', 'PJSIP/mts-k', $employee, 'PJSIP/mts_8-k', $colleague, $colleague);
$add('early', '10:00:00', $inner, '2', '1', 20);
$add('client', '10:10:00', $in, '2', '1', 20);
expectDirection(['2026-12-01'], CallTypeUpgrade::correctCallsOfEmployee($db, $out + ['srcIndex' => substr($employee, -9)]), 'Дни исправленных');
expectDirection(['01', '21'], $states(), 'Ранний звонок коллеге');
expectDirection(['client'], $db->query('SELECT linkedid FROM cdr_queue')->fetchAll(PDO::FETCH_COLUMN), 'Очередь раннего звонка');
expectDirection(false, CallTypeUpgrade::isCallFromEmployee($db, ['src_num' => ''] + $in), 'Пустой номер');

// Сотрудник распознан после завершённого пересчёта: его звонок коллеге закрыл пропущенные от клиента.
$reveal = static fn (): array => CallTypeUpgrade::correctCallsOfEmployee($db, $out + ['srcIndex' => substr($employee, -9)]);
$fresh();
CallTypeUpgrade::run($db);
$add('lost', '10:00:00', $in, '3', '5', 0);           // Закрыт только звонком коллеге.
$add('early', '10:10:00', $inner, '2', '1', 20);
$add('lost2', '12:00:00', $in, '3', '5', 0);          // Закрыт коллегой, но позже перезвонил сотрудник.
$add('early2', '12:10:00', $inner, '2', '1', 20);
$add('real2', '12:40:00', $out, '1', '1', 20);
$add('older3', '15:00:00', $in, '3', '6', 0);         // Перезвон достался старому пропущенному вместо нового.
$add('lost3', '15:20:00', $in, '3', '5', 0);
$add('early3', '15:25:00', $inner, '2', '1', 20);
$add('real3', '15:40:00', $out, '1', '1', 20);
$add('ok4', '18:00:00', $in, '3', '5', 0);            // Клиент действительно перезвонил.
$add('again4', '18:05:00', $in, '2', '1', 20);
$reveal();
expectDirection(['33', '01', '36', '01', '11', '33', '36', '01', '11', '35', '21'], $states(), 'Отметки о перезвоне после распознавания');
expectDirection([], $reveal(), 'Повторно исправлять нечего');

echo "CallDirectionTest: OK\n";

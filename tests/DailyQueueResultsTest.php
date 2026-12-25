<?php

require dirname(__DIR__) . '/Lib/AclScope.php';
require dirname(__DIR__) . '/Lib/CallDirection.php';
require dirname(__DIR__) . '/Lib/DailyQueueResults.php';

use Modules\ModuleExtendedCDRs\Lib\AclScope;
use Modules\ModuleExtendedCDRs\Lib\DailyQueueResults;

function expectDaily($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . ': ' . var_export($actual, true));
    }
}

$zone = new DateTimeZone('Europe/Moscow');
$now = new DateTimeImmutable('2026-12-21 10:00:00', $zone); // понедельник
[$from, $to, $ids, $short] = DailyQueueResults::parseFilter(
    '{"dateRangeSelector":"cal_PreviousCalendarWeek","additionalFilter":"queue_- queue_Q-1 queue_-","excludeShortCalls":true}', $zone, $now
);
expectDaily(['2026-12-14 00:00:00', '2026-12-21 00:00:00', ['-', 'Q-1'], true], [$from, $to, $ids, $short], 'Календарная неделя и очереди');
foreach (['31/02/2026', '21/12/2026 - 14/12/2026', '01/01/2023 - 01/01/2026'] as $period) {
    try {
        DailyQueueResults::parseFilter(json_encode(['dateRangeSelector' => $period]), $zone);
        throw new RuntimeException('Некорректный период принят');
    } catch (InvalidArgumentException $e) {
        expectDaily('invalid_period', $e->getMessage(), 'Проверка периода');
    }
}
try {
    DailyQueueResults::parseFilter('{"dateRangeSelector":"cal_Yesterday","additionalFilter":"queue_Q-1 group_1"}', $zone);
    throw new RuntimeException('Фильтр принял отдел');
} catch (InvalidArgumentException $e) {
    expectDaily('invalid_queues', $e->getMessage(), 'Проверка очередей');
}

$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->exec("CREATE TABLE cdr_general (
    id INTEGER PRIMARY KEY, linkedid TEXT NOT NULL, start TEXT NOT NULL, endtime TEXT, answer TEXT,
    dst_chan TEXT, is_app TEXT, typeCall TEXT, dialstatus TEXT, disposition TEXT,
    transfer TEXT, a_transfer TEXT, src_num TEXT, dst_num TEXT, src_chan TEXT DEFAULT '', src_call_id TEXT DEFAULT '',
    did TEXT DEFAULT '', from_account TEXT DEFAULT 'SIP-TRUNK-1'
);
CREATE INDEX by_type_start ON cdr_general(typeCall,start);
CREATE INDEX by_linkedid ON cdr_general(linkedid);");
$insert = $db->prepare('INSERT INTO cdr_general (linkedid,start,endtime,answer,dst_chan,is_app,typeCall,dialstatus,disposition,transfer,a_transfer,src_num,dst_num)
    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
$leg = static function (string $id, string $start, string $end, string $channel, string $answer = '', string $status = '', string $account = '101', string $type = '2', string $transfer = '0') use ($insert): void {
    $app = stripos($channel, 'Queue:') === 0 || stripos($channel, 'App:') === 0;
    $insert->execute([$id, $start, $end, $answer, $channel, $app ? '1' : '0', $type, $status, $app || $answer === '' ? 'NOANSWER' : 'ANSWERED', $transfer, '0', '70000000000', $account]);
};
$day = '2026-12-14 ';
$next = '2026-12-15 ';
// Ответ IVR не заменяет ответ сотрудника; один прямой звонок по двум ногам.
$leg('direct', $day.'08:00:00', $day.'08:00:10', 'App:IVR', $day.'08:00:00');
$leg('direct', $day.'08:00:10', $day.'08:01:00', 'PJSIP/101-1', $day.'08:00:20');
$leg('joinempty', $day.'09:00:00', $day.'09:00:00', 'Queue:601', '', 'JOINEMPTY');
$leg('joinempty', $day.'09:00:00', $day.'09:00:10', 'PJSIP/101-2', '', 'NOANSWER');
$leg('fallback', $day.'10:00:00', $day.'10:00:10', 'Queue:601', '', 'TIMEOUT');
$leg('fallback', $day.'10:00:10', $day.'10:02:00', 'Queue:602', $day.'10:01:00');
$leg('short4', $day.'11:00:00', $day.'11:00:04', 'Queue:601', '', 'ABANDON');
$leg('short5', $day.'11:00:00', $day.'11:00:05', 'Queue:601', '', 'ABANDON');
$leg('noProof', $day.'12:00:00', $day.'12:00:01', 'Queue:601', '', 'CANCEL');
$leg('midnight', $day.'23:59:30', $day.'23:59:59', 'App:IVR');
$leg('midnight', $next.'00:00:00', $next.'00:00:05', 'Queue:601', $next.'00:00:00');
$leg('grantedNextDay', $day.'23:59:55', $next.'00:00:04', 'Queue:602', $day.'23:59:55', '', '101');
$leg('grantedNextDay', $next.'00:00:04', $next.'00:01:00', 'Queue:602', $next.'00:00:05', '', '402', '2', '1');
$leg('internal', $day.'08:10:00', $day.'08:12:00', 'Queue:601', $day.'08:10:00', '', '101', '0');

$service = new DailyQueueResults();
$report = static function (array $queues = [], bool $short = false, ?AclScope $acl = null) use ($service, $db, $day, $next, $zone): array {
    return $service->calculate($db, $day.'00:00:00', $next.'00:00:00', $queues, $short, $acl ?? AclScope::none(), $zone);
};
$all = $report();
expectDaily([
    'received' => 8, 'uniqueCalls' => 7, 'accepted' => 3, 'lost' => 4, 'transferred' => 2, 'completed' => 1,
    'avgWait' => 11.67, 'avgAbandonWait' => 3.33, 'avgTalk' => 36.33,
], $all['summary'], 'Полная сводка');
expectDaily(24, count($all['hours']), 'Все часы присутствуют');
expectDaily($all['hours'], $all['hourly']['received'], 'Совместимость ряда поступивших');
foreach (['received', 'accepted', 'transferred', 'lost'] as $metric) {
    expectDaily(24, count($all['hourly'][$metric]), 'Двадцать четыре часа для ' . $metric);
    expectDaily($all['summary'][$metric], array_sum($all['hourly'][$metric]), 'Итог ряда ' . $metric);
}
expectDaily(['received' => 1, 'accepted' => 1, 'transferred' => 1, 'lost' => 0],
    array_map(static fn (array $series): int => $series[23], $all['hourly']), 'Принятый и переведённый учитываются в час входа');
expectDaily([0, 2, 2, 1], [$all['hours'][0], $all['hours'][10], $all['hours'][11], $all['hours'][23]], 'Границы суток');
expectDaily(6, $report([], true)['summary']['received'], 'Отсечены только неотвеченные < 5 секунд');
expectDaily(2, $report([], true)['summary']['lost'], 'Ровно 5 секунд и дольше остаётся');
expectDaily(0, $report([], true)['hours'][12], 'Короткий неотвеченный CANCEL исключается');
$direct = $report(['-'])['summary'];
expectDaily(2, $direct['received'], 'Не путать пустую очередь с визитом завтра или фильтром');
expectDaily(null, $direct['avgWait'], 'Ожидание в очереди неприменимо');
expectDaily(40.0, $direct['avgTalk'], 'Не учитывать ответ IVR');
expectDaily(4, $report(['601'])['summary']['received'], 'Фильтр отдельной очереди');
expectDaily(6, $report(['601', '602'])['summary']['received'], 'Фильтр нескольких очередей');

$allow = AclScope::fromHookResult(['conditions' => '(src_num IN ({filteredExtensions:array}) OR dst_num IN ({filteredExtensions:array}))', 'bind' => ['filteredExtensions' => ['402']]]);
expectDaily(1, $report([], false, $allow)['summary']['received'], 'ACL видит соседнее плечо за датой отчёта');
$outgoingOnly = AclScope::fromHookResult(['conditions' => 'src_num IN ({filteredExtensions:array})', 'bind' => ['filteredExtensions' => ['402']]]);
expectDaily(0, $report([], false, $outgoingOnly)['summary']['received'], 'Односторонний ACL не пропускает совпадение по назначению');
$exclude = AclScope::fromHookResult(['conditions' => '(src_num NOT IN ({filteredExtensions:array}) AND dst_num NOT IN ({filteredExtensions:array}))', 'bind' => ['filteredExtensions' => ['101']]]);
expectDaily(1, $report([], false, $exclude)['summary']['received'], 'Семантика исключающего ACL по ногам сохранена');
expectDaily(0, $report([], false, AclScope::fromHookResult(['conditions' => '1=0']))['summary']['received'], 'ACL deny-all');
try {
    $report([], false, AclScope::fromHookResult(['conditions' => 'dst_num = :other:', 'bind' => ['other' => '101']]));
    throw new RuntimeException('Неизвестная форма ACL разрешена');
} catch (RuntimeException $e) {
    expectDaily('unsupported_cdr_acl', $e->getMessage(), 'Проверка незнакомого ACL');
}

// Повторный вход в ту же очередь, а не повтор одного и того же уникального звонка.
$leg('reentry', $day.'14:00:00', $day.'14:00:04', 'Queue:604', '', 'LEAVEEMPTY');
$leg('reentry', $day.'14:00:04', $day.'14:00:07', 'Queue:604', $day.'14:00:04');
$reentry = $report(['604'])['summary'];
expectDaily([2, 1, 1, 0, 1], [$reentry['received'], $reentry['uniqueCalls'], $reentry['transferred'], $reentry['completed'], $reentry['accepted']], 'Повторный визит: два входа, один исход');
$leg('directLost', $day.'14:00:00', $day.'14:00:03', 'PJSIP/101-3', '', 'ABANDON', '101', '3');
expectDaily(3, $report(['-'])['summary']['received'], 'Включены пропущенные прямые входящие');
expectDaily(2, $report(['-'], true)['summary']['received'], 'Короткий прямой отказ отфильтрован');

// Core сохраняет отметки времени в CDR с миллисекундами.
$leg('fractional4', $day.'00:00:00.002', $day.'00:00:05.001', 'Queue:605', '', 'ABANDON');
$leg('fractional5', $day.'23:59:59.123', $next.'00:00:04.123', 'Queue:605', '', 'ABANDON');
$leg('fractionalNextDay', $next.'00:00:00.000', $next.'00:00:05.000', 'Queue:605', '', 'ABANDON');
$fractional = $report(['605'], true);
expectDaily(2, $report(['605'])['summary']['received'], 'CDR с миллисекундами учитываются за нужный день');
expectDaily(1, $fractional['summary']['received'], '4,999 секунды исключаются, ровно 5 остаются');
expectDaily(5.0, $fractional['summary']['avgAbandonWait'], 'Длительность с миллисекундами через полночь');
expectDaily([0, 1], [$fractional['hours'][0], $fractional['hours'][23]], 'График сохраняет час входа, а не выхода');

// endtime = answer на строке очереди не значит, что оператор говорил 0 секунд.
$leg('operator', $day.'15:59:59.000', $day.'16:00:04.200', 'Queue:606', $day.'16:00:04.200');
$leg('operator', $day.'16:00:01.500', $day.'16:00:22.594', 'PJSIP/101-4', $day.'16:00:04.100');
$leg('operator', $day.'16:00:02.000', $day.'16:00:09.000', 'PJSIP/102-4', '', 'CANCEL');
$db->exec("UPDATE cdr_general SET src_chan='PJSIP/trunk-01', src_call_id='incoming-1' WHERE linkedid='operator'");
$operator = $report(['606']);
expectDaily(1, $operator['summary']['accepted'], 'Оператор ответил после смены часа');
expectDaily([1, 0], [$operator['hourly']['accepted'][15], $operator['hourly']['accepted'][16]], 'Ответ относится к часу поступления');
expectDaily(18.49, $operator['summary']['avgTalk'], 'Время разговора — по однозначному плечу оператора');
$leg('operator', $day.'16:00:02.000', $day.'16:00:09.000', 'PJSIP/103-4', $day.'16:00:04.000');
$db->exec("UPDATE cdr_general SET src_chan='PJSIP/trunk-01', src_call_id='incoming-1' WHERE dst_chan='PJSIP/103-4'");
expectDaily(null, $report(['606'])['summary']['avgTalk'], 'Не подставлять произвольное плечо при неоднозначности');
expectDaily(1, $report(['606'])['summary']['accepted'], 'Ответ известен даже без однозначной длительности');

// Неотвеченный завершённый звонок — потерянный, даже если Core записал только CANCEL/NOANSWER.
$leg('missed', $day.'17:00:00', $day.'17:00:02', 'Queue:607', '', 'NOANSWER', '101', '3');
$leg('missed', $day.'17:00:00', $day.'17:00:02', 'PJSIP/101-5', '', 'CANCEL', '101', '3');
$leg('redirected', $day.'17:10:00', $day.'17:10:20', 'Queue:607', '', 'TIMEOUT');
$leg('redirected', $day.'17:10:20', $day.'17:11:00', 'PJSIP/102-5', $day.'17:10:25');
$leg('unmarked', $day.'17:20:00', $day.'17:21:00', 'Queue:607');
$leg('unmarked', $day.'17:20:01', $day.'17:21:00', 'PJSIP/103-5', $day.'17:20:06');
$leg('noFlag', $day.'17:30:00', $day.'17:30:40', 'Queue:607', $day.'17:30:05');
$leg('noFlag', $day.'17:30:40', $day.'17:31:00', 'PJSIP/104-5', $day.'17:30:42');
$missed = $report(['607'])['summary'];
expectDaily([4, 2, 1, 1, 2], [$missed['received'], $missed['accepted'], $missed['lost'], $missed['completed'], $missed['transferred']],
    'Потерян, перенаправлен, ответ без отметки очереди, перевод со сброшенным флагом');
expectDaily(3, $report(['607'], true)['summary']['received'], 'Сброс менее 5 секунд исключается');

// Автообзвон, ошибочно помеченный входящим, не попадает в отчёт; входящий с DID остаётся.
$before = $report(['-'])['summary']['received'];
$leg('autodial', $day.'18:00:00', $day.'18:00:04', '', '', 'NOANSWER', '101', '3');
$leg('autodialAnswered', $day.'18:00:00', $day.'18:00:04', 'PJSIP/300-1', $day.'18:00:02');
$db->exec("UPDATE cdr_general SET src_chan='Local/0000111222@beep-0001;1', from_account='' WHERE linkedid LIKE 'autodial%'");
expectDaily($before, $report(['-'])['summary']['received'], 'Автообзвон не считается входящим');
$leg('earlyAnswer', $day.'18:05:00.900', $day.'18:05:30.500', 'PJSIP/101-9', $day.'18:05:00.500');
expectDaily('completed', $service->calls($db, 'uniqueCalls', $day.'18:05:00', $day.'18:06:00', ['-'], false, AclScope::none(), $zone)['calls'][0]['outcome'], 'Ответ чуть раньше начала плеча — не потеря');
$before++;
$leg('didLocal', $day.'18:10:00', $day.'18:10:09', '', '', 'NOANSWER', '101', '3');
$db->exec("UPDATE cdr_general SET src_chan='Local/74950000000@internal-0001;1', did='74950000000', from_account='' WHERE linkedid='didLocal'");
expectDaily($before + 1, $report(['-'])['summary']['received'], 'Входящий с DID учитывается');
// Журнал мобильной АТС оператора: исходящий сотрудника помечен входящим, но DID у него нет.
$leg('mobileOut', $day.'18:20:00', $day.'18:21:00', 'PJSIP/mts-2', $day.'18:20:05');
$leg('mobileMissed', $day.'18:25:00', $day.'18:25:20', 'PJSIP/mts-4', $day.'18:25:20');
$db->exec("UPDATE cdr_general SET disposition='NOANSWER' WHERE linkedid='mobileMissed'");
$leg('mobileShort', $day.'18:27:00', $day.'18:28:00', 'PJSIP/telfin-1', $day.'18:27:05');
$leg('mobileIn', $day.'18:30:00', $day.'18:31:00', 'PJSIP/mts-3', $day.'18:30:05');
$leg('trunkNoDid', $day.'18:40:00', $day.'18:41:00', 'PJSIP/101-9', $day.'18:40:05');
$db->exec("UPDATE cdr_general SET src_chan='PJSIP/mts-1', from_account='fs-mts' WHERE linkedid LIKE 'mobile%'");
$db->exec("UPDATE cdr_general SET src_chan='PJSIP/mts_1-1' WHERE linkedid='mobileOut'");
$db->exec("UPDATE cdr_general SET did='74950000001' WHERE linkedid IN ('mobileIn','mobileMissed','mobileShort')");
$db->exec("UPDATE cdr_general SET src_num='501', src_chan='PJSIP/telfin-501-1', from_account='fs-telfin' WHERE linkedid='mobileShort'");
$db->exec("UPDATE cdr_general SET src_chan='PJSIP/SIP-TRUNK-1-0001', from_account='' WHERE linkedid='trunkNoDid'");
expectDaily($before + 4, $report(['-'])['summary']['received'], 'Входящий мобильной АТС и линии без DID — да, исходящие, в том числе с DID, — нет');
expectDaily(['lost'], array_column($service->calls($db, 'uniqueCalls', $day.'18:25:00', $day.'18:26:00', ['-'], false, AclScope::none(), $zone)['calls'], 'outcome'), 'Время ответа без ANSWERED — потерянный');

// Статус выхода из очереди не отменяет ответ оператора.
$leg('answeredTimeout', $day.'19:00:00', $day.'19:00:30', 'Queue:608', $day.'19:00:05', 'TIMEOUT');
$answered = $report(['608'])['summary'];
expectDaily([1, 1, 0], [$answered['accepted'], $answered['completed'], $answered['transferred']], 'Отвеченный звонок не считается перенаправленным');

// Core закрывает строку очереди в начале дозвона: ожидание длится, пока звонят операторам.
$leg('ringing', $day.'20:00:00.000', $day.'20:00:00.400', 'Queue:609');
$leg('ringing', $day.'20:00:00.400', $day.'20:00:13.000', 'PJSIP/101-6', '', 'CANCEL');
$leg('ringing', $day.'20:00:00.402', $day.'20:00:12.900', 'PJSIP/102-6');
expectDaily([1, 13.0, 13.0], [$report(['609'], true)['summary']['lost'], $report(['609'])['summary']['avgAbandonWait'], $report(['609'])['summary']['avgWait']], 'Потерянный через 13 секунд не короткий');
// После TIMEOUT время строки очереди точное, дозвон резервному сотруднику в ожидание не входит.
$leg('reserve', $day.'20:10:00', $day.'20:10:20', 'Queue:610', '', 'TIMEOUT');
$leg('reserve', $day.'20:10:01', $day.'20:10:19', 'PJSIP/101-7');
$leg('reserve', $day.'20:10:20', $day.'20:10:50', 'PJSIP/900-7');
expectDaily([1, 20.0], [$report(['610'])['summary']['lost'], $report(['610'])['summary']['avgAbandonWait']], 'Ожидание до выхода по тайм-ауту');
$leg('lateMark', $day.'20:20:00.000', $day.'20:20:00.300', 'Queue:611');
$leg('lateMark', $day.'20:20:00.300', $day.'20:20:30.000', 'PJSIP/101-8', $day.'20:20:06.000');
$late = $report(['611'])['summary'];
expectDaily([1, 1, 6.0, 24.0], [$late['accepted'], $late['completed'], $late['avgWait'], $late['avgTalk']], 'Ответ оператора после закрытия строки очереди');

$total = $report()['summary'];
expectDaily(true, $total['accepted'] <= $total['completed'] + $total['transferred'], 'Каждый принятый завершён или переведён');
expectDaily(false, isset($total['unknown']) || isset($total['other']), 'Неизвестного и прочего исхода нет');
expectDaily($total['uniqueCalls'], $total['lost'] + $total['transferred'] + $total['completed'], 'У каждого звонка один исход');

// Маршрут через две очереди: исход один и зависит от того, ответили ли на звонок.
$leg('twoLost', $day.'21:00:00', $day.'21:00:20', 'Queue:620', '', 'TIMEOUT');
$leg('twoLost', $day.'21:00:20', $day.'21:00:23', 'Queue:621');
$leg('twoAnswered', $day.'21:10:00', $day.'21:10:20', 'Queue:620', '', 'TIMEOUT');
$leg('twoAnswered', $day.'21:10:20', $day.'21:10:50', 'Queue:621', $day.'21:10:25');
$leg('transferLost', $day.'21:20:00', $day.'21:20:30', 'Queue:620', $day.'21:20:05');
$leg('transferLost', $day.'21:20:30', $day.'21:20:50', 'Queue:621');
// Сотрудник ответил и перевёл в очередь, где клиент не дождался.
$leg('directThenQueue', $day.'21:30:00', $day.'21:30:20', 'PJSIP/233-1', $day.'21:30:04');
$leg('directThenQueue', $day.'21:30:20', $day.'21:30:20', 'Queue:622');
$leg('directThenQueue', $day.'21:30:21', $day.'21:37:00', 'PJSIP/236-1');
$pick = static function (array $summary): array {
    return [$summary['received'], $summary['uniqueCalls'], $summary['completed'], $summary['transferred'], $summary['lost'], $summary['accepted']];
};
$through = $service->calculate($db, $day.'21:30:00', $day.'21:31:00', [], false, AclScope::none(), $zone)['summary'];
expectDaily([1, 1, 0, 1, 0, 1, 16.0, null], array_merge($pick($through), [$through['avgTalk'], $through['avgAbandonWait']]), 'Ответил сотрудник до очереди: принят и переведён');
expectDaily([1, 1, 0, 0, 1, 0], $pick($report(['622'])['summary']), 'Для самой очереди — потерянный');
expectDaily([6, 3, 0, 2, 1, 2], $pick($report(['620', '621'])['summary']), 'Обе очереди');
expectDaily([3, 3, 0, 2, 1, 1], $pick($report(['620'])['summary']), 'Первая очередь: дальше ответили только на один из неотвеченных');
expectDaily([3, 3, 1, 0, 2, 1], $pick($report(['621'])['summary']), 'Вторая очередь');
expectDaily(23.0, $report(['620', '621'])['summary']['avgAbandonWait'], 'Ожидание потерянного — по всем очередям');
expectDaily(3, $report(['620', '621'], true)['summary']['uniqueCalls'], 'Клиент ждал 23 секунды: звонок не короткий');
expectDaily(2, $report(['621'], true)['summary']['uniqueCalls'], 'Во второй очереди ждал 3 секунды');

// Дни недели: 14 декабря 2026 — понедельник. Будущие дни не занижают среднее.
$period = static function (string $from, string $to, string $now) use ($service, $db, $zone): array {
    return $service->calculate($db, $from . ' 00:00:00', $to . ' 00:00:00', [], false, AclScope::none(), $zone, new DateTimeImmutable($now, $zone));
};
$week = $period('2026-12-14', '2026-12-28', '2026-12-31 12:00:00');
expectDaily([2, 2, 2, 2, 2, 2, 2], $week['weekdays']['days'], 'Две полные недели');
foreach (['received', 'accepted', 'transferred', 'lost'] as $metric) {
    expectDaily($week['summary'][$metric], array_sum($week['weekdays'][$metric]), 'Дни недели и итог: ' . $metric);
}
$averages = DailyQueueResults::weekdayAverages($week['weekdays']);
expectDaily(round($week['weekdays']['received'][0] / 2, 1), $averages['received'][0], 'Среднее за понедельник');
expectDaily(0.0, $averages['received'][6], 'Воскресенье без звонков — ноль');
$current = $period('2026-12-01', '2027-01-01', '2026-12-15 09:00:00')['weekdays'];
expectDaily([2, 3, 2, 2, 2, 2, 2], $current['days'], 'Текущий месяц — только наступившие дни');
$two = $period('2026-12-14', '2026-12-16', '2026-12-31 12:00:00')['weekdays'];
expectDaily([1, 1, 0, 0, 0, 0, 0], $two['days'], 'Два дня');
expectDaily(null, DailyQueueResults::weekdayAverages($two)['received'][2], 'Дня нет в периоде');

// Журнал показателя строится по той же выборке, что и сводка.
$calls = static function (string $metric, array $queues = [], bool $short = false, ?AclScope $acl = null) use ($service, $db, $day, $next, $zone): array {
    return $service->calls($db, $metric, $day.'00:00:00', $next.'00:00:00', $queues, $short, $acl ?? AclScope::none(), $zone);
};
foreach ([false, true] as $short) {
    $summary = $report([], $short)['summary'];
    foreach (['received', 'accepted', 'lost', 'transferred', 'completed'] as $metric) {
        $list = $calls($metric, [], $short);
        expectDaily($summary[$metric], $metric === 'received' ? $list['entries'] : count($list['calls']), 'Журнал совпадает со сводкой: ' . $metric);
        expectDaily(count($list['calls']), count(array_unique(array_column($list['calls'], 'linkedid'))), 'Одна строка на звонок: ' . $metric);
    }
    expectDaily($summary['uniqueCalls'], count($calls('uniqueCalls', [], $short)['calls']), 'Уникальные звонки журнала');
}
$starts = array_column($calls('received')['calls'], 'start');
$sorted = $starts; rsort($sorted);
expectDaily($sorted, $starts, 'Новые звонки первыми');
expectDaily(['grantedNextDay', 'fallback'], array_column($calls('avgTalk', ['602'])['calls'], 'linkedid'), 'Звонки, вошедшие в среднее');
expectDaily('transferred', $calls('received', ['604'])['calls'][0]['outcome'], 'Исход звонка в журнале');
expectDaily(['entries' => 0, 'calls' => []], $calls('received', [], false, AclScope::fromHookResult(['conditions' => '1=0'])), 'ACL журнала deny-all');
expectDaily($report([], false, $allow)['summary']['received'], $calls('received', [], false, $allow)['entries'], 'ACL журнала совпадает со сводкой');
try {
    $calls('unknown');
    throw new RuntimeException('Неизвестный показатель принят');
} catch (InvalidArgumentException $e) {
    expectDaily('invalid_metric', $e->getMessage(), 'Проверка показателя');
}

echo "DailyQueueResultsTest: OK\n";

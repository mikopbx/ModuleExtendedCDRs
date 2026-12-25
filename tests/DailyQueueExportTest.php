<?php

require dirname(__DIR__) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/Lib/CallDirection.php';
require_once dirname(__DIR__) . '/Lib/DailyQueueResults.php';
require_once dirname(__DIR__) . '/Lib/DailyQueueExport.php';

use Modules\ModuleExtendedCDRs\Lib\DailyQueueExport;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;

function expectExport($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . ': ' . var_export($actual, true));
    }
}

error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
$messages = (require dirname(__DIR__) . '/Messages/ru.php') + ['cdr_ColumnDate' => 'Дата', 'cdr_ColumnFrom' => 'Кто звонил', 'cdr_ColumnTo' => 'Кому звонили', 'cdr_ColumnDuration' => 'Длительность'];
$translate = static fn (string $key): string => $messages[$key] ?? $key;
$dir = $argv[1] ?? sys_get_temp_dir() . '/daily-queue-export-' . getmypid();
@mkdir($dir);

$received = array_fill(0, 24, 0);
$accepted = $transferred = $lost = $received;
foreach ([9 => [4, 3, 0, 1], 10 => [7, 5, 1, 1], 15 => [2, 1, 0, 1], 23 => [1, 1, 0, 0]] as $hour => $values) {
    [$received[$hour], $accepted[$hour], $transferred[$hour], $lost[$hour]] = $values;
}
$report = [
    'summary' => ['received' => 14, 'uniqueCalls' => 13, 'completed' => 9, 'transferred' => 1, 'lost' => 3, 'accepted' => 10, 'avgWait' => 3.2, 'avgAbandonWait' => null, 'avgTalk' => 1016.57],
    'hourly' => compact('received', 'accepted', 'transferred', 'lost'),
    'weekdays' => ['days' => [2, 2, 1, 1, 0, 1, 1], 'received' => [5, 4, 2, 2, 0, 1, 0], 'accepted' => [4, 3, 1, 1, 0, 1, 0], 'transferred' => [1, 0, 0, 0, 0, 0, 0], 'lost' => [1, 1, 1, 0, 0, 0, 0]],
];
$export = new DailyQueueExport($translate, 'Итоги по очередям', '18/12/2026 - 24/12/2026', ['Sales <office>, Пустая очередь']);

$pdf = $export->summaryPdf($report, $dir);
file_put_contents("$dir/summary.pdf", $pdf);
expectExport('%PDF', substr($pdf, 0, 4), 'PDF сводки');
$report['weekdays']['days'] = [1, 0, 0, 0, 0, 0, 0];
expectExport(true, strlen($export->summaryPdf($report, $dir)) < strlen($pdf), 'За один день дней недели в PDF нет');

$call = static fn (int $i, string $from, string $outcome): array => [0 => '24-12-2026 10:00:0' . $i, 1 => $from, 2 => '201', 3 => '00:18', 'waitTime' => '00:05', 'line' => 'Мегафон', 'did' => '', 'outcome' => $outcome];
$rows = [$call(1, '74950000000', 'completed'), $call(2, '=1+1', 'lost'), $call(3, '<b>7</b>', 'transferred')];
$calls = new DailyQueueExport($translate, 'Среднее: ожидание/потерянных [с]', '18/12/2026 - 24/12/2026', ['Итоги по очередям', 'Все очереди']);
$calls->callsXlsx($rows, $dir)->writeToFile("$dir/calls.xlsx");
$sheet = (new Xlsx())->load("$dir/calls.xlsx")->getActiveSheet();
$cells = $sheet->rangeToArray('A1:G' . $sheet->getHighestDataRow(), null, false, false);
expectExport(['Дата', 'Кто звонил', 'Кому звонили', 'Провайдер', 'Ожидание', 'Длительность', 'Исход'], $cells[0], 'Заголовки списка');
expectExport(['24-12-2026 10:00:01', '74950000000', '201', 'Мегафон', '00:05', '00:18', 'Завершено'], array_map('strval', $cells[1]), 'Строка звонка');
expectExport("'=1+1", $cells[2][1], 'Номер звонящего не становится формулой');
expectExport(4, count($cells), 'Одна строка на звонок');
$pdf = $calls->callsPdf($rows, $dir);
file_put_contents("$dir/calls.pdf", $pdf);
expectExport('%PDF', substr($pdf, 0, 4), 'PDF списка');
expectExport('%PDF', substr($calls->callsPdf([], $dir), 0, 4), 'PDF пустого списка');

echo "DailyQueueExportTest: OK\n";

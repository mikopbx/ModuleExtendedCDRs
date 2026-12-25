<?php

namespace Modules\ModuleExtendedCDRs\Lib;

use Mpdf\Mpdf;

/** PDF сводки по очередям, PDF и Excel списка звонков показателя. */
final class DailyQueueExport
{
    /** Большие таблицы mPDF строит минутами: для них предлагаем Excel. */
    public const PDF_MAX_CALLS = 5000;

    private const SUMMARY = ['received', 'uniqueCalls', 'completed', 'transferred', 'lost', 'accepted', 'avgWait', 'avgAbandonWait', 'avgTalk'];
    private const SERIES = ['received' => '#257DE0', 'accepted' => '#CF591C', 'transferred' => '#008B72', 'lost' => '#A46C00'];

    /** @var callable(string):string */
    private $translate;
    private string $title;
    private string $period;
    /** @var string[] */
    private array $filters;
    private string $decimal;

    /**
     * @param callable $translate Перевод ключа.
     * @param string[] $filters   Описание отбора: очереди и короткие звонки.
     */
    public function __construct(callable $translate, string $title, string $period, array $filters, string $decimal = ',')
    {
        $this->translate = $translate;
        $this->title = $title;
        $this->period = $period;
        $this->filters = $filters;
        $this->decimal = $decimal;
    }

    public function label(string $metric): string
    {
        return ($this->translate)('repModuleExtendedCDRs_DailyQueueResults_' . ucfirst($metric));
    }

    /** Возвращает содержимое PDF. */
    public function summaryPdf(array $report, string $tempDir): string
    {
        $pdf = $this->pdf($tempDir, 'P');
        $rows = '';
        foreach (self::SUMMARY as $metric) {
            $rows .= '<tr><td>' . $this->escape($this->label($metric)) . '</td><td align="right">'
                . $this->number($report['summary'][$metric], strpos($metric, 'avg') === 0 ? 2 : 0) . '</td></tr>';
        }
        $pdf->WriteHTML('<table class="grid" width="60%">' . $rows . '</table>');
        $hours = array_map(static fn (int $hour): string => sprintf('%02d:00', $hour), range(0, 23));
        $this->writeChart($pdf, 'hourly', $report['hourly'], array_intersect_key($hours, array_flip([0, 6, 12, 18, 23])), 24);
        $severalDays = array_sum($report['weekdays']['days']) > 1;
        $averages = DailyQueueResults::weekdayAverages($report['weekdays']);
        if ($severalDays) {
            $this->writeChart($pdf, 'weekday', $averages, explode(',', $this->label('weekdaysShort')), 7);
        }
        $pdf->WriteHTML('<pagebreak />' . $this->seriesTable('hour', $hours, $report['hourly'], 0));
        if ($severalDays) {
            $pdf->WriteHTML('<h3>' . $this->escape($this->label('weekday')) . '</h3>' . $this->seriesTable('weekdayColumn', explode(',', $this->label('weekdays')), $averages, 1));
        }
        return $pdf->Output('', 'S');
    }

    private function writeChart(Mpdf $pdf, string $name, array $series, array $axis, int $count): void
    {
        // Картинка из переменной: встроенный тег svg оставляет временный файл.
        $pdf->imageVars[$name] = $this->svgChart($series, $axis, $count);
        $pdf->WriteHTML('<h3>' . $this->escape($this->label($name)) . '</h3><img src="var:' . $name . '" width="180mm" />' . $this->pdfLegend());
    }

    private function seriesTable(string $column, array $names, array $series, int $decimals): string
    {
        $head = '<th align="left">' . $this->escape($this->label($column)) . '</th>';
        foreach (array_keys(self::SERIES) as $metric) {
            $head .= '<th align="right">' . $this->escape($this->label($metric)) . '</th>';
        }
        $rows = '';
        foreach ($names as $index => $name) {
            $rows .= '<tr><td>' . $this->escape($name) . '</td>';
            foreach (array_keys(self::SERIES) as $metric) {
                $rows .= '<td align="right">' . $this->number($series[$metric][$index], $decimals) . '</td>';
            }
            $rows .= '</tr>';
        }
        return '<table class="grid" width="100%"><thead><tr>' . $head . '</tr></thead><tbody>' . $rows . '</tbody></table>';
    }

    /**
     * @param array<string,array<int,float|int|null>> $series null — дня нет в периоде.
     * @param array<int,string>                       $axis   Подписи по номеру деления.
     */
    private function svgChart(array $series, array $axis, int $count): string
    {
        $width = 720;
        $height = 230;
        [$left, $top, $bottom] = [44, 10, 24];
        $plotWidth = $width - $left;
        $plotHeight = $height - $top - $bottom;
        $max = max(array_map('max', array_intersect_key($series, self::SERIES))) ?: 1;
        $x = static fn (float $slot): float => round($left + $plotWidth * $slot / $count, 1);
        $y = static fn (float $value): float => round($top + $plotHeight * (1 - $value / $max), 1);
        $text = 'font-family="dejavusanscondensed" font-size="11" fill="#555555"';
        $svg = "<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"$width\" height=\"$height\" viewBox=\"0 0 $width $height\">"
            . "<line x1=\"$left\" y1=\"{$y(0)}\" x2=\"$width\" y2=\"{$y(0)}\" stroke=\"#999999\" stroke-width=\"1\"/>"
            . '<text x="' . ($left - 6) . '" y="' . ($top + 8) . "\" text-anchor=\"end\" $text>" . $this->number($max, is_float($max) ? 1 : 0) . '</text>'
            . '<text x="' . ($left - 6) . "\" y=\"{$y(0)}\" text-anchor=\"end\" $text>0</text>";
        foreach ($series['received'] as $slot => $value) {
            if ($value > 0) {
                $svg .= '<rect x="' . $x($slot + 0.15) . "\" y=\"{$y($value)}\" width=\"" . round($plotWidth / $count * 0.7, 1)
                    . '" height="' . round($y(0) - $y($value), 1) . '" fill="' . self::SERIES['received'] . '"/>';
            }
        }
        foreach (['lost' => 5, 'transferred' => 3.5, 'accepted' => 2] as $metric => $stroke) {
            // На отсутствующем дне линия прерывается, одиночный день — точка.
            $parts = [[]];
            foreach ($series[$metric] as $slot => $value) {
                if ($value === null) {
                    $parts[] = [];
                } else {
                    $parts[count($parts) - 1][] = [$x($slot + 0.5), $y($value)];
                }
            }
            foreach (array_filter($parts) as $points) {
                $svg .= count($points) === 1
                    ? "<circle cx=\"{$points[0][0]}\" cy=\"{$points[0][1]}\" r=\"" . ($stroke / 2 + 1) . '" fill="' . self::SERIES[$metric] . '"/>'
                    : '<polyline fill="none" stroke="' . self::SERIES[$metric] . "\" stroke-width=\"$stroke\" points=\""
                        . implode(' ', array_map(static fn (array $point): string => implode(',', $point), $points)) . '"/>';
            }
        }
        foreach ($axis as $slot => $name) {
            $svg .= '<text x="' . $x($slot + 0.5) . '" y="' . ($height - 6) . "\" text-anchor=\"middle\" $text>" . $this->escape($name) . '</text>';
        }
        return $svg . '</svg>';
    }

    private function pdfLegend(): string
    {
        $items = '';
        foreach (self::SERIES as $metric => $color) {
            $items .= '<span style="color: ' . $color . ';">&#9632;</span> ' . $this->escape($this->label($metric)) . ' &nbsp;&nbsp; ';
        }
        return '<p align="center">' . $items . '</p>';
    }

    /** @param iterable $rows Строки журнала с полем outcome. */
    public function callsXlsx(iterable $rows, string $tempDir): \XLSXWriter
    {
        $writer = new \XLSXWriter();
        $writer->setTempDir($tempDir);
        $sheet = $this->sheetName($this->title);
        $writer->writeSheetHeader($sheet, array_fill_keys($this->callColumns(), 'string'), ['freeze_rows' => 1, 'widths' => [20, 18, 18, 24, 12, 14, 18]]);
        foreach ($rows as $row) {
            // XLSXWriter превращает строку с «=» в формулу, а номер звонящего приходит извне.
            $writer->writeSheetRow($sheet, preg_replace('/^=/', "'=", $this->callCells($row)));
        }
        return $writer;
    }

    /** Возвращает содержимое PDF. */
    public function callsPdf(iterable $rows, string $tempDir): string
    {
        $pdf = $this->pdf($tempDir, 'L');
        $head = '<table class="grid" width="100%"><thead><tr><th>' . implode('</th><th>', array_map([$this, 'escape'], $this->callColumns())) . '</th></tr></thead><tbody>';
        $chunk = '';
        $count = 0;
        foreach ($rows as $row) {
            $chunk .= '<tr><td>' . implode('</td><td>', array_map([$this, 'escape'], $this->callCells($row))) . '</td></tr>';
            // Небольшие таблицы освобождают память mPDF.
            if (++$count % 250 === 0) {
                $pdf->WriteHTML($head . $chunk . '</tbody></table>');
                $chunk = '';
            }
        }
        if ($chunk !== '' || $count === 0) {
            $pdf->WriteHTML($head . $chunk . '</tbody></table>');
        }
        return $pdf->Output('', 'S');
    }

    /** @return string[] */
    private function callColumns(): array
    {
        return array_merge(array_map($this->translate, ['cdr_ColumnDate', 'cdr_ColumnFrom', 'cdr_ColumnTo',
            'repModuleExtendedCDRs_cdr_ColumnLine', 'repModuleExtendedCDRs_cdr_ColumnWaitTime', 'cdr_ColumnDuration']), [$this->label('outcome')]);
    }

    /** @return string[] */
    private function callCells(array $row): array
    {
        $line = trim(($row['line'] ?? '') . ' ' . ($row['did'] ?? ''));
        return array_map('strval', [$row[0], $row[1], $row[2], $line, $row['waitTime'], $row[3], $this->label($row['outcome'])]);
    }

    private function pdf(string $tempDir, string $orientation): Mpdf
    {
        $pdf = new Mpdf(['tempDir' => $tempDir, 'orientation' => $orientation, 'simpleTables' => true, 'default_font' => 'dejavusanscondensed']);
        $pdf->SetTitle($this->title);
        $pdf->setFooter('{PAGENO} / {nbpg}');
        $pdf->WriteHTML('<style>body { font-size: 10pt; } h2 { margin: 0; } p { margin: 4px 0; } .grid { border-collapse: collapse; margin-top: 10px; }'
            . ' .grid td, .grid th { border: 0.2mm solid #bbbbbb; padding: 4px 6px; } .grid th { background-color: #f0f0f0; }</style>');
        $pdf->WriteHTML('<h2>' . $this->escape($this->title) . '</h2><p><b>' . $this->escape($this->period) . '</b></p><p>'
            . implode('<br>', array_map([$this, 'escape'], $this->filters)) . '</p>');
        return $pdf;
    }

    private function number($value, int $decimals): string
    {
        return $value === null ? '—' : number_format((float)$value, $decimals, $this->decimal, "\u{00A0}");
    }

    private function sheetName(string $name): string
    {
        $name = trim(mb_substr(preg_replace('~[\\\\/?*:\[\]\']~u', ' ', $name), 0, 31));
        return $name === '' ? 'Report' : $name;
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

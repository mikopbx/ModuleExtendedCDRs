<?php

namespace Modules\ModuleExtendedCDRs\Lib;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;
use RuntimeException;

/** Сводка по сохранённым деталям CDR, без предположения о полноте событий Asterisk. */
final class DailyQueueResults
{
    private const OUTCOMES = ['lost', 'transferred', 'completed'];
    private const DURATIONS = ['avgWait', 'avgAbandonWait', 'avgTalk'];
    private const HOURLY_METRICS = ['received', 'accepted', 'transferred', 'lost'];
    private const CDR_TIMESTAMP = '/^(\d{4}-\d{2}-\d{2} ([01]\d|2[0-3]):[0-5]\d:[0-5]\d)(?:\.(\d{1,6}))?$/D';

    /** @return array{0:string,1:string,2:array,3:bool} */
    public static function parseFilter(string $json, DateTimeZone $zone, ?DateTimeImmutable $now = null): array
    {
        $input = strlen($json) <= 16384 ? json_decode($json, true) : null;
        if (!is_array($input) || !is_string($input['dateRangeSelector'] ?? null)
            || !is_string($input['additionalFilter'] ?? '') || !is_bool($input['excludeShortCalls'] ?? false)) {
            throw new InvalidArgumentException('invalid_filter');
        }
        $today = ($now ?? new DateTimeImmutable('now', $zone))->setTimezone($zone)->setTime(0, 0);
        $period = $input['dateRangeSelector'];
        switch ($period) {
            case 'cal_Today': $from = $to = $today; break;
            case 'cal_Yesterday': $from = $to = $today->modify('-1 day'); break;
            case 'cal_LastWeek': $from = $today->modify('-6 days'); $to = $today; break;
            case 'cal_Last30Days': $from = $today->modify('-29 days'); $to = $today; break;
            case 'cal_ThisMonth':
                $from = $today->modify('first day of this month'); $to = $today->modify('last day of this month'); break;
            case 'cal_LastMonth':
                $from = $today->modify('first day of last month'); $to = $today->modify('last day of last month'); break;
            case 'cal_PreviousCalendarWeek':
                $monday = $today->modify('-' . ((int)$today->format('N') - 1) . ' days');
                $from = $monday->modify('-7 days'); $to = $monday->modify('-1 day'); break;
            default:
                if (!preg_match('~^(\d{2}/\d{2}/\d{4})(?:\s+-\s+(\d{2}/\d{2}/\d{4}))?$~D', $period, $matches)) {
                    throw new InvalidArgumentException('invalid_period');
                }
                $from = self::parseDate($matches[1], $zone);
                $to = self::parseDate($matches[2] ?? $matches[1], $zone);
        }
        if ($to < $from || $from->diff($to)->days > 365) {
            throw new InvalidArgumentException('invalid_period');
        }
        $tokens = preg_split('/\s+/', trim($input['additionalFilter'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
        if (count($tokens) > 100) {
            throw new InvalidArgumentException('invalid_queues');
        }
        $queues = [];
        foreach ($tokens as $token) {
            if (!preg_match('/^queue_(-|[a-zA-Z0-9_-]{1,100})$/D', $token, $matches)) {
                throw new InvalidArgumentException('invalid_queues');
            }
            $queues[] = $matches[1];
        }
        return [
            $from->format('Y-m-d H:i:s'), $to->modify('+1 day')->format('Y-m-d H:i:s'),
            array_values(array_unique($queues)), $input['excludeShortCalls'] ?? false,
        ];
    }

    private static function parseDate(string $value, DateTimeZone $zone): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!d/m/Y', $value, $zone);
        if ($date === false || $date->format('d/m/Y') !== $value) {
            throw new InvalidArgumentException('invalid_period');
        }
        return $date;
    }

    public static function emptyResult(DateTimeZone $zone): array
    {
        return [
            'summary' => array_fill_keys(array_merge(['received', 'uniqueCalls', 'accepted'], self::OUTCOMES), 0)
                + array_fill_keys(self::DURATIONS, null),
            'hours' => array_fill(0, 24, 0),
            'hourly' => array_fill_keys(self::HOURLY_METRICS, array_fill(0, 24, 0)),
            // Суммы по дням недели (0 — понедельник) и число таких дней в периоде.
            'weekdays' => ['days' => array_fill(0, 7, 0)] + array_fill_keys(self::HOURLY_METRICS, array_fill(0, 7, 0)),
            'timeZone' => $zone->getName(),
        ];
    }

    public function calculate(PDO $db, string $from, string $to, array $queues, bool $excludeShort, AclScope $acl, DateTimeZone $zone, ?DateTimeImmutable $now = null): array
    {
        $result = self::emptyResult($zone);
        $result['weekdays']['days'] = self::weekdayCounts($from, $to, $now ?? new DateTimeImmutable('now', $zone), $zone);
        $durations = array_fill_keys(self::DURATIONS, ['sum' => 0, 'count' => 0]);
        foreach (self::countedCalls($db, $from, $to, $queues, $excludeShort, $acl, $zone) as $call) {
            // Исход и ответ — свойства звонка, «Поступило» — число входов.
            ['hour' => $hour, 'weekday' => $weekday] = $call['facts'][0];
            foreach (array_merge(['uniqueCalls', $call['outcome']], $call['accepted'] ? ['accepted'] : []) as $metric) {
                ++$result['summary'][$metric];
                if (isset($result['hourly'][$metric])) {
                    ++$result['hourly'][$metric][$hour];
                    ++$result['weekdays'][$metric][$weekday];
                }
            }
            foreach ($call['facts'] as $fact) {
                ++$result['summary']['received'];
                ++$result['hourly']['received'][$fact['hour']];
                ++$result['weekdays']['received'][$fact['weekday']];
            }
            foreach (self::DURATIONS as $metric) {
                foreach (self::samples($call, $metric) as $seconds) {
                    $durations[$metric]['sum'] += $seconds;
                    ++$durations[$metric]['count'];
                }
            }
        }
        foreach ($durations as $metric => $samples) {
            if ($samples['count'] > 0) {
                $result['summary'][$metric] = round($samples['sum'] / $samples['count'], 2);
            }
        }
        $result['hours'] = $result['hourly']['received'];
        return $result;
    }

    /**
     * Сколько раз каждый день недели встречается в периоде. Ещё не наступившие дни не считаются:
     * иначе среднее за текущий месяц было бы занижено.
     *
     * @return int[] С понедельника по воскресенье.
     */
    private static function weekdayCounts(string $from, string $to, DateTimeImmutable $now, DateTimeZone $zone): array
    {
        $counts = array_fill(0, 7, 0);
        $end = min($to, $now->setTimezone($zone)->modify('+1 day')->format('Y-m-d 00:00:00'));
        for ($day = new DateTimeImmutable($from, $zone); $day->format('Y-m-d H:i:s') < $end; $day = $day->modify('+1 day')) {
            ++$counts[(int)$day->format('N') - 1];
        }
        return $counts;
    }

    /**
     * Среднее число звонков за один день недели; null, если такого дня в периоде нет.
     *
     * @return array<string,array<int,float|null>>
     */
    public static function weekdayAverages(array $weekdays): array
    {
        $averages = [];
        foreach (self::HOURLY_METRICS as $metric) {
            foreach ($weekdays['days'] as $day => $count) {
                $averages[$metric][$day] = $count > 0 ? round($weekdays[$metric][$day] / $count, 1) : null;
            }
        }
        return $averages;
    }

    /**
     * Звонки, из которых сложился показатель сводки, новые первыми.
     *
     * @return array{entries:int,calls:array<int,array{linkedid:string,start:string,outcome:string}>} entries — число входов
     */
    public function calls(PDO $db, string $metric, string $from, string $to, array $queues, bool $excludeShort, AclScope $acl, DateTimeZone $zone): array
    {
        if (!in_array($metric, array_merge(['received', 'uniqueCalls', 'accepted'], self::OUTCOMES, self::DURATIONS), true)) {
            throw new InvalidArgumentException('invalid_metric');
        }
        $entries = 0;
        $calls = [];
        foreach (self::countedCalls($db, $from, $to, $queues, $excludeShort, $acl, $zone) as $linkedId => $call) {
            if ($metric === 'accepted') {
                $matches = $call['accepted'];
            } elseif (in_array($metric, self::DURATIONS, true)) {
                $matches = self::samples($call, $metric) !== [];
            } else {
                $matches = in_array($metric, ['received', 'uniqueCalls', $call['outcome']], true);
            }
            if ($matches) {
                $entries += count($call['facts']);
                $calls[] = [
                    'linkedid' => (string)$linkedId,
                    'start' => $call['facts'][0]['start'],
                    'outcome' => $call['outcome'],
                ];
            }
        }
        usort($calls, static fn (array $a, array $b): int => [$b['start'], $b['linkedid']] <=> [$a['start'], $a['linkedid']]);
        return ['entries' => $entries, 'calls' => $calls];
    }

    /**
     * Звонки с их учтёнными входами. Запрос ограничивает кандидатов по периоду и ACL,
     * но читает их маршруты целиком.
     */
    private static function countedCalls(PDO $db, string $from, string $to, array $queues, bool $excludeShort, AclScope $acl, DateTimeZone $zone): \Generator
    {
        if ($acl->deniesEverything()) {
            return;
        }
        $bind = ['from' => $from, 'to' => $to];
        $aclSql = self::aclPredicate($acl, $bind);
        $sql = "WITH candidates AS (
            SELECT DISTINCT linkedid FROM cdr_general
            WHERE start >= :from AND start < :to AND typeCall IN ('2','3')
              AND linkedid <> '' AND ($aclSql)
        )
        SELECT r.id, r.linkedid, r.start, r.endtime, r.answer, r.dst_chan, r.is_app,
               r.typeCall, r.dialstatus, r.disposition, r.transfer, r.a_transfer, r.src_chan, r.src_call_id,
               r.did, r.from_account, r.src_num
        FROM candidates AS c INNER JOIN cdr_general AS r ON r.linkedid = c.linkedid
        ORDER BY c.linkedid, r.start, r.id";
        $rows = $db->prepare($sql);
        if (!$rows || !$rows->execute($bind)) {
            throw new RuntimeException('cdr_query_failed');
        }
        $route = [];
        do {
            $row = $rows->fetch(PDO::FETCH_ASSOC);
            if ($route && (!$row || $route[0]['linkedid'] !== $row['linkedid'])) {
                // Разговор до очереди относится к звонку в целом, а не к отдельной очереди.
                $earlierTalk = $queues ? null : self::talkBeforeQueue($route, $zone);
                $call = self::countedCall(self::routeFacts($route, $zone), $from, $to, $queues, $earlierTalk);
                if ($call !== null && !($excludeShort && $call['outcome'] === 'lost' && $call['waited'] !== null && $call['waited'] < 5)) {
                    yield $route[0]['linkedid'] => $call;
                }
                $route = [];
            }
            $route[] = $row;
        } while ($row);
    }

    /** Входы звонка, попавшие в отбор, и один исход на весь звонок. */
    private static function countedCall(array $routeFacts, string $from, string $to, array $queues, ?float $earlierTalk): ?array
    {
        $facts = [];
        $last = null;
        foreach ($routeFacts as $i => $fact) {
            if ($fact['start'] >= $from && $fact['start'] < $to
                && (!$queues || in_array($fact['queue'], $queues, true))
                && preg_match(self::CDR_TIMESTAMP, $fact['start'], $parts)) {
                $facts[] = $fact + ['hour' => (int)$parts[2], 'weekday' => (int)gmdate('N', strtotime(substr($parts[1], 0, 10) . ' 12:00:00 UTC')) - 1];
                $last = $i;
            }
        }
        if (!$facts) {
            return null;
        }
        $accepted = in_array(true, array_column($facts, 'accepted'), true);
        if ($earlierTalk !== null) {
            $accepted = true;
            $outcome = 'transferred';
        } elseif ($accepted) {
            $outcome = in_array('transferred', array_column($facts, 'outcome'), true) ? 'transferred' : 'completed';
        } else {
            // В отобранных очередях не ответили: смотрим, ответили ли на звонок дальше по маршруту.
            $later = array_slice($routeFacts, $last + 1);
            $answeredLater = in_array(true, array_column($later, 'accepted'), true)
                || end($routeFacts)['outcome'] === 'transferred';
            $outcome = $answeredLater ? 'transferred' : 'lost';
        }
        $waits = array_filter(array_column($facts, 'waited'), 'is_float');
        return ['facts' => $facts, 'accepted' => $accepted, 'outcome' => $outcome, 'waited' => $waits ? array_sum($waits) : null, 'earlierTalk' => $earlierTalk];
    }

    /** Длительность разговора с сотрудником, который принял звонок и перевёл его в очередь. */
    private static function talkBeforeQueue(array $route, DateTimeZone $zone): ?float
    {
        $talk = null;
        foreach ($route as $leg) {
            if (stripos((string)$leg['dst_chan'], 'Queue:') === 0) {
                return $talk;
            }
            if ($talk === null && self::isAnsweredByAgent($leg)) {
                $talk = self::duration((string)$leg['answer'], (string)$leg['endtime'], $zone) ?? 0.0;
            }
        }
        return null; // Очереди в маршруте не было.
    }

    /** Длительности звонка, входящие в среднее. @return float[] */
    private static function samples(array $call, string $metric): array
    {
        $waits = array_filter(array_column($call['facts'], 'avgWait'), 'is_float');
        if ($metric === 'avgWait') {
            return $waits;
        }
        if ($metric === 'avgAbandonWait') {
            return $call['outcome'] === 'lost' && $waits ? [array_sum($waits)] : [];
        }
        return array_filter(array_merge([$call['earlierTalk']], array_column($call['facts'], 'avgTalk')), 'is_float');
    }

    /** Повторяем только известные формы ModuleUsersUI; незнакомое условие не расширяет доступ. */
    private static function aclPredicate(AclScope $acl, array &$bind): string
    {
        if ($acl->mode() === AclScope::MODE_NONE) {
            return '1=1';
        }
        $raw = $acl->raw();
        $condition = preg_replace('/\s+/', '', $raw['conditions'] ?? '');
        $forms = [
            '(src_numIN({filteredExtensions:array})ORdst_numIN({filteredExtensions:array}))' => 'a.src_num IN (%s) OR a.dst_num IN (%s)',
            'src_numIN({filteredExtensions:array})' => 'a.src_num IN (%s)',
            '(src_numNOTIN({filteredExtensions:array})ANDdst_numNOTIN({filteredExtensions:array}))' => 'a.src_num NOT IN (%s) AND a.dst_num NOT IN (%s)',
        ];
        $numbers = $raw['bind']['filteredExtensions'] ?? null;
        if (!isset($forms[$condition]) || !is_array($numbers) || !$numbers) {
            throw new RuntimeException('unsupported_cdr_acl');
        }
        // JSON avoids the SQLite variable limit even for large groups; placeholders are reused.
        $bind['aclNumbers'] = json_encode(array_values(array_unique(array_map('strval', $numbers))), JSON_THROW_ON_ERROR);
        $list = 'SELECT value FROM json_each(:aclNumbers)';
        $predicate = sprintf($forms[$condition], $list, $list);
        return 'EXISTS (SELECT 1 FROM cdr_general AS a WHERE a.linkedid = cdr_general.linkedid AND (' . $predicate . '))';
    }

    /** Все обращения звонка: входы в очереди либо один прямой входящий. */
    private static function routeFacts(array $route, DateTimeZone $zone): array
    {
        if (!self::isIncoming($route[0])) {
            return [];
        }
        $visits = [];
        foreach ($route as $i => $leg) {
            if (preg_match('/^Queue:(.+)$/iD', (string)$leg['dst_chan'], $matches)
                && !in_array(self::status($leg), ['JOINEMPTY', 'JOINUNAVAIL', 'FULL', 'INVALIDARGS'], true)) {
                $visits[$i] = $matches[1];
            }
        }
        $facts = [];
        foreach ($visits as $i => $queue) {
            $facts[] = self::queueFact($route, $i, $queue, $zone);
        }
        if (!$visits) {
            $facts[] = self::directFact($route, $zone);
        }
        return $facts;
    }

    /**
     * Клиент позвонил снаружи: звонок пришёл с линии этой АТС или на её номер (DID).
     *
     * Одного typeCall мало. HistoryParser помечает входящими автообзвон и обратные звонки
     * (Local-канал) и исходящие, загруженные с внешних АТС: их номеров нет среди внутренних.
     * У части загруженных исходящих заполнен и DID, но звонит короткий номер сотрудника.
     */
    private static function isIncoming(array $first): bool
    {
        if (!in_array((string)$first['typeCall'], ['2', '3'], true)) {
            return false;
        }
        if (preg_match('/^(SIP|IAX)-/i', (string)$first['from_account']) === 1
            || preg_match('~^(PJSIP|SIP|IAX2)/(SIP|IAX)-~i', (string)$first['src_chan']) === 1) {
            return true;
        }
        return (string)$first['did'] !== '' && preg_match('/^\d{1,6}$/D', (string)$first['src_num']) !== 1;
    }

    /**
     * Ответил сотрудник. Времени ответа мало: загруженные с внешних АТС звонки содержат его
     * и без ответа, поэтому, как и журнал, смотрим на disposition.
     */
    private static function isAnsweredByAgent(array $leg): bool
    {
        return (string)$leg['is_app'] !== '1' && (string)$leg['answer'] !== '' && strtoupper((string)$leg['disposition']) === 'ANSWERED';
    }

    private static function queueFact(array $route, int $i, string $queue, DateTimeZone $zone): array
    {
        $leg = $route[$i];
        $start = (string)$leg['start'];
        $end = (string)$leg['endtime'];
        $answer = (string)$leg['answer'];
        $conversationIndex = $i;
        $talk = self::duration($answer, $end, $zone);
        if ($answer === '' && ($operatorIndex = self::unmarkedAnswerIndex($route, $i)) !== null) {
            // Оператор ответил во время визита, но Core не отметил это в строке очереди.
            $conversationIndex = $operatorIndex;
            $answer = (string)$route[$operatorIndex]['answer'];
            $talk = self::duration($answer, (string)$route[$operatorIndex]['endtime'], $zone);
        }
        $wait = self::duration($start, $answer ?: self::visitEnd($route, $i), $zone);
        // Core сначала записывает answer и endtime одним временем. В такой записи
        // нулевое значение не измеряет разговор: ищем его в строке оператора.
        if ($talk === 0.0 && $conversationIndex === $i) {
            $operatorIndex = self::operatorLegIndex($route, $i, $zone);
            $talk = null;
            if ($operatorIndex !== null) {
                $conversationIndex = $operatorIndex;
                $operator = $route[$operatorIndex];
                $talk = self::duration((string)$operator['answer'], (string)$operator['endtime'], $zone);
            }
        }
        if ($answer === '') {
            $outcome = self::isRedirected($route, $i) ? 'transferred' : 'lost';
        } else {
            // Ответ оператора важнее статуса выхода из очереди (TIMEOUT, BUSY и т. п.).
            $outcome = self::hasTransfer($route, $conversationIndex) ? 'transferred' : 'completed';
        }
        return self::fact($queue, $start, $outcome, $answer !== '', $wait, $wait, $talk);
    }

    /**
     * Момент выхода клиента из очереди. Core закрывает строку очереди, как только начинает звонить
     * операторам, и обновляет её время лишь при выходе со статусом очереди (например, TIMEOUT).
     * Без такого статуса клиент ждал, пока звонили операторам.
     */
    private static function visitEnd(array $route, int $i): string
    {
        $end = (string)$route[$i]['endtime'];
        if (self::leftWithQueueStatus($route[$i])) {
            return $end;
        }
        foreach ($route as $j => $leg) {
            if ($j <= $i) {
                continue;
            }
            if (stripos((string)$leg['dst_chan'], 'Queue:') === 0) {
                break;
            }
            if ((string)$leg['is_app'] !== '1') {
                $end = max($end, (string)$leg['endtime']);
            }
        }
        return $end;
    }

    private static function leftWithQueueStatus(array $leg): bool
    {
        return in_array(self::status($leg), ['TIMEOUT', 'LEAVEEMPTY', 'LEAVEUNAVAIL', 'CONTINUE', 'WITHDRAW'], true);
    }

    /** Первое отвеченное плечо сотрудника, начатое во время визита без отметки об ответе. */
    private static function unmarkedAnswerIndex(array $route, int $i): ?int
    {
        $exit = self::leftWithQueueStatus($route[$i]) ? (string)$route[$i]['endtime'] : '';
        foreach ($route as $j => $leg) {
            if ($j <= $i) {
                continue;
            }
            if (stripos((string)$leg['dst_chan'], 'Queue:') === 0 || ($exit !== '' && $leg['start'] >= $exit)) {
                return null;
            }
            if (self::isAnsweredByAgent($leg)) {
                return $j;
            }
        }
        return null;
    }

    /** Неотвеченный визит продолжился: следующая очередь или ответ сотрудника после выхода. */
    private static function isRedirected(array $route, int $i): bool
    {
        foreach ($route as $j => $leg) {
            if ($j > $i && (stripos((string)$leg['dst_chan'], 'Queue:') === 0
                || self::isAnsweredByAgent($leg))) {
                return true;
            }
        }
        return false;
    }

    /** Ищем только однозначно сопоставленный разговор, без соседних этапов маршрута. */
    private static function operatorLegIndex(array $route, int $queueIndex, DateTimeZone $zone): ?int
    {
        $queue = $route[$queueIndex];
        $sourceChannel = (string)$queue['src_chan'];
        $sourceCallId = (string)$queue['src_call_id'];
        if ($sourceChannel === '' || $sourceCallId === '') {
            return null;
        }
        $match = null;
        foreach ($route as $index => $leg) {
            if ($index <= $queueIndex || $leg['start'] < $queue['start']) {
                continue;
            }
            // Не заимствуем разговор из следующего визита в очередь.
            if (stripos((string)$leg['dst_chan'], 'Queue:') === 0 || $leg['start'] > $queue['answer']) {
                break;
            }
            if (!self::isAnsweredByAgent($leg) || $leg['src_chan'] !== $sourceChannel || $leg['src_call_id'] !== $sourceCallId
                || (string)$leg['transfer'] === '1' || (string)$leg['a_transfer'] === '1'
                || $leg['endtime'] <= $queue['answer'] || stripos((string)$leg['dst_chan'], 'PJSIP/') !== 0) {
                continue;
            }
            $answer = (string)$leg['answer'];
            $offset = $answer <= $queue['answer']
                ? self::duration($answer, (string)$queue['answer'], $zone)
                : self::duration((string)$queue['answer'], $answer, $zone);
            if ($offset === null || $offset > 1.0) {
                continue;
            }
            if (self::duration($answer, (string)$leg['endtime'], $zone) !== null) {
                if ($match !== null) {
                    return null; // Несколько подходящих плеч — длительность нельзя подтвердить.
                }
                $match = $index;
            }
        }
        return $match;
    }

    private static function directFact(array $route, DateTimeZone $zone): array
    {
        $start = (string)$route[0]['start'];
        $answerIndex = null;
        $end = '';
        foreach ($route as $i => $leg) {
            $end = max($end, (string)$leg['endtime']);
            // Время ответа приложения (IVR, MOH и т. п.) не является ответом сотрудника.
            // Core может записать ответ на доли секунды раньше начала плеча: это всё равно ответ.
            if (self::isAnsweredByAgent($leg)
                && ($answerIndex === null || $leg['answer'] < $route[$answerIndex]['answer'])) {
                $answerIndex = $i;
            }
        }
        $talk = null;
        if ($answerIndex !== null) {
            $leg = $route[$answerIndex];
            $talk = self::duration((string)$leg['answer'], (string)$leg['endtime'], $zone);
            $outcome = self::hasTransfer($route, $answerIndex) ? 'transferred' : 'completed';
        } else {
            $outcome = 'lost';
        }
        // Время до сброса прямого звонка нужно только фильтру коротких звонков.
        $waited = $answerIndex === null ? self::duration($start, $end, $zone) : null;
        return self::fact('-', $start, $outcome, $answerIndex !== null, null, $waited, $talk);
    }

    private static function fact(string $queue, string $start, string $outcome, bool $accepted, ?float $avgWait, ?float $waited, ?float $avgTalk): array
    {
        return compact('queue', 'start', 'outcome', 'accepted', 'avgWait', 'waited', 'avgTalk');
    }

    private static function status(array $leg): string
    {
        return strtoupper(trim((string)($leg['dialstatus'] ?: $leg['disposition'])));
    }

    /**
     * После отвеченного разговора новое плечо сотрудника или очереди появляется только при переводе.
     * Флаг transfer не проверяем: Core сбрасывает его при завершении звонка.
     */
    private static function hasTransfer(array $route, int $i): bool
    {
        $end = (string)$route[$i]['endtime'];
        if ($end === '') {
            return false;
        }
        foreach ($route as $j => $leg) {
            if ($j > $i && $leg['start'] >= $end && (string)$leg['a_transfer'] !== '1'
                && ((string)$leg['is_app'] !== '1' || stripos((string)$leg['dst_chan'], 'Queue:') === 0)) {
                return true;
            }
        }
        return false;
    }

    private static function duration(string $from, string $to, DateTimeZone $zone): ?float
    {
        $start = self::parseCdrTimestamp($from, $zone);
        $end = self::parseCdrTimestamp($to, $zone);
        if ($start === null || $end === null || $end < $start) {
            return null;
        }
        $seconds = $end->getTimestamp() - $start->getTimestamp();
        $microseconds = (int)$end->format('u') - (int)$start->format('u');
        return ($seconds * 1000000 + $microseconds) / 1000000;
    }

    private static function parseCdrTimestamp(string $value, DateTimeZone $zone): ?DateTimeImmutable
    {
        if (!preg_match(self::CDR_TIMESTAMP, $value, $parts)) {
            return null;
        }
        $normalized = $parts[1] . '.' . str_pad($parts[3] ?? '', 6, '0');
        $timestamp = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s.u', $normalized, $zone);
        return $timestamp && $timestamp->format('Y-m-d H:i:s.u') === $normalized ? $timestamp : null;
    }
}

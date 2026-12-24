<?php
/*
 * MikoPBX - free phone system for small business
 * Copyright © 2017-2024 Alexey Portnov and Nikolay Beketov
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

use MikoPBX\Common\Models\CallQueues;
use MikoPBX\Common\Models\Extensions;
use MikoPBX\Common\Models\IncomingRoutingTable;
use Modules\ModuleUsersGroups\Models\GroupMembers;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use stdClass;
use DateTime;
use MikoPBX\Common\Models\Sip;
use MikoPBX\Core\System\Util;
use Modules\ModuleExtendedCDRs\bin\ConnectorDB;
use Modules\ModuleExtendedCDRs\Lib\Providers\CdrDbProvider;
use Modules\ModuleExtendedCDRs\Models\CallHistory;

require_once(dirname(__DIR__) . '/vendor/autoload.php');

class GetReport
{
    private ?array $archiveAcl = null;
    private ?AclScope $aclScope = null;

    /** Only server-captured ACL constraints may be passed by the archive worker. */
    public function __construct(?array $archiveAcl = null)
    {
        $this->archiveAcl = $archiveAcl;
    }

    /**
     * ACL restriction of the current user, resolved once per report.
     * Archive worker: constraints captured by the REST request. Web/REST: hook with the JWT role.
     * CLI without captured constraints (cron reports): no user, no restriction.
     */
    private function aclScope(): AclScope
    {
        if ($this->aclScope === null) {
            if ($this->archiveAcl !== null) {
                $this->aclScope = AclScope::fromHookResult($this->archiveAcl);
            } elseif (php_sapi_name() === 'cli') {
                $this->aclScope = AclScope::none();
            } else {
                $this->aclScope = AclScope::resolveWeb(AclContext::fromWebSession());
            }
        }
        return $this->aclScope;
    }


    public function historyQueue(string $searchPhrase = '', ?int $offset = null, ?int $limit = null)
    {
        $tmpSearchPhrase = json_decode($searchPhrase, true);
        $minBilSec  = intval($tmpSearchPhrase['minBilSec']??0);
        $tmpSearchPhrase['dateRangeSelector'] = self::getDateRanges($tmpSearchPhrase['dateRangeSelector']);
        $searchPhrase = json_encode($tmpSearchPhrase, JSON_UNESCAPED_SLASHES);
        unset($tmpSearchPhrase);


        $parameters = [];
        [$start, $end, $numbers, $additionalNumbers] = $this->prepareConditionsForSearchPhrasesQueue($searchPhrase, $parameters);
        $params = [$start, $end, $numbers, $additionalNumbers];

        $parameters['order'] = ['date desc'];
        // Queue statistics follow the same ACL as the call history: only calls (linkedid) the user
        // may see in cdr_general. Both tables live in the module's SQLite database.
        $aclScope = $this->aclScope();
        if ($aclScope->deniesEverything()) {
            return [];
        }
        if ($aclScope->mode() !== AclScope::MODE_NONE) {
            $acl = $aclScope->raw();
            $old = trim((string)($parameters['conditions'] ?? ''));
            // src_num/dst_num are not indexed: bound the sub-query to the report period through the
            // "start" index (plus one day for calls that cross midnight), never the whole history.
            $period = '';
            if ($start !== '' && $end !== '' && ($endTs = strtotime($end)) !== false) {
                $period = ' AND AclCdr.start BETWEEN :aclQueueFrom: AND :aclQueueTo:';
                $parameters['bind']['aclQueueFrom'] = substr($start, 0, 10);
                $parameters['bind']['aclQueueTo'] = date('Y-m-d', $endTs + 86400) . ' 23:59:59';
            }
            $parameters['conditions'] = '(' . ($old === '' ? '1=1' : $old) . ') AND linkedid IN (SELECT AclCdr.linkedid FROM '
                . CallHistory::class . ' AS AclCdr WHERE (' . self::qualifyAclColumns($acl['conditions'], 'AclCdr') . ')' . $period . ')';
            $parameters['bind'] = array_merge($parameters['bind'] ?? [], $acl['bind']);
        }
//        if (!empty($limit)) {
//            $parameters['limit'] = $limit;
//        }
//        if (!empty($offset)) {
//            $parameters['offset'] = $offset;
//        }
        return ConnectorDB::invoke('getCdrQueue', [$parameters]);
    }

    /**
     * Whether the current user may access a recording, identified by the CDR UNIQUEID
     * (CallRecordID) or, for the legacy "view" parameter, by its stored path.
     * Callers without a restricted role (administrators, API keys, localhost) are not limited.
     */
    public function recordingAllowed(string $uniqueId, string $path = ''): bool
    {
        $aclScope = $this->aclScope();
        if ($aclScope->mode() === AclScope::MODE_NONE) {
            return true;
        }
        if ($aclScope->deniesEverything() || ($uniqueId === '' && $path === '')) {
            return false;
        }
        $parameters = $uniqueId !== ''
            ? ['conditions' => 'UNIQUEID = :aclRecordId:', 'bind' => ['aclRecordId' => $uniqueId]]
            : ['conditions' => 'recordingfile = :aclRecordPath:', 'bind' => ['aclRecordPath' => $path]];
        $parameters['columns'] = 'id';
        $parameters['limit'] = 1;
        return !empty($this->selectCDRRecordsWithFilters($parameters));
    }

    /**
     * Daily queue report for the given filter, under the ACL of the current user.
     *
     * @param string      $json   Search phrase of the report.
     * @param string|null $metric Summary metric whose calls are needed; null for the summary itself.
     * @return array{result:array,from:string,to:string,queues:string[],excludeShort:bool} queues — names, "-" for calls without a queue.
     */
    public function dailyQueueReport(string $json, ?string $metric = null): array
    {
        $zone = new \DateTimeZone(date_default_timezone_get());
        [$from, $to, $queueIds, $excludeShort] = DailyQueueResults::parseFilter($json, $zone);
        $extensions = $names = [];
        if ($queueIds) {
            $known = ['-' => ['-', '-']];
            foreach (CallQueues::find(['columns' => 'uniqid, extension, name']) as $queue) {
                $known[(string)$queue->uniqid] = [(string)$queue->extension, (string)$queue->name];
            }
            foreach ($queueIds as $id) {
                if (!isset($known[$id]) || $known[$id][0] === '') {
                    throw new \InvalidArgumentException('invalid_queues');
                }
                [$extensions[], $names[]] = $known[$id];
            }
        }
        $di = MikoPBXVersion::getDefaultDi();
        if (!$di->has(CdrDbProvider::SERVICE_NAME)) {
            $di->register(new CdrDbProvider());
        }
        $db = $di->getShared(CdrDbProvider::SERVICE_NAME)->getInternalHandler();
        $service = new DailyQueueResults();
        $result = $metric === null
            ? $service->calculate($db, $from, $to, $extensions, $excludeShort, $this->aclScope(), $zone)
            : $service->calls($db, $metric, $from, $to, $extensions, $excludeShort, $this->aclScope(), $zone);
        return ['result' => $result, 'from' => $from, 'to' => $to, 'queues' => $names, 'excludeShort' => $excludeShort];
    }

    /**
     * Journal rows of selected calls with their outcome, read in portions to bound the memory.
     *
     * @param array $calls Calls of DailyQueueResults::calls().
     */
    public function dailyQueueCallRows(array $calls, bool $mintPlayback = false): \Generator
    {
        foreach (array_chunk($calls, 500) as $portion) {
            $outcomes = array_column($portion, 'outcome', 'linkedid');
            foreach ($this->callsByLinkedIds(array_column($portion, 'linkedid'), $mintPlayback) as $row) {
                $row['outcome'] = $outcomes[$row['DT_RowId']] ?? '';
                yield $row;
            }
        }
    }

    /**
     * Journal rows of the given calls, in the given order. Legs obey the same ACL as the call history.
     *
     * @param string[] $linkedIds One page of calls.
     */
    public function callsByLinkedIds(array $linkedIds, bool $mintPlayback = false): array
    {
        if (empty($linkedIds) || $this->aclScope()->deniesEverything()) {
            return [];
        }
        $records = $this->selectCDRRecordsWithFilters([
            'conditions' => 'linkedid IN ({ids:array})',
            'columns' => 'id,disposition,start,answer,endtime,src_num,dst_num,billsec,recordingfile,did,dst_chan,linkedid,is_app,verbose_call_id,typeCall,waitTime,line,stateCall,UNIQUEID,core_cdr_id',
            'bind' => ['ids' => array_values($linkedIds)],
            'order' => ['linkedid desc', 'start asc', 'id asc'],
        ]);
        $rows = array_column($this->prepareCdrData($records, $mintPlayback), null, 'DT_RowId');
        $ordered = [];
        foreach ($linkedIds as $linkedId) {
            if (isset($rows[$linkedId])) {
                $ordered[] = $rows[$linkedId];
            }
        }
        return $ordered;
    }

    /**
     * Qualifies the call-leg columns used by ACL conditions with a model alias, so the condition
     * can run inside a sub-query next to another model.
     */
    private static function qualifyAclColumns(string $conditions, string $alias): string
    {
        // Not after ":" or "{" — those are bind placeholders (:linkedid:, {x:array}), not columns.
        return (string)preg_replace('/(?<![\w.:{])(src_num|dst_num|linkedid|UNIQUEID|recordingfile)\b(?!:)/', $alias . '.$1', $conditions);
    }

    public static function getTmpDir():string
    {
        $tmpDir = '/tmp';
        $di = MikoPBXVersion::getDefaultDi();
        if ($di) {
            $dirsConfig = $di->getShared('config');
            $tmpDir     = $dirsConfig->path('core.tempDir') . '/ModuleExtendedCDRs/reports/';
            Util::mwMkdir($tmpDir, true);
        }

        return $tmpDir;
    }

    public static function exportHistoryQueuePdf($view, $saveInFile = false): string
    {
        $tmpDir = self::getTmpDir();
        $mpdf = new Mpdf(['tempDir' => $tmpDir]);
        $html = '';
        if(!empty($view->title)){
            $html.= '<h2>' . $view->title . '</h2>';
        }
        $html.= '<h3>' . json_decode($view->searchPhrase, true)['dateRangeSelector'] . '</h3>';
        $html .= '<table border="1" cellpadding="10" cellspacing="0" style="width: 100%;">';
        $html .= '<thead><tr>' . 
            '<th>' . Util::translate('repModuleExtendedCDRs_CdrQueue_Date') . '</th>' .
            '<th>' . Util::translate('repModuleExtendedCDRs_CdrQueue_Queue') . '</th>' .
            '<th>' . Util::translate('repModuleExtendedCDRs_CdrQueue_TotalCalls') . '</th>' .
            '<th>' . Util::translate('repModuleExtendedCDRs_CdrQueue_Answered') . '</th>' .
            '<th>' . Util::translate('repModuleExtendedCDRs_CdrQueue_Missed') . '</th>' .
            '<th>' . Util::translate('repModuleExtendedCDRs_CdrQueue_AnsweredQueue') . '</th>' .
            '<th>' . Util::translate('repModuleExtendedCDRs_CdrQueue_AvgWaitTime') . '</th>' .
            '<th>' . Util::translate('repModuleExtendedCDRs_CdrQueue_AvgMissed') . '</th>' .
            '<th>' . Util::translate('repModuleExtendedCDRs_CdrQueue_AvgWaitTimeQueue') . '</th>' .
            '</tr></thead>';
        $html .= '<tbody>';
        foreach ($view->data as $index => $item) {
            $rowStyle = ($index % 2 == 1) ? 'background-color: #f0f0f0;' : '';
            $html .= '<tr>';
            $html .= '<td style="' . $rowStyle . '">' . htmlspecialchars($item['date']) . '</td>';
            $html .= '<td style="background-color: #d3d3d3;">' . htmlspecialchars($item['queueName']) . '</td>';
            $html .= '<td style="' . $rowStyle . '">' . htmlspecialchars($item['totalCalls']) . '</td>';
            $html .= '<td style="' . $rowStyle . '">' . htmlspecialchars($item['answered']) . '</td>';
            $html .= '<td style="' . $rowStyle . '">' . htmlspecialchars($item['missed']) . '</td>';
            $html .= '<td style="' . $rowStyle . '">' . htmlspecialchars($item['answeredQueue']) . '</td>';
            $html .= '<td style="' . $rowStyle . '">' . htmlspecialchars($item['avgWaitTime']) . '</td>';
            $html .= '<td style="' . $rowStyle . '">' . htmlspecialchars($item['avgMissed']) . '</td>';
            $html .= '<td style="' . $rowStyle . '">' . htmlspecialchars($item['avgWaitTimeQueue']) . '</td>';
            $html .= '</tr>';
        }
        $html .= '</tbody></table>';
        $mpdf->WriteHTML($html);
        $filename = $tmpDir . '/history-queue-calls-' . time() . '.pdf';
        if ($saveInFile === true) {
            $mpdf->Output($filename, Destination::FILE);
        } else {
            $mpdf->Output('history-queue-calls.pdf', Destination::DOWNLOAD);
        }
        return $filename;
    }

    public static function exporthistoryQueueXls($view): void
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $headers = [
            Util::translate('repModuleExtendedCDRs_CdrQueue_Date'),
            Util::translate('repModuleExtendedCDRs_CdrQueue_Queue'),
            Util::translate('repModuleExtendedCDRs_CdrQueue_TotalCalls'),
            Util::translate('repModuleExtendedCDRs_CdrQueue_Answered'),
            Util::translate('repModuleExtendedCDRs_CdrQueue_Missed'),
            Util::translate('repModuleExtendedCDRs_CdrQueue_AnsweredQueue'),
            Util::translate('repModuleExtendedCDRs_CdrQueue_AvgWaitTime'),
            Util::translate('repModuleExtendedCDRs_CdrQueue_AvgMissed'),
            Util::translate('repModuleExtendedCDRs_CdrQueue_AvgWaitTimeQueue'),
        ];
        $sheet->fromArray($headers, null, 'A1');
        $rowIndex = 2;
        foreach ($view->data as $item) {
            $sheet->setCellValueExplicit('A' . $rowIndex, htmlspecialchars($item['date']), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('B' . $rowIndex, htmlspecialchars($item['queueName']), DataType::TYPE_STRING);
            $sheet->setCellValue('C' . $rowIndex, htmlspecialchars($item['totalCalls']));
            $sheet->setCellValue('D' . $rowIndex, htmlspecialchars($item['answered']));
            $sheet->setCellValue('E' . $rowIndex, htmlspecialchars($item['missed']));
            $sheet->setCellValue('F' . $rowIndex, htmlspecialchars($item['answeredQueue']));
            $sheet->setCellValue('G' . $rowIndex, htmlspecialchars($item['avgWaitTime']));
            $sheet->setCellValue('H' . $rowIndex, htmlspecialchars($item['avgMissed']));
            $sheet->setCellValue('I' . $rowIndex, htmlspecialchars($item['avgWaitTimeQueue']));
            $rowIndex++;
        }
        $highestRow = $sheet->getHighestRow();
        $highestColumn = $sheet->getHighestColumn();
        $highestColumnIndex = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($highestColumn);
        for ($col = 1; $col <= $highestColumnIndex; $col++) {
            $maxLength = 0;
            for ($row = 1; $row <= $highestRow; $row++) {
                $cellValue = $sheet->getCellByColumnAndRow($col, $row)->getValue();
                if ($cellValue !== null) {
                    $maxLength = max($maxLength, strlen($cellValue));
                }
            }
            $sheet->getColumnDimensionByColumn($col)->setWidth($maxLength + 2);
        }
        $writer = new Xlsx($spreadsheet);

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="history-queue-calls.xlsx"');
        header('Cache-Control: max-age=0');
        $writer->save('php://output');
    }


    /**
     * Формирование журнала звонков.
     * @param string   $searchPhrase
     * @param int|null $offset
     * @param int|null $limit
     * @return stdClass
     */
    public function history(string $searchPhrase = '', ?int $offset = null, ?int $limit = null, bool $includeStatistics = true, bool $mintPlayback = false): stdClass
    {
        $tmpSearchPhrase = json_decode($searchPhrase, true);
        $minBilSec  = (int)($tmpSearchPhrase['minBilSec']??0);
        $tmpSearchPhrase['dateRangeSelector'] = self::getDateRanges($tmpSearchPhrase['dateRangeSelector']);
        $searchPhrase = json_encode($tmpSearchPhrase, JSON_UNESCAPED_SLASHES);
        unset($tmpSearchPhrase);

        $view = (object)[
            'recordsFiltered' => 0,
            'data' => [],
            'searchPhrase' => $searchPhrase,
        ];

        $parameters = [];
        $parameters['columns'] = 'COUNT(DISTINCT(linkedid)) as rows';
        // Count the number of unique calls considering filters
        if (empty($searchPhrase)) {
            return $view;
        }

        [$start, $end, $numbers, $additionalNumbers, $ids, $conversationEmployees] = $this->prepareConditionsForSearchPhrases($searchPhrase, $parameters);
        // If we couldn't understand the search phrase, return empty result
        if (empty($parameters['conditions'])) {
            $view->conditions = 'empty';
            return $view;
        }
        $aclScope = $this->aclScope();
        $additionalFilter = $aclScope->raw();
        // The raw ACL is not sent to the client: in the exclusion mode it lists hidden employees.
        $view->aclDenied = $aclScope->deniesEverything();
        $view->baseNumberFilter = array_values(array_unique(array_merge($numbers, $additionalNumbers)));

        // A user who may not see any call gets zero statistics without querying the worker.
        $recordsFilteredReq = ($includeStatistics && !$aclScope->deniesEverything())
            ? ConnectorDB::invoke('getCountCdr', [$start, $end, $numbers, $additionalNumbers, $additionalFilter, $minBilSec, $ids, $conversationEmployees])
            : [];
        $view->recordsFiltered = $recordsFilteredReq['cCalls'] ?? 0;
        $view->recordsTotal = $recordsFilteredReq['cCalls'] ?? 0;
        $view->recordsInner = $recordsFilteredReq['cINNER'] ?? 0;
        $view->recordsOutgoing = $recordsFilteredReq['cOUTGOING'] ?? 0;
        $view->recordsIncoming = $recordsFilteredReq['cINCOMING'] ?? 0;
        $view->recordsMissed = $recordsFilteredReq['cMISSED'] ?? 0;

        $allIncoming= $view->recordsIncoming + $view->recordsMissed;
        if($allIncoming === 0){
            $view->recordsMissedPercent = 0;
        }else{
            $view->recordsMissedPercent = round(100*($recordsFilteredReq['cMISSED'] ?? 0) / ($allIncoming), 1);
        }
        // Find all LinkedIDs that match the specified filter
        $parameters['columns'] = 'DISTINCT(linkedid) as linkedid';
        $parameters['order'] = ['start desc'];

        if (!empty($limit)) {
            $parameters['limit'] = $limit;
        }
        if (!empty($offset)) {
            $parameters['offset'] = $offset;
        }

        if(!empty($ids)){
            $parameters['conditions'] = '('.$parameters['conditions']. ') AND linkedid IN ({queueIds:array})';
            $parameters['bind']['queueIds'] = $ids;
        }
        $selectedLinkedIds = $this->selectCDRRecordsWithFilters($parameters);
        if (!$includeStatistics && count($selectedLinkedIds) >= 5001) {
            throw new \RuntimeException('archive_too_large');
        }
        $arrIDS = [];
        foreach ($selectedLinkedIds as $item) {
            $arrIDS[] = $item['linkedid'];
        }
        if (empty($arrIDS)) {
            return $view;
        }

        // Retrieve all detailed records for processing and merging
        if (count($arrIDS) === 1) {
            $parameters = [
                'conditions' => 'linkedid = :ids:',
                'columns' => 'id,disposition,start,answer,endtime,src_num,dst_num,billsec,recordingfile,did,dst_chan,linkedid,is_app,verbose_call_id,typeCall,waitTime,line,stateCall,UNIQUEID,core_cdr_id',
                'bind' => [
                    'ids' => $arrIDS[0],
                ],
                'order' => ['linkedid desc', 'start asc', 'id asc'],
            ];
        } else {
            $parameters = [
                'conditions' => 'linkedid IN ({ids:array})',
                'columns' => 'id,disposition,start,answer,endtime,src_num,dst_num,billsec,recordingfile,did,dst_chan,linkedid,is_app,verbose_call_id,typeCall,waitTime,line,stateCall,UNIQUEID,core_cdr_id',
                'bind' => [
                    'ids' => $arrIDS,
                ],
                'order' => ['linkedid desc', 'start asc', 'id asc'],
            ];
        }

        // Apply the same employee/answer restriction to details and archive candidates.
        $this->addEmployeeConversationConditions($parameters, $conversationEmployees);
        $selectedRecords = $this->selectCDRRecordsWithFilters($parameters);
        $view->data = $this->prepareCdrData($selectedRecords, $mintPlayback);
        return $view;
    }

    private function prepareCdrData($selectedRecords, bool $mintPlayback = false):array
    {
        $arrCdr = [];
        $objectLinkedCallRecord = (object)[
            'linkedid' => '',
            'disposition' => '',
            'start' => '',
            'endtime' => '',
            'src_num' => '',
            'dst_num' => '',
            'billsec' => 0,
            'typeCall' => '',
            'stateCall' => '',
            'waitTime' => '',
            'line' => '',
            'lineId' => '',
            'answered' => [],
            'detail' => [],
            'ids' => [],
            'did' => ''
        ];

        $providers = Sip::find("type='friend'");
        $providerRows = [];
        foreach ($providers as $provider) {
            $providerRows[] = [
                'uniqid' => $provider->uniqid,
                'username' => $provider->username,
                'description' => $provider->description,
                'host' => $provider->host,
            ];
        }
        // Incoming routes map a DID to a provider explicitly, extending the pool of "logins".
        // This lets DID refinement work for IP-authorized providers that carry no SIP username.
        $routes = IncomingRoutingTable::find("provider IS NOT NULL AND provider != ''");
        $routeRows = [];
        foreach ($routes as $route) {
            $routeRows[] = [
                'provider' => $route->provider,
                'number' => $route->number,
            ];
        }
        $trunkResolver = new TrunkResolver($providerRows, $routeRows);
        unset($providers, $routes);

        $statsCall = [
            CallHistory::CALL_STATE_OK => Util::translate('repModuleExtendedCDRs_cdr_CALL_STATE_OK', false),
            CallHistory::CALL_STATE_TRANSFER => Util::translate('repModuleExtendedCDRs_cdr_CALL_STATE_TRANSFER', false),
            CallHistory::CALL_STATE_MISSED => Util::translate('repModuleExtendedCDRs_cdr_CALL_STATE_MISSED', false),
            CallHistory::CALL_STATE_OUTGOING_FAIL => Util::translate(
                'repModuleExtendedCDRs_cdr_CALL_STATE_OUTGOING_FAIL',
                false
            ),
            CallHistory::CALL_STATE_RECALL_CLIENT => Util::translate(
                'repModuleExtendedCDRs_cdr_CALL_STATE_RECALL_CLIENT',
                false
            ),
            CallHistory::CALL_STATE_RECALL_USER => Util::translate(
                'repModuleExtendedCDRs_cdr_CALL_STATE_RECALL_USER',
                false
            ),
            CallHistory::CALL_STATE_APPLICATION => Util::translate(
                'repModuleExtendedCDRs_cdr_CALL_STATE_APPLICATION',
                false
            ),
        ];
        $typeCallNames = [
            CallHistory::CALL_TYPE_INNER => Util::translate('repModuleExtendedCDRs_cdr_CALL_TYPE_INNER', false),
            CallHistory::CALL_TYPE_OUTGOING => Util::translate('repModuleExtendedCDRs_cdr_CALL_TYPE_OUTGOING', false),
            CallHistory::CALL_TYPE_INCOMING => Util::translate('repModuleExtendedCDRs_cdr_CALL_TYPE_INCOMING', false),
            CallHistory::CALL_TYPE_MISSED => Util::translate('repModuleExtendedCDRs_cdr_CALL_TYPE_MISSED', false),
        ];

        // Запоминаем linkedid, у которых имя линии уже определено по DID, чтобы поздние плечи его не затирали.
        $lineFixedByDid = [];

        foreach ($selectedRecords as $arrRecord) {
            $record = (object)$arrRecord;
            if (!array_key_exists($record->linkedid, $arrCdr)) {
                $arrCdr[$record->linkedid] = clone $objectLinkedCallRecord;
            }
            if (intval($record->is_app) !== 1 && intval($record->billsec) > 0 && ($record->disposition === 'ANSWER' || $record->disposition === 'ANSWERED')) {
                $disposition = 'ANSWERED';
            } else {
                $disposition = 'NOANSWER';
            }
            $linkedRecord = $arrCdr[$record->linkedid];
            $linkedRecord->linkedid = $record->linkedid;
            $linkedRecord->typeCall = $record->typeCall;
            $linkedRecord->typeCallDesc = $typeCallNames[$record->typeCall];
            $linkedRecord->waitTime = intval($record->waitTime);

            // Приоритет: если DID входящего звонка совпадает с логином (username) учётки провайдера —
            // показываем именно её. Так различаются несколько учёток одного провайдера на одной линии
            // (ограничение Asterisk: плечи приходят на один peer и отличаются только по DID).
            $resolution = $trunkResolver->resolve(
                ['line' => $record->line, 'did' => $record->did],
                $record->typeCall
            );
            if ($resolution['status'] === 'resolved' && $resolution['source'] === 'did_username') {
                $linkedRecord->line = $resolution['name'];
                $linkedRecord->lineId = $resolution['id'];
                $lineFixedByDid[$record->linkedid] = true;
            } elseif (empty($lineFixedByDid[$record->linkedid])) {
                if ($resolution['name'] !== '') {
                    $linkedRecord->line = $resolution['name'];
                    $linkedRecord->lineId = $resolution['id'];
                }
            }
            $linkedRecord->disposition = $linkedRecord->disposition !== 'ANSWERED' ? $disposition : 'ANSWERED';
            $linkedRecord->start = $linkedRecord->start === '' ? $record->start : $linkedRecord->start;

            $okState = [CallHistory::CALL_STATE_OK, CallHistory::CALL_STATE_RECALL_CLIENT, CallHistory::CALL_STATE_RECALL_USER];
            if (in_array($record->stateCall, $okState,true)) {
                $linkedRecord->stateCall = $statsCall[$record->stateCall];
                $linkedRecord->stateCallIndex = $record->stateCall;
            } elseif ($record->stateCall !== CallHistory::CALL_STATE_APPLICATION) {
                $linkedRecord->stateCall = ($linkedRecord->stateCall === '') ? $statsCall[$record->stateCall] : $linkedRecord->stateCall;
                $linkedRecord->stateCallIndex = $linkedRecord->stateCall === '' ? $record->stateCall : $linkedRecord->stateCall;
            }

            if ($linkedRecord->typeCall === CallHistory::CALL_TYPE_INCOMING) {
                $linkedRecord->did = ($linkedRecord->did === '') ? $record->did : $linkedRecord->did;
            }

            $linkedRecord->endtime = max($record->endtime, $linkedRecord->endtime);
            $linkedRecord->src_num = $linkedRecord->src_num === '' ? $record->src_num : $linkedRecord->src_num;
            $linkedRecord->dst_num = $linkedRecord->dst_num === '' ? $record->dst_num : $linkedRecord->dst_num;
            $linkedRecord->billsec += (int)$record->billsec;
            $isAppWithRecord = (intval($record->is_app) === 1 && file_exists($record->recordingfile));
            if ($disposition === 'ANSWERED' || $isAppWithRecord) {
                if (intval($record->is_app) === 1) {
                    $waitTime = 0;
                } else {
                    $linkedRecord->answerTime = empty($linkedRecord->answerTime) ? $record->answer : $linkedRecord->answerTime;
                    $waitTime = strtotime($record->answer) - strtotime($record->start);
                }

                $formattedDate = date('Y-m-d-H_i', strtotime($linkedRecord->start));
                $uid = str_replace('mikopbx-', '', $linkedRecord->linkedid);
                $prettyFilename = "$uid-$formattedDate-$record->src_num-$record->dst_num-$record->id";
                // Recordings are played/downloaded via Core's v3 token-guarded endpoints
                // (the legacy v2 path serves only /media/). Mint a token from the stored
                // Core CDR id; if none (NULL/0 = pre-feature or pruned from Core CDR) or
                // Redis is unavailable, leave the URLs empty and the UI hides the player.
                // Mint only for the interactive, paginated admin table ($mintPlayback).
                // Exports (PDF/XLSX/JSON) and aggregate reports run history over the whole
                // range without pagination; minting there would flood Redis with per-row
                // tokens that those formats never use.
                $coreCdrId = (int)($record->core_cdr_id ?? 0);
                $playbackUrls = ($mintPlayback && !empty($record->recordingfile) && php_sapi_name() !== 'cli')
                    ? PlaybackToken::urlsFor($coreCdrId)
                    : null;
                $linkedRecord->answered[] = [
                    'id' => $record->id,
                    'start' => date('d-m-Y H:i:s', strtotime($record->start)),
                    'endtime' => date('d-m-Y H:i:s', strtotime($record->endtime)),
                    'waitTime' => gmdate($waitTime < 3600 ? 'i:s' : 'G:i:s', $waitTime),
                    'billsec' => gmdate($record->billsec < 3600 ? 'i:s' : 'G:i:s', $record->billsec),
                    'billSecInt' => $record->billsec,
                    'durationInt' => strtotime($record->endtime) - strtotime($record->start),
                    'src_num' => $record->src_num,
                    'dst_num' => $record->dst_num,
                    'recordingfile' => $record->recordingfile,
                    'prettyFilename' => $prettyFilename,
                    'stateCall' => $statsCall[$record->stateCall],
                    'stateCallIndex' => $record->stateCall,
                    'uid' => $record->UNIQUEID,
                    'core_cdr_id' => $coreCdrId,
                    'playback_url' => $playbackUrls['playback_url'] ?? '',
                    'download_url' => $playbackUrls['download_url'] ?? '',
                ];
            } else {
                $waitTime = strtotime($record->endtime) - strtotime($record->start);
                $linkedRecord->answered[] = [
                    'id' => $record->id,
                    'start' => date('d-m-Y H:i:s', strtotime($record->start)),
                    'endtime' => date('d-m-Y H:i:s', strtotime($record->endtime)),
                    'waitTime' => gmdate($waitTime < 3600 ? 'i:s' : 'G:i:s', $waitTime),
                    'billsec' => gmdate('i:s', 0),
                    'billSecInt' => 0,
                    'durationInt' => $waitTime,
                    'src_num' => $record->src_num,
                    'dst_num' => $record->dst_num,
                    'recordingfile' => '',
                    'prettyFilename' => '',
                    'stateCall' => $statsCall[$record->stateCall],
                    'stateCallIndex' => $record->stateCall,
                    'uid' => $record->UNIQUEID,
                ];
            }
            $linkedRecord->detail[] = $record;
            if (!empty($record->verbose_call_id)) {
                $linkedRecord->ids[] = $record->verbose_call_id;
            }
        }
        $output = [];
        foreach ($arrCdr as $cdr) {
            $timing = gmdate($cdr->billsec < 3600 ? 'i:s' : 'G:i:s', $cdr->billsec);
            if ('ANSWERED' !== $cdr->disposition) {
                // Это пропущенный.
                $cdr->waitTime = strtotime($cdr->endtime) - strtotime($cdr->start);
            }
            $additionalClass = (empty($cdr->answered)) ? 'ui' : 'detailed';

            if(!empty($cdr->answerTime)){
                $realWaitTime = max(0,strtotime($cdr->answerTime)-strtotime($cdr->start));
            }else{
                $realWaitTime = max(0,strtotime($cdr->endtime)-strtotime($cdr->start));
            }
            $output[] = [
                date('d-m-Y H:i:s', strtotime($cdr->start)),
                $cdr->src_num,
                $cdr->dst_num,
                $timing === '00:00' ? '' : $timing,
                $cdr->answered,
                $cdr->disposition,
                'waitTime' => gmdate($realWaitTime < 3600 ? 'i:s' : 'G:i:s', $realWaitTime),
                // 'waitTime' => gmdate($cdr->waitTime < 3600 ? 'i:s' : 'G:i:s', $cdr->waitTime),
                'stateCall' => $cdr->stateCall,
                'typeCall' => $cdr->typeCall,
                'typeCallDesc' => $cdr->typeCallDesc,
                'line' => $cdr->line,
                'lineId' => $cdr->lineId,
                'did' => $cdr->did,
                'billsec' => $cdr->billsec,
                'DT_RowId' => $cdr->linkedid,
                'DT_RowClass' => trim($additionalClass . ' ' . ('NOANSWER' === $cdr->disposition ? 'negative' : '')),
                'ids' => rawurlencode(implode('&', array_unique($cdr->ids))),
            ];
        }

        return $output;
    }

    public static function exportHistoryXls($view): void
    {
        /**
         * PhpSpreadsheet keeps the whole workbook in memory and can easily OOM on large exports.
         * Prefer streaming XLSXWriter (already installed via composer) to minimize RAM usage.
         */
        if (class_exists(\XLSXWriter::class)) {
            $sheetName = 'Calls';
            $writer = new \XLSXWriter();
            $writer->setTempDir(sys_get_temp_dir());

            $headers = [
                Util::translate('repModuleExtendedCDRs_cdr_ColumnTypeState') => 'string',
                Util::translate('cdr_ColumnDate') => 'string',
                Util::translate('cdr_ColumnFrom') => 'string',
                Util::translate('cdr_ColumnTo') => 'string',
                Util::translate('repModuleExtendedCDRs_cdr_ColumnLine') => 'string',
                Util::translate('repModuleExtendedCDRs_cdr_ColumnWaitTime') => 'string',
                Util::translate('cdr_ColumnDuration') => 'string',
                Util::translate('repModuleExtendedCDRs_cdr_ColumnCallState') => 'string',
                'id' => 'string',
            ];

            $writer->writeSheetHeader($sheetName, $headers, [
                'freeze_rows' => 1,
                // Fixed widths avoid expensive "scan entire sheet to autosize" logic.
                'widths' => [18, 20, 18, 18, 18, 14, 12, 18, 24],
            ]);

            foreach ($view->data as $baseItem) {
                $typeCallDesc = (string)($baseItem['typeCallDesc'] ?? '');
                $line = (string)($baseItem['line'] ?? '');
                $linkedId = (string)($baseItem['DT_RowId'] ?? '');
                $records = $baseItem['4'] ?? [];
                foreach ($records as $item) {
                    $writer->writeSheetRow($sheetName, [
                        $typeCallDesc,
                        (string)($item['start'] ?? ''),
                        (string)($item['src_num'] ?? ''),
                        (string)($item['dst_num'] ?? ''),
                        $line,
                        (string)($item['waitTime'] ?? ''),
                        (string)($item['billsec'] ?? ''),
                        (string)($item['stateCall'] ?? ''),
                        $linkedId,
                    ]);
                }
            }

            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="calls_report.xlsx"');
            header('Cache-Control: max-age=0');
            $writer->writeToStdOut();
            return;
        }

        // Fallback to PhpSpreadsheet if XLSXWriter is not available.
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $headers = [
            Util::translate('repModuleExtendedCDRs_cdr_ColumnTypeState'),
            Util::translate('cdr_ColumnDate'),
            Util::translate('cdr_ColumnFrom'),
            Util::translate('cdr_ColumnTo'),
            Util::translate('repModuleExtendedCDRs_cdr_ColumnLine'),
            Util::translate('repModuleExtendedCDRs_cdr_ColumnWaitTime'),
            Util::translate('cdr_ColumnDuration'),
            Util::translate('repModuleExtendedCDRs_cdr_ColumnCallState'),
            'id'
        ];
        $sheet->fromArray($headers, null, 'A1');
        $rowIndex = 2;
        foreach ($view->data as $baseItem) {
            foreach (($baseItem['4'] ?? []) as $item) {
                $sheet->setCellValue('A' . $rowIndex, (string)($baseItem['typeCallDesc'] ?? ''));
                $sheet->setCellValue('B' . $rowIndex, (string)($item['start'] ?? ''));
                $sheet->setCellValue('C' . $rowIndex, (string)($item['src_num'] ?? ''));
                $sheet->setCellValue('D' . $rowIndex, (string)($item['dst_num'] ?? ''));
                $sheet->setCellValue('E' . $rowIndex, (string)($baseItem['line'] ?? ''));
                $sheet->setCellValue('F' . $rowIndex, (string)($item['waitTime'] ?? ''));
                $sheet->setCellValue('G' . $rowIndex, (string)($item['billsec'] ?? ''));
                $sheet->setCellValue('H' . $rowIndex, (string)($item['stateCall'] ?? ''));
                $sheet->setCellValue('I' . $rowIndex, (string)($baseItem['DT_RowId'] ?? ''));
                $rowIndex++;
            }
        }

        $writer = new Xlsx($spreadsheet);
        $writer->setPreCalculateFormulas(false);
        $writer->setUseDiskCaching(true, sys_get_temp_dir());

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="calls_report.xlsx"');
        header('Cache-Control: max-age=0');
        $writer->save('php://output');
    }

    public static function exportHistoryPdf($view, $saveInFile = false): string
    {
        $tmpDir = self::getTmpDir();
        // mPDF can consume a lot of RAM for large tables.
        // 1) Don't build one huge HTML string
        // 2) Split output into multiple small tables (repeat header) so mPDF can release table data sooner.
        $mpdf = new Mpdf([
            'tempDir' => $tmpDir,
            'simpleTables' => true,
            'packTableData' => true,
        ]);

        if (!empty($view->title)) {
            $mpdf->WriteHTML('<h2>' . htmlspecialchars((string)$view->title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</h2>');
        }
        $search = json_decode((string)($view->searchPhrase ?? ''), true);
        $dateRangeSelector = $search['dateRangeSelector'] ?? '';
        $mpdf->WriteHTML('<h3>' . htmlspecialchars((string)$dateRangeSelector, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</h3>');

        $tableHeader = '<table border="1" cellpadding="4" cellspacing="0" style="width: 100%;">' .
            '<thead><tr>' .
            '<th>' . Util::translate('repModuleExtendedCDRs_cdr_ColumnTypeState') . '</th>' .
            '<th>' . Util::translate('cdr_ColumnDate') . '</th>' .
            '<th>' . Util::translate('cdr_ColumnFrom') . '</th>' .
            '<th>' . Util::translate('cdr_ColumnTo') . '</th>' .
            '<th>' . Util::translate('repModuleExtendedCDRs_cdr_ColumnLine') . '</th>' .
            '<th>' . Util::translate('repModuleExtendedCDRs_cdr_ColumnWaitTime') . '</th>' .
            '<th>' . Util::translate('cdr_ColumnDuration') . '</th>' .
            '<th>' . Util::translate('repModuleExtendedCDRs_cdr_ColumnCallState') . '</th>' .
            '<th>id</th>' .
            '</tr></thead><tbody>';
        $tableFooter = '</tbody></table>';

        $rowsChunk = '';
        $rowsInChunk = 0;
        $flushEvery = 250; // rows per table chunk

        foreach (($view->data ?? []) as $baseItem) {
            $typeCallDesc = htmlspecialchars((string)($baseItem['typeCallDesc'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $line = htmlspecialchars((string)($baseItem['line'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $linkedId = htmlspecialchars((string)($baseItem['DT_RowId'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            foreach (($baseItem['4'] ?? []) as $item) {
                $rowsChunk .= '<tr>' .
                    '<td>' . $typeCallDesc . '</td>' .
                    '<td>' . htmlspecialchars((string)($item['start'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</td>' .
                    '<td>' . htmlspecialchars((string)($item['src_num'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</td>' .
                    '<td>' . htmlspecialchars((string)($item['dst_num'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</td>' .
                    '<td>' . $line . '</td>' .
                    '<td>' . htmlspecialchars((string)($item['waitTime'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</td>' .
                    '<td>' . htmlspecialchars((string)($item['billsec'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</td>' .
                    '<td>' . htmlspecialchars((string)($item['stateCall'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</td>' .
                    '<td>' . $linkedId . '</td>' .
                    '</tr>';

                $rowsInChunk++;
                if ($rowsInChunk >= $flushEvery) {
                    $mpdf->WriteHTML($tableHeader . $rowsChunk . $tableFooter . '<pagebreak />');
                    $rowsChunk = '';
                    $rowsInChunk = 0;
                }
            }
        }

        if ($rowsChunk !== '') {
            $mpdf->WriteHTML($tableHeader . $rowsChunk . $tableFooter);
        }
        $filename = $tmpDir . '/calls_report-' . time() . '.pdf';

        if ($saveInFile === true) {
            $mpdf->Output($tmpDir . '/calls_report-' . time() . '.pdf', Destination::FILE);
        } else {
            $mpdf->Output('calls_report.pdf', Destination::DOWNLOAD);
        }

        return $filename;
    }

    /**
     * Формирование сводного отчета по сотрудникам.
     * @param string   $searchPhrase
     * @param int|null $offset
     * @param int|null $limit
     * @return stdClass
     */
    public function outgoingEmployeeCalls(string $searchPhrase = '', ?int $offset = null, ?int $limit = null): stdClass
    {
        $tmpSearchPhrase = json_decode($searchPhrase, true);
        $tmpSearchPhrase['typeCall'] = 'outgoing-calls';
        $tmpSearchPhrase['dateRangeSelector'] = self::getDateRanges($tmpSearchPhrase['dateRangeSelector']);
        $minBilSec = $tmpSearchPhrase['minBilSec'] ?? 0;
        $searchPhrase = json_encode($tmpSearchPhrase, JSON_UNESCAPED_SLASHES);
        unset($tmpSearchPhrase);

        $resultView = (object)[
            'data' => [],
            'searchPhrase' => $searchPhrase,
        ];

        $view = $this->history($searchPhrase);
        // Employees chosen in the search (numbers, groups), restricted by the user's ACL scope.
        $selectedNumbers = array_values(array_unique(array_map('strval', $view->baseNumberFilter ?? [])));
        $extensionsFilter = [
            'type=:staffType:',
            'columns' => 'number,callerid',
            'order' => 'number',
            'bind' => ['staffType' => Extensions::TYPE_SIP],
        ];
        if (!empty($selectedNumbers)) {
            $extensionsFilter[0] .= ' AND number IN ({selectedNumbers:array})';
            $extensionsFilter['bind']['selectedNumbers'] = $selectedNumbers;
        }
        $extensionsFilter = $this->aclScope()->applyToStaffQuery($extensionsFilter);
        $staffNumbers = Extensions::find($extensionsFilter)->toArray();
        $staffNumbers = array_combine(
            array_column($staffNumbers, 'number'),
            array_column($staffNumbers, 'callerid')
        );

        $resultsCdrData = [];
        $typeCallOutgoing = (int)CallHistory::CALL_TYPE_OUTGOING;

        $resultView->srcData = [];
        foreach ($view->data as $call) {
            if ((int)$call['typeCall'] !== $typeCallOutgoing) {
                continue;
            }
            foreach ($call[4] as $detail) {
                if (!isset($staffNumbers[$detail['src_num']])) {
                    continue;
                }
                if ($detail['billSecInt'] >= $minBilSec) {
                    if (!isset($resultsCdrData[$detail['src_num']])) {
                        $resultsCdrData[$detail['src_num']] = [
                            'count' => 0,
                            'total_billsec' => 0
                        ];
                    }
                    $resultsCdrData[$detail['src_num']]['count']++;
                    $resultsCdrData[$detail['src_num']]['total_billsec'] += $detail['billSecInt'];
                }
            }
        }

        foreach ($staffNumbers as $number => $userData) {
            $staffNumbers[$number] = [
                'number' => $number,
                'callerId' => $userData,
                'countCalls' => $resultsCdrData[$number]['count'] ?? 0,
                'billSecCalls' => $resultsCdrData[$number]['total_billsec'] ?? 0,
                'billMinCalls' => round(($resultsCdrData[$number]['total_billsec'] ?? 0) / 60, 2),
                'billHourCalls' => round(($resultsCdrData[$number]['total_billsec'] ?? 0) / 60 / 60, 2),
            ];
            unset($resultsCdrData[$number]);
        }
        unset($resultsCdrData);

        $resultView->recordsFiltered = count($staffNumbers);
        $resultView->recordsTotal = count($staffNumbers);

        if ($offset !== null) {
            $staffNumbers = array_slice($staffNumbers, $offset);
        }
        if ($limit !== null) {
            $staffNumbers = array_slice($staffNumbers, 0, $limit);
        }
        $resultView->data = array_values($staffNumbers);
        return $resultView;
    }

    public static function exportOutgoingEmployeeCallsPrintPdf($view, $saveInFile = false): string
    {
        $tmpDir = self::getTmpDir();
        $mpdf = new Mpdf(['tempDir' => $tmpDir]);
        $html = '';
        if(!empty($view->title)){
            $html.= '<h2>' . $view->title . '</h2>';
        }
        $html.= '<h3>' . json_decode($view->searchPhrase, true)['dateRangeSelector'] . '</h3>';
        $html .= '<table border="1" cellpadding="10" cellspacing="0" style="width: 100%;">';
        $html .= '<tr>';
        $html .= '<thead>' . '<th>' . Util::translate('repModuleExtendedCDRs_outgoingEmployeeCalls_callerId') . '</th>' .
                    '<th>' . Util::translate('repModuleExtendedCDRs_outgoingEmployeeCalls_number') . '</th>' .
                    '<th>' . Util::translate('repModuleExtendedCDRs_outgoingEmployeeCalls_billHourCalls') . '</th>' .
                    '<th>' . Util::translate('repModuleExtendedCDRs_outgoingEmployeeCalls_billMinCalls') . '</th>' .
                    '<th>' . Util::translate('repModuleExtendedCDRs_outgoingEmployeeCalls_billSecCalls') . '</th>' .
                    '<th>' . Util::translate('repModuleExtendedCDRs_outgoingEmployeeCalls_countCalls') .
                    '</th>' .
                 '</thead>';
        $html .= '<tbody>';
        foreach ($view->data as $index => $item) {
            $rowStyle = ($index % 2 == 1) ? 'background-color: #f0f0f0;' : '';
            $html .= '<tr>';
            $html .= '<td style="' . $rowStyle . '">' . htmlspecialchars($item['callerId']) . '</td>';
            $html .= '<td style="background-color: #d3d3d3;">' . htmlspecialchars($item['number']) . '</td>';
            $html .= '<td style="' . $rowStyle . '">' . htmlspecialchars($item['billHourCalls']) . '</td>';
            $html .= '<td style="' . $rowStyle . '">' . htmlspecialchars($item['billMinCalls']) . '</td>';
            $html .= '<td style="' . $rowStyle . '">' . htmlspecialchars($item['billSecCalls']) . '</td>';
            $html .= '<td style="' . $rowStyle . '">' . htmlspecialchars($item['countCalls']) . '</td>';
            $html .= '</tr>';
        }
        $html .= '</tbody></table>';
        $mpdf->WriteHTML($html);
        $filename = $tmpDir . '/outgoing-employee-calls-' . time() . '.pdf';
        if ($saveInFile === true) {
            $mpdf->Output($filename, Destination::FILE);
        } else {
            $mpdf->Output('outgoing-employee-calls.pdf', Destination::DOWNLOAD);
        }
        return $filename;
    }

    public static function exportOutgoingEmployeeCallsPrintXls($view): void
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $headers = [
            Util::translate('repModuleExtendedCDRs_outgoingEmployeeCalls_callerId'),
            Util::translate('repModuleExtendedCDRs_outgoingEmployeeCalls_number'),
            Util::translate('repModuleExtendedCDRs_outgoingEmployeeCalls_billHourCalls'),
            Util::translate('repModuleExtendedCDRs_outgoingEmployeeCalls_billMinCalls'),
            Util::translate('repModuleExtendedCDRs_outgoingEmployeeCalls_billSecCalls'),
            Util::translate('repModuleExtendedCDRs_outgoingEmployeeCalls_countCalls'),
        ];
        $sheet->fromArray($headers, null, 'A1');
        $rowIndex = 2;
        foreach ($view->data as $item) {
            $sheet->setCellValueExplicit('A' . $rowIndex, htmlspecialchars($item['callerId']), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('B' . $rowIndex, htmlspecialchars($item['number']), DataType::TYPE_STRING);
            $sheet->setCellValue('C' . $rowIndex, htmlspecialchars($item['billHourCalls']));
            $sheet->setCellValue('D' . $rowIndex, htmlspecialchars($item['billMinCalls']));
            $sheet->setCellValue('E' . $rowIndex, htmlspecialchars($item['billSecCalls']));
            $sheet->setCellValue('F' . $rowIndex, htmlspecialchars($item['countCalls']));
            $rowIndex++;
        }
        $highestRow = $sheet->getHighestRow();
        $highestColumn = $sheet->getHighestColumn();
        $highestColumnIndex = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($highestColumn);
        for ($col = 1; $col <= $highestColumnIndex; $col++) {
            $maxLength = 0;
            for ($row = 1; $row <= $highestRow; $row++) {
                $cellValue = $sheet->getCellByColumnAndRow($col, $row)->getValue();
                if ($cellValue !== null) {
                    $maxLength = max($maxLength, strlen($cellValue));
                }
            }
            $sheet->getColumnDimensionByColumn($col)->setWidth($maxLength + 2);
        }
        $writer = new Xlsx($spreadsheet);

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="outgoing-employee-calls.xlsx"');
        header('Cache-Control: max-age=0');
        $writer->save('php://output');
    }

    public function historyDetail($dateFrom, $dateTo, $phoneNumbers, $excludeNumbers):array
    {
        $parameters = $this->getParametersQueue($dateFrom, $dateTo, $phoneNumbers, $excludeNumbers);
        if(empty($parameters)){
            return [];
        }
        $selectedLinkedIds = $this->selectCDRRecordsWithFilters($parameters);
        $arrIDS = [];
        foreach ($selectedLinkedIds as $item) {
            $arrIDS[] = $item['linkedid'];
        }
        if (empty($arrIDS)) {
            return [];
        }
        // Retrieve all detailed records for processing and merging
        if (count($arrIDS) === 1) {
            $conditions = 'linkedid = :ids:';
            $ids = $arrIDS[0];

        } else {
            $conditions = 'linkedid IN ({ids:array})';
            $ids = $arrIDS;
        }
        $parameters = [
            'conditions' => $conditions,
            'columns' => 'id,disposition,start,answer,endtime,src_num,dst_num,billsec,recordingfile,did,dst_chan,linkedid,is_app,verbose_call_id,typeCall,waitTime,line,stateCall,UNIQUEID',
            'bind' => [
                'ids' => $ids,
            ],
            'order' => ['linkedid asc', 'start asc', 'id asc'],
        ];

        $selectedRecords = $this->selectCDRRecordsWithFilters($parameters);
        $results = $this->prepareCdrData($selectedRecords);

        $typeCallNames = [
            CallHistory::CALL_TYPE_INNER    => 'INNER',
            CallHistory::CALL_TYPE_OUTGOING => 'OUT',
            CallHistory::CALL_TYPE_INCOMING => 'IN',
            CallHistory::CALL_TYPE_MISSED   => 'IN',
        ];
        $output = [];

        foreach ($phoneNumbers as $index => $phone){
            $phoneNumbers[$index] = ConnectorDB::getPhoneIndex($phone);
        }
        foreach ($excludeNumbers as $index => $phone){
            $excludeNumbers[$index] = ConnectorDB::getPhoneIndex($phone);
        }

        foreach ($results as $callData) {
            foreach ($callData[4] as $cdrData){
                $srcIndex = ConnectorDB::getPhoneIndex($cdrData['src_num']);
                $dstIndex = ConnectorDB::getPhoneIndex($cdrData['dst_num']);
                if(!empty($excludeNumbers) && (in_array($srcIndex, $excludeNumbers) || in_array($dstIndex, $excludeNumbers)) ){
                    continue;
                }
                if(!empty($phoneNumbers) && !in_array($srcIndex, $phoneNumbers) && !in_array($dstIndex, $phoneNumbers) ){
                    continue;
                }
                $output[] = [
                    'CallID'        => $callData['DT_RowId'],
                    'CallRecordID'  => $cdrData['uid'],
                    'recordingfile' => $cdrData['recordingfile'],
                    'prettyFilename'=> $cdrData['prettyFilename'],
                    'NumFromGeneral'=> $callData[1],
                    'NumFrom'       => $cdrData['src_num'],
                    'NumTo'         => $cdrData['dst_num'],
                    'Direction'     => $typeCallNames[$callData['typeCall']],
                    'Status'        => $cdrData['billSecInt']>0? 'ANSWERED' : 'NOANSWER',
                    'Duration'      => $cdrData['durationInt'],
                    'Billsec'       => $cdrData['billSecInt'],
                    'CallDateStart' => $cdrData['start'],
                    'CallDateEnd'   => $cdrData['endtime'],
                    'Provider'      => $callData['line'],
                    'ProviderId'      => $callData['lineId'],
                ];
            }
        }
        return $output;
    }

    /**
     * @param $dateFrom
     * @param $dateTo
     * @param $phoneNumbers
     * @param $excludeNumbers
     * @return array
     */
    private function getParametersQueue($dateFrom, $dateTo, $phoneNumbers, $excludeNumbers): array
    {
        $parameters = [
            'columns' => 'linkedid',
        ];
        $dateRangeSelector = "$dateFrom - $dateTo";
        $start = null;
        $end = null;
        if (preg_match_all("/\d{2}\.\d{2}\.\d{4} \d{2}:\d{2}/", $dateRangeSelector, $matches)) {
            if (count($matches[0]) === 2) {
                $parameters['conditions'] .= 'start BETWEEN :dateFromPhrase1: AND :dateFromPhrase2:';
                $date = DateTime::createFromFormat('d.m.Y H:i', $matches[0][0]);
                $start = $date->format('Y-m-d H:i');
                $parameters['bind']['dateFromPhrase1'] = $start;
                $date = DateTime::createFromFormat('d.m.Y H:i', $matches[0][1]);
                $end = $date->modify('+1 day')->format('Y-m-d H:i');
                $parameters['bind']['dateFromPhrase2'] = $end;
            }
        }
        if(!$start && !$end){
            return [];
        }

        foreach ($phoneNumbers as $index => $value) {
            $phoneNumbers[$index] = ConnectorDB::getPhoneIndex($value);
        }
        foreach ($excludeNumbers as $index => $value) {
            $excludeNumbers[$index] = ConnectorDB::getPhoneIndex($value);
        }

        if (!empty($phoneNumbers)) {
            if ($parameters['conditions'] !== '') {
                $parameters['conditions'] .= ' AND ';
            }
            $parameters['conditions'] .= '(srcIndex IN ({globalNumbers:array}) OR dstIndex IN ({globalNumbers:array}))';
            $parameters['bind']['globalNumbers'] = array_unique($phoneNumbers);
        }

        if (!empty($excludeNumbers)) {
            if ($parameters['conditions'] !== '') {
                $parameters['conditions'] .= ' AND ';
            }
            $parameters['conditions'] .= '(srcIndex NOT IN ({excludeNumbers:array}) OR dstIndex NOT IN ({excludeNumbers:array}))';
            $parameters['bind']['excludeNumbers'] = array_unique($excludeNumbers);
        }

        $parameters['order'] = ['linkedid desc', 'start asc', 'id asc'];
        return $parameters;
    }

    /**
     * Prepares query parameters for filtering CDR records.
     *
     * @param string $searchPhrase The search phrase entered by the user.
     * @param array  $parameters The CDR query parameters.
     * @return array
     */
    private function prepareConditionsForSearchPhrasesQueue(string &$searchPhrase, array &$parameters): array
    {
        $searchPhrase = json_decode($searchPhrase, true);
        $minBilSec    = intval($searchPhrase['minBilSec']??0);
        $dateRangeSelector = $searchPhrase['dateRangeSelector'] ?? '';

        $parameters['conditions'] = '';
        $start = '';
        $end = '';

        // Search date ranges
        if (preg_match_all("/\d{2}\/\d{2}\/\d{4}/", $dateRangeSelector, $matches)) {
            if (count($matches[0]) === 1) {
                $date = DateTime::createFromFormat('d/m/Y', $matches[0][0]);
                $start = $date->format('Y-m-d');
                $end = $date->modify('+1 day')->format('Y-m-d');
                $parameters['conditions'] .= 'date BETWEEN :dateFromPhrase1: AND :dateFromPhrase2:';
                $parameters['bind']['dateFromPhrase1'] = $start;
                $parameters['bind']['dateFromPhrase2'] = $end;
                $searchPhrase = str_replace($matches[0][0], "", $searchPhrase);
            } elseif (count($matches[0]) === 2) {
                $parameters['conditions'] .= 'date BETWEEN :dateFromPhrase1: AND :dateFromPhrase2:';
                $date = DateTime::createFromFormat('d/m/Y', $matches[0][0]);
                $start = $date->format('Y-m-d');
                $parameters['bind']['dateFromPhrase1'] = $start;

                $date = DateTime::createFromFormat('d/m/Y', $matches[0][1]);
                $end = $date->modify('+1 day')->setTime(0, 0, 0)->modify('-1 second')->format('Y-m-d H:i:s');
                $parameters['bind']['dateFromPhrase2'] = $end;
                $searchPhrase = str_replace(
                    [$matches[0][0], $matches[0][1]],
                    '',
                    $searchPhrase
                );
            }
        }


//        if($minBilSec>0){
//            if ($parameters['conditions'] !== '') {
//                $parameters['conditions'] .= ' AND ';
//            }
//            $minBilSecComp= $searchPhrase['minBilSecComp']??'>';
//            if(!in_array($minBilSecComp, ['>', '>=', '<', '<='], true)){
//                $minBilSecComp = '>';
//            }
//            $parameters['conditions'] .= "billsec $minBilSecComp $minBilSec ";
//        }

        $additionalFilter = $searchPhrase['additionalFilter'] ?? '';
        // Search phone numbers
        $searchPhrase = str_replace(['(', ')', '-', '+'], '', $searchPhrase);
        $groupNumber = [];
        if (class_exists('\Modules\ModuleUsersGroups\Models\UsersGroups') && preg_match_all(
                '/(?:\s|^)group_(\d+)\b/',
                $additionalFilter,
                $matches
            )) {
            $filter = [
                'group_id IN ({group_id:array})',
                'bind' => [
                    'group_id' => array_unique($matches[1])
                ],
                'columns' => 'user_id'
            ];
            $uIds = array_column(GroupMembers::find($filter)->toArray(), 'user_id');
            if (!empty($uIds)) {
                $filter = [
                    'type=:type: AND userid IN ({userid:array})',
                    'bind' => [
                        'type' => Extensions::TYPE_SIP,
                        'userid' => $uIds,
                    ],
                    'columns' => 'number,userid'

                ];
                $groupNumber = array_column(Extensions::find($filter)->toArray(), 'number');
            }
        }

        $additionalNumbers = [];
        if (preg_match_all('/(?<=\s|^)\d+(?=\s|$)/', $additionalFilter, $matches)) {
            $additionalNumbers = $matches[0];
        }
        $additionalNumbers = array_merge($additionalNumbers, $groupNumber);
        foreach ($additionalNumbers as $index => $value) {
            $additionalNumbers[$index] = ConnectorDB::getPhoneIndex($value);
        }

        $globalNumbers = [];
        $globalSearch = $searchPhrase['globalSearch'] ?? '';
        if (preg_match_all('/(?<=\s|^)\d+(?=\s|$)/', $globalSearch, $matches)) {
            $globalNumbers = $matches[0];
        }
        foreach ($globalNumbers as $index => $value) {
            $globalNumbers[$index] = ConnectorDB::getPhoneIndex($value);
        }

        if( preg_match_all('/queue_([^\s]+)/', $additionalFilter, $matches)){
            $queueIds = $matches[1]??[];
            foreach ($queueIds as $index => $value) {
                if($value === '-'){
                    $queueIds[$index] = '';
                }
            }
            $parameters['conditions'] .= ' AND queueId IN ({queueIds:array})';
            $parameters['bind']['queueIds'] = $queueIds;
        }

        return [$start, $end, $globalNumbers, $additionalNumbers];
    }

    /**
     * Prepares query parameters for filtering CDR records.
     *
     * @param string $searchPhrase The search phrase entered by the user.
     * @param array  $parameters The CDR query parameters.
     * @return array
     */
    private function prepareConditionsForSearchPhrases(string &$searchPhrase, array &$parameters, array $columns = []): array
    {
        $ids = [];
        $searchPhrase = json_decode($searchPhrase, true);
        $minBilSec    = intval($searchPhrase['minBilSec']??0);
        $dateRangeSelector = $searchPhrase['dateRangeSelector'] ?? '';
        $typeCall = $searchPhrase['typeCall'] ?? '';

        $parameters['conditions'] = '';
        $start = '';
        $end = '';

        // Search date ranges
        if (preg_match_all("/\d{2}\/\d{2}\/\d{4}/", $dateRangeSelector, $matches)) {
            if (count($matches[0]) === 1) {
                $date = DateTime::createFromFormat('d/m/Y', $matches[0][0]);
                $start = $date->format('Y-m-d');
                $end = $date->modify('+1 day')->setTime(0, 0, 0)->modify('-1 second')->format('Y-m-d H:i:s');
                $parameters['conditions'] .= 'start BETWEEN :dateFromPhrase1: AND :dateFromPhrase2:';
                $parameters['bind']['dateFromPhrase1'] = $start;
                $parameters['bind']['dateFromPhrase2'] = $end;
                $searchPhrase = str_replace($matches[0][0], "", $searchPhrase);
            } elseif (count($matches[0]) === 2) {
                $parameters['conditions'] .= 'start BETWEEN :dateFromPhrase1: AND :dateFromPhrase2:';
                $date = DateTime::createFromFormat('d/m/Y', $matches[0][0]);
                $start = $date->format('Y-m-d');
                $parameters['bind']['dateFromPhrase1'] = $start;
                $date = DateTime::createFromFormat('d/m/Y', $matches[0][1]);
                $end = $date->modify('+1 day')->setTime(0, 0, 0)->modify('-1 second')->format('Y-m-d H:i:s');

                $parameters['bind']['dateFromPhrase2'] = $end;
                $searchPhrase = str_replace(
                    [$matches[0][0], $matches[0][1]],
                    '',
                    $searchPhrase
                );
            }
        }


        if($minBilSec>0){
            if ($parameters['conditions'] !== '') {
                $parameters['conditions'] .= ' AND ';
            }
            $minBilSecComp= $searchPhrase['minBilSecComp']??'>';
            if(!in_array($minBilSecComp, ['>', '>=', '<', '<=', '='], true)){
                $minBilSecComp = '>';
            }
            $parameters['conditions'] .= "billsec $minBilSecComp $minBilSec ";
        }

        if (stripos($typeCall, 'incoming') === 0) {
            if ($parameters['conditions'] !== '') {
                $parameters['conditions'] .= ' AND ';
            }
            $parameters['conditions'] .= "typeCall=:typeCall:";
            $parameters['bind']['typeCall'] = CallHistory::CALL_TYPE_INCOMING;
        } elseif (stripos($typeCall, 'missed') === 0) {
            if ($parameters['conditions'] !== '') {
                $parameters['conditions'] .= ' AND ';
            }
            $parameters['conditions'] .= "typeCall=:typeCall:";
            $parameters['bind']['typeCall'] = CallHistory::CALL_TYPE_MISSED;
        } elseif (stripos($typeCall, 'outgoing') === 0) {
            if ($parameters['conditions'] !== '') {
                $parameters['conditions'] .= ' AND ';
            }
            $parameters['conditions'] .= "typeCall=:typeCall:";
            $parameters['bind']['typeCall'] = CallHistory::CALL_TYPE_OUTGOING;
        }

        $additionalFilter = $searchPhrase['additionalFilter'] ?? '';
        // Search phone numbers
        $searchPhrase = str_replace(['(', ')', '-', '+'], '', $searchPhrase);
        $groupNumber = [];
        if (class_exists('\Modules\ModuleUsersGroups\Models\UsersGroups')
            && preg_match_all('/(?:\s|^)group_(\d+)\b/', $additionalFilter, $matches )) {
            $filter = [
                'group_id IN ({group_id:array})',
                'bind' => [
                    'group_id' => array_unique($matches[1])
                ],
                'columns' => 'user_id'
            ];
            $uIds = array_column(GroupMembers::find($filter)->toArray(), 'user_id');
            if (!empty($uIds)) {
                $filter = [
                    'type=:type: AND userid IN ({userid:array})',
                    'bind' => [
                        'type' => Extensions::TYPE_SIP,
                        'userid' => $uIds,
                    ],
                    'columns' => 'number,userid'

                ];
                $groupNumber = array_column(Extensions::find($filter)->toArray(), 'number');
            }
        }

        $matches  = [];
        if( preg_match_all('/queue_([^\s]+)/', $additionalFilter, $matches)){
            $queueIds = $matches[1]??[];
            foreach ($queueIds as $index => $value) {
                if($value === '-'){
                    $queueIds[$index] = '';
                }
            }
            $filterQueue = [
                'conditions' => 'date BETWEEN :dateFromPhrase1: AND :dateFromPhrase2: AND queueId IN ({queueIds:array})',
                'columns' => 'linkedid',
                'bind' => [
                    'queueIds' => $queueIds,
                    'dateFromPhrase1' => $parameters['bind']['dateFromPhrase1'],
                    'dateFromPhrase2' => $parameters['bind']['dateFromPhrase2']
                ]
            ];
            $ids = array_column(ConnectorDB::invoke('getCdrQueueIDs', [$filterQueue]), 'linkedid');
        }

        $additionalNumbers = [];
        if (preg_match_all('/(?<=\s|^)\d+(?=\s|$)/', $additionalFilter, $matches)) {
            $additionalNumbers = $matches[0];
        }
        $additionalNumbers = array_merge($additionalNumbers, $groupNumber);
        foreach ($additionalNumbers as $index => $value) {
            $additionalNumbers[$index] = ConnectorDB::getPhoneIndex($value);
        }

        $globalNumbers = [];
        $globalSearch = $searchPhrase['globalSearch'] ?? '';
        if (preg_match_all('/(?<=\s|^)\d+(?=\s|$)/', $globalSearch, $matches)) {
            $globalNumbers = $matches[0];
        }
        foreach ($globalNumbers as $index => $value) {
            $globalNumbers[$index] = ConnectorDB::getPhoneIndex($value);
        }

        if (!empty($globalNumbers)) {
            if ($parameters['conditions'] !== '') {
                $parameters['conditions'] .= ' AND ';
            }
            $parameters['conditions'] .= '(srcIndex IN ({globalNumbers:array}) OR dstIndex IN ({globalNumbers:array}))';
            $parameters['bind']['globalNumbers'] = array_unique($globalNumbers);
        }

        if (!empty($additionalNumbers)) {
            if ($parameters['conditions'] !== '') {
                $parameters['conditions'] .= ' AND ';
            }
            $parameters['conditions'] .= '(srcIndex IN ({additionslNumbers:array}) OR dstIndex IN ({additionslNumbers:array}))';
            $parameters['bind']['additionslNumbers'] = array_unique($additionalNumbers);
        }
        // Only explicitly selected employees activate this option; groups and queues keep their semantics.
        $conversationEmployees = [];
        if (filter_var($searchPhrase['onlyEmployeeConversations'] ?? false, FILTER_VALIDATE_BOOLEAN)
            && preg_match_all('/(?<=\s|^)\d+(?=\s|$)/', $additionalFilter, $matches)) {
            $conversationEmployees = array_values(array_unique($matches[0]));
            $this->addEmployeeConversationConditions($parameters, $conversationEmployees);
        }
        return [$start, $end, $globalNumbers, $additionalNumbers, $ids, $conversationEmployees];
    }

    private function addEmployeeConversationConditions(array &$parameters, array $employees): void
    {
        if (empty($employees)) {
            return;
        }
        $parameters['conditions'] = '(' . $parameters['conditions'] . ') AND '
            . '(src_num IN ({conversationEmployees:array}) OR dst_num IN ({conversationEmployees:array})) AND '
            . CdrQueryBuilder::answeredLegCondition();
        $parameters['bind']['conversationEmployees'] = $employees;
    }

    /**
     * Select CDR records with filters based on the provided parameters.
     *
     * @param array $parameters The parameters for filtering CDR records.
     * @return array The selected CDR records.
     */
    private function selectCDRRecordsWithFilters(array $parameters): array
    {
        if(isset($parameters['conditions']) && strpos(ltrim($parameters['conditions']),  'AND') === 0){
            $parameters['conditions'] = "1=1 ".$parameters['conditions'];
        }
        // Same ACL scope for every query of this report (archive: captured constraints; web/REST: hook).
        $parameters = $this->aclScope()->applyTo($parameters);
        // Retrieve CDR records based on the filtered parameters
        return ConnectorDB::invoke('getCdr', [$parameters]);
    }

    public function getDateRanges(string $srcPeriod): string
    {
        $dateRanges = [
            'cal_Today' => (new DateTime())->format('d/m/Y') . ' - ' . (new DateTime())->format('d/m/Y'),
            'cal_Yesterday' => (new DateTime())->modify('-1 day')->format('d/m/Y') . ' - ' . (new DateTime())->modify(
                    '-1 day'
                )->format('d/m/Y'),
            'cal_LastWeek' => (new DateTime())->modify('-6 days')->format('d/m/Y') . ' - ' . (new DateTime())->format(
                    'd/m/Y'
                ),
            'cal_Last30Days' => (new DateTime())->modify('-29 days')->format('d/m/Y') . ' - ' . (new DateTime(
                ))->format('d/m/Y'),
            'cal_ThisMonth' => (new DateTime())->modify('first day of this month')->format(
                    'd/m/Y'
                ) . ' - ' . (new DateTime())->modify('last day of this month')->format('d/m/Y'),
            'cal_LastMonth' => (new DateTime())->modify('first day of last month')->format(
                    'd/m/Y'
                ) . ' - ' . (new DateTime())->modify('last day of last month')->format('d/m/Y'),
        ];
        return $dateRanges[$srcPeriod] ?? $srcPeriod;
    }
}

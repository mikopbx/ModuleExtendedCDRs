<div id="menu-reports"  style="display: none;" class="ui fluid popup bottom left transition hidden">
  <input id="currentReportNameID" type="hidden" name="filters" value="{{currentReportNameID}}">
  <input id="currentVariantId" type="hidden" name="filters" value="{{currentVariantId}}">
  <input id="pDateRangeSelector" type="hidden" name="filters" value="{{pDateRangeSelector}}">
  <input id="pAdditionalFilterString" type="hidden" name="filters" value="{{pAdditionalFilterString}}">

  <div class="ui four column relaxed equal height divided grid">
       {% for variantId,variantsData in mainReports %}
        <div class="six wide column">
            <h4 id="{{ variantId }}" class="ui header" data-variant-id="{{ variantsData['variantId'] }}" data-search-text="{{ variantsData['searchText'] }}" data-is-main="{{ variantsData['isMain'] }}" data-min-bill-sec="{{ variantsData['minBillSec'] }}" style="cursor: pointer;">
                {% if variantsData['isMain'] == '1' %}
                    <i class="small star yellow icon"></i>
                {% else %}
                    <i class="small star yellow outline icon"></i>
                {% endif %}
                <i class="small copy green outline icon"></i>
                <div class="content">
                  {{ variantsData['variantName'] }}
                </div>
            </h4>
          <div class="ui link list">
               {% for variantsAdditionalData in variants[variantId] %}
                    <a class="item" data-variant-id="{{ variantsAdditionalData['variantId'] }}" data-search-text="{{ variantsAdditionalData['searchText'] }}"
                        data-report-id="{{variantId}}" data-is-main="{{ variantsAdditionalData['isMain'] }}"
                        data-sending-scheduled-report="{{ variantsAdditionalData['sendingScheduledReport'] }}" data-min-bill-sec="{{ variantsAdditionalData['minBillSec'] }}"
                        data-date-month="{{ variantsAdditionalData['dateMonth'] }}" data-day="{{ variantsAdditionalData['day'] }}" data-time="{{ variantsAdditionalData['time'] }}"
                        data-email="{{ variantsAdditionalData['email'] }}"
                        >
                        {% if variantsAdditionalData['isMain'] == '1' %}
                            <i class="small star yellow icon" style="padding-top: 3px"></i>
                        {% else %}
                            <i class="small star outline yellow icon" style="padding-top: 3px"></i>
                        {% endif %}
                        <i class="small edit outline icon" style="padding-top: 3px"></i>
                        <i class="small trash alternate outline outline red icon" style="padding-top: 3px"></i>
                        <div class="content">
                        	<div class="title">{{ variantsAdditionalData['variantName'] }}</div>
                        </div>
                    </a>
               {% endfor %}
          </div>
          <form data-report-id="{{variantId}}" class="ui mini form" style="display: none;">
            <input type="hidden" name="reportNameID" value="{{variantId}}">
            <input type="hidden" name="variantId" value="{{ variantsAdditionalData['variantId'] }}">

            <div class="field">
              <label>{{t._('repModuleExtendedCDRs_Form_titleReport')}}</label>
              <input type="text" name="title" placeholder="{{ t._('repModuleExtendedCDRs_Form_titleReport') }}...">
            </div>
            {% if variantId != 'DailyQueueResults' %}
            <div class="field">
              <label>{{ t._('repModuleExtendedCDRs_Form_minBillSec') }}</label>
              <div class="ui right labeled input">
                <input type="text" name="minBillSec" placeholder="0">
                <div class="ui basic label">
                  {{ t._('repModuleExtendedCDRs_Form_minBillSec_s') }}
                </div>
              </div>
            </div>
            {% if accessData['fullAccess'] == '1' %}
            <div>
            {% else %}
            <div style="display: none;">
            {% endif %}
                <div class="field">
                  <div class="ui checkbox">
                    <input type="checkbox" name="sendingScheduledReport" tabindex="0" class="hidden">
                    <label>{{ t._('repModuleExtendedCDRs_Form_SendingScheduledReport') }}</label>
                  </div>
                </div>
                <div class="field">
                  <label>{{ t._('repModuleExtendedCDRs_Form_DateMonth') }}</label>
                  <input type="text" name="dateMonth" placeholder="1-31">
                </div>
                <div class="field">
                  <label>{{ t._('repModuleExtendedCDRs_Form_Day') }}</label>
                  <input type="text" name="day" placeholder="1-7">
                </div>
                <div class="field">
                  <label>{{ t._('repModuleExtendedCDRs_Form_Time') }}</label>
                  <input type="text" name="time" placeholder="09:35">
                </div>
                <div class="field">
                  <label>Email</label>
                  <input type="text" name="email" placeholder="test@test.ru test2@test.ru test3@test.ru">
                </div>
            </div>
            {% endif %}
            <br>
            <button class="ui button" data-action="save" type="button">Сохранить</button>
          </form>
        </div>
       {% endfor %}
  </div>
  </div>
</div>

<form class="ui grey form" id="module-extended-cdr-form">
    <div id="sync-progress" class="ui progress">
      <div class="bar"></div>
      <div class="label"></div>
    </div>

    <br>
    <div class="ui three column grid">
        <div class="ui row" id="reportPrimaryFilters" style="padding-bottom:3px">
             <div id="reportDateColumn" class="ui four wide column">
                 <div class="ui fluid input">
                      <input style="height: 40px;" type="text" data-def-value="{{dateRangeSelector}}" id="date-range-selector" class="form-control">
                 </div>
             </div>
             <div id="dailyQueueFilterContainer" class="ui column" style="display: none;">
               <div id="dailyQueueFilter" class="ui multiple selection dropdown">
                 <input type="hidden" name="dailyQueueFilter">
                 <i class="dropdown icon"></i>
                 <span class="default text">{{ t._('repModuleExtendedCDRs_DailyQueueResults_AllQueues') }}</span>
                 <div class="menu">
                   <div class="ui icon search input">
                     <i class="search icon"></i>
                     <input type="text" placeholder="{{ t._('repModuleExtendedCDRs_PlaceholderFilter') }}">
                   </div>
                   <div class="scrolling menu">
                     <div class="item" data-value="queue_-">{{ t._('repModuleExtendedCDRs_DailyQueueResults_EmptyQueue') }}</div>
                     {% for queue in queues %}
                       {% if queue['id'] != '-' %}
                       <div class="item" data-value="queue_{{ queue['id'] }}"><i class="users icon"></i>{{ queue['name'] }}</div>
                       {% endif %}
                     {% endfor %}
                   </div>
                 </div>
               </div>
               <div id="dailyQueueShortControl">
                 <div id="dailyQueueShortToggle" class="ui toggle checkbox">
                   <input type="checkbox" id="excludeShortCalls" role="switch" aria-describedby="dailyQueueShortHelp">
                   <label for="excludeShortCalls">{{ t._('repModuleExtendedCDRs_DailyQueueResults_ExcludeShortCalls') }}</label>
                 </div>
                 <div id="dailyQueueShortHelp"><small>{{ t._('repModuleExtendedCDRs_DailyQueueResults_ExcludeShortCallsHelp') }}</small></div>
               </div>
             </div>
             <div class="ui column" style="display: inline-block; width: auto;">
                 <div id="typeCall" class="ui menu" style="margin: 0;">
                    <a class="item active" data-tab="all-calls" style="padding-top: 0; padding-bottom: 0;">Все <b></b> </a>
                    <a class="item" data-tab="incoming-calls" style="padding-top: 0; padding-bottom: 0;">
                        <i class="custom-incoming-icon"></i>
                        {{ t._('repModuleExtendedCDRs_TitleIncomingCals') }} <b></b>
                    </a>
                    <a class="item" data-tab="missed-calls" style="padding-top: 0; padding-bottom: 0;">
                        <i class="custom-missed-icon"></i>
                        {{ t._('repModuleExtendedCDRs_TitleMissedCals') }} <b></b>
                    </a>
                    <a class="item" data-tab="outgoing-calls" style="padding-top: 0; padding-bottom: 0;">
                        <i class="custom-outgoing-icon"></i>
                        {{ t._('repModuleExtendedCDRs_TitleOutgoingCals') }} <b></b>
                    </a>
                 </div>
             </div>
             <div class="ui column" id="reportActionsColumn" style="height: 40px; display: flex; justify-content: flex-end; flex: 1;">
                 <div class="ui action input">
                    <input style="height: 40px; width: 200px; min-width: 150px;" type="search" id="globalsearch" placeholder="{{ t._('repModuleExtendedCDRs_FindCallsPlaceholder') }}" aria-controls="KeysTable">
                    <button style="height: 40px;" id="createExcelButton" class="ui icon basic button"> <i class="green file excel outline icon"></i></button>
                    <button style="height: 40px;" id="createPdfButton" class="ui icon basic button"> <i class="red file pdf outline icon"></i></button>
                    <button style="height: 40px;" type="button" title="{{ t._('repModuleExtendedCDRs_ArchiveDownload') }}" aria-label="{{ t._('repModuleExtendedCDRs_ArchiveDownload') }}" id="downloadRecords" class="ui icon basic button"> <i class="download icon"></i></button>
                    <button style="height: 40px;" type="button" id="saveSearchSettings" class="ui icon basic button">
                         <i class="blue save outline icon"></i>
                    </button>
                 </div>
             </div>
         </div>
          <div class="ui row" id="reportLegacyFilters" style="padding-top: 10px; padding-left:9px; display: flex; justify-content: space-between; align-items: center;">
             <div id="legacyFilterContainer" style="display: flex; align-items: center; min-width: 0;">
             <div id='additionalFilter' class="ui multiple dropdown">
               <input type="hidden" name="filters" value="{{additionalFilterString}}">
               <i class="filter icon"></i>
               {% for filter in additionalFilter %}
               <a class="ui label transition visible" data-value="{{ filter['number'] }}" style="display: inline-block !important;">
                    <i class="user icon"></i>{{ filter['name'] }} <i class="delete icon"></i>
               </a>
               {% endfor %}
               <span class="text">{{ t._('repModuleExtendedCDRs_TitleOtherFilter') }}</span>
               <div class="menu">
                 <div class="ui icon search input">
                   <i class="search icon"></i>
                   <input type="text" placeholder="{{ t._('repModuleExtendedCDRs_PlaceholderFilter') }}" value="">
                 </div>
                 <div class="scrolling menu">
                    {% for group in groups %}
                    <div class="item" data-value="group_{{ group['id'] }}">
                    <i class="sitemap icon"></i>
                    Отдел: {{ group['name'] }}
                    </div>
                    {% endfor %}
                    <h4 class="ui horizontal divider header"></h4>

                    {% for queue in queues %}
                    <div class="item" data-value="queue_{{ queue['id'] }}">
                    <i class="users icon"></i>
                    Очередь: {{ queue['name'] }}
                    </div>
                    {% endfor %}
                    <h4 class="ui horizontal divider header"></h4>

                    {% for user in users %}
                    <div class="item" data-value="{{ user['number'] }}">
                    <i class="user icon"></i>
                    {{ user['callerid'] }} ({{ user['number'] }})
                    </div>
                    {% endfor %}
                 </div>

               </div>

             </div>
             </div>
             <div id="minBillSecContainer" style="margin-right: 18px; display: flex; align-items: center; white-space: nowrap;">
               <label style="margin-right: 10px; line-height: 32px; font-weight: 600;">{{ t._('repModuleExtendedCDRs_Form_minBillSec') }}:</label>
               <div id="currentMinBillSecComp" class="ui basic compact button dropdown" data-value=">" style="height: 32px; min-width: 40px; padding: 8px 10px; line-height: 16px;">
                  &gt;
                  <div class="menu">
                    <div class="item" data-value=">">&gt;</div>
                    <div class="item" data-value=">=">&gt;=</div>
                    <div class="item" data-value="<">&lt;</div>
                    <div class="item" data-value="<=">&lt;=</div>
                    <div class="item" data-value="=">=</div>
                  </div>
                </div>
                <div class="ui mini right labeled input" style="margin-left: 5px; width: 110px;">
                  <input type="number" id="currentMinBillSec" placeholder="0" min="0" max="1000" maxlength="6" style="text-align: right; height: 32px; padding: 5px 8px; width: 60px;">
                  <div class="ui basic label" style="height: 32px; line-height: 20px; padding: 5px 10px; font-size: 12px;">
                    {{ t._('repModuleExtendedCDRs_Form_minBillSec_s') }}
                  </div>
                </div>
               <div id="employeeConversationControl" style="display: flex; align-items: center; gap: 6px; margin-left: 10px; flex-shrink: 0;">
                 <label for="onlyEmployeeConversations" style="margin: 0; font-weight: 600; cursor: pointer;">{{ t._('repModuleExtendedCDRs_OnlyConversationsLabel') }}</label>
                 <input type="checkbox" id="onlyEmployeeConversations"
                        data-warning="{{ t._('repModuleExtendedCDRs_SelectConversationEmployee') }}"
                        aria-label="{{ t._('repModuleExtendedCDRs_OnlyEmployeeConversations') }}"
                        aria-describedby="employeeConversationHelp" style="margin: 0; cursor: pointer;">
                 <i id="employeeConversationHelp" class="info circle icon" tabindex="0"
                    aria-label="{{ t._('repModuleExtendedCDRs_OnlyEmployeeConversationsHelp') }}"
                    data-content="{{ t._('repModuleExtendedCDRs_OnlyEmployeeConversationsHelp') }}"
                    style="margin: 0; cursor: help;"></i>
               </div>
             </div>
         </div>
     </div>

     <div id="OutgoingEmployeeCalls-table-div">
         {% if aclDenied is defined and aclDenied %}
         <div class="ui warning message"><i class="lock icon"></i>{{ t._('repModuleExtendedCDRs_AclDenied') }}</div>
         {% endif %}
         <table id="OutgoingEmployeeCalls-table" data-report-name="OutgoingEmployeeCalls" class="ui small very compact single line unstackable celled striped table ">
             <thead>
             <tr>
                 <th class="three">{{ t._('repModuleExtendedCDRs_outgoingEmployeeCalls_callerId') }}</th>
                 <th class="three wide">{{ t._('repModuleExtendedCDRs_outgoingEmployeeCalls_number') }}</th>
                 <th class="one wide">{{ t._('repModuleExtendedCDRs_outgoingEmployeeCalls_billHourCalls') }}</th>
                 <th class="one wide">{{ t._('repModuleExtendedCDRs_outgoingEmployeeCalls_billMinCalls') }}</th>
                 <th class="one wide">{{ t._('repModuleExtendedCDRs_outgoingEmployeeCalls_billSecCalls') }}</th>
                 <th class="one wide">{{ t._('repModuleExtendedCDRs_outgoingEmployeeCalls_countCalls') }}</th>
             </tr>
             </thead>
             <tbody>
             <tr>
                 <td colspan="5" class="dataTables_empty">{{ t._('dt_TableIsEmpty') }}</td>
             </tr>
             </tbody>
         </table>
     </div>

     <style>
       .daily-queue-active #reportPrimaryFilters { align-items: center; row-gap: 8px; }
       .daily-queue-active #reportDateColumn { width: 240px !important; max-width: 100%; }
       .daily-queue-active #reportActionsColumn { min-width: max-content; }
       .daily-queue-active #reportLegacyFilters { display: none !important; }
       #dailyQueueFilterContainer {
         width: auto; max-width: 100%; flex-wrap: wrap; align-items: center; gap: 8px 16px;
       }
       #dailyQueueFilter { min-height: 40px; max-width: 100%; }
       /* Semantic UI scrolls both menus of a selection dropdown: keep only the inner list scrollable. */
       #dailyQueueFilter > .menu { max-height: none; overflow: visible; }
       #dailyQueueFilter > .label { max-width: 100%; overflow-wrap: anywhere; }
       #dailyQueueShortControl { max-width: 100%; }
       #dailyQueueShortToggle input:focus + label::before { outline: 2px solid currentColor; }
       #dailyQueueShortHelp { line-height: 1.3; }
       @media (max-width: 767px) {
         .daily-queue-active #dailyQueueFilterContainer { width: 100%; }
       }
       .daily-queue-drill {
         border: 0; background: transparent; padding: 2px 4px; font: inherit; color: #1e70bf; cursor: pointer; text-decoration: underline;
       }
       .daily-queue-drill:hover { color: #154f87; }
       #dailyQueueCallsScroll { overflow-x: auto; }
       #dailyQueueCallsExport { float: right; }
       #dailyQueueCallsTable tr.detailed { cursor: pointer; }
       #dailyQueueSummary th { position: relative; }
       .daily-queue-metric-help { display: inline-block; }
       .daily-queue-metric-help button {
         border: 0; background: transparent; color: inherit; cursor: help; padding: 4px;
       }
       .daily-queue-metric-help button .icon { margin: 0; }
       #dailyQueueSummary .daily-queue-metric-help .popup {
         position: absolute; top: 100%; left: 0; right: auto;
         width: min(16rem, 70vw); margin: 0; white-space: normal;
         font-weight: normal; display: block; visibility: hidden;
       }
       .daily-queue-calc { display: block; margin-top: 6px; font-weight: bold; }
       /* The Semantic UI arrow has no position class here and lands on the text. */
       #dailyQueueSummary .daily-queue-metric-help .popup::before { display: none; }
       #dailyQueueSummary .daily-queue-metric-help:not(.dismissed):hover .popup,
       #dailyQueueSummary .daily-queue-metric-help:not(.dismissed):focus-within .popup { visibility: visible; }
       #dailyQueueHourlyChart {
         --dq-surface: #fff;
         --dq-ink: #191919;
         --dq-muted: #666;
         --dq-received: #257de0;
         --dq-accepted: #cf591c;
         --dq-transferred: #008b72;
         --dq-lost: #a46c00;
         --dq-rule: #e7e7e7;
         margin: 0;
         padding: 12px;
         background: var(--dq-surface);
         color: var(--dq-ink);
       }
       @media (prefers-color-scheme: dark) {
         #dailyQueueHourlyChart {
           --dq-surface: #191919;
           --dq-ink: #efefef;
           --dq-muted: #9c9c9c;
           --dq-received: #338ced;
           --dq-accepted: #e76624;
           --dq-transferred: #00a888;
           --dq-lost: #d28e05;
           --dq-rule: #474747;
         }
       }
       .daily-queue-legend { display: flex; flex-wrap: wrap; gap: 4px 12px; margin: 6px 0 16px; padding: 0; list-style: none; }
       .daily-queue-legend li { display: flex; align-items: center; gap: 5px; flex: 0 0 134px; font-size: .9em; white-space: nowrap; }
       .daily-queue-legend svg { width: 25px; height: 12px; }
       .daily-queue-values { min-height: 1.5em; font-variant-numeric: tabular-nums; }
       .daily-queue-plot { display: grid; grid-template-columns: max-content minmax(0, 1fr); gap: 10px; }
       .daily-queue-scale { display: flex; height: 180px; flex-direction: column; justify-content: space-between; }
       .daily-queue-scale > span { height: 0; line-height: 0; text-align: right; }
       .daily-queue-buckets {
         position: relative; display: flex; height: 180px;
         background: linear-gradient(var(--dq-rule), var(--dq-rule)) top / 100% 1px no-repeat,
                     linear-gradient(var(--dq-rule), var(--dq-rule)) bottom / 100% 1px no-repeat;
       }
       .daily-queue-bucket {
         position: relative; flex: 1 1 0; min-width: 0;
         appearance: none; padding: 0; border: 0; background: transparent; cursor: default; color: inherit;
       }
       .daily-queue-bucket.active::after {
         position: absolute; z-index: 1; content: ''; inset: 0 50% 0 auto;
         border-left: 1px solid currentColor; pointer-events: none;
       }
       .daily-queue-bucket:focus { outline: 2px solid currentColor; outline-offset: -2px; }
       .daily-queue-bar {
         position: absolute; bottom: 0; left: 1px; right: 1px; pointer-events: none;
         border-radius: 4px 4px 0 0; background: var(--dq-received);
       }
       .daily-queue-lines { position: absolute; inset: 0; width: 100%; height: 100%; overflow: visible; pointer-events: none; }
       .daily-queue-key-received { fill: var(--dq-received); }
       .daily-queue-line { fill: none; vector-effect: non-scaling-stroke; stroke-linecap: round; }
       .daily-queue-line-accepted { stroke: var(--dq-accepted); stroke-width: 2; }
       /* Wider dashed marks behind the solid line keep coincident values visible without moving them. */
       .daily-queue-line-transferred { stroke: var(--dq-transferred); stroke-width: 4; stroke-dasharray: 6 9; }
       .daily-queue-line-lost { stroke: var(--dq-lost); stroke-width: 6; stroke-dasharray: 1 14; stroke-dashoffset: -9; }
       @media (forced-colors: active) {
         #dailyQueueHourlyChart { --dq-received: CanvasText; --dq-accepted: CanvasText; --dq-transferred: CanvasText; --dq-lost: CanvasText; }
         .daily-queue-lines, .daily-queue-legend svg, .daily-queue-bar { forced-color-adjust: none; }
       }
       .daily-queue-axis { position: relative; height: 1.4em; margin-top: 6px; }
       .daily-queue-axis span { position: absolute; }
       .daily-queue-axis span { transform: translateX(-50%); white-space: nowrap; }
       .daily-queue-mode {
         border: 0; background: transparent; padding: 0 0 2px; margin-right: 16px; font: inherit; color: #1e70bf; cursor: pointer;
       }
       .daily-queue-mode[aria-pressed="true"] { color: inherit; cursor: default; border-bottom: 2px solid #257de0; }
       .daily-queue-single-mode .daily-queue-mode { border-bottom-color: transparent; }
       .daily-queue-axis, .daily-queue-scale, #dailyQueueTimeZone { font-size: .9em; color: var(--dq-muted); }
       .daily-queue-table-scroll { overflow-x: auto; }
       .daily-queue-table-scroll table { white-space: nowrap; }
       /* The first column stays in place while the hours scroll under it. */
       .daily-queue-table-scroll table th:first-child {
         position: sticky; left: 0; z-index: 1; background-color: #fff; box-shadow: inset -1px 0 0 rgba(34, 36, 38, .15);
       }
       .daily-queue-table-scroll table thead th:first-child { background-color: #f9fafb; }
       #DailyQueueResults-table-div details > summary { cursor: pointer; }
     </style>
     <section id="DailyQueueResults-table-div" style="display: none; margin-top: 1rem;" aria-label="{{ t._('repModuleExtendedCDRs_DailyQueueResults') }}"
              data-week-label="{{ t._('repModuleExtendedCDRs_cdr_cal_PreviousCalendarWeek') }}">
       <div id="dailyQueueStatus" class="ui message" role="status" aria-live="polite">
         <span data-state="empty">{{ t._('repModuleExtendedCDRs_DailyQueueResults_Empty') }}</span>
         <span data-state="loading" style="display: none;">{{ t._('repModuleExtendedCDRs_DailyQueueResults_Loading') }}</span>
         <span data-state="no-data" style="display: none;">{{ t._('repModuleExtendedCDRs_DailyQueueResults_NoData') }}</span>
         <span data-state="error" style="display: none;">{{ t._('repModuleExtendedCDRs_DailyQueueResults_Error') }}</span>
       </div>
       <div id="dailyQueueExportError" class="ui negative message" role="alert" style="display: none;"></div>
       <div id="dailyQueueResultsContent" class="ui stackable grid" style="display: none;">
         <div class="six wide column">
           <h3 class="ui header" id="dailyQueueSummaryHeading">{{ t._('repModuleExtendedCDRs_DailyQueueResults_Summary') }}</h3>
           {% set queueMetrics = ['received': 'Received', 'uniqueCalls': 'UniqueCalls', 'completed': 'Completed', 'transferred': 'Transferred', 'lost': 'Lost', 'accepted': 'Accepted', 'avgWait': 'AvgWait', 'avgAbandonWait': 'AvgAbandonWait', 'avgTalk': 'AvgTalk'] %}
           {% set queueCalculated = ['uniqueCalls', 'avgWait', 'avgAbandonWait', 'avgTalk'] %}
           <table class="ui very compact unstackable table" aria-labelledby="dailyQueueSummaryHeading">
             <tbody id="dailyQueueSummary">
               {% for metric, label in queueMetrics %}
               <tr>
                 <th scope="row">
                   {{ t._('repModuleExtendedCDRs_DailyQueueResults_' ~ label) }}
                   <span class="daily-queue-metric-help">
                     <button type="button" aria-label="{{ t._('repModuleExtendedCDRs_DailyQueueResults_Formula') }}: {{ t._('repModuleExtendedCDRs_DailyQueueResults_' ~ label) }}" aria-describedby="dailyQueueFormula-{{ metric }}"><i class="info circle icon" aria-hidden="true"></i></button>
                     <span class="ui popup" id="dailyQueueFormula-{{ metric }}" role="tooltip">{{ t._('repModuleExtendedCDRs_DailyQueueResults_' ~ label ~ 'Formula') }}{% if metric in queueCalculated %}<span class="daily-queue-calc">{{ t._('repModuleExtendedCDRs_DailyQueueResults_' ~ label ~ 'Calc') }}</span>{% endif %}</span>
                   </span>
                 </th>
                 <td class="right aligned" data-metric="{{ metric }}"></td>
               </tr>
               {% endfor %}
             </tbody>
           </table>
         </div>
         <div class="ten wide column">
           <h3 class="ui header" id="dailyQueueChartHeading">
             <button type="button" class="daily-queue-mode" data-chart-mode="hours" aria-pressed="true">{{ t._('repModuleExtendedCDRs_DailyQueueResults_Hourly') }}</button>
             <button type="button" class="daily-queue-mode" data-chart-mode="weekdays" aria-pressed="false">{{ t._('repModuleExtendedCDRs_DailyQueueResults_Weekday') }}</button>
           </h3>
           {% set queueSeries = ['received': 'Received', 'accepted': 'Accepted', 'transferred': 'Transferred', 'lost': 'Lost'] %}
           <figure id="dailyQueueHourlyChart" aria-describedby="dailyQueueTimeZone">
             <figcaption id="dailyQueueTimeZone"></figcaption>
             <div class="daily-queue-values" id="dailyQueueHourValue" aria-hidden="true"></div>
             <ul class="daily-queue-legend">
               {% for metric, label in queueSeries %}
               <li>
                 <svg viewBox="0 0 25 12" aria-hidden="true" focusable="false">
                   {% if metric == 'received' %}
                   <rect x="7" y="1" width="11" height="10" rx="2" class="daily-queue-key-received"></rect>
                   {% else %}
                   <path d="M3 6H22" class="daily-queue-line daily-queue-line-{{ metric }}"></path>
                   {% endif %}
                 </svg>
                 <span>{{ t._('repModuleExtendedCDRs_DailyQueueResults_' ~ label) }}</span><strong aria-hidden="true" data-hour-value="{{ metric }}"></strong>
               </li>
               {% endfor %}
             </ul>
             <div class="daily-queue-plot">
               <div class="daily-queue-scale" aria-hidden="true"><span id="dailyQueueHourMax"></span><span>0</span></div>
               <div>
                 <div class="daily-queue-buckets">
                   <div id="dailyQueueHourBuckets" style="display: flex; flex: 1; min-width: 0;"></div>
                   <svg class="daily-queue-lines" viewBox="0 0 24 100" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                     <path class="daily-queue-line daily-queue-line-lost" data-series="lost"></path>
                     <path class="daily-queue-line daily-queue-line-transferred" data-series="transferred"></path>
                     <path class="daily-queue-line daily-queue-line-accepted" data-series="accepted"></path>
                   </svg>
                 </div>
                 <div class="daily-queue-axis" id="dailyQueueAxis" aria-hidden="true"></div>
               </div>
             </div>
           </figure>
           <details>
             <summary id="dailyQueueHourTableLabel">{{ t._('repModuleExtendedCDRs_DailyQueueResults_HourlyTable') }}</summary>
             <div class="daily-queue-table-scroll" tabindex="0" role="region" aria-labelledby="dailyQueueHourTableLabel">
               <table class="ui very compact unstackable table" aria-labelledby="dailyQueueHourTableLabel">
                 <thead><tr id="dailyQueueHourTableHead"><th scope="col" id="dailyQueueHourTableColumn">{{ t._('repModuleExtendedCDRs_DailyQueueResults_Hour') }}</th></tr></thead>
                 <tbody id="dailyQueueHourTable">
                   {% for metric, label in queueSeries %}
                   <tr data-series="{{ metric }}"><th scope="row">{{ t._('repModuleExtendedCDRs_DailyQueueResults_' ~ label) }}</th></tr>
                   {% endfor %}
                 </tbody>
               </table>
             </div>
           </details>
         </div>
       </div>
     </section>

     <div id="CdrQueue-table-div">
         <table id="CdrQueue-table" data-report-name="CdrQueue" class="ui small very compact single line unstackable celled striped table ">
             <thead>
             <tr>
                 <th class="one wide">{{ t._('repModuleExtendedCDRs_CdrQueue_Date') }}</th>
                 <th class="three wide center aligned">{{ t._('repModuleExtendedCDRs_CdrQueue_Queue') }}</th>
                 <th class="one wide center aligned">{{ t._('repModuleExtendedCDRs_CdrQueue_TotalCalls') }}</th>
                 <th class="one wide center aligned">{{ t._('repModuleExtendedCDRs_CdrQueue_Answered') }}</th>
                 <th class="one wide center aligned">{{ t._('repModuleExtendedCDRs_CdrQueue_Missed') }}</th>
                 <th class="one wide center aligned">{{ t._('repModuleExtendedCDRs_CdrQueue_AnsweredQueue') }}</th>
                 <th class="one wide center aligned">{{ t._('repModuleExtendedCDRs_CdrQueue_AvgWaitTime') }}</th>
                 <th class="one wide center aligned">{{ t._('repModuleExtendedCDRs_CdrQueue_AvgMissed') }}</th>
                 <th class="one wide center aligned">{{ t._('repModuleExtendedCDRs_CdrQueue_AvgWaitTimeQueue') }}</th>
             </tr>
             </thead>
             <tbody>
             <tr>
                 <td colspan="9" class="dataTables_empty">{{ t._('dt_TableIsEmpty') }}</td>
             </tr>
             </tbody>
         </table>
     </div>

     <br>
     <div id="CallDetails-table-div">
         {% if aclDenied is defined and aclDenied %}
         <div class="ui warning message"><i class="lock icon"></i>{{ t._('repModuleExtendedCDRs_AclDenied') }}</div>
         {% endif %}

         <table id="CallDetails-table" data-report-name="CallDetails" class="ui small very compact single line unstackable table ">
             <thead>
             <tr>
                 <th class="one wide"></th>
                 <th class="two wide right aligned">{{ t._('cdr_ColumnDate') }}</th>
                 <th class="right aligned">{{ t._('cdr_ColumnFrom') }}</th>
                 <th class="">{{ t._('cdr_ColumnTo') }}</th>
                 <th class="one wide">{{ t._('repModuleExtendedCDRs_cdr_ColumnLine') }}</th>
                 <th class="one wide">{{ t._('repModuleExtendedCDRs_cdr_ColumnWaitTime') }}</th>
                 <th class="three wide right aligned">{{ t._('cdr_ColumnDuration') }}</th>
                 <th class="one wide right aligned">{{ t._('repModuleExtendedCDRs_cdr_ColumnCallState') }}</th>
             </tr>
             </thead>
             <tbody>
             <tr>
                 <td colspan="5" class="dataTables_empty">{{ t._('dt_TableIsEmpty') }}</td>
             </tr>
             </tbody>
         </table>
     </div>

</form>
 <div class="ui bottom aattached active tab" data-tab="all-calls"></div>
 <div class="ui bottom aattached active tab" data-tab="incoming-calls"></div>
 <div class="ui bottom aattached active tab" data-tab="missed-calls"></div>
 <div class="ui bottom aattached active tab" data-tab="outgoing-calls"></div>
<div id="dailyQueueCallsModal" class="ui large modal" role="dialog" aria-modal="true" aria-labelledby="dailyQueueCallsTitle">
  <i class="close icon"></i>
  <div class="header"><span id="dailyQueueCallsTitle"></span>
    <div id="dailyQueueCallsExport" class="ui small basic icon buttons">
      <button type="button" class="ui button" data-export="xlsx" title="Excel" aria-label="Excel"><i class="green file excel outline icon"></i></button>
      <button type="button" class="ui button" data-export="pdf" title="PDF" aria-label="PDF"><i class="red file pdf outline icon"></i></button>
    </div>
    <div class="sub header"><small><span id="dailyQueueCallsPeriod"></span> <span id="dailyQueueCallsCount" role="status"></span></small></div>
  </div>
  <div class="scrolling content">
    <div id="dailyQueueCallsExportError" class="ui warning message" role="alert" style="display: none;"></div>
    <div id="dailyQueueCallsError" class="ui negative message" style="display: none;">{{ t._('repModuleExtendedCDRs_DailyQueueResults_CallsError') }}</div>
    <div id="dailyQueueCallsScroll">
      <table id="dailyQueueCallsTable" class="ui small very compact single line unstackable table" style="width: 100%;">
        <thead>
        <tr>
          <th></th>
          <th class="right aligned">{{ t._('cdr_ColumnDate') }}</th>
          <th class="right aligned">{{ t._('cdr_ColumnFrom') }}</th>
          <th>{{ t._('cdr_ColumnTo') }}</th>
          <th>{{ t._('repModuleExtendedCDRs_cdr_ColumnLine') }}</th>
          <th>{{ t._('repModuleExtendedCDRs_cdr_ColumnWaitTime') }}</th>
          <th class="three wide right aligned">{{ t._('cdr_ColumnDuration') }}</th>
          <th class="right aligned">{{ t._('repModuleExtendedCDRs_DailyQueueResults_Outcome') }}</th>
        </tr>
        </thead>
        <tbody></tbody>
      </table>
    </div>
  </div>
</div>
<div id="recordingArchiveStatus" class="ui message" role="status" aria-live="polite" style="display:none; position:fixed; bottom:20px; right:20px; max-width:360px; z-index:1100;"></div>

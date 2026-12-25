function _typeof(o) { "@babel/helpers - typeof"; return _typeof = "function" == typeof Symbol && "symbol" == typeof Symbol.iterator ? function (o) { return typeof o; } : function (o) { return o && "function" == typeof Symbol && o.constructor === Symbol && o !== Symbol.prototype ? "symbol" : typeof o; }, _typeof(o); }
function ownKeys(e, r) { var t = Object.keys(e); if (Object.getOwnPropertySymbols) { var o = Object.getOwnPropertySymbols(e); r && (o = o.filter(function (r) { return Object.getOwnPropertyDescriptor(e, r).enumerable; })), t.push.apply(t, o); } return t; }
function _objectSpread(e) { for (var r = 1; r < arguments.length; r++) { var t = null != arguments[r] ? arguments[r] : {}; r % 2 ? ownKeys(Object(t), !0).forEach(function (r) { _defineProperty(e, r, t[r]); }) : Object.getOwnPropertyDescriptors ? Object.defineProperties(e, Object.getOwnPropertyDescriptors(t)) : ownKeys(Object(t)).forEach(function (r) { Object.defineProperty(e, r, Object.getOwnPropertyDescriptor(t, r)); }); } return e; }
function _defineProperty(e, r, t) { return (r = _toPropertyKey(r)) in e ? Object.defineProperty(e, r, { value: t, enumerable: !0, configurable: !0, writable: !0 }) : e[r] = t, e; }
function _toPropertyKey(t) { var i = _toPrimitive(t, "string"); return "symbol" == _typeof(i) ? i : i + ""; }
function _toPrimitive(t, r) { if ("object" != _typeof(t) || !t) return t; var e = t[Symbol.toPrimitive]; if (void 0 !== e) { var i = e.call(t, r || "default"); if ("object" != _typeof(i)) return i; throw new TypeError("@@toPrimitive must return a primitive value."); } return ("string" === r ? String : Number)(t); }
function _slicedToArray(r, e) { return _arrayWithHoles(r) || _iterableToArrayLimit(r, e) || _unsupportedIterableToArray(r, e) || _nonIterableRest(); }
function _nonIterableRest() { throw new TypeError("Invalid attempt to destructure non-iterable instance.\nIn order to be iterable, non-array objects must have a [Symbol.iterator]() method."); }
function _iterableToArrayLimit(r, l) { var t = null == r ? null : "undefined" != typeof Symbol && r[Symbol.iterator] || r["@@iterator"]; if (null != t) { var e, n, i, u, a = [], f = !0, o = !1; try { if (i = (t = t.call(r)).next, 0 === l) { if (Object(t) !== t) return; f = !1; } else for (; !(f = (e = i.call(t)).done) && (a.push(e.value), a.length !== l); f = !0); } catch (r) { o = !0, n = r; } finally { try { if (!f && null != t.return && (u = t.return(), Object(u) !== u)) return; } finally { if (o) throw n; } } return a; } }
function _arrayWithHoles(r) { if (Array.isArray(r)) return r; }
function _toConsumableArray(r) { return _arrayWithoutHoles(r) || _iterableToArray(r) || _unsupportedIterableToArray(r) || _nonIterableSpread(); }
function _nonIterableSpread() { throw new TypeError("Invalid attempt to spread non-iterable instance.\nIn order to be iterable, non-array objects must have a [Symbol.iterator]() method."); }
function _unsupportedIterableToArray(r, a) { if (r) { if ("string" == typeof r) return _arrayLikeToArray(r, a); var t = {}.toString.call(r).slice(8, -1); return "Object" === t && r.constructor && (t = r.constructor.name), "Map" === t || "Set" === t ? Array.from(r) : "Arguments" === t || /^(?:Ui|I)nt(?:8|16|32)(?:Clamped)?Array$/.test(t) ? _arrayLikeToArray(r, a) : void 0; } }
function _iterableToArray(r) { if ("undefined" != typeof Symbol && null != r[Symbol.iterator] || null != r["@@iterator"]) return Array.from(r); }
function _arrayWithoutHoles(r) { if (Array.isArray(r)) return _arrayLikeToArray(r); }
function _arrayLikeToArray(r, a) { (null == a || a > r.length) && (a = r.length); for (var e = 0, n = Array(a); e < a; e++) n[e] = r[e]; return n; }
/*
 * Copyright (C) MIKO LLC - All Rights Reserved
 * Unauthorized copying of this file, via any medium is strictly prohibited
 * Proprietary and confidential
 * Written by Nikolay Beketov, 11 2018
 *
 */
var idUrl = 'module-extended-c-d-rs';
var idForm = 'module-extended-cdr-form';
var className = 'ModuleExtendedCDRs';
var inputClassName = 'mikopbx-module-input';
var listenedIDs = [];

/* global globalRootUrl, globalTranslate, Form, Config, $ */
var ModuleExtendedCDRs = {
  $formObj: $('#' + idForm),
  $checkBoxes: $('#' + idForm + ' .ui.checkbox'),
  $dropDowns: $('#' + idForm + ' .ui.dropdown'),
  saveTableAJAXUrl: globalRootUrl + idUrl + "/saveTableData",
  deleteRecordAJAXUrl: globalRootUrl + idUrl + "/delete",
  $disabilityFields: $('#' + idForm + '  .disability'),
  $statusToggle: $('#module-status-toggle'),
  $moduleStatus: $('#status'),
  /**
   * The call detail records table element.
   * @type {jQuery}
   */
  $cdrTable: $('#CallDetails-table'),
  $outgoingEmployeeCalls: $('#OutgoingEmployeeCalls-table'),
  $cdrQueueTable: $('#CdrQueue-table'),
  /**
   * The global search input element.
   * @type {jQuery}
   */
  $globalSearch: $('#globalsearch'),
  /**
   * The date range selector element.
   * @type {jQuery}
   */
  $dateRangeSelector: $('#date-range-selector'),
  /**
   * The data table object.
   * @type {Object}
   */
  dataTable: {},
  /**
   * An array of players.
   * @type {Array}
   */
  players: [],
  /**
   * Flag to prevent initial data loading
   * @type {boolean}
   */
  applyFilterTimer: null,
  applyFilterRunning: false,
  tablesInitialized: false,
  dailyQueueReportId: 'DailyQueueResults',
  // Must match DailyQueueExport::PDF_MAX_CALLS.
  dailyQueuePdfMaxCalls: 5000,
  dailyQueueCallsTotal: 0,
  dailyQueueSeries: ['received', 'accepted', 'transferred', 'lost'],
  dailyQueueChartMode: 'hours',
  dailyQueueRequest: null,
  legacyDateRange: '',
  tableInitDataOutgoingEmployeeCalls: {
    wasInit: false,
    id: 'OutgoingEmployeeCalls',
    data: {
      search: {
        search: ''
      },
      serverSide: true,
      processing: true,
      info: false,
      columnDefs: [{
        defaultContent: "",
        targets: "_all"
      }],
      ajax: function ajax(data, callback, settings) {
        if (data.search.value === '' || !ModuleExtendedCDRs.tablesInitialized || $('#currentReportNameID').val() !== 'OutgoingEmployeeCalls') {
          // Skip initial load
          callback({
            data: [],
            recordsTotal: 0,
            recordsFiltered: 0
          });
          return;
        }
        $.ajax({
          url: "".concat(globalRootUrl).concat(idUrl, "/getOutgoingEmployeeCalls"),
          type: 'POST',
          data: data,
          success: function success(json) {
            callback(json);
          },
          error: function error(xhr, status, _error) {
            console.error('getOutgoingEmployeeCalls error:', status, _error);
            callback({
              data: [],
              recordsTotal: 0,
              recordsFiltered: 0
            });
          }
        });
      },
      paging: false,
      sDom: 'rtip',
      deferRender: true,
      // pageLength: ModuleExtendedCDRs.calculatePageLength(),
      /**
       * Constructs the CDR row.
       * @param {HTMLElement} row - The row element.
       * @param {Array} data - The row data.
       */
      createdRow: function createdRow(row, data) {
        $('td', row).eq(0).html(data.callerId);
        $('td', row).eq(1).html(data.number).addClass('active');
        $('td', row).eq(2).html(data.billHourCalls);
        $('td', row).eq(3).html(data.billMinCalls);
        $('td', row).eq(4).html(data.billSecCalls);
        $('td', row).eq(5).html(data.countCalls);
      },
      drawCallback: function drawCallback(settings) {
        ModuleExtendedCDRs.$globalSearch.closest('div').removeClass('loading');
        ModuleExtendedCDRs.applyFilterRunning = false;
      },
      language: SemanticLocalization.dataTableLocalisation,
      ordering: false
    }
  },
  tableInitDataCallDetails: {
    wasInit: false,
    id: 'CallDetails',
    data: {
      search: {
        search: ''
      },
      serverSide: true,
      processing: true,
      info: false,
      columnDefs: [{
        defaultContent: "-",
        targets: "_all"
      }],
      ajax: function ajax(data, callback, settings) {
        if (data.search.value === '' || !ModuleExtendedCDRs.tablesInitialized || $('#currentReportNameID').val() !== ModuleExtendedCDRs.tableInitDataCallDetails.id) {
          // Skip initial load
          callback({
            data: [],
            recordsTotal: 0,
            recordsFiltered: 0
          });
          return;
        }
        $.ajax({
          url: "".concat(globalRootUrl).concat(idUrl, "/getHistory"),
          type: 'POST',
          data: data,
          success: function success(json) {
            $('a.item[data-tab="all-calls"] b').html(': ' + json.recordsFiltered);
            $('a.item[data-tab="incoming-calls"] b').html(': ' + json.recordsIncoming);
            var recordsMissed = json.recordsMissed;
            if (json.recordsMissedPercent !== 0) {
              recordsMissed = json.recordsMissed + ' (' + json.recordsMissedPercent + '%)';
            }
            $('a.item[data-tab="missed-calls"] b').html(': ' + recordsMissed);
            $('a.item[data-tab="outgoing-calls"] b').html(': ' + json.recordsOutgoing);
            var typeCall = $('#typeCall a.item.active').attr('data-tab');
            if (typeCall === 'incoming-calls') {
              json.recordsFiltered = json.recordsIncoming;
            } else if (typeCall === 'missed-calls') {
              json.recordsFiltered = json.recordsMissed;
            } else if (typeCall === 'outgoing-calls') {
              json.recordsFiltered = json.recordsOutgoing;
            }
            callback(json);
          },
          error: function error(xhr, status, _error2) {
            console.error('getHistory error:', status, _error2);
            callback({
              data: [],
              recordsTotal: 0,
              recordsFiltered: 0
            });
          }
        });
      },
      paging: true,
      sDom: 'rtip',
      deferRender: true,
      stripeClasses: ['striped'],
      // pageLength: ModuleExtendedCDRs.calculatePageLength(),
      /**
       * Constructs the CDR row.
       * @param {HTMLElement} row - The row element.
       * @param {Array} data - The row data.
       */
      createdRow: function createdRow(row, data) {
        var detailedIcon = '';
        if (data.DT_RowClass.indexOf("detailed") >= 0) {
          detailedIcon = '<i class="icon caret down"></i>';
        }
        data.typeCall = "".concat(data.typeCall);
        if (data.typeCall === '1') {
          $('td', row).eq(0).html('<i class="custom-outgoing-icon-15x15"></i>' + detailedIcon);
        } else if (data.typeCall === '2') {
          $('td', row).eq(0).html('<i class="custom-incoming-icon-15x15"></i>' + detailedIcon);
        } else if (data.typeCall === '3') {
          $('td', row).eq(0).html('<i class="custom-missed-icon-15x15"></i>' + detailedIcon);
        } else {
          $('td', row).eq(0).html('' + detailedIcon);
        }
        $('td', row).eq(1).html(data[0]).addClass('right aligned');
        $('td', row).eq(2).html(data[1]).attr('data-phone', data[1]).addClass('need-update').addClass('right aligned');
        $('td', row).eq(3).html(data[2]).attr('data-phone', data[2]).addClass('need-update');
        var duration = data[3];
        if (data.ids !== '') {
          duration += '<i data-ids="' + data.ids + '" class="file alternate outline icon">';
        }
        var lineText = data.line;
        if (data.did !== "") {
          lineText = "".concat(data.line, " <a class=\"ui mini basic label\">").concat(data.did, "</a>");
        }
        $('td', row).eq(4).html(lineText).addClass('right aligned');
        $('td', row).eq(5).html(data.waitTime).addClass('right aligned');
        $('td', row).eq(6).html(duration).addClass('right aligned');
        $('td', row).eq(7).html(data.stateCall).addClass('right aligned');
      },
      /**
       * Draw event - fired once the table has completed a draw.
       */
      drawCallback: function drawCallback(settings) {
        Extensions.updatePhonesRepresent('need-update');
        listenedIDs.forEach(function (id) {
          var element = $("[id=\"".concat(id, "\"]"));
          if (element.length) {
            element.removeClass('warning').addClass('positive');
          }
        });
        ModuleExtendedCDRs.$globalSearch.closest('div').removeClass('loading');
        ModuleExtendedCDRs.applyFilterRunning = false;
      },
      language: SemanticLocalization.dataTableLocalisation,
      ordering: false
    }
  },
  tableInitDataCdrQueue: {
    wasInit: false,
    id: 'CdrQueue',
    data: {
      search: {
        search: ''
      },
      serverSide: true,
      processing: true,
      info: false,
      columnDefs: [{
        defaultContent: "",
        targets: "_all"
      }],
      ajax: function ajax(data, callback, settings) {
        if (data.search.value === '' || !ModuleExtendedCDRs.tablesInitialized || $('#currentReportNameID').val() !== 'CdrQueue') {
          // Skip initial load
          callback({
            data: [],
            recordsTotal: 0,
            recordsFiltered: 0
          });
          return;
        }
        $.ajax({
          url: "".concat(globalRootUrl).concat(idUrl, "/getCdrQueue"),
          type: 'POST',
          data: data,
          success: function success(json) {
            callback(json);
          },
          error: function error(xhr, status, _error3) {
            console.error('getCdrQueue error:', status, _error3);
            callback({
              data: [],
              recordsTotal: 0,
              recordsFiltered: 0
            });
          }
        });
      },
      paging: false,
      sDom: 'rtip',
      deferRender: true,
      // pageLength: ModuleExtendedCDRs.calculatePageLength(),
      /**
       * Constructs the CDR Queue row.
       * @param {HTMLElement} row - The row element.
       * @param {Array} data - The row data.
       */
      createdRow: function createdRow(row, data) {
        $(row).attr('data-queue', data.queueId);
        $(row).attr('data-date', data.date);

        // Format date for display and URL
        var dateForUrl = '';
        if (data.date) {
          var dateParts = data.date.split('-');
          if (dateParts.length === 3) {
            dateForUrl = "".concat(dateParts[2], "/").concat(dateParts[1], "/").concat(dateParts[0]);
          }
        }

        // Create detail button
        var dateHtml = data.date;
        if (dateForUrl && data.queueId) {
          var detailUrl = "".concat(globalRootUrl, "module-extended-c-d-rs/index/?reportNameID=CallDetails&dateRangeSelector=").concat(encodeURIComponent(dateForUrl + ' - ' + dateForUrl), "&queue=").concat(encodeURIComponent(data.queueId));
          dateHtml = "".concat(data.date, " <i class=\"external alternate icon link\" style=\"cursor: pointer; margin-left: 5px;\" onclick=\"window.open('").concat(detailUrl, "', '_blank')\" title=\"Open details\"></i>");
        }
        $('td', row).eq(0).html(dateHtml);
        $('td', row).eq(1).html(data.queueName || '-').addClass('center aligned');
        $('td', row).eq(2).html(data.totalCalls).addClass('center aligned');
        $('td', row).eq(3).html(data.answered).addClass('center aligned');
        $('td', row).eq(4).html(data.missed).addClass('center aligned');
        $('td', row).eq(5).html(data.answeredQueue).addClass('center aligned');
        $('td', row).eq(6).html(data.avgWaitTime).addClass('center aligned');
        $('td', row).eq(7).html(data.avgMissed + '%').addClass('center aligned');
        $('td', row).eq(8).html(data.avgWaitTimeQueue).addClass('center aligned');
      },
      drawCallback: function drawCallback(settings) {
        ModuleExtendedCDRs.$globalSearch.closest('div').removeClass('loading');
        ModuleExtendedCDRs.applyFilterRunning = false;
      },
      language: SemanticLocalization.dataTableLocalisation,
      ordering: false
    }
  },
  /**
   * Field validation rules
   * https://semantic-ui.com/behaviors/form.html
   */
  validateRules: {},
  /**
   * Field validation rules
   * https://semantic-ui.com/behaviors/form.html
   */
  validateVariantRules: {
    title: {
      identifier: 'title',
      rules: [{
        type: 'empty',
        prompt: globalTranslate.repModuleExtendedCDRs_Form_titleReportError
      }]
    },
    minBillSec: {
      identifier: 'minBillSec',
      rules: [{
        type: 'integer[0..1000]',
        prompt: globalTranslate.repModuleExtendedCDRs_Form_titleReportError
      }]
    },
    dateMonth: {
      identifier: 'dateMonth',
      rules: [{
        type: 'integer[1..31]',
        prompt: globalTranslate.repModuleExtendedCDRs_Form_DateMonthError
      }]
    },
    day: {
      identifier: 'day',
      rules: [{
        type: 'regExp[/^((([1-7])(,[1-7])*)|(([1-7])-([1-7])(/([1-7]))?)|(\\*\\/[1-7]))$/]',
        prompt: globalTranslate.repModuleExtendedCDRs_Form_DayError
      }]
    },
    time: {
      identifier: 'time',
      rules: [{
        type: 'regExp[/^(0[0-9]|1[0-9]|2[0-3]):([0-5][0-9])$/]',
        prompt: globalTranslate.repModuleExtendedCDRs_Form_TimeError
      }]
    },
    email: {
      identifier: 'email',
      rules: [{
        type: 'regExp[/^\\s*([a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\\.[a-zA-Z]{2,})(\\s+[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\\.[a-zA-Z]{2,})*\\s*$/]',
        prompt: globalTranslate.repModuleExtendedCDRs_Form_EmailError
      }]
    }
  },
  /**
   * Process URL parameters for filtering
   */
  processUrlParameters: function processUrlParameters() {
    var urlParams = new URLSearchParams(window.location.search);
    var reportNameID = urlParams.get('reportNameID');
    var dateRangeSelector = urlParams.get('dateRangeSelector');
    var queue = urlParams.get('queue');

    // Set report type if specified
    if (reportNameID) {
      $('#currentReportNameID').val(reportNameID);
    }

    // Set date range if specified
    if (dateRangeSelector) {
      var dates = dateRangeSelector.split(' - ');
      if (dates.length === 2) {
        var startDate = moment(dates[0], 'DD/MM/YYYY');
        var endDate = moment(dates[1], 'DD/MM/YYYY');
        if (startDate.isValid() && endDate.isValid()) {
          ModuleExtendedCDRs.$dateRangeSelector.attr('data-start', startDate.format('YYYY/MM/DD'));
          ModuleExtendedCDRs.$dateRangeSelector.attr('data-end', endDate.endOf('day').format('YYYY/MM/DD'));
          ModuleExtendedCDRs.$dateRangeSelector.val("".concat(startDate.format('DD/MM/YYYY'), " - ").concat(endDate.format('DD/MM/YYYY')));
        }
      }
    }

    // Set queue filter if specified
    if (queue) {
      // Temporarily disable onChange to avoid multiple applyFilter calls
      $('#additionalFilter').dropdown('setting', 'onChange', function () {});

      // Add queue to filter
      var currentFilter = $('#additionalFilter').dropdown('get value');
      var filterArray = currentFilter ? currentFilter.split(',') : [];
      var queueValue = 'queue_' + queue;
      if (!filterArray.includes(queueValue)) {
        filterArray.push(queueValue);
      }
      $('#additionalFilter').dropdown('set selected', filterArray);

      // Re-enable onChange
      $('#additionalFilter').dropdown('setting', 'onChange', ModuleExtendedCDRs.applyFilter);
    }
  },
  /**
   * On page load we init some Semantic UI library
   */
  initialize: function initialize() {
    if (window.location.search) {
      var newUrl = window.location.pathname;
      window.history.replaceState(null, '', newUrl);
    }
    //////
    // Удаляем отступы контейнера.
    $('#main-content-container').removeClass('container');
    $('#module-status-toggle-segment').hide();
    $('.ui.clearing.hidden.divider').remove();
    $("h1.header i.puzzle.icon").removeClass('puzzle').addClass('th').css('cursor', 'pointer').popup({
      inline: true,
      popup: $('#menu-reports'),
      target: "h1.ui.header",
      position: 'bottom left',
      hoverable: true,
      delay: {
        show: 300,
        hide: 800
      }
    });
    $('#content-frame').css('display', 'none');
    $('#dailyQueueFilter').dropdown({
      onChange: ModuleExtendedCDRs.applyFilter
    });
    $('#excludeShortCalls').on('change', ModuleExtendedCDRs.applyFilter);
    $('#dailyQueueSummary .daily-queue-metric-help').on('keydown', function (event) {
      if (event.key === 'Escape') {
        $(this).addClass('dismissed');
      }
    }).on('focusin mouseenter', function () {
      $(this).removeClass('dismissed');
    });
    // Окончание форматирования базовой страницы
    //////
    ModuleExtendedCDRs.changeReportVariant();
    ModuleExtendedCDRs.initializeDateRangeSelector();
    ModuleExtendedCDRs.$dateRangeSelector.on('change.dailyQueueResults', function () {
      if (ModuleExtendedCDRs.isDailyQueueReport()) {
        ModuleExtendedCDRs.applyFilter();
      }
    });

    // Process URL parameters
    ModuleExtendedCDRs.processUrlParameters();

    // инициализируем чекбоксы и выподающие менюшки
    window[className].$checkBoxes.checkbox();
    window[className].initializeForm();
    $('.menu .item').tab();
    $(document).on('click', '#menu-reports i.edit', function (e) {
      e.stopPropagation();
      var parent = $(this).parent();
      $(e.target).parents('div.six.wide.column').children('h4').hide();
      $(e.target).parents('div.six.wide.column').children('div').hide();
      var reportId = $(this).parent().attr('data-report-id');
      var form = $("form[data-report-id=\"".concat(reportId, "\"]"));
      form.show();
      form.form('set value', 'reportNameID', reportId);
      form.form('set value', 'variantId', parent.attr('data-variant-id'));
      form.form('set value', 'title', parent.find('div.content div.title').text().trim());
      if (reportId === ModuleExtendedCDRs.dailyQueueReportId) {
        return;
      }
      form.form('set value', 'minBillSec', parent.attr('data-min-bill-sec'));
      form.form('set value', 'sendingScheduledReport', parent.attr('data-sending-scheduled-report') === '1');
      form.form('set value', 'dateMonth', parent.attr('data-date-month'));
      form.form('set value', 'day', parent.attr('data-day'));
      form.form('set value', 'time', parent.attr('data-time'));
      form.form('set value', 'email', parent.attr('data-email'));
    });
    $(document).on('click', '#menu-reports form button[data-action="save"]', function (e) {
      e.stopPropagation();
      var form = $(this).parent();
      form.form({
        fields: ModuleExtendedCDRs.validateVariantRules
      });
      var reportNameID = form.form('get value', 'reportNameID');
      var variantId = form.form('get value', 'variantId');
      var title = form.form('get value', 'title').trim();
      var minBillSec = form.form('get value', 'minBillSec');
      var sendingReport = form.form('get value', 'sendingScheduledReport') ? 1 : 0;
      var dateMonth = form.form('get value', 'dateMonth');
      var day = form.form('get value', 'day');
      var time = form.form('get value', 'time');
      var email = form.form('get value', 'email');
      if (!form.form('is valid', 'title')) {
        form.form('submit');
        return;
      }
      if (reportNameID !== ModuleExtendedCDRs.dailyQueueReportId && !form.form('is valid', 'minBillSec')) {
        form.form('submit');
        return;
      }
      if (dateMonth && !form.form('is valid', 'dateMonth')) {
        form.form('submit');
        return;
      }
      if (day && !form.form('is valid', 'day')) {
        form.form('submit');
        return;
      }
      if (time && !form.form('is valid', 'time')) {
        form.form('submit');
        return;
      }
      if (email && !form.form('is valid', 'email')) {
        form.form('submit');
        return;
      }
      var parent = $("a[data-variant-id=\"".concat(variantId, "\"][data-report-id=\"").concat(reportNameID, "\"]"));
      parent.find('div.content div.title').text(title);
      parent.attr({
        'data-min-bill-sec': minBillSec,
        'data-sending-scheduled-report': sendingReport,
        'data-date-month': dateMonth,
        'data-day': day,
        'data-time': time,
        'data-email': email
      });
      var contentDiv = parent.find('div.content');
      contentDiv.find('div.input').hide();
      contentDiv.find('div.title').show();
      parent.find('i.star').show();
      form.hide();
      $(e.target).parents('div.six.wide.column').children('h4').show();
      $(e.target).parents('div.six.wide.column').children('div').show();
      ModuleExtendedCDRs.tablesInitialized = false;
      ModuleExtendedCDRs.changeReportVariant(reportNameID, variantId);
      ModuleExtendedCDRs.saveSearchSettings();
      ModuleExtendedCDRs.applyFilter();
    });
    $('#menu-reports i.copy').on('click', function (e) {
      e.stopPropagation();
      var reportId = $(this).parent().attr('id');
      var timestamp = Date.now();
      var parentTitle = $(this).parent().find('div.content').text().trim();
      var html = "<i class=\"small star outline yellow icon\" style=\"display: none;padding-top: 3px\"></i>\n<i class=\"small edit outline icon\" style=\"padding-top: 3px\"></i>\n<i class=\"small trash alternate outline outline red icon\" style=\"padding-top: 3px\"></i>\n<div class=\"content\">\n\t<div class=\"title\">".concat(parentTitle, " (").concat(timestamp, ")</div>\n\t<div class=\"ui mini input fluid hidden\" style=\"display: none;\">\n\t  <input type=\"text\" value=\"").concat(parentTitle, " (").concat(timestamp, ")\">\n\t</div>\n</div>");
      var newItem = $('<a>', {
        class: 'item',
        html: html,
        'data-report-id': reportId,
        'data-is-main': '0',
        'data-min-bill-sec': $(this).parent().attr('data-min-bill-sec'),
        'data-search-text': $(this).parent().attr('data-search-text'),
        'data-variant-id': timestamp
      });
      $(this).parent().siblings('.ui.link.list').append(newItem);
      $("a[data-variant-id=\"".concat(timestamp, "\"][data-report-id=\"").concat(reportId, "\"] i.edit")).trigger('click');
    });
    $('#menu-reports i.star').on('click', function (e) {
      e.stopPropagation();
      var reportNameID = $(this).parent().attr('id');
      if (reportNameID === undefined) {
        reportNameID = $(this).parent().attr('data-report-id');
      }
      var variantId = $(this).parent().attr('data-variant-id');
      var self = $(this);
      $.ajax({
        url: "".concat(globalRootUrl).concat(idUrl, "/saveMainVariantReport"),
        type: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
          'X-Requested-With': 'XMLHttpRequest'
        },
        data: {
          'reportNameID': reportNameID,
          'variantId': variantId
        },
        success: function success(response) {
          $('#menu-reports i.star').addClass('outline');
          self.removeClass('outline');
        },
        error: function error(xhr, status, _error4) {
          console.error(_error4);
        }
      });
    });
    $(document).on('click', '#menu-reports i.trash', function (e) {
      e.stopPropagation();
      var reportNameID = $(this).parent().attr('data-report-id');
      var variantId = $(this).parent().attr('data-variant-id');
      var self = $(this);
      $.ajax({
        url: "".concat(globalRootUrl).concat(idUrl, "/removeVariantReport"),
        type: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
          'X-Requested-With': 'XMLHttpRequest'
        },
        data: {
          'reportNameID': reportNameID,
          'variantId': variantId
        },
        success: function success(response) {
          self.parent().remove();
        },
        error: function error(xhr, status, _error5) {
          console.error(_error5);
        }
      });
    });
    $('#typeCall.menu a.item').on('click', function (e) {
      ModuleExtendedCDRs.applyFilter();
    });
    $('#createExcelButton').on('click', function (e) {
      e.preventDefault();
      if (!ModuleExtendedCDRs.isDailyQueueReport()) {
        ModuleExtendedCDRs.startCreateExcelPDF('xlsx');
      }
    });
    $('#createPdfButton').on('click', function (e) {
      e.preventDefault();
      if (ModuleExtendedCDRs.isDailyQueueReport()) {
        ModuleExtendedCDRs.exportDailyQueue($(this), 'pdf');
      } else {
        ModuleExtendedCDRs.startCreateExcelPDF('pdf');
      }
    });
    $('.daily-queue-mode').on('click', function () {
      ModuleExtendedCDRs.dailyQueueChartMode = $(this).attr('data-chart-mode');
      ModuleExtendedCDRs.renderDailyQueueChart();
    });
    $('#dailyQueueCallsModal [data-export]').on('click', function () {
      ModuleExtendedCDRs.exportDailyQueue($(this), $(this).attr('data-export'), ModuleExtendedCDRs.dailyQueueCallsQuery.metric);
    });
    $('#downloadRecords').on('click', function (e) {
      e.preventDefault();
      if (!ModuleExtendedCDRs.isDailyQueueReport()) {
        ModuleExtendedCDRs.startRecordingArchive();
      }
    });
    $('#saveSearchSettings').on('click', function (e) {
      ModuleExtendedCDRs.saveSearchSettings();
    });
    $('#menu-reports h4[id]').on('click', function (e) {
      var reportId = $(this).attr('id');
      $("h1.header i.th.icon").popup('hide');
      ModuleExtendedCDRs.tablesInitialized = false;
      ModuleExtendedCDRs.changeReportVariant(reportId);
      ModuleExtendedCDRs.applyFilter();
    });
    $(document).on('click', 'div.column div.link.list a.item div.title', function (e) {
      var reportId = $(e.target).closest('a').attr('data-report-id');
      var variantId = $(e.target).closest('a').attr('data-variant-id');
      $("h1.header i.th.icon").popup('hide');
      ModuleExtendedCDRs.tablesInitialized = false;
      ModuleExtendedCDRs.changeReportVariant(reportId, variantId);
      ModuleExtendedCDRs.applyFilter();
    });
    ModuleExtendedCDRs.$globalSearch.on('keyup', function (e) {
      if (e.keyCode === 13 || e.keyCode === 8 || ModuleExtendedCDRs.$globalSearch.val().length === 0) {
        ModuleExtendedCDRs.applyFilter();
      }
    });

    // Handle minBillSec field changes
    $('#currentMinBillSec').on('change', function () {
      var value = $(this).val();
      var reportNameID = $('#currentReportNameID').val();
      var currentVariantId = $('#currentVariantId').val();

      // Update data attribute
      if (currentVariantId === '') {
        $("h4#".concat(reportNameID)).attr('data-min-bill-sec', value);
      } else {
        $("a[data-variant-id=\"".concat(currentVariantId, "\"][data-report-id=\"").concat(reportNameID, "\"]")).attr('data-min-bill-sec', value);
      }
      ModuleExtendedCDRs.applyFilter();
    });

    // Handle Enter key in minBillSec field
    $('#currentMinBillSec').on('keyup', function (e) {
      if (e.keyCode === 13) {
        $(this).trigger('change');
      }
    });

    // Initialize minBillSecComp dropdown
    $('#currentMinBillSecComp').dropdown();

    // Handle minBillSecComp dropdown changes via click on menu items
    $(document).on('click', '#currentMinBillSecComp .menu .item', function (e) {
      var value = $(this).attr('data-value');
      var text = $(this).html();
      var reportNameID = $('#currentReportNameID').val();
      var currentVariantId = $('#currentVariantId').val();

      // Update button text and data attribute
      $('#currentMinBillSecComp').attr('data-value', value);
      // Update button text content - remove menu and update text
      var $button = $('#currentMinBillSecComp');
      var $menu = $button.find('.menu');
      $button.contents().not($menu).remove();
      $button.prepend(text + ' ');
      $button.append($menu);
      if (currentVariantId === '') {
        $("h4#".concat(reportNameID)).attr('data-min-bill-sec-comp', value);
      } else {
        $("a[data-variant-id=\"".concat(currentVariantId, "\"][data-report-id=\"").concat(reportNameID, "\"]")).attr('data-min-bill-sec-comp', value);
      }
      ModuleExtendedCDRs.applyFilter();
    });
    ModuleExtendedCDRs.$formObj.keydown(function (event) {
      if (event.keyCode === 13) {
        event.preventDefault();
        return false;
      }
    });
    $('#onlyEmployeeConversations').on('change', ModuleExtendedCDRs.employeeConversationChanged);
    $('#employeeConversationHelp').popup({
      on: 'hover'
    });
    $('#employeeConversationHelp').on('focus', function () {
      $(this).popup('show');
    }).on('blur', function () {
      $(this).popup('hide');
    });
    ModuleExtendedCDRs.updateSettings();
    ModuleExtendedCDRs.applyFilter();

    // The report filters have their own handlers.
    window[className].$dropDowns.not('#additionalFilter, #dailyQueueFilter').dropdown({
      onChange: ModuleExtendedCDRs.applyFilter
    });
    window[className].updateSyncState();
    setInterval(window[className].updateSyncState, 5000);
  },
  isDailyQueueReport: function isDailyQueueReport() {
    return $('#currentReportNameID').val() === ModuleExtendedCDRs.dailyQueueReportId;
  },
  changeReportVariant: function changeReportVariant() {
    var reportNameID = arguments.length > 0 && arguments[0] !== undefined ? arguments[0] : '';
    var currentVariantId = arguments.length > 1 && arguments[1] !== undefined ? arguments[1] : '';
    var wasDailyQueue = ModuleExtendedCDRs.isDailyQueueReport();
    if (reportNameID === '') {
      reportNameID = $('#currentReportNameID').val();
      currentVariantId = $('#currentVariantId').val();
    }
    $('[id$="-table-div"]').hide();
    $("#".concat(reportNameID, "-table-div")).show();
    $('#currentReportNameID').val(reportNameID);
    $('#currentVariantId').val(currentVariantId);
    var isDailyQueue = ModuleExtendedCDRs.isDailyQueueReport();
    var picker = ModuleExtendedCDRs.$dateRangeSelector.data('daterangepicker');
    if (picker && isDailyQueue && !wasDailyQueue) {
      ModuleExtendedCDRs.legacyDateRange = ModuleExtendedCDRs.$dateRangeSelector.val();
    } else if (picker && !isDailyQueue && wasDailyQueue) {
      ModuleExtendedCDRs.$dateRangeSelector.val(ModuleExtendedCDRs.legacyDateRange);
    }
    ModuleExtendedCDRs.cancelDailyQueueRequest();
    ModuleExtendedCDRs.$formObj.toggleClass('daily-queue-active', isDailyQueue);
    $('#typeCall').closest('.ui.column').toggle(!isDailyQueue && reportNameID !== 'CdrQueue');
    $('#minBillSecContainer').toggle(!isDailyQueue && reportNameID !== 'CdrQueue');
    $('#legacyFilterContainer, #globalsearch, #createExcelButton, #downloadRecords').toggle(!isDailyQueue);
    $('#dailyQueueFilterContainer').css('display', isDailyQueue ? 'flex' : 'none');
    if (isDailyQueue) {
      ModuleExtendedCDRs.setDailyQueueState('empty');
    } else {
      $('#createPdfButton').removeClass('disabled');
    }
    var variantName = '';
    if (currentVariantId !== '') {
      variantName = $("a[data-variant-id=\"".concat(currentVariantId, "\"][data-report-id=\"").concat(reportNameID, "\"] div.title")).text().trim();
    } else {
      variantName = $("h4#".concat(reportNameID, " div.content")).text().trim();
    }
    $("h1.header div.content").contents().filter(function () {
      return this.nodeType === 3 && this.nodeValue.trim() !== '';
    }).each(function () {
      this.nodeValue = variantName;
    });
    ModuleExtendedCDRs.updateSettings();
    if (picker && isDailyQueue !== wasDailyQueue) {
      ModuleExtendedCDRs.initializeDateRangeSelector(true);
    }
  },
  updateSettings: function updateSettings() {
    ModuleExtendedCDRs.tablesInitialized = false;
    var currentVariantId = $('#currentVariantId').val();
    var reportNameID = $('#currentReportNameID').val();
    var settings = {};
    if (currentVariantId === '') {
      settings = JSON.parse(decodeURIComponent($("#".concat(reportNameID)).attr('data-search-text')));
    } else {
      settings = JSON.parse(decodeURIComponent($("a[data-variant-id=\"".concat(currentVariantId, "\"][data-report-id=\"").concat(reportNameID, "\"]")).attr('data-search-text')));
    }
    if (ModuleExtendedCDRs.isDailyQueueReport()) {
      var period = $('#pDateRangeSelector').val() || settings.dateRangeSelector;
      var periods = ModuleExtendedCDRs.getStandardPeriods();
      var dates = ModuleExtendedCDRs.parseReportDateRange(period) || (Array.isArray(periods[period]) ? periods[period] : periods.cal_Yesterday);
      ModuleExtendedCDRs.setReportDateRange(dates);
      var $filter = $('#dailyQueueFilter');
      var queryFilter = $('#pAdditionalFilterString').val();
      var filters = ModuleExtendedCDRs.queueFilterValues(queryFilter === '-' ? settings.additionalFilter : queryFilter);
      $filter.dropdown('setting', 'onChange', function () {});
      $filter.dropdown('clear');
      $filter.dropdown('set selected', filters);
      $filter.dropdown('setting', 'onChange', ModuleExtendedCDRs.applyFilter);
      var excludeShortCalls = settings.excludeShortCalls === true;
      $('#excludeShortCalls').prop('checked', excludeShortCalls);
      $('#dailyQueueShortToggle').toggleClass('checked', excludeShortCalls);
      return;
    }

    // Update minBillSec field
    var minBillSec = 0;
    var minBillSecComp = '>';
    if (currentVariantId === '') {
      minBillSec = $("h4#".concat(reportNameID)).attr('data-min-bill-sec') || 0;
      minBillSecComp = $("h4#".concat(reportNameID)).attr('data-min-bill-sec-comp') || '>';
    } else {
      minBillSec = $("a[data-variant-id=\"".concat(currentVariantId, "\"][data-report-id=\"").concat(reportNameID, "\"]")).attr('data-min-bill-sec') || 0;
      minBillSecComp = $("a[data-variant-id=\"".concat(currentVariantId, "\"][data-report-id=\"").concat(reportNameID, "\"]")).attr('data-min-bill-sec-comp') || '>';
    }
    $('#currentMinBillSec').val(minBillSec);
    $('#currentMinBillSecComp').dropdown('set selected', minBillSecComp);
    $('#currentMinBillSecComp').attr('data-value', minBillSecComp);
    // Update button text content
    var $button = $('#currentMinBillSecComp');
    var $menu = $button.find('.menu');
    $button.contents().not($menu).remove();
    $button.prepend(minBillSecComp + ' ');
    $button.append($menu);
    var setDate = $('#pDateRangeSelector').val() === "";
    if (setDate) {
      $('#pDateRangeSelector').val('');
    }
    if (setDate && settings.dateRangeSelector !== undefined && settings.dateRangeSelector !== '') {
      var _periods = ModuleExtendedCDRs.getStandardPeriods();
      var defPeriod = [moment(), moment()];
      if (_periods[settings.dateRangeSelector] !== undefined) {
        defPeriod = _periods[settings.dateRangeSelector];
      }
      ModuleExtendedCDRs.$dateRangeSelector.attr('data-start', defPeriod[0].format('YYYY/MM/DD'));
      ModuleExtendedCDRs.$dateRangeSelector.attr('data-end', moment(defPeriod[1].format('YYYYMMDD')).endOf('day').format('YYYY/MM/DD'));
      ModuleExtendedCDRs.$dateRangeSelector.val("".concat(defPeriod[0].format('DD/MM/YYYY'), " - ").concat(defPeriod[1].format('DD/MM/YYYY')));
    }
    // Temporarily disable onChange to avoid multiple applyFilter calls
    $('#additionalFilter').dropdown('setting', 'onChange', function () {});
    $('#additionalFilter').dropdown('clear');
    if ($('#pAdditionalFilterString').val() !== '-') {
      $('#additionalFilter').dropdown('set selected', $('#pAdditionalFilterString').val().split(' '));
      settings.typeCall = undefined;
      settings.globalSearch = undefined;
    } else if (settings.additionalFilter !== undefined) {
      $('#additionalFilter').dropdown('set selected', settings.additionalFilter.split(' '));
    }
    $('#onlyEmployeeConversations').prop('checked', settings.onlyEmployeeConversations === true);
    ModuleExtendedCDRs.updateEmployeeConversationControl();
    // Re-enable onChange
    $('#additionalFilter').dropdown('setting', 'onChange', ModuleExtendedCDRs.applyFilter);
    if (settings.globalSearch !== undefined) {
      ModuleExtendedCDRs.$globalSearch.val(settings.globalSearch);
    }
    if (settings.typeCall !== undefined) {
      $('#typeCall.menu a.item').tab('change tab', settings.typeCall);
    } else {
      $('#typeCall.menu a.item').tab('change tab', 'all-calls');
    }
  },
  /**
   *
   */
  updateSyncState: function updateSyncState() {
    // Выполняем GET-запрос
    var divProgress = $("#sync-progress");
    $.ajax({
      url: "".concat(globalRootUrl).concat(idUrl, "/getState"),
      method: 'GET',
      success: function success(response) {
        // Проверяем существование stateData и его свойств
        if (!response.stateData || typeof response.stateData.lastId === 'undefined' || typeof response.stateData.nowId === 'undefined') {
          divProgress.hide();
          return;
        }
        if (response.stateData.lastId - response.stateData.nowId > 0) {
          divProgress.show();
        } else {
          divProgress.hide();
        }
        divProgress.progress({
          total: response.stateData.lastId,
          value: response.stateData.nowId,
          text: {
            active: globalTranslate.repModuleExtendedCDRs_syncState
          },
          error: function error(jqXHR, textStatus, errorThrown) {
            // Обработка ошибки
            console.error('Ошибка запроса:', textStatus, errorThrown);
          }
        });
      }
    });
  },
  /**
   * Shows a set of call records when a row is clicked.
   * @param {Array} data - The row data.
   * @param {string} id - The id of the parent row.
   * @param {string} idPrefix - Keeps element ids unique when a second journal is on the page.
   * @returns {string} The HTML representation of the call records.
   */
  showRecords: function showRecords(data, id) {
    var idPrefix = arguments.length > 2 && arguments[2] !== undefined ? arguments[2] : '';
    var htmlPlayer = '';
    data[4].forEach(function (record, i) {
      var srcAudio = '';
      var srcDownloadAudio = '';
      // Recordings stream through Core's v3 token-guarded endpoints. The backend
      // mints a short-lived token per row (1h Redis TTL, reusable until it expires)
      // and returns playback_url / download_url
      // (/pbxcore/api/v3/cdr:playback|:download?token=...). The legacy v2 view path
      // is blocked (GHSA-29cw-5q24-xq86 / GHSA-v6rc-m82g-g2hx -> 444) and v3 view=
      // is localhost-only, so token URLs are the only ones a browser <audio> can use.
      // They are empty when the row has no recording or no resolvable Core CDR id
      // (pre-feature/pruned); the player then stays inert, as before.
      if (record.playback_url && record.playback_url.length > 0) {
        srcAudio = record.playback_url;
        // Friendly download filename derived from the recording file extension.
        var fileNameFromPath = ((record.recordingfile || '').split(/[\\/]/).pop() || '').split('?')[0].split('#')[0];
        var extMatch = fileNameFromPath.match(/\.([a-zA-Z0-9]+)$/);
        var fileExt = extMatch && extMatch[1] ? extMatch[1].toLowerCase() : 'mp3';
        var downloadFileName = record.prettyFilename || 'record';
        if (!downloadFileName.toLowerCase().endsWith(".".concat(fileExt))) {
          downloadFileName += ".".concat(fileExt);
        }
        var downloadUrl = record.download_url || '';
        var sep = downloadUrl.includes('?') ? '&' : '?';
        srcDownloadAudio = "".concat(downloadUrl).concat(sep, "filename=").concat(encodeURIComponent(downloadFileName));
      }

      // Render the player only when there is a usable token URL; otherwise show just the
      // duration. A dead player (and an <audio src=""> that resolves to the page URL) is
      // avoided, and new CDRPlayer() is skipped for rows without an audio element.
      var playerCellInner = srcAudio.length > 0 ? "\n\t\t\t\t  <div class=\"ui horizontal list\" style=\"width: 100%; display: flex; align-items: center;\">\n\t\t\t\t\t<div class=\"item\">\n\t\t\t\t\t  <i class=\"ui icon play\"></i>\n\t\t\t\t\t</div>\n\t\t\t\t\t<div class=\"item\" style=\"margin-left:0; flex-grow: 1;\">\n\t\t\t\t\t  <div class=\"ui range cdr-player\" data-value=\"".concat(record.id, "\"></div>\n\t\t\t\t\t</div>\n\t\t\t\t\t<div class=\"item\">\n\t\t\t\t\t  ").concat(record.billsec, "\n\t\t\t\t\t  <i class=\"ui icon download\" data-value=\"").concat(srcDownloadAudio, "\" onclick=\"ModuleExtendedCDRs.audioPlayHandler(event)\"></i>\n\t\t\t\t\t</div>\n\t\t\t\t  </div>\n\t\t\t\t  <audio preload=\"metadata\" id=\"audio-player-").concat(idPrefix).concat(record.id, "\" src=\"").concat(srcAudio, "\" onplay=\"ModuleExtendedCDRs.audioPlayHandler(event)\"></audio>") : "<span>".concat(record.billsec, "</span>");
      htmlPlayer += "\n\t\t\t<tr id=\"".concat(idPrefix).concat(record.id, "\" data-row-id=\"").concat(id, "-detailed\" class=\"warning detailed odd shown\" role=\"row\">\n\t\t\t\t<td></td>\n\t\t\t\t<td class=\"right aligned\">").concat(record.start, "</td>\n\t\t\t\t<td data-phone=\"").concat(record.src_num, "\" class=\"right aligned need-update\">").concat(record.src_num, "</td>\n\t\t\t   \t<td data-phone=\"").concat(record.dst_num, "\" class=\"left aligned need-update\">").concat(record.dst_num, "</td>\n\t\t\t\t<td class=\"right aligned\">\t\t\t\n\t\t\t\t</td>\n\t\t\t\t<td class=\"right aligned\">").concat(record.waitTime, "</td>\n\t\t\t\t<td class=\"right aligned\" style=\"padding-right: 3px\">").concat(playerCellInner, "\n\t\t\t\t</td>\n\t\t\t\t<td class=\"right aligned\" data-state-index=\"").concat(record.stateCallIndex, "\">").concat(record.stateCall, "</td>\n\t\t\t</tr>");
    });
    return htmlPlayer;
  },
  /**
   * Opens or closes the call records under a journal row.
   * @param {jQuery} tr - The journal row.
   * @param {Array} rowData - The row data.
   * @param {string} idPrefix - The prefix for ids of the added rows and players.
   */
  toggleCallRecords: function toggleCallRecords(tr, rowData) {
    var idPrefix = arguments.length > 2 && arguments[2] !== undefined ? arguments[2] : '';
    if (tr.hasClass('shown')) {
      // This row is already open - close it
      $('tr[data-row-id="' + tr.attr('id') + '-detailed"').remove();
      tr.removeClass('shown');
    } else {
      // Open this row
      tr.after(ModuleExtendedCDRs.showRecords(rowData, tr.attr('id'), idPrefix));
      tr.addClass('shown');
      $('tr[data-row-id="' + tr.attr('id') + '-detailed"').each(function (index, playerRow) {
        var id = $(playerRow).attr('id');
        // Rows without a recording have no <audio> element; CDRPlayer would throw.
        if (document.getElementById("audio-player-".concat(id))) {
          new CDRPlayer(id);
        }
      });
      Extensions.updatePhonesRepresent('need-update');
      listenedIDs.forEach(function (id) {
        var element = $("[id=\"".concat(id, "\"]"));
        if (element.length) {
          element.removeClass('warning').addClass('positive');
        }
        element = $("[data-row-id=\"".concat(id, "\"]"));
        if (element.length) {
          element.removeClass('warning').addClass('positive');
        }
      });
    }
  },
  audioPlayHandler: function audioPlayHandler(event) {
    var detailRow = $(event.target).closest('tr');
    detailRow.removeClass('warning');
    detailRow.addClass('positive');
    var callIdDetail = detailRow.attr('data-row-id');
    listenedIDs.push(callIdDetail);
    var callId = callIdDetail.replace('-detailed', '');
    var allPositive = true;
    $('[data-row-id="' + callIdDetail + '"]').each(function () {
      if (!$(this).hasClass('positive')) {
        allPositive = false;
        return false;
      }
    });
    if (allPositive) {
      $("[id=\"".concat(callId, "\"]")).addClass('positive');
      listenedIDs.push(callId);
    }
    listenedIDs = _toConsumableArray(new Set(listenedIDs));
  },
  calculatePageLength: function calculatePageLength() {
    // Calculate row height
    var rowHeight = ModuleExtendedCDRs.$cdrTable.find('tbody > tr').first().outerHeight();

    // Calculate window height and available space for table
    var windowHeight = window.innerHeight;
    var headerFooterHeight = 400; // Estimate height for header, footer, and other elements

    // Calculate new page length
    return Math.max(Math.floor((windowHeight - headerFooterHeight) / rowHeight), 5);
  },
  additionalExportFunctions: function additionalExportFunctions() {
    var body = $('body');
    body.on('click', '#add-new-button', function (e) {
      var id = 'none-' + Date.now();
      var newRow = $('<tr>').attr('id', id);
      var nameCell = $('<td>').attr('data-label', 'name').addClass('right aligned').html('<div class="ui mini icon input"><input type="text" placeholder="" value=""></div>');
      var usersCell = $('<td>').attr('data-label', 'users').html('<div class="ui multiple dropdown">' + $('#users-selector').html() + '<div>');
      var buttonsCell = $('<td>').attr('data-label', 'buttons').html('<div class="ui buttons">\n' + '                  <button class="compact ui icon basic button" data-action="settings" onclick="ModuleExtendedCDRs.showRuleOptions(\'' + id + '\')">\n' + '                    <i class="cog icon"></i>\n' + '                  </button>\n' + '                  <button class="compact ui icon basic button" data-action="remove" onclick="ModuleExtendedCDRs.removeRule(\'' + id + '\')">\n' + '                    <i class="icon trash red"></i>\n' + '                  </button>\n' + '                </div>');
      var headersCell = $('<td>').attr('data-label', 'headers').addClass('right aligned').attr('style', 'display: none').html('<div class="ui modal segment" data-id="' + id + '">\n' + '                  <i class="close icon"></i>\n' + '                    <div class="ui form">\n' + '                      <div class="field">\n' + '                        <label>HTTP Headers</label>\n' + '                        <textarea></textarea>\n' + '                      </div>\n' + '                      <div class="field">\n' + '                        <label>URL</label>\n' + '                        <div class="ui icon input"><input data-label="dstUrl" type="text" placeholder="" value=""></div>\n' + '                      </div>\n' + '                    </div>\n' + '                  <div class="actions">\n' + '                    <div class="ui positive right labeled icon button">\n' + '                      Завершить редактирование\n' + '                      <i class="checkmark icon"></i>\n' + '                    </div>\n' + '                  </div>\n' + '                </div>');
      newRow.append(nameCell, usersCell, headersCell, buttonsCell);
      $('#sync-rules').append(newRow);
      $('div.dropdown').dropdown();
    });
    body.on('click', '#save-button', function (e) {
      // Обойдите элементы в цикле
      $("input").each(function (index) {
        $(this).attr('value', $(this).val());
      });
      var data = [];
      var table = $('#sync-rules');
      var rows = table.find('tbody tr');
      rows.each(function () {
        var row = $(this);
        var rowData = {
          id: row.attr('id'),
          name: row.find('td[data-label="name"] input').val(),
          dstUrl: $('.ui.modal[data-id="' + row.attr('id') + '"] input[data-label="dstUrl"]').val(),
          users: row.find('td[data-label="users"] div.dropdown').dropdown('get value'),
          headers: $('.ui.modal[data-id="' + row.attr('id') + '"] textarea').val()
        };
        data.push(rowData);
      });
      $.ajax({
        type: "POST",
        url: globalRootUrl + idUrl + "/save",
        data: {
          rules: data
        },
        success: function success(response) {
          console.log("Успешный запрос", response);
          for (var key in response.ruleSaveResult) {
            if (response.ruleSaveResult.hasOwnProperty(key)) {
              var syncRules = $('#sync-rules tr#' + key);
              var html = syncRules.html();
              syncRules.html(html.replace(new RegExp(key, "g"), response.ruleSaveResult[key]));
              syncRules.attr('id', response.ruleSaveResult[key]);
              $('.ui.modal[data-id="' + key + '"]').attr('data-id', response.ruleSaveResult[key]);
            }
          }
        },
        error: function error(xhr, status, _error6) {
          console.error("Ошибка запроса", status, _error6);
        }
      });
    });
  },
  showRuleOptions: function showRuleOptions(id) {
    $('.ui.modal[data-id="' + id + '"]').modal({
      closable: true
    }).modal('show');
  },
  removeRule: function removeRule(id) {
    $.ajax({
      type: "POST",
      url: globalRootUrl + idUrl + "/delete",
      data: {
        table: 'ExportRules',
        id: id
      },
      success: function success(response) {
        console.log("Успешный запрос", response);
        $('#sync-rules tr#' + id).remove();
      },
      error: function error(xhr, status, _error7) {
        console.error("Ошибка запроса", status, _error7);
      }
    });
  },
  /**
   * Initializes the date range selector.
   */
  initializeDateRangeSelector: function initializeDateRangeSelector() {
    var useCurrentRange = arguments.length > 0 && arguments[0] !== undefined ? arguments[0] : false;
    var isDailyQueue = ModuleExtendedCDRs.isDailyQueueReport();
    var period = ModuleExtendedCDRs.$dateRangeSelector.attr('data-def-value');
    var defPeriod = [moment(), moment()];
    if (isDailyQueue || useCurrentRange) {
      var periods = ModuleExtendedCDRs.getStandardPeriods();
      defPeriod = ModuleExtendedCDRs.parseReportDateRange(ModuleExtendedCDRs.$dateRangeSelector.val()) || (isDailyQueue ? periods.cal_Yesterday : periods.cal_Today);
    } else if (period !== '' && period !== undefined) {
      if ($('#pDateRangeSelector').val() === period) {
        var _period$split = period.split(' - '),
          _period$split2 = _slicedToArray(_period$split, 2),
          startStr = _period$split2[0],
          endStr = _period$split2[1];
        defPeriod = [moment(startStr, 'DD/MM/YYYY'), moment(endStr, 'DD/MM/YYYY')];
      } else {
        var _periods2 = ModuleExtendedCDRs.getStandardPeriods();
        if (_periods2[period] !== undefined) {
          defPeriod = _periods2[period];
        }
      }
    }
    var options = {};
    options.ranges = _objectSpread(_objectSpread(_defineProperty(_defineProperty(_defineProperty({}, globalTranslate.repModuleExtendedCDRs_cdr_cal_Today, [moment(), moment()]), globalTranslate.repModuleExtendedCDRs_cdr_cal_Yesterday, [moment().subtract(1, 'days'), moment().subtract(1, 'days')]), globalTranslate.repModuleExtendedCDRs_cdr_cal_LastWeek, [moment().subtract(6, 'days'), moment()]), isDailyQueue ? _defineProperty({}, $('#DailyQueueResults-table-div').attr('data-week-label'), ModuleExtendedCDRs.getStandardPeriods().cal_PreviousCalendarWeek) : {}), {}, _defineProperty(_defineProperty(_defineProperty({}, globalTranslate.repModuleExtendedCDRs_cdr_cal_Last30Days, [moment().subtract(29, 'days'), moment()]), globalTranslate.repModuleExtendedCDRs_cdr_cal_ThisMonth, [moment().startOf('month'), moment().endOf('month')]), globalTranslate.repModuleExtendedCDRs_cdr_cal_LastMonth, [moment().subtract(1, 'month').startOf('month'), moment().subtract(1, 'month').endOf('month')]));
    options.alwaysShowCalendars = true;
    options.autoUpdateInput = true;
    options.linkedCalendars = true;
    options.maxDate = moment().endOf('month');
    options.locale = {
      format: 'DD/MM/YYYY',
      separator: ' - ',
      applyLabel: globalTranslate.cal_ApplyBtn,
      cancelLabel: globalTranslate.cal_CancelBtn,
      fromLabel: globalTranslate.cal_from,
      toLabel: globalTranslate.cal_to,
      customRangeLabel: globalTranslate.cal_CustomPeriod,
      daysOfWeek: SemanticLocalization.calendarText.days,
      monthNames: SemanticLocalization.calendarText.months,
      firstDay: 1
    };
    options.startDate = defPeriod[0];
    options.endDate = defPeriod[1];
    ModuleExtendedCDRs.$dateRangeSelector.daterangepicker(options, ModuleExtendedCDRs.cbDateRangeSelectorOnSelect);
    if (isDailyQueue || useCurrentRange) {
      ModuleExtendedCDRs.setReportDateRange(defPeriod);
    }
  },
  parseReportDateRange: function parseReportDateRange(value) {
    var parts = String(value || '').split(' - ');
    if (parts.length !== 2) {
      return null;
    }
    var dates = parts.map(function (part) {
      return moment(part, 'DD/MM/YYYY', true);
    });
    return dates[0].isValid() && dates[1].isValid() && !dates[1].isBefore(dates[0]) ? dates : null;
  },
  setReportDateRange: function setReportDateRange(_ref2) {
    var _ref3 = _slicedToArray(_ref2, 2),
      start = _ref3[0],
      end = _ref3[1];
    var $range = ModuleExtendedCDRs.$dateRangeSelector;
    var picker = $range.data('daterangepicker');
    if (picker) {
      picker.setStartDate(start);
      picker.setEndDate(end);
    }
    $range.attr({
      'data-start': start.format('YYYY/MM/DD'),
      'data-end': end.format('YYYY/MM/DD')
    });
    $range.val("".concat(start.format('DD/MM/YYYY'), " - ").concat(end.format('DD/MM/YYYY')));
  },
  /**
   * Handles the date range selector select event.
   * @param {moment.Moment} start - The start date.
   * @param {moment.Moment} end - The end date.
   * @param {string} label - The label.
   */
  cbDateRangeSelectorOnSelect: function cbDateRangeSelectorOnSelect(start, end, label) {
    ModuleExtendedCDRs.$dateRangeSelector.attr('data-start', start.format('YYYY/MM/DD'));
    ModuleExtendedCDRs.$dateRangeSelector.attr('data-end', moment(end.format('YYYYMMDD')).endOf('day').format('YYYY/MM/DD'));
    ModuleExtendedCDRs.$dateRangeSelector.val("".concat(start.format('DD/MM/YYYY'), " - ").concat(end.format('DD/MM/YYYY')));
    ModuleExtendedCDRs.applyFilter();
  },
  /**
   * Applies the filter to the data table (with debounce to prevent double calls).
   */
  hasSelectedConversationEmployee: function hasSelectedConversationEmployee() {
    var selected = String($('#additionalFilter').dropdown('get value') || '').split(/[,\s]+/);
    return selected.some(function (value) {
      return /^\d+$/.test(value);
    });
  },
  employeeConversationChanged: function employeeConversationChanged() {
    var $checkbox = $('#onlyEmployeeConversations');
    if ($checkbox.is(':checked') && !ModuleExtendedCDRs.hasSelectedConversationEmployee()) {
      $checkbox.prop('checked', false);
      window.alert($checkbox.attr('data-warning'));
      return;
    }
    ModuleExtendedCDRs.applyFilter();
  },
  updateEmployeeConversationControl: function updateEmployeeConversationControl() {
    if (!ModuleExtendedCDRs.hasSelectedConversationEmployee()) {
      $('#onlyEmployeeConversations').prop('checked', false);
    }
    $('#employeeConversationControl').toggle(!ModuleExtendedCDRs.isDailyQueueReport() && $('#currentReportNameID').val() !== 'CdrQueue');
  },
  applyFilter: function applyFilter() {
    if (ModuleExtendedCDRs.isDailyQueueReport()) {
      ModuleExtendedCDRs.cancelDailyQueueRequest();
    } else {
      ModuleExtendedCDRs.updateEmployeeConversationControl();
    }
    // Debounce: cancel previous timer and set new one
    if (ModuleExtendedCDRs.applyFilterTimer) {
      clearTimeout(ModuleExtendedCDRs.applyFilterTimer);
    }
    ModuleExtendedCDRs.applyFilterTimer = setTimeout(function () {
      ModuleExtendedCDRs.applyFilterInternal();
    }, 100);
  },
  /**
   * Internal filter application (called after debounce).
   */
  applyFilterInternal: function applyFilterInternal() {
    if (ModuleExtendedCDRs.isDailyQueueReport()) {
      ModuleExtendedCDRs.loadDailyQueueResults();
      return;
    }
    // Prevent concurrent execution
    if (ModuleExtendedCDRs.applyFilterRunning) {
      return;
    }
    ModuleExtendedCDRs.applyFilterRunning = true;
    // Flag will be reset in drawCallback after table is rendered

    var text = ModuleExtendedCDRs.getSearchText();
    listenedIDs = [];

    // Enable data loading for tables
    ModuleExtendedCDRs.tablesInitialized = true;
    var reportName = $('#currentReportNameID').val();
    if (reportName === ModuleExtendedCDRs.tableInitDataCallDetails.id) {
      if (ModuleExtendedCDRs.tableInitDataCallDetails.wasInit === false) {
        ModuleExtendedCDRs.$cdrTable.dataTable(ModuleExtendedCDRs.tableInitDataCallDetails.data);
        ModuleExtendedCDRs.tableInitDataCallDetails.wasInit = true;
        ModuleExtendedCDRs.$cdrTable.on('click', 'tr.negative', function (e) {
          var ids = $(e.target).attr('data-ids');
          if (ids !== undefined && ids !== '') {
            window.location = "".concat(globalRootUrl, "system-diagnostic/index/?filename=asterisk/verbose&filter=").concat(ids);
          }
        });
        // Add event listener for opening and closing details
        ModuleExtendedCDRs.$cdrTable.on('click', 'tr.detailed', function (e) {
          var ids = $(e.target).attr('data-ids');
          if (ids !== undefined && ids !== '') {
            window.location = "".concat(globalRootUrl, "system-diagnostic/index/?filename=asterisk/verbose&filter=").concat(ids);
            return;
          }
          var tr = $(e.target).closest('tr');
          var row = ModuleExtendedCDRs.$cdrTable.DataTable().row(tr);
          if (row.length === 0) {
            return;
          }
          ModuleExtendedCDRs.toggleCallRecords(tr, row.data());
        });
      }
      var table = ModuleExtendedCDRs.$cdrTable.DataTable();
      table.page.len(ModuleExtendedCDRs.calculatePageLength());
      table.search(text).draw();
    } else if (reportName === ModuleExtendedCDRs.tableInitDataOutgoingEmployeeCalls.id) {
      if (ModuleExtendedCDRs.tableInitDataOutgoingEmployeeCalls.wasInit === false) {
        ModuleExtendedCDRs.$outgoingEmployeeCalls.dataTable(ModuleExtendedCDRs.tableInitDataOutgoingEmployeeCalls.data);
        ModuleExtendedCDRs.tableInitDataOutgoingEmployeeCalls.wasInit = true;
      }
      var _table = ModuleExtendedCDRs.$outgoingEmployeeCalls.DataTable();
      _table.page.len(ModuleExtendedCDRs.calculatePageLength());
      _table.search(text).draw();
    } else if (reportName === ModuleExtendedCDRs.tableInitDataCdrQueue.id) {
      if (ModuleExtendedCDRs.tableInitDataCdrQueue.wasInit === false) {
        ModuleExtendedCDRs.$cdrQueueTable.dataTable(ModuleExtendedCDRs.tableInitDataCdrQueue.data);
        ModuleExtendedCDRs.tableInitDataCdrQueue.wasInit = true;
      }
      var _table2 = ModuleExtendedCDRs.$cdrQueueTable.DataTable();
      _table2.page.len(ModuleExtendedCDRs.calculatePageLength());
      _table2.search(text).draw();
    }
    ModuleExtendedCDRs.$globalSearch.closest('div').addClass('loading');
  },
  queueFilterValues: function queueFilterValues(values) {
    return String(values || '').split(/[,\s]+/).filter(function (value) {
      return /^queue_[a-zA-Z0-9_-]{1,100}$/.test(value);
    });
  },
  setDailyQueueState: function setDailyQueueState(state) {
    var $status = $('#dailyQueueStatus');
    $status.find('[data-state]').hide().filter("[data-state=\"".concat(state, "\"]")).show();
    $status.toggle(state !== 'results').toggleClass('negative', state === 'error');
    $('#dailyQueueResultsContent').toggle(state === 'results');
    // The file repeats the numbers on the screen, so there is nothing to export without them.
    $('#createPdfButton').toggleClass('disabled', state !== 'results');
    $('#dailyQueueExportError').hide();
  },
  cancelDailyQueueRequest: function cancelDailyQueueRequest() {
    var request = ModuleExtendedCDRs.dailyQueueRequest;
    ModuleExtendedCDRs.dailyQueueRequest = null;
    if (request) {
      request.abort();
    }
  },
  loadDailyQueueResults: function loadDailyQueueResults() {
    ModuleExtendedCDRs.cancelDailyQueueRequest();
    if (!ModuleExtendedCDRs.parseReportDateRange(ModuleExtendedCDRs.$dateRangeSelector.val())) {
      ModuleExtendedCDRs.setDailyQueueState('empty');
      return;
    }
    ModuleExtendedCDRs.setDailyQueueState('loading');
    var searchText = ModuleExtendedCDRs.getSearchText();
    var period = ModuleExtendedCDRs.$dateRangeSelector.val();
    // Reuse the queue-report action already allowed by the admin ACL.
    var request = $.ajax({
      url: "".concat(globalRootUrl).concat(idUrl, "/getCdrQueue"),
      type: 'POST',
      dataType: 'json',
      data: {
        reportNameID: ModuleExtendedCDRs.dailyQueueReportId,
        'search[value]': searchText
      }
    });
    ModuleExtendedCDRs.dailyQueueRequest = request;
    request.done(function (response) {
      if (ModuleExtendedCDRs.dailyQueueRequest === request) {
        // The journal must open the same selection the shown numbers were built from.
        ModuleExtendedCDRs.dailyQueueShown = {
          searchText: searchText,
          period: period
        };
        ModuleExtendedCDRs.renderDailyQueueResults(response);
      }
    }).fail(function () {
      if (ModuleExtendedCDRs.dailyQueueRequest === request) {
        ModuleExtendedCDRs.setDailyQueueState('error');
      }
    }).always(function () {
      if (ModuleExtendedCDRs.dailyQueueRequest === request) {
        ModuleExtendedCDRs.dailyQueueRequest = null;
      }
    });
  },
  renderDailyQueueResults: function renderDailyQueueResults(response) {
    var metrics = ModuleExtendedCDRs.dailyQueueSeries;
    var valid = function valid(values, length) {
      return Array.isArray(values) && values.length === length && values.every(function (value) {
        return Number.isFinite(value) && value >= 0;
      });
    };
    if (!response || response.error || !response.summary || !Number.isFinite(response.summary.received) || !response.hourly || !response.weekdays || !valid(response.weekdays.days, 7) || !metrics.every(function (metric) {
      return valid(response.hourly[metric], 24) && valid(response.weekdays[metric], 7);
    }) || typeof response.timeZone !== 'string') {
      ModuleExtendedCDRs.setDailyQueueState('error');
      return;
    }
    var summary = response.summary,
      hourly = response.hourly,
      timeZone = response.timeZone;
    var max = Math.max.apply(Math, _toConsumableArray(metrics.map(function (metric) {
      return Math.max.apply(Math, _toConsumableArray(hourly[metric]));
    })));
    if (summary.received === 0 && max === 0) {
      ModuleExtendedCDRs.setDailyQueueState('no-data');
      return;
    }
    $('#dailyQueueSummary td[data-metric]').each(function () {
      var $cell = $(this);
      var metric = $cell.attr('data-metric');
      var value = summary[metric];
      var isAverage = metric.indexOf('avg') === 0;
      if (!Number.isFinite(value) || value === 0 && !isAverage) {
        $cell.text(Number.isFinite(value) ? '0' : '—');
        return;
      }
      var label = ModuleExtendedCDRs.dailyQueueLabel(metric);
      var hint = globalTranslate.repModuleExtendedCDRs_DailyQueueResults_ShowCalls;
      $cell.empty().append($('<button>', {
        type: 'button',
        class: 'daily-queue-drill',
        title: hint,
        'aria-label': "".concat(label, ": ").concat(value.toLocaleString(), ". ").concat(hint)
      }).text(value.toLocaleString()).on('click', function () {
        return ModuleExtendedCDRs.openDailyQueueCalls(metric);
      }));
    });
    $('#dailyQueueTimeZone').text(timeZone);
    ModuleExtendedCDRs.dailyQueueResponse = response;
    ModuleExtendedCDRs.renderDailyQueueChart();
    ModuleExtendedCDRs.setDailyQueueState('results');
  },
  /**
   * Values of the chart and its table for the chosen distribution.
   * @param {string} mode - "hours" or "weekdays".
   * @returns {Object} Slots with a label and four values; null marks a weekday that is not in the period.
   */
  getDailyQueueSlots: function getDailyQueueSlots(mode) {
    var _ModuleExtendedCDRs$d = ModuleExtendedCDRs.dailyQueueResponse,
      hourly = _ModuleExtendedCDRs$d.hourly,
      weekdays = _ModuleExtendedCDRs$d.weekdays;
    var metrics = ModuleExtendedCDRs.dailyQueueSeries;
    if (mode === 'hours') {
      return hourly.received.map(function (count, hour) {
        var label = "".concat(hour < 10 ? '0' : '').concat(hour, ":00");
        var values = metrics.map(function (metric) {
          return hourly[metric][hour];
        });
        return {
          label: label,
          title: label,
          axis: hour % 6 === 0 || hour === 23 ? label : '',
          values: values,
          texts: values.map(function (value) {
            return value.toLocaleString();
          })
        };
      });
    }
    var names = ModuleExtendedCDRs.dailyQueueLabel('weekdays').split(',');
    var shortNames = ModuleExtendedCDRs.dailyQueueLabel('weekdaysShort').split(',');
    return weekdays.days.map(function (days, day) {
      var values = metrics.map(function (metric) {
        return days > 0 ? Math.round(10 * weekdays[metric][day] / days) / 10 : null;
      });
      return {
        label: names[day],
        axis: shortNames[day],
        title: days > 0 ? ModuleExtendedCDRs.dailyQueueLabel('weekdayDays').replace('%day%', names[day]).replace('%days%', days) : ModuleExtendedCDRs.dailyQueueLabel('weekdayMissing').replace('%day%', names[day]),
        values: values,
        texts: values.map(function (value, index) {
          if (value === null) {
            return '-';
          }
          return days === 1 ? value.toLocaleString() : ModuleExtendedCDRs.dailyQueueLabel('weekdayTotal').replace('%average%', value.toLocaleString()).replace('%total%', weekdays[metrics[index]][day].toLocaleString());
        })
      };
    });
  },
  /** Draws the chart and the table under it for the distribution chosen in the heading. */renderDailyQueueChart: function renderDailyQueueChart() {
    var metrics = ModuleExtendedCDRs.dailyQueueSeries;
    var weekdays = ModuleExtendedCDRs.dailyQueueResponse.weekdays;
    // A single day has nothing to compare; the choice is kept for longer periods.
    var severalDays = weekdays.days.reduce(function (sum, days) {
      return sum + days;
    }, 0) > 1;
    var mode = severalDays ? ModuleExtendedCDRs.dailyQueueChartMode : 'hours';
    var slots = ModuleExtendedCDRs.getDailyQueueSlots(mode);
    var scale = Math.max.apply(Math, _toConsumableArray(slots.map(function (slot) {
      return Math.max.apply(Math, _toConsumableArray(slot.values));
    }))) || 1;
    $('#dailyQueueChartHeading').toggleClass('daily-queue-single-mode', !severalDays);
    $('.daily-queue-mode').each(function () {
      $(this).attr('aria-pressed', String($(this).attr('data-chart-mode') === mode));
    }).filter('[data-chart-mode="weekdays"]').toggle(severalDays);
    $('#dailyQueueHourTableLabel').text(ModuleExtendedCDRs.dailyQueueLabel(mode === 'hours' ? 'hourlyTable' : 'weekdayTable'));
    $('#dailyQueueHourTableColumn').text(ModuleExtendedCDRs.dailyQueueLabel(mode === 'hours' ? 'hour' : 'weekdayColumn'));
    $('#dailyQueueHourMax').text(scale.toLocaleString());
    $('#dailyQueueAxis').empty().append(slots.map(function (slot, index) {
      return $('<span>').css('left', "".concat(100 * (index + 0.5) / slots.length, "%")).text(slot.axis);
    }));
    var $chart = $('#dailyQueueHourlyChart').attr('aria-label', ModuleExtendedCDRs.dailyQueueLabel(mode === 'hours' ? 'hourly' : 'weekday'));
    $chart.find('.daily-queue-lines')[0].setAttribute('viewBox', "0 0 ".concat(slots.length, " 100"));
    var $hourValue = $('#dailyQueueHourValue');
    var $buckets = $('#dailyQueueHourBuckets').empty();
    var $tableHead = $('#dailyQueueHourTableHead');
    $tableHead.children().slice(1).remove();
    var rows = metrics.map(function (metric) {
      return $("#dailyQueueHourTable [data-series=\"".concat(metric, "\"]"));
    });
    rows.forEach(function ($row) {
      return $row.children('td').remove();
    });
    var labels = rows.map(function ($row) {
      return $row.children('th').text().trim();
    });
    var legendValues = metrics.map(function (metric) {
      return $chart.find("[data-hour-value=\"".concat(metric, "\"]"));
    });
    metrics.slice(1).forEach(function (metric, index) {
      // The line breaks at a missing day; "h0" makes a lone point visible.
      var path = '';
      slots.forEach(function (slot, position) {
        var value = slot.values[index + 1];
        if (value !== null) {
          var continues = position > 0 && slots[position - 1].values[index + 1] !== null;
          path += "".concat(continues ? 'L' : 'M').concat(position + 0.5, ",").concat(100 - 100 * value / scale).concat(continues ? '' : 'h0');
        }
      });
      $chart.find("[data-series=\"".concat(metric, "\"]")).attr('d', path);
    });
    var buckets = [];
    var hovered = null;
    var updateHour = function updateHour() {
      var focused = buckets.find(function (bucket) {
        return bucket.element === document.activeElement;
      });
      var selected = hovered || focused;
      $buckets.children('.active').removeClass('active');
      if (selected) {
        $(selected.element).addClass('active');
      }
      $hourValue.text(selected ? selected.title : '');
      legendValues.forEach(function ($value, index) {
        return $value.text(selected ? selected.texts[index] : '');
      });
    };
    slots.forEach(function (_ref4, position) {
      var label = _ref4.label,
        title = _ref4.title,
        values = _ref4.values,
        texts = _ref4.texts;
      var hint = "".concat(title, " \u2014 ").concat(labels.map(function (name, index) {
        return "".concat(name, ": ").concat(texts[index]);
      }).join('; '));
      var $bucket = $('<button>', {
        type: 'button',
        class: 'daily-queue-bucket',
        'aria-label': hint,
        tabindex: position === 0 ? 0 : -1
      });
      $bucket.append($('<span>', {
        class: 'daily-queue-bar',
        'aria-hidden': 'true'
      }).css('height', "".concat(100 * (values[0] || 0) / scale, "%")));
      var bucket = {
        element: $bucket[0],
        title: title,
        texts: texts
      };
      buckets.push(bucket);
      $bucket.on('mouseenter', function () {
        hovered = bucket;
        updateHour();
      }).on('mouseleave', function () {
        hovered = null;
        updateHour();
      }).on('focus', function () {
        $buckets.children().attr('tabindex', -1);
        $bucket.attr('tabindex', 0);
        updateHour();
      }).on('blur', function () {
        return updateHour();
      }).on('click', function () {
        return bucket.element.focus();
      }).on('keydown', function (event) {
        var next = position;
        switch (event.key) {
          case 'ArrowLeft':
            next = Math.max(0, position - 1);
            break;
          case 'ArrowRight':
            next = Math.min(slots.length - 1, position + 1);
            break;
          case 'Home':
            next = 0;
            break;
          case 'End':
            next = slots.length - 1;
            break;
          default:
            return;
        }
        event.preventDefault();
        hovered = null;
        buckets[next].element.focus();
      });
      $buckets.append($bucket);
      $tableHead.append($('<th>', {
        scope: 'col',
        class: 'right aligned'
      }).text(label));
      // Zeros are shown as dashes so that busy hours and days stand out.
      rows.forEach(function ($row, index) {
        return $row.append($('<td>', {
          class: 'right aligned'
        }).text(values[index] ? values[index].toLocaleString() : '-'));
      });
    });
    updateHour();
  },
  dailyQueueLabel: function dailyQueueLabel(metric) {
    return globalTranslate["repModuleExtendedCDRs_DailyQueueResults_".concat(metric.charAt(0).toUpperCase()).concat(metric.slice(1))] || metric;
  },
  /** Detached audio elements keep playing, so stop them before their rows are removed. */stopDailyQueueAudio: function stopDailyQueueAudio() {
    $('#dailyQueueCallsTable audio').each(function (index, audio) {
      return audio.pause();
    });
  },
  /**
   * Opens the simplified call journal behind a summary number.
   * @param {string} metric - The summary metric.
   */
  openDailyQueueCalls: function openDailyQueueCalls(metric) {
    var _ModuleExtendedCDRs$d2 = ModuleExtendedCDRs.dailyQueueShown,
      searchText = _ModuleExtendedCDRs$d2.searchText,
      period = _ModuleExtendedCDRs$d2.period;
    ModuleExtendedCDRs.dailyQueueCallsQuery = {
      metric: metric,
      searchText: searchText
    };
    $('#dailyQueueCallsTitle').text(ModuleExtendedCDRs.dailyQueueLabel(metric));
    $('#dailyQueueCallsPeriod').text(period);
    $('#dailyQueueCallsCount').text('');
    $('#dailyQueueCallsExportError').hide();
    $('#dailyQueueCallsModal').modal({
      autofocus: false,
      onHidden: ModuleExtendedCDRs.stopDailyQueueAudio
    }).modal('show');
    var $table = $('#dailyQueueCallsTable');
    if ($.fn.DataTable.isDataTable($table)) {
      $table.DataTable().clear().page(0).draw();
      return;
    }
    $table.DataTable({
      serverSide: true,
      processing: true,
      searching: false,
      ordering: false,
      info: false,
      autoWidth: false,
      pageLength: 10,
      sDom: 'rtip',
      columnDefs: [{
        defaultContent: '-',
        targets: '_all'
      }],
      language: SemanticLocalization.dataTableLocalisation,
      ajax: function ajax(data, callback) {
        var query = ModuleExtendedCDRs.dailyQueueCallsQuery;
        var $error = $('#dailyQueueCallsError').hide();
        $('#dailyQueueCallsCount').text('');
        $.ajax({
          url: "".concat(globalRootUrl).concat(idUrl, "/getCdrQueue"),
          type: 'POST',
          dataType: 'json',
          data: {
            reportNameID: ModuleExtendedCDRs.dailyQueueReportId,
            metric: query.metric,
            draw: data.draw,
            start: data.start,
            length: data.length,
            'search[value]': query.searchText
          }
        }).done(function (json) {
          if (ModuleExtendedCDRs.dailyQueueCallsQuery !== query) {
            return;
          }
          if (!json || json.error || !Array.isArray(json.data)) {
            $error.show();
            callback({
              draw: data.draw,
              data: [],
              recordsTotal: 0,
              recordsFiltered: 0
            });
            return;
          }
          // The full journal may hold the same calls: keep row ids unique.
          json.data.forEach(function (row) {
            row.DT_RowId = "dq-".concat(row.DT_RowId);
          });
          // Only "received" counts queue entries, every other number counts calls.
          var countText = query.metric === 'received' ? globalTranslate.repModuleExtendedCDRs_DailyQueueResults_CallsCount : globalTranslate.repModuleExtendedCDRs_DailyQueueResults_CallsOnlyCount;
          $('#dailyQueueCallsCount').text(countText.replace('%entries%', json.entries.toLocaleString()).replace('%calls%', json.recordsTotal.toLocaleString()));
          ModuleExtendedCDRs.dailyQueueCallsTotal = json.recordsTotal;
          callback(json);
        }).fail(function () {
          if (ModuleExtendedCDRs.dailyQueueCallsQuery === query) {
            $error.show();
            callback({
              draw: data.draw,
              data: [],
              recordsTotal: 0,
              recordsFiltered: 0
            });
          }
        });
      },
      createdRow: function createdRow(row, data) {
        ModuleExtendedCDRs.tableInitDataCallDetails.data.createdRow(row, data);
        // The link to the Asterisk log belongs to the full journal.
        $('i[data-ids]', row).remove();
        $('td', row).eq(7).text(ModuleExtendedCDRs.dailyQueueLabel(data.outcome));
      },
      preDrawCallback: ModuleExtendedCDRs.stopDailyQueueAudio,
      drawCallback: function drawCallback() {
        Extensions.updatePhonesRepresent('need-update');
        $('#dailyQueueCallsModal').modal('refresh');
      }
    });
    $table.on('click', 'tbody > tr[id^="dq-"]:not([data-row-id])', function (event) {
      var tr = $(event.currentTarget);
      var rowData = $table.DataTable().row(tr).data();
      if (rowData) {
        ModuleExtendedCDRs.toggleCallRecords(tr, rowData, 'dq-');
      }
    });
  },
  getSearchText: function getSearchText() {
    var retStandardPeriod = arguments.length > 0 && arguments[0] !== undefined ? arguments[0] : false;
    var disableGlobalSearch = arguments.length > 1 && arguments[1] !== undefined ? arguments[1] : false;
    var isDailyQueue = ModuleExtendedCDRs.isDailyQueueReport();
    var currentDateRange = ModuleExtendedCDRs.$dateRangeSelector.val();
    var dateRangeSelector = retStandardPeriod && !isDailyQueue ? '' : currentDateRange;
    if (retStandardPeriod) {
      var periods = ModuleExtendedCDRs.getStandardPeriods();
      $.each(periods, function (index, value) {
        if (!isDailyQueue && index === 'cal_PreviousCalendarWeek') {
          return;
        }
        if (currentDateRange === "".concat(value[0].format('DD/MM/YYYY'), " - ").concat(value[1].format('DD/MM/YYYY'))) {
          dateRangeSelector = index;
        }
      });
    }
    if (isDailyQueue) {
      return JSON.stringify({
        dateRangeSelector: dateRangeSelector,
        additionalFilter: ModuleExtendedCDRs.queueFilterValues($('#dailyQueueFilter').dropdown('get value')).join(' '),
        excludeShortCalls: $('#excludeShortCalls').is(':checked')
      });
    }
    var reportNameID = $('#currentReportNameID').val();
    var currentVariantId = $('#currentVariantId').val();
    var minBilSec = $('#currentMinBillSec').val() || 0;
    var minBilSecComp = $('#currentMinBillSecComp').dropdown('get value') || $('#currentMinBillSecComp').attr('data-value') || '>';
    var filter = {
      dateRangeSelector: dateRangeSelector,
      minBilSec: minBilSec,
      minBilSecComp: minBilSecComp,
      globalSearch: ModuleExtendedCDRs.$globalSearch.val(),
      typeCall: $('#typeCall a.item.active').attr('data-tab'),
      additionalFilter: $('#additionalFilter').dropdown('get value').replace(/,/g, ' '),
      onlyEmployeeConversations: $('#onlyEmployeeConversations').is(':checked') && reportNameID !== 'CdrQueue'
    };
    if (disableGlobalSearch === true) {
      filter.globalSearch = '';
    }
    return JSON.stringify(filter);
  },
  getStandardPeriods: function getStandardPeriods() {
    return {
      'cal_Today': [moment(), moment()],
      'cal_Yesterday': [moment().subtract(1, 'days'), moment().subtract(1, 'days')],
      'cal_LastWeek': [moment().subtract(6, 'days'), moment()],
      'cal_PreviousCalendarWeek': [moment().subtract(1, 'week').startOf('isoWeek'), moment().subtract(1, 'week').endOf('isoWeek')],
      'cal_Last30Days': [moment().subtract(29, 'days'), moment()],
      'cal_ThisMonth': [moment().startOf('month'), moment().endOf('month')],
      'cal_LastMonth': [moment().subtract(1, 'month').startOf('month'), moment().subtract(1, 'month').endOf('month')]
    };
  },
  saveSearchSettings: function saveSearchSettings() {
    var search = ModuleExtendedCDRs.getSearchText(true, true);
    var currentVariantId = $('#currentVariantId').val();
    var reportId = $('#currentReportNameID').val();
    var variantName = '';
    var minBillSec = $('#currentMinBillSec').val() || 0;
    var minBillSecComp = $('#currentMinBillSecComp').dropdown('get value') || $('#currentMinBillSecComp').attr('data-value') || '>';
    var data = {
      'search[value]': search,
      'reportNameID': reportId,
      'variantId': currentVariantId,
      'variantName': variantName,
      'minBillSec': minBillSec,
      'minBillSecComp': minBillSecComp
    };
    if (currentVariantId !== '') {
      var parent = $("a[data-variant-id=\"".concat(currentVariantId, "\"][data-report-id=\"").concat(reportId, "\"]"));
      data.variantName = parent.find('div.title').text().trim();
      if (reportId !== ModuleExtendedCDRs.dailyQueueReportId) {
        data.sendingScheduledReport = parent.attr('data-sending-scheduled-report').trim();
        data.dateMonth = parent.attr('data-date-month').trim();
        data.day = parent.attr('data-day').trim();
        data.time = parent.attr('data-time').trim();
        data.email = parent.attr('data-email').trim();
      }
    }
    $.ajax({
      url: "".concat(globalRootUrl).concat(idUrl, "/saveSearchSettings"),
      type: 'POST',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
        'X-Requested-With': 'XMLHttpRequest'
      },
      data: data,
      success: function success(response) {
        if (currentVariantId === '') {
          $("#".concat($('#currentReportNameID').val())).attr('data-search-text', encodeURIComponent(search));
          $("#".concat($('#currentReportNameID').val())).attr('data-min-bill-sec', minBillSec);
          $("#".concat($('#currentReportNameID').val())).attr('data-min-bill-sec-comp', minBillSecComp);
        } else {
          $("a[data-variant-id=\"".concat(currentVariantId, "\"][data-report-id=\"").concat(reportId, "\"]")).attr('data-search-text', encodeURIComponent(search));
          $("a[data-variant-id=\"".concat(currentVariantId, "\"][data-report-id=\"").concat(reportId, "\"]")).attr('data-min-bill-sec', minBillSec);
          $("a[data-variant-id=\"".concat(currentVariantId, "\"][data-report-id=\"").concat(reportId, "\"]")).attr('data-min-bill-sec-comp', minBillSecComp);
        }
      },
      error: function error(xhr, status, _error8) {
        console.error(_error8);
      }
    });
  },
  getReportTitle: function getReportTitle() {
    var reportNameID = $('#currentReportNameID').val();
    var currentVariantId = $('#currentVariantId').val();
    if (currentVariantId === '') {
      return $("#".concat(reportNameID, " div.content")).text().trim();
    }
    return $("a[data-variant-id=\"".concat(currentVariantId, "\"][data-report-id=\"").concat(reportNameID, "\"] div.title")).text().trim();
  },
  /**
   * Exports the numbers on the screen, or all calls behind one of them.
   * @param {jQuery} $button - The pressed button.
   * @param {string} type - "pdf" or "xlsx".
   * @param {string} metric - The summary metric; empty for the report itself.
   */
  exportDailyQueue: function exportDailyQueue($button, type) {
    var metric = arguments.length > 2 && arguments[2] !== undefined ? arguments[2] : '';
    var $error = metric === '' ? $('#dailyQueueExportError') : $('#dailyQueueCallsExportError');
    var showError = function showError(key) {
      return $error.text(globalTranslate["repModuleExtendedCDRs_DailyQueueResults_".concat(key)]).show();
    };
    $error.hide();
    if ($button.hasClass('loading') || $button.hasClass('disabled')) {
      return;
    }
    if (metric !== '' && type === 'pdf' && ModuleExtendedCDRs.dailyQueueCallsTotal > ModuleExtendedCDRs.dailyQueuePdfMaxCalls) {
      showError('ExportPdfLimit');
      return;
    }
    var params = {
      reportNameID: ModuleExtendedCDRs.dailyQueueReportId,
      type: type,
      search: ModuleExtendedCDRs.dailyQueueShown.searchText,
      title: ModuleExtendedCDRs.getReportTitle()
    };
    if (metric !== '') {
      params.metric = metric;
    }
    $button.addClass('loading');
    ModuleExtendedCDRs.authenticatedDownload("".concat(window.location.origin, "/pbxcore/api/modules/").concat(className, "/exportHistory?").concat($.param(params)), "queue-results.".concat(type)).then(function (success) {
      $button.removeClass('loading');
      if (!success) {
        showError('ExportError');
      }
    });
  },
  startCreateExcelPDF: function startCreateExcelPDF(type) {
    var reportNameID = $('#currentReportNameID').val();
    var title = ModuleExtendedCDRs.getReportTitle();
    var encodedSearch = encodeURIComponent(ModuleExtendedCDRs.getSearchText());
    var url = "".concat(window.location.origin, "/pbxcore/api/modules/").concat(className, "/exportHistory?reportNameID=").concat(reportNameID, "&type=").concat(type, "&search=").concat(encodedSearch, "&title=") + encodeURIComponent(title);
    ModuleExtendedCDRs.authenticatedDownload(url, "report.".concat(type));
  },
  /**
   * Downloads a protected PBXCore response with the current access token.
   * Session credentials remain enabled for MikoPBX versions predating JWT authentication.
   *
   * @param {string} url
   * @param {string} fallbackFilename
   * @returns {Promise<boolean>} Whether the file was received.
   */
  authenticatedDownload: function authenticatedDownload(url) {
    var fallbackFilename = arguments.length > 1 && arguments[1] !== undefined ? arguments[1] : 'download';
    var headers = {};
    if (typeof TokenManager !== 'undefined' && TokenManager.accessToken) {
      headers.Authorization = "Bearer ".concat(TokenManager.accessToken);
    }
    return fetch(url, {
      method: 'GET',
      headers: headers,
      credentials: 'same-origin'
    }).then(function (response) {
      if (!response.ok) {
        throw new Error("Download failed with HTTP ".concat(response.status));
      }
      var filename = fallbackFilename;
      var disposition = response.headers.get('Content-Disposition');
      if (disposition) {
        var encodedName = disposition.match(/filename\*=UTF-8''([^;]+)/i);
        var quotedName = disposition.match(/filename="?([^";]+)"?/i);
        if (encodedName) {
          try {
            filename = decodeURIComponent(encodedName[1]);
          } catch (error) {
            console.warn('Unable to decode download filename', error);
          }
        } else if (quotedName) {
          filename = quotedName[1];
        }
      }
      return response.blob().then(function (blob) {
        return {
          blob: blob,
          filename: filename
        };
      });
    }).then(function (_ref5) {
      var blob = _ref5.blob,
        filename = _ref5.filename;
      var blobUrl = URL.createObjectURL(blob);
      var link = document.createElement('a');
      link.href = blobUrl;
      link.download = filename;
      document.body.appendChild(link);
      link.click();
      link.remove();
      URL.revokeObjectURL(blobUrl);
      return true;
    }).catch(function (error) {
      console.error('Authenticated download failed', error);
      return false;
    });
  },
  archiveRequest: null,
  archiveText: function archiveText(key) {
    return globalTranslate['repModuleExtendedCDRs_Archive' + key] || {
      Preparing: 'Preparing recording archive…',
      Queued: 'Waiting to prepare archive…',
      Progress: 'Preparing archive: {done} of {total} recordings',
      Started: 'Archive handed to the browser for download.',
      Missing: 'Archive handed to the browser. Unavailable recordings: {missing}.',
      Error: 'Could not prepare the archive. Please try again.',
      Empty: 'No available recordings match the selected filters.',
      Large: 'Too many recordings. Select a shorter period.',
      Expired: 'Archive expired. Click download to prepare it again.',
      Auth: 'Session expired or access denied. Refresh the page.'
    }[key];
  },
  archiveMessage: function archiveMessage(text) {
    var failed = arguments.length > 1 && arguments[1] !== undefined ? arguments[1] : false;
    $('#recordingArchiveStatus').show().toggleClass('negative', failed).text(text);
  },
  archiveApi: function archiveApi(action, search) {
    var headers = {};
    if (typeof TokenManager !== 'undefined' && TokenManager.accessToken) {
      headers.Authorization = "Bearer ".concat(TokenManager.accessToken);
    }
    var options = {
      headers: headers,
      credentials: 'same-origin',
      cache: 'no-store'
    };
    if (search !== undefined) {
      options.method = 'POST';
      headers['Content-Type'] = 'application/x-www-form-urlencoded';
      options.body = 'search=' + encodeURIComponent(search);
    }
    return fetch("".concat(window.location.origin, "/pbxcore/api/modules/").concat(className, "/").concat(action), options).then(function (response) {
      if (response.status === 401 || response.status === 403) throw new Error('archive_auth');
      return response.json().then(function (data) {
        if (!response.ok) throw new Error(data.error || 'archive_build_failed');
        return data;
      });
    });
  },
  startRecordingArchive: function startRecordingArchive() {
    var _this = this;
    if (this.archiveRequest) return this.archiveRequest;
    var $button = $('#downloadRecords');
    $button.prop('disabled', true).addClass('loading').attr('aria-busy', 'true');
    this.archiveMessage(this.archiveText('Preparing'));
    var started = Date.now();
    var _poll = function poll(job) {
      if (job.state === 'ready') {
        _this.transferRecordingArchive(job);
        // Tell the user how many recordings of the selection could not be packed
        // (deleted from the PBX, or not available from external storage).
        if (job.missing > 0) {
          _this.archiveMessage(_this.archiveText('Missing').replace('{missing}', job.missing), true);
        } else {
          _this.archiveMessage(_this.archiveText('Started'));
        }
        // Keep a cached response from turning a double click into two native transfers.
        return new Promise(function (resolve) {
          return setTimeout(resolve, 1000);
        });
      }
      if (job.state === 'failed') throw new Error(job.error || 'archive_build_failed');
      if (Date.now() - started > 245 * 60 * 1000) throw new Error('archive_worker_stopped');
      _this.archiveMessage(job.state === 'queued' ? _this.archiveText('Queued') : job.total > 0 ? _this.archiveText('Progress').replace('{done}', job.completed).replace('{total}', job.total) : _this.archiveText('Preparing'));
      return new Promise(function (resolve) {
        return setTimeout(resolve, 1500);
      }).then(function () {
        return _this.archiveApi('archiveStatus?id=' + encodeURIComponent(job.id));
      }).then(_poll);
    };
    var reset = function reset() {
      _this.archiveRequest = null;
      $button.prop('disabled', false).removeClass('loading').attr('aria-busy', 'false');
    };
    // Reserve synchronously, before any request or repeated click can run.
    this.archiveRequest = Promise.resolve().then(function () {
      return _this.archiveApi('archiveJobs', _this.getSearchText());
    }).then(_poll).catch(function (error) {
      var key = {
        archive_has_no_valid_entries: 'Empty',
        archive_too_large: 'Large',
        archive_expired: 'Expired',
        archive_auth: 'Auth'
      }[error.message] || 'Error';
      _this.archiveMessage(_this.archiveText(key), true);
    }).then(reset, reset);
    return this.archiveRequest;
  },
  transferRecordingArchive: function transferRecordingArchive(job) {
    var _this2 = this;
    var frame = document.getElementById('recordingArchiveDownload');
    if (!frame) {
      frame = document.createElement('iframe');
      frame.id = frame.name = 'recordingArchiveDownload';
      frame.hidden = true;
      frame.onload = function () {
        if (frame.contentDocument && frame.contentDocument.body && frame.contentDocument.body.textContent.trim()) {
          _this2.archiveMessage(_this2.archiveText('Error'), true);
        }
      };
      document.body.appendChild(frame);
    }
    var form = document.createElement('form');
    form.method = 'POST';
    form.action = "".concat(window.location.origin, "/pbxcore/api/modules/").concat(className, "/archiveFile");
    form.target = frame.name;
    form.hidden = true;
    ['id', 'ticket'].forEach(function (name) {
      var input = document.createElement('input');
      input.type = 'hidden';
      input.name = name;
      input.value = job[name];
      form.appendChild(input);
    });
    document.body.appendChild(form);
    form.submit();
    form.remove();
  },
  getMaxWidth: function getMaxWidth(data, key) {
    // Получаем максимальную длину содержимого в столбце
    var maxLength = key.length; // начинаем с длины заголовка
    data.forEach(function (row) {
      var length = (row[key] || '').toString().length;
      if (length > maxLength) maxLength = length;
    });
    return maxLength;
  },
  startDownload: function startDownload() {
    return ModuleExtendedCDRs.startRecordingArchive();
  },
  startDownloadHistory: function startDownloadHistory() {
    var startTime = ModuleExtendedCDRs.$dateRangeSelector.attr('data-start');
    var endTime = ModuleExtendedCDRs.$dateRangeSelector.attr('data-end');
    if (startTime === undefined) {
      startTime = moment().format('YYYY-MM-DD');
      endTime = moment().endOf('day').format('YYYY-MM-DD HH:mm:ss');
    }
    var typeRec = 'inner';
    if ($('#allRecord').checkbox('is checked')) {
      typeRec = 'all';
    } else if ($('#outRecord').checkbox('is checked')) {
      typeRec = 'out';
    }
    var numbers = ModuleExtendedCDRs.$globalSearch.val();
    window.open('/pbxcore/api/modules/' + className + '/downloads-history?start=' + startTime + '&end=' + endTime + "&numbers=" + encodeURIComponent(numbers) + "&type=" + typeRec, '_blank');
  },
  /**
   * Подготавливает список выбора
   * @param selected
   * @returns {[]}
   */
  makeDropdownList: function makeDropdownList(selectType, selected) {
    var values = [{
      name: ' --- ',
      value: '',
      selected: '' === selected
    }];
    $('#' + selectType + ' option').each(function (index, obj) {
      values.push({
        name: obj.text,
        value: obj.value,
        selected: selected === obj.value
      });
    });
    return values;
  },
  /**
   * Обработка изменения группы в списке
   */
  changeGroupInList: function changeGroupInList(value, text, choice) {
    var tdInput = $(choice).closest('td').find('input');
    tdInput.attr('data-value', value);
    tdInput.attr('value', value);
    var currentRowId = $(choice).closest('tr').attr('id');
    var tableName = $(choice).closest('table').attr('id').replace('-table', '');
    if (currentRowId !== undefined && tableName !== undefined) {
      window[className].sendChangesToServer(tableName, currentRowId);
    }
  },
  /**
   * Send command to restart module workers after data changes,
   * Also we can do it on TemplateConf->modelsEventChangeData method
   */
  applyConfigurationChanges: function applyConfigurationChanges() {
    window[className].changeStatus('Updating');
    $.api({
      url: "".concat(Config.pbxUrl, "/pbxcore/api/modules/") + className + "/reload",
      on: 'now',
      successTest: function successTest(response) {
        // test whether a JSON response is valid
        return Object.keys(response).length > 0 && response.result === true;
      },
      onSuccess: function onSuccess() {
        window[className].changeStatus('Connected');
      },
      onFailure: function onFailure() {
        window[className].changeStatus('Disconnected');
      }
    });
  },
  /**
   * We can modify some data before form send
   * @param settings
   * @returns {*}
   */
  cbBeforeSendForm: function cbBeforeSendForm(settings) {
    var result = settings;
    result.data = window[className].$formObj.form('get values');
    return result;
  },
  /**
   * Some actions after forms send
   */
  cbAfterSendForm: function cbAfterSendForm() {
    window[className].applyConfigurationChanges();
  },
  /**
   * Initialize form parameters
   */
  initializeForm: function initializeForm() {
    Form.$formObj = window[className].$formObj;
    Form.url = "".concat(globalRootUrl).concat(idUrl, "/save");
    Form.validateRules = window[className].validateRules;
    Form.cbBeforeSendForm = window[className].cbBeforeSendForm;
    Form.cbAfterSendForm = window[className].cbAfterSendForm;
    Form.initialize();
  },
  /**
   * Update the module state on form label
   * @param status
   */
  changeStatus: function changeStatus(status) {
    switch (status) {
      case 'Connected':
        window[className].$moduleStatus.removeClass('grey').removeClass('red').addClass('green');
        window[className].$moduleStatus.html(globalTranslate.module_export_recordsConnected);
        break;
      case 'Disconnected':
        window[className].$moduleStatus.removeClass('green').removeClass('red').addClass('grey');
        window[className].$moduleStatus.html(globalTranslate.module_export_recordsDisconnected);
        break;
      case 'Updating':
        window[className].$moduleStatus.removeClass('green').removeClass('red').addClass('grey');
        window[className].$moduleStatus.html("<i class=\"spinner loading icon\"></i>".concat(globalTranslate.module_export_recordsUpdateStatus));
        break;
      default:
        window[className].$moduleStatus.removeClass('green').removeClass('red').addClass('grey');
        window[className].$moduleStatus.html(globalTranslate.module_export_recordsDisconnected);
        break;
    }
  }
};
$(document).ready(function () {
  window[className].initialize();
});
//# sourceMappingURL=module-export-records-index.js.map
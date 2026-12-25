/*
 * Copyright (C) MIKO LLC - All Rights Reserved
 * Unauthorized copying of this file, via any medium is strictly prohibited
 * Proprietary and confidential
 * Written by Nikolay Beketov, 11 2018
 *
 */
const idUrl     = 'module-extended-c-d-rs';
const idForm    = 'module-extended-cdr-form';
const className = 'ModuleExtendedCDRs';
const inputClassName = 'mikopbx-module-input';
let listenedIDs = [];

/* global globalRootUrl, globalTranslate, Form, Config, $ */
const ModuleExtendedCDRs = {
	$formObj: $('#'+idForm),
	$checkBoxes: $('#'+idForm+' .ui.checkbox'),
	$dropDowns: $('#'+idForm+' .ui.dropdown'),
	saveTableAJAXUrl: globalRootUrl + idUrl + "/saveTableData",
	deleteRecordAJAXUrl: globalRootUrl + idUrl + "/delete",
	$disabilityFields: $('#'+idForm+'  .disability'),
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
				search: '',
			},
			serverSide: true,
			processing: true,
			info: false,
			columnDefs: [
				{ defaultContent: "",  targets: "_all"},
			],
			ajax: function(data, callback, settings) {
				if (data.search.value === '' ||
					!ModuleExtendedCDRs.tablesInitialized || $('#currentReportNameID').val() !== 'OutgoingEmployeeCalls') {
					// Skip initial load
					callback({ data: [], recordsTotal: 0, recordsFiltered: 0 });
					return;
				}
				$.ajax({
					url: `${globalRootUrl}${idUrl}/getOutgoingEmployeeCalls`,
					type: 'POST',
					data: data,
					success: function(json) {
						callback(json);
					},
					error: function(xhr, status, error) {
						console.error('getOutgoingEmployeeCalls error:', status, error);
						callback({ data: [], recordsTotal: 0, recordsFiltered: 0 });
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
			createdRow(row, data) {
				$('td', row).eq(0).html(data.callerId);
				$('td', row).eq(1).html(data.number).addClass('active');
				$('td', row).eq(2).html(data.billHourCalls);
				$('td', row).eq(3).html(data.billMinCalls);
				$('td', row).eq(4).html(data.billSecCalls);
				$('td', row).eq(5).html(data.countCalls);
			},
			drawCallback(settings) {
				ModuleExtendedCDRs.$globalSearch.closest('div').removeClass('loading');
				ModuleExtendedCDRs.applyFilterRunning = false;
			},
			language: SemanticLocalization.dataTableLocalisation,
			ordering: false,
		}
	},
	tableInitDataCallDetails: {
		 wasInit: false,
		 id: 'CallDetails',
		 data: {
			search: {
				search: '',
			},
			serverSide: true,
			processing: true,
			info: false,
			columnDefs: [
				{defaultContent: "-", targets: "_all"},
			],
			ajax: function(data, callback, settings) {
				if (data.search.value === '' ||
					!ModuleExtendedCDRs.tablesInitialized || $('#currentReportNameID').val() !== ModuleExtendedCDRs.tableInitDataCallDetails.id) {
					// Skip initial load
					callback({ data: [], recordsTotal: 0, recordsFiltered: 0 });
					return;
				}
				$.ajax({
					url: `${globalRootUrl}${idUrl}/getHistory`,
					type: 'POST',
					data: data,
					success: function(json) {
						$('a.item[data-tab="all-calls"] b').html(': '+json.recordsFiltered)
						$('a.item[data-tab="incoming-calls"] b').html(': '+json.recordsIncoming)

						let recordsMissed = json.recordsMissed;
						if(json.recordsMissedPercent !== 0){
							recordsMissed = json.recordsMissed + ' (' +json.recordsMissedPercent+ '%)';
						}

						$('a.item[data-tab="missed-calls"] b').html(': '+recordsMissed)
						$('a.item[data-tab="outgoing-calls"] b').html(': '+json.recordsOutgoing)

						let typeCall = $('#typeCall a.item.active').attr('data-tab');
						if(typeCall === 'incoming-calls'){
							json.recordsFiltered = json.recordsIncoming;
						}else if(typeCall === 'missed-calls'){
							json.recordsFiltered = json.recordsMissed;
						}else if(typeCall === 'outgoing-calls'){
							json.recordsFiltered = json.recordsOutgoing;
						}
						callback(json);
					},
					error: function(xhr, status, error) {
						console.error('getHistory error:', status, error);
						callback({ data: [], recordsTotal: 0, recordsFiltered: 0 });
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
			createdRow(row, data) {
				let detailedIcon = '';
				if (data.DT_RowClass.indexOf("detailed") >= 0) {
					detailedIcon = '<i class="icon caret down"></i>';
				}
				data.typeCall = `${data.typeCall}`;
				if(data.typeCall === '1'){
					$('td', row).eq(0).html('<i class="custom-outgoing-icon-15x15"></i>'+detailedIcon);
				}else if(data.typeCall === '2'){
					$('td', row).eq(0).html('<i class="custom-incoming-icon-15x15"></i>'+detailedIcon);
				}else if(data.typeCall === '3'){
					$('td', row).eq(0).html('<i class="custom-missed-icon-15x15"></i>'+detailedIcon);
				}else{
					$('td', row).eq(0).html(''+detailedIcon);
				}

				$('td', row).eq(1).html(data[0]).addClass('right aligned');
				$('td', row).eq(2)
					.html(data[1])
					.attr('data-phone',data[1])
					.addClass('need-update').addClass('right aligned');
				$('td', row).eq(3)
					.html(data[2])
					.attr('data-phone',data[2])
					.addClass('need-update');

				let duration = data[3];
				if (data.ids !== '') {
					duration += '<i data-ids="' + data.ids + '" class="file alternate outline icon">';
				}

				let lineText = data.line;
				if(data.did !== ""){
					lineText = `${data.line} <a class="ui mini basic label">${data.did}</a>`;
				}
				$('td', row).eq(4).html(lineText).addClass('right aligned');

				$('td', row).eq(5).html(data.waitTime).addClass('right aligned');
				$('td', row).eq(6).html(duration).addClass('right aligned');
				$('td', row).eq(7).html(data.stateCall).addClass('right aligned');
			},

			/**
			 * Draw event - fired once the table has completed a draw.
			 */
			drawCallback(settings) {
				Extensions.updatePhonesRepresent('need-update');
				listenedIDs.forEach(function(id) {
					let element = $(`[id="${id}"]`);
					if (element.length) {
						element.removeClass('warning').addClass('positive');
					}
				});
				ModuleExtendedCDRs.$globalSearch.closest('div').removeClass('loading');
				ModuleExtendedCDRs.applyFilterRunning = false;
			},
			language: SemanticLocalization.dataTableLocalisation,
			ordering: false,
		}
	},
	tableInitDataCdrQueue: {
		wasInit: false,
		id: 'CdrQueue',
		data: {
			search: {
				search: '',
			},
			serverSide: true,
			processing: true,
			info: false,
			columnDefs: [
				{ defaultContent: "",  targets: "_all"},
			],
			ajax: function(data, callback, settings) {
				if (data.search.value === '' ||
					!ModuleExtendedCDRs.tablesInitialized || $('#currentReportNameID').val() !== 'CdrQueue') {
					// Skip initial load
					callback({ data: [], recordsTotal: 0, recordsFiltered: 0 });
					return;
				}
				$.ajax({
					url: `${globalRootUrl}${idUrl}/getCdrQueue`,
					type: 'POST',
					data: data,
					success: function(json) {
						callback(json);
					},
					error: function(xhr, status, error) {
						console.error('getCdrQueue error:', status, error);
						callback({ data: [], recordsTotal: 0, recordsFiltered: 0 });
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
		createdRow(row, data) {
			$(row).attr('data-queue', data.queueId);
			$(row).attr('data-date', data.date);
			
			// Format date for display and URL
			let dateForUrl = '';
			if (data.date) {
				const dateParts = data.date.split('-');
				if (dateParts.length === 3) {
					dateForUrl = `${dateParts[2]}/${dateParts[1]}/${dateParts[0]}`;
				}
			}
			
			// Create detail button
			let dateHtml = data.date;
			if (dateForUrl && data.queueId) {
				const detailUrl = `${globalRootUrl}module-extended-c-d-rs/index/?reportNameID=CallDetails&dateRangeSelector=${encodeURIComponent(dateForUrl + ' - ' + dateForUrl)}&queue=${encodeURIComponent(data.queueId)}`;
				dateHtml = `${data.date} <i class="external alternate icon link" style="cursor: pointer; margin-left: 5px;" onclick="window.open('${detailUrl}', '_blank')" title="Open details"></i>`;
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
			drawCallback(settings) {
				ModuleExtendedCDRs.$globalSearch.closest('div').removeClass('loading');
				ModuleExtendedCDRs.applyFilterRunning = false;
			},
			language: SemanticLocalization.dataTableLocalisation,
			ordering: false,
		}
	},

	/**
	 * Field validation rules
	 * https://semantic-ui.com/behaviors/form.html
	 */
	validateRules: {
	},
	/**
	 * Field validation rules
	 * https://semantic-ui.com/behaviors/form.html
	 */
	validateVariantRules: {
		title: {
			identifier: 'title',
			rules: [
				{
					type   : 'empty',
					prompt : globalTranslate.repModuleExtendedCDRs_Form_titleReportError
				}
			]
		},
		minBillSec: {
			identifier: 'minBillSec',
			rules: [
				{
					type   : 'integer[0..1000]',
					prompt : globalTranslate.repModuleExtendedCDRs_Form_titleReportError
				}
			]
		},
		dateMonth: {
			identifier: 'dateMonth',
			rules: [
				{
					type   : 'integer[1..31]',
					prompt : globalTranslate.repModuleExtendedCDRs_Form_DateMonthError
				}
			]
		},
		day: {
			identifier: 'day',
			rules: [
				{
					type   : 'regExp[/^((([1-7])(,[1-7])*)|(([1-7])-([1-7])(/([1-7]))?)|(\\*\\/[1-7]))$/]',
					prompt : globalTranslate.repModuleExtendedCDRs_Form_DayError
				}
			]
		},
		time: {
			identifier: 'time',
			rules: [
				{
					type   : 'regExp[/^(0[0-9]|1[0-9]|2[0-3]):([0-5][0-9])$/]',
					prompt : globalTranslate.repModuleExtendedCDRs_Form_TimeError
				}
			]
		},
		email: {
			identifier: 'email',
			rules: [
				{
					type   : 'regExp[/^\\s*([a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\\.[a-zA-Z]{2,})(\\s+[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\\.[a-zA-Z]{2,})*\\s*$/]',
					prompt : globalTranslate.repModuleExtendedCDRs_Form_EmailError
				}
			]
		}
	},
	/**
	 * Process URL parameters for filtering
	 */
	processUrlParameters() {
		const urlParams = new URLSearchParams(window.location.search);
		const reportNameID = urlParams.get('reportNameID');
		const dateRangeSelector = urlParams.get('dateRangeSelector');
		const queue = urlParams.get('queue');
		
		// Set report type if specified
		if (reportNameID) {
			$('#currentReportNameID').val(reportNameID);
		}
		
		// Set date range if specified
		if (dateRangeSelector) {
			const dates = dateRangeSelector.split(' - ');
			if (dates.length === 2) {
				const startDate = moment(dates[0], 'DD/MM/YYYY');
				const endDate = moment(dates[1], 'DD/MM/YYYY');
				
				if (startDate.isValid() && endDate.isValid()) {
					ModuleExtendedCDRs.$dateRangeSelector.attr('data-start', startDate.format('YYYY/MM/DD'));
					ModuleExtendedCDRs.$dateRangeSelector.attr('data-end', endDate.endOf('day').format('YYYY/MM/DD'));
					ModuleExtendedCDRs.$dateRangeSelector.val(`${startDate.format('DD/MM/YYYY')} - ${endDate.format('DD/MM/YYYY')}`);
				}
			}
		}
		
		// Set queue filter if specified
		if (queue) {
			// Temporarily disable onChange to avoid multiple applyFilter calls
			$('#additionalFilter').dropdown('setting', 'onChange', function() {});
			
			// Add queue to filter
			const currentFilter = $('#additionalFilter').dropdown('get value');
			const filterArray = currentFilter ? currentFilter.split(',') : [];
			const queueValue = 'queue_' + queue;
			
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
	initialize() {
		if (window.location.search) {
			const newUrl = window.location.pathname;
			window.history.replaceState(null, '', newUrl);
		}
		//////
		// Удаляем отступы контейнера.
		$('#main-content-container').removeClass('container');
		$('#module-status-toggle-segment').hide();
		$('.ui.clearing.hidden.divider').remove();
		$("h1.header i.puzzle.icon")
			.removeClass('puzzle')
			.addClass('th')
			.css('cursor', 'pointer')
			.popup({
				inline     : true,
				popup: $('#menu-reports'),
				target   : "h1.ui.header",
				position: 'bottom left',
				hoverable: true,
				delay: {
					show: 300,
					hide: 800
				}
			}
		);
		$('#content-frame').css('display', 'none');
		$('#dailyQueueFilter').dropdown({onChange: ModuleExtendedCDRs.applyFilter});
		$('#excludeShortCalls').on('change', ModuleExtendedCDRs.applyFilter);
		$('#dailyQueueSummary .daily-queue-metric-help')
			.on('keydown', function(event) {
				if (event.key === 'Escape') {
					$(this).addClass('dismissed');
				}
			})
			.on('focusin mouseenter', function() { $(this).removeClass('dismissed'); });
		// Окончание форматирования базовой страницы
		//////
		ModuleExtendedCDRs.changeReportVariant();
		ModuleExtendedCDRs.initializeDateRangeSelector();
		ModuleExtendedCDRs.$dateRangeSelector.on('change.dailyQueueResults', () => {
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

		$(document).on('click', '#menu-reports i.edit', function(e) {
			e.stopPropagation();
			let parent =$(this).parent();
			$(e.target).parents('div.six.wide.column').children('h4').hide();
			$(e.target).parents('div.six.wide.column').children('div').hide();

			let reportId = $(this).parent().attr('data-report-id');
			let form = $(`form[data-report-id="${reportId}"]`);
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
		$(document).on('click', '#menu-reports form button[data-action="save"]', function(e) {
			e.stopPropagation();
			let form = $(this).parent();
			form.form({fields: ModuleExtendedCDRs.validateVariantRules});

			let reportNameID  = form.form('get value', 'reportNameID');
			let variantId     = form.form('get value', 'variantId');
			let title         = form.form('get value', 'title').trim();
			let minBillSec    = form.form('get value', 'minBillSec');
			let sendingReport = form.form('get value', 'sendingScheduledReport') ? 1 : 0;
			let dateMonth     = form.form('get value', 'dateMonth');
			let day           = form.form('get value', 'day');
			let time          = form.form('get value', 'time');
			let email         = form.form('get value', 'email');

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

			let parent = $(`a[data-variant-id="${variantId}"][data-report-id="${reportNameID}"]`);
			parent.find('div.content div.title').text(title);
			parent.attr({
				'data-min-bill-sec': minBillSec,
				'data-sending-scheduled-report': sendingReport,
				'data-date-month': dateMonth,
				'data-day': day,
				'data-time': time,
				'data-email': email
			});

			let contentDiv = parent.find('div.content');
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
			let reportId = $(this).parent().attr('id');
			let timestamp = Date.now();
			let parentTitle = $(this).parent().find('div.content').text().trim();
			let html = `<i class="small star outline yellow icon" style="display: none;padding-top: 3px"></i>
<i class="small edit outline icon" style="padding-top: 3px"></i>
<i class="small trash alternate outline outline red icon" style="padding-top: 3px"></i>
<div class="content">
	<div class="title">${parentTitle} (${timestamp})</div>
	<div class="ui mini input fluid hidden" style="display: none;">
	  <input type="text" value="${parentTitle} (${timestamp})">
	</div>
</div>`;
			let newItem = $('<a>', {
				class: 'item',
				html: html,
				'data-report-id': reportId,
				'data-is-main': '0',
				'data-min-bill-sec': $(this).parent().attr('data-min-bill-sec'),
				'data-search-text': $(this).parent().attr('data-search-text'),
				'data-variant-id': timestamp
			});
			$(this).parent().siblings('.ui.link.list').append(newItem);
			$(`a[data-variant-id="${timestamp}"][data-report-id="${reportId}"] i.edit`).trigger('click');
		});
		$('#menu-reports i.star').on('click', function (e) {
			e.stopPropagation();
			let reportNameID = $(this).parent().attr('id');
			if(reportNameID === undefined){
				reportNameID = $(this).parent().attr('data-report-id');
			}
			let variantId = $(this).parent().attr('data-variant-id');

			let self = $(this);
			$.ajax({
				url: `${globalRootUrl}${idUrl}/saveMainVariantReport`,
				type: 'POST',
				headers: {
					'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
					'X-Requested-With': 'XMLHttpRequest',
				},
				data: {
					'reportNameID': reportNameID,
					'variantId': 	variantId
				},
				success: function(response) {
					$('#menu-reports i.star').addClass('outline');
					self.removeClass('outline');
				},
				error: function(xhr, status, error) {
					console.error(error);
				}
			});

		});

		$(document).on('click', '#menu-reports i.trash', function(e) {
			e.stopPropagation();
			let reportNameID = $(this).parent().attr('data-report-id');
			let variantId 	 = $(this).parent().attr('data-variant-id');
			let self = $(this);
			$.ajax({
				url: `${globalRootUrl}${idUrl}/removeVariantReport`,
				type: 'POST',
				headers: {
					'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
					'X-Requested-With': 'XMLHttpRequest',
				},
				data: {
					'reportNameID': reportNameID,
					'variantId': 	variantId
				},
				success: function(response) {
					self.parent().remove();
				},
				error: function(xhr, status, error) {
					console.error(error);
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
			let reportId = $(this).attr('id');
			$("h1.header i.th.icon").popup('hide');
			ModuleExtendedCDRs.tablesInitialized = false;
			ModuleExtendedCDRs.changeReportVariant(reportId);
			ModuleExtendedCDRs.applyFilter();
		});
		$(document).on('click', 'div.column div.link.list a.item div.title', function(e) {
			let reportId = $(e.target).closest('a').attr('data-report-id');
			let variantId = $(e.target).closest('a').attr('data-variant-id');
			$("h1.header i.th.icon").popup('hide');
			ModuleExtendedCDRs.tablesInitialized = false;
			ModuleExtendedCDRs.changeReportVariant(reportId, variantId);
			ModuleExtendedCDRs.applyFilter();
		});

		ModuleExtendedCDRs.$globalSearch.on('keyup', (e) => {
			if (e.keyCode === 13
				|| e.keyCode === 8
				|| ModuleExtendedCDRs.$globalSearch.val().length === 0) {
				ModuleExtendedCDRs.applyFilter();
			}
		});

		// Handle minBillSec field changes
		$('#currentMinBillSec').on('change', function() {
			const value = $(this).val();
			const reportNameID = $('#currentReportNameID').val();
			const currentVariantId = $('#currentVariantId').val();
			
			// Update data attribute
			if (currentVariantId === '') {
				$(`h4#${reportNameID}`).attr('data-min-bill-sec', value);
			} else {
				$(`a[data-variant-id="${currentVariantId}"][data-report-id="${reportNameID}"]`).attr('data-min-bill-sec', value);
			}
			
			ModuleExtendedCDRs.applyFilter();
		});

		// Handle Enter key in minBillSec field
		$('#currentMinBillSec').on('keyup', function(e) {
			if (e.keyCode === 13) {
				$(this).trigger('change');
			}
		});

		// Initialize minBillSecComp dropdown
		$('#currentMinBillSecComp').dropdown();
		
		// Handle minBillSecComp dropdown changes via click on menu items
		$(document).on('click', '#currentMinBillSecComp .menu .item', function(e) {
			const value = $(this).attr('data-value');
			const text = $(this).html();
			const reportNameID = $('#currentReportNameID').val();
			const currentVariantId = $('#currentVariantId').val();
			
			// Update button text and data attribute
			$('#currentMinBillSecComp').attr('data-value', value);
			// Update button text content - remove menu and update text
			const $button = $('#currentMinBillSecComp');
			const $menu = $button.find('.menu');
			$button.contents().not($menu).remove();
			$button.prepend(text + ' ');
			$button.append($menu);
			
			if (currentVariantId === '') {
				$(`h4#${reportNameID}`).attr('data-min-bill-sec-comp', value);
			} else {
				$(`a[data-variant-id="${currentVariantId}"][data-report-id="${reportNameID}"]`).attr('data-min-bill-sec-comp', value);
			}
			
			ModuleExtendedCDRs.applyFilter();
		});

		ModuleExtendedCDRs.$formObj.keydown(function(event){
			if(event.keyCode === 13) {
				event.preventDefault();
				return false;
			}
		});
		$('#onlyEmployeeConversations').on('change', ModuleExtendedCDRs.employeeConversationChanged);
		$('#employeeConversationHelp').popup({on: 'hover'});
		$('#employeeConversationHelp').on('focus', function() { $(this).popup('show'); })
			.on('blur', function() { $(this).popup('hide'); });
		ModuleExtendedCDRs.updateSettings();
		ModuleExtendedCDRs.applyFilter();

		// The report filters have their own handlers.
		window[className].$dropDowns.not('#additionalFilter, #dailyQueueFilter').dropdown({onChange: ModuleExtendedCDRs.applyFilter});
		window[className].updateSyncState();
		setInterval(window[className].updateSyncState, 5000);
	},
	isDailyQueueReport() {
		return $('#currentReportNameID').val() === ModuleExtendedCDRs.dailyQueueReportId;
	},

	changeReportVariant(reportNameID = '', currentVariantId=''){
		const wasDailyQueue = ModuleExtendedCDRs.isDailyQueueReport();
		if(reportNameID === ''){
			reportNameID = $('#currentReportNameID').val();
			currentVariantId = $('#currentVariantId').val();
		}

		$('[id$="-table-div"]').hide();
		$(`#${reportNameID}-table-div`).show();

		$('#currentReportNameID').val(reportNameID);
		$('#currentVariantId').val(currentVariantId);

		const isDailyQueue = ModuleExtendedCDRs.isDailyQueueReport();
		const picker = ModuleExtendedCDRs.$dateRangeSelector.data('daterangepicker');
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

		let variantName = '';
		if(currentVariantId !==''){
			variantName = $(`a[data-variant-id="${currentVariantId}"][data-report-id="${reportNameID}"] div.title`).text().trim();
		}else{
			variantName = $(`h4#${reportNameID} div.content`).text().trim();
		}
		$("h1.header div.content").contents().filter(function() {
			return this.nodeType === 3 && this.nodeValue.trim() !== '';
		}).each(function() {
			this.nodeValue = variantName;
		});

		ModuleExtendedCDRs.updateSettings();
		if (picker && isDailyQueue !== wasDailyQueue) {
			ModuleExtendedCDRs.initializeDateRangeSelector(true);
		}
	},
	updateSettings(){
		ModuleExtendedCDRs.tablesInitialized = false;
		let currentVariantId = $('#currentVariantId').val();
		let reportNameID = $('#currentReportNameID').val();
		let settings = {};
		if(currentVariantId === ''){
			settings = JSON.parse(decodeURIComponent($(`#${reportNameID}`).attr('data-search-text')));
		}else{
			settings = JSON.parse(decodeURIComponent($(`a[data-variant-id="${currentVariantId}"][data-report-id="${reportNameID}"]`).attr('data-search-text')));
		}
		
		if (ModuleExtendedCDRs.isDailyQueueReport()) {
			const period = $('#pDateRangeSelector').val() || settings.dateRangeSelector;
			const periods = ModuleExtendedCDRs.getStandardPeriods();
			const dates = ModuleExtendedCDRs.parseReportDateRange(period)
				|| (Array.isArray(periods[period]) ? periods[period] : periods.cal_Yesterday);
			ModuleExtendedCDRs.setReportDateRange(dates);
			const $filter = $('#dailyQueueFilter');
			const queryFilter = $('#pAdditionalFilterString').val();
			const filters = ModuleExtendedCDRs.queueFilterValues(queryFilter === '-' ? settings.additionalFilter : queryFilter);
			$filter.dropdown('setting', 'onChange', function() {});
			$filter.dropdown('clear');
			$filter.dropdown('set selected', filters);
			$filter.dropdown('setting', 'onChange', ModuleExtendedCDRs.applyFilter);
			const excludeShortCalls = settings.excludeShortCalls === true;
			$('#excludeShortCalls').prop('checked', excludeShortCalls);
			$('#dailyQueueShortToggle').toggleClass('checked', excludeShortCalls);
			return;
		}

		// Update minBillSec field
		let minBillSec = 0;
		let minBillSecComp = '>';
		if(currentVariantId === ''){
			minBillSec = $(`h4#${reportNameID}`).attr('data-min-bill-sec') || 0;
			minBillSecComp = $(`h4#${reportNameID}`).attr('data-min-bill-sec-comp') || '>';
		}else{
			minBillSec = $(`a[data-variant-id="${currentVariantId}"][data-report-id="${reportNameID}"]`).attr('data-min-bill-sec') || 0;
			minBillSecComp = $(`a[data-variant-id="${currentVariantId}"][data-report-id="${reportNameID}"]`).attr('data-min-bill-sec-comp') || '>';
		}
		$('#currentMinBillSec').val(minBillSec);
		$('#currentMinBillSecComp').dropdown('set selected', minBillSecComp);
		$('#currentMinBillSecComp').attr('data-value', minBillSecComp);
		// Update button text content
		const $button = $('#currentMinBillSecComp');
		const $menu = $button.find('.menu');
		$button.contents().not($menu).remove();
		$button.prepend(minBillSecComp + ' ');
		$button.append($menu);

		let setDate = $('#pDateRangeSelector').val() === "";
		if(setDate){
			$('#pDateRangeSelector').val('');
		}
		if(setDate && settings.dateRangeSelector !== undefined && settings.dateRangeSelector !== ''){
			let periods = ModuleExtendedCDRs.getStandardPeriods();
			let defPeriod = [moment(),moment()];
			if(periods[settings.dateRangeSelector] !== undefined){
				defPeriod = periods[settings.dateRangeSelector];
			}
			ModuleExtendedCDRs.$dateRangeSelector.attr('data-start', defPeriod[0].format('YYYY/MM/DD'));
			ModuleExtendedCDRs.$dateRangeSelector.attr('data-end', moment(defPeriod[1].format('YYYYMMDD')).endOf('day').format('YYYY/MM/DD'));
			ModuleExtendedCDRs.$dateRangeSelector.val(`${defPeriod[0].format('DD/MM/YYYY')} - ${defPeriod[1].format('DD/MM/YYYY') }`);
		}
		// Temporarily disable onChange to avoid multiple applyFilter calls
		$('#additionalFilter').dropdown('setting', 'onChange', function() {});
		$('#additionalFilter').dropdown('clear');

		if($('#pAdditionalFilterString').val() !== '-'){
			$('#additionalFilter').dropdown('set selected', $('#pAdditionalFilterString').val().split(' '));
			settings.typeCall = undefined;
			settings.globalSearch = undefined;
		}else if(settings.additionalFilter !== undefined){
			$('#additionalFilter').dropdown('set selected', settings.additionalFilter.split(' '));
		}
		$('#onlyEmployeeConversations').prop('checked', settings.onlyEmployeeConversations === true);
		ModuleExtendedCDRs.updateEmployeeConversationControl();
		// Re-enable onChange
		$('#additionalFilter').dropdown('setting', 'onChange', ModuleExtendedCDRs.applyFilter);

		if(settings.globalSearch !== undefined) {
			ModuleExtendedCDRs.$globalSearch.val(settings.globalSearch)
		}

		if(settings.typeCall !== undefined){
			$('#typeCall.menu a.item').tab('change tab', settings.typeCall)
		}else{
			$('#typeCall.menu a.item').tab('change tab', 'all-calls')
		}
	},
	/**
	 *
	 */
	updateSyncState(){
		// Выполняем GET-запрос
		let divProgress = $("#sync-progress");
		$.ajax({
			url: `${globalRootUrl}${idUrl}/getState`,
			method: 'GET',
			success: function(response) {
				// Проверяем существование stateData и его свойств
				if (!response.stateData || typeof response.stateData.lastId === 'undefined' || typeof response.stateData.nowId === 'undefined') {
					divProgress.hide();
					return;
				}

				if(response.stateData.lastId - response.stateData.nowId > 0){
					divProgress.show();
				}else{
					divProgress.hide();
				}
				divProgress.progress({
					total: response.stateData.lastId, value: response.stateData.nowId,
					text: {
						active  : globalTranslate.repModuleExtendedCDRs_syncState
					},
					error: function(jqXHR, textStatus, errorThrown) {
						// Обработка ошибки
						console.error('Ошибка запроса:', textStatus, errorThrown);
					}
				})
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
	showRecords(data, id, idPrefix = '') {
		let htmlPlayer = '';
		data[4].forEach((record, i) => {
			let srcAudio = '';
			let srcDownloadAudio = '';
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
				const fileNameFromPath = ((record.recordingfile || '').split(/[\\/]/).pop() || '').split('?')[0].split('#')[0];
				const extMatch = fileNameFromPath.match(/\.([a-zA-Z0-9]+)$/);
				const fileExt = (extMatch && extMatch[1]) ? extMatch[1].toLowerCase() : 'mp3';
				let downloadFileName = record.prettyFilename || 'record';
				if (!downloadFileName.toLowerCase().endsWith(`.${fileExt}`)) {
					downloadFileName += `.${fileExt}`;
				}
				const downloadUrl = record.download_url || '';
				const sep = downloadUrl.includes('?') ? '&' : '?';
				srcDownloadAudio = `${downloadUrl}${sep}filename=${encodeURIComponent(downloadFileName)}`;
			}

			// Render the player only when there is a usable token URL; otherwise show just the
			// duration. A dead player (and an <audio src=""> that resolves to the page URL) is
			// avoided, and new CDRPlayer() is skipped for rows without an audio element.
			const playerCellInner = (srcAudio.length > 0) ? `
				  <div class="ui horizontal list" style="width: 100%; display: flex; align-items: center;">
					<div class="item">
					  <i class="ui icon play"></i>
					</div>
					<div class="item" style="margin-left:0; flex-grow: 1;">
					  <div class="ui range cdr-player" data-value="${record.id}"></div>
					</div>
					<div class="item">
					  ${record.billsec}
					  <i class="ui icon download" data-value="${srcDownloadAudio}" onclick="ModuleExtendedCDRs.audioPlayHandler(event)"></i>
					</div>
				  </div>
				  <audio preload="metadata" id="audio-player-${idPrefix}${record.id}" src="${srcAudio}" onplay="ModuleExtendedCDRs.audioPlayHandler(event)"></audio>` : `<span>${record.billsec}</span>`;

			htmlPlayer +=`
			<tr id="${idPrefix}${record.id}" data-row-id="${id}-detailed" class="warning detailed odd shown" role="row">
				<td></td>
				<td class="right aligned">${record.start}</td>
				<td data-phone="${record.src_num}" class="right aligned need-update">${record.src_num}</td>
			   	<td data-phone="${record.dst_num}" class="left aligned need-update">${record.dst_num}</td>
				<td class="right aligned">			
				</td>
				<td class="right aligned">${record.waitTime}</td>
				<td class="right aligned" style="padding-right: 3px">${playerCellInner}
				</td>
				<td class="right aligned" data-state-index="${record.stateCallIndex}">${record.stateCall}</td>
			</tr>`
		});
		return htmlPlayer;
	},
	/**
	 * Opens or closes the call records under a journal row.
	 * @param {jQuery} tr - The journal row.
	 * @param {Array} rowData - The row data.
	 * @param {string} idPrefix - The prefix for ids of the added rows and players.
	 */
	toggleCallRecords(tr, rowData, idPrefix = '') {
		if (tr.hasClass('shown')) {
			// This row is already open - close it
			$('tr[data-row-id="'+tr.attr('id')+'-detailed"').remove();
			tr.removeClass('shown');
		} else {
			// Open this row
			tr.after(ModuleExtendedCDRs.showRecords(rowData, tr.attr('id'), idPrefix));
			tr.addClass('shown');
			$('tr[data-row-id="'+tr.attr('id')+'-detailed"').each((index, playerRow) => {
				const id = $(playerRow).attr('id');
				// Rows without a recording have no <audio> element; CDRPlayer would throw.
				if (document.getElementById(`audio-player-${id}`)) {
					new CDRPlayer(id);
				}
			});
			Extensions.updatePhonesRepresent('need-update');

			listenedIDs.forEach(function(id) {
				let element = $(`[id="${id}"]`);
				if (element.length) {
					element.removeClass('warning').addClass('positive');
				}
				element = $(`[data-row-id="${id}"]`);
				if (element.length) {
					element.removeClass('warning').addClass('positive');
				}
			});
		}
	},
	audioPlayHandler(event) {
		let detailRow = $(event.target).closest('tr');
		detailRow.removeClass('warning');
		detailRow.addClass('positive');

		let callIdDetail = detailRow.attr('data-row-id');
		listenedIDs.push(callIdDetail);

		let callId = callIdDetail.replace('-detailed', '');

		let allPositive = true;
		$('[data-row-id="' + callIdDetail + '"]').each(function() {
			if (!$(this).hasClass('positive')) {
				allPositive = false;
				return false;
			}
		});

		if (allPositive) {
			$(`[id="${callId}"]`).addClass('positive');
			listenedIDs.push(callId);
		}

		listenedIDs = [...new Set(listenedIDs)];
	},
	calculatePageLength() {
		// Calculate row height
		let rowHeight = ModuleExtendedCDRs.$cdrTable.find('tbody > tr').first().outerHeight();

		// Calculate window height and available space for table
		const windowHeight = window.innerHeight;
		const headerFooterHeight = 400 ; // Estimate height for header, footer, and other elements

		// Calculate new page length
		return Math.max(Math.floor((windowHeight - headerFooterHeight) / rowHeight), 5);
	},


	additionalExportFunctions(){
		let body = $('body');
		body.on('click', '#add-new-button', function (e) {
			let id = 'none-'+Date.now();
			let newRow 	= $('<tr>').attr('id', id);
			let nameCell = $('<td>').attr('data-label', 'name').addClass('right aligned').html('<div class="ui mini icon input"><input type="text" placeholder="" value=""></div>');
			let usersCell 	= $('<td>').attr('data-label', 'users').html('<div class="ui multiple dropdown">' + $('#users-selector').html() +  '<div>');
			let buttonsCell	= $('<td>').attr('data-label', 'buttons').html('<div class="ui buttons">\n' +
				'                  <button class="compact ui icon basic button" data-action="settings" onclick="ModuleExtendedCDRs.showRuleOptions(\''+id+'\')">\n' +
				'                    <i class="cog icon"></i>\n' +
				'                  </button>\n' +
				'                  <button class="compact ui icon basic button" data-action="remove" onclick="ModuleExtendedCDRs.removeRule(\''+id+'\')">\n' +
				'                    <i class="icon trash red"></i>\n' +
				'                  </button>\n' +
				'                </div>');
			let headersCell = $('<td>').attr('data-label', 'headers').addClass('right aligned').attr('style', 'display: none').html('<div class="ui modal segment" data-id="'+id+'">\n' +
				'                  <i class="close icon"></i>\n' +
				'                    <div class="ui form">\n' +
				'                      <div class="field">\n' +
				'                        <label>HTTP Headers</label>\n' +
				'                        <textarea></textarea>\n' +
				'                      </div>\n' +
				'                      <div class="field">\n' +
				'                        <label>URL</label>\n' +
				'                        <div class="ui icon input"><input data-label="dstUrl" type="text" placeholder="" value=""></div>\n' +
				'                      </div>\n' +
				'                    </div>\n' +
				'                  <div class="actions">\n' +
				'                    <div class="ui positive right labeled icon button">\n' +
				'                      Завершить редактирование\n' +
				'                      <i class="checkmark icon"></i>\n' +
				'                    </div>\n' +
				'                  </div>\n' +
				'                </div>');
			newRow.append(nameCell, usersCell, headersCell, buttonsCell);
			$('#sync-rules').append(newRow);
			$('div.dropdown').dropdown();
		});

		body.on('click', '#save-button', function (e) {
			// Обойдите элементы в цикле
			$("input").each(function(index) {
				$(this).attr('value', $(this).val());
			});

			let data = [];
			let table = $('#sync-rules');
			let rows = table.find('tbody tr');
			rows.each(function() {
				let row = $(this);
				let rowData = {
					id: row.attr('id'),
					name:  row.find('td[data-label="name"] input').val(),
					dstUrl:  $('.ui.modal[data-id="'+row.attr('id')+'"] input[data-label="dstUrl"]').val(),
					users:   row.find('td[data-label="users"] div.dropdown').dropdown('get value'),
					headers: $('.ui.modal[data-id="'+row.attr('id')+'"] textarea').val()
				};
				data.push(rowData);
			});
			$.ajax({
				type: "POST",
				url:  globalRootUrl + idUrl + "/save",
				data: {rules: data},
				success: function(response) {
					console.log("Успешный запрос", response);
					for (let key in response.ruleSaveResult) {
						if (response.ruleSaveResult.hasOwnProperty(key)) {
							let syncRules = $('#sync-rules tr#'+key);
							let html = syncRules.html();
							syncRules.html(html.replace((new RegExp(key, "g")), response.ruleSaveResult[key]));
							syncRules.attr('id', response.ruleSaveResult[key]);
							$('.ui.modal[data-id="'+key+'"]').attr('data-id', response.ruleSaveResult[key]);
						}
					}
				},
				error: function(xhr, status, error) {
					console.error("Ошибка запроса", status, error);
				}
			});
		});
	},
	showRuleOptions(id) {
		$('.ui.modal[data-id="'+id+'"]').modal({closable  : true, }).modal('show');
	},
	removeRule(id) {
		$.ajax({
			type: "POST",
			url:  globalRootUrl + idUrl + "/delete",
			data: {
				table: 'ExportRules',
				id: id
			},
			success: function(response) {
				console.log("Успешный запрос", response);
				$('#sync-rules tr#'+id).remove();
			},
			error: function(xhr, status, error) {
				console.error("Ошибка запроса", status, error);
			}
		});
	},

	/**
	 * Initializes the date range selector.
	 */
	initializeDateRangeSelector(useCurrentRange = false) {
		const isDailyQueue = ModuleExtendedCDRs.isDailyQueueReport();
		const period = ModuleExtendedCDRs.$dateRangeSelector.attr('data-def-value');
		let defPeriod = [moment(),moment()];
		if (isDailyQueue || useCurrentRange) {
			const periods = ModuleExtendedCDRs.getStandardPeriods();
			defPeriod = ModuleExtendedCDRs.parseReportDateRange(ModuleExtendedCDRs.$dateRangeSelector.val())
				|| (isDailyQueue ? periods.cal_Yesterday : periods.cal_Today);
		} else if(period !== '' && period !== undefined){
			if($('#pDateRangeSelector').val() === period){
				const [startStr, endStr] = period.split(' - ');
				defPeriod = [moment(startStr, 'DD/MM/YYYY'),  moment(endStr, 'DD/MM/YYYY')];
			}else{
				let periods = ModuleExtendedCDRs.getStandardPeriods();
				if(periods[period] !== undefined){
					defPeriod = periods[period];
				}
			}
		}

		const options = {};
		options.ranges = {
			[globalTranslate.repModuleExtendedCDRs_cdr_cal_Today]: [moment(), moment()],
			[globalTranslate.repModuleExtendedCDRs_cdr_cal_Yesterday]: [moment().subtract(1, 'days'), moment().subtract(1, 'days')],
			[globalTranslate.repModuleExtendedCDRs_cdr_cal_LastWeek]: [moment().subtract(6, 'days'), moment()],
			...(isDailyQueue ? {
				[$('#DailyQueueResults-table-div').attr('data-week-label')]: ModuleExtendedCDRs.getStandardPeriods().cal_PreviousCalendarWeek,
			} : {}),
			[globalTranslate.repModuleExtendedCDRs_cdr_cal_Last30Days]: [moment().subtract(29, 'days'), moment()],
			[globalTranslate.repModuleExtendedCDRs_cdr_cal_ThisMonth]: [moment().startOf('month'), moment().endOf('month')],
			[globalTranslate.repModuleExtendedCDRs_cdr_cal_LastMonth]: [moment().subtract(1, 'month').startOf('month'), moment().subtract(1, 'month').endOf('month')],
		};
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
			firstDay: 1,
		};
		options.startDate = defPeriod[0];
		options.endDate   = defPeriod[1];
		ModuleExtendedCDRs.$dateRangeSelector.daterangepicker(
			options,
			ModuleExtendedCDRs.cbDateRangeSelectorOnSelect,
		);
		if (isDailyQueue || useCurrentRange) {
			ModuleExtendedCDRs.setReportDateRange(defPeriod);
		}
	},

	parseReportDateRange(value) {
		const parts = String(value || '').split(' - ');
		if (parts.length !== 2) {
			return null;
		}
		const dates = parts.map(part => moment(part, 'DD/MM/YYYY', true));
		return dates[0].isValid() && dates[1].isValid() && !dates[1].isBefore(dates[0]) ? dates : null;
	},

	setReportDateRange([start, end]) {
		const $range = ModuleExtendedCDRs.$dateRangeSelector;
		const picker = $range.data('daterangepicker');
		if (picker) {
			picker.setStartDate(start);
			picker.setEndDate(end);
		}
		$range.attr({'data-start': start.format('YYYY/MM/DD'), 'data-end': end.format('YYYY/MM/DD')});
		$range.val(`${start.format('DD/MM/YYYY')} - ${end.format('DD/MM/YYYY')}`);
	},
	/**
	 * Handles the date range selector select event.
	 * @param {moment.Moment} start - The start date.
	 * @param {moment.Moment} end - The end date.
	 * @param {string} label - The label.
	 */
	cbDateRangeSelectorOnSelect(start, end, label) {
		ModuleExtendedCDRs.$dateRangeSelector.attr('data-start', start.format('YYYY/MM/DD'));
		ModuleExtendedCDRs.$dateRangeSelector.attr('data-end', moment(end.format('YYYYMMDD')).endOf('day').format('YYYY/MM/DD'));
		ModuleExtendedCDRs.$dateRangeSelector.val(`${start.format('DD/MM/YYYY')} - ${end.format('DD/MM/YYYY') }`);
		ModuleExtendedCDRs.applyFilter();
	},

	/**
	 * Applies the filter to the data table (with debounce to prevent double calls).
	 */
	hasSelectedConversationEmployee() {
		const selected = String($('#additionalFilter').dropdown('get value') || '').split(/[,\s]+/);
		return selected.some(value => /^\d+$/.test(value));
	},

	employeeConversationChanged() {
		const $checkbox = $('#onlyEmployeeConversations');
		if ($checkbox.is(':checked') && !ModuleExtendedCDRs.hasSelectedConversationEmployee()) {
			$checkbox.prop('checked', false);
			window.alert($checkbox.attr('data-warning'));
			return;
		}
		ModuleExtendedCDRs.applyFilter();
	},

	updateEmployeeConversationControl() {
		if (!ModuleExtendedCDRs.hasSelectedConversationEmployee()) {
			$('#onlyEmployeeConversations').prop('checked', false);
		}
		$('#employeeConversationControl').toggle(!ModuleExtendedCDRs.isDailyQueueReport() && $('#currentReportNameID').val() !== 'CdrQueue');
	},

	applyFilter()
	{
		if (ModuleExtendedCDRs.isDailyQueueReport()) {
			ModuleExtendedCDRs.cancelDailyQueueRequest();
		} else {
			ModuleExtendedCDRs.updateEmployeeConversationControl();
		}
		// Debounce: cancel previous timer and set new one
		if (ModuleExtendedCDRs.applyFilterTimer) {
			clearTimeout(ModuleExtendedCDRs.applyFilterTimer);
		}
		ModuleExtendedCDRs.applyFilterTimer = setTimeout(() => {
			ModuleExtendedCDRs.applyFilterInternal();
		}, 100);
	},

	/**
	 * Internal filter application (called after debounce).
	 */
	applyFilterInternal()
	{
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

		const text  = ModuleExtendedCDRs.getSearchText();
		listenedIDs = [];
		
		// Enable data loading for tables
		ModuleExtendedCDRs.tablesInitialized = true;
		let reportName = $('#currentReportNameID').val();
		if(reportName === ModuleExtendedCDRs.tableInitDataCallDetails.id){
			if(ModuleExtendedCDRs.tableInitDataCallDetails.wasInit === false){
				ModuleExtendedCDRs.$cdrTable.dataTable(ModuleExtendedCDRs.tableInitDataCallDetails.data);
				ModuleExtendedCDRs.tableInitDataCallDetails.wasInit = true;

				ModuleExtendedCDRs.$cdrTable.on('click', 'tr.negative', (e) => {
					let ids = $(e.target).attr('data-ids');
					if (ids !== undefined && ids !== '') {
						window.location = `${globalRootUrl}system-diagnostic/index/?filename=asterisk/verbose&filter=${ids}`;
					}
				});
				// Add event listener for opening and closing details
				ModuleExtendedCDRs.$cdrTable.on('click', 'tr.detailed', (e) => {
					let ids = $(e.target).attr('data-ids');
					if (ids !== undefined && ids !== '') {
						window.location = `${globalRootUrl}system-diagnostic/index/?filename=asterisk/verbose&filter=${ids}`;
						return;
					}
					const tr = $(e.target).closest('tr');
					const row = ModuleExtendedCDRs.$cdrTable.DataTable().row(tr);
					if(row.length === 0){
						return;
					}
					ModuleExtendedCDRs.toggleCallRecords(tr, row.data());
				});

			}
			let table = ModuleExtendedCDRs.$cdrTable.DataTable();
			table.page.len(ModuleExtendedCDRs.calculatePageLength());
			table.search(text).draw();
		}else if(reportName === ModuleExtendedCDRs.tableInitDataOutgoingEmployeeCalls.id){
			if(ModuleExtendedCDRs.tableInitDataOutgoingEmployeeCalls.wasInit === false) {
				ModuleExtendedCDRs.$outgoingEmployeeCalls.dataTable(ModuleExtendedCDRs.tableInitDataOutgoingEmployeeCalls.data);
				ModuleExtendedCDRs.tableInitDataOutgoingEmployeeCalls.wasInit = true;
			}
			let table = ModuleExtendedCDRs.$outgoingEmployeeCalls.DataTable();
			table.page.len(ModuleExtendedCDRs.calculatePageLength());
			table.search(text).draw();
		}else if(reportName === ModuleExtendedCDRs.tableInitDataCdrQueue.id){
			if(ModuleExtendedCDRs.tableInitDataCdrQueue.wasInit === false) {
				ModuleExtendedCDRs.$cdrQueueTable.dataTable(ModuleExtendedCDRs.tableInitDataCdrQueue.data);
				ModuleExtendedCDRs.tableInitDataCdrQueue.wasInit = true;
			}
			let table = ModuleExtendedCDRs.$cdrQueueTable.DataTable();
			table.page.len(ModuleExtendedCDRs.calculatePageLength());
			table.search(text).draw();
		}
		ModuleExtendedCDRs.$globalSearch.closest('div').addClass('loading');
	},

	queueFilterValues(values) {
		return String(values || '').split(/[,\s]+/).filter(value => /^queue_[a-zA-Z0-9_-]{1,100}$/.test(value));
	},

	setDailyQueueState(state) {
		const $status = $('#dailyQueueStatus');
		$status.find('[data-state]').hide().filter(`[data-state="${state}"]`).show();
		$status.toggle(state !== 'results').toggleClass('negative', state === 'error');
		$('#dailyQueueResultsContent').toggle(state === 'results');
		// The file repeats the numbers on the screen, so there is nothing to export without them.
		$('#createPdfButton').toggleClass('disabled', state !== 'results');
		$('#dailyQueueExportError').hide();
	},

	cancelDailyQueueRequest() {
		const request = ModuleExtendedCDRs.dailyQueueRequest;
		ModuleExtendedCDRs.dailyQueueRequest = null;
		if (request) {
			request.abort();
		}
	},

	loadDailyQueueResults() {
		ModuleExtendedCDRs.cancelDailyQueueRequest();
		if (!ModuleExtendedCDRs.parseReportDateRange(ModuleExtendedCDRs.$dateRangeSelector.val())) {
			ModuleExtendedCDRs.setDailyQueueState('empty');
			return;
		}
		ModuleExtendedCDRs.setDailyQueueState('loading');
		const searchText = ModuleExtendedCDRs.getSearchText();
		const period = ModuleExtendedCDRs.$dateRangeSelector.val();
		// Reuse the queue-report action already allowed by the admin ACL.
		const request = $.ajax({
			url: `${globalRootUrl}${idUrl}/getCdrQueue`,
			type: 'POST',
			dataType: 'json',
			data: {
				reportNameID: ModuleExtendedCDRs.dailyQueueReportId,
				'search[value]': searchText,
			},
		});
		ModuleExtendedCDRs.dailyQueueRequest = request;
		request.done(response => {
			if (ModuleExtendedCDRs.dailyQueueRequest === request) {
				// The journal must open the same selection the shown numbers were built from.
				ModuleExtendedCDRs.dailyQueueShown = {searchText, period};
				ModuleExtendedCDRs.renderDailyQueueResults(response);
			}
		}).fail(() => {
			if (ModuleExtendedCDRs.dailyQueueRequest === request) {
				ModuleExtendedCDRs.setDailyQueueState('error');
			}
		}).always(() => {
			if (ModuleExtendedCDRs.dailyQueueRequest === request) {
				ModuleExtendedCDRs.dailyQueueRequest = null;
			}
		});
	},

	renderDailyQueueResults(response) {
		const metrics = ModuleExtendedCDRs.dailyQueueSeries;
		const valid = (values, length) => Array.isArray(values) && values.length === length
			&& values.every(value => Number.isFinite(value) && value >= 0);
		if (!response || response.error || !response.summary || !Number.isFinite(response.summary.received)
			|| !response.hourly || !response.weekdays || !valid(response.weekdays.days, 7)
			|| !metrics.every(metric => valid(response.hourly[metric], 24) && valid(response.weekdays[metric], 7))
			|| typeof response.timeZone !== 'string') {
			ModuleExtendedCDRs.setDailyQueueState('error');
			return;
		}

		const {summary, hourly, timeZone} = response;
		const max = Math.max(...metrics.map(metric => Math.max(...hourly[metric])));
		if (summary.received === 0 && max === 0) {
			ModuleExtendedCDRs.setDailyQueueState('no-data');
			return;
		}
		$('#dailyQueueSummary td[data-metric]').each(function() {
			const $cell = $(this);
			const metric = $cell.attr('data-metric');
			const value = summary[metric];
			const isAverage = metric.indexOf('avg') === 0;
			if (!Number.isFinite(value) || (value === 0 && !isAverage)) {
				$cell.text(Number.isFinite(value) ? '0' : '—');
				return;
			}
			const label = ModuleExtendedCDRs.dailyQueueLabel(metric);
			const hint = globalTranslate.repModuleExtendedCDRs_DailyQueueResults_ShowCalls;
			$cell.empty().append($('<button>', {
				type: 'button', class: 'daily-queue-drill', title: hint, 'aria-label': `${label}: ${value.toLocaleString()}. ${hint}`,
			}).text(value.toLocaleString()).on('click', () => ModuleExtendedCDRs.openDailyQueueCalls(metric)));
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
	getDailyQueueSlots(mode) {
		const {hourly, weekdays} = ModuleExtendedCDRs.dailyQueueResponse;
		const metrics = ModuleExtendedCDRs.dailyQueueSeries;
		if (mode === 'hours') {
			return hourly.received.map((count, hour) => {
				const label = `${hour < 10 ? '0' : ''}${hour}:00`;
				const values = metrics.map(metric => hourly[metric][hour]);
				return {label, title: label, axis: hour % 6 === 0 || hour === 23 ? label : '', values, texts: values.map(value => value.toLocaleString())};
			});
		}
		const names = ModuleExtendedCDRs.dailyQueueLabel('weekdays').split(',');
		const shortNames = ModuleExtendedCDRs.dailyQueueLabel('weekdaysShort').split(',');
		return weekdays.days.map((days, day) => {
			const values = metrics.map(metric => (days > 0 ? Math.round(10 * weekdays[metric][day] / days) / 10 : null));
			return {
				label: names[day],
				axis: shortNames[day],
				title: days > 0
					? ModuleExtendedCDRs.dailyQueueLabel('weekdayDays').replace('%day%', names[day]).replace('%days%', days)
					: ModuleExtendedCDRs.dailyQueueLabel('weekdayMissing').replace('%day%', names[day]),
				values,
				texts: values.map((value, index) => {
					if (value === null) {
						return '-';
					}
					return days === 1 ? value.toLocaleString() : ModuleExtendedCDRs.dailyQueueLabel('weekdayTotal')
						.replace('%average%', value.toLocaleString()).replace('%total%', weekdays[metrics[index]][day].toLocaleString());
				}),
			};
		});
	},

	/** Draws the chart and the table under it for the distribution chosen in the heading. */
	renderDailyQueueChart() {
		const metrics = ModuleExtendedCDRs.dailyQueueSeries;
		const {weekdays} = ModuleExtendedCDRs.dailyQueueResponse;
		// A single day has nothing to compare; the choice is kept for longer periods.
		const severalDays = weekdays.days.reduce((sum, days) => sum + days, 0) > 1;
		const mode = severalDays ? ModuleExtendedCDRs.dailyQueueChartMode : 'hours';
		const slots = ModuleExtendedCDRs.getDailyQueueSlots(mode);
		const scale = Math.max(...slots.map(slot => Math.max(...slot.values))) || 1;

		$('#dailyQueueChartHeading').toggleClass('daily-queue-single-mode', !severalDays);
		$('.daily-queue-mode').each(function() {
			$(this).attr('aria-pressed', String($(this).attr('data-chart-mode') === mode));
		}).filter('[data-chart-mode="weekdays"]').toggle(severalDays);
		$('#dailyQueueHourTableLabel').text(ModuleExtendedCDRs.dailyQueueLabel(mode === 'hours' ? 'hourlyTable' : 'weekdayTable'));
		$('#dailyQueueHourTableColumn').text(ModuleExtendedCDRs.dailyQueueLabel(mode === 'hours' ? 'hour' : 'weekdayColumn'));
		$('#dailyQueueHourMax').text(scale.toLocaleString());
		$('#dailyQueueAxis').empty().append(slots.map((slot, index) => $('<span>')
			.css('left', `${100 * (index + 0.5) / slots.length}%`).text(slot.axis)));

		const $chart = $('#dailyQueueHourlyChart').attr('aria-label', ModuleExtendedCDRs.dailyQueueLabel(mode === 'hours' ? 'hourly' : 'weekday'));
		$chart.find('.daily-queue-lines')[0].setAttribute('viewBox', `0 0 ${slots.length} 100`);
		const $hourValue = $('#dailyQueueHourValue');
		const $buckets = $('#dailyQueueHourBuckets').empty();
		const $tableHead = $('#dailyQueueHourTableHead');
		$tableHead.children().slice(1).remove();
		const rows = metrics.map(metric => $(`#dailyQueueHourTable [data-series="${metric}"]`));
		rows.forEach($row => $row.children('td').remove());
		const labels = rows.map($row => $row.children('th').text().trim());
		const legendValues = metrics.map(metric => $chart.find(`[data-hour-value="${metric}"]`));
		metrics.slice(1).forEach((metric, index) => {
			// The line breaks at a missing day; "h0" makes a lone point visible.
			let path = '';
			slots.forEach((slot, position) => {
				const value = slot.values[index + 1];
				if (value !== null) {
					const continues = position > 0 && slots[position - 1].values[index + 1] !== null;
					path += `${continues ? 'L' : 'M'}${position + 0.5},${100 - 100 * value / scale}${continues ? '' : 'h0'}`;
				}
			});
			$chart.find(`[data-series="${metric}"]`).attr('d', path);
		});

		const buckets = [];
		let hovered = null;
		const updateHour = () => {
			const focused = buckets.find(bucket => bucket.element === document.activeElement);
			const selected = hovered || focused;
			$buckets.children('.active').removeClass('active');
			if (selected) {
				$(selected.element).addClass('active');
			}
			$hourValue.text(selected ? selected.title : '');
			legendValues.forEach(($value, index) => $value.text(selected ? selected.texts[index] : ''));
		};
		slots.forEach(({label, title, values, texts}, position) => {
			const hint = `${title} — ${labels.map((name, index) => `${name}: ${texts[index]}`).join('; ')}`;
			const $bucket = $('<button>', {type: 'button', class: 'daily-queue-bucket', 'aria-label': hint, tabindex: position === 0 ? 0 : -1});
			$bucket.append($('<span>', {class: 'daily-queue-bar', 'aria-hidden': 'true'}).css('height', `${100 * (values[0] || 0) / scale}%`));
			const bucket = {element: $bucket[0], title, texts};
			buckets.push(bucket);
			$bucket.on('mouseenter', () => { hovered = bucket; updateHour(); })
				.on('mouseleave', () => { hovered = null; updateHour(); })
				.on('focus', () => {
					$buckets.children().attr('tabindex', -1);
					$bucket.attr('tabindex', 0);
					updateHour();
				})
				.on('blur', () => updateHour())
				.on('click', () => bucket.element.focus())
				.on('keydown', event => {
					let next = position;
					switch (event.key) {
						case 'ArrowLeft': next = Math.max(0, position - 1); break;
						case 'ArrowRight': next = Math.min(slots.length - 1, position + 1); break;
						case 'Home': next = 0; break;
						case 'End': next = slots.length - 1; break;
						default: return;
					}
					event.preventDefault();
					hovered = null;
					buckets[next].element.focus();
				});
			$buckets.append($bucket);
			$tableHead.append($('<th>', {scope: 'col', class: 'right aligned'}).text(label));
			// Zeros are shown as dashes so that busy hours and days stand out.
			rows.forEach(($row, index) => $row.append($('<td>', {class: 'right aligned'})
				.text(values[index] ? values[index].toLocaleString() : '-')));
		});
		updateHour();
	},

	dailyQueueLabel(metric) {
		return globalTranslate[`repModuleExtendedCDRs_DailyQueueResults_${metric.charAt(0).toUpperCase()}${metric.slice(1)}`] || metric;
	},

	/** Detached audio elements keep playing, so stop them before their rows are removed. */
	stopDailyQueueAudio() {
		$('#dailyQueueCallsTable audio').each((index, audio) => audio.pause());
	},

	/**
	 * Opens the simplified call journal behind a summary number.
	 * @param {string} metric - The summary metric.
	 */
	openDailyQueueCalls(metric) {
		const {searchText, period} = ModuleExtendedCDRs.dailyQueueShown;
		ModuleExtendedCDRs.dailyQueueCallsQuery = {metric, searchText};
		$('#dailyQueueCallsTitle').text(ModuleExtendedCDRs.dailyQueueLabel(metric));
		$('#dailyQueueCallsPeriod').text(period);
		$('#dailyQueueCallsCount').text('');
		$('#dailyQueueCallsExportError').hide();
		$('#dailyQueueCallsModal').modal({
			autofocus: false,
			onHidden: ModuleExtendedCDRs.stopDailyQueueAudio,
		}).modal('show');

		const $table = $('#dailyQueueCallsTable');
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
			columnDefs: [{defaultContent: '-', targets: '_all'}],
			language: SemanticLocalization.dataTableLocalisation,
			ajax(data, callback) {
				const query = ModuleExtendedCDRs.dailyQueueCallsQuery;
				const $error = $('#dailyQueueCallsError').hide();
				$('#dailyQueueCallsCount').text('');
				$.ajax({
					url: `${globalRootUrl}${idUrl}/getCdrQueue`,
					type: 'POST',
					dataType: 'json',
					data: {
						reportNameID: ModuleExtendedCDRs.dailyQueueReportId,
						metric: query.metric,
						draw: data.draw,
						start: data.start,
						length: data.length,
						'search[value]': query.searchText,
					},
				}).done(json => {
					if (ModuleExtendedCDRs.dailyQueueCallsQuery !== query) {
						return;
					}
					if (!json || json.error || !Array.isArray(json.data)) {
						$error.show();
						callback({draw: data.draw, data: [], recordsTotal: 0, recordsFiltered: 0});
						return;
					}
					// The full journal may hold the same calls: keep row ids unique.
					json.data.forEach(row => { row.DT_RowId = `dq-${row.DT_RowId}`; });
					// Only "received" counts queue entries, every other number counts calls.
					const countText = query.metric === 'received'
						? globalTranslate.repModuleExtendedCDRs_DailyQueueResults_CallsCount
						: globalTranslate.repModuleExtendedCDRs_DailyQueueResults_CallsOnlyCount;
					$('#dailyQueueCallsCount').text(countText
						.replace('%entries%', json.entries.toLocaleString())
						.replace('%calls%', json.recordsTotal.toLocaleString()));
					ModuleExtendedCDRs.dailyQueueCallsTotal = json.recordsTotal;
					callback(json);
				}).fail(() => {
					if (ModuleExtendedCDRs.dailyQueueCallsQuery === query) {
						$error.show();
						callback({draw: data.draw, data: [], recordsTotal: 0, recordsFiltered: 0});
					}
				});
			},
			createdRow(row, data) {
				ModuleExtendedCDRs.tableInitDataCallDetails.data.createdRow(row, data);
				// The link to the Asterisk log belongs to the full journal.
				$('i[data-ids]', row).remove();
				$('td', row).eq(7).text(ModuleExtendedCDRs.dailyQueueLabel(data.outcome));
			},
			preDrawCallback: ModuleExtendedCDRs.stopDailyQueueAudio,
			drawCallback() {
				Extensions.updatePhonesRepresent('need-update');
				$('#dailyQueueCallsModal').modal('refresh');
			},
		});
		$table.on('click', 'tbody > tr[id^="dq-"]:not([data-row-id])', event => {
			const tr = $(event.currentTarget);
			const rowData = $table.DataTable().row(tr).data();
			if (rowData) {
				ModuleExtendedCDRs.toggleCallRecords(tr, rowData, 'dq-');
			}
		});
	},

	getSearchText(retStandardPeriod = false, disableGlobalSearch = false) {
		const isDailyQueue = ModuleExtendedCDRs.isDailyQueueReport();
		const currentDateRange = ModuleExtendedCDRs.$dateRangeSelector.val();
		let dateRangeSelector = retStandardPeriod && !isDailyQueue ? '' : currentDateRange;
		if (retStandardPeriod) {
			const periods = ModuleExtendedCDRs.getStandardPeriods();
			$.each(periods, function(index, value) {
				if (!isDailyQueue && index === 'cal_PreviousCalendarWeek') {
					return;
				}
				if (currentDateRange === `${value[0].format('DD/MM/YYYY')} - ${value[1].format('DD/MM/YYYY')}`) {
					dateRangeSelector = index;
				}
			});
		}

		if (isDailyQueue) {
			return JSON.stringify({
				dateRangeSelector,
				additionalFilter: ModuleExtendedCDRs.queueFilterValues($('#dailyQueueFilter').dropdown('get value')).join(' '),
				excludeShortCalls: $('#excludeShortCalls').is(':checked'),
			});
		}

		let reportNameID = $('#currentReportNameID').val();
		let currentVariantId = $('#currentVariantId').val();
		let minBilSec = $('#currentMinBillSec').val() || 0;
		let minBilSecComp = $('#currentMinBillSecComp').dropdown('get value') || $('#currentMinBillSecComp').attr('data-value') || '>';
		const filter = {
			dateRangeSelector: dateRangeSelector,
			minBilSec: minBilSec,
			minBilSecComp: minBilSecComp,
			globalSearch: ModuleExtendedCDRs.$globalSearch.val(),
			typeCall: $('#typeCall a.item.active').attr('data-tab'),
			additionalFilter: $('#additionalFilter').dropdown('get value').replace(/,/g,' '),
			onlyEmployeeConversations: $('#onlyEmployeeConversations').is(':checked') && reportNameID !== 'CdrQueue',
		};
		if(disableGlobalSearch === true){
			filter.globalSearch = '';
		}
		return JSON.stringify(filter);
	},

	getStandardPeriods(){
		return {
			'cal_Today': [moment(), moment()],
			'cal_Yesterday': [moment().subtract(1, 'days'), moment().subtract(1, 'days')],
			'cal_LastWeek': [moment().subtract(6, 'days'), moment()],
			'cal_PreviousCalendarWeek': [moment().subtract(1, 'week').startOf('isoWeek'), moment().subtract(1, 'week').endOf('isoWeek')],
			'cal_Last30Days': [moment().subtract(29, 'days'), moment()],
			'cal_ThisMonth': [moment().startOf('month'), moment().endOf('month')],
			'cal_LastMonth': [moment().subtract(1, 'month').startOf('month'), moment().subtract(1, 'month').endOf('month')],
		}
	},

	saveSearchSettings() {
		let search = ModuleExtendedCDRs.getSearchText(true, true);
		let currentVariantId = $('#currentVariantId').val();
		let reportId = $('#currentReportNameID').val();
		let variantName = '';
		let minBillSec = $('#currentMinBillSec').val() || 0;
		let minBillSecComp = $('#currentMinBillSecComp').dropdown('get value') || $('#currentMinBillSecComp').attr('data-value') || '>';
		
		let data = {
			'search[value]': search,
			'reportNameID': reportId,
			'variantId': 	currentVariantId,
			'variantName': 	variantName,
			'minBillSec': 	minBillSec,
			'minBillSecComp': minBillSecComp
		};
		if(currentVariantId !== ''){
			let parent = $(`a[data-variant-id="${currentVariantId}"][data-report-id="${reportId}"]`);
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
			url: `${globalRootUrl}${idUrl}/saveSearchSettings`,
			type: 'POST',
			headers: {
				'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
				'X-Requested-With': 'XMLHttpRequest',
			},
			data: data,
			success: function(response) {
				if(currentVariantId === ''){
					$(`#${$('#currentReportNameID').val()}`).attr('data-search-text', encodeURIComponent(search));
					$(`#${$('#currentReportNameID').val()}`).attr('data-min-bill-sec', minBillSec);
					$(`#${$('#currentReportNameID').val()}`).attr('data-min-bill-sec-comp', minBillSecComp);
				}else{
					$(`a[data-variant-id="${currentVariantId}"][data-report-id="${reportId}"]`).attr('data-search-text', encodeURIComponent(search));
					$(`a[data-variant-id="${currentVariantId}"][data-report-id="${reportId}"]`).attr('data-min-bill-sec', minBillSec);
					$(`a[data-variant-id="${currentVariantId}"][data-report-id="${reportId}"]`).attr('data-min-bill-sec-comp', minBillSecComp);
				}
			},
			error: function(xhr, status, error) {
				console.error(error);
			}
		});
	},

	getReportTitle() {
		const reportNameID 	   = $('#currentReportNameID').val();
		const currentVariantId = $('#currentVariantId').val();
		if(currentVariantId === ''){
			return $(`#${reportNameID} div.content`).text().trim();
		}
		return $(`a[data-variant-id="${currentVariantId}"][data-report-id="${reportNameID}"] div.title`).text().trim();
	},

	/**
	 * Exports the numbers on the screen, or all calls behind one of them.
	 * @param {jQuery} $button - The pressed button.
	 * @param {string} type - "pdf" or "xlsx".
	 * @param {string} metric - The summary metric; empty for the report itself.
	 */
	exportDailyQueue($button, type, metric = '') {
		const $error = metric === '' ? $('#dailyQueueExportError') : $('#dailyQueueCallsExportError');
		const showError = key => $error.text(globalTranslate[`repModuleExtendedCDRs_DailyQueueResults_${key}`]).show();
		$error.hide();
		if ($button.hasClass('loading') || $button.hasClass('disabled')) {
			return;
		}
		if (metric !== '' && type === 'pdf' && ModuleExtendedCDRs.dailyQueueCallsTotal > ModuleExtendedCDRs.dailyQueuePdfMaxCalls) {
			showError('ExportPdfLimit');
			return;
		}
		const params = {
			reportNameID: ModuleExtendedCDRs.dailyQueueReportId,
			type,
			search: ModuleExtendedCDRs.dailyQueueShown.searchText,
			title: ModuleExtendedCDRs.getReportTitle(),
		};
		if (metric !== '') {
			params.metric = metric;
		}
		$button.addClass('loading');
		ModuleExtendedCDRs.authenticatedDownload(
			`${window.location.origin}/pbxcore/api/modules/${className}/exportHistory?${$.param(params)}`,
			`queue-results.${type}`,
		).then(success => {
			$button.removeClass('loading');
			if (!success) {
				showError('ExportError');
			}
		});
	},

	startCreateExcelPDF(type) {
		const reportNameID = $('#currentReportNameID').val();
		const title = ModuleExtendedCDRs.getReportTitle();
		const encodedSearch = encodeURIComponent(ModuleExtendedCDRs.getSearchText());
		const url = `${window.location.origin}/pbxcore/api/modules/${className}/exportHistory?reportNameID=${reportNameID}&type=${type}&search=${encodedSearch}&title=`+encodeURIComponent(title);
		ModuleExtendedCDRs.authenticatedDownload(url, `report.${type}`);
	},

	/**
	 * Downloads a protected PBXCore response with the current access token.
	 * Session credentials remain enabled for MikoPBX versions predating JWT authentication.
	 *
	 * @param {string} url
	 * @param {string} fallbackFilename
	 * @returns {Promise<boolean>} Whether the file was received.
	 */
	authenticatedDownload(url, fallbackFilename = 'download') {
		const headers = {};
		if (typeof TokenManager !== 'undefined' && TokenManager.accessToken) {
			headers.Authorization = `Bearer ${TokenManager.accessToken}`;
		}

		return fetch(url, {
			method: 'GET',
			headers: headers,
			credentials: 'same-origin',
		}).then(response => {
			if (!response.ok) {
				throw new Error(`Download failed with HTTP ${response.status}`);
			}

			let filename = fallbackFilename;
			const disposition = response.headers.get('Content-Disposition');
			if (disposition) {
				const encodedName = disposition.match(/filename\*=UTF-8''([^;]+)/i);
				const quotedName = disposition.match(/filename="?([^";]+)"?/i);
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

			return response.blob().then(blob => ({blob, filename}));
		}).then(({blob, filename}) => {
			const blobUrl = URL.createObjectURL(blob);
			const link = document.createElement('a');
			link.href = blobUrl;
			link.download = filename;
			document.body.appendChild(link);
			link.click();
			link.remove();
			URL.revokeObjectURL(blobUrl);
			return true;
		}).catch(error => {
			console.error('Authenticated download failed', error);
			return false;
		});
	},

	archiveRequest: null,

	archiveText(key) {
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
			Auth: 'Session expired or access denied. Refresh the page.',
		}[key];
	},

	archiveMessage(text, failed = false) {
		$('#recordingArchiveStatus').show().toggleClass('negative', failed).text(text);
	},

	archiveApi(action, search) {
		const headers = {};
		if (typeof TokenManager !== 'undefined' && TokenManager.accessToken) {
			headers.Authorization = `Bearer ${TokenManager.accessToken}`;
		}
		const options = {headers, credentials: 'same-origin', cache: 'no-store'};
		if (search !== undefined) {
			options.method = 'POST';
			headers['Content-Type'] = 'application/x-www-form-urlencoded';
			options.body = 'search=' + encodeURIComponent(search);
		}
		return fetch(`${window.location.origin}/pbxcore/api/modules/${className}/${action}`, options)
			.then(response => {
				if (response.status === 401 || response.status === 403) throw new Error('archive_auth');
				return response.json().then(data => {
					if (!response.ok) throw new Error(data.error || 'archive_build_failed');
					return data;
				});
			});
	},

	startRecordingArchive() {
		if (this.archiveRequest) return this.archiveRequest;
		const $button = $('#downloadRecords');
		$button.prop('disabled', true).addClass('loading').attr('aria-busy', 'true');
		this.archiveMessage(this.archiveText('Preparing'));
		const started = Date.now();
		const poll = job => {
			if (job.state === 'ready') {
				this.transferRecordingArchive(job);
				// Tell the user how many recordings of the selection could not be packed
				// (deleted from the PBX, or not available from external storage).
				if (job.missing > 0) {
					this.archiveMessage(this.archiveText('Missing').replace('{missing}', job.missing), true);
				} else {
					this.archiveMessage(this.archiveText('Started'));
				}
				// Keep a cached response from turning a double click into two native transfers.
				return new Promise(resolve => setTimeout(resolve, 1000));
			}
			if (job.state === 'failed') throw new Error(job.error || 'archive_build_failed');
			if (Date.now() - started > 245 * 60 * 1000) throw new Error('archive_worker_stopped');
			this.archiveMessage(job.state === 'queued' ? this.archiveText('Queued') :
				(job.total > 0 ? this.archiveText('Progress').replace('{done}', job.completed).replace('{total}', job.total) : this.archiveText('Preparing')));
			return new Promise(resolve => setTimeout(resolve, 1500))
				.then(() => this.archiveApi('archiveStatus?id=' + encodeURIComponent(job.id))).then(poll);
		};
		const reset = () => {
			this.archiveRequest = null;
			$button.prop('disabled', false).removeClass('loading').attr('aria-busy', 'false');
		};
		// Reserve synchronously, before any request or repeated click can run.
		this.archiveRequest = Promise.resolve().then(() => this.archiveApi('archiveJobs', this.getSearchText()))
			.then(poll).catch(error => {
				const key = {archive_has_no_valid_entries: 'Empty', archive_too_large: 'Large', archive_expired: 'Expired', archive_auth: 'Auth'}[error.message] || 'Error';
				this.archiveMessage(this.archiveText(key), true);
			}).then(reset, reset);
		return this.archiveRequest;
	},

	transferRecordingArchive(job) {
		let frame = document.getElementById('recordingArchiveDownload');
		if (!frame) {
			frame = document.createElement('iframe');
			frame.id = frame.name = 'recordingArchiveDownload';
			frame.hidden = true;
			frame.onload = () => {
				if (frame.contentDocument && frame.contentDocument.body && frame.contentDocument.body.textContent.trim()) {
					this.archiveMessage(this.archiveText('Error'), true);
				}
			};
			document.body.appendChild(frame);
		}
		const form = document.createElement('form');
		form.method = 'POST';
		form.action = `${window.location.origin}/pbxcore/api/modules/${className}/archiveFile`;
		form.target = frame.name;
		form.hidden = true;
		['id', 'ticket'].forEach(name => {
			const input = document.createElement('input');
			input.type = 'hidden'; input.name = name; input.value = job[name];
			form.appendChild(input);
		});
		document.body.appendChild(form);
		form.submit();
		form.remove();
	},

	getMaxWidth(data, key) {
		// Получаем максимальную длину содержимого в столбце
		let maxLength = key.length; // начинаем с длины заголовка
		data.forEach(row => {
			let length = (row[key] || '').toString().length;
			if (length > maxLength) maxLength = length;
		});
		return maxLength;
	},

	startDownload(){
		return ModuleExtendedCDRs.startRecordingArchive();
	},

	startDownloadHistory(){
		let startTime = ModuleExtendedCDRs.$dateRangeSelector.attr('data-start');
		let endTime   = ModuleExtendedCDRs.$dateRangeSelector.attr('data-end');
		if(startTime === undefined){
			startTime = moment().format('YYYY-MM-DD');
			endTime =  moment().endOf('day').format('YYYY-MM-DD HH:mm:ss')
		}
		let typeRec = 'inner';
		if($('#allRecord').checkbox('is checked')){
			typeRec = 'all';
		}else if($('#outRecord').checkbox('is checked')){
			typeRec = 'out';
		}
		let numbers = ModuleExtendedCDRs.$globalSearch.val();
		window.open('/pbxcore/api/modules/'+className+'/downloads-history?start='+startTime+'&end='+endTime+"&numbers="+encodeURIComponent(numbers)+"&type="+typeRec, '_blank');
	},

	/**
	 * Подготавливает список выбора
	 * @param selected
	 * @returns {[]}
	 */
	makeDropdownList(selectType, selected) {
		const values = [
			{
				name: ' --- ',
				value: '',
				selected: ('' === selected),
			}
		];
		$('#'+selectType+' option').each((index, obj) => {
			values.push({
				name: obj.text,
				value: obj.value,
				selected: (selected === obj.value),
			});
		});
		return values;
	},

	/**
	 * Обработка изменения группы в списке
	 */
	changeGroupInList(value, text, choice) {
		let tdInput = $(choice).closest('td').find('input');
		tdInput.attr('data-value', 	value);
		tdInput.attr('value', 		value);
		let currentRowId = $(choice).closest('tr').attr('id');
		let tableName    = $(choice).closest('table').attr('id').replace('-table', '');
		if (currentRowId !== undefined && tableName !== undefined) {
			window[className].sendChangesToServer(tableName, currentRowId);
		}
	},

	/**
	 * Send command to restart module workers after data changes,
	 * Also we can do it on TemplateConf->modelsEventChangeData method
	 */
	applyConfigurationChanges() {
		window[className].changeStatus('Updating');
		$.api({
			url: `${Config.pbxUrl}/pbxcore/api/modules/`+className+`/reload`,
			on: 'now',
			successTest(response) {
				// test whether a JSON response is valid
				return Object.keys(response).length > 0 && response.result === true;
			},
			onSuccess() {
				window[className].changeStatus('Connected');
			},
			onFailure() {
				window[className].changeStatus('Disconnected');
			},
		});
	},

	/**
	 * We can modify some data before form send
	 * @param settings
	 * @returns {*}
	 */
	cbBeforeSendForm(settings) {
		const result = settings;
		result.data = window[className].$formObj.form('get values');
		return result;
	},

	/**
	 * Some actions after forms send
	 */
	cbAfterSendForm() {
		window[className].applyConfigurationChanges();
	},

	/**
	 * Initialize form parameters
	 */
	initializeForm() {
		Form.$formObj = window[className].$formObj;
		Form.url = `${globalRootUrl}${idUrl}/save`;
		Form.validateRules = window[className].validateRules;
		Form.cbBeforeSendForm = window[className].cbBeforeSendForm;
		Form.cbAfterSendForm = window[className].cbAfterSendForm;
		Form.initialize();
	},

	/**
	 * Update the module state on form label
	 * @param status
	 */
	changeStatus(status) {
		switch (status) {
			case 'Connected':
				window[className].$moduleStatus
					.removeClass('grey')
					.removeClass('red')
					.addClass('green');
				window[className].$moduleStatus.html(globalTranslate.module_export_recordsConnected);
				break;
			case 'Disconnected':
				window[className].$moduleStatus
					.removeClass('green')
					.removeClass('red')
					.addClass('grey');
				window[className].$moduleStatus.html(globalTranslate.module_export_recordsDisconnected);
				break;
			case 'Updating':
				window[className].$moduleStatus
					.removeClass('green')
					.removeClass('red')
					.addClass('grey');
				window[className].$moduleStatus.html(`<i class="spinner loading icon"></i>${globalTranslate.module_export_recordsUpdateStatus}`);
				break;
			default:
				window[className].$moduleStatus
					.removeClass('green')
					.removeClass('red')
					.addClass('grey');
				window[className].$moduleStatus.html(globalTranslate.module_export_recordsDisconnected);
				break;
		}
	},
};

$(document).ready(() => {
	window[className].initialize();
});

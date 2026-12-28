/* global jQuery, Chart, hCaptchaSettingsBase, HCaptchaListPageBaseObject, HCaptchaEventsObject */

/**
 * @param HCaptchaEventsObject.ajaxUrl
 * @param HCaptchaEventsObject.bulkAction
 * @param HCaptchaEventsObject.bulkNonce
 * @param HCaptchaEventsObject.failed
 * @param HCaptchaEventsObject.failedLabel
 * @param HCaptchaEventsObject.succeed
 * @param HCaptchaEventsObject.succeedLabel
 * @param HCaptchaEventsObject.unit
 */

/**
 * Events page logic.
 *
 * @param {Object} $ jQuery instance.
 */
const events = function( $ ) {
	function initChart() {
		const ctx = document.getElementById( 'eventsChart' );
		const aspectRatio = window.innerWidth > 600 ? 3 : 2;
		const labels = window.hCaptchaChartLabels( HCaptchaEventsObject.succeed );

		new Chart( ctx, {
			type: 'bar',
			data: {
				datasets: [
					{
						label: HCaptchaEventsObject.succeedLabel,
						data: HCaptchaEventsObject.succeed,
						borderWidth: 1,
					},
					{
						label: HCaptchaEventsObject.failedLabel,
						data: HCaptchaEventsObject.failed,
						borderWidth: 1,
					},
				],
			},
			options: {
				responsive: true,
				maintainAspectRatio: true,
				aspectRatio,
				plugins: labels.plugins,
				scales: {
					x: {
						type: 'time',
						ticks: labels.ticks,
						time: {
							displayFormats: {
								millisecond: 'HH:mm:ss',
								second: 'HH:mm:ss',
								minute: 'HH:mm',
								hour: 'HH:mm',
								day: 'dd.MM.yyyy',
								week: 'dd.MM.yyyy',
								month: 'dd.MM.yyyy',
								quarter: 'dd.MM.yyyy',
								year: 'dd.MM.yyyy',
							},
							tooltipFormat: HCaptchaEventsObject.unit === 'second' ? 'dd.MM.yyyy HH:mm:ss' : 'dd.MM.yyyy HH:mm',
							unit: HCaptchaEventsObject.unit,
						},
					},
					y: {
						beginAtZero: true,
						ticks: {
							precision: 0,
						},
					},
				},
			},
		} );
	}

	function handleBulkAction( event ) {
		event.preventDefault();

		const button = event.currentTarget;

		if ( button.disabled ) {
			return;
		}

		const form = button.closest( 'form' );
		const formData = new FormData( form );

		const bulk = formData.get( 'action' );

		if ( bulk === '-1' ) {
			hCaptchaSettingsBase.showErrorMessage( HCaptchaListPageBaseObject.noAction );

			return;
		}

		const ids = formData.getAll( 'bulk-checkbox[]' );

		if ( ! ids.length ) {
			hCaptchaSettingsBase.showErrorMessage( HCaptchaListPageBaseObject.noItems );

			return;
		}

		const data = {
			action: HCaptchaEventsObject.bulkAction,
			nonce: HCaptchaEventsObject.bulkNonce,
			bulk,
			ids: JSON.stringify( ids ),
		};

		button.disabled = true;

		$.post( {
			url: HCaptchaEventsObject.ajaxUrl,
			data,
			beforeSend: () => hCaptchaSettingsBase.showSuccessMessage( HCaptchaListPageBaseObject.DoingBulk ),
		} )
			.done( function( response ) {
				if ( response?.success !== true || typeof response.data !== 'string' || ! response.data.trim() ) {
					button.disabled = false;
					const message = response?.success === false && typeof response.data === 'string' && response.data.trim();
					hCaptchaSettingsBase.showErrorMessage( message || HCaptchaListPageBaseObject.bulkError );

					return;
				}

				window.hCaptchaBulkNotice.save( HCaptchaEventsObject.bulkAction, response.data );
				window.location.reload();
			} )
			.fail(
				function( response, status ) {
					button.disabled = false;
					const message = status !== 'parsererror' && response.statusText;
					hCaptchaSettingsBase.showErrorMessage( message || HCaptchaListPageBaseObject.bulkError );
				},
			);
	}

	initChart();

	hCaptchaSettingsBase.showSuccessMessage( window.hCaptchaBulkNotice.take( HCaptchaEventsObject.bulkAction ) );
	document.getElementById( 'doaction' )?.addEventListener( 'click', handleBulkAction );
};

window.hCaptchaEvents = events;

jQuery( document ).ready( events );

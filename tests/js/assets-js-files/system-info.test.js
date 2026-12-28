// noinspection JSUnresolvedFunction,JSUnresolvedVariable

const defaultSystemInfoObject = {
	successMsg: 'Copied to clipboard!',
	errorMsg: 'Failed to copy.',
	OKBtnText: 'OK',
};

const kaggDialogMock = {
	confirm: jest.fn(),
};

global.HCaptchaSystemInfoObject = { ...defaultSystemInfoObject };
global.kaggDialog = kaggDialogMock;

// jsdom does not implement navigator.clipboard — provide a manual mock.
const clipboardMock = {
	writeText: jest.fn(),
};

Object.defineProperty( navigator, 'clipboard', {
	value: clipboardMock,
	configurable: true,
} );

function getDom() {
	return `
<div id="hcaptcha-system-info-wrap">
	<span class="helper">Copy</span>
	<textarea id="hcaptcha-system-info">System info text</textarea>
</div>
	`.trim();
}

function bootSystemInfo() {
	jest.resetModules();
	document.body.innerHTML = getDom();
	global.HCaptchaSystemInfoObject = { ...defaultSystemInfoObject };
	jest.isolateModules( () => {
		require( '../../../assets/js/system-info.js' );
	} );
	document.dispatchEvent( new Event( 'DOMContentLoaded' ) );
}

describe( 'system-info.js', () => {
	beforeAll( bootSystemInfo );

	beforeEach( () => {
		kaggDialogMock.confirm.mockClear();
		clipboardMock.writeText.mockClear();
	} );

	test( 'copies to clipboard and shows success dialog on success', async () => {
		clipboardMock.writeText.mockResolvedValue( undefined );

		document.querySelector( '#hcaptcha-system-info-wrap .helper' ).click();

		await Promise.resolve();

		expect( clipboardMock.writeText ).toHaveBeenCalledWith( 'System info text' );
		expect( kaggDialogMock.confirm ).toHaveBeenCalledWith( expect.objectContaining( {
			title: defaultSystemInfoObject.successMsg,
			type: 'info',
			buttons: { ok: { text: defaultSystemInfoObject.OKBtnText } },
		} ) );
	} );

	test.each( [ undefined, {}, { writeText: jest.fn( () => {
		throw new Error( 'denied' );
	} ) } ] )( 'reports missing or blocked clipboard access (%p)', async ( clipboard ) => {
		Object.defineProperty( navigator, 'clipboard', { value: clipboard, configurable: true } );

		try {
			document.querySelector( '#hcaptcha-system-info-wrap .helper' ).click();
			await Promise.resolve();

			expect( kaggDialogMock.confirm ).toHaveBeenCalledTimes( 1 );
			expect( kaggDialogMock.confirm ).toHaveBeenCalledWith( expect.objectContaining( {
				title: defaultSystemInfoObject.errorMsg,
			} ) );
		} finally {
			Object.defineProperty( navigator, 'clipboard', { value: clipboardMock, configurable: true } );
		}
	} );

	test( 'shows error dialog when clipboard write fails', async () => {
		clipboardMock.writeText.mockRejectedValue( new Error( 'denied' ) );

		document.querySelector( '#hcaptcha-system-info-wrap .helper' ).click();

		await Promise.resolve();

		expect( clipboardMock.writeText ).toHaveBeenCalledWith( 'System info text' );
		expect( kaggDialogMock.confirm ).toHaveBeenCalledWith( expect.objectContaining( {
			title: defaultSystemInfoObject.errorMsg,
			type: 'info',
			buttons: { ok: { text: defaultSystemInfoObject.OKBtnText } },
		} ) );
	} );
} );

import { afterEach, expect, it, vi } from 'vitest';
import { createWidgets, connectForms } from './widget';
import type { TurnstileOptions } from './types';

it.each( [ 'contact', 'inquiry' ] )(
	'cancels stale %s proof replays and respects a native draft update',
	async ( action ) => {
		document.body.innerHTML = `<form><input name="message"><div data-linker-turnstile="${ action }"></div><button>Send</button></form>`;
		const form = document.forms[ 0 ];
		let proof: ( token: string ) => void;
		const mount = vi.fn( ( _marker, _action, onToken ) => {
			proof = onToken;
			return () => {};
		} );
		connectForms( document, { mount, refresh: vi.fn() } );
		const resume = vi
			.spyOn( form, 'requestSubmit' )
			.mockImplementation( () => {} );
		const button = form.querySelector( 'button' )!;
		const submit = ( submitter?: HTMLButtonElement ) =>
			form.dispatchEvent(
				new SubmitEvent( 'submit', {
					bubbles: true,
					cancelable: true,
					submitter,
				} )
			);
		document.addEventListener(
			'submit',
			( event ) => event.preventDefault(),
			{ capture: true, once: true }
		);
		expect( submit() ).toBe( false );
		expect( mount ).not.toHaveBeenCalled();
		expect( submit( button ) ).toBe( false );
		expect( submit() ).toBe( false );
		proof!( 'token' );
		form.querySelector( 'input' )!.dispatchEvent(
			new Event( 'input', { bubbles: true } )
		);
		await Promise.resolve();
		expect( resume ).not.toHaveBeenCalled();
		proof!( '' );
		expect( submit( button ) ).toBe( false );
		expect( submit() ).toBe( false );
		proof!( 'fresh' );
		proof!( 'second callback' );
		await Promise.resolve();
		expect( resume ).toHaveBeenCalledExactlyOnceWith( button );
	}
);

afterEach( () => {
	document.body.replaceChildren();
	delete window.turnstile;
} );

it( 'leaves an ordinary product or draft page untouched', () => {
	document.body.innerHTML = '<a href="/product/battery/">Battery</a>';
	const api = { render: vi.fn(), remove: vi.fn(), reset: vi.fn() };
	window.turnstile = api;
	const widgets = createWidgets( {
		siteKey: 'public-key',
		supportEmail: 'sales@de-linker.com',
		language: 'en',
	} );
	connectForms( document, widgets );
	expect( api.render ).not.toHaveBeenCalled();
	expect( document.querySelector( 'script[src*="cloudflare"]' ) ).toBeNull();
} );

it( 'uses a fresh native response after expiry and keeps typed form fields', async () => {
	document.body.innerHTML =
		'<form><input name="message" value="My battery"><div data-linker-turnstile="contact"></div></form>';
	let options: TurnstileOptions;
	const api = {
		render: vi.fn( ( _el: HTMLElement, value: TurnstileOptions ) => {
			options = value;
			return 'widget-1';
		} ),
		reset: vi.fn(),
		remove: vi.fn(),
	};
	window.turnstile = api;
	const widgets = createWidgets( {
		siteKey: 'public-key',
		supportEmail: 'sales@de-linker.com',
		language: 'de',
	} );
	connectForms( document, widgets );
	expect( api.render ).not.toHaveBeenCalled();
	document.forms[ 0 ].dispatchEvent( new Event( 'focusin' ) );
	await vi.waitFor( () => expect( api.render ).toHaveBeenCalledOnce() );
	expect( options!.action ).toBe( 'contact' );
	expect( options!.sitekey ).toBe( 'public-key' );
	expect( options!.language ).toBe( 'de' );
	options![ 'expired-callback' ]();
	expect( options! ).toMatchObject( {
		'refresh-expired': 'auto',
		retry: 'auto',
		theme: 'light',
	} );
	expect( api.reset ).not.toHaveBeenCalled();
	expect( new FormData( document.forms[ 0 ] ).get( 'message' ) ).toBe(
		'My battery'
	);
} );

it( 'keeps an incomplete protected form on screen and allows native submission once verified', async () => {
	document.body.innerHTML =
		'<form><input name="message" value="My battery"><div data-linker-turnstile="contact"></div></form>';
	let options: TurnstileOptions;
	window.turnstile = {
		render: vi.fn( ( _el: HTMLElement, value: TurnstileOptions ) => {
			options = value;
			return 'one';
		} ),
		reset: vi.fn(),
		remove: vi.fn(),
	};
	connectForms(
		document,
		createWidgets( {
			siteKey: 'public-key',
			supportEmail: 'sales@de-linker.com',
			language: 'de',
		} )
	);
	const form = document.forms[ 0 ];
	const submit = () =>
		form.dispatchEvent(
			new Event( 'submit', { bubbles: true, cancelable: true } )
		);
	expect( window.turnstile!.render ).not.toHaveBeenCalled();
	const resume = vi
		.spyOn( form, 'requestSubmit' )
		.mockImplementation( () => {} );
	expect( submit() ).toBe( false );
	await vi.waitFor( () =>
		expect( window.turnstile!.render ).toHaveBeenCalledOnce()
	);
	expect( form.querySelector( '[role="status"]' ) ).toHaveTextContent(
		'Verifying, please wait…'
	);
	expect( new FormData( form ).get( 'message' ) ).toBe( 'My battery' );
	options![ 'error-callback' ]( '200500' );
	options![ 'expired-callback' ]();
	expect( resume ).not.toHaveBeenCalled();
	options!.callback( 'response-token' );
	await vi.waitFor( () => expect( resume ).toHaveBeenCalledTimes( 1 ) );
	options!.callback( 'next-token' );
	expect( resume ).toHaveBeenCalledTimes( 1 );
	expect( submit() ).toBe( true );
	options![ 'expired-callback' ]();
	expect( submit() ).toBe( false );
} );

it.each( [ 'focusin', 'pointerdown', 'touchstart' ] )(
	'starts verification once on %s within the inline form',
	async ( type ) => {
		document.body.innerHTML =
			'<form><input><div data-linker-turnstile="inquiry"></div></form>';
		const api = { render: vi.fn(), reset: vi.fn(), remove: vi.fn() };
		window.turnstile = api;
		connectForms(
			document,
			createWidgets( {
				siteKey: 'public-key',
				supportEmail: '',
				language: 'en',
			} )
		);
		expect( api.render ).not.toHaveBeenCalled();
		const input = document.querySelector( 'input' )!;
		input.dispatchEvent( new Event( type, { bubbles: true } ) );
		input.dispatchEvent( new Event( 'focusin', { bubbles: true } ) );
		await vi.waitFor( () => expect( api.render ).toHaveBeenCalledOnce() );
	}
);

it( 'loads the inline widget when its slot enters the viewport', async () => {
	document.body.innerHTML =
		'<form><div data-linker-turnstile="contact"></div></form>';
	let intersect: ( entries: { isIntersecting: boolean }[] ) => void;
	const disconnect = vi.fn();
	class Observer {
		constructor( callback: typeof intersect ) {
			intersect = callback;
		}
		observe() {}
		disconnect = disconnect;
	}
	vi.stubGlobal( 'IntersectionObserver', Observer );
	try {
		const api = { render: vi.fn(), reset: vi.fn(), remove: vi.fn() };
		window.turnstile = api;
		connectForms(
			document,
			createWidgets( {
				siteKey: 'public-key',
				supportEmail: '',
				language: 'en',
			} )
		);
		intersect!( [ { isIntersecting: false } ] );
		expect( api.render ).not.toHaveBeenCalled();
		intersect!( [ { isIntersecting: true } ] );
		await vi.waitFor( () => expect( api.render ).toHaveBeenCalledOnce() );
		expect( disconnect ).toHaveBeenCalledOnce();
	} finally {
		vi.unstubAllGlobals();
	}
} );

it( 'loads only for an open quote panel and waits to render if the visitor leaves it', async () => {
	document.body.innerHTML =
		'<dialog><section data-inq-panel="quote" hidden><form><div data-linker-turnstile="contact"></div></form></section></dialog>';
	const dialog = document.querySelector( 'dialog' )!;
	const panel = dialog.querySelector( 'section' )!;
	const script = () =>
		document.head.querySelector< HTMLScriptElement >(
			'script[src*="challenges.cloudflare.com"]'
		);
	connectForms(
		document,
		createWidgets( {
			siteKey: 'public-key',
			supportEmail: '',
			language: 'en',
		} )
	);
	dialog.open = true;
	await Promise.resolve();
	expect( script() ).toBeNull();
	panel.hidden = false;
	await vi.waitFor( () => expect( script() ).not.toBeNull() );
	panel.hidden = true;
	const api = {
		render: vi.fn().mockReturnValue( 'quote-widget' ),
		reset: vi.fn(),
		remove: vi.fn(),
	};
	try {
		window.turnstile = api;
		script()!.dispatchEvent( new Event( 'load' ) );
		await Promise.resolve();
		expect( api.render ).not.toHaveBeenCalled();
		dialog.open = false;
		panel.hidden = false;
		await Promise.resolve();
		expect( api.render ).not.toHaveBeenCalled();
		dialog.open = true;
		await vi.waitFor( () => expect( api.render ).toHaveBeenCalledOnce() );
		dialog.open = false;
		await vi.waitFor( () =>
			expect( api.remove ).toHaveBeenCalledWith( 'quote-widget' )
		);
	} finally {
		script()?.remove();
	}
} );

it( 'loads on a Genie transfer, not chat, and can retry a failed script in place', async () => {
	const container = document.createElement( 'div' );
	document.body.append( container );
	const response = vi.fn();
	const widgets = createWidgets( {
		siteKey: 'public-key',
		supportEmail: 'sales@de-linker.com',
		language: 'en',
	} );
	expect( document.head.querySelector( 'script' ) ).toBeNull();
	const close = widgets.mount( container, 'genie_inquiry', response );
	const retry = container.querySelector< HTMLButtonElement >(
		'button.btn-secondary'
	)!;
	expect( retry ).toHaveAttribute( 'hidden' );
	const script = document.head.querySelector( 'script' )!;
	expect( script.src ).toMatch(
		/^https:\/\/challenges\.cloudflare\.com\/turnstile\/v0\/api\.js\?render=explicit$/
	);
	script.dispatchEvent( new Event( 'error' ) );
	await vi.waitFor( () =>
		expect( container.textContent ).toContain( 'sales@de-linker.com' )
	);
	expect( response ).toHaveBeenLastCalledWith( '' );
	let options: TurnstileOptions;
	const api = {
		render: vi.fn( ( _target: HTMLElement, opt: TurnstileOptions ) => {
			options = opt;
			return 'genie-transfer';
		} ),
		reset: vi.fn(),
		remove: vi.fn(),
	};
	window.turnstile = api;
	expect( retry ).not.toHaveAttribute( 'hidden' );
	retry.click();
	await vi.waitFor( () => expect( api.render ).toHaveBeenCalledOnce() );
	options!.callback( 'native-response' );
	expect( response ).toHaveBeenLastCalledWith( 'native-response' );
	widgets.refresh( container );
	expect( response ).toHaveBeenLastCalledWith( '' );
	expect( api.reset ).toHaveBeenCalledWith( 'genie-transfer' );
	close();
	expect( api.remove ).toHaveBeenCalledWith( 'genie-transfer' );
} );

it( 'mounts the registration widget once the final pane has a width', async () => {
	document.body.innerHTML =
		'<form data-linker-register data-active-step="1"><div data-linker-turnstile="registration"></div></form>';
	const marker = document.querySelector< HTMLElement >(
		'[data-linker-turnstile]'
	)!;
	const form = document.forms[ 0 ];
	let width = 0;
	Object.defineProperty( marker, 'clientWidth', { get: () => width } );
	let resized: () => void;
	class Observer {
		constructor( callback: () => void ) {
			resized = callback;
		}
		observe() {}
		disconnect() {}
	}
	vi.stubGlobal( 'ResizeObserver', Observer );
	try {
		const render = vi.fn().mockReturnValue( 'register' );
		window.turnstile = { render, reset: vi.fn(), remove: vi.fn() };
		connectForms(
			document,
			createWidgets( {
				siteKey: 'public-key',
				supportEmail: 'sales@de-linker.com',
				language: 'de',
			} )
		);
		width = 360;
		resized!();
		expect( render ).not.toHaveBeenCalled();
		form.dataset.activeStep = '2';
		resized!();
		await vi.waitFor( () => expect( render ).toHaveBeenCalledOnce() );
		const options = render.mock.calls[ 0 ][ 1 ] as TurnstileOptions;
		expect( options.size ).toBe( 'flexible' );
		options[ 'error-callback' ]( '200500' );
		expect( marker.dataset.turnstileError ).toBe( '200500' );
		expect( marker.querySelector( 'button' ) ).toHaveAttribute( 'hidden' );
		options[ 'error-callback' ]( '300030' );
		expect( marker.querySelector( 'button' ) ).not.toHaveAttribute(
			'hidden'
		);
		options.callback( 'response-token' );
		expect( marker.dataset.turnstileError ).toBeUndefined();
	} finally {
		vi.unstubAllGlobals();
	}
} );

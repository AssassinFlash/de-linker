import { afterEach, expect, it, vi } from 'vitest';
import { connectForms } from './widget';

afterEach( () => {
	document.body.replaceChildren();
	vi.unstubAllGlobals();
	vi.resetModules();
} );

function nativeForm() {
	const form = document.forms[ 0 ];
	const button = form.querySelector( 'button' )!;
	const response = form.querySelector< HTMLInputElement >(
		'[name="cf-turnstile-response"]'
	)!;
	let proof: ( token: string ) => void;
	connectForms( document, {
		mount: ( _marker, _action, onToken ) => {
			proof = ( token ) => {
				response.value = token;
				onToken!( token );
			};
			return () => {};
		},
		refresh: vi.fn(),
	} );
	const posts: FormData[] = [];
	const submit = ( submitter?: HTMLElement | null ) => {
		const event = new SubmitEvent( 'submit', {
			bubbles: true,
			cancelable: true,
			submitter,
		} );
		if ( form.dispatchEvent( event ) ) {
			posts.push( new FormData( form ) );
		}
	};
	const replay = vi
		.spyOn( form, 'requestSubmit' )
		.mockImplementation( submit );
	return {
		form,
		button,
		submit,
		replay,
		posts,
		verify: ( value: string ) => proof( value ),
	};
}

it.each( [ true, false ] )(
	'one contact POST survives clicks and Enter with proof first %s',
	async ( proofFirst ) => {
		document.body.innerHTML = `<form class="linker-contact-form" data-linker-contact-shell="1" data-linker-contact-session-url="/session">
		<input name="linker_contact_nonce"><input name="linker_request_id"><input name="message" value="Hello">
		<div data-linker-turnstile="contact"><input name="cf-turnstile-response"></div>
		<p hidden data-contact-session-error></p><button>Send</button></form>`;
		const session = Promise.withResolvers< Response >();
		const fetchSession = vi.fn( () => session.promise );
		vi.stubGlobal( 'fetch', fetchSession );
		if ( proofFirst ) {
			await vi.importActual( '../../assets/contact-shell.js' );
		}
		const { form, button, submit, replay, posts, verify } = nativeForm();
		if ( ! proofFirst ) {
			await vi.importActual( '../../assets/contact-shell.js' );
		}
		submit( button );
		submit();
		if ( proofFirst ) {
			verify( 'proof' );
		}
		await Promise.resolve();
		expect( replay ).not.toHaveBeenCalled();
		session.resolve(
			Response.json( { nonce: 'nonce', requestId: 'one' } )
		);
		await vi.waitFor( () =>
			expect( form.dataset.linkerContactReady ).toBe( '1' )
		);
		expect( replay ).toHaveBeenCalledTimes( proofFirst ? 1 : 0 );
		if ( ! proofFirst ) {
			verify( 'proof' );
		}
		await vi.waitFor( () => expect( posts ).toHaveLength( 1 ) );
		submit();
		submit( button );
		expect( fetchSession ).toHaveBeenCalledOnce();
		expect( replay ).toHaveBeenCalledExactlyOnceWith( button );
		expect( posts ).toHaveLength( 1 );
		expect( Object.fromEntries( posts[ 0 ] ) ).toMatchObject( {
			linker_contact_nonce: 'nonce',
			linker_request_id: 'one',
			'cf-turnstile-response': 'proof',
			message: 'Hello',
		} );
	}
);

it( 'waits for the proof callback before marking a native Woo inquiry in flight', async () => {
	document.body.innerHTML = `<div class="linker-inquiry"><form class="linker-inquiry-form">
		<input name="message" value="Hello"><div data-linker-turnstile="inquiry"><input name="cf-turnstile-response" value="stale"></div>
		<button type="submit">Send</button></form></div>`;
	await vi.importActual( '../../assets/account-ui.js' );
	const { form, button, submit, replay, posts, verify } = nativeForm();
	submit( button );
	submit();
	expect( form.dataset.accountState ).toBeUndefined();
	expect( posts ).toHaveLength( 0 );
	verify( 'fresh-proof' );
	await Promise.resolve();
	expect( form.dataset.accountState ).toBe( 'submitting' );
	submit();
	expect( replay ).toHaveBeenCalledExactlyOnceWith( button );
	expect( posts ).toHaveLength( 1 );
	expect( posts[ 0 ].get( 'cf-turnstile-response' ) ).toBe( 'fresh-proof' );
} );

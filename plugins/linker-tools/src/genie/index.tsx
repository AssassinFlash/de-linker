import { createRoot } from '@wordpress/element';
import { readConversationConfig } from './config';
import { Surface } from './Surface';
import { shadowCss } from './shadowCss';
import './genie.css';

// The lazy loader runs after the page's one dock or workspace mount is present.
const host = document.querySelector< HTMLElement >(
	'[data-linker-app="genie"]'
);
if ( host && ! host.shadowRoot ) {
	const root = host.attachShadow( { mode: 'open' } );
	const style = document.createElement( 'style' );
	style.textContent = shadowCss;
	const mount = document.createElement( 'div' );
	root.append( style, mount );
	createRoot( mount ).render(
		<Surface config={ readConversationConfig( host ) } />
	);
}

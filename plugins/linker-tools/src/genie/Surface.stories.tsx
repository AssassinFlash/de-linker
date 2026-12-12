import type { Meta, StoryObj } from '@storybook/react-vite';
import { createPortal, useState } from '@wordpress/element';
import { readConfig } from './config';
import { Surface } from './Surface';
import { shadowCss } from './shadowCss';

function Dock() {
	const [ root, setRoot ] = useState< ShadowRoot >();
	const [ config ] = useState( () =>
		readConfig( document.createElement( 'div' ) )
	);
	return (
		<>
			<button
				type="button"
				onClick={ ( event ) =>
					window.dispatchEvent(
						new CustomEvent( 'linker-genie-open', {
							detail: { opener: event.currentTarget },
						} )
					)
				}
			>
				Open
			</button>
			<div
				ref={ ( node ) => {
					if ( node && ! node.shadowRoot ) {
						setRoot( node.attachShadow( { mode: 'open' } ) );
					}
				} }
			/>
			{ root &&
				createPortal(
					<>
						<style>{ shadowCss }</style>
						<Surface config={ config } />
					</>,
					root
				) }
		</>
	);
}
const meta = { title: 'Genie/Surface', component: Dock } satisfies Meta<
	typeof Dock
>;
export default meta;
export const English: StoryObj< typeof meta > = {};

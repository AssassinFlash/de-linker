import type { GenieConfig } from './config';
import type { Context } from './transport';

export function pageContext(
	config: GenieConfig,
	{ opener, solution }: { opener?: HTMLElement; solution?: number }
): Context {
	if ( opener?.hasAttribute( 'data-linker-genie-planning' ) ) {
		let context: Context | undefined;
		const receive = ( event: Event ) => {
			context = ( event as CustomEvent< Context > ).detail;
		};
		window.addEventListener( 'linker-genie-planning-context', receive );
		window.dispatchEvent(
			new CustomEvent( 'linker-genie-planning-context-request', {
				detail: { opener },
			} )
		);
		window.removeEventListener( 'linker-genie-planning-context', receive );
		if ( context ) {
			return context;
		}
	}
	return {
		page: solution
			? { ...config.page, solution_id: solution }
			: config.page,
	};
}

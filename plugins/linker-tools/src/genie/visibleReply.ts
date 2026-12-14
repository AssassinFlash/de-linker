import { getToolName, isToolUIPart, type UIMessage } from 'ai';

type Output = Record< string, unknown >;
type Link = ( url: string ) => string;

function text( value: unknown ): value is string {
	return typeof value === 'string' && !! value.trim();
}

function object( value: unknown ): value is Output {
	return !! value && typeof value === 'object' && ! Array.isArray( value );
}

function rows( value: unknown ): Output[] {
	return Array.isArray( value ) && value.every( object ) ? value : [];
}

function comparison( result: Output ) {
	const models = rows( result.models )
		.map( ( item ) => item.model )
		.filter( text );
	return (
		new Set( models ).size >= 2 &&
		rows( result.rows ).some( ( row ) => {
			const values = row.values;
			return (
				text( row.parameter ) &&
				object( values ) &&
				models.some(
					( model ) =>
						text( values[ model ] ) ||
						Number.isFinite( values[ model ] )
				)
			);
		} )
	);
}

// Mirror the six Cards renderers. A heading or follow-up button alone does
// not tell the reader what happened to their question.
function visibleCard( name: string, result: Output, link: Link ) {
	switch ( name ) {
		case 'search_ci_products':
			return rows( result.items ).some(
				( item ) =>
					text( item.title ) || text( item.model ) || text( item.sku )
			);
		case 'compare_ci_products':
			return comparison( result );
		case 'check_compatibility_and_docs':
			return (
				text( result.summary ) ||
				rows( result.citations ).some(
					( doc ) =>
						text( doc.page_url ) &&
						link( doc.page_url ) &&
						typeof doc.page === 'number' &&
						doc.page > 0
				)
			);
		case 'build_configurator_prefill':
			return (
				text( result.summary ) ||
				( text( result.url ) && !! link( result.url ) )
			);
		case 'match_bom_or_nameplate':
			return (
				text( result.summary ) ||
				( Array.isArray( result.unmatched ) &&
					result.unmatched.some( text ) ) ||
				rows( result.items ).some(
					( item ) =>
						( text( item.sku ) || text( item.title ) ) &&
						typeof item.quantity === 'number' &&
						item.quantity > 0
				)
			);
		case 'open_b2b_handoff_or_draft_inquiry':
			return result.kind === 'inquiry' || result.kind === 'handoff';
		default:
			return false;
	}
}

export function hasVisibleReply( parts: UIMessage[ 'parts' ], link: Link ) {
	let visible = false;
	for ( const part of parts ) {
		if ( part.type === 'text' && text( part.text ) ) {
			visible = true;
		}
		if ( ! isToolUIPart( part ) ) {
			continue;
		}
		// A later tool failure invalidates even an earlier text delta.
		if ( part.state !== 'output-available' ) {
			return false;
		}
		if ( object( part.output ) ) {
			if ( part.output.error || part.output.ok === false ) {
				return false;
			}
			if (
				text( part.toolCallId ) &&
				visibleCard( getToolName( part ), part.output, link )
			) {
				visible = true;
			}
		}
	}
	return visible;
}

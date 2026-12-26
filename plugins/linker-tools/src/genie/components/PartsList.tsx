import type { ReactNode } from 'react';
import { __ } from '@wordpress/i18n';
import type { ProductIdentity } from './ProductHeading';
import { SiteLink } from './SiteLink';

export interface PartsResult {
	items: ( Pick< ProductIdentity, 'title' | 'sku' | 'url' > & {
		product_id: number;
		quantity: number;
	} )[];
	summary: string;
	unmatched: string[];
	quantity_required?: string[];
	truncated?: boolean;
}

export function PartsList( {
	result,
	children,
}: {
	result: PartsResult;
	children: ReactNode;
} ) {
	const pending = result.quantity_required ?? [];
	const needsQuantity = new Set( pending );
	const missing = result.unmatched?.filter(
		( row ) => ! needsQuantity.has( row )
	);

	const ready =
		!! result.items?.length &&
		result.truncated === false &&
		! pending.length &&
		result.unmatched?.length === 0;
	return (
		<div className="g-parts">
			<strong className="g-parts-head">
				{ __( 'Parts list', 'linker-tools' ) }
			</strong>
			{ result.summary }
			{ result.items?.map( ( item ) => (
				<div className="g-parts-row" key={ item.product_id }>
					<SiteLink href={ item.url }>
						{ item.sku || item.title }
					</SiteLink>
					<span>× { item.quantity }</span>
				</div>
			) ) }
			{ pending.map( ( model, index ) => (
				<div className="g-parts-row g-parts-pending" key={ index }>
					<bdi>{ model }</bdi>
					<span>× ?</span>
				</div>
			) ) }
			{ !! missing?.length && (
				<div className="g-parts-missing">
					{ __( 'No match', 'linker-tools' ) } ·{ ' ' }
					{ missing.join( ', ' ) }
				</div>
			) }
			{ ready && children }
		</div>
	);
}

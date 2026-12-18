import { ProductHeading, type ProductIdentity } from './ProductHeading';
import type { ReactNode } from 'react';
import { __ } from '@wordpress/i18n';
import { SiteLink as Link } from './SiteLink';
import type { GenieConfig } from '../config';
import { siteLink } from '../transport';

export interface Product extends ProductIdentity {
	product_id: number;
	datasheet_url: string;
	key_specs: { label: string; value: string }[];
	price_visible: boolean;
	price?: string;
	price_line?: string;
	in_stock?: boolean;
	draft_action_payload?: { product_id: number; quantity: number };
}

export function ProductCard( {
	item,
	config,
	children,
}: {
	item: Product;
	config: Pick< GenieConfig, 'projectSupply' | 'supplyRequest' >;
	children: ReactNode;
} ) {
	const supply =
		item.in_stock === true ? config.projectSupply : config.supplyRequest;
	return (
		<article className="g-pcard">
			<div className="g-pcard-body">
				<ProductHeading item={ item } />
				{ !! item.key_specs?.length && (
					<dl className="g-pcard-specs">
						{ item.key_specs.map( ( pair ) => (
							<div key={ pair.label }>
								<dt>{ pair.label }</dt>
								<dd>{ pair.value }</dd>
							</div>
						) ) }
					</dl>
				) }
				{ supply && (
					<span className="g-pcard-availability">{ supply }</span>
				) }
				{ item.price_visible && (
					<strong>{ item.price_line || item.price }</strong>
				) }
				<div className="g-pcard-acts">
					{ siteLink( item.datasheet_url ) && (
						<Link
							className="g-pcard-cta"
							href={ item.datasheet_url }
						>
							{ __( 'Datasheet', 'linker-tools' ) } →
						</Link>
					) }
					{ item.draft_action_payload && children }
				</div>
			</div>
		</article>
	);
}

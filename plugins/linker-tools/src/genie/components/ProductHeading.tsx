import { useState } from 'react';
import { siteLink } from '../transport';
import { SiteLink } from './SiteLink';

export interface ProductIdentity {
	title: string;
	sku: string;
	model: string;
	url: string;
	image_url: string;
	brand?: string;
}

// Keep the last digit with its unit without touching the original model or Woo data.
function titleText( title: string ) {
	return title.replace( /(\d) +(?=(?:[kM]?W(?:p|h)?|kVA)\b)/gu, '$1\u00a0' );
}

function ProductPhoto( { src, brand }: { src: string; brand?: string } ) {
	const [ status, setStatus ] = useState< 'loading' | 'ready' | 'failed' >(
		'loading'
	);
	return (
		<div className="g-pcard-pedestal" aria-hidden="true">
			{ status !== 'ready' && (
				<span>
					<svg
						width="24"
						height="24"
						viewBox="0 0 24 24"
						fill="none"
						stroke="currentColor"
						strokeWidth="1.5"
						strokeLinejoin="round"
					>
						<rect x="2.75" y="4" width="18.5" height="16" rx="3" />
						<circle cx="8" cy="9" r="1.5" />
						<path d="M3 17l5-4 3 2 5-5 5 5" />
					</svg>
					{ brand }
				</span>
			) }
			{ status !== 'failed' && (
				<img
					src={ src }
					alt=""
					onLoad={ () => setStatus( 'ready' ) }
					onError={ () => setStatus( 'failed' ) }
				/>
			) }
		</div>
	);
}

export function ProductHeading( { item }: { item: ProductIdentity } ) {
	const image = siteLink( item.image_url );
	return (
		<div className="g-pcard-heading">
			{ image && (
				<ProductPhoto
					key={ image }
					src={ image }
					brand={ item.brand }
				/>
			) }
			<div>
				{ item.sku && (
					<span className="g-pcard-sku">{ item.sku }</span>
				) }
				<SiteLink className="g-pcard-title" href={ item.url }>
					{ titleText( item.title || item.model || '' ) }
				</SiteLink>
			</div>
		</div>
	);
}

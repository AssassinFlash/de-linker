/**
 * The Genie card states stock the way the product page does (#415):
 * "Project supply — lead time in quotation" or "Availability on project request", never a blank badge.
 */

/**
 * External dependencies
 */
import { act, render, screen } from '@testing-library/react';
import { afterEach, expect, test, vi } from 'vitest';

/**
 * WordPress dependencies
 */
import { resetLocaleData, setLocaleData } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import germanGenie from '../../languages/linker-tools-de_DE_formal-c2be3a742ec1f5e619cd2beb8d234138.json';
import type { storeClient } from './api/store';
import { GenieCards } from './components/GenieCard';

afterEach( () => {
	resetLocaleData( {}, 'linker-tools' );
} );

function store( inStock: boolean ): ReturnType< typeof storeClient > {
	return {
		products: vi.fn( async () => [
			{
				id: 4107,
				name: 'SAJ H2-10K-T3',
				permalink: 'https://de-linker.test/product/saj-h2-10k-t3/',
				images: [],
				is_in_stock: inStock,
			},
		] ),
	} as unknown as ReturnType< typeof storeClient >;
}

async function card( inStock: boolean, locale: 'en' | 'de' ) {
	await act( async () => {
		render(
			<GenieCards
				products={ [ 4107 ] }

				store={ store( inStock ) }
				locale={ locale }
				statusFor={ () => ( { state: 'idle', text: '' } ) }
				onAdd={ () => undefined }
				onSave={ () => undefined }
			/>
		);
	} );
}

test( 'a card available for supply gives the quotation lead-time notice', async () => {
	await card( true, 'en' );
	const badge = screen.getByText( 'Project supply — lead time in quotation' );
	expect( badge.className ).toContain( 'linker-card__badge--info' );
	expect(
		screen.queryByText( 'Availability on project request' )
	).toBeNull();
} );

test( 'a card unavailable for supply invites a project request', async () => {
	await card( false, 'en' );
	const badge = screen.getByText( 'Availability on project request' );
	expect( badge.className ).toContain( 'linker-card__badge--warn' );
	expect(
		screen.queryByText( 'Project supply — lead time in quotation' )
	).toBeNull();
} );

test( 'the German card gives the product-page lead-time notice', async () => {
	setLocaleData( germanGenie.locale_data.messages, 'linker-tools' );
	await card( true, 'de' );
	expect(
		screen.getByText( 'Projektlieferung — Lieferzeit im Angebot' ).className
	).toContain( 'linker-card__badge--info' );
	expect(
		screen.queryByText( 'Project supply — lead time in quotation' )
	).toBeNull();
} );

test( 'the German card invites a project request when unavailable', async () => {
	setLocaleData( germanGenie.locale_data.messages, 'linker-tools' );
	await card( false, 'de' );
	const badge = screen.getByText( 'Verfügbarkeit auf Projektanfrage' );
	expect( badge.className ).toContain( 'linker-card__badge--warn' );
	expect(
		screen.queryByText( 'Availability on project request' )
	).toBeNull();
} );

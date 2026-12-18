import { expect, type Page } from '@playwright/test';
import { wp } from './instance';

interface Owner {
	id: number;
	email: string;
	order: number;
	solution: number;
}

/** Stores an original file of each kind through the native file stores. */
export function issueOwnerFiles(
	owner: Owner,
	locale: 'en' | 'de'
): {
	number: string;
	quote_sha: string;
	report_sha: string;
	later: number;
	support: number;
	resolved: number;
} {
	return JSON.parse(
		wp([
			'eval',
			String.raw`
			$order = wc_get_order( ${owner.order} );
			foreach ( array_keys( $order->get_items() ) as $key ) {
				$order->remove_item( $key );
			}
			$add = static function ( $model, $qty, $subtotal, $total ) use ( $order ) {
				$item = new WC_Order_Item_Product();
				$item->set_name( $model );
				$item->set_quantity( $qty );
				$item->set_subtotal( $subtotal );
				$item->set_total( $total );
				$order->add_item( $item );
				return $item;
			};
			$add( 'GW5K-ETA-G20', 1, 100, 100 );
			$add( 'GW5K-ETA-G20', 2, 200, 180 );
			$battery = $add( 'GW8.3-BAT-D-G20', 1, 0, 0 );
			$order->update_meta_data( '_linker_inquiry_source', 'inquiry' );
			$order->set_billing_email( '${owner.email}' );
			$order->update_meta_data( \Linker\Commerce\Inquiry\OrderLocale::META, '${locale === 'de' ? 'de_DE_formal' : 'en_US'}' );
			$order->set_status( \Linker\Commerce\Inquiry\Statuses::QUOTATION );
			$order->save();

			$pending = wc_get_order( ${owner.order} );
			if ( $pending->get_meta( \Linker\Commerce\Quotation\Issuer::NUMBER_META ) || $pending->get_meta( \Linker\Commerce\Quotation\Issuer::FILE_META ) ) {
				throw new RuntimeException( 'Quotation issued with an unpriced battery' );
			}
			$battery->set_subtotal( 240 );
			$battery->set_total( 240 );
			$battery->save();
			$pending->update_status( \Linker\Commerce\Inquiry\Statuses::RECEIVED );
			$pending->update_status( \Linker\Commerce\Inquiry\Statuses::QUOTATION );
			$quote = wc_get_order( ${owner.order} );
			$quotes = new \Linker\Commerce\Account\PrivateFiles( \Linker\Commerce\Quotation\Issuer::DIRECTORY );
			$number = $quote->get_meta( \Linker\Commerce\Quotation\Issuer::NUMBER_META );
			$quote_path = $quotes->path( $quote->get_meta( \Linker\Commerce\Quotation\Issuer::FILE_META ) );
			if ( '' === $number || '' === $quote_path ) {
				throw new RuntimeException( 'Woo did not issue and store the quotation PDF' );
			}
			$reports = new \Linker\Commerce\Account\PrivateFiles( \Linker\Commerce\Account\SavedSolutions::REPORTS_DIRECTORY );
			$renderer = new \Linker\Commerce\Quotation\Renderer( WP_PLUGIN_DIR . '/linker-commerce/linker-commerce.php' );
			$report = $renderer->pdf( '<h1>Saved solution archive</h1><p>Reference E2E-1142</p>' );
			$stored = $reports->write( ${owner.solution}, 'saved-solution-archive', $report );
			update_post_meta( ${owner.solution}, \Linker\Commerce\Account\SavedSolutions::REPORT_META, $stored );
			$later = wc_create_order( array( 'customer_id' => ${owner.id}, 'status' => 'cancelled' ) );
			$resolved = wc_create_order( array( 'customer_id' => ${owner.id}, 'status' => 'completed' ) );
			$support = wc_create_order( array( 'customer_id' => ${owner.id}, 'status' => 'inquiry-received' ) );
			foreach ( [ $support, $resolved, $later ] as $request ) {
				$request->update_meta_data( '_linker_inquiry_source', 'contact' );
				$request->update_meta_data( '_linker_inquiry_topic', 'support' );
				$request->update_meta_data( \Linker\Commerce\Contact\InquiryReference::META, (string) $order->get_id() );
				$request->save();
			}
			echo wp_json_encode( [
				'number' => $number,
				'quote_sha' => hash_file( 'sha256', $quote_path ),
				'report_sha' => hash_file( 'sha256', $reports->path( $stored ) ),
				'later' => $later->get_id(),
				'support' => $support->get_id(),
				'resolved' => $resolved->get_id(),
			] );`,
		]).trim()
	);
}

export function removeOwnerFiles(owner: Owner): void {
	wp([
		'eval',
		String.raw`
		(new \Linker\Commerce\Account\PrivateFiles( \Linker\Commerce\Quotation\Issuer::DIRECTORY ))->delete_owner( ${owner.order} );
		(new \Linker\Commerce\Account\PrivateFiles( \Linker\Commerce\Account\SavedSolutions::REPORTS_DIRECTORY ))->delete_owner( ${owner.solution} );`,
	]);
}

/** Both forms accept an order reference or the current printed document number. */
export async function findReceipt(
	page: Page,
	receipt: { id: number; other: number; path: string; english: boolean },
	number: string
) {
	const area = page.locator('.linker-account-main');
	const label = receipt.english
		? 'Inquiry or quotation number'
		: 'Anfrage- oder Angebotsnummer';
	const form = area.getByRole('search', {
		name: receipt.english
			? /^(Find an inquiry|Inquiry or quotation number)$/
			: /^(Anfrage finden|Anfrage- oder Angebotsnummer)$/,
	});
	const field = form.getByLabel(label);
	await expect(field).not.toHaveAttribute('inputmode', 'numeric');
	await field.fill(number);
	await form
		.getByRole('button', { name: receipt.english ? 'Search' : 'Suchen' })
		.click();
	await expect(page).toHaveURL(
		(url) =>
			url.pathname === receipt.path &&
			url.searchParams.get('inquiry_number') === number
	);
	await expect(
		area.locator('.linker-account-inquiry[data-inquiry]')
	).toHaveCount(1);
	await expect(
		area.locator('[data-inquiry="' + receipt.other + '"]')
	).toHaveCount(0);
	const exact = area.locator(
		'.linker-account-inquiry[data-inquiry="' + receipt.id + '"]'
	);
	await expect(exact).toBeVisible();
	return exact;
}

/** Match each visible status to the link for its own support receipt. */
export async function supportReceipts(
	page: Page,
	files: Pick<ReturnType<typeof issueOwnerFiles>, 'support' | 'resolved'>,
	english: boolean
) {
	const { support, resolved } = files;
	const receipts = page.locator(
		'[data-inquiry-followups] a[data-followup-receipt]'
	);
	await expect(receipts).toHaveCount(2);
	const requests = [];
	for (const [id, status] of [
		[support, english ? 'Inquiry received' : 'Anfrage eingegangen'],
		[resolved, english ? 'Completed' : 'Abgeschlossen'],
	] as const) {
		const request = receipts.and(page.locator(`[href$="/${id}/"]`));
		await expect(request).toContainText(
			english ? 'Support after delivery' : 'Hilfe nach der Lieferung'
		);
		await expect(request).toContainText('#' + id);
		await expect(request.locator('.linker-account-pill')).toHaveText(
			status
		);
		expect((await request.boundingBox())!.height).toBeGreaterThanOrEqual(
			44
		);
		requests.push({ id, request });
	}
	return requests;
}

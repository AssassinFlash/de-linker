<?php
/**
 * Reviewing a draft and opening the full inquiry page from Genie.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Integration;

use Linker\Commerce\Planning\Context;
use Linker\Commerce\Planning\DraftContents;
use Linker\Commerce\Planning\Handoff;
use Linker\Commerce\Products\Publication;
use WC_Order_Item_Product;


/**
 * Product changes require review. The customer can also review just the message.
 *
 * @coversNothing
 */
final class ReviewGenieInquiryTest extends GenieInquiryTestCase {

	/**
	 * The card's lines must still be the solution draft's: a draft that moved
	 * after the card showed it is refused, and sending again with the new lines
	 * works.
	 */
	public function test_a_draft_that_changed_after_the_card_is_refused(): void {
		$first  = $this->product( '1000' );
		$second = $this->product( '2000' );
		$this->thread( 'Please send an inquiry.' );
		$this->cart( array( array( $first, 1 ) ) );
		$state = $this->state();
		$guest = 'linker-it-' . self::tag() . '@example.test';
		$this->assertNotFalse( WC()->cart->add_to_cart( $second->get_id(), 3 ) );
		$marker = self::newest_mail_job();

		$refused = $this->send(
			array(
				'name'           => 'Maria Weber',
				'email'          => $guest,
				'message'        => 'Please send a Proforma invoice.',
				'attach_summary' => '1',
				'lines'          => $state['lines_digest'],
			) + self::fields()
		);
		$this->assertSame( 409, $refused->get_status() );
		$this->assertSame( array(), $this->jobs_after( $marker ) );
		$this->assertSame( array(), $this->orders() );

		$again = $this->state();
		$this->assertCount( 2, $again['lines'] );
		$response = $this->send(
			array(
				'name'           => 'Maria Weber',
				'email'          => $guest,
				'message'        => 'Please send a Proforma invoice.',
				'attach_summary' => '1',
				'lines'          => $again['lines_digest'],
			) + self::fields()
		);
		$this->assertSame( 200, $response->get_status(), (string) ( $response->get_data()['code'] ?? '' ) );
		$record = $this->record( $guest );
		$items  = array_values( $record->get_items() );
		$this->assertCount( 2, $items );
		$this->assertInstanceOf( WC_Order_Item_Product::class, $items[1] );
		$this->assertSame( 3, $items[1]->get_quantity() );
	}

	/**
	 * A removed project and its replacement have the same SKU and quantity.
	 * Only the current product reference belongs to the refreshed card. Both
	 * private notes remain available to review on the separate inquiry form.
	 */
	public function test_same_sku_project_change_requires_review_and_preserves_unselected_notes(): void {
		$product = $this->product( '1000' );
		$product->set_short_description( 'Published equipment for a rooftop project.' );
		$product->save();
		$id       = $product->get_id();
		$manifest = Publication::manifest();
		$products = array_column( $manifest['products'], null, 'product_id' );
		$this->thread( 'Please send an inquiry.' );
		$this->cart( array() );
		$contexts = array();
		foreach ( array( 'House', 'Garage' ) as $title ) {
			$handoff                        = $this->planning_report();
			$handoff['id']                  = bin2hex( random_bytes( 16 ) );
			$snapshot                       = $handoff['snapshot'];
			$snapshot['kind']               = 'planning_products_v1';
			$snapshot['title']              = $title;
			$snapshot['items']              = array(
				array(
					'product_id' => $id,
					'quantity'   => 1,
					'label'      => $product->get_name(),
				),
			);
			$snapshot['publication']        = array(
				'engineering_contract'   => 2,
				'reference_inputs'       => array(),
				'products'               => array(
					array(
						'product_id'       => $id,
						'product_revision' => $products[ $id ]['product_revision'],
					),
				),
				'documents'              => array(),
				'compatibility_revision' => $manifest['compatibility_revision'],
			);
			$snapshot['report']['sections'] = array(
				array(
					'id'   => 'site',
					'rows' => array(
						array(
							'label' => 'Project note',
							'value' => 'Private note for ' . $title,
						),
					),
				),
			);
			$handoff['snapshot']            = $snapshot;
			$handoff['snapshot_sha256']     = Publication::revision( $snapshot );
			$contexts[ $handoff['id'] ]     = Handoff::native_context( $handoff );
		}
		list( $first, $second ) = array_keys( $contexts );
		WC()->session->set( DraftContents::CONTEXTS, $contexts );
		$old = WC()->cart->add_to_cart( $id, 1, 0, array(), array( DraftContents::LINE_META => $first ) );
		$this->assertIsString( $old );
		$state = $this->state();
		$this->assertStringContainsString( 'House', $state['lines'][0]['project'] );
		$this->assertStringNotContainsString( 'Private note', (string) wp_json_encode( $state ) );
		$this->assertIsString( WC()->cart->add_to_cart( $id, 1, 0, array(), array( DraftContents::LINE_META => $second ) ) );
		$this->assertTrue( WC()->cart->remove_cart_item( $old ) );
		$fields  = array(
			'name'           => 'Maria Weber',
			'email'          => 'linker-it-' . self::tag() . '@example.test',
			'message'        => 'Please check the selected inverter.',
			'attach_summary' => '1',
			'lines'          => $state['lines_digest'],
		) + self::fields();
		$marker  = self::newest_mail_job();
		$refused = $this->send( $fields );
		$this->assertSame( 409, $refused->get_status() );
		$this->assertSame( 'linker_genie_inquiry_changed', $refused->get_data()['code'] );
		$this->assertSame( array(), $this->orders() );
		$this->assertSame( array(), $this->jobs_after( $marker ) );

		$again = $this->state();
		$this->assertStringContainsString( 'Garage', $again['lines'][0]['project'] );
		$this->assertStringNotContainsString( 'Private note', (string) wp_json_encode( $again ) );
		$this->assertNotSame( $state['lines_digest'], $again['lines_digest'] );
		$admit = static fn ( $previous, $reference ): bool => $second === $reference['handoff_id'];
		// phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment -- Only the Planner authority is supplied by this fixture.
		add_filter( 'linker_tools_planning_admit_inquiry', $admit, 11, 2 );
		try {
			$fields['lines'] = $again['lines_digest'];
			$response        = $this->send( $fields );
		} finally {
			remove_filter( 'linker_tools_planning_admit_inquiry', $admit, 11 );
		}
		$this->assertSame( 200, $response->get_status(), (string) ( $response->get_data()['code'] ?? '' ) );
		$record = $this->record( $fields['email'] );
		$this->assertSame( array( $second ), array_keys( Context::stored( $record ) ) );
		$this->assertSame( array(), Context::stored_notes( $record ) );
		$this->assertSame( array( $first, $second ), array_keys( Context::session_notes() ) );
	}

	/**
	 * A price that moved after the card was shown refuses the send: the card
	 * confirmed the line it displayed, not a later one (research §5.1 point 4).
	 */
	public function test_a_price_change_after_the_card_is_refused(): void {
		// A partner account sees the net price: the price line is part of what
		// the card confirmed. A guest's line is the login sentence, which a price
		// change does not move.
		$customer = $this->customer();
		$this->as_user( $customer->get_id() );
		$product = $this->product( '1000' );
		$this->thread( 'Please send an inquiry.' );
		$this->cart( array( array( $product, 1 ) ) );
		$state = $this->state();

		$changed = wc_get_product( $product->get_id() );
		$this->assertInstanceOf( \WC_Product::class, $changed );
		$changed->set_regular_price( '1250' );
		$changed->save();
		// The next request loads the cart from the session again; in this process
		// the cart's product object still holds the old price.
		WC()->cart->empty_cart();
		$this->assertNotFalse( WC()->cart->add_to_cart( $changed->get_id(), 1 ) );
		WC()->cart->calculate_totals();
		$marker = self::newest_mail_job();

		$refused = $this->send(
			array(
				'message'        => 'Please send a Proforma invoice.',
				'attach_summary' => '1',
				'lines'          => $state['lines_digest'],
			) + self::fields()
		);
		$this->assertSame( 409, $refused->get_status() );
		$this->assertSame( array(), $this->jobs_after( $marker ) );
		$this->assertSame( array(), $this->orders() );
	}

	/**
	 * An empty solution draft and an empty message cannot send: the card's
	 * state says so and names the request page. A message alone can.
	 */
	public function test_an_empty_draft_leads_to_the_request_page(): void {
		$this->summary['note'] = '';
		$this->thread( 'Hello' );
		$state = $this->state();
		$this->assertSame( array(), $state['lines'] );
		$this->assertFalse( $state['ready'] );
		$marker = self::newest_mail_job();
		$empty  = $this->send(
			array(
				'name'           => 'Maria Weber',
				'email'          => 'linker-it-' . self::tag() . '@example.test',
				'message'        => '',
				'attach_summary' => '',
				'lines'          => $state['lines_digest'],
			) + self::fields()
		);
		$this->assertSame( 409, $empty->get_status() );
		$this->assertSame( array(), $this->orders() );

		$response = $this->send(
			array(
				'name'           => 'Maria Weber',
				'email'          => 'linker-it-' . self::tag() . '@example.test',
				'message'        => 'We need a three-phase system. Please advise.',
				'attach_summary' => '',
				'lines'          => $state['lines_digest'],
			) + self::fields()
		);
		$this->assertSame( 200, $response->get_status(), (string) ( $response->get_data()['code'] ?? '' ) );
		$this->authorization->drain();
		$this->assertCount( 2, $this->jobs_after( $marker ), 'a message alone is an inquiry' );
	}

	/** A review navigation carries edited text only, without attaching the chat or creating an order. */
	public function test_the_card_can_prefill_the_review_but_cannot_send_it(): void {
		$prior   = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Restore the test request.
		$cookies = $_COOKIE;
		$this->later(
			static function () use ( $prior, $cookies ): void {
				$_POST   = $prior;
				$_COOKIE = $cookies;
			}
		);
		// An arriving browser already has this cookie. PHPUnit may have emitted
		// output before the REST request, so the CLI cannot send a Set-Cookie header.
		$_COOKIE[ \Linker\Commerce\Protection\Identity::COOKIE ] = bin2hex( random_bytes( 16 ) );
		$this->thread( 'What is the rated output?', 'Please send an inquiry.' );
		$this->cart( array( array( $this->product( '1000' ), 2 ) ) );
		$state = $this->state();
		$this->assertNotEmpty( $state['prefill_nonce'] );
		$tags = $GLOBALS['shortcode_tags'];
		$this->later(
			static function () use ( $tags ): void {
				$GLOBALS['shortcode_tags'] = $tags;
			}
		);
		( new \Linker\Commerce\Inquiry\Form() )->register();
		$marker = self::newest_mail_job();
		$_POST  = array(
			'linker_genie_prefill_nonce' => $state['prefill_nonce'],
			'linker_genie_message'       => 'Please quote two units by June.',
		);
		$html   = do_shortcode( '[linker_inquiry_form]' );
		$this->assertStringContainsString( 'Please quote two units by June.', $html );
		$this->assertStringNotContainsString( $state['summary'], $html );
		$this->assertStringNotContainsString( $state['message'], $html );
		$this->assertDoesNotMatchRegularExpression( '/name="consent"[^>]*checked/', $html );
		$_POST['linker_genie_message'] = '';
		$this->assertStringContainsString( 'name="linker_inquiry_retained" value="1"', do_shortcode( '[linker_inquiry_form]' ) );
		WC()->session->set( 'linker_inquiry_fields', array( 'message' => 'My previous failed submission' ) );
		$this->assertStringContainsString( 'My previous failed submission', do_shortcode( '[linker_inquiry_form]' ) );
		$_POST['linker_genie_message'] = str_repeat( 'a', 5001 );
		$this->assertStringContainsString( 'Please write your message.', do_shortcode( '[linker_inquiry_form]' ) );
		$_POST['linker_genie_message']                           = 'Private trade details';
		$_COOKIE[ \Linker\Commerce\Protection\Identity::COOKIE ] = bin2hex( random_bytes( 16 ) );
		$this->assertStringNotContainsString( 'Private trade details', do_shortcode( '[linker_inquiry_form]' ) );
		$this->assertSame( 2, WC()->cart->get_cart_contents_count() );
		$this->assertCount( 0, $this->jobs_after( $marker ) );
	}
}

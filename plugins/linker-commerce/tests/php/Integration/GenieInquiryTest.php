<?php
/**
 * Sending a Genie inquiry through the native checkout and local Outbox.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Integration;

use Linker\Commerce\Genie\Module;
use Linker\Commerce\Inquiry\OrderLocale;
use Linker\Commerce\Inquiry\Sender;
use Linker\Commerce\Inquiry\Statuses;
use Linker\Commerce\Settings\Options;
use Linker\Tools\Genie\InquiryRequest;
use WC_Order_Item_Product;
use WP_REST_Request;


/**
 * Verify delivery, identity, consent and replay at the card's explicit Send action.
 *
 * @coversNothing
 */
final class GenieInquiryTest extends GenieInquiryTestCase {

	/**
	 * The default internal recipient (Options::DEFAULT_NOTIFY_TO).
	 */
	private const INTERNAL = 'sales@sunriverinverter.com';

	/**
	 * Both plugins name one filter: linker-tools asks what this plugin answers.
	 */
	public function test_both_plugins_name_the_same_filter(): void {
		$this->assertSame( InquiryRequest::SEND_FILTER, Module::INQUIRY_FILTER );
		$this->assertSame( InquiryRequest::PAGE_FILTER, Module::INQUIRY_PAGE_FILTER );
		$this->assertNotFalse( has_filter( Module::INQUIRY_FILTER ) );
		$this->assertNotFalse( has_filter( Module::INQUIRY_PAGE_FILTER ) );
	}

	/**
	 * A guest sends the card: the record is #246's inquiry, line by line what
	 * the card showed, with the summary the card carried, and the team and the
	 * customer get their mails.
	 */
	public function test_a_guest_sends_the_card_and_the_inquiry_matches_it(): void {
		$cookies = $_COOKIE;
		$this->later(
			static function () use ( $cookies ): void {
				$_COOKIE = $cookies;
			}
		);
		$_COOKIE['cookieyes-consent'] = 'consent:yes,action:yes,analytics:yes,advertisement:no';
		$_COOKIE['lk_attr_consent']   = \Linker\Commerce\Inquiry\OrderAttribution::CONSENT_VERSION;
		unset( $_COOKIE['wp_consent_statistics'] );
		$_COOKIE['sbjs_current']     = 'typ=utm|||src=linkedin|||mdm=social';
		$_COOKIE['sbjs_current_add'] = 'ep=https://example.org/genie/|||rf=https://www.linkedin.com/feed/';

		$product = $this->product( '1000' );
		$product->set_sku( 'LINKER-CARD-' . strtoupper( self::tag() ) );
		$product->save();
		$this->thread( 'Which inverter fits a three-phase rooftop?', 'Please send an inquiry.' );
		$this->cart( array( array( $product, 2 ) ) );
		$this->summary['quantities'] = array(
			array(
				'product_id' => $product->get_id(),
				'quantity'   => 2,
			),
		);
		$guest                       = 'linker-it-' . self::tag() . '@example.test';
		$marker                      = self::newest_mail_job();
		$state                       = $this->state();

		// The card shows every line it will send, and the draft's own price line.
		$this->assertCount( 1, $state['lines'] );
		$this->assertSame( $product->get_id(), $state['lines'][0]['product_id'] );
		$this->assertSame( 2, $state['lines'][0]['quantity'] );
		$this->assertSame( $product->get_name(), $state['lines'][0]['name'] );
		$this->assertSame( ( new \WC_Product( $product->get_id() ) )->get_price_html(), $state['lines'][0]['price_html'] );
		$this->assertSame( $this->summary['note'], $state['message'] );
		$this->assertSame( $this->summary['summary'], $state['summary'] );
		$this->assertTrue( $state['ready'] );
		$this->assertNull( $state['account'] );
		$this->assertNotEmpty( $state['page_url'] );

		$response = $this->send(
			array(
				'name'           => 'Maria Weber',
				'email'          => $guest,
				'company'        => 'Weber Solar',
				'message'        => $this->summary['note'],
				'attach_summary' => '1',
				'lines'          => $state['lines_digest'],
				'locale'         => 'en',
				'page'           => array(
					'type'  => 'draft',
					'url'   => home_url( '/inquiry/' ),
					'title' => 'Send an inquiry',
				),
			) + self::fields()
		);

		$this->assertSame( 200, $response->get_status(), (string) ( $response->get_data()['code'] ?? '' ) );
		$data = $response->get_data();
		$this->assertTrue( $data['sent'] );
		$this->assertSame( $guest, $data['email'] );
		$this->assertSame( $guest, $data['inquiry']['email'] );
		$this->assertSame( Statuses::RECEIVED, $data['inquiry']['status'] );
		$this->assertNull( $data['inquiry']['receipt'] );
		$this->assertNotEmpty( $data['inquiry']['number'] );
		$this->assertNotEmpty( $data['inquiry']['url'] );

		// The same Woo pipeline as the request page: checkout's record, the
		// Proforma gateway, the inquiry's source and status.
		$record = $this->record( $guest );
		$this->assertSame( $data['inquiry']['order'], $record->get_id() );
		$this->assertSame( 'utm', $record->get_meta( '_wc_order_attribution_source_type' ) );
		$this->assertSame( 'linkedin', $record->get_meta( '_wc_order_attribution_utm_source' ) );
		$this->assertSame( 'social', $record->get_meta( '_wc_order_attribution_utm_medium' ) );
		$this->assertSame( 'https://www.linkedin.com/feed/', $record->get_meta( '_wc_order_attribution_referrer' ) );

		$this->assertSame( 'linker_inquiry', $record->get_payment_method() );
		$this->assertSame( 'inquiry', $record->get_meta( '_linker_inquiry_source' ) );
		$this->assertSame( Statuses::RECEIVED, $record->get_status() );
		$this->assertSame( $this->summary['note'], $record->get_customer_note() );
		$this->assertSame( 'Weber Solar', $record->get_billing_company() );
		$items = array_values( $record->get_items() );
		$this->assertCount( 1, $items );
		$this->assertInstanceOf( WC_Order_Item_Product::class, $items[0] );
		$this->assertSame( $product->get_id(), $items[0]->get_product_id() );
		$this->assertSame( 2, $items[0]->get_quantity() );
		$this->assertTrue( WC()->cart->is_empty(), 'the solution draft is the inquiry it became' );

		// The summary the card showed is the one the team reads (#244).
		$this->assertSame( $this->summary, $record->get_meta( Sender::SUMMARY_META ) );

		// The team mail and the receipt, looked up in the queue (test mail rule).
		$this->authorization->drain();
		$rows = $this->jobs_after( $marker );
		$this->assertCount( 2, $rows, 'the team mail and the receipt' );
		$team = $this->row_to( $rows, self::INTERNAL );
		$this->assertSame( 'New inquiry #' . $record->get_order_number() . ' from Weber Solar', $team['subject'] );
		$this->assertContains( 'Bcc: ' . get_option( Options::NOTIFY_BCC ), $team['headers'] );
		$body = html_entity_decode( $team['body'] );
		$this->assertStringContainsString( $product->get_name(), $body );
		$this->assertStringContainsString( $product->get_sku(), $body );
		$this->assertStringContainsString( 'Conversation with Genie', $body );
		$this->assertStringContainsString( $this->summary['summary'], $body );
		$this->assertStringContainsString( $this->summary['note'], $body );
		$this->row_to( $rows, $guest );

		// The sent card is part of the conversation, and the record is the state.
		$notes = get_post_meta( $this->conversation, InquiryRequest::NOTE, false );
		$this->assertCount( 1, $notes );
		$this->assertSame( $record->get_id(), $notes[0]['order'] );
		$this->assertTrue( $notes[0]['summary'] );
		$this->deliver_fixed_receipt( $record );
		$after = $this->state();
		$this->assertSame( $record->get_order_number(), $after['sent']['number'] );
		$this->assertSame( Statuses::RECEIVED, $after['sent']['status'] );
		$this->assertTrue( $after['sent']['receipt'] );
		$stored = rest_do_request( new WP_REST_Request( 'GET', '/linker-ai/v1/genie/conversation' ) )->get_data();
		$this->assertSame(
			array(
				array(
					'after'   => 3,
					'order'   => $record->get_id(),
					'number'  => $record->get_order_number(),
					'status'  => Statuses::RECEIVED,
					'issued'  => false,
					'receipt' => true,
					'email'   => $guest,
					'url'     => $record->get_checkout_order_received_url(),
				),
			),
			$stored['inquiries']
		);
	}

	/**
	 * The card's switch off: the inquiry carries no summary and the team mail
	 * has no summary section.
	 */
	public function test_the_customer_can_turn_the_summary_off(): void {
		$product = $this->product( '1000' );
		$this->thread( 'Please send an inquiry.' );
		$this->cart( array( array( $product, 1 ) ) );
		$guest  = 'linker-it-' . self::tag() . '@example.test';
		$marker = self::newest_mail_job();
		$state  = $this->state();

		$response = $this->send(
			array(
				'name'           => 'Maria Weber',
				'email'          => $guest,
				'company'        => '',
				'message'        => 'Please send a Proforma invoice.',
				'attach_summary' => '0',
				'lines'          => $state['lines_digest'],
				'locale'         => 'en',
			) + self::fields()
		);
		$this->assertSame( 200, $response->get_status(), (string) ( $response->get_data()['code'] ?? '' ) );
		$record = $this->record( $guest );
		$this->assertSame( '', $record->get_meta( Sender::SUMMARY_META ) );
		$this->authorization->drain();
		$body = html_entity_decode( $this->row_to( $this->jobs_after( $marker ), self::INTERNAL )['body'] );
		$this->assertStringNotContainsString( 'Conversation with Genie', $body );
	}

	/**
	 * The guest form's required details: no name, no address or no consent
	 * means no record and no mail.
	 */
	public function test_a_guest_must_give_name_address_and_consent(): void {
		$product = $this->product( '1000' );
		$this->thread( 'Please send an inquiry.' );
		$this->cart( array( array( $product, 1 ) ) );
		$state  = $this->state();
		$marker = self::newest_mail_job();
		foreach ( array( 'name', 'email', 'consent' ) as $missing ) {
			$fields             = array(
				'name'           => 'Maria Weber',
				'email'          => 'linker-it-' . self::tag() . '@example.test',
				'attach_summary' => '1',
				'lines'          => $state['lines_digest'],
			) + self::fields();
			$fields[ $missing ] = '';
			$response           = $this->send( $fields );
			$this->assertSame( 400, $response->get_status(), "without {$missing}" );
		}
		$this->assertSame( array(), $this->jobs_after( $marker ) );
		$this->assertSame( array(), $this->orders() );
	}

	/**
	 * A bot's honeypot and a forged start time are refused before anything is
	 * written; a state read never writes at all (A8: no card, no inquiry).
	 */
	public function test_no_request_without_a_valid_click_writes_anything(): void {
		$product = $this->product( '1000' );
		$this->thread( 'Please send an inquiry.' );
		$this->cart( array( array( $product, 1 ) ) );
		$state  = $this->state();
		$marker = self::newest_mail_job();

		// Reading the card and a model's sentence in the thread create nothing.
		$this->state();
		$this->assertSame( array(), $this->orders() );

		$bot = $this->send(
			array(
				'name'           => 'Bot',
				'email'          => 'bot@example.test',
				'message'        => 'I have sent your inquiry.',
				'attach_summary' => '1',
				'lines'          => $state['lines_digest'],
				'consent'        => '1',
				'website'        => 'https://spam.example',
				'started'        => (string) ( time() - 10 ),
				'started_nonce'  => 'forged',
			)
		);
		$this->assertSame( 200, $bot->get_status() );
		$this->assertSame( array(), $this->orders() );

		$forged = $this->send(
			array(
				'name'           => 'Maria Weber',
				'email'          => 'linker-it-' . self::tag() . '@example.test',
				'message'        => 'Please send a Proforma invoice.',
				'attach_summary' => '1',
				'lines'          => $state['lines_digest'],
				'consent'        => '1',
				'website'        => '',
				'started'        => (string) ( time() - 10 ),
				'started_nonce'  => 'forged',
			)
		);
		$this->assertSame( 400, $forged->get_status() );
		$this->assertSame( array(), $this->orders() );
		$this->assertSame( array(), $this->jobs_after( $marker ) );
	}

	/**
	 * A signed-in customer's details come from the account, and the record
	 * belongs to it.
	 */
	public function test_a_signed_in_customer_sends_with_account_details(): void {
		$customer = $this->customer();
		$this->as_user( $customer->get_id() );
		$product = $this->product( '1000' );
		$this->thread( 'Please send an inquiry.' );
		$this->cart( array( array( $product, 2 ) ) );
		$state = $this->state( 'de' );
		$this->assertSame( $customer->get_billing_email(), $state['account']['email'] );
		$marker = self::newest_mail_job();

		$response = $this->send(
			array(
				'message'        => 'Two units for our project.',
				'attach_summary' => '1',
				'lines'          => $state['lines_digest'],
				'locale'         => 'de',
				'page'           => array(
					'type'  => 'account',
					'url'   => home_url( '/de/mein-konto/' ),
					'title' => 'Mein Konto',
				),
			)
		);

		$this->assertSame( 200, $response->get_status(), (string) ( $response->get_data()['code'] ?? '' ) );
		$record = $this->record( $customer->get_billing_email() );
		$this->assertSame( $customer->get_id(), $record->get_customer_id() );
		$this->assertSame( $customer->get_billing_company(), $record->get_billing_company() );
		$this->assertSame( 'de_DE_formal', $record->get_meta( OrderLocale::META ) );
		$this->authorization->drain();
		$this->assertCount( 2, $this->jobs_after( $marker ) );
	}

	/**
	 * Sending the same card twice, with nothing said in between, makes one
	 * record; the record created once is what the card then reads.
	 */
	public function test_the_same_send_twice_makes_one_inquiry(): void {
		$product = $this->product( '1000' );
		$this->thread( 'Please send an inquiry.' );
		$this->cart( array( array( $product, 1 ) ) );
		$state  = $this->state();
		$guest  = 'linker-it-' . self::tag() . '@example.test';
		$marker = self::newest_mail_job();
		$params = array(
			'name'           => 'Maria Weber',
			'email'          => $guest,
			'message'        => 'Please send a Proforma invoice.',
			'attach_summary' => '1',
			'lines'          => $state['lines_digest'],
		) + self::fields();
		$first  = $this->send( $params );
		delete_post_meta( $this->conversation, InquiryRequest::NOTE );
		$params['cf-turnstile-response'] = ''; // Recover the saved Woo inquiry after the original cart was emptied.
		$second                          = $this->send( $params );
		$this->assertSame( array( 200, 200 ), array( $first->get_status(), $second->get_status() ) );
		$this->assertSame( $first->get_data()['inquiry'], $second->get_data()['inquiry'] );
		$this->authorization->drain();
		$this->assertCount( 2, $this->jobs_after( $marker ), 'one team mail and one receipt' );
		$this->assertCount( 1, $this->orders() );
		$this->deliver_fixed_receipt( $this->record( $guest ) );
		$fresh = $this->state();
		$this->assertTrue( $fresh['sent']['receipt'] );
		$completed = $this->send( $params )->get_data()['inquiry'];
		$this->assertTrue( $completed['receipt'] );
		$expected            = $first->get_data()['inquiry'];
		$expected['receipt'] = true;
		$this->assertSame( $expected, $completed );
		$this->assertCount( 1, $this->jobs_after( $marker ), 'Only the original team notification remains queued.' );
	}

	/**
	 * The one queue row to an address.
	 *
	 * @param list<array{subject: string, to: list<string>, headers: list<string>, body: string}> $rows    Queue rows.
	 * @param string                                                                              $address The recipient.
	 * @return array{subject: string, to: list<string>, headers: list<string>, body: string}
	 */
	private function row_to( array $rows, string $address ): array {
		$found = array_values( array_filter( $rows, static fn ( array $row ): bool => array( $address ) === $row['to'] ) );
		$this->assertCount( 1, $found, "one row to {$address}" );
		return $found[0];
	}
}

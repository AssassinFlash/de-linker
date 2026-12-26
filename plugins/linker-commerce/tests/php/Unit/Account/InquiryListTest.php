<?php
/**
 * Tests for the customer's inquiries.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Account;

use Linker\Commerce\Account\InquiryList;
use Linker\Commerce\Account\RepeatInquiry;
use Linker\Commerce\Contact\InquiryReference;
use Linker\Commerce\Genie\Conversation;
use Linker\Commerce\Inquiry\Statuses;
use Linker\Commerce\Quotation\IssuedTerms;
use Linker\Commerce\Quotation\Issuer;
use Linker\Commerce\Tests\TestCase;
use Mockery;
use WC_Abstract_Order;
use WC_Order;
use WC_Order_Item_Product;
use WP_Mock;

/**
 * Tests for InquiryList.
 *
 * @covers \Linker\Commerce\Account\InquiryList
 */
final class InquiryListTest extends TestCase {

	/**
	 * Translation and escaping return their input; links are built plainly.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->plain_text();
		WP_Mock::userFunction( 'current_user_can', array( 'return' => true ) );
		WP_Mock::userFunction( 'home_url', array( 'return' => 'https://example.test/' ) );
		// WordPress receives already encoded values for new query parameters.
		WP_Mock::userFunction(
			'add_query_arg',
			array(
				'return' => static fn ( $key, $value, $url = '' ) => is_array( $key )
					? $value . '?' . implode( '&', array_map( static fn ( $k, $v ): string => $k . '=' . $v, array_keys( $key ), $key ) )
					: $url . '?' . $key . '=' . $value,
			)
		);
		WP_Mock::userFunction( 'wc_get_cart_url', array( 'return' => 'https://example.test/cart/' ) );
		WP_Mock::userFunction( 'wp_nonce_url', array( 'return' => static fn ( string $url, string $action ): string => $url . '&_wpnonce=' . $action ) );
	}

	/**
	 * An inquiry.
	 *
	 * @param bool   $again  Whether its status allows "request again".
	 * @param string $status Stored status slug.
	 * @param string $number Stored Quotation number.
	 * @param bool   $legacy Whether the signed PDF predates saved product lines.
	 * @return WC_Order&\Mockery\MockInterface
	 */
	private function inquiry( bool $again, string $status = 'completed', string $number = 'QT-2026-0001', bool $legacy = false ) {
		$order = Mockery::mock( WC_Order::class );
		$order->allows( 'get_id' )->andReturn( 20 );
		if ( '' === $number ) {
			$order->allows( 'get_items' )->andReturn( array( Mockery::mock( WC_Order_Item_Product::class ) ) );
		} else {
			$order->shouldNotReceive( 'get_items' );
		}
		$order->allows( 'get_view_order_url' )->andReturn( 'https://example.test/my-account/inquiry/20/' );
		$order->allows( 'get_meta' )->with( Issuer::NUMBER_META )->andReturn( $number );
		$order->allows( 'get_meta' )->with( Issuer::ISSUED_META )->andReturn( '1797339600' );
		$order->allows( 'get_meta' )->with( Issuer::FILE_META )->andReturn( 'quotation/' . $number . '.pdf' );
		$terms = array(
			'order_id'  => 20,
			'number'    => $number,
			'issued'    => '1797339600',
			'currency'  => 'EUR',
			'total'     => '119.00',
			'total_tax' => '19.00',
			'lines'     => array(
				array(
					'name'         => 'PV',
					'sku'          => 'PV-1',
					'product_id'   => 4107,
					'variation_id' => 0,
					'quantity'     => 2,
					'subtotal'     => '100.00',
					'total'        => '100.00',
				),
			),
			'fees'      => array(),
			'taxes'     => array(
				array(
					'label'  => 'VAT',
					'amount' => '19.00',
				),
			),
		);
		$order->allows( 'get_meta' )->with( IssuedTerms::META )->andReturn( $legacy ? '' : $terms );
		$order->allows( 'has_status' )->andReturnUsing(
			static function ( $asked ) use ( $again, $status ): bool {
				// The "request again" check passes the status list; the Proforma
				// check passes one status. $again is the test's switch for the list.
				if ( is_array( $asked ) ) {
					return $again && in_array( $status, $asked, true );
				}
				return $asked === $status;
			}
		);
		return $order;
	}

	/** A service message has a topic and cannot repopulate a product draft. */
	public function test_support_message_has_a_topic_and_no_repeat_cart(): void {
		WP_Mock::userFunction( 'sanitize_key', array( 'return' => static fn ( string $value ): string => strtolower( $value ) ) );
		$order = Mockery::mock( WC_Order::class );
		$order->allows( 'get_id' )->andReturn( 43 );
		$order->allows( 'get_items' )->andReturn( array() );
		$order->allows( 'get_view_order_url' )->andReturn( 'https://example.test/my-account/inquiry/43/' );
		$order->allows( 'has_status' )->andReturnUsing( static fn ( $statuses ) => is_array( $statuses ) );
		$order->allows( 'get_meta' )->with( Issuer::NUMBER_META )->andReturn( '' );
		$order->allows( 'get_meta' )->with( '_linker_inquiry_source' )->andReturn( 'contact' );
		$order->allows( 'get_meta' )->with( '_linker_inquiry_topic' )->andReturn( 'support' );
		$order->allows( 'get_meta' )->with( InquiryReference::META )->andReturn( '' );

		$this->assertSame( array( 'view' ), array_keys( ( new InquiryList() )->actions( array(), $order ) ) );
		$this->assertSame( 'Support after delivery', InquiryList::items_summary( $order ) );
		$this->assertSame( 'support', InquiryList::message_topic( $order ) );
	}

	/**
	 * A follow-up can ask for a different product. Its attachment is only context.
	 *
	 * @dataProvider follow_up_cases
	 *
	 * @param int  $buyer    Owner of the new message.
	 * @param int  $owner    Original buyer.
	 * @param int  $previous Referenced inquiry.
	 * @param bool $erased   Whether the original has been erased.
	 * @param bool $visible  Whether the original number may be shown.
	 */
	public function test_follow_up_summary( int $buyer, int $owner, int $previous, bool $erased, bool $visible ): void {
		WP_Mock::userFunction( 'get_current_user_id' )->andReturn( 6 );
		WP_Mock::userFunction( 'sanitize_key' )->andReturnUsing( 'strtolower' );
		$receipt  = static function ( int $id, int $owner, bool $deleted, int $reference ): WC_Order {
			$order = Mockery::mock( WC_Order::class );
			$order->allows( 'get_id' )->andReturn( $id );
			$order->allows( 'get_customer_id' )->andReturn( $owner );
			$order->allows( 'get_status' )->andReturn( Statuses::RECEIVED );
			$order->allows( 'get_items' )->andReturn( array() );
			$order->allows( 'get_meta' )->andReturnUsing(
				static fn ( string $key ) => match ( $key ) {
					'_linker_inquiry_source' => 'contact',
					'_linker_inquiry_topic' => 'product',
					'_linker_customer_evidence_erased' => $deleted,
					InquiryReference::META => (string) $reference,
					default => '',
				}
			);
			return $order;
		};
		$message  = $receipt( 43, $buyer, false, $previous );
		$original = $receipt( $previous, $owner, $erased, 0 );
		$original->allows( 'get_order_number' )->andReturn( 'Q-ABC' );
		WP_Mock::userFunction( 'wc_get_order' )->with( $previous )->andReturn( $original );

		$this->assertSame( $visible ? 'Product guidance · Regarding inquiry #Q-ABC' : 'Product guidance', InquiryList::items_summary( $message ) );
	}

	/**
	 * The original and the follow-up must remain accessible to the same buyer.
	 *
	 * @return array<string,array{int,int,int,bool,bool}>
	 */
	public static function follow_up_cases(): array {
		return array(
			'buyer'           => array( 6, 6, 41, false, true ),
			'other original'  => array( 6, 7, 41, false, false ),
			'other message'   => array( 7, 6, 41, false, false ),
			'erased original' => array( 6, 6, 41, true, false ),
			'self'            => array( 6, 6, 43, false, false ),
		);
	}

	/**
	 * A page message can be continued without replaying search terms or unverified labels.
	 *
	 * @dataProvider page_messages
	 *
	 * @param string                    $topic Original contact topic.
	 * @param string                    $path Public page path.
	 * @param string                    $input Stored document value.
	 * @param string                    $document Confirmed document title.
	 * @param bool                      $matches Whether the original source is still public at this address.
	 * @param string                    $type Stored source type.
	 * @param array<string, int|string> $current Changes to the current public object.
	 */
	public function test_page_message_context( string $topic, string $path, string $input, string $document, bool $matches, string $type = 'page', array $current = array() ): void {
		$url    = 'https://example.test/' . $path;
		$stored = array(
			'type'      => $type,
			'id'        => 37,
			'title'     => 'Obsolete page',
			'source'    => $url,
			'selection' => array(
				'document' => $input,
				'q'        => 'private search',
			),
		);
		$id     = $current['ID'] ?? 37;
		$page   = new \WP_Post(
			(object) ( $current + array(
				'ID'            => $id,
				'post_type'     => $type,
				'post_status'   => 'publish',
				'post_password' => '',
			) )
		);
		WP_Mock::userFunction( 'url_to_postid' )->with( $url )->andReturn( $id );
		WP_Mock::userFunction( 'get_post' )->with( $id )->andReturn( $page );
		WP_Mock::userFunction( 'get_object_taxonomies' )->andReturn( array() );
		WP_Mock::userFunction( 'get_the_title' )->with( $page )->andReturn( 'Current page' );
		WP_Mock::userFunction( 'get_permalink' )->with( $page )->andReturn( $url );
		WP_Mock::userFunction( 'get_option' )->with( 'show_on_front' )->andReturn( 'posts' );
		WP_Mock::userFunction( 'wp_parse_url', array( 'return' => static fn ( string $url, int $component = -1 ) => parse_url( $url, $component ) ) );
		WP_Mock::userFunction( 'wp_json_encode', array( 'return' => static fn ( $value ) => json_encode( $value ) ) );
		WP_Mock::userFunction( 'sanitize_key', array( 'return' => static fn ( string $value ): string => strtolower( $value ) ) );
		WP_Mock::userFunction( 'wc_get_orders' )->andReturn( array() );
		WP_Mock::userFunction( 'get_current_user_id' )->andReturn( 6 );
		WP_Mock::userFunction( 'get_page_by_path' )->with( 'contact' )->andReturn( new \WP_Post( (object) array( 'ID' => 18 ) ) );
		WP_Mock::userFunction( 'get_permalink' )->with( 18 )->andReturn( 'https://example.test/contact/' );
		$order = Mockery::mock( WC_Order::class );
		$order->allows( 'get_id' )->andReturn( 123 );
		$order->allows( 'get_customer_id' )->andReturn( 6 );
		$order->allows( 'get_status' )->andReturn( 'inquiry-received' );
		$order->allows( 'get_items' )->andReturn( array() );
		foreach ( array( Issuer::NUMBER_META, '_linker_previous_inquiry_id', '_linker_customer_evidence_erased', '_linker_erased_submission' ) as $key ) {
			$order->allows( 'get_meta' )->with( $key )->andReturn( '' );
		}
		$order->allows( 'get_meta' )->with( '_linker_inquiry_source' )->andReturn( 'contact' );
		$order->allows( 'get_meta' )->with( '_linker_inquiry_topic' )->andReturn( $topic );
		$order->allows( 'get_meta' )->with( '_linker_contact_selection' )->andReturn( wp_json_encode( $stored ) );
		WP_Mock::expectFilterAdded( 'woocommerce_valid_order_statuses_for_order_again', \Closure::class, PHP_INT_MAX );
		WP_Mock::expectAction( 'woocommerce_view_order', 123 );
		WP_Mock::userFunction( 'remove_filter' )->andReturn( true );
		ob_start();
		InquiryList::details( $order );
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( '?intent=' . $topic . '&regarding=123', $html );
		$this->assertStringNotContainsString( 'Obsolete', $html );
		$this->assertStringNotContainsString( 'private', $html );
		$this->assertStringNotContainsString( '#downloads', $html );
		$this->assertSame( $matches, str_contains( $html, 'href="' . $url . '"' ) );
		$this->assertSame( $matches, str_contains( $html, 'Current page' ) );
		$this->assertSame( (int) $matches, substr_count( $html, '&source=' ) );
		if ( $matches ) {
			$this->assertStringContainsString( 'data-inquiry-source', $html );
			$this->assertStringContainsString( '?intent=' . $topic . '&regarding=123&source=' . rawurlencode( $url ), $html );
		}
		if ( 'support' !== $topic ) {
			$this->assertStringContainsString( '?intent=support&regarding=123#', $html );
		}
		$this->assertSame( (int) ( '' !== $document ), substr_count( $html, '&document=' ) );
		if ( '' !== $document ) {
			$this->assertStringContainsString( $document, $html );
			$this->assertStringContainsString( 'document=' . rawurlencode( $document ), $html );
		}
	}

	/**
	 * Submitted sources and the documents eligible for re-use.
	 *
	 * @return array<string,array{string,string,string,string,bool,5?:string,6?:array<string,int|string>}>
	 */
	public static function page_messages(): array {
		$en = 'Project Intake / 15-Min Load Profile';
		$de = 'Projekterfassungsbogen / 15-Min-Lastgang';
		return array(
			'engineering' => array( 'project', 'faq-download/', $en, $en, true ),
			'German'      => array( 'project', 'de/faq-dokumente/', $de, $de, true ),
			'partnership' => array( 'partnership', 'for-epc/', $en, '', true ),
			'aftercare'   => array( 'support', 'services-support/', '', '', true ),
			'warranty'    => array( 'support', 'faq-download/', 'How are warranty claims processed?', 'How are warranty claims processed?', true ),
			'translated'  => array( 'support', 'de/faq-dokumente/', 'How are warranty claims processed?', 'Wie werden Garantieansprüche bearbeitet?', true ),
			'other page'  => array( 'support', 'services-support/', 'How are warranty claims processed?', '', true ),
			'other topic' => array( 'project', 'faq-download/', 'How are warranty claims processed?', '', true ),
			'unknown FAQ' => array( 'support', 'faq-download/', 'private question', '', true ),
			'free text'   => array( 'project', 'faq-download/', 'private note', '', true ),
			'replaced'    => array( 'project', 'faq-download/', $en, '', false, 'page', array( 'ID' => 38 ) ),
			'guide'       => array( 'project', 'storage-guide/', $en, '', true, 'post' ),
			'DE guide'    => array( 'project', 'de/speicher-ratgeber/', $de, '', true, 'post' ),
			'withdrawn'   => array( 'project', 'storage-guide/', '', '', false, 'post', array( 'post_status' => 'draft' ) ),
			'protected'   => array( 'project', 'storage-guide/', '', '', false, 'post', array( 'post_password' => 'hidden' ) ),
			'wrong type'  => array( 'project', 'storage-guide/', '', '', false, 'post', array( 'post_type' => 'page' ) ),
			'new article' => array( 'project', 'storage-guide/', '', '', false, 'post', array( 'ID' => 38 ) ),
		);
	}

	/**
	 * A comparison question can omit both models. Only the confirmed discussion
	 * belongs on the buyer's receipt, never the internal brief or draft quantities.
	 *
	 * @dataProvider discussion_cases
	 *
	 * @param int    $viewer  Current customer.
	 * @param string $thread Conversation attached to the inquiry.
	 * @param bool   $erased Customer evidence was removed.
	 * @param bool   $visible The customer may see the discussion.
	 */
	public function test_confirmed_discussion_on_the_buyers_receipt( int $viewer, string $thread, bool $erased, bool $visible ): void {
		WP_Mock::userFunction( 'wc_get_orders' )->times( 6 === $viewer && ! $erased ? 1 : 0 )->andReturn( array() );
		WP_Mock::userFunction( 'get_current_user_id' )->andReturn( $viewer );
		WP_Mock::userFunction( 'sanitize_key' )->andReturnUsing( 'strtolower' );
		WP_Mock::userFunction( 'get_page_by_path' )->andReturn( null );
		$order = Mockery::mock( WC_Order::class );
		$order->allows( 'get_id' )->andReturn( 123 );
		$order->allows( 'get_customer_id' )->andReturn( 6 );
		$order->allows( 'get_status' )->andReturn( Statuses::RECEIVED );
		$order->allows( 'get_items' )->andReturn( array() );
		$meta = array(
			'_linker_inquiry_source'           => 'contact',
			'_linker_inquiry_topic'            => 'general',
			'_linker_customer_evidence_erased' => $erased,
			'_linker_genie_thread_id'          => $thread,
			Conversation::HANDOFF_META         => array(
				'conversation'     => array( 'id' => 91 ),
				'discussed_models' => array( 'H2-12K-T3', 'H2-10K-T3', 'H2-12K-T3', '<b>private</b>', array() ),
				'selections'       => array( 'private project summary' ),
				'project_brief'    => 'private staff note',
				'transcript'       => array( 'private question' ),
				'draft'            => array(
					array(
						'quantity' => 8,
						'sku'      => 'PRIVATE-123',
					),
				),
			),
		);
		$order->allows( 'get_meta' )->andReturnUsing( static fn ( $key ) => $meta[ $key ] ?? '' );
		WP_Mock::expectFilterAdded( 'woocommerce_valid_order_statuses_for_order_again', \Closure::class, PHP_INT_MAX );
		WP_Mock::expectAction( 'woocommerce_view_order', 123 );
		WP_Mock::userFunction( 'remove_filter' )->andReturn( true );

		$summary = InquiryList::items_summary( $order );
		ob_start();
		InquiryList::details( $order );
		$details = (string) ob_get_clean();
		$this->assertStringNotContainsString( 'Follow-up requests', $details );
		foreach ( array( $summary, $details ) as $view ) {
			$this->assertSame( (int) $visible, substr_count( $view, 'H2-12K-T3' ) );
			$this->assertSame( (int) $visible, substr_count( $view, 'H2-10K-T3' ) );
			$this->assertSame( $visible, str_contains( $view, 'Discussed with Genie' ) );
			$this->assertStringNotContainsStringIgnoringCase( 'private', $view );
		}
		$this->assertSame( $visible ? 'Discussed with Genie — H2-12K-T3, H2-10K-T3' : 'A question', $summary );
	}

	/**
	 * Membership, conversation binding and erasure each affect access.
	 *
	 * @return array<string,array{int,string,bool,bool}>
	 */
	public static function discussion_cases(): array {
		return array(
			'owner'          => array( 6, '91', false, true ),
			'other customer' => array( 7, '91', false, false ),
			'guest'          => array( 0, '91', false, false ),
			'other thread'   => array( 6, '92', false, false ),
			'erased'         => array( 6, '91', true, false ),
		);
	}

	/** A report or other inquiry without product lines has no cart to rebuild. */
	public function test_empty_details_disable_woo_reorder_only_while_rendering(): void {
		WP_Mock::userFunction( 'get_current_user_id' )->andReturn( 0 );
		$order = Mockery::mock( WC_Order::class );
		$order->allows( 'get_id' )->andReturn( 21 );
		$order->allows( 'get_items' )->andReturn( array() );
		$order->allows( 'get_meta' )->with( Issuer::NUMBER_META )->andReturn( '' );
		$order->allows( 'get_meta' )->with( '_linker_inquiry_source' )->andReturn( 'planning' );

		WP_Mock::expectFilterAdded( 'woocommerce_valid_order_statuses_for_order_again', \Closure::class, PHP_INT_MAX );
		WP_Mock::expectAction( 'woocommerce_view_order', 21 );
		WP_Mock::userFunction( 'remove_filter' )->once()->with( 'woocommerce_valid_order_statuses_for_order_again', \Closure::class, PHP_INT_MAX )->andReturn( true );
		$this->assertSame( '', InquiryList::message_topic( $order ) );
		InquiryList::details( $order );
	}

	/**
	 * Number, date, status, amount, actions.
	 */
	public function test_columns(): void {
		$this->assertSame( array( 'Inquiry', 'Date', 'Status', 'Amount', 'Actions' ), array_values( ( new InquiryList() )->columns() ) );
	}

	/**
	 * View, the Proforma once issued, and "Request again" in the list; WooCommerce's pay and cancel buttons are gone.
	 * The inquiry page (WooCommerce's own button) and the confirmation offer no "Request again" of ours.
	 */
	public function test_actions(): void {
		$this->filter_returns( 'woocommerce_valid_order_statuses_for_order_again', array( 'completed', 'inquiry-received', 'quotation-issued', 'cancelled' ), array( array( 'completed' ) ) );
		$endpoint = '';
		WP_Mock::userFunction(
			'is_wc_endpoint_url',
			array(
				'return' => static function ( string $asked ) use ( &$endpoint ): bool {
					return $asked === $endpoint;
				},
			)
		);
		$list     = new InquiryList();
		$woo_list = array(
			'pay'    => array(
				'url'  => 'https://example.test/pay/',
				'name' => 'Pay',
			),
			'cancel' => array(
				'url'  => 'https://example.test/cancel/',
				'name' => 'Cancel',
			),
		);
		$actions  = $list->actions( $woo_list, $this->inquiry( true ) );

		$this->assertSame( array( 'view', 'quotation', 'request-again' ), array_keys( $actions ) );
		$this->assertSame( 'https://example.test/?linker-document=quotation&id=20', $actions['quotation']['url'] );
		$this->assertSame( array( 'view', 'request-again' ), array_keys( $list->actions( $woo_list, $this->inquiry( true, Statuses::RECEIVED, '' ) ) ) );
		$this->assertSame( 'https://example.test/cart/?order_again=20&_wpnonce=woocommerce-order_again', $actions['request-again']['url'] );
		$this->assertSame( 'Request again', $actions['request-again']['name'] );

		// A stored number offers the download even when the status list would not. An empty number does not, in any status.
		$issued = $list->actions( $woo_list, $this->inquiry( false, Statuses::QUOTATION ) );
		$this->assertSame( array( 'view', 'quotation' ), array_keys( $issued ) );
		$this->assertSame( 'Quotation (PDF)', $issued['quotation']['name'] );
		$this->assertSame( array( 'view' ), array_keys( $list->actions( $woo_list, $this->inquiry( false, Statuses::QUOTATION, '' ) ) ) );
		$this->assertSame( array( 'view' ), array_keys( $list->actions( $woo_list, $this->inquiry( false, Statuses::RECEIVED, '' ) ) ) );

		// Completed keeps the download. The number is what the customer reads, not the status word.
		$completed = $list->actions( $woo_list, $this->inquiry( false, 'completed' ) );
		$this->assertSame( array( 'view', 'quotation' ), array_keys( $completed ) );

		foreach ( array( 'view-order', 'order-received' ) as $endpoint ) {
			$this->assertSame( array( 'view', 'quotation' ), array_keys( $list->actions( $woo_list, $this->inquiry( true ) ) ), $endpoint );
		}
	}

	/** The customer count cannot follow edits made after issue. */
	public function test_issued_product_count(): void {
		WP_Mock::userFunction( '_n' )->with( '%s product', '%s products', 2, 'linker-commerce' )->andReturn( '%s products' );
		WP_Mock::userFunction( 'number_format_i18n' )->with( 2 )->andReturn( '2' );
		$this->assertSame( '2 products', InquiryList::items_summary( $this->inquiry( true ) ) );
	}

	/** A pre-snapshot document is still downloadable. Its draft is never a source for a repeat. */
	public function test_legacy_quotation_does_not_restore_staff_edits(): void {
		$order   = $this->inquiry( true, legacy: true );
		$actions = ( new InquiryList() )->actions( array(), $order );
		$this->assertSame( array( 'view', 'quotation' ), array_keys( $actions ) );
		$this->assertSame( 'https://example.test/?linker-document=quotation&id=20', $actions['quotation']['url'] );
		$this->assertSame( 'Quotation (PDF)', InquiryList::items_summary( $order ) );
		$result = ( new RepeatInquiry() )->copy( $order );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'linker_repeat_unavailable', $result->get_error_code() );
	}

	/** The account detail retains historical amounts but omits old methods. */
	public function test_customer_details_keep_amounts_without_old_methods(): void {
		$view = false;
		WP_Mock::userFunction(
			'doing_action',
			array(
				'args'   => array( 'woocommerce_view_order' ),
				'return' => static function () use ( &$view ): bool {
					return $view;
				},
			)
		);
		$totals = array(
			'cart_subtotal'  => array(
				'label' => 'Subtotal:',
				'value' => '38.00',
			),
			'shipping'       => array(
				'label' => 'Shipping:',
				'value' => '14.90',
			),
			'tax_1'          => array(
				'label' => 'VAT:',
				'value' => '10.05',
			),
			'order_total'    => array(
				'label' => 'Total:',
				'value' => '62.95',
			),
			'payment_method' => array(
				'label' => 'Payment method:',
				'value' => 'legacy card',
			),
		);
		$list   = new InquiryList();
		$this->assertSame( $totals, $list->customer_totals( $totals ), 'Other Woo consumers retain the original rows.' );
		$this->assertSame( ' via legacy delivery', $list->customer_shipping_via( ' via legacy delivery' ) );
		$view     = true;
		$expected = $totals;
		unset( $expected['payment_method'] );
		$this->assertSame( $expected, $list->customer_totals( $totals ) );
		$this->assertSame( array(), $list->customer_totals( array() ), 'A price gate remains empty.' );
		$this->assertSame( '', $list->customer_shipping_via( ' via legacy delivery' ) );
		$refund = Mockery::mock( WC_Abstract_Order::class );
		$this->assertSame( 'Refund value', $list->customer_shipping_value( 'Refund value', $refund, 'excl' ), 'An abstract non-order remains unchanged even during the account action.' );

		$shipping = '14.90';
		$order    = Mockery::mock( WC_Order::class );
		$order->allows( 'get_shipping_total' )->andReturnUsing(
			static function () use ( &$shipping ): string {
				return $shipping;
			}
		);
		$order->allows( 'get_shipping_tax' )->andReturn( '2.83' );
		$order->allows( 'get_currency' )->andReturn( 'EUR' );
		$stored_including_tax = false;
		$order->allows( 'get_prices_include_tax' )->andReturnUsing(
			static function () use ( &$stored_including_tax ): bool {
				return $stored_including_tax;
			}
		);
		WP_Mock::userFunction(
			'wc_price',
			array(
				'return' => static fn ( float $amount, array $args ): string => $args['currency'] . ':' . $amount,
			)
		);
		$this->assertSame( 'Woo amount and tax label', $list->customer_shipping_value( 'Woo amount and tax label', $order, 'excl' ) );
		$shipping = '0';
		$this->assertSame( 'EUR:0', $list->customer_shipping_value( 'Legacy method', $order, 'excl' ) );
		$stored_including_tax = true;
		$this->assertSame( 'EUR:2.83', $list->customer_shipping_value( 'Legacy method', $order, 'incl' ) );
		$view = false;
		$this->assertSame( 'Legacy method', $list->customer_shipping_value( 'Legacy method', $order, 'incl' ) );
	}

	/** A withdrawn product never supplies a new download link to historical inquiries. */
	public function test_withdrawn_product_has_no_current_datasheet_link(): void {
		WP_Mock::userFunction( 'has_filter', array( 'return' => false ) );
		WP_Mock::userFunction( 'wp_cache_supports', array( 'return' => true ) );
		WP_Mock::userFunction( 'wp_cache_flush_runtime', array( 'return' => true ) );
		WP_Mock::userFunction( 'is_wc_endpoint_url', array( 'return' => true ) );
		WP_Mock::userFunction( 'get_post_type', array( 'return' => 'product' ) );
		WP_Mock::userFunction( 'get_post_status', array( 'return' => 'draft' ) );
		WP_Mock::userFunction( 'get_post_meta', array( 'times' => 0 ) );
		$item = Mockery::mock( WC_Order_Item_Product::class );
		$item->allows( 'get_product_id' )->andReturn( 4107 );
		$order = Mockery::mock( WC_Order::class );
		$list  = new InquiryList();
		ob_start();
		$list->datasheet_link( 1, $item, $order, true );
		$list->datasheet_link( 1, $item, $order );
		$this->assertSame( '', ob_get_clean() );
	}
}

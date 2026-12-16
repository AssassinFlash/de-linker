<?php
/**
 * Tests for the Quotation box on the inquiry screen.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Quotation;

use Linker\Commerce\Account\PrivateFiles;
use Linker\Commerce\Gating\CommerceState;
use Linker\Commerce\Gating\PriceDisplay;
use Linker\Commerce\Inquiry\Statuses;
use Linker\Commerce\Quotation\AdminBox;
use Linker\Commerce\Quotation\Document;
use Linker\Commerce\Quotation\Issuer;
use Linker\Commerce\Quotation\Renderer;
use Linker\Commerce\Quotation\Sequence;
use Linker\Commerce\Settings\Options;
use Linker\Commerce\Tests\TestCase;
use Mockery;
use WC_Order;
use WC_Order_Item_Product;
use WP_Mock;

/**
 * Tests for AdminBox.
 *
 * @covers \Linker\Commerce\Quotation\AdminBox
 */
final class AdminBoxTest extends TestCase {

	/**
	 * Option values of the test.
	 *
	 * @var array<string, mixed>
	 */
	private array $option_values = array();

	/**
	 * Translation and escaping return their input; options from $option_values.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->plain_text();
		WP_Mock::userFunction( 'get_option', array( 'return' => fn ( string $name, $default_value = false ) => $this->option_values[ $name ] ?? $default_value ) );
		$_POST = array();
	}

	/**
	 * Clears the posted form.
	 */
	public function tearDown(): void {
		$_POST = array();
		parent::tearDown();
	}

	/**
	 * A box with the real issuer.
	 */
	private function box(): AdminBox {
		$options = new Options();
		return new AdminBox( new Issuer( $options, new Sequence(), new Document( $options ), new Renderer( '/plugin/linker-commerce.php' ), new PrivateFiles( Issuer::DIRECTORY ), new PriceDisplay( $this->approved_state() ) ) );
	}

	/**
	 * An inquiry.
	 *
	 * @param string $status Status.
	 * @param string $number Quotation number.
	 * @return WC_Order&\Mockery\MockInterface
	 */
	private function inquiry( string $status, string $number = '' ) {
		$line = Mockery::mock( WC_Order_Item_Product::class );
		$line->allows( 'get_meta' )->andReturn( '' );
		$line->allows( 'get_total' )->andReturn( '100' );
		$order = Mockery::mock( WC_Order::class );
		$order->allows( 'read_meta_data' );
		$order->allows( 'get_customer_id' )->andReturn( 0 );
		$order->allows( 'get_billing_email' )->andReturn( 'guest@example.test' );
		$order->allows( 'get_billing_address_1' )->andReturn( '' );
		$order->allows( 'get_billing_city' )->andReturn( '' );
		$order->allows( 'get_billing_postcode' )->andReturn( '' );
		$order->allows( 'get_meta' )->with( '_linker_vat_status' )->andReturn( '' );
		$order->allows( 'get_meta' )->with( '_billing_vat_id' )->andReturn( '' );
		$order->allows( 'get_id' )->andReturn( 20 );
		$order->allows( 'get_status' )->andReturn( $status );
		$order->allows( 'get_items' )->andReturn( array( $line ) );
		$order->allows( 'get_meta' )->with( Issuer::NUMBER_META )->andReturn( $number );
		$order->allows( 'get_meta' )->with( Issuer::FILE_META )->andReturn( $number ? '20/first.pdf' : '' );
		$order->allows( 'get_meta' )->with( Issuer::ISSUED_META )->andReturn( '1760000000' );
		$order->allows( 'get_meta' )->with( \Linker\Commerce\Quotation\IssuedTerms::META )->andReturn( '' );
		return $order;
	}

	/**
	 * The box appears on the inquiry screen of both order storages, nowhere else.
	 */
	public function test_add(): void {
		WP_Mock::userFunction( 'wc_get_page_screen_id', array( 'return' => 'woocommerce_page_wc-orders' ) );
		$box = $this->box();
		WP_Mock::userFunction(
			'add_meta_box',
			array(
				'times' => 1,
				'args'  => array( 'linker-quotation', 'Quotation', array( $box, 'render' ), 'woocommerce_page_wc-orders', 'side', 'high' ),
			)
		);
		WP_Mock::userFunction(
			'add_meta_box',
			array(
				'times' => 1,
				'args'  => array( 'linker-quotation', 'Quotation', array( $box, 'render' ), 'shop_order', 'side', 'high' ),
			)
		);

		$box->add( 'woocommerce_page_wc-orders' );
		$box->add( 'shop_order' );
		$box->add( 'product' );

		$this->assertConditionsMet();
	}

	/**
	 * A received inquiry shows the button; one that cannot get a Quotation shows why; an issued one shows number, dates and the PDF.
	 */
	public function test_render(): void {
		$box = $this->box();

		WP_Mock::userFunction( 'get_user_by', array( 'return' => false ) );
		WP_Mock::userFunction( 'wp_create_nonce', array( 'return' => 'nonce' ) );
		WP_Mock::userFunction( 'admin_url', array( 'return' => 'https://example.test/wp-admin/admin-post.php' ) );
		WP_Mock::userFunction( 'wp_nonce_field', array( 'return' => '' ) );
		WP_Mock::userFunction( 'add_query_arg', array( 'return' => static fn ( array $args, string $url ): string => $url . '?' . http_build_query( $args ) ) );
		ob_start();
		$box->render( $this->inquiry( Statuses::RECEIVED ) );
		$this->assertStringContainsString( '<button type="submit" class="button button-primary" name="linker_issue_quotation" value="1">Issue Quotation</button>', (string) ob_get_clean() );

		ob_start();
		$box->render( $this->inquiry( 'cancelled' ) );
		$this->assertStringNotContainsString( 'button-primary', (string) ob_get_clean() );

		WP_Mock::userFunction( 'current_user_can', array( 'return' => true ) );
		WP_Mock::userFunction( 'wp_date', array( 'return' => static fn ( string $format, int $time ): string => gmdate( 'Y-m-d', $time ) ) );
		WP_Mock::userFunction( 'home_url', array( 'return' => 'https://example.test/' ) );
		WP_Mock::userFunction( 'add_query_arg', array( 'return' => static fn ( array $args, string $url ): string => $url . '?' . http_build_query( $args ) ) );
		ob_start();
		$box->render( $this->inquiry( Statuses::QUOTATION, 'PI-2026-0001' ) );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( '<strong>PI-2026-0001</strong>', $html );
		$this->assertStringContainsString( 'Issued 2025-10-09', $html );
		$this->assertStringContainsString( 'Check the PDF for the validity period.', $html );
		$this->assertStringContainsString( 'mode=download', $html );
		$this->assertStringContainsString( 'Guest inquiry', $html );
		$this->assertStringContainsString( 'Issue revised Quotation', $html );
		$this->assertStringContainsString( 'offline delivery', $html );
	}

	/**
	 * The button issues the Quotation; a refusal becomes an admin error; without the button or the capability nothing happens.
	 */
	public function test_process(): void {
		$box = $this->box();
		WP_Mock::userFunction( 'current_user_can', array( 'return' => true ) );
		WP_Mock::userFunction( 'wc_get_order', array( 'return' => $this->inquiry( 'completed' ) ) );

		$box->process( 20 );

		WP_Mock::userFunction( 'add_option', array( 'return' => true ) );
		WP_Mock::userFunction( 'delete_option', array( 'return' => true ) );
		$_POST[ AdminBox::BUTTON ] = '1';
		WP_Mock::expectAction( 'linker_test_meta_box_error', 'Only a received inquiry gets a Quotation.' );
		$box->process( 20 );
		$this->assertConditionsMet();
	}

	/**
	 * No other order actions; the list says "Inquiry", shows the Quotation number and no shipping column.
	 */
	public function test_actions_and_columns(): void {
		$box = $this->box();

		$this->assertSame( array(), $box->order_actions() );
		$this->assertSame(
			array(
				'cb'               => '<input type="checkbox" />',
				'order_number'     => 'Inquiry',
				'order_status'     => 'Status',
				'linker_quotation' => 'Quotation',
				'order_total'      => 'Total',
			),
			$box->columns(
				array(
					'cb'               => '<input type="checkbox" />',
					'order_number'     => 'Order',
					'order_status'     => 'Status',
					'shipping_address' => 'Ship to',
					'order_total'      => 'Total',
				)
			)
		);

		ob_start();
		$box->column( 'linker_quotation', $this->inquiry( Statuses::QUOTATION, 'PI-2026-0001' ) );
		$box->column( 'order_total', $this->inquiry( Statuses::QUOTATION, 'PI-2026-0001' ) );
		$this->assertSame( 'PI-2026-0001', ob_get_clean() );
	}
}

<?php
/**
 * Tests for the Quotation module's hooks.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Quotation;

use Linker\Commerce\Account\PrivateFiles;
use Linker\Commerce\Gating\CommerceState;
use Linker\Commerce\Gating\PriceDisplay;
use Linker\Commerce\Quotation\AdminBox;
use Linker\Commerce\Quotation\CustomerView;
use Linker\Commerce\Quotation\Document;
use Linker\Commerce\Quotation\Emails\QuotationIssuedEmail;
use Linker\Commerce\Quotation\Issuer;
use Linker\Commerce\Quotation\Module;
use Linker\Commerce\Quotation\Renderer;
use Linker\Commerce\Quotation\Sequence;
use Linker\Commerce\Settings\Options;
use Linker\Commerce\Tests\TestCase;
use Mockery;
use WC_Order;
use WC_Order_Item_Product;
use WP_Mock;

/**
 * Tests for Module.
 *
 * @covers \Linker\Commerce\Quotation\Module
 * @covers \Linker\Commerce\Quotation\CustomerView
 */
final class ModuleTest extends TestCase {

	/**
	 * The box, its button, the order actions, the list column (both storages) and the email are hooked.
	 */
	public function test_register_adds_the_hooks(): void {
		$options = new Options();
		$box     = new AdminBox( new Issuer( $options, new Sequence(), new Document( $options ), new Renderer( '/plugin/linker-commerce.php' ), new PrivateFiles( Issuer::DIRECTORY ), new PriceDisplay( $this->approved_state() ) ) );
		$issuer  = new Issuer( $options, new Sequence(), new Document( $options ), new Renderer( '/plugin/linker-commerce.php' ), new PrivateFiles( Issuer::DIRECTORY ), new PriceDisplay( $this->approved_state() ) );
		$view    = new CustomerView( new PriceDisplay( $this->approved_state() ) );
		$module  = new Module( '/plugin/linker-commerce.php', $box, $issuer, $view );

		WP_Mock::expectActionAdded( 'wp_enqueue_scripts', array( $module, 'line_styles' ) );
		WP_Mock::expectActionAdded( 'woocommerce_before_template_part', array( $view, 'enter' ), 10, 4 );
		WP_Mock::expectActionAdded( 'woocommerce_after_template_part', array( $view, 'leave' ) );
		WP_Mock::expectFilterAdded( 'woocommerce_order_get_items', array( $view, 'items' ), 10, 3 );
		WP_Mock::expectFilterAdded( 'woocommerce_order_formatted_line_subtotal', array( $view, 'line_total' ), 9, 3 );
		WP_Mock::expectFilterAdded( 'woocommerce_get_order_item_totals', array( $view, 'totals' ), 9, 2 );
		WP_Mock::expectFilterAdded( 'woocommerce_get_formatted_order_total', array( $view, 'receipt_total' ), 10, 2 );

		WP_Mock::expectActionAdded( 'admin_post_linker_staff_quotation', array( $box, 'pdf' ) );
		WP_Mock::expectActionAdded( 'add_meta_boxes', array( $box, 'add' ) );
		WP_Mock::expectActionAdded( 'woocommerce_ajax_order_items_added', array( $box, 'recalculate' ), 10, 2 );
		WP_Mock::expectActionAdded( 'woocommerce_order_item_add_action_buttons', array( $box, 'item_actions' ) );
		WP_Mock::expectActionAdded( 'woocommerce_process_shop_order_meta', array( $box, 'process' ), 60 );
		WP_Mock::expectActionAdded( 'woocommerce_order_status_quotation-issued', array( $issuer, 'ensure_issued' ), 20 );
		WP_Mock::expectFilterAdded( 'woocommerce_order_actions', array( $box, 'order_actions' ) );
		WP_Mock::expectFilterAdded( 'woocommerce_shop_order_list_table_columns', array( $box, 'columns' ) );
		WP_Mock::expectActionAdded( 'woocommerce_shop_order_list_table_custom_column', array( $box, 'column' ), 10, 2 );
		WP_Mock::expectFilterAdded( 'manage_edit-shop_order_columns', array( $box, 'columns' ) );
		WP_Mock::expectActionAdded( 'manage_shop_order_posts_custom_column', array( $box, 'column' ), 10, 2 );
		WP_Mock::expectFilterAdded( 'woocommerce_email_actions', array( $module, 'email_actions' ) );
		WP_Mock::expectFilterAdded( 'woocommerce_email_classes', array( $module, 'add_email' ) );

		$module->register();

		$this->assertSame( array( 'woocommerce_order_status_inquiry-received_to_quotation-issued' ), $module->email_actions( array() ) );
		$this->plain_text();
		WP_Mock::userFunction( 'plugin_dir_path', array( 'return' => '/plugin/' ) );
		$this->expect_action_on_any( 'woocommerce_order_status_inquiry-received_to_quotation-issued_notification', QuotationIssuedEmail::class, 'trigger', 10, 2 );
		$this->assertArrayHasKey( QuotationIssuedEmail::class, $module->add_email( array() ) );
		$this->assertConditionsMet();
	}

	/** A nested receipt with an older PDF must not print draft terms or change the next admin read. */
	public function test_customer_scope_survives_a_nested_details_table_and_ends_with_the_receipt(): void {
		$view   = new CustomerView( new PriceDisplay( $this->approved_state() ) );
		$order  = Mockery::mock( WC_Order::class );
		$other  = Mockery::mock( WC_Order::class );
		$items  = array( Mockery::mock( WC_Order_Item_Product::class ) );
		$totals = array(
			'order_total' => array(
				'label' => 'Total',
				'value' => '238.00',
			),
		);
		$order->allows( 'get_id' )->andReturn( 10 );
		$order->allows( 'get_meta' )->andReturnUsing( static fn ( string $key ): string => Issuer::NUMBER_META === $key ? 'QT-1' : '' );
		$other->allows( 'get_id' )->andReturn( 11 );

		$view->enter( 'checkout/thankyou.php', '', '', array( 'order' => $order ) );
		$view->enter( 'order/order-details.php', '', '', array( 'order_id' => 10 ) );
		self::assertSame( array(), $view->items( $items, $order, array( 'line_item' ) ) );
		self::assertSame( array(), $view->totals( $totals, $order ) );
		self::assertSame( $totals, $view->totals( $totals, $other ) );
		$view->leave( 'order/order-details.php' );
		self::assertSame( '', $view->receipt_total( '238.00', $order ) );
		$view->leave( 'checkout/thankyou.php' );
		self::assertSame( $items, $view->items( $items, $order, array( 'line_item' ) ) );
		self::assertSame( '238.00', $view->receipt_total( '238.00', $order ) );
	}
}

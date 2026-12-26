<?php
/**
 * Hooks of the Quotation module.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Quotation;

use Linker\Commerce\Inquiry\Statuses;
use Linker\Commerce\Presentation\AssetVersion;
use Linker\Commerce\Quotation\Emails\QuotationIssuedEmail;

/**
 * The Quotation box and button on the inquiry screen, the Quotation column of
 * the inquiry list, the document a status change into "Quotation
 * issued" must leave behind, and the email to the customer.
 */
final class Module {

	/**
	 * Sets up the module.
	 *
	 * @param string       $plugin_file Absolute path of the main plugin file.
	 * @param AdminBox     $box         The admin box.
	 * @param Issuer       $issuer      Builds the document the customer downloads.
	 * @param CustomerView $view Customer order templates.
	 */
	public function __construct(
		private readonly string $plugin_file,
		private readonly AdminBox $box,
		private readonly Issuer $issuer,
		private readonly CustomerView $view
	) {}

	/**
	 * Adds the module's hooks.
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'line_styles' ) );
		add_action( 'woocommerce_before_template_part', array( $this->view, 'enter' ), 10, 4 );
		add_action( 'woocommerce_after_template_part', array( $this->view, 'leave' ) );
		add_filter( 'woocommerce_order_get_items', array( $this->view, 'items' ), 10, 3 );
		add_filter( 'woocommerce_order_formatted_line_subtotal', array( $this->view, 'line_total' ), 9, 3 );
		add_filter( 'woocommerce_get_order_item_totals', array( $this->view, 'totals' ), 9, 2 );
		add_filter( 'woocommerce_get_formatted_order_total', array( $this->view, 'receipt_total' ), 10, 2 );

		add_action( 'admin_post_linker_staff_quotation', array( $this->box, 'pdf' ) );
		add_action( 'add_meta_boxes', array( $this->box, 'add' ) );
		add_action( 'woocommerce_ajax_order_items_added', array( $this->box, 'recalculate' ), 10, 2 );
		add_action( 'woocommerce_order_item_add_action_buttons', array( $this->box, 'item_actions' ) );
		add_action( 'woocommerce_process_shop_order_meta', array( $this->box, 'process' ), 60 );
		// After the status is stored. The Issue button reaches this too, and
		// ensure_issued() leaves an inquiry that already has a number alone,
		// so the button still issues exactly once.
		add_action( 'woocommerce_order_status_' . Statuses::QUOTATION, array( $this->issuer, 'ensure_issued' ), 20 );
		add_filter( 'woocommerce_order_actions', array( $this->box, 'order_actions' ) );
		add_filter( 'woocommerce_shop_order_list_table_columns', array( $this->box, 'columns' ) );
		add_action( 'woocommerce_shop_order_list_table_custom_column', array( $this->box, 'column' ), 10, 2 );
		add_filter( 'manage_edit-shop_order_columns', array( $this->box, 'columns' ) );
		add_action( 'manage_shop_order_posts_custom_column', array( $this->box, 'column' ), 10, 2 );

		add_filter( 'woocommerce_email_actions', array( $this, 'email_actions' ) );
		add_filter( 'woocommerce_email_classes', array( $this, 'add_email' ) );
	}

	/**
	 * Only customer order details and receipts render the issued price breakdown.
	 */
	public function line_styles(): void {
		if ( ! is_wc_endpoint_url( 'view-order' ) && ! is_wc_endpoint_url( 'order-received' ) ) {
			return;
		}
		$file = 'assets/quotation-lines.css';
		wp_enqueue_style( 'linker-quotation-lines', plugins_url( $file, $this->plugin_file ), array(), AssetVersion::of( plugin_dir_path( $this->plugin_file ) . $file ) );
	}

	/**
	 * WooCommerce sends emails only on the actions in this list.
	 *
	 * @param string[] $actions Actions.
	 * @return string[]
	 */
	public function email_actions( array $actions ): array {
		$actions[] = 'woocommerce_order_status_' . Statuses::RECEIVED . '_to_' . Statuses::QUOTATION;
		return $actions;
	}

	/**
	 * Adds the Quotation email.
	 *
	 * @param array<string, object> $emails Email objects by class.
	 * @return array<string, object>
	 */
	public function add_email( array $emails ): array {
		$emails[ QuotationIssuedEmail::class ] = new QuotationIssuedEmail( $this->plugin_file );
		return $emails;
	}
}

<?php
/**
 * Tests for the account module's hooks.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Account;

use Linker\Commerce\Account\AdminAccessNotice;
use Linker\Commerce\Account\AuthTemplates;
use Linker\Commerce\Account\ContactCard;
use Linker\Commerce\Account\DocumentDownload;
use Linker\Commerce\Account\Documents;
use Linker\Commerce\Account\InquiryList;
use Linker\Commerce\Account\Menu;
use Linker\Commerce\Account\Module;
use Linker\Commerce\Account\AccountStatusNotice;
use Linker\Commerce\Account\PasswordReturn;
use Linker\Commerce\Account\PrivateFiles;
use Linker\Commerce\Account\RepeatInquiry;
use Linker\Commerce\Account\SavedSolutionRemoval;
use Linker\Commerce\Account\SavedSolutions;
use Linker\Commerce\Planning\LegacyRoutes;
use Linker\Commerce\Settings\Options;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;

/**
 * Tests for Module.
 *
 * @covers \Linker\Commerce\Account\Module
 */
final class ModuleTest extends TestCase {

	/**
	 * The menu, titles, contact card, inquiry list, saved solutions with their route and claim, documents, downloads, the pending review page and the guest auth pages are hooked.
	 */
	public function test_register_adds_the_hooks(): void {
		$menu      = new Menu();
		$contact   = new ContactCard( new Options() );
		$inquiries = new InquiryList();
		$saved     = new SavedSolutions( new PrivateFiles( SavedSolutions::REPORTS_DIRECTORY ), '/plugin/templates/' );
		$removal   = new SavedSolutionRemoval();
		$repeat    = new RepeatInquiry();
		$documents = new Documents( $saved, '/plugin/templates/' );
		$download  = new DocumentDownload( new PrivateFiles( 'quotation' ), $saved );
		$route     = new LegacyRoutes();
		$auth      = new AuthTemplates();

		WP_Mock::expectFilterAdded( 'woocommerce_get_query_vars', array( $menu, 'query_vars' ) );
		WP_Mock::expectFilterAdded( 'woocommerce_account_menu_items', array( $menu, 'items' ), 20 );
		foreach ( array( 'orders', 'view-order', 'saved-solutions', 'documents', 'edit-address', 'edit-account' ) as $endpoint ) {
			WP_Mock::expectFilterAdded( 'woocommerce_endpoint_' . $endpoint . '_title', array( $menu, 'title' ), 10, 2 );
		}
		$pending = new AccountStatusNotice();
		WP_Mock::expectActionAdded( 'woocommerce_account_content', array( $pending, 'before_content' ), 5 );
		WP_Mock::expectActionAdded( 'woocommerce_account_content', array( $pending, 'after_content' ), 20 );
		WP_Mock::expectActionAdded( 'woocommerce_account_content', array( $contact, 'render' ), 30 );
		WP_Mock::expectActionAdded( 'woocommerce_my_account_my_orders_column_order-status', array( $inquiries, 'status_column' ) );
		WP_Mock::expectFilterAdded( 'woocommerce_account_orders_columns', array( $inquiries, 'columns' ) );
		WP_Mock::expectFilterAdded( 'woocommerce_my_account_my_orders_actions', array( $inquiries, 'actions' ), 10, 2 );
		WP_Mock::expectFilterAdded( 'woocommerce_get_order_item_totals', array( $inquiries, 'customer_totals' ), 20 );
		WP_Mock::expectFilterAdded( 'woocommerce_order_shipping_to_display_shipped_via', array( $inquiries, 'customer_shipping_via' ), 20 );
		WP_Mock::expectFilterAdded( 'woocommerce_order_shipping_to_display', array( $inquiries, 'customer_shipping_value' ), 20, 3 );
		WP_Mock::expectActionAdded( 'woocommerce_order_item_meta_end', array( $inquiries, 'datasheet_link' ), 10, 4 );
		WP_Mock::expectActionAdded( 'init', array( $saved, 'register_post_type' ) );
		WP_Mock::expectActionAdded( 'woocommerce_account_saved-solutions_endpoint', array( $saved, 'render' ) );
		WP_Mock::expectActionAdded( 'wp_loaded', array( $saved, 'add_to_draft' ), 30 );
		WP_Mock::expectActionAdded( 'woocommerce_load_cart_from_session', array( $saved, 'claim' ) );
		WP_Mock::expectActionAdded( 'woocommerce_load_cart_from_session', array( $repeat, 'claim' ), 1 );
		WP_Mock::expectActionAdded( 'wp_loaded', array( $repeat, 'restore' ), 30 );
		WP_Mock::expectActionAdded( 'woocommerce_checkout_create_order', array( $repeat, 'reference' ), 9 );
		WP_Mock::expectActionAdded( 'wp_loaded', array( $removal, 'request' ), 30 );
		WP_Mock::expectActionAdded( 'deleted_post', array( $removal, 'deleted' ), 10, 2 );
		WP_Mock::expectActionAdded( 'rest_api_init', array( $route, 'register' ) );
		WP_Mock::expectActionAdded( 'woocommerce_account_documents_endpoint', array( $documents, 'render' ) );
		WP_Mock::expectActionAdded( 'template_redirect', array( $download, 'serve' ), 1 );
		WP_Mock::expectFilterAdded( 'woocommerce_get_query_vars', array( $auth, 'query_vars' ) );
		WP_Mock::expectActionAdded( 'lostpassword_post', array( PasswordReturn::class, 'remember' ), PHP_INT_MAX, 2 );
		WP_Mock::expectActionAdded( 'woocommerce_customer_reset_password', array( PasswordReturn::class, 'confirmed' ) );
		WP_Mock::expectFilterAdded( 'woocommerce_login_redirect', array( $auth, 'login_destination' ), 10, 2 );
		WP_Mock::expectFilterAdded( 'woocommerce_registration_redirect', array( $auth, 'login_destination' ) );
		WP_Mock::expectFilterAdded( 'wc_get_template', array( $auth, 'template' ), 30, 2 );
		WP_Mock::expectFilterAdded( 'seopress_titles_title', array( $auth, 'document_title' ), 45 );
		WP_Mock::expectFilterAdded( 'pre_get_document_title', array( $auth, 'document_title' ), 45 );
		WP_Mock::expectActionAdded( 'template_redirect', array( $auth, 'signed_out_notice' ) );
		WP_Mock::expectActionAdded( 'template_redirect', array( $auth, 'register_redirect' ) );

		$admin_access = new AdminAccessNotice();
		WP_Mock::expectFilterAdded( 'woocommerce_prevent_admin_access', array( $admin_access, 'protect' ), PHP_INT_MAX );
		WP_Mock::expectFilterAdded( 'wc_get_template', array( $admin_access, 'template' ), 50, 2 );
		WP_Mock::userFunction(
			'add_shortcode',
			array(
				'args' => array( 'linker_admin_access_field', array( $admin_access, 'field' ) ),
				'once' => true,
			)
		);

		( new Module( $menu, $contact, $inquiries, $saved, $documents, $download, $route, $pending, $auth, $admin_access, $removal, $repeat ) )->register();

		$this->assertConditionsMet();
	}
}

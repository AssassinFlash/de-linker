<?php
/**
 * Tests for the inquiry module's hooks.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Inquiry;

use Linker\Commerce\Inquiry\Checkout;
use Linker\Commerce\Inquiry\Emails\InquiryReceivedEmail;
use Linker\Commerce\Inquiry\Emails\NewInquiryEmail;
use Linker\Commerce\Inquiry\Module;
use Linker\Commerce\Inquiry\OrderAdmin;
use Linker\Commerce\Inquiry\OrderLocale;
use Linker\Commerce\Inquiry\InquiryGateway;
use Linker\Commerce\Inquiry\Statuses;
use Linker\Commerce\Settings\Options;
use Linker\Commerce\Tests\TestCase;
use Linker\Commerce\Inquiry\OrderAttribution;
use WP_Mock;

/**
 * Tests for Module.
 *
 * @covers \Linker\Commerce\Inquiry\Module
 */
final class ModuleTest extends TestCase {

	/**
	 * Statuses, stock, gateway, request page, admin labels and emails are hooked; stock is never reduced.
	 */
	public function test_register_adds_the_hooks(): void {
		WP_Mock::expectActionAdded( 'wp_enqueue_scripts', array( \Linker\Commerce\Inquiry\OrderAttribution::class, 'hydrate_planner' ), 99 );
		// @phpstan-ignore argument.type (WP_Mock callback matcher)
		WP_Mock::expectFilterAdded( 'linker_commerce_planning_inquiry_form', array( new WP_Mock\Matcher\AnyInstance( \Linker\Commerce\Planning\Module::class ), 'inquiry_form' ), 10, 4 );
		// @phpstan-ignore argument.type (WP_Mock callback matcher)
		WP_Mock::expectFilterAdded( 'linker_commerce_planning_inquiry_retry', array( new WP_Mock\Matcher\AnyInstance( \Linker\Commerce\Planning\Module::class ), 'inquiry_retry' ), 10, 4 );
		// @phpstan-ignore argument.type (WP_Mock accepts an AnyInstance matcher for array callbacks.)
		WP_Mock::expectFilterAdded( 'woocommerce_session_handler', array( new WP_Mock\Matcher\AnyInstance( \Linker\Commerce\Planning\Module::class ), 'session_handler' ) );
		foreach ( array( array( 'linker_commerce_planning_draft_apply', \Linker\Commerce\Planning\DraftTransfer::class, 'apply', 3 ), array( 'linker_commerce_planning_draft_preview', \Linker\Commerce\Planning\DraftPreview::class, 'read', 3 ), array( 'linker_commerce_planning_draft_read', \Linker\Commerce\Planning\DraftTransfer::class, 'receipt', 3 ), array( 'woocommerce_get_item_data', \Linker\Commerce\Planning\Context::class, 'item_data', 2 ) ) as [ $hook, $class, $method, $args ] ) {
			WP_Mock::expectFilterAdded( $hook, array( new WP_Mock\Matcher\AnyInstance( $class ), $method ), 10, $args ); // @phpstan-ignore argument.type (WP_Mock callback matcher)
		}
		$this->expect_action_on_any( 'woocommerce_before_cart', \Linker\Commerce\Planning\Context::class, 'cart_phase_notices' );
		$this->expect_action_on_any( 'woocommerce_checkout_create_order_line_item', \Linker\Commerce\Planning\Context::class, 'line', 10, 3 );
		$this->expect_action_on_any( 'woocommerce_order_details_after_order_table', \Linker\Commerce\Planning\Context::class, 'render' );
		$this->expect_action_on_any( 'woocommerce_admin_order_data_after_order_details', \Linker\Commerce\Planning\Context::class, 'render' );
		$this->expect_action_on_any( 'woocommerce_email_after_order_table', \Linker\Commerce\Planning\Context::class, 'email', 10, 3 );
		$this->expect_action_on_any( 'woocommerce_cart_emptied', \Linker\Commerce\Planning\Context::class, 'emptied' );
		$this->expect_action_on_any( 'rest_api_init', \Linker\Commerce\Planning\ReportDownload::class, 'register' );
		$this->expect_action_on_any( \Linker\Commerce\Inquiry\Assessment\RecoverySchedule::HOOK, \Linker\Commerce\Inquiry\Assessment\RecoverySchedule::class, 'recover' );
		// @phpstan-ignore argument.type (WP_Mock accepts its AnyInstance matcher for array callbacks, as below.)
		WP_Mock::expectFilterAdded( 'cron_schedules', array( new WP_Mock\Matcher\AnyInstance( \Linker\Commerce\Inquiry\Assessment\RecoverySchedule::class ), 'schedules' ) );
		$this->expect_action_on_any( \Linker\Commerce\Inquiry\Assessment\Queue::PROCESS, \Linker\Commerce\Inquiry\Assessment\Queue::class, 'process' );
		$this->expect_action_on_any( \Linker\Commerce\Inquiry\Assessment\ConversationAuthorization::PROCESS, \Linker\Commerce\Inquiry\Assessment\ConversationAuthorization::class, 'process' );
		$this->expect_action_on_any( 'before_delete_post', \Linker\Commerce\Inquiry\Assessment\ConversationAuthorization::class, 'erase_source' );
		$this->expect_action_on_any( \Linker\Commerce\Inquiry\Assessment\RecoverySchedule::HOOK, \Linker\Commerce\Inquiry\Assessment\ConversationAuthorization::class, 'recover' );
		WP_Mock::expectActionAdded( 'woocommerce_privacy_before_remove_order_personal_data', array( \Linker\Commerce\Inquiry\Assessment\SendAuthorization::class, 'erase' ), 9 );
		$this->expect_action_on_any( \Linker\Commerce\Inquiry\Assessment\Queue::EXPIRE, \Linker\Commerce\Inquiry\Assessment\Queue::class, 'expire' );
		$this->expect_action_on_any( \Linker\Commerce\Inquiry\Assessment\Queue::FINISH, \Linker\Commerce\Inquiry\Assessment\Queue::class, 'finish', 10, 2 );
		$this->expect_action_on_any( 'add_meta_boxes', \Linker\Commerce\Inquiry\Assessment\Admin::class, 'boxes' );
		WP_Mock::expectActionAdded( 'admin_menu', array( \Linker\Commerce\Inquiry\Assessment\PendingNotifications::class, 'menu' ), 60 );
		$this->expect_action_on_any( 'admin_post_linker_inquiry_assessment_correct', \Linker\Commerce\Inquiry\Assessment\Admin::class, 'correct' );
		$this->expect_action_on_any( 'admin_post_linker_inquiry_notification_release', \Linker\Commerce\Inquiry\Assessment\Admin::class, 'release' );
		// @phpstan-ignore argument.type (WP_Mock accepts its AnyInstance matcher for array callbacks, as in TestCase::plain_text.)
		WP_Mock::expectFilterAdded( 'woocommerce_privacy_export_order_personal_data', array( new WP_Mock\Matcher\AnyInstance( \Linker\Commerce\Inquiry\Assessment\EvidencePrivacy::class ), 'export' ), 10, 2 );
		$this->expect_action_on_any( 'woocommerce_privacy_before_remove_order_personal_data', \Linker\Commerce\Inquiry\Assessment\EvidencePrivacy::class, 'erase' );
		WP_Mock::userFunction( 'add_shortcode', array( 'return' => true ) );
		// @phpstan-ignore argument.type (WP_Mock callback matcher)
		WP_Mock::expectFilterAdded( 'woocommerce_login_redirect', array( new WP_Mock\Matcher\AnyInstance( \Linker\Commerce\Inquiry\AccountLink::class ), 'after_login' ), 20, 2 );
		// @phpstan-ignore argument.type (WP_Mock callback matcher)
		WP_Mock::expectFilterAdded( 'woocommerce_registration_redirect', array( new WP_Mock\Matcher\AnyInstance( \Linker\Commerce\Inquiry\AccountLink::class ), 'after_registration' ), 20 );
		$this->expect_action_on_any( 'init', \Linker\Commerce\Inquiry\AccountLink::class, 'require_receipt', 0 );
		WP_Mock::expectFilterAdded( 'woocommerce_customer_email_verification_should_show_prompt', '__return_false' );
		$this->expect_action_on_any( 'template_redirect', \Linker\Commerce\Inquiry\AccountLink::class, 'redirect_retired_prompt', 5 );
		$this->expect_action_on_any( 'woocommerce_after_account_orders', \Linker\Commerce\Inquiry\AccountLink::class, 'recovery' );
		$this->expect_action_on_any( 'woocommerce_created_customer', \Linker\Commerce\Inquiry\AccountLink::class, 'claim', 20 );
		$this->expect_action_on_any( 'lostpassword_post', \Linker\Commerce\Inquiry\AccountLink::class, 'remember_recovery' );
		$this->expect_action_on_any( 'admin_post_nopriv_linker_inquiry', \Linker\Commerce\Inquiry\Handler::class, 'handle' );
		$this->expect_action_on_any( 'admin_post_linker_inquiry', \Linker\Commerce\Inquiry\Handler::class, 'handle' );
		$this->expect_action_on_any( 'template_redirect', \Linker\Commerce\Inquiry\Handler::class, 'checkout_post', 1 );
		$this->expect_action_on_any( 'template_redirect', \Linker\Commerce\Inquiry\Form::class, 'prepare_form_owner' );
		WP_Mock::expectActionAdded( 'woocommerce_login_form', array( \Linker\Commerce\Inquiry\AccountResume::class, 'ticket' ) );
		WP_Mock::expectActionAdded( 'woocommerce_register_form', array( \Linker\Commerce\Inquiry\AccountResume::class, 'ticket' ) );
		WP_Mock::expectActionAdded( 'woocommerce_lostpassword_form', array( \Linker\Commerce\Inquiry\AccountResume::class, 'password_field' ) );
		WP_Mock::expectFilterAdded( 'woocommerce_login_redirect', array( \Linker\Commerce\Inquiry\AccountResume::class, 'accept' ), 30, 2 );
		WP_Mock::expectFilterAdded( 'woocommerce_registration_redirect', array( \Linker\Commerce\Inquiry\AccountResume::class, 'accept' ), 30 );
		$statuses = new Statuses();
		$checkout = new Checkout();
		$locale   = new OrderLocale();
		$admin    = new OrderAdmin();
		$module   = new Module( '/plugin/linker-commerce.php', new Options(), $statuses, $checkout, $locale, $admin );

		WP_Mock::expectActionAdded( 'before_woocommerce_init', array( $module, 'declare_compatibility' ) );
		WP_Mock::expectActionAdded( 'init', array( $statuses, 'register' ) );
		WP_Mock::expectFilterAdded( 'wc_order_statuses', array( $statuses, 'names' ) );
		WP_Mock::expectFilterAdded( 'wc_order_is_editable', array( $statuses, 'editable' ), 10, 2 );
		WP_Mock::expectFilterAdded( 'woocommerce_valid_order_statuses_for_order_again', array( $statuses, 'request_again' ) );
		WP_Mock::expectFilterAdded( 'woocommerce_analytics_excluded_order_statuses', array( $statuses, 'analytics_excluded' ) );
		WP_Mock::expectFilterAdded( 'woocommerce_can_reduce_order_stock', '__return_false' );
		WP_Mock::expectActionAdded( 'admin_head', array( $statuses, 'admin_colours' ) );
		WP_Mock::expectFilterAdded( 'woocommerce_payment_gateways', array( $module, 'add_gateway' ) );
		WP_Mock::expectFilterAdded( 'wp_speculation_rules_href_exclude_paths', array( $checkout, 'session_page_paths' ) );
		WP_Mock::expectFilterAdded( 'woocommerce_add_to_cart_redirect', array( $checkout, 'after_add_destination' ) );
		WP_Mock::expectFilterAdded( 'woocommerce_available_payment_gateways', array( $checkout, 'gateways' ) );
		WP_Mock::expectActionAdded( 'woocommerce_checkout_create_order', array( $checkout, 'without_payment_method_title' ) );
		WP_Mock::expectActionAdded( 'woocommerce_checkout_create_order', array( $locale, 'remember' ) );
		WP_Mock::expectActionAdded( 'woocommerce_thankyou_' . InquiryGateway::ID, array( $checkout, 'next_steps' ) );
		WP_Mock::expectFilterAdded( 'woocommerce_get_checkout_order_received_url', array( $checkout, 'received_url' ), 10, 2 );
		WP_Mock::expectFilterAdded( 'woocommerce_order_item_permalink', array( $checkout, 'item_permalink' ), 10, 3 );
		WP_Mock::expectActionAdded( 'woocommerce_after_checkout_validation', array( $checkout, 'validate_public' ), 10, 2 );
		WP_Mock::expectActionAdded( 'woocommerce_before_checkout_process', array( $checkout, 'block_native_checkout' ) );
		WP_Mock::expectFilterAdded( 'rest_pre_dispatch', array( $checkout, 'block_store_checkout' ), 10, 3 );
		WP_Mock::expectFilterAdded( 'manage_edit-shop_order_columns', array( $admin, 'columns' ) );
		WP_Mock::expectFilterAdded( 'manage_woocommerce_page_wc-orders_columns', array( $admin, 'columns' ) );
		WP_Mock::expectActionAdded( 'manage_shop_order_posts_custom_column', array( $admin, 'source' ), 10, 2 );
		WP_Mock::expectActionAdded( 'manage_woocommerce_page_wc-orders_custom_column', array( $admin, 'source' ), 10, 2 );
		WP_Mock::expectActionAdded( 'add_meta_boxes', array( $admin, 'register_summary_box' ) );
		WP_Mock::expectActionAdded( 'woocommerce_admin_order_data_after_order_details', array( $admin, 'attribution' ) );
		WP_Mock::expectFilterAdded( 'wc_order_attribution_allow_tracking', '__return_false', 99 );
		WP_Mock::expectFilterAdded( 'script_loader_tag', array( OrderAttribution::class, 'hold_native' ), 10, 2 );
		WP_Mock::expectFilterAdded( 'woocommerce_register_post_type_shop_order', array( $admin, 'labels' ) );
		WP_Mock::expectFilterAdded( 'woocommerce_email_actions', array( $module, 'email_actions' ) );
		WP_Mock::expectFilterAdded( 'woocommerce_email_classes', array( $module, 'add_emails' ) );

		$module->register();

		$this->assertConditionsMet();
	}

	/**
	 * Both order storages are supported; the checkout block is not, the request page is the classic checkout.
	 */
	public function test_declare_compatibility(): void {
		WP_Mock::expectAction( 'linker_test_feature_declared', 'custom_order_tables', '/plugin/linker-commerce.php', true );
		WP_Mock::expectAction( 'linker_test_feature_declared', 'cart_checkout_blocks', '/plugin/linker-commerce.php', false );

		( new Module( '/plugin/linker-commerce.php', new Options(), new Statuses(), new Checkout(), new OrderLocale(), new OrderAdmin() ) )->declare_compatibility();

		$this->assertConditionsMet();
	}

	/**
	 * The gateway, the email action and the two emails are added.
	 */
	public function test_additions(): void {
		$module = new Module( '/plugin/linker-commerce.php', new Options(), new Statuses(), new Checkout(), new OrderLocale(), new OrderAdmin() );

		$this->assertSame( array( 'bacs', InquiryGateway::class ), $module->add_gateway( array( 'bacs' ) ) );
		$this->assertSame( array( 'woocommerce_order_status_pending_to_inquiry-received' ), $module->email_actions( array() ) );

		$this->plain_text();
		WP_Mock::userFunction( 'plugin_dir_path', array( 'return' => '/plugin/' ) );
		$this->expect_action_on_any( 'woocommerce_order_status_pending_to_inquiry-received_notification', InquiryReceivedEmail::class, 'trigger', 10, 2 );
		$this->expect_action_on_any( 'woocommerce_order_status_pending_to_inquiry-received_notification', NewInquiryEmail::class, 'trigger', 10, 2 );
		$this->assertSame( array( InquiryReceivedEmail::class, NewInquiryEmail::class ), array_keys( $module->add_emails( array() ) ) );
	}
}

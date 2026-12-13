<?php
/**
 * Tests for the mail module's hooks.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Mail;

use Linker\Commerce\Mail\EmailLocale;
use Linker\Commerce\Mail\EmailPolicy;
use Linker\Commerce\Mail\JobStore;
use Linker\Commerce\Mail\Module;
use Linker\Commerce\Mail\Outbox;
use Linker\Commerce\Mail\Throttle;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;

/**
 * Tests for Module.
 *
 * @covers \Linker\Commerce\Mail\Module
 */
final class ModuleTest extends TestCase {

	/**
	 * Every wp_mail() call goes through the outbox; retries, the queue type and the email language are hooked.
	 */
	public function test_register_adds_the_hooks(): void {
		$this->expect_action_on_any( \Linker\Commerce\Inquiry\Assessment\RecoverySchedule::HOOK, \Linker\Commerce\Health\ReviewReminder::class, 'tick', 20 );
		$this->expect_action_on_any( 'rest_api_init', \Linker\Commerce\Mail\SmtpHealth::class, 'register_routes' );
		$producer = new \Linker\Commerce\Mail\NativeMailHooks();
		WP_Mock::expectFilterAdded( 'woocommerce_mail_callback', array( $producer, 'woocommerce' ), 10, 2 );
		WP_Mock::expectFilterAdded( 'retrieve_password_notification_email', array( $producer, 'password_reset' ), PHP_INT_MAX, 4 );
		WP_Mock::expectFilterAdded( 'email_change_email', array( $producer, 'account_change' ), PHP_INT_MAX, 3 );
		WP_Mock::expectFilterAdded( 'password_change_email', array( $producer, 'account_change' ), PHP_INT_MAX, 3 );
		WP_Mock::expectFilterAdded( 'wp_password_change_notification_email', array( $producer, 'password_changed_admin' ), PHP_INT_MAX, 3 );
		WP_Mock::expectActionAdded( 'deleted_post', array( \Linker\Commerce\Mail\Capacity::class, 'deleted' ), 10, 2 );
		WP_Mock::expectActionAdded( 'lostpassword_post', array( \Linker\Commerce\Mail\ResetNotice::class, 'capture_submission' ), PHP_INT_MAX, 2 );
		WP_Mock::expectActionAdded( 'retrieve_password_key', array( \Linker\Commerce\Mail\ResetNotice::class, 'begin' ), PHP_INT_MAX, 2 );
		WP_Mock::expectActionAdded( 'woocommerce_email_sent', array( \Linker\Commerce\Mail\ResetNotice::class, 'woocommerce_result' ), PHP_INT_MAX, 3 );
		WP_Mock::expectActionAdded( 'woocommerce_before_lost_password_form', array( \Linker\Commerce\Mail\ResetNotice::class, 'render_begin' ), PHP_INT_MAX );
		WP_Mock::expectActionAdded( 'woocommerce_after_lost_password_form', array( \Linker\Commerce\Mail\ResetNotice::class, 'render_end' ), PHP_INT_MIN );
		WP_Mock::expectActionAdded( 'woocommerce_email_disabled', array( \Linker\Commerce\Mail\ResetNotice::class, 'disabled' ), 10, 2 );
		WP_Mock::expectFilterAdded( 'send_retrieve_password_email', array( \Linker\Commerce\Mail\ResetNotice::class, 'allowed' ), PHP_INT_MAX, 3 );
		$jobs   = new JobStore();
		$outbox = new Outbox( $jobs, new Throttle() );
		$locale = new EmailLocale();
		$policy = new EmailPolicy();

		WP_Mock::expectActionAdded( 'init', array( $jobs, 'register_post_type' ) );
		WP_Mock::expectFilterAdded( 'pre_wp_mail', array( $outbox, 'intercept' ), 10, 2 );
		WP_Mock::expectActionAdded( 'wp_mail_failed', array( $outbox, 'remember_error' ) );
		WP_Mock::expectActionAdded( 'wp_mail_succeeded', array( $outbox, 'remember_message_id' ) );
		WP_Mock::expectActionAdded( 'phpmailer_init', array( $outbox, 'configure_mailer' ) );
		WP_Mock::expectActionAdded( Outbox::HOOK, array( $outbox, 'retry' ) );
		$this->expect_action_on_any( 'action_scheduler_failed_execution', \Linker\Commerce\Mail\PreTransportRecovery::class, 'failed', 10, 2 );
		$this->expect_action_on_any( \Linker\Commerce\Inquiry\Assessment\RecoverySchedule::HOOK, \Linker\Commerce\Mail\PreTransportRecovery::class, 'recover' );
		WP_Mock::expectFilterAdded( 'woocommerce_allow_switching_email_locale', array( $locale, 'allow' ), 10, 2 );
		WP_Mock::expectFilterAdded( 'woocommerce_allow_restoring_email_locale', array( $locale, 'allow' ), 10, 2 );
		WP_Mock::expectFilterAdded( 'woocommerce_email_recipient_customer_reset_password', array( $locale, 'password_recipient' ), 10, 3 );
		WP_Mock::expectFilterAdded( 'woocommerce_email_classes', array( $policy, 'switch_off_others' ), 1000 );

		( new Module( $outbox, $jobs, $locale, $policy, new \Linker\Commerce\Mail\SmtpHealth(), $producer ) )->register();

		$this->assertConditionsMet();
	}
}

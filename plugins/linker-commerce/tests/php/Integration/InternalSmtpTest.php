<?php
/**
 * Native wp_mail and Outbox against a test-owned localhost SMTP server.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Integration;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- native PHPMailer property names.

use Linker\Commerce\Mail\InternalSmtp;
use Linker\Commerce\Mail\CustomerSmtp;
use Linker\Commerce\Mail\NativeOrigin;
use Linker\Commerce\Mail\SmtpOutcome;
use Linker\Commerce\Registration\RegistrationMessage;
use Linker\Commerce\Mail\JobStore;
use Linker\Commerce\Mail\Message;
use Linker\Commerce\Mail\LocaleSwitch;
use Linker\Commerce\Mail\Outbox;
use Linker\Commerce\Mail\TestMode;
use Linker\Commerce\Mail\Throttle;
use WP_PHPMailer;

/**
 * SMTP is real; PHP mail is captured to a local file, never sent.
 *
 * @coversNothing
 */
final class InternalSmtpTest extends IntegrationTestCase {
	private const RECEIPT_PROFILE = "LINKER_SMTP_HOST=smtp.exmail.qq.com\nLINKER_SMTP_PORT=465\nLINKER_SMTP_USER=chester@de-linker.com\nLINKER_SMTP_PASS='synthetic-customer-secret'\n";

	/**
	 * Simulate an already accepted, sealed registration receipt in the local transport.
	 *
	 * @param string $original_from Sender supplied by the store.
	 */
	private function customer_job( string $original_from = 'sales@de-linker.com' ): int {
		$message = new Message(
			array( 'original@example.test' ),
			'Customer transport fixture',
			'Customer receipt',
			array( 'From: Linker <' . $original_from . '>', 'Reply-To: sales@de-linker.com', 'Cc: old-copy@example.test', 'Bcc: hidden@example.test' ),
			array(),
			false,
			Message::STANDARD,
			array(
				'kind'     => 'transaction',
				'producer' => 'linker_registration_received',
				'policy'   => RegistrationMessage::POLICY,
				'purpose'  => 'received',
			)
		);
		$id      = ( new JobStore() )->create( NativeOrigin::seal( $message ) );
		self::assertGreaterThan( 0, $id );
		return $id;
	}

	/** Only the controlled, redirected envelope reaches the fixture. No credentials or settings remain. */
	public function test_customer_smtp_scopes_authenticated_delivery_to_one_receipt(): void {
		$directory = $this->fixture();
		$file      = $directory . '/customer-smtp.env';
		$missing   = $this->customer_job();
		/** This action is documented in Mail\Module::register(). */
		do_action( 'linker_commerce_mail_attempt', $missing );
		self::assertFileExists( $directory . '/mail.eml' );
		self::assertFileDoesNotExist( $directory . '/customer.eml' );
		unlink( $directory . '/mail.eml' );
		file_put_contents( $file, self::RECEIPT_PROFILE );
		chmod( $file, 0600 );
		$id = $this->customer_job();
		/** This action is documented in Mail\Module::register(). */
		do_action( 'linker_commerce_mail_attempt', $id );
		self::assertNull( ( new JobStore() )->load( $id ) );
		$sent = (string) file_get_contents( $directory . '/customer.eml' );
		self::assertStringContainsString( 'From: Linker <chester@de-linker.com>', $sent );
		self::assertStringContainsString( 'Reply-To: chester@de-linker.com', $sent );
		self::assertStringNotContainsString( 'sales@de-linker.com', $sent );
		self::assertSame( 'sales@de-linker.com', $GLOBALS['phpmailer']->From );
		self::assertSame( array( 'sales@de-linker.com' ), array_column( $GLOBALS['phpmailer']->getReplyToAddresses(), 0 ) );
		self::assertSame( 'sales@de-linker.com', get_option( 'woocommerce_email_from_address' ) );
		self::assertStringContainsString( 'tester@example.test', $sent );
		foreach ( array( 'original@example.test', 'old-copy@example.test', 'hidden@example.test', 'synthetic-customer-secret' ) as $excluded ) {
			self::assertStringNotContainsString( $excluded, $sent );
		}
		self::assertFileDoesNotExist( $directory . '/mail.eml' );
		self::assertFileDoesNotExist( $directory . '/smtp.jsonl' );
		self::assertSame( '', $GLOBALS['phpmailer']->Password );
		self::assertSame( '', $GLOBALS['phpmailer']->Username );
		self::assertSame( array(), $GLOBALS['phpmailer']->SMTPOptions );
		self::assertSame( 'success', ( new SmtpOutcome() )->last( true )['status'] ?? '' );
		self::assertNull( ( new SmtpOutcome() )->last() );
		$this->transaction_mail( 'tester@example.test', 'Other mail', 'Other fixture.', array( 'From: Linker <sales@de-linker.com>' ) );
		self::assertFileExists( $directory . '/mail.eml' );
		self::assertStringNotContainsString( 'chester@de-linker.com', (string) file_get_contents( $directory . '/mail.eml' ) );
		$this->transaction_mail( 'tester@example.test', 'Team mail', 'Staff fixture.', array( Message::INTERNAL_HEADER, 'From: Linker <sales@sunriverinverter.com>' ) );
		self::assertFileExists( $directory . '/smtp.jsonl' );
		self::assertSame( $sent, file_get_contents( $directory . '/customer.eml' ) );
	}

	/** A forged From cannot use the authenticated receipt transport. */
	public function test_customer_smtp_rejects_a_changed_origin(): void {
		$directory = $this->fixture();
		$file      = $directory . '/customer-smtp.env';
		file_put_contents( $file, self::RECEIPT_PROFILE );
		chmod( $file, 0600 );
		$id = $this->customer_job( 'someone@example.test' );
		/** This action is documented in Mail\Module::register(). */
		do_action( 'linker_commerce_mail_attempt', $id );
		self::assertFileDoesNotExist( $directory . '/customer.eml' );
		self::assertFileDoesNotExist( $directory . '/mail.eml' );
		self::assertSame( 'identity_mismatch', ( new SmtpOutcome() )->last( true )['reason'] ?? '' );
		self::assertSame( '', $GLOBALS['phpmailer']->Password );
	}

	/**
	 * Failure retains the approved message with its original recipients for retry.
	 *
	 * @testWith ["smtp.exmail.qq.com", "wrong.test", "configuration_invalid"]
	 *           ["chester@de-linker.com", "other@example.test", "identity_mismatch"]
	 *           ["synthetic-customer-secret", "fake-rejection", "smtp_failure"]
	 * @param string $old Fixture setting.
	 * @param string $replacement Changed setting.
	 * @param string $reason Fixed failure category.
	 */
	public function test_customer_smtp_failure_retries_original_without_secret_or_fallback( string $old, string $replacement, string $reason ): void {
		$directory = $this->fixture();
		$file      = $directory . '/customer-smtp.env';
		file_put_contents( $file, str_replace( $old, $replacement, self::RECEIPT_PROFILE ) );
		chmod( $file, 0600 );
		$id    = $this->customer_job();
		$store = new JobStore();
		/** This action is documented in Mail\Module::register(). */
		do_action( 'linker_commerce_mail_attempt', $id );
		$job = $store->load( $id );
		self::assertNotNull( $job );
		self::assertSame( 1, $job['attempts'] );
		self::assertSame( array( 'original@example.test' ), $job['message']->to );
		self::assertSame( CustomerSmtp::FAILURE_MESSAGE, $store->error( $id ) );
		self::assertFileDoesNotExist( $directory . '/mail.eml' );
		self::assertFileDoesNotExist( $directory . '/customer.eml' );
		self::assertSame( '', $GLOBALS['phpmailer']->Password );
		self::assertSame( 'sales@de-linker.com', $GLOBALS['phpmailer']->From );
		self::assertSame( array( 'sales@de-linker.com' ), array_column( $GLOBALS['phpmailer']->getReplyToAddresses(), 0 ) );
		self::assertSame( $reason, ( new SmtpOutcome() )->last( true )['reason'] ?? '' );
		self::assertNull( ( new SmtpOutcome() )->last() );
		file_put_contents( $file, self::RECEIPT_PROFILE );
		/** This action is documented in Mail\Module::register(). */
		do_action( 'linker_commerce_mail_attempt', $id );
		self::assertNull( $store->load( $id ) );
		self::assertFileExists( $directory . '/customer.eml' );
		self::assertFileDoesNotExist( $directory . '/mail.eml' );
	}

	/** Transport fixtures use the actual ordinary native Woo producer boundary.
	 *
	 * @param mixed ...$arguments Original wp_mail arguments.
	 */
	private function transaction_mail( mixed ...$arguments ): bool {
		$email = WC()->mailer()->get_emails()[ \Linker\Commerce\Digest\DigestEmail::class ];
		$send  = ( new \Linker\Commerce\Mail\NativeMailHooks() )->woocommerce( static fn () => wp_mail( ...$arguments ), $email );
		return $send();
	}

	/** Capture a native ordinary notification for the explicit staff-retry tests.
	 *
	 * @param string $subject Native notification subject.
	 * @param string $body Complete notification body.
	 */
	private function transaction_message( string $subject, string $body ): Message {
		$email   = WC()->mailer()->get_emails()[ \Linker\Commerce\Digest\DigestEmail::class ];
		$capture = ( new \Linker\Commerce\Mail\NativeMailHooks() )->woocommerce(
			static fn () => Message::from_wp_mail(
				array(
					'to'      => array( self::TESTER ),
					'subject' => $subject,
					'message' => $body,
					'headers' => array( Message::INTERNAL_HEADER, 'From: Linker <sales@sunriverinverter.com>' ),
				)
			),
			$email
		);
		return $capture();
	}

	/**
	 * Internal SMTP and subsequent customer mail through the same WP mailer.
	 */
	public function test_internal_smtp_and_customer_file_delivery(): void {
		$directory = $this->fixture();

		$this->transaction_mail( 'tester@example.test', 'Internal SMTP fixture', 'Internal fixture.', array( Message::INTERNAL_HEADER, 'From: Linker <sales@sunriverinverter.com>' ) );
		$this->assertFileExists( $directory . '/smtp.jsonl', 'An internal message actually reaches the loopback server.' );
		$smtp = (string) file_get_contents( $directory . '/smtp.jsonl' );
		$this->assertStringContainsString( 'Internal SMTP fixture', $smtp );
		$this->assertStringContainsString( 'From: Linker <sales@sunriverinverter.com>', $smtp );
		$this->assertStringNotContainsString( 'X-Linker-Internal', $smtp );
		$this->assertFileDoesNotExist( $directory . '/mail.eml' );

		$this->transaction_mail( 'tester@example.test', 'Customer file fixture', 'Customer fixture.', array( 'From: Linker <sales@de-linker.com>' ) );
		$this->assertStringContainsString( 'Customer file fixture', (string) file_get_contents( $directory . '/mail.eml' ) );
		$this->assertStringContainsString( 'From: Linker <sales@de-linker.com>', (string) file_get_contents( $directory . '/mail.eml' ) );
		$this->assertSame( $smtp, (string) file_get_contents( $directory . '/smtp.jsonl' ), 'The customer message never entered SMTP.' );
		$this->assertSame( '', $GLOBALS['phpmailer']->Password );
		$this->assertSame( '', $GLOBALS['phpmailer']->Username );
	}

	/**
	 * Env values are literal, including INI comment and assignment characters.
	 */
	public function test_password_punctuation_reaches_the_local_authenticator(): void {
		$directory = $this->fixture( 'fake;#=password' );
		$this->transaction_mail( 'tester@example.test', 'Literal env fixture', 'Fixture.', array( Message::INTERNAL_HEADER, 'From: Linker <sales@sunriverinverter.com>' ) );
		$this->assertFileExists( $directory . '/smtp.jsonl' );
		$this->assertFileDoesNotExist( $directory . '/mail.eml' );
	}

	/**
	 * An authentication failure queues the original email and releases the SMTP slot.
	 */
	public function test_auth_failure_queues_an_authenticated_retry(): void {
		$directory = $this->fixture();
		$file      = $directory . '/smtp.env';
		file_put_contents( $file, str_replace( 'fake-password', 'wrong-test-password', (string) file_get_contents( $file ) ) );
		$marker = self::newest_mail_job();
		$before = time();
		$this->transaction_mail( 'tester@example.test', 'Deferred SMTP fixture', 'Fixture.', array( Message::INTERNAL_HEADER, 'From: Linker <sales@sunriverinverter.com>' ) );
		$this->assertFileDoesNotExist( $directory . '/mail.eml' );
		$this->assertFileDoesNotExist( $directory . '/smtp.jsonl' );
		$jobs = self::mail_jobs_after( $marker );
		$this->assertCount( 1, $jobs );
		$outcome = ( new \Linker\Commerce\Mail\SmtpOutcome() )->last();
		$this->assertNotNull( $outcome );
		$this->assertSame( 'failure', $outcome['status'] );
		$this->assertSame( 'smtp_failure', $outcome['reason'] );
		$this->assertGreaterThanOrEqual( $before, $outcome['at'] );
		$block = new \Linker\Commerce\Health\InternalMail( new InternalSmtp( $file ) );
		$this->assertSame( 'The last SMTP attempt failed.', $block->entries()[0]['label'] );
		$locale_switch = new LocaleSwitch();
		$locale_switch->to( 'de_DE_formal' );
		try {
			$this->assertSame( 'Der letzte SMTP-Versuch ist fehlgeschlagen.', $block->entries()[0]['label'] );
		} finally {
			$locale_switch->back();
		}
		$this->assertStringNotContainsString( 'wrong-test-password', (string) wp_json_encode( $outcome ) );
		$this->assertCount( 0, json_decode( (string) get_option( \Linker\Commerce\Mail\OptionBudgetLedger::OPTION ), true )['entries'] );
		file_put_contents( $file, str_replace( 'wrong-test-password', 'fake-password', (string) file_get_contents( $file ) ) );
		do_action( Outbox::HOOK, $jobs[0] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound,WooCommerce.Commenting.CommentHooks.MissingHookComment -- Replay the original queued attempt.
		$this->assertStringContainsString( 'Deferred SMTP fixture', (string) file_get_contents( $directory . '/smtp.jsonl' ) );
		$this->assertFileDoesNotExist( $directory . '/mail.eml' );
	}

	/**
	 * TLS mode is configuration, and the shared mailer returns to native defaults.
	 */
	public function test_configured_encryption_and_reset_defaults(): void {
		$directory = $this->fixture();
		$file      = $directory . '/smtp.env';
		file_put_contents( $file, (string) file_get_contents( $file ) . "LINKER_SMTP_SECURE=ssl\n" );
		$mailer       = $GLOBALS['phpmailer'];
		$mailer->From = 'sales@sunriverinverter.com';
		$smtp         = new InternalSmtp( $file );
		$smtp->configure( $mailer, true );
		$this->assertSame( 'ssl', $mailer->SMTPSecure, 'Loopback does not select an encryption exception.' );
		$smtp->reset( $mailer );
		$this->assertSame( 25, $mailer->Port, 'PHPMailer native default.' );
		$this->assertTrue( $mailer->SMTPAutoTLS );
	}

	/**
	 * A mismatched From stays queued for the authenticated sender.
	 */
	public function test_mismatched_sender_waits_for_smtp_with_a_fixed_reason(): void {
		$directory = $this->fixture();
		$marker    = self::newest_mail_job();
		$this->transaction_mail( 'tester@example.test', 'Mismatched sender fixture', 'Fixture.', array( Message::INTERNAL_HEADER, 'From: Linker <sales@de-linker.com>' ) );
		$this->assertCount( 1, self::mail_jobs_after( $marker ) );
		$this->assertFileDoesNotExist( $directory . '/smtp.jsonl' );
		$this->assertFileDoesNotExist( $directory . '/mail.eml' );
		$last = ( new \Linker\Commerce\Mail\SmtpOutcome() )->last();
		$this->assertNotNull( $last );
		$this->assertSame( 'identity_mismatch', $last['reason'] );
	}

	/**
	 * A failed authenticated attempt keeps its marker and retries through SMTP.
	 */
	public function test_retry_redirection_throttle_and_secret_free_diagnostics(): void {
		$directory = $this->fixture( 'fake-password', 1 );
		$file      = $directory . '/smtp.env';
		file_put_contents( $file, str_replace( 'fake-password', 'wrong-test-password', (string) file_get_contents( $file ) ) );
		$lines = array();
		$log   = static function ( string $line ) use ( &$lines ): string {
			$lines[] = $line;
			return $line;
		};
		add_filter( 'woocommerce_logger_log_message', $log );
		$this->later(
			static function () use ( $log ): void {
				remove_filter( 'woocommerce_logger_log_message', $log );
			}
		);
		$test_mode = get_option( TestMode::OPTION );
		update_option( TestMode::OPTION, 'tester@example.test' );
		$this->later(
			static function () use ( $test_mode ): void {
				if ( false === $test_mode ) {
					delete_option( TestMode::OPTION );
				} else {
					update_option( TestMode::OPTION, $test_mode );
				}
			}
		);
		$option_writes = array();
		$record_option = static function ( $value, string $name ) use ( &$option_writes ) {
			$option_writes[ $name ] = $value;
			return $value;
		};
		add_filter( 'pre_update_option', $record_option, 10, 2 );
		$this->later(
			static function () use ( $record_option ): void {
				remove_filter( 'pre_update_option', $record_option, 10 );
			}
		);
		$marker = self::newest_mail_job();
		$this->transaction_mail( 'internal@example.test', 'Retry fixture', 'Retry fixture.', array( Message::INTERNAL_HEADER, 'From: Linker <sales@sunriverinverter.com>', 'Bcc: copy@example.test' ) );
		$ids = self::mail_jobs_after( $marker );
		$this->assertCount( 1, $ids );
		// A successful retry deletes its post, so the base cleanup can no longer
		// discover it. Keep this test's ID to remove its manually fired actions.
		$this->later(
			static function () use ( $ids ): void {
				as_unschedule_all_actions( Outbox::HOOK, array( $ids[0] ), Outbox::GROUP );
			}
		);
		$job = ( new JobStore() )->load( $ids[0] );
		$this->assertNotNull( $job );
		$this->assertTrue( $job['message']->is_internal() );
		$this->assertSame( array( 'internal@example.test' ), $job['message']->to );
		$this->assertContains( 'Bcc: copy@example.test', $job['message']->headers );
		$this->assertSame( 'Internal notification delivery failed.', get_post_meta( $ids[0], '_linker_mail_error', true ) );
		$this->assertStringNotContainsString( 'wrong-test-password', implode( "\n", $lines ) );
		$this->assertStringNotContainsString( 'wrong-test-password', (string) wp_json_encode( get_post_meta( $ids[0] ) ) );
		$this->assertSame( '', $GLOBALS['phpmailer']->Password, 'Failure clears authentication too.' );
		$this->assertFileDoesNotExist( $directory . '/smtp.jsonl' );
		file_put_contents( $file, str_replace( 'wrong-test-password', 'fake-password', (string) file_get_contents( $file ) ) );
		// #297 keeps the existing site quota even for SMTP: a full window queues the retry.
		delete_option( \Linker\Commerce\Mail\OptionBudgetLedger::OPTION );
		update_option( Throttle::OPTION, array_fill( 0, Throttle::PER_MINUTE, time() ), false );
		/**
		 * The existing Outbox retry hook, invoked as Action Scheduler invokes it.
		 *
		 * @since 0.2.0
		 */
		/** This action is documented in Mail\Module::register(). */
		do_action( Outbox::HOOK, $ids[0] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- this plugin's hook constant.
		$this->assertFileDoesNotExist( $directory . '/smtp.jsonl' );
		delete_option( \Linker\Commerce\Mail\OptionBudgetLedger::OPTION );
		delete_option( Throttle::OPTION );
		/**
		 * The existing Outbox retry hook, invoked as Action Scheduler invokes it.
		 *
		 * @since 0.2.0
		 */
		/** This action is documented in Mail\Module::register(). */
		do_action( Outbox::HOOK, $ids[0] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- this plugin's hook constant.
		$this->assertNull( ( new JobStore() )->load( $ids[0] ) );
		$this->assertCount( 1, (array) file( $directory . '/smtp.jsonl', FILE_IGNORE_NEW_LINES ) );
		$message = json_decode( (string) file_get_contents( $directory . '/smtp.jsonl' ), true );
		$this->assertSame( array( 'RCPT TO:<tester@example.test>' ), $message['recipients'] );
		$this->assertStringNotContainsString( 'Bcc:', $message['message'] );
		$this->assertStringNotContainsString( 'fake-password', implode( "\n", $lines ) );
		$this->assertCount( 1, json_decode( (string) get_option( \Linker\Commerce\Mail\OptionBudgetLedger::OPTION ), true )['entries'] );
		$this->assertNotEmpty( $option_writes, 'Observe actual quota writes through WordPress.' );
		$this->assertStringNotContainsString( 'fake-password', (string) wp_json_encode( $option_writes ) );
		$this->assertStringNotContainsString( 'LINKER_SMTP_', (string) wp_json_encode( $option_writes ) );
		$last = ( new \Linker\Commerce\Mail\SmtpOutcome() )->last();
		$this->assertNotNull( $last );
		$this->assertSame( 'success', $last['status'] );
		$this->assertSame( array(), ( new \Linker\Commerce\Health\InternalMail( new InternalSmtp( $file ) ) )->entries() );
	}

	/**
	 * Missing configuration falls back to a file and is visible in EN and DE.
	 */
	public function test_missing_configuration_queues_and_reports_once_per_digest(): void {
		$directory = $this->fixture();
		unlink( $directory . '/smtp.env' );
		foreach ( array(
			'en_US'        => 'Internal mail not authenticated.',
			'de_DE_formal' => 'Interne E-Mails sind nicht authentifiziert.',
		) as $locale => $warning ) {
			$locale_switch = new LocaleSwitch();
			$locale_switch->to( $locale );
			try {
				delete_option( \Linker\Commerce\Mail\SmtpOutcome::OPTION );
				$block = new \Linker\Commerce\Health\InternalMail( new InternalSmtp( $directory . '/smtp.env' ) );
				$this->assertCount( 1, $block->entries() );
				$this->assertSame( $warning, $block->entries()[0]['label'] );
				WC()->mailer();
				$plugin = WP_PLUGIN_DIR . '/linker-commerce/linker-commerce.php';
				$body   = wc_get_template_html(
					'emails/linker-digest.php',
					array(
						'email_heading'      => 'Digest fixture',
						'additional_content' => '',
						'sent_to_admin'      => true,
						'plain_text'         => false,
						'email'              => new \Linker\Commerce\Digest\DigestEmail( $plugin, new \Linker\Commerce\Settings\Options() ),
						'blocks'             => array( $block ),
					),
					'',
					dirname( $plugin ) . '/templates/'
				);
				$this->assertSame( 1, substr_count( $body, $warning ), 'The real digest template renders the warning once.' );
				$this->transaction_mail( 'tester@example.test', 'Fallback fixture', $block->entries()[0]['label'], array( Message::INTERNAL_HEADER, 'From: Linker <sales@sunriverinverter.com>' ) );
			} finally {
				$locale_switch->back();
			}
		}
		$this->assertFileDoesNotExist( $directory . '/mail.eml' );
		$this->assertFileDoesNotExist( $directory . '/smtp.jsonl' );
		$blocks = ( new \Linker\Commerce\Digest\Blocks( new JobStore() ) )->all();
		$this->assertCount( 1, array_filter( $blocks, static fn ( \Linker\Commerce\Digest\Block $block ): bool => 'internal_mail' === $block->id() ) );
	}

	/**
	 * The actual daily digest survives an SMTP authentication outage.
	 */
	public function test_digest_records_authentication_failure_without_php_mail(): void {
		$directory = $this->fixture();
		$file      = $directory . '/smtp.env';
		file_put_contents( $file, str_replace( 'fake-password', 'wrong-test-password', (string) file_get_contents( $file ) ) );
		WC()->mailer();
		$email = new \Linker\Commerce\Digest\DigestEmail( WP_PLUGIN_DIR . '/linker-commerce/linker-commerce.php', new \Linker\Commerce\Settings\Options() );
		$email->send_report( array( new \Linker\Commerce\Health\InternalMail( new InternalSmtp( $file ) ) ) );
		$this->assertFileDoesNotExist( $directory . '/smtp.jsonl' );
		$this->assertFileDoesNotExist( $directory . '/mail.eml' );
		$last = ( new \Linker\Commerce\Mail\SmtpOutcome() )->last();
		$this->assertNotNull( $last );
		$this->assertSame( 'failure', $last['status'] );
	}

	/**
	 * Only authorized staff can read configuration status, never config values.
	 */
	public function test_staff_rest_readback_has_no_credentials(): void {
		$before = get_option( \Linker\Commerce\Mail\CapacityHealth::OPTION );
		$this->later(
			static function () use ( $before ): void {
				false === $before ? delete_option( \Linker\Commerce\Mail\CapacityHealth::OPTION ) : update_option( \Linker\Commerce\Mail\CapacityHealth::OPTION, $before, false );
			}
		);
		\Linker\Commerce\Mail\CapacityHealth::failed();
		$directory = $this->fixture();
		$server    = rest_get_server();
		$health    = new \Linker\Commerce\Mail\SmtpHealth( new InternalSmtp( $directory . '/smtp.env' ), new SmtpOutcome(), new CustomerSmtp( $directory . '/customer-smtp.env' ) );
		$health->register_routes();
		$this->later(
			static function (): void {
				( new \Linker\Commerce\Mail\SmtpHealth() )->register_routes();
			}
		);
		wp_set_current_user( 0 );
		$this->assertSame( 401, $server->dispatch( new \WP_REST_Request( 'GET', '/linker/v1/mail-health' ) )->get_status() );
		wp_set_current_user( 1 );
		$response = $server->dispatch( new \WP_REST_Request( 'GET', '/linker/v1/mail-health' ) );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertTrue( $data['smtp_configured'] );
		$this->assertSame( 'SMTP configured', $data['label'] );
		$this->assertSame( array( 'smtp_configured', 'label', 'last_outcome', 'capacity_failure', 'customer_smtp' ), array_keys( $data ) );
		$this->assertSame(
			array(
				'readiness'    => 'php',
				'last_outcome' => null,
			),
			$data['customer_smtp']
		);
		$this->assertSame( array( 'at', 'reason' ), array_keys( $data['capacity_failure'] ) );
		$this->assertIsInt( $data['capacity_failure']['at'] );
		$this->assertSame( 'notification_not_accepted', $data['capacity_failure']['reason'] );
		$this->assertStringNotContainsString( 'fake-password', (string) wp_json_encode( $data ) );
	}

	/**
	 * Start a test-owned loopback sink and configure a fake server file.
	 *
	 * @param string $password      Fake password accepted by the local sink.
	 * @param int    $mail_failures Number of initial file deliveries to reject.
	 */
	private function fixture( string $password = 'fake-password', int $mail_failures = 0 ): string {
		foreach ( array( SmtpOutcome::CUSTOMER_OPTION, 'woocommerce_email_from_address' ) as $key ) {
			$old = get_option( $key );
			$this->later(
				static function () use ( $key, $old ): void {
					false === $old ? delete_option( $key ) : update_option( $key, $old );
				}
			);
		}
		delete_option( SmtpOutcome::CUSTOMER_OPTION );
		update_option( 'woocommerce_email_from_address', 'sales@de-linker.com' );
		$previous_to     = get_option( TestMode::OPTION );
		$previous_digest = get_option( 'linker_commerce_team_locale' );
		update_option( 'linker_commerce_team_locale', 'en_US', false );
		$this->later(
			static function () use ( $previous_digest ): void {
				if ( false !== $previous_digest ) {
					update_option( 'linker_commerce_team_locale', $previous_digest, false );
				}
			}
		);
		update_option( TestMode::OPTION, 'tester@example.test' );
		$this->later(
			static function () use ( $previous_to ): void {
				if ( false === $previous_to ) {
					delete_option( TestMode::OPTION ); } else {
								update_option( TestMode::OPTION, $previous_to, false ); }
			}
		);
		$previous_outcome = get_option( 'linker_commerce_internal_smtp_outcome' );
		delete_option( 'linker_commerce_internal_smtp_outcome' );
		$this->later(
			static function () use ( $previous_outcome ): void {
				if ( false === $previous_outcome ) {
					delete_option( 'linker_commerce_internal_smtp_outcome' ); } else {
								update_option( 'linker_commerce_internal_smtp_outcome', $previous_outcome, false ); }
			}
		);
		$directory = sys_get_temp_dir() . '/linker-smtp-' . self::tag();
		mkdir( $directory );
		$this->later(
			static function () use ( $directory ): void {
				$files = glob( $directory . '/*' );
				foreach ( false === $files ? array() : $files as $file ) {
					unlink( $file );
				}
				rmdir( $directory );
			}
		);
		$pipes = array();
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- test-owned loopback fixture, never production.
		$process = proc_open(
			array( 'python3', dirname( __DIR__, 2 ) . '/fixtures/smtp_sink.py', $directory . '/smtp.jsonl', $password ),
			array(
				0 => array( 'pipe', 'r' ),
				1 => array( 'pipe', 'w' ),
				2 => array( 'file', $directory . '/sink.log', 'a' ),
			),
			$pipes
		);
		$this->assertIsResource( $process );
		$this->later(
			static function () use ( $process, $pipes ): void {
				proc_terminate( $process );
				foreach ( $pipes as $pipe ) {
					fclose( $pipe );
				}
				proc_close( $process );
			}
		);
		// Fixture startup is bounded by the health monitor's local test timeout.
		stream_set_timeout( $pipes[1], (int) \Linker\Commerce\Health\Monitor::TIMEOUT_SECONDS );
		$port = (int) fgets( $pipes[1] );
		$this->assertGreaterThan( 0, $port );
		file_put_contents( $directory . '/smtp.env', "LINKER_SMTP_HOST=127.0.0.1\nLINKER_SMTP_PORT={$port}\nLINKER_SMTP_USER=sales@sunriverinverter.com\nLINKER_SMTP_PASS={$password}\nLINKER_SMTP_SECURE=\n" );

		$this->install_outbox( new InternalSmtp( $directory . '/smtp.env' ), $directory, $mail_failures );
		return $directory;
	}

	/** Existing unlabelled attempts do not throttle the verified SMTP plan as PHP. */
	public function test_smtp_succeeds_after_legacy_php_budget_is_full(): void {
		$directory = $this->fixture();
		$legacy    = array_fill( 0, Throttle::PER_DAY, time() - 120 );
		update_option( Throttle::OPTION, $legacy, false );
		$this->transaction_mail( 'original@example.test', 'Real internal capacity fixture', 'Fixture.', array( Message::INTERNAL_HEADER, 'From: Linker <sales@sunriverinverter.com>' ) );
		$this->assertFileExists( $directory . '/smtp.jsonl' );
		$this->assertFileDoesNotExist( $directory . '/mail.eml' );
		$this->assertSame( $legacy, get_option( Throttle::OPTION ) );
		$entries = json_decode( get_option( \Linker\Commerce\Mail\OptionBudgetLedger::OPTION ), true )['entries'];
		// One released definite-failure reservation leaves 81 SMTP entries where the
		// pre-lifecycle count was 82.
		$this->assertCount( 81, array_filter( $entries, static fn ( array $entry ): bool => Throttle::SMTP === $entry['transport'] ) );
		$this->assertCount( 80, array_filter( $entries, static fn ( array $entry ): bool => Throttle::PHP === $entry['transport'] ) );
		$this->assertStringContainsString( 'RCPT TO:<tester@example.test>', (string) file_get_contents( $directory . '/smtp.jsonl' ) );
	}

	/** Failed SMTP cannot use a full PHP pool; recovery retries only the original job. */
	public function test_smtp_failure_php_full_then_recovered_smtp(): void {
		$directory = $this->fixture();
		$file      = $directory . '/smtp.env';
		file_put_contents( $file, str_replace( 'fake-password', 'wrong-test-password', (string) file_get_contents( $file ) ) );
		$legacy = array_fill( 0, Throttle::PER_DAY, time() - 120 );
		update_option( Throttle::OPTION, $legacy, false );
		$marker = self::newest_mail_job();
		$before = time();
		$this->transaction_mail( 'original@example.test', 'Failed channel fixture', 'Original fixture.', array( Message::INTERNAL_HEADER, 'From: Linker <sales@sunriverinverter.com>' ) );
		$this->assertFileDoesNotExist( $directory . '/smtp.jsonl' );
		$this->assertFileDoesNotExist( $directory . '/mail.eml' );
		$ids = self::mail_jobs_after( $marker );
		$this->assertCount( 1, $ids );
		$jobs = new JobStore();
		$job  = $jobs->load( $ids[0] );
		$this->assertNotNull( $job );
		$this->assertSame( 1, $job['attempts'] );
		$this->assertSame( array( 'original@example.test' ), $job['message']->to );
		$scheduled = as_next_scheduled_action( Outbox::HOOK, array( $ids[0] ), Outbox::GROUP );
		$this->assertIsInt( $scheduled );
		$this->assertEqualsWithDelta( $before + Outbox::RETRY_DELAYS[0], $scheduled, 3, 'PHP exhaustion must not delay the recovered SMTP channel for a day.' );
		file_put_contents( $file, str_replace( 'wrong-test-password', 'fake-password', (string) file_get_contents( $file ) ) );
		/** This action is documented in Mail\Module::register(). */
		do_action( Outbox::HOOK, $ids[0] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- Fixed native Outbox retry.
		/** This action is documented in Mail\Module::register(). */
		do_action( Outbox::HOOK, $ids[0] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- Duplicate delivery owner must be idempotent.
		$this->assertNull( $jobs->load( $ids[0] ) );
		$lines = file( $directory . '/smtp.jsonl', FILE_IGNORE_NEW_LINES );
		$this->assertIsArray( $lines );
		$this->assertCount( 1, $lines );
		$this->assertFileDoesNotExist( $directory . '/mail.eml' );
		$this->assertSame( $legacy, get_option( Throttle::OPTION ) );
		$entries = json_decode( get_option( \Linker\Commerce\Mail\OptionBudgetLedger::OPTION ), true )['entries'];
		// The lifecycle released one definite-failure SMTP reservation: 82 -> 81.
		$this->assertCount( 81, array_filter( $entries, static fn ( array $entry ): bool => Throttle::SMTP === $entry['transport'] ) );
		$this->assertCount( 80, array_filter( $entries, static fn ( array $entry ): bool => Throttle::PHP === $entry['transport'] ) );
		as_unschedule_all_actions( Outbox::HOOK, array( $ids[0] ), Outbox::GROUP );
	}

	/** No configured SMTP and a full PHP pool remains queued without claiming delivery. */
	public function test_unavailable_smtp_and_full_php_does_not_claim_a_send(): void {
		$directory = $this->fixture();
		unlink( $directory . '/smtp.env' );
		$legacy = array_fill( 0, Throttle::PER_DAY, time() - 120 );
		update_option( Throttle::OPTION, $legacy, false );
		$marker = self::newest_mail_job();
		$this->transaction_mail( 'original@example.test', 'No channel fixture', 'Fixture.', array( Message::INTERNAL_HEADER, 'From: Linker <sales@sunriverinverter.com>' ) );
		$this->assertFileDoesNotExist( $directory . '/smtp.jsonl' );
		$this->assertFileDoesNotExist( $directory . '/mail.eml' );
		$ids = self::mail_jobs_after( $marker );
		$this->assertCount( 1, $ids );
		$job = ( new JobStore() )->load( $ids[0] );
		$this->assertNotNull( $job );
		$this->assertSame( 1, $job['attempts'], 'Missing SMTP configuration counts as a failed delivery attempt.' );
		$outcome = ( new \Linker\Commerce\Mail\SmtpOutcome() )->last();
		$this->assertNotNull( $outcome );
		$this->assertSame( 'failure', $outcome['status'] );
		$this->assertSame( $legacy, get_option( Throttle::OPTION ) );
	}

	/** A trusted staff-restored original job can use the reserved SMTP capacity. */
	public function test_staff_release_can_use_reserved_smtp_slots_without_rewriting_message(): void {
		$directory = $this->fixture();
		$now       = time();
		$entries   = array_fill(
			0,
			Throttle::SMTP_PER_DAY - Throttle::SMTP_RESERVE,
			array(
				'time'      => $now - 120,
				'transport' => Throttle::SMTP,
			)
		);
		update_option( \Linker\Commerce\Mail\OptionBudgetLedger::OPTION, wp_json_encode( array( 'entries' => $entries ) ), false );
		$jobs    = new JobStore();
		$message = $this->transaction_message( 'Staff-restored fixture', 'Original body.' );
		$id      = $jobs->create( $message );
		$jobs->promote( $id );
		$readback = $jobs->load( $id );
		$this->assertNotNull( $readback );
		$this->assertSame( $message->to_array(), $readback['message']->to_array() );
		/** This action is documented in Mail\Module::register(). */
		do_action( Outbox::HOOK, $id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- Fixed native Outbox retry.
		$this->assertNull( $jobs->load( $id ) );
		$this->assertFileExists( $directory . '/smtp.jsonl' );
		$this->assertFileDoesNotExist( $directory . '/mail.eml' );
		$entries = json_decode( get_option( \Linker\Commerce\Mail\OptionBudgetLedger::OPTION ), true )['entries'];
		$this->assertCount( 361, $entries );
	}

	/** Disabled review producers cannot use the critical SMTP reserve. */
	public function test_pending_review_aggregate_produces_no_job_or_transport(): void {
		$directory = $this->fixture();
		$now       = time();
		$entries   = array_fill(
			0,
			Throttle::SMTP_PER_DAY - Throttle::SMTP_RESERVE,
			array(
				'time'      => $now - 120,
				'transport' => Throttle::SMTP,
			)
		);
		$budget    = wp_json_encode( array( 'entries' => $entries ) );
		update_option( \Linker\Commerce\Mail\OptionBudgetLedger::OPTION, $budget, false );
		$summary = new \Linker\Commerce\Health\ReviewSummary(
			static fn () => array(
				'count'  => 77,
				'oldest' => $now - 600,
				'url'    => admin_url(),
			)
		);
		$marker  = self::newest_mail_job();
		( new \Linker\Commerce\Health\ReviewReminder( $summary ) )->tick();
		$this->assertSame( array(), self::mail_jobs_after( $marker ) );
		$this->assertSame( $budget, get_option( \Linker\Commerce\Mail\OptionBudgetLedger::OPTION ) );
		$this->assertFileDoesNotExist( $directory . '/smtp.jsonl' );
		$this->assertFileDoesNotExist( $directory . '/mail.eml' );
	}

	/** Retired reminders cannot spend either transport; other critical recovery still works. */
	public function test_existing_reminder_is_retained_without_spending_critical_capacity(): void {
		$directory = $this->fixture();
		$now       = time();
		$entries   = array();
		foreach ( array(
			Throttle::SMTP => 360,
			Throttle::PHP  => 64,
		) as $transport => $count ) {
			for ( $i = 0; $i < $count; ++$i ) {
				$entries[] = array(
					'time'      => $now - 300,
					'transport' => $transport,
					'origin'    => 'legacy',
				);
			}
		}
		$budget = wp_json_encode( array( 'entries' => $entries ) );
		update_option( \Linker\Commerce\Mail\OptionBudgetLedger::OPTION, $budget, false );
		$jobs    = new JobStore();
		$message = new Message( array( self::TESTER ), 'Synthetic retired reminder', 'Original reminder body.', array( Message::INTERNAL_HEADER, 'From: Linker <sales@sunriverinverter.com>' ), array(), true, Message::REVIEW_REMINDER );
		$id      = $jobs->create( $message );
		for ( $i = 0; $i < 3; ++$i ) {
			do_action( Outbox::HOOK, $id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- Actual repeated native consumer.
		}
		$stored = $jobs->load( $id );
		$this->assertNotNull( $stored );
		$this->assertSame( $message->to_array(), $stored['message']->to_array() );
		$this->assertSame( 0, $stored['attempts'] );
		$this->assertSame( Message::REVIEW_REMINDER, ( new TestMode() )->redirect( $stored['message'] )->category );
		$this->assertTrue( \Linker\Commerce\Mail\NotificationHold::job_held( $id ) );
		$this->assertSame( $budget, get_option( \Linker\Commerce\Mail\OptionBudgetLedger::OPTION ) );
		$this->assertFileDoesNotExist( $directory . '/smtp.jsonl' );
		$this->assertFileDoesNotExist( $directory . '/mail.eml' );
		$manual = $this->transaction_message( 'Manual critical recovery', 'Original normal message.' );
		$normal = $jobs->create( $manual );
		$jobs->promote( $normal );
		do_action( Outbox::HOOK, $normal ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- Existing normal critical consumer.
		$this->assertNull( $jobs->load( $normal ) );
		$this->assertFileDoesNotExist( $directory . '/mail.eml' );
		$this->assertStringContainsString( 'Manual critical recovery', (string) file_get_contents( $directory . '/smtp.jsonl' ) );
		as_unschedule_all_actions( Outbox::HOOK, array( $normal ), Outbox::GROUP );
	}

	/**
	 * Replace only this process's Outbox hooks and mail capture, restoring both.
	 *
	 * @param InternalSmtp $smtp      Transport configured with fake values.
	 * @param string       $directory Local capture directory.
	 * @param int          $mail_failures Initial file deliveries to reject.
	 */
	private function install_outbox( InternalSmtp $smtp, string $directory, int $mail_failures = 0 ): void {
		$hooks = array();
		foreach ( array( 'pre_wp_mail', 'wp_mail_failed', 'phpmailer_init', Outbox::HOOK ) as $name ) {
			$hooks[ $name ] = isset( $GLOBALS['wp_filter'][ $name ] ) ? clone $GLOBALS['wp_filter'][ $name ] : null;
			remove_all_filters( $name );
		}
		$previous = $GLOBALS['phpmailer'] ?? null;
		$this->later(
			static function () use ( $hooks, $previous ): void {
				foreach ( $hooks as $name => $hook ) {
					if ( null === $hook ) {
						unset( $GLOBALS['wp_filter'][ $name ] );
					} else {
						$GLOBALS['wp_filter'][ $name ] = $hook;
					}
				}
				$GLOBALS['phpmailer'] = $previous;
			}
		);
		require_once ABSPATH . (string) constant( 'WPINC' ) . '/PHPMailer/PHPMailer.php';
		require_once ABSPATH . (string) constant( 'WPINC' ) . '/PHPMailer/SMTP.php';
		require_once ABSPATH . (string) constant( 'WPINC' ) . '/PHPMailer/Exception.php';
		require_once ABSPATH . (string) constant( 'WPINC' ) . '/class-wp-phpmailer.php';
		$GLOBALS['phpmailer'] = new class( $directory, $mail_failures ) extends WP_PHPMailer {
			/**
			 * Exceptions match WordPress's normal mailer.
			 *
			 * @param string $directory Local capture directory.
			 * @param int    $mail_failures Initial file deliveries to reject.
			 */
			public function __construct( private readonly string $directory, private int $mail_failures ) {
				parent::__construct( true );
			}

			/**
			 * Only the test-owned loopback connection may leave PHP; mail() is a file.
			 *
			 * @throws \RuntimeException When the test attempts a non-loopback connection.
			 * @throws \PHPMailer\PHPMailer\Exception On an injected local mail failure.
			 */
			public function postSend(): bool {
				if ( 'smtp' === $this->Mailer ) {
					if ( 'smtp.exmail.qq.com' === $this->Host ) {
						if ( ! $this->SMTPAuth || 'ssl' !== $this->SMTPSecure || 465 !== $this->Port || 'chester@de-linker.com' !== $this->Username || $this->Username !== $this->Sender || $this->Username !== $this->From || empty( $this->SMTPOptions['ssl']['verify_peer'] ) || empty( $this->SMTPOptions['ssl']['verify_peer_name'] ) || ! empty( $this->SMTPOptions['ssl']['allow_self_signed'] ) ) {
							throw new \RuntimeException( 'Customer sender or encryption changed.' );
						}
						if ( 'synthetic-customer-secret' !== $this->Password ) {
							throw new \PHPMailer\PHPMailer\Exception( 'Simulated rejection containing fake-rejection.' );
						}
						file_put_contents( $this->directory . '/customer.eml', $this->getSentMIMEMessage(), FILE_APPEND );
						return true;
					}
					if ( '127.0.0.1' !== $this->Host ) {
						throw new \RuntimeException( 'SMTP fixture refuses non-loopback hosts.' );
					}
					return parent::postSend();
				}
				if ( $this->mail_failures > 0 ) {
					--$this->mail_failures;
					throw new \PHPMailer\PHPMailer\Exception( 'Fake mail failure: wrong-test-password' );
				}
				file_put_contents( $this->directory . '/mail.eml', $this->getSentMIMEMessage(), FILE_APPEND );
				return true;
			}
		};
		$outbox               = new Outbox( new JobStore(), new Throttle( new \Linker\Commerce\Mail\OptionBudgetLedger() ), new TestMode(), $smtp, new SmtpOutcome(), new CustomerSmtp( $directory . '/customer-smtp.env' ) );
		add_filter( 'pre_wp_mail', array( $outbox, 'intercept' ), 10, 2 );
		add_action( 'wp_mail_failed', array( $outbox, 'remember_error' ) );
		add_action( 'phpmailer_init', array( $outbox, 'configure_mailer' ) );
		add_action( Outbox::HOOK, array( $outbox, 'retry' ) );
	}
}

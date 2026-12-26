<?php
/**
 * Tests for the Quotation email.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Quotation;

use Linker\Commerce\Inquiry\OrderLocale;
use Linker\Commerce\Quotation\Emails\QuotationIssuedEmail;
use Linker\Commerce\Quotation\Issuer;
use Linker\Commerce\Quotation\Notice;
use Linker\Commerce\Registration\ApprovalState;
use Linker\Commerce\Tests\TestCase;
use Mockery;
use WC_Order;
use WP_Mock;

/**
 * Tests for QuotationIssuedEmail.
 *
 * @covers \Linker\Commerce\Quotation\Emails\QuotationIssuedEmail
 */
final class QuotationIssuedEmailTest extends TestCase {

	/**
	 * The plugin's text domain may reload while an email renders (LocaleSwitch).
	 */
	public function setUp(): void {
		parent::setUp();
		$this->reload_plugin_textdomain();
		$GLOBALS['wpdb']         = Mockery::mock( \wpdb::class );
		$GLOBALS['wpdb']->prefix = 'wp_';
		$GLOBALS['wpdb']->allows( 'prepare' )->andReturn( 'lock' );
		$GLOBALS['wpdb']->allows( 'get_var' )->andReturn( '1' );
	}

	/** A revoked owner gets no fallback billing email, even on a revision retry. */
	public function test_revision_replay_retires_a_restricted_notice_once(): void {
		$this->plain_text();
		WP_Mock::userFunction( 'plugin_dir_path', array( 'return' => '/plugin/' ) );
		$this->expect_action_on_any( 'woocommerce_order_status_inquiry-received_to_quotation-issued_notification', QuotationIssuedEmail::class, 'trigger', 10, 2 );
		$meta  = array(
			Issuer::NUMBER_META         => 'QT-2026-0001-R2',
			Issuer::NOTICE_PENDING_META => 'yes',
			Notice::ACCEPTED            => 'QT-2026-0001',
		);
		$order = Mockery::mock( WC_Order::class );
		$order->allows( 'read_meta_data' )->with( true );
		$order->allows( 'get_meta' )->andReturnUsing(
			static function ( string $key ) use ( &$meta ): string {
				return $meta[ $key ] ?? '';
			}
		);
		$order->allows( 'update_meta_data' )->andReturnUsing(
			static function ( string $key, string $value ) use ( &$meta ): void {
				$meta[ $key ] = $value;
			}
		);
		$order->expects( 'save_meta_data' )->once();
		$order->allows( 'has_status' )->with( \Linker\Commerce\Inquiry\Statuses::QUOTATION )->andReturnTrue();
		$order->allows( 'get_customer_id' )->andReturn( 5 );
		$order->allows( 'get_billing_email' )->never();
		WP_Mock::userFunction( 'get_user_meta' )->with( 5, ApprovalState::STATUS_META, true )->once()->andReturn( ApprovalState::RESTRICTED );
		WP_Mock::userFunction( 'get_userdata' )->never();
		WP_Mock::userFunction( 'switch_to_locale' )->never();
		$email  = new QuotationIssuedEmail(
			'/plugin/linker-commerce.php',
			static fn ( callable $work ) => $work(),
			static fn ( int $id ): ?WC_Order => 20 === $id ? $order : null
		);
		$mailer = Mockery::mock( \stdClass::class );
		$mailer->allows( 'get_emails' )->andReturn( array( QuotationIssuedEmail::class => $email ) );
		$woo = Mockery::mock( \stdClass::class );
		$woo->allows( 'mailer' )->andReturn( $mailer );
		WP_Mock::userFunction( 'WC', array( 'return' => $woo ) );

		Notice::notify( 20 );
		Notice::notify( 20 );

		self::assertSame( 'no', $meta[ Issuer::NOTICE_PENDING_META ] );
		self::assertSame( 'QT-2026-0001-R2', $meta[ Notice::ACCEPTED ] );
		self::assertArrayNotHasKey( Notice::JOB, $meta );
		self::assertSame( '', $email->recipient );
	}

	/**
	 * Issuing emails the customer, in the inquiry's language, the number, validity and a link; no attachment.
	 */
	public function test_sends_the_link(): void {
		$this->plain_text();
		$this->options( array() );
		WP_Mock::userFunction( 'plugin_dir_path', array( 'return' => '/plugin/' ) );
		$this->expect_action_on_any( 'woocommerce_order_status_inquiry-received_to_quotation-issued_notification', QuotationIssuedEmail::class, 'trigger', 10, 2 );
		$order            = Mockery::mock( WC_Order::class );
		$user             = new \WP_User();
		$user->user_email = 'maria@example.test';
		WP_Mock::userFunction( 'get_userdata', array( 'return' => $user ) );
		WP_Mock::userFunction( 'get_user_meta', array( 'return' => 'approved' ) );
		$order->allows( 'get_meta' )->with( QuotationIssuedEmail::PENDING )->andReturn( 'yes' );
		$order->allows( 'get_id' )->andReturn( 20 );
		$order->allows( 'get_billing_email' )->andReturn( 'maria@example.test' );
		$order->allows( 'get_order_number' )->andReturn( '20' );
		$order->allows( 'get_customer_id' )->andReturn( 5 );
		$order->allows( 'get_meta' )->with( OrderLocale::META )->andReturn( 'en_US' );
		$order->allows( 'get_meta' )->with( Issuer::NUMBER_META )->andReturn( 'QT-2026-0001' );
		$order->allows( 'get_meta' )->with( Issuer::ISSUED_META )->andReturn( '1760000000' );
		$order->allows( 'get_meta' )->with( Issuer::FILE_META )->andReturn( '20/quote.pdf' );
		$order->allows( 'get_meta' )->with( \Linker\Commerce\Quotation\IssuedTerms::META )->andReturn(
			array(
				'order_id'    => 20,
				'number'      => 'QT-2026-0001',
				'issued'      => '1760000000',
				'currency'    => 'EUR',
				'total'       => '119',
				'total_tax'   => '19',
				'lines'       => array(
					array(
						'product_id'   => 9,
						'variation_id' => 0,
						'quantity'     => 1,
						'name'         => 'Inverter',
						'sku'          => 'PV1',
						'subtotal'     => '100',
						'total'        => '100',
					),
				),
				'fees'        => array(),
				'taxes'       => array(),
				'valid_until' => '2025-11-08',
				'expires_at'  => 1762646400,
			)
		);
		$order->allows( 'get_meta' )->with( QuotationIssuedEmail::ACCEPTED )->andReturn( '' );
		$order->allows( 'get_meta' )->with( \Linker\Commerce\Inquiry\Assessment\Reviews::ERASED )->andReturn( '' );
		$order->allows( 'update_meta_data' );
		$order->allows( 'save_meta_data' );
		$order->allows( 'read_meta_data' );
		$order->allows( 'has_status' )->with( \Linker\Commerce\Inquiry\Statuses::QUOTATION )->andReturnTrue();
		WP_Mock::userFunction( 'wc_get_order', array( 'return' => $order ) );
		WP_Mock::expectFilterAdded( 'pre_wp_mail', static fn (): bool => false, 9, 2 );
		WP_Mock::expectFilterAdded( 'woocommerce_email_log_enabled', static fn (): bool => false );
		$order->allows( 'get_view_order_url' )->andReturn( 'https://example.test/my-account/inquiry/20/' );
		$this->allow_locale_switch( 'en_US' );
		WP_Mock::expectAction( 'linker_test_email_sent', 'linker_quotation_issued', 'maria@example.test' );

		$email = new QuotationIssuedEmail(
			'/plugin/linker-commerce.php',
			static fn ( callable $work ) => $work(),
			static function ( int $id ) use ( $order ): WC_Order {
				unset( $id );
				return $order;
			}
		);
		$email->trigger( 20, $order );

		$this->assertSame( 'QT-2026-0001', $email->placeholders['{quotation_number}'] );
		$this->assertSame( 'Your Quotation {quotation_number} for inquiry #{order_number}', $email->get_default_subject() );

		WP_Mock::userFunction( 'pll_get_post', array( 'return' => 0 ) );
		WP_Mock::userFunction( 'get_permalink', array( 'return' => 'https://example.test/my-account/' ) );
		WP_Mock::userFunction( 'wp_date', array( 'return' => static fn ( string $format, int $time ): string => gmdate( 'Y-m-d', $time ) ) );
		WP_Mock::userFunction( 'home_url', array( 'return' => 'https://example.test/' ) );
		WP_Mock::userFunction( 'add_query_arg', array( 'return' => static fn ( array $args, string $url ): string => $url . '?' . http_build_query( $args ) ) );
		WP_Mock::userFunction(
			'wc_get_template_html',
			array(
				'times'  => 1,
				'args'   => array(
					'emails/linker-quotation-issued.php',
					Mockery::on(
						static fn ( array $args ): bool => 'QT-2026-0001' === $args['quotation_number']
							&& '2025-11-08' === $args['valid_until']
							&& 'https://example.test/my-account/?linker_quotation=20' === $args['quotation_url']
					),
					'',
					'/plugin/templates/',
				),
				'return' => '<p>ok</p>',
			)
		);
		$this->assertSame( '<p>ok</p>', $email->get_content_html() );
		$this->assertConditionsMet();
	}

	/**
	 * A status change into "Quotation issued" that could not issue — no
	 * bank account, an empty inquiry, a line without a price — leaves the number
	 * empty. That transition must not send the customer an email with an empty
	 * number, a validity of 1970 and a download that 404s.
	 */
	public function test_does_not_send_when_the_number_is_missing(): void {
		$this->plain_text();
		WP_Mock::userFunction( 'plugin_dir_path', array( 'return' => '/plugin/' ) );
		$this->expect_action_on_any( 'woocommerce_order_status_inquiry-received_to_quotation-issued_notification', QuotationIssuedEmail::class, 'trigger', 10, 2 );
		$order = Mockery::mock( WC_Order::class );
		$order->allows( 'get_meta' )->with( Issuer::NUMBER_META )->andReturn( '' );
		$order->allows( 'get_meta' )->with( QuotationIssuedEmail::ACCEPTED )->andReturn( '' );
		$order->allows( 'get_meta' )->with( QuotationIssuedEmail::PENDING )->andReturn( '' );
		$order->allows( 'get_meta' )->with( \Linker\Commerce\Inquiry\Assessment\Reviews::ERASED )->andReturn( '' );
		$order->allows( 'read_meta_data' );
		$order->allows( 'has_status' )->andReturnTrue();
		WP_Mock::userFunction( 'wc_get_order', array( 'return' => $order ) );
		$order->allows( 'get_billing_email' )->never();
		$order->allows( 'get_meta' )->with( Issuer::ISSUED_META )->never();
		WP_Mock::userFunction( 'switch_to_locale' )->never();

		$email = new QuotationIssuedEmail(
			'/plugin/linker-commerce.php',
			static fn ( callable $work ) => $work(),
			static function ( int $id ) use ( $order ): WC_Order {
				unset( $id );
				return $order;
			}
		);
		$email->trigger( 20, $order );

		$this->assertSame( '', $email->placeholders['{quotation_number}'] );
		$this->assertSame( '', $email->recipient );
		$this->assertConditionsMet();
	}

	/**
	 * Rendering the same blocked inquiry must not invent a validity of 1970 or a
	 * download link. trigger() already refuses to send; the body refuses too.
	 */
	public function test_does_not_render_a_letter_when_the_number_is_missing(): void {
		$this->plain_text();
		WP_Mock::userFunction( 'plugin_dir_path', array( 'return' => '/plugin/' ) );
		$this->expect_action_on_any( 'woocommerce_order_status_inquiry-received_to_quotation-issued_notification', QuotationIssuedEmail::class, 'trigger', 10, 2 );
		$order = Mockery::mock( WC_Order::class );
		$order->allows( 'get_meta' )->with( Issuer::NUMBER_META )->andReturn( '' );
		$order->allows( 'get_meta' )->with( Issuer::ISSUED_META )->never();
		$order->allows( 'get_view_order_url' )->never();
		WP_Mock::userFunction( 'wp_date' )->never();
		WP_Mock::userFunction( 'home_url' )->never();
		WP_Mock::userFunction( 'add_query_arg' )->never();

		$email         = new QuotationIssuedEmail( '/plugin/linker-commerce.php' );
		$email->object = $order;
		$template_args = new \ReflectionMethod( QuotationIssuedEmail::class, 'template_args' );

		$this->assertSame( array(), $template_args->invoke( $email ) );
		$this->assertConditionsMet();
	}

	/**
	 * The notification carries only the inquiry id when the mailer reloads the
	 * order. A reloaded inquiry that still has no number is the same refusal.
	 */
	public function test_does_not_send_when_a_reloaded_inquiry_has_no_number(): void {
		$this->plain_text();
		WP_Mock::userFunction( 'plugin_dir_path', array( 'return' => '/plugin/' ) );
		$this->expect_action_on_any( 'woocommerce_order_status_inquiry-received_to_quotation-issued_notification', QuotationIssuedEmail::class, 'trigger', 10, 2 );
		$order = Mockery::mock( WC_Order::class );
		$order->allows( 'get_meta' )->with( Issuer::NUMBER_META )->andReturn( '' );
		$order->allows( 'get_meta' )->with( QuotationIssuedEmail::ACCEPTED )->andReturn( '' );
		$order->allows( 'get_meta' )->with( QuotationIssuedEmail::PENDING )->andReturn( '' );
		$order->allows( 'get_meta' )->with( \Linker\Commerce\Inquiry\Assessment\Reviews::ERASED )->andReturn( '' );
		$order->allows( 'read_meta_data' );
		$order->allows( 'has_status' )->andReturnTrue();
		$order->allows( 'get_billing_email' )->never();
		WP_Mock::userFunction(
			'wc_get_order',
			array(
				'args'   => array( 20 ),
				'return' => $order,
			)
		);
		WP_Mock::userFunction( 'switch_to_locale' )->never();

		$email = new QuotationIssuedEmail(
			'/plugin/linker-commerce.php',
			static fn ( callable $work ) => $work(),
			static function ( int $id ) use ( $order ): WC_Order {
				unset( $id );
				return $order;
			}
		);
		$email->trigger( 20, false );

		$this->assertSame( '', $email->recipient );
		$this->assertConditionsMet();
	}
}

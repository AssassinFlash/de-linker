<?php
/**
 * Customer emails keep their language in the body, the subject and the links.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Integration;

use Linker\Commerce\Inquiry\Emails\InquiryReceivedEmail;
use Linker\Commerce\Tests\Fixtures\NormalMailAuthorizationFixture;
use Linker\Commerce\Mail\JobStore;
use Linker\Commerce\Mail\LocaleSwitch;
use Linker\Commerce\Mail\Outbox;
use Linker\Commerce\Mail\Throttle;
use Linker\Commerce\Registration\Approval;
use Linker\Commerce\Registration\Emails\ApprovedEmail;
use Linker\Commerce\Registration\Emails\RestrictedEmail;
use WC_Order;

/**
 * Ticket #263, M9: a German customer email triggered from the admin or from
 * the mail queue keeps the German body and its German links. The switch used
 * to change WordPress's locale only, while every WooCommerce page link was
 * resolved in Polylang's current language — English on an admin request.
 *
 * The fixture covers the three trigger contexts the ticket names: a front-end
 * inquiry, a staff action in wp-admin and a scheduled queue retry. It also
 * covers the review note of #243: two languages in one process must not leak
 * into each other.
 *
 * The tests write their own German page twins when the instance has none (CI's
 * bare smoke instance), and use the live snapshot's twins when it has them.
 *
 * @coversNothing
 */
final class LanguageLinksInMailTest extends IntegrationTestCase {
	/** Real classification and native consumers.
	 *
	 * @var NormalMailAuthorizationFixture
	 */
	private NormalMailAuthorizationFixture $authorization;

	/**
	 * Captured outgoing mail calls, in send order.
	 *
	 * @var list<array{to: string, recipients: list<string>, subject: string, body: string}>
	 */
	private array $sent = array();

	/**
	 * Mail settings this class puts aside for its duration.
	 *
	 * @var array<string, mixed>
	 */
	private array $settings = array();

	/**
	 * Loads WooCommerce's mailer and puts aside the saved email settings, so
	 * the default subjects and enabled state are the fixture's.
	 */
	protected function setUp(): void {
		parent::setUp();
		require_once dirname( __DIR__, 2 ) . '/fixtures/NormalMailAuthorizationFixture.php';
		$this->authorization = NormalMailAuthorizationFixture::install(
			function ( callable $remove ): void {
				$this->later( $remove );
			}
		);
		WC()->mailer();
		foreach ( array( ApprovedEmail::ID, RestrictedEmail::ID, InquiryReceivedEmail::ID ) as $id ) {
			$name                    = 'woocommerce_' . $id . '_settings';
			$this->settings[ $name ] = get_option( $name );
			delete_option( $name );
		}
		$this->later(
			function (): void {
				foreach ( $this->settings as $name => $value ) {
					if ( false === $value ) {
						delete_option( $name );
					} else {
						update_option( $name, $value );
					}
				}
			}
		);
		$this->collect();
	}

	/**
	 * Staff approve an account in wp-admin: the German customer gets a German
	 * subject, German sentences and German page links.
	 */
	public function test_admin_approval_mail_links_follow_the_customer_language(): void {
		$this->ensure_languages();

		$english = $this->customer();
		update_user_meta( $english->get_id(), 'locale', 'en_US' );
		$german = $this->customer();
		update_user_meta( $german->get_id(), 'locale', 'de_DE_formal' );

		delete_option( \Linker\Commerce\Mail\OptionBudgetLedger::OPTION );
		delete_option( Throttle::OPTION );
		$this->as_user( 1 );
		$email = new ApprovedEmail( WP_PLUGIN_DIR . '/linker-commerce/linker-commerce.php' );
		$this->later(
			static function () use ( $email ): void {
				remove_action( \Linker\Commerce\Registration\Approval::CHANGED_ACTION . '_notification', array( $email, 'trigger' ), 10 );
			}
		);
		$email->trigger( $english->get_id(), Approval::PENDING, Approval::APPROVED, '' );
		$email->trigger( $german->get_id(), Approval::PENDING, Approval::APPROVED, '' );

		$messages = $this->to_address( (string) $english->get_billing_email() );
		$this->assertCount( 1, $messages, 'One English approval mail.' );
		$this->assertStringContainsString( 'Your Linker partner account is approved.', $messages[0]['body'] );
		$this->assertStringContainsString( 'href="' . $this->english_page_url( 'shop' ) . '"', $messages[0]['body'] );
		$this->assertStringContainsString( 'href="' . $this->english_page_url( 'myaccount' ) . '"', $messages[0]['body'] );

		$messages = $this->to_address( (string) $german->get_billing_email() );
		$this->assertCount( 1, $messages, 'One German approval mail.' );
		$this->assertSame( 'Ihr Partner-Konto ist freigegeben', $messages[0]['subject'], 'The subject follows the customer.' );
		$this->assertStringContainsString( 'Ihr Partner-Konto bei Linker ist freigegeben.', $messages[0]['body'] );
		$this->assertStringContainsString( 'href="' . $this->german_page_url( 'shop' ) . '"', $messages[0]['body'], 'The shop link is German.' );
		$this->assertStringContainsString( 'href="' . $this->german_page_url( 'myaccount' ) . '"', $messages[0]['body'], 'The account link is German.' );
		$this->assertStringNotContainsString( 'href="' . $this->english_page_url( 'shop' ) . '"', $messages[0]['body'], 'No English shop link in a German body.' );
		$this->assertStringNotContainsString( 'href="' . $this->english_page_url( 'myaccount' ) . '"', $messages[0]['body'], 'No English account link in a German body.' );
	}


	/** Restricted customers can reach their own company form from the notification. */
	public function test_restricted_mail_links_to_the_company_editor_in_the_customer_language(): void {
		$this->ensure_languages();
		$this->as_user( 1 );
		$email = WC()->mailer()->get_emails()[ RestrictedEmail::class ];
		self::assertInstanceOf( RestrictedEmail::class, $email );
		foreach ( array(
			'de_DE_formal' => 'Unternehmensdaten bearbeiten',
			'en_US'        => 'Edit company details',
		) as $locale => $label ) {
			$customer = $this->customer();
			update_user_meta( $customer->get_id(), 'locale', $locale );
			$email->trigger( $customer->get_id(), Approval::APPROVED, Approval::RESTRICTED, 'Company website' );
			$messages = $this->to_address( (string) $customer->get_billing_email() );
			$this->assertCount( 1, $messages );
			$body = $messages[0]['body'];
			$root = 'en_US' === $locale ? $this->english_page_url( 'myaccount' ) : $this->german_page_url( 'myaccount' );
			$this->assertStringContainsString( 'Company website', $body );
			$language = new LocaleSwitch();
			$language->to( $locale );
			try {
				$editor = wc_get_endpoint_url( 'edit-address', 'billing', $root );
			} finally {
				$language->back();
			}
			$this->assertStringContainsString( 'href="' . esc_url( $editor ) . '"', $body );
			$this->assertStringContainsString( '>' . $label . '</a>', $body );
		}
	}

	/** Staff actions must not substitute the operator's account page for the customer's. */
	public function test_owned_receipt_returns_to_the_inquiry_in_its_recorded_language(): void {
		$this->ensure_languages();
		$order = $this->inquiry_in_locale();
		$order->set_customer_id( $this->customer()->get_id() );
		$order->save();
		$this->as_user( 1 );
		$email = WC()->mailer()->get_emails()[ InquiryReceivedEmail::class ];
		self::assertInstanceOf( InquiryReceivedEmail::class, $email );
		// An admin review can render the German body while Woo still resolves the English page.
		$staff_page = static fn (): int => (int) get_option( 'woocommerce_myaccount_page_id' );
		add_filter( 'woocommerce_get_myaccount_page_id', $staff_page, PHP_INT_MAX );
		try {
			$message = $email->capture( $order );
		} finally {
			remove_filter( 'woocommerce_get_myaccount_page_id', $staff_page, PHP_INT_MAX );
		}
		self::assertNotNull( $message );
		$account = $this->german_page_url( 'myaccount' );
		$detail  = wc_get_endpoint_url( 'view-order', (string) $order->get_id(), $account );
		self::assertStringContainsString( 'href="' . esc_url( $detail ) . '"', $message->body );
		self::assertStringNotContainsString( 'linker_key=', $message->body );
	}

	/**
	 * A guest inquiry from the German request form gets the German receipt,
	 * and its optional registration link opens the German account.
	 */
	public function test_front_end_inquiry_receipt_links_follow_the_recorded_language(): void {
		$this->ensure_languages();
		$order = $this->inquiry_in_locale();

		delete_option( \Linker\Commerce\Mail\OptionBudgetLedger::OPTION );
		delete_option( Throttle::OPTION );
		$this->as_user( 0 );
		$email = new InquiryReceivedEmail( WP_PLUGIN_DIR . '/linker-commerce/linker-commerce.php' );
		$this->later(
			static function () use ( $email ): void {
				remove_action( 'woocommerce_order_status_pending_to_inquiry-received_notification', array( $email, 'trigger' ), 10 );
			}
		);
		$email->trigger( $order->get_id(), $order );
		$this->assertSame( array(), $this->deliveries(), 'Rendering the queued receipt has not delivered it.' );
		$this->deliver_fixed_receipt( $order );

		$messages = $this->deliveries();
		$this->assertCount( 1, $messages, 'One German receipt.' );
		$this->assertSame( array( self::TESTER ), $messages[0]['recipients'] );
		$this->assertSame( 'Ihre Anfrage #' . $order->get_order_number() . ' ist eingegangen', $messages[0]['subject'] );
		$this->assertStringContainsString( 'Wir antworten innerhalb eines Arbeitstags.', $messages[0]['body'] );
		$this->assertSame( 1, preg_match( '~href="([^"]*/de/mein-konto/[^"]*)"~', $messages[0]['body'], $registration ), 'The registration link is German.' );
		parse_str( (string) wp_parse_url( html_entity_decode( $registration[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8' ), PHP_URL_QUERY ), $query );
		$this->assertSame( (string) $order->get_id(), $query['linker_inquiry'] ?? '', 'The receipt key still travels.' );
		$this->assertSame( $order->get_order_key(), $query['linker_key'] ?? '' );
	}

	/**
	 * The queue retry Action Scheduler runs later is still the German message
	 * with its German links: the rendered message is what is stored, and the
	 * retry does not re-render it in the request it runs in.
	 */
	public function test_scheduled_retry_keeps_the_german_message_and_links(): void {
		$this->ensure_languages();
		$marker = self::newest_mail_job();
		$order  = $this->inquiry_in_locale();

		// A full minute quota makes the call a queue row instead of a send.
		delete_option( \Linker\Commerce\Mail\OptionBudgetLedger::OPTION );
		update_option( Throttle::OPTION, array_fill( 0, Throttle::PER_MINUTE, time() ), false );
		$this->as_user( 0 );
		$email = new InquiryReceivedEmail( WP_PLUGIN_DIR . '/linker-commerce/linker-commerce.php' );
		$this->later(
			static function () use ( $email ): void {
				remove_action( 'woocommerce_order_status_pending_to_inquiry-received_notification', array( $email, 'trigger' ), 10 );
			}
		);
		$email->trigger( $order->get_id(), $order );

		$this->assertSame( array(), self::mail_jobs_after( $marker ) );
		$state = $this->authorization->process( $order );
		$jobs  = array( $state['jobs']['receipt']['id'] );
		$this->assertCount( 2, self::mail_jobs_after( $marker ), 'The normal verdict adds the team notification to the existing German receipt.' );
		$stored = ( new JobStore() )->load( $jobs[0] );
		$this->assertNotNull( $stored );
		$this->assertSame( array( $order->get_billing_email() ), $stored['message']->to );

		delete_option( \Linker\Commerce\Mail\OptionBudgetLedger::OPTION );
		delete_option( Throttle::OPTION );
		/**
		 * The queue's own retry hook, fired the way Action Scheduler fires it.
		 *
		 * @since 0.1.0
		 *
		 * @param int $job_id The queued message.
		 */
		do_action( Outbox::HOOK, $jobs[0] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- this plugin's hook constant.

		// Test mode rewrites the delivery's recipients to the tester, so the
		// delivery is recognised by its German body, not its address.
		$delivered = array_values(
			array_filter(
				$this->deliveries(),
				static fn ( array $mail ): bool => str_contains( $mail['body'], 'Wir antworten innerhalb eines Arbeitstags.' )
			)
		);
		$this->assertCount( 1, $delivered, 'The scheduled attempt delivered once.' );
		$this->assertSame( 'Ihre Anfrage #' . $order->get_order_number() . ' ist eingegangen', $delivered[0]['subject'] );
		$this->assertStringContainsString( 'Wir antworten innerhalb eines Arbeitstags.', $delivered[0]['body'] );
		$this->assertStringContainsString( '/de/mein-konto/', $delivered[0]['body'], 'The queued message keeps its German links.' );
		$this->assertStringNotContainsString( 'href="' . $this->english_page_url( 'myaccount' ) . 'register', $delivered[0]['body'] );
	}

	/** A cached team-mail instance must follow the actual native site locale on each render. */
	public function test_cached_team_email_tracks_each_authoritative_site_locale(): void {
		$before = get_option( 'WPLANG' );
		$this->later(
			static function () use ( $before ): void {
				wp_cache_delete( 'WPLANG', 'options' );
				wp_cache_delete( 'alloptions', 'options' );
				false === $before ? delete_option( 'WPLANG' ) : update_option( 'WPLANG', $before );
			}
		);
		$order = new \WC_Order();
		$order->set_billing_email( self::TESTER );
		$order->save();
		$this->later(
			static function () use ( $order ): void {
				$order->delete( true );
			}
		);
		$email = WC()->mailer()->get_emails()[ \Linker\Commerce\Inquiry\Emails\NewInquiryEmail::class ];
		self::assertInstanceOf( \Linker\Commerce\Inquiry\Emails\NewInquiryEmail::class, $email );
		foreach ( array( 'en_US', 'de_DE_formal', 'en_US' ) as $locale ) {
			wp_cache_delete( 'WPLANG', 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			update_option( 'WPLANG', 'en_US' === $locale ? '' : $locale );
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Confirm the actual fixture-owned locale, not a stale option-cache readback.
			$actual = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name=%s', $wpdb->options, 'WPLANG' ) );
			self::assertSame( 'en_US' === $locale ? '' : $locale, $actual ?? '', 'Native absence is WordPress default English.' );
			$message = $email->capture( $order );
			self::assertInstanceOf( \Linker\Commerce\Mail\Message::class, $message );
			self::assertStringStartsWith( 'en_US' === $locale ? 'New inquiry #' : 'Neue Anfrage #', $message->subject );
		}
	}

	/**
	 * The review note of #243: an English and then a German customer mail in
	 * one process. The second must not inherit the first language, and the
	 * reverse order must not leave German behind.
	 */
	public function test_two_languages_in_one_process_do_not_leak(): void {
		$this->ensure_languages();
		$english = $this->customer();
		update_user_meta( $english->get_id(), 'locale', 'en_US' );
		$german = $this->customer();
		update_user_meta( $german->get_id(), 'locale', 'de_DE_formal' );

		delete_option( \Linker\Commerce\Mail\OptionBudgetLedger::OPTION );
		delete_option( Throttle::OPTION );
		$this->as_user( 1 );
		$email = new ApprovedEmail( WP_PLUGIN_DIR . '/linker-commerce/linker-commerce.php' );
		$this->later(
			static function () use ( $email ): void {
				remove_action( \Linker\Commerce\Registration\Approval::CHANGED_ACTION . '_notification', array( $email, 'trigger' ), 10 );
			}
		);

		$email->trigger( $english->get_id(), Approval::PENDING, Approval::APPROVED, '' );
		$email->trigger( $german->get_id(), Approval::PENDING, Approval::APPROVED, '' );
		$email->trigger( $english->get_id(), Approval::PENDING, Approval::APPROVED, '' );

		$english_mail = $this->to_address( (string) $english->get_billing_email() );
		$this->assertCount( 2, $english_mail, 'Two English mails.' );
		foreach ( $english_mail as $message ) {
			$this->assertSame( 'Your partner account is approved', $message['subject'] );
			$this->assertStringContainsString( 'Your Linker partner account is approved.', $message['body'] );
			$this->assertStringContainsString( 'href="' . $this->english_page_url( 'shop' ) . '"', $message['body'] );
		}

		$german_mail = $this->to_address( (string) $german->get_billing_email() );
		$this->assertCount( 1, $german_mail, 'One German mail.' );
		$this->assertSame( 'Ihr Partner-Konto ist freigegeben', $german_mail[0]['subject'] );
		$this->assertStringContainsString( 'Ihr Partner-Konto bei Linker ist freigegeben.', $german_mail[0]['body'] );
		$this->assertStringContainsString( 'href="' . $this->german_page_url( 'shop' ) . '"', $german_mail[0]['body'] );
	}

	/** Native workers can classify English and German sources in one PHP process. */
	public function test_bound_inquiry_batch_keeps_each_recorded_language(): void {
		$this->ensure_languages();
		foreach ( array( 'en_US', 'de_DE_formal', 'en_US' ) as $locale ) {
			$order = $this->inquiry_in_locale( $locale );
			( new InquiryReceivedEmail( WP_PLUGIN_DIR . '/linker-commerce/linker-commerce.php' ) )->trigger( $order->get_id(), $order );
			$state   = $this->authorization->process( $order );
			$receipt = ( new JobStore() )->load( $state['jobs']['receipt']['id'] );
			$this->assertNotNull( $receipt );
			$subject = 'de_DE_formal' === $locale ? 'Ihre Anfrage #' . $order->get_order_number() . ' ist eingegangen' : 'Your inquiry #' . $order->get_order_number() . ' has been received';
			$this->assertSame( $subject, $receipt['message']->subject );
			$this->assertStringContainsString( 'de_DE_formal' === $locale ? 'Wir antworten innerhalb eines Arbeitstags.' : 'We reply within one business day.', $receipt['message']->body );
		}
	}

	/**
	 * Records every wp_mail() call. The queue's own delivery passes the
	 * recipients as a list; the chain's first call passes the recipient as a
	 * string (the same distinction ApprovalTest reads).
	 */
	private function collect(): void {
		$collector = function ( $pre, array $atts ) {
			$to           = $atts['to'] ?? '';
			$this->sent[] = array(
				'to'         => is_string( $to ) ? $to : '',
				'recipients' => is_array( $to ) ? array_values( array_filter( $to, 'is_string' ) ) : array(),
				'subject'    => (string) ( $atts['subject'] ?? '' ),
				'body'       => (string) ( $atts['message'] ?? '' ),
			);
			return $pre;
		};
		add_filter( 'pre_wp_mail', $collector, 5, 2 );
		$this->later(
			static function () use ( $collector ): void {
				remove_filter( 'pre_wp_mail', $collector, 5 );
			}
		);
	}

	/**
	 * The calls the chain handed over for an address (the first leg).
	 *
	 * @phpstan-impure Captured mail changes after native background consumers.
	 * @param string $address Recipient address.
	 * @return list<array{to: string, recipients: list<string>, subject: string, body: string}>
	 */
	private function to_address( string $address ): array {
		return array_values(
			array_filter(
				$this->sent,
				static fn ( array $mail ): bool => $mail['to'] === $address
			)
		);
	}

	/**
	 * The deliveries the queue made (the calls with a recipient list; the
	 * chain's first leg passes one address as a string).
	 *
	 * @return list<array{to: string, recipients: list<string>, subject: string, body: string}>
	 */
	private function deliveries(): array {
		return array_values(
			array_filter(
				$this->sent,
				static fn ( array $mail ): bool => array() !== $mail['recipients']
			)
		);
	}

	/**
	 * A guest inquiry created through the contact handoff in its recorded locale.
	 *
	 * @param string $locale Native inquiry locale.
	 */
	private function inquiry_in_locale( string $locale = 'de_DE_formal' ): WC_Order {
		$details = \Linker\Commerce\Contact\Submission::from_handoff(
			array(
				'email'   => 'linker-language-' . self::tag() . '@example.test',
				'message' => 'Please contact us about storage.',
				'consent' => '1',
				'lang'    => 'de_DE_formal' === $locale ? 'de' : 'en',
			)
		);
		self::assertInstanceOf( \Linker\Commerce\Contact\Submission::class, $details );
		$order = ( new \Linker\Commerce\Inquiry\Sender() )->message( $details );
		self::assertInstanceOf( WC_Order::class, $order );
		$this->later(
			static function () use ( $order ): void {
				$stored = wc_get_order( $order->get_id() );
				if ( $stored instanceof WC_Order ) {
					$stored->delete( true );
				}
			}
		);
		return $order;
	}

	/**
	 * The English page a WooCommerce option names, as the site serves it.
	 *
	 * @param string $page `shop` or `myaccount`.
	 */
	private function english_page_url( string $page ): string {
		$id = (int) get_option( 'woocommerce_' . $page . '_page_id' );
		return (string) get_permalink( $id );
	}

	/**
	 * The German twin of the page a WooCommerce option names.
	 *
	 * @param string $page `shop` or `myaccount`.
	 */
	private function german_page_url( string $page ): string {
		$id   = (int) get_option( 'woocommerce_' . $page . '_page_id' );
		$twin = (int) pll_get_post( $id, 'de' );
		$this->assertGreaterThan( 0, $twin, "The {$page} page has a German twin." );
		$link = get_permalink( $twin );
		$this->assertIsString( $link );
		return $link;
	}



	/**
	 * Makes sure Polylang runs both languages and the pages the mails link to
	 * have German twins. The live snapshot has both; CI's bare instance gets
	 * them created here and removed afterwards.
	 */
	private function ensure_languages(): void {
		if ( ! function_exists( 'pll_languages_list' ) ) {
			$this->markTestSkipped( 'Polylang is not active on this instance.' );
		}
		if ( ! in_array( 'de', pll_languages_list(), true ) ) {
			wp_set_current_user( 1 );
			foreach ( ( new \Linker\I18n\Setup() )->apply() as $line ) {
				$this->assertStringStartsNotWith( 'error:', $line, $line );
			}
		}
		foreach ( array( 'shop', 'myaccount' ) as $page ) {
			$id = (int) get_option( 'woocommerce_' . $page . '_page_id' );
			$this->assertGreaterThan( 0, $id, "The instance has a {$page} page." );
			if ( false === pll_get_post_language( $id ) ) {
				pll_set_post_language( $id, 'en' );
			}
			$this->german_twin( $id, 'shop' === $page ? 'produkte' : 'mein-konto', 'shop' === $page ? 'Produkte' : 'Mein Konto' );
		}
		wp_cache_flush();
	}

	/**
	 * The page's German twin, created and paired when the instance has none.
	 *
	 * @param int    $english_id English page.
	 * @param string $slug       German slug.
	 * @param string $title      German title.
	 */
	private function german_twin( int $english_id, string $slug, string $title ): int {
		$twin = (int) pll_get_post( $english_id, 'de' );
		if ( $twin > 0 ) {
			return $twin;
		}
		$twin = (int) wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => $title,
				'post_name'   => $slug,
			)
		);
		$this->assertGreaterThan( 0, $twin, 'The German twin page was created.' );
		pll_set_post_language( $twin, 'de' );
		pll_save_post_translations(
			array(
				'en' => $english_id,
				'de' => $twin,
			)
		);
		$this->forget_cached_permalinks();
		$this->later(
			static function () use ( $twin, $english_id ): void {
				wp_delete_post( $twin, true );
				pll_save_post_translations( array( 'en' => $english_id ) );
			}
		);
		return $twin;
	}

	/**
	 * Polylang's request-local link cache may hold the page URL from before the
	 * new twin received its language.
	 */
	private function forget_cached_permalinks(): void {
		$polylang = PLL();
		$links    = $polylang->filters_links;
		if ( ! isset( $links->cache ) || ! is_object( $links->cache ) || ! method_exists( $links->cache, 'clean' ) ) {
			return;
		}
		$links->cache->clean();
	}
}

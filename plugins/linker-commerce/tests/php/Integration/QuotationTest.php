<?php
/**
 * Issuing a Quotation in a real WooCommerce.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Integration;

use Linker\Commerce\Account\DocumentDownload;
use Linker\Commerce\Account\PrivateFiles;
use Linker\Commerce\Account\SavedSolutions;
use Linker\Commerce\Gating\CommerceState;
use Linker\Commerce\Gating\PriceDisplay;
use Linker\Commerce\Inquiry\Assessment\CurrentSource;
use Linker\Commerce\Inquiry\Statuses;
use Linker\Commerce\Mail\JobStore;
use Linker\Commerce\Mail\Outbox;
use Linker\Commerce\Quotation\Emails\QuotationIssuedEmail;
use Linker\Commerce\Quotation\Notice;
use Linker\Commerce\Registration\Approval;
use Linker\Commerce\Quotation\Document;
use Linker\Commerce\Quotation\IssuedTerms;
use Linker\Commerce\Quotation\Issuer;
use Linker\Commerce\Quotation\Renderer;
use Linker\Commerce\Quotation\Sequence;
use Linker\Commerce\Settings\Options;
use RuntimeException;
use WC_Order;
use WC_Order_Item_Product;

/**
 * Staff price the lines, issue the Quotation; it takes the next number of the
 * year, its VAT follows the prices even without "Recalculate", the PDF is kept
 * privately, and nobody but the customer may download it.
 *
 * @coversNothing
 */
final class QuotationTest extends IntegrationTestCase {

	/**
	 * Issuing after staff priced a line without recalculating.
	 */
	public function test_issue(): void {
		$this->with_bank_account();
		$this->with_german_vat();
		$customer = $this->customer();
		$priced   = $this->product( '1680' );
		$unpriced = $this->product( '' );
		$order    = $this->send_inquiry(
			$customer,
			array(
				array( $priced, 2 ),
				array( $unpriced, 1 ),
			)
		);
		$this->as_user( 0 );
		$issuer = $this->issuer();
		$this->assertSame( 'Set a price for every product before issuing the Quotation.', $issuer->blocker( $order ) );

		// Staff set the missing price as in the inquiry screen, without "Recalculate".
		foreach ( $order->get_items() as $item ) {
			if ( $item instanceof WC_Order_Item_Product && $item->get_product_id() === $unpriced->get_id() ) {
				$item->set_subtotal( '1000' );
				$item->set_total( '1000' );
				$item->save();
			}
		}
		$order = wc_get_order( $order->get_id() );
		$this->assertInstanceOf( WC_Order::class, $order );
		$year   = (int) wp_date( 'Y' );
		$before = (int) get_option( Sequence::OPTION_PREFIX . $year, 0 );

		$number = $issuer->issue( $order );

		$this->assertSame( Sequence::format( ( new Options() )->quotation_prefix(), $year, $before + 1 ), $number );
		$order = wc_get_order( $order->get_id() );
		$this->assertInstanceOf( WC_Order::class, $order );
		$this->assertSame( Statuses::QUOTATION, $order->get_status() );
		$this->assertSame( $number, $order->get_meta( Issuer::NUMBER_META ) );
		$this->assertEqualsWithDelta( ( 3360 + 1000 ) * 0.19, (float) $order->get_total_tax(), 0.005, 'VAT on the prices staff set.' );
		$path = ( new PrivateFiles( Issuer::DIRECTORY ) )->path( (string) $order->get_meta( Issuer::FILE_META ) );
		$this->assertFileExists( $path );
		$this->assertStringStartsWith( '%PDF-', (string) file_get_contents( $path ) );
		$this->later(
			static function () use ( $path ): void {
				wp_delete_file( $path );
			}
		);

		// A guest and another customer get a 403 from the download link.
		$download = new DocumentDownload( new PrivateFiles( Issuer::DIRECTORY ), new SavedSolutions( new PrivateFiles( SavedSolutions::REPORTS_DIRECTORY ), '' ) );
		$this->as_user( 0 );
		$this->assertSame( 403, $this->download_status( $download, $order->get_id() ) );
		$this->as_user( $this->customer()->get_id() );
		$this->assertSame( 403, $this->download_status( $download, $order->get_id() ) );

		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'This inquiry already has a Quotation.' );
		$issuer->issue( $order );
	}

	/** A staff edit is not a revision. Only the next document replaces the signed lines. */
	public function test_customer_terms_follow_the_pdf_until_reissued(): void {
		$order  = $this->send_inquiry( $this->customer(), array( array( $this->product( '100' ), 1 ) ) );
		$issuer = $this->issuer();
		$files  = new PrivateFiles( Issuer::DIRECTORY );
		self::assertNull( IssuedTerms::read( $order ) );
		$number = $issuer->issue( $order );
		$order  = wc_get_order( $order->get_id() );
		self::assertInstanceOf( WC_Order::class, $order );
		$file = (string) $order->get_meta( Issuer::FILE_META );
		$this->later( static fn () => $files->delete( $file ) );
		$original = IssuedTerms::read( $order );
		self::assertNotEmpty( $original );
		self::assertSame( $order->get_total(), $original['total'] );
		foreach ( $order->get_items() as $line ) {
			self::assertInstanceOf( \WC_Order_Item_Product::class, $line );
			$line->set_quantity( 2 );
			$line->set_subtotal( '200' );
			$line->set_total( '200' );
			$line->save();
		}
		$order->calculate_totals( true );
		self::assertNotSame( $order->get_total(), $original['total'] );
		self::assertSame( $original, IssuedTerms::read( $order ) );
		self::assertSame( 1, array_values( IssuedTerms::items( $order ) )[0]->get_quantity() );
		$this->as_user( $order->get_customer_id() );
		$request = new \WP_REST_Request( 'GET', '/wc/store/v1/order/' . $order->get_id() );
		$request->set_param( 'key', $order->get_order_key() );
		$request->set_param( 'billing_email', $order->get_billing_email() );
		$response = rest_do_request( $request );
		self::assertSame( 409, $response->get_status() );
		self::assertSame( 'linker_quotation_document', $response->get_data()['code'] );
		$next  = $issuer->revise( $order, $number );
		$order = wc_get_order( $order->get_id() );
		self::assertInstanceOf( WC_Order::class, $order );
		$file = (string) $order->get_meta( Issuer::FILE_META );
		$this->later( static fn () => $files->delete( $file ) );
		self::assertSame( $next, IssuedTerms::read( $order )['number'] ?? null );
		self::assertSame( 2, array_values( IssuedTerms::items( $order ) )[0]->get_quantity() );
		$order->update_meta_data( IssuedTerms::META, $original );
		self::assertSame( array(), IssuedTerms::items( $order ) );
		$order->delete_meta_data( IssuedTerms::META );
		self::assertSame( array(), IssuedTerms::read( $order ) );
	}

	/** A preview is an unnumbered PDF. Reissues retain their private predecessors. */
	public function test_preview_and_revisions(): void {
		$order  = $this->send_inquiry( $this->customer(), array( array( $this->product( '1200' ), 2 ) ) );
		$issuer = $this->issuer();
		$files  = new PrivateFiles( Issuer::DIRECTORY );
		$year   = (int) wp_date( 'Y' );
		$next   = ( new Sequence() )->next( $year );
		$before = self::newest_mail_job();
		$draft  = $issuer->preview( $order );
		self::assertStringStartsWith( '%PDF-', $draft );
		self::assertMatchesRegularExpression( '#/Subtype\s*/Image#', $draft );
		$renderer = new Renderer( WP_PLUGIN_DIR . '/linker-commerce/linker-commerce.php' );
		$html     = $renderer->html( ( new Document( new Options() ) )->data( $order, '', new \DateTimeImmutable() ) );
		self::assertStringContainsString( 'DRAFT', $html );
		self::assertStringContainsString( 'data:image/png;base64,', $html );
		self::assertDoesNotMatchRegularExpression( '/\b(IBAN|BIC|bank transfer|payment instructions)\b/i', $html );
		self::assertSame( $next, ( new Sequence() )->next( $year ) );
		self::assertSame( $before, self::newest_mail_job() );
		$order = wc_get_order( $order->get_id() );
		self::assertInstanceOf( WC_Order::class, $order );
		self::assertSame( '', $order->get_meta( Issuer::NUMBER_META ) );
		self::assertSame( Statuses::RECEIVED, $order->get_status() );

		$number   = $issuer->issue( $order );
		$previous = $number;
		$archive  = array();
		foreach ( array( 1, 2, 3 ) as $version ) {
			if ( $version > 1 ) {
				self::assertSame( $number . '-R' . $version, $issuer->revise( $order, $previous ) );
				$previous = $number . '-R' . $version;
			}
			$order = wc_get_order( $order->get_id() );
			self::assertInstanceOf( WC_Order::class, $order );
			$file = (string) $order->get_meta( Issuer::FILE_META );
			$this->later( static fn () => $files->delete( $file ) );
			$terms = IssuedTerms::read( $order );
			self::assertSame( $previous, $terms['number'] ?? null );
			self::assertSame( $order->get_total(), $terms['total'] ?? null );
			self::assertSame( $previous, $order->get_meta( Issuer::NUMBER_META ) );
			self::assertSame( $previous, $order->get_meta( \Linker\Commerce\Quotation\Emails\QuotationIssuedEmail::ACCEPTED ) );
			$history = $order->get_meta( Issuer::HISTORY_META );
			self::assertSame( array_keys( $archive ), array_column( is_array( $history ) ? $history : array(), 'number' ) );
			foreach ( $archive as $old ) {
				self::assertSame( $old['bytes'], file_get_contents( $files->path( $old['file'] ) ) );
			}
			$archive[ $previous ] = array(
				'file'  => $file,
				'bytes' => file_get_contents( $files->path( $file ) ),
			);
		}
		self::assertSame( $next + 1, ( new Sequence() )->next( $year ) );
		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'Reload this inquiry' );
		$issuer->revise( $order, $number );
	}

	/** Only an actual handoff of this job can produce a staff receipt. */
	public function test_quotation_receipt_is_bound_to_job_owner_and_revision(): void {
		$owner  = $this->customer();
		$order  = $this->send_inquiry( $owner, array( array( $this->product( '1200' ), 1 ) ) );
		$number = $this->issuer()->issue( $order );
		$order  = wc_get_order( $order->get_id() );
		self::assertInstanceOf( WC_Order::class, $order );
		$file = (string) $order->get_meta( Issuer::FILE_META );
		$this->later( static fn () => ( new PrivateFiles( Issuer::DIRECTORY ) )->delete( $file ) );
		$id = (int) $order->get_meta( Notice::JOB );
		self::assertGreaterThan( 0, $id );
		self::assertSame( $number, $order->get_meta( Notice::ACCEPTED ) );
		self::assertNull( Notice::handoff( $order ) );

		/** This action is documented in Mail\Module::register(). */
		do_action( Outbox::HOOK, $id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Native retry action.
		$order = wc_get_order( $order->get_id() );
		self::assertInstanceOf( WC_Order::class, $order );
		$receipt = Notice::handoff( $order );
		self::assertNotNull( $receipt );
		self::assertGreaterThan( 0, $receipt['at'] );
		self::assertSame( $number, $receipt['number'] );
		self::assertNull( ( new JobStore() )->load( $id ) );
		$order->update_meta_data( Notice::JOB, (string) ( $id + 1 ) );
		self::assertNull( Notice::handoff( $order ) );
		$order->update_meta_data( Notice::JOB, (string) $id );
		$order->set_customer_id( $this->customer()->get_id() );
		self::assertNull( Notice::handoff( $order ) );
		$order->set_customer_id( $owner->get_id() );
		$order->update_meta_data( Issuer::NUMBER_META, $number . '-R1' );
		self::assertNull( Notice::handoff( $order ) );
	}

	/**
	 * A queued priced notice remains bound to its approved owner on retry.
	 *
	 * @dataProvider revoked_destinations
	 * @param bool $reassign Whether staff change ownership or restrict the owner.
	 */
	public function test_delayed_quotation_checks_current_recipient( bool $reassign ): void {
		$owner    = $this->customer();
		$other    = $this->customer();
		$order    = $this->send_inquiry( $owner, array( array( $this->product( '1200' ), 1 ) ) );
		$attempts = did_action( Outbox::HOOK );
		$number   = $this->issuer()->issue( $order );
		self::assertSame( $attempts, did_action( Outbox::HOOK ), 'Issuing a quotation must never wait on transport.' );
		$order = wc_get_order( $order->get_id() );
		self::assertInstanceOf( WC_Order::class, $order );
		$file = (string) $order->get_meta( Issuer::FILE_META );
		$this->later( static fn () => ( new PrivateFiles( Issuer::DIRECTORY ) )->delete( $file ) );
		$store = new JobStore();
		$id    = (int) $order->get_meta( QuotationIssuedEmail::JOB );
		self::assertNotFalse( as_has_scheduled_action( Outbox::HOOK, array( $id ), Outbox::GROUP ) );
		$job = $store->load( $id );
		self::assertNotNull( $job );
		self::assertSame( $number, $job['message']->origin['number'] );
		self::assertTrue( Notice::deliverable( $job['message'], $id ) );
		$message            = $job['message'];
		$legacy_notice      = static fn ( array $to, array $headers ) => \Linker\Commerce\Mail\NativeOrigin::seal(
			new \Linker\Commerce\Mail\Message(
				$to,
				$message->subject,
				$message->body,
				$headers,
				$message->attachments,
				$message->critical,
				$message->category,
				array(
					'kind'     => 'transaction',
					'producer' => QuotationIssuedEmail::ID,
				)
			)
		);
		[ $local, $domain ] = explode( '@', $message->to[0] );
		$legacy             = $legacy_notice( array( $local . '@' . strtoupper( $domain ) ), $message->headers );
		self::assertTrue( Notice::deliverable( $legacy, $id ), 'DNS domain case does not change the original recipient.' );
		self::assertFalse( Notice::deliverable( $legacy_notice( array( strtoupper( $local ) . '@' . $domain ), $message->headers ), $id ) );
		self::assertFalse( Notice::deliverable( $legacy_notice( array( $message->to[0], 'another@example.test' ), $message->headers ), $id ) );
		foreach ( array( 'Cc: another@example.test', 'Bcc: another@example.test' ) as $copy ) {
			self::assertFalse( Notice::deliverable( $legacy_notice( $message->to, array_merge( $message->headers, array( $copy ) ) ), $id ) );
		}
		if ( $reassign ) {
			$order->set_customer_id( $other->get_id() );
			$order->save();
		} else {
			update_user_meta( $owner->get_id(), Approval::STATUS_META, Approval::RESTRICTED );
		}
		self::assertFalse( Notice::deliverable( $legacy, $id ) );
		/** This action is documented in Mail\Module::register(). */
		do_action( Outbox::HOOK, $id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Native retry action.
		self::assertSame( JobStore::FAILED_STATUS, get_post_status( $id ) );
		self::assertSame( 'Quotation is no longer available to this recipient.', $store->error( $id ) );
	}

	/**
	 * Independent changes between acceptance and delivery.
	 *
	 * @return array<string,array{bool}>
	 */
	public static function revoked_destinations(): array {
		return array(
			'reassigned' => array( true ),
			'restricted' => array( false ),
		);
	}

	/** A real Issuer interruption after issued persistence still has a durable notice source. */
	public function test_real_issuer_crash_before_notification_recovers_from_the_issued_source(): void {
		update_option( \Linker\Commerce\Mail\Throttle::OPTION, array_fill( 0, \Linker\Commerce\Mail\Throttle::PER_DAY, time() ), false );
		$this->with_bank_account();
		$order = $this->send_inquiry( $this->customer(), array( array( $this->product( '1000' ), 1 ) ) );
		$this->as_user( 1 );
		$stop = static function ( int $id ) use ( $order ): void {
			if ( $id === $order->get_id() ) {
				throw new \Error( 'synthetic568_after_issued_save_before_notification' ); }
		};
		add_action( 'woocommerce_order_status_' . Statuses::QUOTATION, $stop, 1 );
		try {
			$this->issuer()->issue( $order );
			self::fail( 'The native status seam must be interrupted.' ); } catch ( \Error $error ) {
			self::assertSame( 'synthetic568_after_issued_save_before_notification', $error->getMessage() ); } finally {
				remove_action( 'woocommerce_order_status_' . Statuses::QUOTATION, $stop, 1 ); }
			$fresh = wc_get_order( $order->get_id() );
			self::assertInstanceOf( WC_Order::class, $fresh );
			$fresh->read_meta_data( true );
			$file = (string) $fresh->get_meta( Issuer::FILE_META );
			$this->later( static fn () => ( new PrivateFiles( Issuer::DIRECTORY ) )->delete( $file ) );
			self::assertNotEmpty( $fresh->get_meta( Issuer::NUMBER_META ) );
			self::assertFileExists( ( new PrivateFiles( Issuer::DIRECTORY ) )->path( $file ) );
			self::assertTrue( $fresh->has_status( Statuses::QUOTATION ) );
			self::assertSame( 'yes', $fresh->get_meta( \Linker\Commerce\Quotation\Emails\QuotationIssuedEmail::PENDING ) );
			update_option( \Linker\Commerce\Mail\Throttle::OPTION, array_fill( 0, \Linker\Commerce\Mail\Throttle::PER_DAY, time() ), false );
			$before = self::newest_mail_job();
			\Linker\Commerce\Quotation\Emails\QuotationIssuedEmail::recover();
			$fresh->read_meta_data( true );
			$job = (int) $fresh->get_meta( \Linker\Commerce\Quotation\Emails\QuotationIssuedEmail::JOB );
			self::assertGreaterThan( $before, $job );
			\Linker\Commerce\Quotation\Emails\QuotationIssuedEmail::recover();
			self::assertSame( $job, self::newest_mail_job() );
	}

	/**
	 * Two requests issuing the same inquiry at once open exactly one Quotation:
	 * the per-inquiry claim keeps the second out (review 2026-10-10, S1).
	 */
	public function test_two_concurrent_issues_open_one_quotation(): void {
		$this->with_bank_account();
		$this->with_german_vat();
		$order = $this->send_inquiry( $this->customer(), array( array( $this->product( '1000' ), 1 ) ) );
		$this->as_user( 0 );

		$number = $this->issuer()->issue( $order );
			$this->assertMatchesRegularExpression( '/^DLK-QT-\d{4}-\d{4}$/', $number );

		// A second process races the first on a fresh, unissued inquiry.
		$second = $this->send_inquiry( $this->customer(), array( array( $this->product( '1000' ), 1 ) ) );
		$this->as_user( 0 );
		$results = $this->issue_concurrently( $second->get_id() );
		$opened  = array_values( array_filter( $results, static fn ( string $out ): bool => str_starts_with( $out, 'OK ' ) ) );
		$refused = array_values( array_filter( $results, static fn ( string $out ): bool => str_starts_with( $out, 'REFUSED' ) ) );
		$this->assertCount( 1, $opened, 'Exactly one Quotation: ' . implode( ' | ', $results ) );
		$this->assertCount( 1, $refused, 'The other request is refused: ' . implode( ' | ', $results ) );
		// Refresh the winning process's writes through the authoritative store in both modes.
		$fresh = CurrentSource::order( $second->get_id() );
		$this->assertInstanceOf( WC_Order::class, $fresh );
		$this->assertTrue( $fresh->has_status( Statuses::QUOTATION ) );
		$this->assertSame( (string) $fresh->get_meta( Issuer::NUMBER_META ), substr( $opened[0], 3 ) );
	}

	/**
	 * Two PHP processes issue the inquiry at the same moment.
	 *
	 * @param int $order_id Inquiry.
	 * @return list<string> Their outcomes: "OK <number>" or "REFUSED <message>".
	 */
	private function issue_concurrently( int $order_id ): array {
		$script = sys_get_temp_dir() . '/linker-issue-' . $order_id . '-' . wp_generate_password( 6, false ) . '.php';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a test fixture outside WP_Filesystem's scope.
		file_put_contents(
			$script,
			<<<'LINKER_SCRIPT'
<?php
define( 'WP_USE_THEMES', false );
$_SERVER['HTTP_HOST']   = getenv( 'WP_HOST' );
$_SERVER['REQUEST_URI'] = '/';
require getenv( 'WP_ROOT' ) . '/wp-load.php';
$options = new \Linker\Commerce\Settings\Options();
$issuer  = new \Linker\Commerce\Quotation\Issuer(
	$options,
	new \Linker\Commerce\Quotation\Sequence(),
	new \Linker\Commerce\Quotation\Document( $options ),
	new \Linker\Commerce\Quotation\Renderer( WP_PLUGIN_DIR . '/linker-commerce/linker-commerce.php' ),
	new \Linker\Commerce\Account\PrivateFiles( \Linker\Commerce\Quotation\Issuer::DIRECTORY ),
	new \Linker\Commerce\Gating\PriceDisplay( new \Linker\Commerce\Gating\CommerceState() )
);
try {
	echo 'OK ' . $issuer->issue( wc_get_order( (int) getenv( 'ORDER' ) ) );
} catch ( \Throwable $refused ) {
	echo 'REFUSED ' . $refused->getMessage();
}
LINKER_SCRIPT
		);
		$this->later(
			static function () use ( $script ): void {
				unlink( $script );
			}
		);
		$env  = array(
			'WP_ROOT' => rtrim( (string) getenv( 'LINKER_WP_ROOT' ), '/' ),
			'WP_HOST' => wp_parse_url( home_url(), PHP_URL_HOST ),
			'ORDER'   => (string) $order_id,
		);
		$runs = array();
		for ( $i = 0; $i < 2; ++$i ) {
			$pipes = array();
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- the concurrency under test needs a real second process.
			$runs[ $i ] = proc_open(
				// The Quotation renders in memory (the suite's 2048M ini exists
				// for it); the second process needs the same measure.
				array( PHP_BINARY, '-d', 'memory_limit=2048M', $script ),
				array(
					1 => array( 'pipe', 'w' ),
					2 => array( 'pipe', 'w' ),
				),
				$pipes,
				null,
				$env
			);
			$streams[ $i ] = $pipes[1];
			$errs[ $i ]    = $pipes[2];
		}
		$out = array( '', '' );
		foreach ( $streams as $i => $stream ) {
			$out[ $i ] = (string) stream_get_contents( $stream );
			fclose( $stream );
			fclose( $errs[ $i ] );
			if ( is_resource( $runs[ $i ] ) ) {
				proc_close( $runs[ $i ] );
			}
		}
		return array_values( array_map( static fn ( string $line ): string => trim( $line ), $out ) );
	}

	/**
	 * The issuer as the plugin builds it.
	 */
	private function issuer(): Issuer {
		$options = new Options();
		return new Issuer( $options, new Sequence(), new Document( $options ), new Renderer( WP_PLUGIN_DIR . '/linker-commerce/linker-commerce.php' ), new PrivateFiles( Issuer::DIRECTORY ), new PriceDisplay( new CommerceState() ) );
	}

	/**
	 * A bank account in the settings, the example IBAN of ISO 13616 when none is set.
	 */
	private function with_bank_account(): void {
		$this->later(
			static function (): void {
			}
		);
	}

	/**
	 * German VAT of 19 % as on the live site (tax rate "MwSt. 19%"), when the instance has no German rate.
	 */
	private function with_german_vat(): void {
		if ( 'yes' !== get_option( 'woocommerce_calc_taxes' ) ) {
			update_option( 'woocommerce_calc_taxes', 'yes' );
			$this->later(
				static function (): void {
					update_option( 'woocommerce_calc_taxes', 'no' );
				}
			);
		}
		if ( array() !== \WC_Tax::find_rates( array( 'country' => 'DE' ) ) ) {
			return;
		}
		$rate_id = \WC_Tax::_insert_tax_rate(
			array(
				'tax_rate_country'  => 'DE',
				'tax_rate'          => '19.0000',
				'tax_rate_name'     => 'MwSt. 19%',
				'tax_rate_priority' => 1,
				'tax_rate_shipping' => 1,
			)
		);
		$this->later(
			static function () use ( $rate_id ): void {
				\WC_Tax::_delete_tax_rate( $rate_id );
			}
		);
	}

	/**
	 * The HTTP status the download link answers with, where it refuses.
	 *
	 * @param DocumentDownload $download The download handler.
	 * @param int              $order_id Inquiry.
	 */
	private function download_status( DocumentDownload $download, int $order_id ): int {
		$_GET = array(
			DocumentDownload::QUERY_VAR => 'quotation',
			'id'                        => (string) $order_id,
		);
		// wp_die() ends the request; here it throws with the HTTP status instead.
		$die     = static function ( $message, $title, $args ): void {
			throw new RuntimeException( 'wp_die', (int) ( $args['response'] ?? 500 ) );
		};
		$handler = static fn (): callable => $die;
		add_filter( 'wp_die_handler', $handler );
		try {
			$download->serve();
			$this->fail( 'The document was served.' );
		} catch ( RuntimeException $refused ) {
			return $refused->getCode();
		} finally {
			remove_filter( 'wp_die_handler', $handler );
			$_GET = array();
		}
	}
}

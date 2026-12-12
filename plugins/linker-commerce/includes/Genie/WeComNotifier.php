<?php
/**
 * Independent, post-response notices for approved Genie requests.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Genie;

use Linker\Commerce\Inquiry\Assessment\CurrentSource;
use Linker\Commerce\Inquiry\Assessment\Lock;
use Linker\Commerce\Inquiry\Assessment\SendAuthorization;
use Linker\Commerce\Inquiry\OrderLocale;
use Linker\Commerce\Inquiry\Sender;
use Linker\Commerce\Mail\Outbox;
use Linker\Commerce\Mail\TestMode;
use WC_Order;

/** External delivery is always independent of the durable native email workflow. */
final class WeComNotifier {
	public const RETRY     = 'linker_commerce_genie_wecom_retry';
	public const SENT      = '_linker_wecom_notified_at';
	private const ATTEMPTS = '_linker_wecom_attempts';

	/** Schedule at most one shutdown callback per order in this process.
	 *
	 * @var array<int,true>
	 */
	private array $pending = array();

	/**
	 * Optional configured transport.
	 *
	 * @param WeComClient $client Private WeCom channel.
	 */
	public function __construct( private readonly WeComClient $client = new WeComClient() ) {}

	/** A completed intake never waits on network I/O from this listener. */
	public function register(): void {
		add_action( 'linker_commerce_inquiry_received', array( $this, 'received' ), 10, 2 );
		add_action( 'linker_commerce_inquiry_team_authorized', array( $this, 'authorized' ) );
		add_action( 'linker_commerce_internal_inquiry_mail_delivered', array( $this, 'delivered' ), 10, 2 );
		add_action( self::RETRY, array( $this, 'retry' ) );
	}

	/**
	 * Defer the fast path until the HTTP response is closed. The asynchronous
	 * classifier can finish later and trigger the same authorization check.
	 *
	 * @param int    $id Native order ID.
	 * @param string $source Woo intake type.
	 */
	public function received( int $id, string $source ): void {
		if ( in_array( $source, array( 'contact', 'inquiry' ), true ) ) {
			$this->authorized( $id );
		}
	}

	/**
	 * The stored team grant and all live holds are checked inside the mutex.
	 *
	 * @param int $id Native order ID.
	 */
	public function authorized( int $id ): void {
		if ( $id < 1 || isset( $this->pending[ $id ] ) || ! $this->enabled() ) {
			return;
		}
		$this->pending[ $id ] = true;
		register_shutdown_function(
			function () use ( $id ): void {
				if ( function_exists( 'litespeed_finish_request' ) ) {
					litespeed_finish_request();
				} elseif ( function_exists( 'fastcgi_finish_request' ) ) {
					fastcgi_finish_request();
				} elseif ( 'cli' !== PHP_SAPI ) {
					$this->schedule( $id );
					return;
				}
				$this->attempt( $id, false );
			}
		);
	}

	/**
	 * A successful team email can recover a lost shutdown callback. It cannot
	 * spend the dedicated second attempt or send a duplicate.
	 *
	 * @param int  $id Native order ID.
	 * @param bool $test Whether the email went to a test mailbox.
	 */
	public function delivered( int $id, bool $test ): void {
		if ( ! $test ) {
			$this->authorized( $id );
		}
	}

	/**
	 * One Action Scheduler recovery, with no customer data in its arguments.
	 *
	 * @param int $id Native order ID.
	 */
	public function retry( int $id ): void {
		$this->attempt( $id, true );
	}

	/** No configured transport or a test mailbox means no notice. */
	private function enabled(): bool {
		return $this->client->configured() && ! ( new TestMode() )->enabled();
	}

	/**
	 * Claim the exact attempt before sending. A second worker must observe the
	 * durable attempt count even if the first request lost its response.
	 *
	 * @param int  $id Native order ID.
	 * @param bool $retry Scheduled recovery.
	 */
	private function attempt( int $id, bool $retry ): void {
		if ( $id < 1 || ! $this->enabled() ) {
			return;
		}
		try {
			Lock::run(
				'genie-wecom-' . $id,
				function () use ( $id, $retry ): void {
					$order = CurrentSource::order( $id );
					if ( ! $order instanceof WC_Order || $order->get_meta( self::SENT ) || ! $order->get_meta( '_linker_genie_thread_id' ) ) {
						return;
					}
					$count = (int) $order->get_meta( self::ATTEMPTS );
					if ( $count >= ( $retry ? 2 : 1 ) || ! SendAuthorization::team_notice_allowed( $order ) ) {
						return;
					}
					$card = self::card( $order );
					if ( null === $card ) {
						return;
					}
					$order->update_meta_data( self::ATTEMPTS, (string) ( $count + 1 ) );
					$order->save_meta_data();
					$order->read_meta_data( true );
					if ( (int) $order->get_meta( self::ATTEMPTS ) !== $count + 1 ) {
						throw new \RuntimeException( 'notification_claim_lost' );
					}
					if ( ! $retry ) {
						// A crashed worker leaves the same bounded recovery as a rejected call.
						$this->schedule( $id );
					}
					if ( ! $this->reserve() || ! $this->client->send( $card['title'], $card['description'], $card['url'] ) ) {
						self::warning( $retry ? 'retry_failed' : 'delivery_failed' );
						return;
					}
					$order->update_meta_data( self::SENT, (string) time() );
					$order->save_meta_data();
				}
			);
		} catch ( \Throwable $error ) {
			self::warning( 'notification_unavailable' );
		}
	}

	/**
	 * No PII in scheduler arguments. The same unique job covers an interrupted
	 * worker, transport failure or host without a response completion primitive.
	 *
	 * @param int $id Native order ID.
	 */
	private function schedule( int $id ): void {
		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time() + MINUTE_IN_SECONDS, self::RETRY, array( $id ), Outbox::GROUP, true );
		}
	}

	/** Bound total requests across all workers by a rolling minute and hour. */
	private function reserve(): bool {
		$allowed = false;
		Lock::run(
			'genie-wecom-rate',
			static function () use ( &$allowed ): void {
				$now   = time();
				$key   = 'linker_genie_wecom_rate';
				$times = array_values( array_filter( (array) get_transient( $key ), static fn( $at ): bool => is_int( $at ) && $at > $now - HOUR_IN_SECONDS ) );
				if ( count( $times ) >= 1000 || count( array_filter( $times, static fn( int $at ): bool => $at > $now - MINUTE_IN_SECONDS ) ) >= 30 ) {
					return;
				}
				$times[] = $now;
				$allowed = set_transient( $key, $times, HOUR_IN_SECONDS );
			},
			1
		);
		return $allowed;
	}

	/**
	 * Use only the assessed source and server-generated admin URL. Do not copy
	 * free-form transcript HTML or submitter-supplied links into a notification.
	 *
	 * @param WC_Order $order Authorized fresh order.
	 * @return array{title:string,description:string,url:string}|null
	 */
	public static function card( WC_Order $order ): ?array {
		$id = (int) $order->get_meta( '_linker_genie_thread_id' );
		if ( $id < 1 || 'linker_conversation' !== get_post_type( $id ) || 'private' !== get_post_status( $id ) ) {
			return null;
		}
		$handoff = $order->get_meta( Module::HANDOFF_META );
		$summary = $order->get_meta( Sender::SUMMARY_META );
		$review  = $order->get_meta( \Linker\Commerce\Inquiry\Assessment\Queue::META );
		$context = $review['snapshot']['context'] ?? array();
		if ( (int) ( $handoff['conversation']['id'] ?? $context['conversation_id'] ?? 0 ) !== $id ) {
			return null;
		}
		$page  = (string) ( $handoff['page']['url'] ?? $context['page']['url'] ?? '' );
		$path  = '' === $page ? '/' : (string) wp_parse_url( $page, PHP_URL_PATH );
		$lines = array();
		foreach ( $handoff['draft'] ?? array() as $line ) {
			$lines[] = (int) ( $line['quantity'] ?? 0 ) . ' × ' . (string) ( $line['sku'] ?? '' );
		}
		$brief = isset( $handoff['selections'] )
			? Module::project_brief( $handoff, true )
			: trim( implode( ', ', $lines ) . ' ' . (string) ( $summary['summary'] ?? $order->get_customer_note() ) );
		$clean = static fn( string $text, int $bytes ): string => mb_strcut( (string) preg_replace( '~https?://\S+|[<>\r\n]~i', ' ', wp_strip_all_tags( $text ) ), 0, $bytes, 'UTF-8' );
		$email = $clean( (string) $order->get_billing_email(), 150 );
		$lang  = str_starts_with( OrderLocale::of( $order ), 'de' ) ? 'DE' : 'EN';
		return array(
			'title'       => 'Linker Inquiry #' . $order->get_order_number() . ' [' . $lang . '] [Genie AI]',
			'description' => $email . "\n" . $clean( $path, 120 ) . "\n" . $clean( $brief, 225 ),
			'url'         => add_query_arg( 'conversation', $id, admin_url( 'admin.php?page=linker-genie-quality' ) ),
		);
	}

	/**
	 * Only fixed internal event names enter the log.
	 *
	 * @param string $reason Non-sensitive outcome.
	 */
	private static function warning( string $reason ): void {
		wc_get_logger()->warning( $reason, array( 'source' => 'linker-wecom' ) );
	}
}

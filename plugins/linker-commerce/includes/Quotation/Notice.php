<?php
/**
 * Queue and authorize quotation notices from the current order.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Quotation;

use Automattic\WooCommerce\Utilities\OrderUtil;
use Linker\Commerce\Account\PrivateFiles;
use Linker\Commerce\Inquiry\Assessment\CurrentSource;
use Linker\Commerce\Inquiry\Assessment\ReviewState;
use Linker\Commerce\Inquiry\Statuses;
use Linker\Commerce\Mail\Message;
use Linker\Commerce\Quotation\Emails\QuotationIssuedEmail;
use WC_Order;

/** Outbox decisions run independently of WooCommerce's email templates. */
final class Notice {
	/** Producer ID and native acceptance recorded on the inquiry. */
	public const ID       = IssuedQuotation::NOTICE_ID;
	public const ACCEPTED = IssuedQuotation::ACCEPTED;
	public const JOB      = IssuedQuotation::JOB;

	/** One private receipt. Queue acceptance can also mean the native email was skipped. */
	private const HANDOFF = '_linker_quotation_notice_handoff';

	/**
	 * Save only after transport success. Never infer a handoff for legacy jobs.
	 *
	 * @param Message $message Original queued message.
	 * @param int     $job_id  Completed native job.
	 * @param bool    $test    Delivery was redirected to a tester.
	 */
	public static function record_handoff( Message $message, int $job_id, bool $test ): void {
		$origin = $message->origin;
		$id     = $origin['record'] ?? null;
		if ( self::ID !== ( $origin['producer'] ?? '' ) || ! is_int( $id ) || $job_id < 1 ) {
			return;
		}
		$order = CurrentSource::order( $id );
		if ( ! $order || ! self::matches( $order, $origin, $job_id ) ) {
			return;
		}
		$order->update_meta_data(
			self::HANDOFF,
			array(
				'record' => $id,
				'owner'  => $order->get_customer_id(),
				'number' => (string) $order->get_meta( IssuedQuotation::NUMBER_META ),
				'job'    => $job_id,
				'at'     => time(),
				'test'   => $test || 'production' !== wp_get_environment_type(),
			)
		);
		$order->save_meta_data();
	}

	/**
	 * Get the current handoff without disclosing recipient details.
	 *
	 * @param WC_Order $order Staff's current order.
	 * @return array{number:string,at:int,test:bool}|null Successful submission, never inbox delivery.
	 */
	public static function handoff( WC_Order $order ): ?array {
		$data = $order->get_meta( self::HANDOFF );
		if ( ! is_array( $data ) || ! is_int( $data['job'] ?? null ) || ! is_int( $data['at'] ?? null )
			|| ! is_bool( $data['test'] ?? null ) || ! is_string( $data['number'] ?? null )
			|| ! self::matches( $order, $data, $data['job'] ) ) {
			return null;
		}
		return array(
			'number' => $data['number'],
			'at'     => $data['at'],
			'test'   => $data['test'],
		);
	}

	/**
	 * Verify the same binding before sending, recording and displaying.
	 *
	 * @param WC_Order                  $order  Current order.
	 * @param array<string, mixed>|null $source Frozen origin or receipt. Only historical jobs lack an origin.
	 * @param int                       $job    Native job.
	 */
	private static function matches( WC_Order $order, ?array $source, int $job ): bool {
		$number = (string) $order->get_meta( IssuedQuotation::NUMBER_META );
		if ( $job < 1 || $job !== (int) $order->get_meta( self::JOB ) || $order->get_meta( ReviewState::ERASED )
			|| '' === $number || $number !== $order->get_meta( self::ACCEPTED ) || $order->get_customer_id() < 1 ) {
			return false;
		}
		return null === $source || (
			( $source['number'] ?? null ) === $number
			&& $order->get_id() === ( $source['record'] ?? null )
			&& $order->get_customer_id() === ( $source['owner'] ?? null )
		);
	}

	/**
	 * Queue a revision even though the WooCommerce status stays the same.
	 *
	 * @param int $id Inquiry ID.
	 */
	public static function notify( int $id ): void {
		$email = WC()->mailer()->get_emails()[ QuotationIssuedEmail::class ] ?? null;
		if ( $email instanceof QuotationIssuedEmail ) {
			$email->trigger( $id );
		}
	}

	/**
	 * Check the frozen destination against the current owner before each transport attempt.
	 *
	 * @param Message $message Outbox message, already authenticated by SendAuthorization.
	 * @param int     $job_id Native Outbox job.
	 */
	public static function deliverable( Message $message, int $job_id ): bool {
		$origin = $message->origin;
		$record = $origin['record'] ?? null;
		$order  = is_int( $record ) ? CurrentSource::order( $record ) : self::legacy_source( $job_id );
		if ( ! $order || ! $order->has_status( array( Statuses::QUOTATION, 'completed' ) )
			|| ! self::matches( $order, null === $record ? null : $origin, $job_id ) ) {
			return false;
		}
		$owner = IssuedQuotation::approved_owner( $order->get_customer_id() );
		if ( null === $owner || 1 !== count( $message->to ) ) {
			return false;
		}
		$recipient = $message->to[0];
		$local     = strstr( $owner->user_email, '@', true );
		if ( false === $local || strstr( $recipient, '@', true ) !== $local || 0 !== strcasecmp( $owner->user_email, $recipient ) ) {
			return false;
		}
		foreach ( $message->headers as $header ) {
			if ( preg_match( '/^(?:Cc|Bcc):\s*\S/i', $header ) ) {
				return false;
			}
		}
		$files = new PrivateFiles( IssuedQuotation::DIRECTORY );
		return '' !== $files->path( (string) $order->get_meta( IssuedQuotation::FILE_META ) );
	}

	/**
	 * Earlier jobs recorded their accepted job ID and document number on the order.
	 *
	 * @param int $job_id Queued quotation job.
	 */
	private static function legacy_source( int $job_id ): ?WC_Order {
		if ( $job_id < 1 ) {
			return null;
		}
		$meta = array(
			array(
				'key'   => self::JOB,
				'value' => (string) $job_id,
			),
		);
		// phpcs:disable WordPress.DB.SlowDBQuery -- Resolve only an already queued pre-revision notice.
		$ids = OrderUtil::custom_orders_table_usage_is_enabled()
			? wc_get_orders(
				array(
					'type'       => 'shop_order',
					'status'     => array( Statuses::QUOTATION, 'completed' ),
					'return'     => 'ids',
					'limit'      => 2,
					'meta_query' => $meta,
				)
			)
			: get_posts(
				array(
					'post_type'      => 'shop_order',
					'post_status'    => array( 'wc-' . Statuses::QUOTATION, 'wc-completed' ),
					'fields'         => 'ids',
					'posts_per_page' => 2,
					'meta_query'     => $meta,
				)
			);
		// phpcs:enable
		return is_array( $ids ) && 1 === count( $ids ) && is_numeric( $ids[0] ) ? CurrentSource::order( (int) $ids[0] ) : null;
	}
}

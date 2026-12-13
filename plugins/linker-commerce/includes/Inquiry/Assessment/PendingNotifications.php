<?php
/**
 * Read-only staff queue of active inquiries that did not reach a team job.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Inquiry\Assessment;

use Automattic\WooCommerce\Utilities\OrderUtil;
use Linker\Commerce\Inquiry\Statuses;
use Linker\Commerce\Mail\NotificationHold;
use WC_Order;
use WP_Error;
use Linker\Commerce\Protection\DispositionRecord;

/** Uses the existing order and send records. Opening the queue never creates a new permission. */
final class PendingNotifications {
	private const PAGE = 'linker-inquiry-notifications';
	private const SIZE = 40;

	/** Open the same staff-only queue from a monitor or the WooCommerce menu. */
	public static function url(): string {
		return admin_url( 'admin.php?page=' . self::PAGE );
	}

	/** Staff-only workspace with links back to native records. */
	public static function menu(): void {
		add_submenu_page( 'woocommerce', __( 'Inquiries awaiting staff review', 'linker-commerce' ), __( 'Inquiries awaiting staff review', 'linker-commerce' ), 'manage_woocommerce', self::PAGE, array( self::class, 'render' ) );
	}

	/**
	 * Return ascending order IDs after a cursor, without loading unrelated order objects.
	 * Explicit holds have their own queue. Never turn a storage failure into an empty result.
	 *
	 * @param int $after Exclusive order ID cursor.
	 * @param int $limit Page size.
	 * @return list<int>|WP_Error
	 */
	public static function ids( int $after = 0, int $limit = 100 ): array|WP_Error {
		global $wpdb;
		$hpos   = OrderUtil::custom_orders_table_usage_is_enabled();
		$orders = $hpos ? $wpdb->prefix . 'wc_orders' : $wpdb->posts;
		$meta   = $hpos ? $wpdb->prefix . 'wc_orders_meta' : $wpdb->postmeta;
		$key    = $hpos ? 'order_id' : 'post_id';
		$after  = max( 0, $after );
		$limit  = max( 1, min( Queue::RECOVERY_BATCH, $limit ) );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - Queue::RECOVERY_STALE );
		$ids    = array();
		do {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery -- One indexed active-order page with its private authorization. No per-order lookup for healthy records.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT o.id AS order_id, o.%i AS created, a.option_value AS decision,
						EXISTS (SELECT 1 FROM %i d WHERE d.%i=o.id AND d.meta_key=%s) AS disposition
					 FROM %i o LEFT JOIN {$wpdb->options} a ON a.option_name=CONCAT(%s,o.id)
					 WHERE o.id>%d AND o.%i='shop_order' AND o.%i IN (%s,%s)
					 AND (a.option_id IS NOT NULL OR EXISTS (
						SELECT 1 FROM %i m WHERE m.%i=o.id AND (m.meta_key=%s OR (m.meta_key=%s AND m.meta_value='yes'))
					 ))
					 AND NOT EXISTS (
						SELECT 1 FROM %i h WHERE h.%i=o.id AND (
							(h.meta_key IN (%s,%s) AND h.meta_value NOT IN ('','0')) OR (h.meta_key=%s AND h.meta_value='held')
						)
					 )
					 ORDER BY o.id ASC LIMIT %d",
					$hpos ? 'date_created_gmt' : 'post_date_gmt',
					$meta,
					$key,
					DispositionRecord::META,
					$orders,
					AuthorizationStore::PREFIX,
					$after,
					$hpos ? 'type' : 'post_type',
					$hpos ? 'status' : 'post_status',
					'wc-' . Statuses::RECEIVED,
					'wc-' . Statuses::QUOTATION,
					$meta,
					$key,
					AssessmentRecord::MARKER,
					AssessmentRecord::PENDING,
					$meta,
					$key,
					ReviewState::ERASED,
					NotificationHold::META,
					AssessmentRecord::PENDING,
					Queue::RECOVERY_BATCH
				),
				ARRAY_A
			);
			// phpcs:enable
			if ( ! is_array( $rows ) || '' !== $wpdb->last_error ) {
				return new WP_Error( 'notification_list_unavailable', __( 'Pending inquiry counts could not be verified.', 'linker-commerce' ) );
			}
			$more = count( $rows ) === Queue::RECOVERY_BATCH;
			foreach ( $rows as $row ) {
				$after = (int) $row['order_id'];
				$state = json_decode( (string) ( $row['decision'] ?? '{}' ), true );
				if ( ! is_array( $state ) ) {
					return new WP_Error( 'authorization_corrupt', __( 'Pending inquiry counts could not be verified.', 'linker-commerce' ) );
				}
				$status = $state['status'] ?? '';
				$team   = $state['jobs']['team'] ?? array();
				if ( ! empty( $team['delivered_at'] ) || in_array( $status, array( 'erased', 'quarantined' ), true ) ) {
					continue;
				}
				if ( 'invalidated' !== $status && ( ! empty( $team['id'] ) || ( $row['created'] > $cutoff && in_array( $status, array( '', 'pending', 'processing', 'approved' ), true ) ) ) ) {
					continue;
				}
				// A marker alone is not proof of a signed staff disposition.
				if ( $row['disposition'] ) {
					$order = wc_get_order( $after );
					if ( $order instanceof WC_Order && DispositionRecord::processed( $order ) ) {
						continue;
					}
				}
				$ids[] = $after;
				if ( count( $ids ) === $limit ) {
					return $ids;
				}
			}
		} while ( $more );
		return $ids;
	}

	/** Limit hydration and output to the current staff page, with no mail controls. */
	public static function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$after = isset( $_GET['after'] ) ? absint( $_GET['after'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only keyset cursor.
		$ids   = self::ids( $after, self::SIZE + 1 );
		echo '<div class="wrap"><h1>' . esc_html__( 'Inquiries awaiting staff review', 'linker-commerce' ) . '</h1>';
		if ( is_wp_error( $ids ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $ids->get_error_message() ) . '</p></div>';
		} elseif ( array() === $ids ) {
			echo '<p>' . esc_html__( 'No saved inquiry is awaiting staff review.', 'linker-commerce' ) . '</p>';
		} else {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Inquiry', 'linker-commerce' ) . '</th><th>' . esc_html__( 'Date', 'linker-commerce' ) . '</th><th>' . esc_html__( 'Diagnostic', 'linker-commerce' ) . '</th></tr></thead><tbody>';
			foreach ( array_slice( $ids, 0, self::SIZE ) as $id ) {
				$order = wc_get_order( $id );
				if ( ! $order instanceof WC_Order || $order->get_meta( ReviewState::ERASED ) ) {
					continue;
				}
				$state  = AuthorizationStore::read( $id );
				$reason = is_array( $state ) ? ( $state['invalidation_reason'] ?? ( 'invalidated' === ( $state['status'] ?? '' ) ? 'invalidated' : 'team_job_missing' ) ) : 'authorization_storage_unavailable';
				$date   = $order->get_date_created();
				echo '<tr><td><a href="' . esc_url( $order->get_edit_order_url() ) . '">#' . esc_html( $order->get_order_number() ) . '</a></td><td>' . esc_html( $date ? EvidenceView::date( $date->getTimestamp() ) : '' ) . '</td><td><code>' . esc_html( (string) $reason ) . '</code></td></tr>';
			}
			echo '</tbody></table>';
			if ( count( $ids ) > self::SIZE ) {
				echo '<p><a class="button" href="' . esc_url( add_query_arg( 'after', $ids[ self::SIZE - 1 ], self::url() ) ) . '">' . esc_html__( 'Next', 'linker-commerce' ) . '</a></p>';
			}
		}
		if ( $after > 0 ) {
			echo '<p><a href="' . esc_url( self::url() ) . '">' . esc_html__( 'View saved requests', 'linker-commerce' ) . '</a></p>';
		}
		echo '</div>';
	}
}

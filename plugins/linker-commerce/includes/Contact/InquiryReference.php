<?php
/**
 * The signed-in buyer's reference to an existing inquiry.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Contact;

use Linker\Commerce\Inquiry\Assessment\ReviewState;
use Linker\Commerce\Inquiry\Statuses;
use Linker\Commerce\Protection\BusinessRecord;
use WC_Order;

/** The reference grants no access to an order or its attachments. */
final class InquiryReference {

	public const FIELD = 'regarding';
	public const META  = '_linker_previous_inquiry_id';

	/**
	 * Only the current owner may continue an existing inquiry.
	 *
	 * @param WC_Order $order Native inquiry.
	 */
	public static function owned( WC_Order $order ): bool {
		$owner = get_current_user_id();
		return $owner > 0 && $order->get_customer_id() === $owner
			&& in_array( $order->get_status(), array( Statuses::RECEIVED, Statuses::QUOTATION, 'completed' ), true )
			&& in_array( $order->get_meta( '_linker_inquiry_source' ), array( 'contact', 'inquiry' ), true )
			&& ! $order->get_meta( ReviewState::ERASED ) && ! $order->get_meta( BusinessRecord::ERASED );
	}

	/**
	 * Re-read the owner and status on every render and submission.
	 *
	 * @param mixed $value Untrusted query field or native order metadata.
	 */
	public static function resolve( mixed $value ): ?WC_Order {
		if ( ! ( is_string( $value ) || is_int( $value ) ) || (int) $value < 1 || (string) (int) $value !== (string) $value || ! get_current_user_id() ) {
			return null;
		}
		$order = wc_get_order( (int) $value );
		return $order instanceof WC_Order && self::owned( $order ) ? $order : null;
	}

	/**
	 * Bind the existing form nonce to this order, including when a reference is removed.
	 *
	 * @param int $id Validated ID, or zero for a standalone contact.
	 */
	public static function action( int $id ): string {
		return $id ? FormFields::NONCE_ACTION . ':' . $id : FormFields::NONCE_ACTION;
	}

	/**
	 * Keep a failed edit on the inquiry on which the customer started it.
	 *
	 * @param int $id Validated ID.
	 */
	public static function recovery( int $id ): string {
		return $id ? 'contact_' . get_current_user_id() . '_' . $id : 'contact';
	}

	/**
	 * A reference is visible only while both receipts still belong to the viewer.
	 *
	 * @param WC_Order $message Current receipt.
	 */
	public static function previous( WC_Order $message ): ?WC_Order {
		$id = $message->get_meta( self::META );
		if ( ! $id || ! self::owned( $message ) ) {
			return null;
		}
		$previous = self::resolve( $id );
		return $previous && $previous->get_id() < $message->get_id() ? $previous : null;
	}

	/**
	 * Read the buyer's direct replies together. Recheck the same relation as
	 * previous() without reloading the original for every child.
	 *
	 * @param WC_Order $order Original inquiry.
	 * @return list<WC_Order>
	 */
	public static function follow_ups( WC_Order $order ): array {
		if ( ! self::owned( $order ) ) {
			return array();
		}
		$id       = $order->get_id();
		$receipts = wc_get_orders(
			array(
				'customer_id' => $order->get_customer_id(),
				'limit'       => -1,
				'meta_key'    => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one buyer and one original inquiry.
				'meta_value'  => (string) $id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- direct references only.
			)
		);
		$visible  = array();
		foreach ( is_array( $receipts ) ? $receipts : array() as $receipt ) {
			if ( $receipt->get_id() <= $id || ! self::owned( $receipt ) ) {
				continue;
			}
			// phpcs:ignore WordPress.WP.Capabilities.Unknown -- Woo's per-order meta capability.
			if ( in_array( $receipt->get_meta( self::META ), array( $id, (string) $id ), true ) && current_user_can( 'view_order', $receipt->get_id() ) ) {
				$visible[] = $receipt;
			}
		}
		return $visible;
	}

	/**
	 * The public receipt number is shared by the account summary and the link.
	 *
	 * @param WC_Order $order Authorized original inquiry.
	 */
	public static function label( WC_Order $order ): string {
		/* translators: %s: earlier inquiry number. */
		return sprintf( __( 'Regarding inquiry #%s', 'linker-commerce' ), $order->get_order_number() );
	}

	/**
	 * A visible link to the source, with no key, customer data or file URL.
	 *
	 * @param WC_Order $order Authorized original inquiry.
	 */
	public static function link( WC_Order $order ): string {
		return '<a class="linker-account-btn is-ghost" data-previous-receipt href="' . esc_url( $order->get_view_order_url() ) . '">' . esc_html( self::label( $order ) ) . '</a>';
	}

	/**
	 * Present the reference separately from an optional catalogue selection.
	 *
	 * @param WC_Order $order Authorized original inquiry.
	 */
	public static function fields( WC_Order $order ): string {
		return '<div data-previous-inquiry class="linker-form-note">' . self::link( $order )
			. '<input type="hidden" name="' . esc_attr( self::FIELD ) . '" value="' . esc_attr( (string) $order->get_id() ) . '" /></div>';
	}
}

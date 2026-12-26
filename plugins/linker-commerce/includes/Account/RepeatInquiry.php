<?php
/**
 * Bring an earlier inquiry's products back to a buyer's current draft.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Account;

use Linker\Commerce\Contact\InquiryReference;
use Linker\Commerce\Planning\DraftContents;
use Linker\Commerce\Products\Publication;
use Linker\Commerce\Quotation\IssuedTerms;
use WC_Order;
use WC_Order_Item_Product;
use WC_Product;
use WP_Error;

/** Both native order-again links use this draft operation. */
final class RepeatInquiry {
	public const LINE_META = '_linker_repeat_inquiry';

	/**
	 * Validated request for the current page load.
	 *
	 * @var int|null
	 */
	private ?int $requested = null;

	/** Capture Woo's native link before it discards the previous cart. */
	public function claim(): void {
		if ( ! isset( $_GET['order_again'] ) ) {
			return;
		}
		$value = is_string( $_GET['order_again'] ) ? sanitize_text_field( wp_unslash( $_GET['order_again'] ) ) : '';
		unset( $_GET['order_again'] );
		$nonce = isset( $_GET['_wpnonce'] ) && is_string( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( is_user_logged_in() && wp_verify_nonce( $nonce, 'woocommerce-order_again' ) ) {
			$this->requested = (string) (int) $value === $value && (int) $value > 0 ? (int) $value : 0;
		}
	}

	/** Wait until the current session and its published products have been restored. */
	public function restore(): void {
		if ( null === $this->requested ) {
			return;
		}
		$id              = $this->requested;
		$this->requested = null;
		$order           = $id ? wc_get_order( $id ) : false;
		/** This filter is documented in WooCommerce's wc-template-functions.php. */
		$statuses = apply_filters( 'woocommerce_valid_order_statuses_for_order_again', array( 'completed' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Same gate as Woo's native link.
		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce registers order_again in wc_customer_has_capability.
		if ( ! $order instanceof WC_Order || $order->get_customer_id() !== get_current_user_id() || ! current_user_can( 'order_again', $id ) || ! $order->has_status( $statuses ) ) {
			wc_add_notice( __( 'Not available for your account', 'linker-commerce' ), 'error' );
		} else {
			$result = $this->copy( $order );
			if ( $result instanceof WP_Error ) {
				wc_add_notice( $result->get_error_message(), 'error' );
			} else {
				wc_add_notice(
					sprintf(
						/* translators: %s: original inquiry number. */
						__( 'Products from inquiry #%s are in your draft. We kept your existing quantities. Review the draft before sending.', 'linker-commerce' ),
						$order->get_order_number()
					)
				);
			}
		}
		wp_safe_redirect( wc_get_cart_url() );
		exit;
	}

	/**
	 * Only current published product identities are reusable. Never copy an old price or project.
	 *
	 * @param WC_Order $order Prior inquiry.
	 * @return array<int,int> Source product IDs and quantities.
	 */
	private static function quantities( WC_Order $order ): array {
		$items = array();
		foreach ( IssuedTerms::items( $order ) as $line ) {
			if ( ! $line instanceof WC_Order_Item_Product || $line->get_variation_id() || $line->get_quantity() < 1 ) {
				return array();
			}
			$id = $line->get_product_id();
			if ( ! $id || ! Publication::is_published( $id ) ) {
				return array();
			}
			$id      = Publication::canonical_id( $id );
			$product = wc_get_product( $id );
			if ( ! $product instanceof WC_Product || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
				return array();
			}
			$items[ $id ] = ( $items[ $id ] ?? 0 ) + (int) $line->get_quantity();
		}
		return $items;
	}

	/**
	 * A customer's current quantities, including project quantities, always take precedence.
	 *
	 * @param WC_Order $order Authorized original order.
	 * @return true|WP_Error
	 */
	public function copy( WC_Order $order ): bool|WP_Error {
		$failure = new WP_Error( 'linker_repeat_unavailable', __( 'We could not restore all the products. Your draft is unchanged. Check the original inquiry or contact us.', 'linker-commerce' ) );
		try {
			$required = self::quantities( $order );
			if ( ! $required ) {
				return $failure;
			}
			$cart    = WC()->cart;
			$lines   = $cart->get_cart();
			$held    = array_column( $lines, 'quantity', 'product_id' );
			$missing = array_diff_key( $required, $held );
			if ( ! $missing ) {
				// A subset cannot represent the rest of the buyer's draft.
				self::reselect( $lines, array_diff_key( $held, $required ) ? 0 : $order->get_id() );
				return true;
			}
			$items = array();
			foreach ( $missing as $id => $quantity ) {
				$items[] = array(
					'product_id' => $id,
					'quantity'   => $quantity,
				);
			}
			// Add the receipt after Woo generates the key. A later ordinary add
			// of the same product must update this row instead of making a duplicate.
			$tag   = static function ( array $line ) use ( $missing, $order ): array {
				if ( isset( $missing[ $line['product_id'] ] ) && ! isset( $line[ DraftContents::LINE_META ] ) ) {
					$line[ self::LINE_META ] = $order->get_id();
				}
				return $line;
			};
			$check = static fn (): ?WP_Error => self::quantities( $order ) === $required ? null : $failure;
			add_filter( 'woocommerce_add_cart_item', $tag );
			try {
				$result = ( new AtomicDraftLines( $failure ) )->add( $cart, $items, $check );
			} finally {
				remove_filter( 'woocommerce_add_cart_item', $tag );
			}
			return $result instanceof WP_Error ? $result : true;
		} catch ( \Throwable $error ) {
			return $failure;
		}
	}

	/**
	 * Only an entire repeated draft can change source. Preserve Woo keys and buyer quantities.
	 *
	 * @param array<string,array<string,mixed>> $before Current draft.
	 * @param int                               $target Selected inquiry or zero for a partial match.
	 * @throws \Throwable If Woo fails to store the changed receipt.
	 */
	private static function reselect( array $before, int $target ): void {
		$prior = self::source( $before );
		if ( ! $prior || $prior === $target ) {
			return;
		}
		$lines = $before;
		foreach ( array_keys( $before ) as $key ) {
			if ( $target ) {
				$lines[ $key ][ self::LINE_META ] = $target;
			} else {
				unset( $lines[ $key ][ self::LINE_META ] );
			}
		}
		try {
			self::save_lines( $lines );
		} catch ( \Throwable $error ) {
			self::save_lines( $before );
			throw $error;
		}
	}

	/**
	 * Metadata-only changes do not trigger Woo's add or quantity hooks.
	 *
	 * @param array<string,array<string,mixed>> $lines Native cart lines.
	 */
	private static function save_lines( array $lines ): void {
		$cart   = WC()->cart;
		$native = new \WC_Cart_Session( $cart );
		$cart->set_cart_contents( $lines );
		WC()->session->set( 'cart', $native->get_cart_for_session() );
		$native->persistent_cart_update();
	}

	/**
	 * Manual selections, project drafts and mixed receipts have no single source.
	 *
	 * @param array<string,array<string,mixed>> $lines Native cart lines.
	 */
	private static function source( array $lines ): int {
		$id = 0;
		foreach ( $lines as $line ) {
			$source = $line[ self::LINE_META ] ?? 0;
			if ( ! is_int( $source ) || $source < 1 || ( $id && $id !== $source ) || isset( $line[ DraftContents::LINE_META ] ) ) {
				return 0;
			}
			$id = $source;
		}
		return $id && ! DraftContents::reports() ? $id : 0;
	}

	/**
	 * Reference one verified original only while the entire draft still belongs to it.
	 *
	 * @param WC_Order $order The buyer's new inquiry, before its first save.
	 */
	public function reference( WC_Order $order ): void {
		if ( ! $order->get_customer_id() || get_current_user_id() !== $order->get_customer_id() || ! did_action( 'woocommerce_cart_loaded_from_session' ) ) {
			return;
		}
		$id = self::source( WC()->cart->get_cart() );
		if ( ! $id ) {
			return;
		}
		$previous = InquiryReference::resolve( $id );
		if ( ! $previous ) {
			return;
		}
		$products = array();
		foreach ( IssuedTerms::items( $previous ) as $line ) {
			if ( $line instanceof WC_Order_Item_Product ) {
				$products[] = Publication::canonical_id( $line->get_product_id() );
			}
		}
		foreach ( $order->get_items() as $line ) {
			if ( ! $line instanceof WC_Order_Item_Product || ! in_array( Publication::canonical_id( $line->get_product_id() ), $products, true ) ) {
				return;
			}
		}
		if ( $order->get_items() ) {
			$order->update_meta_data( InquiryReference::META, (string) $id );
		}
	}
}

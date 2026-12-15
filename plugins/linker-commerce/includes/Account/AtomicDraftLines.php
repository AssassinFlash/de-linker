<?php
/**
 * Commit a validated set of products to Woo's current draft.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Account;

use Throwable;
use WC_Cart;
use WP_Error;

/** One native write, quantity read-back and rollback boundary for both draft entry points. */
final class AtomicDraftLines {
	/**
	 * Use the message appropriate to the operation that requested the write.
	 *
	 * @param WP_Error $failure Error returned after a rejected cart change.
	 */
	public function __construct( private readonly WP_Error $failure ) {}

	/**
	 * Add every missing unit or restore the entire prior draft.
	 *
	 * @param WC_Cart                                  $cart Current Woo draft.
	 * @param list<array{product_id:int,quantity:int}> $items Validated quantities.
	 * @param callable():?WP_Error                     $check Recheck the source after native extensions have run.
	 * @param array<string,mixed>                      $item_data Trusted data for the new lines.
	 * @param string[]                                 $replace_keys Only the reviewed project group being replaced.
	 * @return list<array{id:int,quantity:int}>|WP_Error
	 */
	public function add( WC_Cart $cart, array $items, callable $check, array $item_data = array(), array $replace_keys = array() ): array|WP_Error {
		$before  = $cart->get_cart();
		$notices = wc_get_notices();
		try {
			foreach ( $replace_keys as $key ) {
				if ( false === $cart->remove_cart_item( $key ) ) {
					return $this->rollback( $cart, $before, $notices );
				}
			}
			foreach ( $items as $item ) {
				$held = 0;
				foreach ( $cart->get_cart() as $line ) {
					if ( (int) $line['product_id'] === $item['product_id'] && $this->matches( $line, $item_data ) ) {
						$held += (int) $line['quantity'];
					}
				}
				$needed = max( 0, $item['quantity'] - $held );
				if ( $needed > 0 ) {
					// WC_Form_Handler validates this hook before WC_Cart::add_to_cart;
					// the cart method does not run it for trusted server-side callers.
					/** This filter is documented in woocommerce/includes/class-wc-form-handler.php. */
					$valid = apply_filters( 'woocommerce_add_to_cart_validation', true, $item['product_id'], $needed ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's native validation hook.
					$added = $valid ? ( array() === $item_data ? $cart->add_to_cart( $item['product_id'], $needed ) : $cart->add_to_cart( $item['product_id'], $needed, 0, array(), $item_data ) ) : false;
					if ( false === $added ) {
						return $this->rollback( $cart, $before, $notices );
					}
				}
			}
			$current_error = $check();
			if ( $current_error instanceof WP_Error ) {
				return $this->rollback( $cart, $before, $notices, $current_error );
			}
			$quantities = array();
			foreach ( $cart->get_cart() as $line ) {
				if ( ! $this->matches( $line, $item_data ) ) {
					continue;
				}
				$id                = (int) $line['product_id'];
				$quantities[ $id ] = ( $quantities[ $id ] ?? 0 ) + (int) $line['quantity'];
			}
			foreach ( $items as $item ) {
				if ( ( $quantities[ $item['product_id'] ] ?? 0 ) < $item['quantity'] || ( array() !== $item_data && ( $quantities[ $item['product_id'] ] ?? 0 ) != $item['quantity'] ) ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- Woo may return an integral float; fractional pieces do not satisfy the frozen quantity.
					return $this->rollback( $cart, $before, $notices );
				}
			}
			$cart->calculate_totals();
			$current_error = $check();
			if ( $current_error instanceof WP_Error ) {
				return $this->rollback( $cart, $before, $notices, $current_error );
			}
			return array_map(
				static fn ( array $item ): array => array(
					'id'       => $item['product_id'],
					'quantity' => $quantities[ $item['product_id'] ],
				),
				$items
			);
		} catch ( Throwable $error ) {
			return $this->rollback( $cart, $before, $notices );
		}
	}

	/**
	 * Keep independent project transfers separate while preserving ordinary adds.
	 *
	 * @param array<string,mixed> $line Native Woo line.
	 * @param array<string,mixed> $data Trusted server metadata.
	 */
	private function matches( array $line, array $data ): bool {
		foreach ( $data as $key => $value ) {
			if ( ( $line[ $key ] ?? null ) !== $value ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Restores only this operation's writes, preserving the existing draft.
	 *
	 * @param WC_Cart              $cart    Woo native draft.
	 * @param array<string, mixed> $before  Exact previous contents.
	 * @param array<string, mixed> $notices Previous native notices.
	 * @param WP_Error|null        $error   Current-authority failure when known.
	 */
	private function rollback( WC_Cart $cart, array $before, array $notices, ?WP_Error $error = null ): WP_Error {
		$cart->set_cart_contents( $before );
		$cart->calculate_totals();
		wc_set_notices( $notices );
		return $error ?? $this->failure;
	}
}

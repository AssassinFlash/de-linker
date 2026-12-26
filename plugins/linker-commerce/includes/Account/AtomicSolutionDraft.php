<?php
/**
 * All-or-nothing solution writes through WooCommerce's own cart.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Account;

use Linker\Commerce\Products\Publication;
use WP_Error;

/**
 * Preflight the whole design; restore the prior cart if any native Woo write or
 * the final current-authority check fails. Existing quantities are preserved.
 */
final class AtomicSolutionDraft {
	/**
	 * Uses the same current authority at every stage of the write.
	 *
	 * @param DesignProof $proof Current publication checks.
	 */
	public function __construct( private readonly DesignProof $proof = new DesignProof() ) {}

	/**
	 * Tops up every BOM line as one operation, never duplicating an existing set.
	 *
	 * @param array<string, mixed> $result Trusted complete design.
	 * @param array<string,mixed>  $item_data Trusted native context, when supplied by a server integration.
	 * @param string[]             $replace_keys Only the reviewed native project group, when supplied.
	 * @return list<array{id:int,quantity:int}>|WP_Error Read-back quantities.
	 */
	public function add( array $result, array $item_data = array(), array $replace_keys = array() ): array|WP_Error {
		$items = DesignProof::items( $result );
		if ( array() === $items ) {
			return DesignProof::unavailable();
		}
		$current_error = $this->proof->current_error( $result );
		if ( $current_error instanceof WP_Error ) {
			return $current_error;
		}
		wc_load_cart();
		$cart = WC()->cart;
		try {
			foreach ( $items as $item ) {
				$permit  = Publication::product( $item['product_id'] );
				$product = null !== $permit ? wc_get_product( $item['product_id'] ) : false;
				if ( ! $product instanceof \WC_Product ) {
					return DesignProof::unavailable();
				}
			}
		} catch ( \RuntimeException $error ) {
			return DesignProof::verification_failed();
		}
		return ( new AtomicDraftLines( DesignProof::unavailable() ) )->add(
			$cart,
			$items,
			fn (): ?WP_Error => $this->proof->current_error( $result ),
			$item_data,
			$replace_keys
		);
	}
}

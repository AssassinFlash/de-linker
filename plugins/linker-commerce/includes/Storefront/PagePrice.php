<?php
/**
 * Storefront price and reason for one visitor and one product.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Storefront;

use Linker\Commerce\Gating\CommerceState;
use Linker\Commerce\Gating\PriceDisplay;
use WC_Product;

/** The HTML, reason and visibility all use the same page verdict. */
final class PagePrice {
	/**
	 * Why a notice replaces the amount, or null for a visible stored price.
	 *
	 * @var string|null
	 */
	public readonly ?string $reason;

	/**
	 * Evaluate the account and product together before other Woo callbacks run.
	 *
	 * @param WC_Product    $product Current product.
	 * @param CommerceState $state   Storefront policy.
	 */
	public function __construct( private readonly WC_Product $product, private readonly CommerceState $state ) {
		$this->reason = $state->reason( $product, CommerceState::PAGE );
	}

	/** Approved unpriced models still carry Woo's empty-price message. */
	public function visible(): bool {
		return null === $this->reason || CommerceState::UNPRICED === $this->reason;
	}

	/** Render the verdict in the requested locale. */
	public function html(): string {
		$reason = $this->reason;
		if ( $this->visible() ) {
			// WooCommerce's own price, or its empty-price text ("Price on
			// request", Gating\PriceDisplay).
			return $this->product->get_price_html();
		}
		if ( CommerceState::PROJECT === $reason ) {
			// An approved account on a product quoted per project (live 1957):
			// the account is not what hides the price (#242).
			return __( 'Quoted per project', 'linker-commerce' );
		}
		if ( in_array( $reason, array( CommerceState::APPROVAL, CommerceState::UNAVAILABLE ), true ) ) {
			return ( new PriceDisplay( $this->state ) )->reason_text( $reason );
		}
		return __( 'Net price after partner sign-in', 'linker-commerce' );
	}
}

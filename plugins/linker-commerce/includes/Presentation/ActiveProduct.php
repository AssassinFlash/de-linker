<?php
/**
 * One request-local view. Publication and product role are checked again on every read.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use Linker\Commerce\Products\EngineeringReference;
use Linker\Commerce\Products\Publication;
use Linker\Commerce\Storefront\ProductView;
use WC_Product;

/** One request-local view. Publication and product role are checked again on every read. */
final class ActiveProduct {

	/**
	 * One product-page presentation assembly; never used by business actions.
	 * Native publication and role are read afresh before every shortcode release.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private array $product_views = array();

	/**
	 * Use the current request's catalogue data.
	 *
	 * @param ProductView $views Published product fields.
	 */
	public function __construct( private readonly ProductView $views ) {}

	/**
	 * The current product's replica fields; null outside a product.
	 *
	 * @return array<string, mixed>|null
	 */
	public function current_view(): ?array {
		$product = $GLOBALS['product'] ?? null;
		if ( ! $product instanceof WC_Product ) {
			$product = wc_get_product( (int) get_the_ID() );
		}
		if ( ! $product instanceof WC_Product ) {
			return null;
		}
		$id = (int) $product->get_id();
		if ( ! Publication::is_published( $id ) || EngineeringReference::is_reference( $id ) ) {
			unset( $this->product_views[ $id ] );
			return null;
		}
		$this->product_views[ $id ] ??= $this->views->fields( $id );
		$view                         = $this->product_views[ $id ];
		return array() === $view ? null : $view;
	}
}

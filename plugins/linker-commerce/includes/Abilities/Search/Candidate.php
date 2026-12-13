<?php
/**
 * A canonical product in one authorized search.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Abilities\Search;

use Linker\Commerce\Abilities\ProductText;
use Linker\Commerce\Abilities\PublicationData;
use Linker\Commerce\Products\SelectionFactSet;
use WC_Product;

/**
 * Read only what the active filters, ranking and final card need. A rejected
 * text match does not need engineering evidence, and a power comparison does
 * not need a Woo object for each unseen product.
 */
final class Candidate {
	public const BATTERY_CLASSES = array( 'home-storage', 'battery-systems' );

	/**
	 * Facts backed by this publication's documents.
	 *
	 * @var SelectionFactSet
	 */
	private SelectionFactSet $facts;

	/**
	 * Null until read, false when Woo found no product.
	 *
	 * @var WC_Product|false|null
	 */
	private WC_Product|false|null $product = null;

	/**
	 * Current SKU, including Woo's language filter.
	 *
	 * @var string
	 */
	private string $sku;

	/**
	 * Display model.
	 *
	 * @var string
	 */
	private string $model;

	/**
	 * Title in the customer's language.
	 *
	 * @var string
	 */
	private string $title;

	/**
	 * Bind this product to the current search only.
	 *
	 * @param int                 $id Authorized canonical product.
	 * @param PublicationData     $publication Current publication reader.
	 * @param array<string,mixed> $manifest Current publication snapshot.
	 * @param 'en'|'de'           $lang Customer language.
	 */
	public function __construct(
		public readonly int $id,
		private readonly PublicationData $publication,
		private readonly array $manifest,
		private readonly string $lang
	) {}

	/** Selection facts are always derived from the checked figure set. */
	public function facts(): SelectionFactSet {
		return $this->facts ??= $this->publication->facts( $this->id, $this->manifest );
	}

	/** A battery can be paired with a documented inverter. */
	public function is_battery(): bool {
		return in_array( $this->facts()->device_class, self::BATTERY_CLASSES, true );
	}

	/** Integrated systems are on the inverter side of pairings. */
	public function is_inverter(): bool {
		return in_array( $this->facts()->device_class, array( 'inverters', 'all-in-one-systems' ), true );
	}

	/**
	 * First evidenced energy, preserving a range for filtering and explanations.
	 *
	 * @return array{min:float,max:float}|float|'unknown'
	 */
	public function energy(): array|float|string {
		$facts = $this->facts();
		if ( is_float( $facts->usable_kwh ) ) {
			return $facts->usable_kwh;
		}
		return is_float( $facts->nominal_kwh ) ? $facts->nominal_kwh : ( $facts->kwh_range ?? SelectionFactSet::UNKNOWN );
	}

	/** The same Woo object supplies the SKU, approved price and stock state. */
	public function product(): ?WC_Product {
		if ( null === $this->product ) {
			$product       = wc_get_product( $this->id );
			$this->product = $product instanceof WC_Product ? $product : false;
		}
		return false === $this->product ? null : $this->product;
	}

	/** Stock keeping unit used for exact matches and family leads. */
	public function sku(): string {
		return $this->sku ??= (string) $this->product()?->get_sku();
	}

	/** Model used in the search and the resulting card. */
	public function model(): string {
		return $this->model ??= (string) ProductText::term_name( $this->id, 'pa_model' );
	}

	/** Localized card title and source of an extreme's model code. */
	public function title(): string {
		return $this->title ??= ProductText::title( $this->id, $this->lang, $this->manifest );
	}

	/**
	 * Retain source title, model and SKU searches in both languages. Include
	 * the authorized German card title when the customer is on that page.
	 *
	 * @param string $needle Normalized search text.
	 */
	public function contains( string $needle ): bool {
		return str_contains( mb_strtolower( (string) get_the_title( $this->id ), 'UTF-8' ), $needle )
			|| str_contains( mb_strtolower( $this->model(), 'UTF-8' ), $needle )
			|| str_contains( mb_strtolower( $this->sku(), 'UTF-8' ), $needle )
			|| ( 'de' === $this->lang && str_contains( mb_strtolower( $this->title(), 'UTF-8' ), $needle ) );
	}
}

<?php
/**
 * Woo model families used by product cards and facet counts.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Storefront;

use Linker\Commerce\Products\Materials;
use Linker\Commerce\Products\Publication;

/** A family of models is one visible card in the current catalogue language. */
final class ProductFamilies {
	/**
	 * Model lists keyed by the localized product ID.
	 *
	 * @var array<int,list<int>>
	 */
	private array $variants = array();

	/**
	 * Representative of each registered family in the requested language.
	 *
	 * @var array<int,int>
	 */
	private array $leads = array();

	/**
	 * Resolve each model in this archive once, before applying facets.
	 *
	 * @param int[]       $ids Archive product IDs.
	 * @param string|null $locale Language of the requested family rows.
	 */
	public function __construct( array $ids, ?string $locale = null ) {
		$lang = $locale ?? ( function_exists( 'pll_current_language' ) ? (string) pll_current_language() : '' );
		$pair = '' !== $lang && function_exists( 'pll_get_post' );
		foreach ( $ids as $id ) {
			$family = CanonicalProductFamilies::for_product( $id );
			if ( null !== $family ) {
				$this->variants[ $id ] = $family['ids'];
				$this->leads[ $id ]    = $family['lead'];
				continue;
			}
			$source = $pair ? (int) pll_get_post( $id, 'en' ) : $id;
			$data   = Materials::english_acf( $source > 0 ? $source : $id );
			$list   = array();
			$terms  = $data['family_variants'] ?? array();
			foreach ( is_array( $terms ) ? $terms : array() as $variant ) {
				$member = (int) ( $variant['id'] ?? 0 );
				if ( $member > 0 ) {
					$twin = $pair ? (int) pll_get_post( $member, $lang ) : 0;
					if ( ! $pair || $twin > 0 ) {
						$list[] = $pair ? $twin : $member;
					}
				}
			}
			$this->variants[ $id ] = array_values( array_unique( $list ) );
		}
	}

	/**
	 * The current PDP and its published models in the same language.
	 *
	 * @param int $id Product page ID.
	 * @return list<int>
	 */
	public static function published_members( int $id ): array {
		$canonical = CanonicalProductFamilies::for_product( $id );
		if ( null !== $canonical ) {
			return in_array( $id, $canonical['ids'], true ) ? $canonical['ids'] : array();
		}
		$family = new self( array( $id ) );
		if ( empty( $family->variants[ $id ] ) ) {
			return array();
		}
		$ids = Publication::published_ids( array_values( array_unique( array_merge( array( $id ), $family->variants[ $id ] ) ) ) );
		if ( ! in_array( $id, $ids, true ) ) {
			return array();
		}
		return ( new self( $ids ) )->rows( $ids )[0]['ids'];
	}

	/**
	 * Keep archive order between families and rating order within registered families.
	 *
	 * @param int[] $ids Matching archive models.
	 * @return list<array{lead:int,ids:list<int>}>
	 */
	public function rows( array $ids ): array {
		$present = array_fill_keys( $ids, true );
		$seen    = array();
		$rows    = array();
		foreach ( $ids as $id ) {
			if ( isset( $seen[ $id ] ) ) {
				continue;
			}
			$lead = $this->leads[ $id ] ?? $id;
			if ( isset( $this->leads[ $id ] ) ) {
				$members = array_values( array_filter( $this->variants[ $id ], static fn( int $member ): bool => isset( $present[ $member ] ) ) );
				if ( ! in_array( $id, $members, true ) ) {
					continue;
				}
			} else {
				$members = array( $id );
				foreach ( $this->variants[ $id ] as $member ) {
					if ( $id !== $member && isset( $present[ $member ] ) && in_array( $id, $this->variants[ $member ], true ) ) {
						$members[] = $member;
					}
				}
			}
			$seen  += array_fill_keys( $members, true );
			$rows[] = array(
				'lead' => in_array( $lead, $members, true ) ? $lead : $members[0],
				'ids'  => $members,
			);
		}
		return $rows;
	}
}

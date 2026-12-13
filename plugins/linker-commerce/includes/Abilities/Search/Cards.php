<?php
/**
 * Evidence, pairing and commerce details for the displayed products.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Abilities\Search;

use Linker\Commerce\Abilities\ProductCommerce;
use Linker\Commerce\Abilities\ProductText;
use Linker\Commerce\Abilities\PublicationData;
use Linker\Commerce\Products\SelectionFactSet;

/** Only the short list is expanded into customer cards. */
final class Cards {
	/**
	 * Candidate partners by canonical ID.
	 *
	 * @var array<int,array<int,true>>|null
	 */
	private ?array $partner_ids = null;

	/**
	 * Retain the original scope for partner lookup after filtering.
	 *
	 * @param PublicationData      $publication Source of authorized files and pairings.
	 * @param array<string,mixed>  $manifest Current publication.
	 * @param array<int,Candidate> $catalog Authorized search scope, before filters.
	 * @param 'en'|'de'            $lang Requested language.
	 * @param bool                 $pairings Include the documented partner list.
	 * @param bool                 $future Annotate battery support on inverters.
	 */
	public function __construct(
		private readonly PublicationData $publication,
		private readonly array $manifest,
		private readonly array $catalog,
		private readonly string $lang,
		private readonly bool $pairings,
		private readonly bool $future
	) {}

	/**
	 * One card with an optional annotated pairing list.
	 *
	 * @param Candidate                                                  $row Qualified product.
	 * @param list<array{field:string,value:mixed,match:true|'unknown'}> $why Matching evidence.
	 * @return array<string,mixed>
	 */
	public function card( Candidate $row, array $why ): array {
		$note  = $this->future && $row->is_inverter();
		$pairs = $this->pairings || $note ? $this->partners( $row ) : array();
		if ( $note ) {
			$why[] = array(
				'field' => 'battery_pairing',
				'value' => $pairs ? 'documented' : SelectionFactSet::UNKNOWN,
				'match' => $pairs ? true : SelectionFactSet::UNKNOWN,
			);
		}
		$id      = $row->id;
		$product = $row->product();
		$card    = array(
			'product_id'    => $id,
			'title'         => $row->title(),
			'url'           => ProductText::url( $id, $this->lang, $this->manifest ),
			'sku'           => $row->sku(),
			'model'         => $row->model(),
			'brand'         => (string) ProductText::term_name( $id, 'pa_brand' ),
			'image_url'     => (string) get_the_post_thumbnail_url( $id, 'woocommerce_thumbnail' ),
			'datasheet_url' => $this->datasheet( $id ),
			'why'           => $why,
			'facts'         => $row->facts()->to_array(),
			'commerce'      => null === $product ? ProductCommerce::hidden() : ProductCommerce::of( $id, $product, $this->lang ),
		);
		if ( $this->pairings ) {
			$card['pairings'] = $pairs;
		}
		return $card;
	}

	/**
	 * Prefer a current file in the requested language. Never guess a PDF URL.
	 *
	 * @param int $id Product ID.
	 */
	private function datasheet( int $id ): string {
		$fallback = '';
		foreach ( $this->publication->documents( $id, $this->manifest ) as $document ) {
			if ( 'datasheet' !== ( $document['type'] ?? null ) ) {
				continue;
			}
			$url = (string) ( $document['url'] ?? '' );
			if ( ( $document['lang'] ?? null ) === $this->lang ) {
				return $url;
			}
			if ( '' === $fallback || 'en' === ( $document['lang'] ?? null ) ) {
				$fallback = $url;
			}
		}
		return $fallback;
	}

	/**
	 * Index only possible pairs. A declaration by itself never grants a match.
	 * The publication reader joins all verdicts and verifies documents and
	 * accessories for each requested pair in the caller's original order.
	 *
	 * @param Candidate $row Selected product.
	 * @return list<array<string,mixed>>
	 */
	private function partners( Candidate $row ): array {
		$battery = $row->is_battery();
		if ( ! $battery && ! $row->is_inverter() ) {
			return array();
		}
		if ( null === $this->partner_ids ) {
			$this->partner_ids = array();
			foreach ( $this->publication->pairs( $this->manifest ) as $pair ) {
				if ( 'not_released' === $pair['verdict'] ) {
					continue;
				}
				$left                                 = $pair['inverter_product_id'];
				$right                                = $pair['battery_product_id'];
				$this->partner_ids[ $left ][ $right ] = true;
				$this->partner_ids[ $right ][ $left ] = true;
			}
		}
		$out     = array();
		$targets = $this->partner_ids[ $row->id ] ?? array();
		foreach ( array_intersect_key( $this->catalog, $targets ) as $id => $partner ) {
			if ( $battery ? ! $partner->is_inverter() : ! $partner->is_battery() ) {
				continue;
			}
			$answer = $this->publication->pairing( $battery ? $id : $row->id, $battery ? $row->id : $id, $this->manifest );
			if ( null === $answer || 'not_released' === $answer['verdict'] ) {
				continue;
			}
			$out[] = array(
				'product_id' => $id,
				'verdict'    => $answer['verdict'],
				'conditions' => $answer['conditions'],
				'documents'  => $answer['documents'],
			);
			if ( ! $this->pairings ) {
				break;
			}
		}
		return $out;
	}
}

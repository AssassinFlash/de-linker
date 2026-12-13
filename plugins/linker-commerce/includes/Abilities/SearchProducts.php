<?php
/**
 * Ability linker/search-products.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Abilities;

use Linker\Commerce\Abilities\Search\Candidate;
use Linker\Commerce\Abilities\Search\Cards;
use Linker\Commerce\Abilities\Search\Filters;
use Linker\Commerce\Abilities\Search\Ranking;
use Linker\Commerce\Products\Publication;
use Linker\Commerce\Products\SelectionFacts;
use Linker\Commerce\Products\SelectionFactSet;

/**
 * Deterministic product selection (docs/specs/13-genie.md): qualify, sort, why,
 * excluded counts, unknown_fields. unknown is kept, never treated as a conflict.
 * Match the requested model and system size first. Broad searches favour commercial family leads.
 * future=['battery'] only annotates pairing on inverters; it does not search batteries.
 *
 * An extreme request (#368) aggregates that qualified set instead: ac_power_min
 * keeps ac_power_kw >= N and drops unknown AC power, then smallest or largest
 * takes the minimum or maximum. cheapest ranks by a price this account can see,
 * and is not applied when prices are hidden.
 */
final class SearchProducts {
	/**
	 * Use the shared current authority.
	 *
	 * @param PublicationData $publication Current authority reader.
	 */
	public function __construct( private readonly PublicationData $publication = new PublicationData() ) {}

	/**
	 * Ability name.
	 */
	public const NAME = 'linker/search-products';

	/**
	 * Most products one answer may list (docs/specs/13-genie.md).
	 */
	public const MAX_LIMIT = 12;

	/**
	 * Arguments for wp_register_ability(), apart from the category.
	 *
	 * @return array<string, mixed>
	 */
	public function args(): array {
		$why       = array(
			'type'                 => 'object',
			'properties'           => array(
				'field' => array( 'type' => 'string' ),
				'value' => array(
					'type' => array( 'string', 'number', 'integer', 'boolean', 'object', 'array', 'null' ),
				),
				'match' => array(
					'anyOf' => array(
						array(
							'type' => 'boolean',
							'enum' => array( true ),
						),
						array(
							'type' => 'string',
							'enum' => array( SelectionFactSet::UNKNOWN ),
						),
					),
				),
			),
			'required'             => array( 'field', 'value', 'match' ),
			'additionalProperties' => false,
		);
		$qualified = array(
			'type'                 => 'object',
			'properties'           => array(
				'product_id'    => array( 'type' => 'integer' ),
				'title'         => array( 'type' => 'string' ),
				'url'           => array( 'type' => 'string' ),
				'sku'           => array( 'type' => 'string' ),
				'model'         => array( 'type' => 'string' ),
				'brand'         => array( 'type' => 'string' ),
				'image_url'     => array( 'type' => 'string' ),
				'datasheet_url' => array( 'type' => 'string' ),
				'why'           => array(
					'type'  => 'array',
					'items' => $why,
				),
				'facts'         => array( 'type' => 'object' ),
				'commerce'      => ProductCommerce::schema(),
				'pairings'      => array(
					'type'  => 'array',
					'items' => array(
						'type'                 => 'object',
						'properties'           => array(
							'product_id' => array( 'type' => 'integer' ),
							'verdict'    => array(
								'type' => 'string',
								'enum' => array( 'released', 'released_with_accessory', 'not_released', 'unknown' ),
							),
							'conditions' => array(
								'type'  => 'array',
								'items' => array( 'type' => 'object' ),
							),
							'documents'  => array(
								'type'  => 'array',
								'items' => array( 'type' => 'object' ),
							),
						),
						'required'             => array( 'product_id', 'verdict', 'conditions' ),
						'additionalProperties' => false,
					),
				),
			),
			'required'             => array( 'product_id', 'title', 'url', 'why', 'facts', 'commerce' ),
			'additionalProperties' => false,
		);

		return array(
			'label'               => __( 'Search products', 'linker-commerce' ),
			'description'         => __( 'Qualifies published products against selection facts, sorts them, and explains each match.', 'linker-commerce' ),
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'device_class'   => array(
						'type' => 'string',
						'enum' => SelectionFacts::DEVICE_CLASSES,
					),
					'application'    => array(
						'type' => 'string',
						'enum' => array_merge( SelectionFacts::APPLICATIONS, array( 'residential' ) ),
					),
					'phase'          => array(
						'type' => 'integer',
						'enum' => array( 1, 3 ),
					),
					'pv_kwp'         => array(
						'type'    => 'number',
						'minimum' => 0,
					),
					'ac_power_min'   => array(
						'type'    => 'number',
						'minimum' => 0,
					),
					'ac_power_max'   => array(
						'type'    => 'number',
						'minimum' => 0,
					),
					'device_classes' => array(
						'type'  => 'array',
						'items' => array(
							'type' => 'string',
							'enum' => SelectionFacts::DEVICE_CLASSES,
						),
					),
					'extreme'        => array(
						'type' => 'string',
						'enum' => Filters::EXTREMES,
					),
					'kwh_min'        => array(
						'type'    => 'number',
						'minimum' => 0,
					),
					'kwh_max'        => array(
						'type'    => 'number',
						'minimum' => 0,
					),
					'brand'          => array( 'type' => 'string' ),
					'series'         => array( 'type' => 'string' ),
					'future'         => array(
						'type'  => 'array',
						'items' => array(
							'type' => 'string',
							'enum' => array( 'battery' ),
						),
					),
					'product_id'     => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'text'           => array( 'type' => 'string' ),
					'with_pairings'  => array( 'type' => 'boolean' ),
					'lang'           => array(
						'type' => 'string',
						'enum' => array( 'en', 'de' ),
					),
					'limit'          => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => self::MAX_LIMIT,
					),
				),
				'additionalProperties' => false,
			),
			'output_schema'       => array(
				'type'                 => 'object',
				'properties'           => array(
					'qualified'      => array(
						'type'  => 'array',
						'items' => $qualified,
					),
					'excluded'       => array(
						'type'                 => 'object',
						'properties'           => array(
							'by_reason' => array(
								'type'                 => 'object',
								'additionalProperties' => array( 'type' => 'integer' ),
							),
						),
						'required'             => array( 'by_reason' ),
						'additionalProperties' => false,
					),
					'unknown_fields' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
					'extreme'        => array(
						'type'                 => 'object',
						'properties'           => array(
							'kind'       => array(
								'type' => 'string',
								'enum' => Filters::EXTREMES,
							),
							'applied'    => array( 'type' => 'boolean' ),
							'product_id' => array( 'type' => 'integer' ),
							'field'      => array(
								'type' => 'string',
								'enum' => array( 'ac_power_kw', 'usable_kwh', 'nominal_kwh', 'kwh' ),
							),
							'value'      => array( 'type' => 'number' ),
							'model'      => array( 'type' => 'string' ),
							'reason'     => array(
								'type' => 'string',
								'enum' => array( 'price_hidden', 'none' ),
							),
						),
						'required'             => array( 'kind', 'applied' ),
						'additionalProperties' => false,
					),
				),
				'required'             => array( 'qualified', 'excluded', 'unknown_fields' ),
				'additionalProperties' => false,
			),
			'execute_callback'    => array( $this, 'execute' ),
			'permission_callback' => array( $this, 'can_execute' ),
			'meta'                => RestMeta::readonly(),
		);
	}

	/**
	 * Anyone may search published products. Prices follow CommerceState.
	 */
	public function can_execute(): bool {
		return true;
	}

	/**
	 * Qualify, sort and explain the published catalogue against the filters.
	 *
	 * @param array<string, mixed>|object $input Filters of docs/specs/13-genie.md.
	 * @return array{qualified: list<array<string, mixed>>, excluded: array{by_reason: array<string, int>}, unknown_fields: string[], extreme?: array<string, mixed>}
	 */
	public function execute( $input = array() ): array {
		$input = (array) $input;
		$lang  = ProductText::lang( $input['lang'] ?? null );
		$limit = isset( $input['limit'] ) ? min( self::MAX_LIMIT, max( 1, (int) $input['limit'] ) ) : self::MAX_LIMIT;

		return $this->search( null, $input, $lang, $limit );
	}

	/**
	 * Search an explicit subset, including the Genie bare-brand selection.
	 *
	 * @param int[]                $ids    Published product IDs.
	 * @param array<string, mixed> $input  Filters.
	 * @param 'en'|'de'            $lang   Language of titles.
	 * @param int                  $limit  At most MAX_LIMIT.
	 * @return array{qualified: list<array<string, mixed>>, excluded: array{by_reason: array<string, int>}, unknown_fields: string[], extreme?: array<string, mixed>}
	 */
	public function select( array $ids, array $input, string $lang, int $limit ): array {
		return $this->search( $ids, $input, $lang, $limit );
	}

	/**
	 * Re-evaluate membership at release, including newly published translations.
	 *
	 * @param int[]|null          $ids Requested subset, or the entire catalogue.
	 * @param array<string,mixed> $manifest Current publication.
	 * @param 'en'|'de'           $lang Requested locale.
	 * @return list<int>
	 */
	private function candidates( ?array $ids, array $manifest, string $lang ): array {
		if ( null === $ids ) {
			return $this->publication->published( array_column( $manifest['products'], 'product_id' ), $manifest, $lang );
		}
		// A translated Woo post and its source represent a single piece of equipment.
		$ids       = $this->publication->published( $ids, $manifest, $lang );
		$canonical = array_values( array_unique( array_map( array( Publication::class, 'canonical_id' ), $ids ) ) );
		return $canonical === $ids ? $ids : $this->publication->published( $canonical, $manifest, $lang );
	}

	/**
	 * Read candidates and their evidence together. The publication already
	 * batches Woo posts, meta and terms after refreshing its runtime caches.
	 *
	 * @param int[]|null           $ids Requested subset, or the whole current publication.
	 * @param array<string, mixed> $input Filters.
	 * @param 'en'|'de'            $lang Language of titles.
	 * @param int                  $limit At most MAX_LIMIT.
	 * @return array{qualified: list<array<string, mixed>>, excluded: array{by_reason: array<string, int>}, unknown_fields: string[], extreme?: array<string, mixed>}
	 */
	private function search( ?array $ids, array $input, string $lang, int $limit ): array {
		$pairings     = ! empty( $input['with_pairings'] );
		$future       = in_array( 'battery', (array) ( $input['future'] ?? array() ), true );
		$scope        = $ids;
		$only         = null === $scope && ! $pairings && ! $future && isset( $input['product_id'] ) ? (int) $input['product_id'] : null;
		$manifest     = $this->publication->manifest( $only );
		$ids          = $this->candidates( $scope, $manifest, $lang );
		$account      = ProductCommerce::viewer();
		$dependencies = $this->publication->dependencies( $ids, $manifest );
		$selected     = null;
		if ( isset( $input['product_id'] ) ) {
			// An unpublished translation must not grant access via its source.
			$requested = (int) $input['product_id'];
			$selected  = $this->publication->published( array( $requested ), $manifest, $lang )
				? Publication::canonical_id( $requested )
				: 0;
		}

		$filters  = new Filters( $input );
		$ranking  = new Ranking( $filters );
		$catalog  = array();
		$excluded = array();
		$unknown  = array();
		$keys     = array();
		foreach ( $ids as $id ) {
			$target = null === $selected || $selected === $id;
			if ( ! $target && ! $pairings && ! $future ) {
				continue;
			}
			$row     = new Candidate( $id, $this->publication, $manifest, $lang );
			$verdict = $target ? $filters->evaluate( $row ) : null;
			if ( is_array( $verdict ) ) {
				$unknown[ $id ] = $verdict;
				$keys[ $id ]    = $ranking->key( $row, count( $verdict ) );
			} elseif ( is_string( $verdict ) ) {
				$excluded[ $verdict ] = ( $excluded[ $verdict ] ?? 0 ) + 1;
			}
			// An excluded product can still be a documented partner. Otherwise
			// release it immediately, including any Woo object used to match a SKU.
			if ( $pairings || $future || is_array( $verdict ) ) {
				$catalog[ $id ] = $row;
			}
		}

		// Unknown fields cover every qualified product in ranked order, even
		// when the caller wants just one card or a single extreme.
		asort( $keys );
		$ordered = array_keys( $keys );
		$fields  = array();
		foreach ( $ordered as $id ) {
			foreach ( $unknown[ $id ] as $field ) {
				$fields[ $field ] = true;
			}
		}
		$extreme = $ranking->extreme( $ordered ? $catalog[ $ordered[0] ] : null );
		$shown   = ! empty( $extreme['applied'] ) ? 1 : $limit;
		$cards   = new Cards( $this->publication, $manifest, $catalog, $lang, $pairings, $future );
		$out     = array();
		foreach ( array_slice( $ordered, 0, $shown ) as $id ) {
			$row   = $catalog[ $id ];
			$out[] = $cards->card( $row, $filters->why( $row ) );
		}

		$result = array(
			'qualified'      => $out,
			'excluded'       => array( 'by_reason' => $excluded ),
			'unknown_fields' => array_keys( $fields ),
		);
		if ( null !== $extreme ) {
			$result['extreme'] = $extreme;
		}
		// The existing dependency list alone cannot detect a newly eligible winner.
		$fresh  = $this->publication->manifest( $only );
		$valid  = Publication::validate_manifest( $dependencies, $fresh )['valid'];
		$valid  = $valid && $ids === $this->candidates( $scope, $fresh, $lang );
		$priced = 'cheapest' === ( $extreme['kind'] ?? null ) && ! empty( $extreme['applied'] );
		foreach ( $out as $card ) {
			$priced = $priced || ! empty( $card['commerce']['price_visible'] );
		}
		if ( $priced ) {
			$valid = $valid && ProductCommerce::may_release_price( $account );
		}
		return $valid ? $result : array(
			'qualified'      => array(),
			'excluded'       => array( 'by_reason' => array() ),
			'unknown_fields' => array(),
		);
	}
}

<?php
/**
 * Qualification and explanations for product search.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Abilities\Search;

use Linker\Commerce\Abilities\ProductText;
use Linker\Commerce\Products\SelectionFactSet;

/** Prepare only the requested filters, in first-exclusion order. */
final class Filters {
	public const EXTREMES = array( 'smallest', 'largest', 'cheapest' );

	/**
	 * Requested checks in first-exclusion order.
	 *
	 * @var array<string,callable(Candidate):(bool|'unknown')>
	 */
	private array $checks = array();

	/**
	 * Supported aggregation, if requested.
	 *
	 * @var string|null
	 */
	public readonly ?string $extreme;

	/**
	 * Normalized title, model or SKU search.
	 *
	 * @var string
	 */
	public readonly string $text;

	/**
	 * PV input in kWp.
	 *
	 * @var float|null
	 */
	public readonly ?float $pv_kwp;

	/**
	 * Residential selection does not favour commercial systems.
	 *
	 * @var bool
	 */
	public readonly bool $home;

	/**
	 * Public fact fields explained for the applied criteria, in card order.
	 *
	 * @var list<string>
	 */
	private array $reasons = array();

	/**
	 * Whether an extreme compares energy instead of AC power.
	 *
	 * @var bool
	 */
	public readonly bool $by_energy;

	/**
	 * Normalize group membership, bounds and text before scanning products.
	 *
	 * @param array<string,mixed> $input Requested filters.
	 */
	public function __construct( array $input ) {
		if ( 'residential' === ( $input['application'] ?? '' ) ) {
			$input['application'] = 'home';
		}
		$kind          = $input['extreme'] ?? null;
		$this->extreme = is_string( $kind ) && in_array( $kind, self::EXTREMES, true ) ? $kind : null;
		$this->text    = is_string( $input['text'] ?? null ) ? mb_strtolower( trim( $input['text'] ), 'UTF-8' ) : '';
		$this->pv_kwp  = self::number( $input['pv_kwp'] ?? null );
		$this->home    = 'home' === ( $input['application'] ?? null );

		$classes = array();
		if ( is_array( $input['device_classes'] ?? null ) ) {
			foreach ( $input['device_classes'] as $class ) {
				if ( is_string( $class ) && '' !== $class ) {
					$classes[] = $class;
				}
			}
		}
		if ( $classes ) {
			// A group is a positive claim. An unknown class cannot satisfy it.
			$this->checks['device_class'] = static fn( Candidate $row ): bool => in_array( $row->facts()->device_class, $classes, true );
		}
		foreach ( array( 'device_class', 'application', 'phase' ) as $field ) {
			$requested = $input[ $field ] ?? null;
			if ( null !== $requested && '' !== $requested ) {
				$this->reasons[]          = $field;
				$this->checks[ $field ] ??= static fn( Candidate $row ): bool|string => self::same( $row->facts()->$field, $requested );
			}
		}

		$pv = $this->pv_kwp;
		if ( null !== $pv ) {
			$this->reasons[]          = 'pv_input_kw';
			$this->checks['pv_input'] = static function ( Candidate $row ) use ( $pv ): bool|string {
				$power = $row->facts()->pv_input_kw;
				return is_float( $power ) ? $power >= $pv : SelectionFactSet::UNKNOWN;
			};
		}
		$ac_min = self::number( $input['ac_power_min'] ?? null );
		$ac_max = self::number( $input['ac_power_max'] ?? null );
		if ( null !== $ac_min || null !== $ac_max ) {
			$this->reasons[]          = 'ac_power_kw';
			$this->checks['ac_power'] = static function ( Candidate $row ) use ( $ac_min, $ac_max ): bool {
				$power = $row->facts()->ac_power_kw;
				return is_float( $power ) && ( null === $ac_min || $power >= $ac_min ) && ( null === $ac_max || $power <= $ac_max );
			};
		}
		$min = self::number( $input['kwh_min'] ?? null );
		$max = self::number( $input['kwh_max'] ?? null );
		if ( null !== $min || null !== $max ) {
			$extreme             = $this->extreme;
			$this->reasons[]     = 'kwh';
			$this->checks['kwh'] = static function ( Candidate $row ) use ( $min, $max, $extreme ): bool|string {
				$energy = $row->energy();
				if ( SelectionFactSet::UNKNOWN === $energy ) {
					return null === $extreme ? SelectionFactSet::UNKNOWN : false;
				}
				$low  = is_array( $energy ) ? $energy['min'] : $energy;
				$high = is_array( $energy ) ? $energy['max'] : $energy;
				return ( null === $max || $low <= $max ) && ( null === $min || $high >= $min );
			};
		}
		$this->by_energy = ! isset( $this->checks['ac_power'] ) && (
			isset( $this->checks['kwh'] ) || in_array( $input['device_class'] ?? '', Candidate::BATTERY_CLASSES, true )
			|| array_intersect( $classes, Candidate::BATTERY_CLASSES )
		);

		foreach ( array( 'brand', 'series' ) as $field ) {
			$wanted = $input[ $field ] ?? null;
			if ( is_string( $wanted ) && '' !== $wanted ) {
				$slug                   = mb_strtolower( $wanted, 'UTF-8' );
				$this->checks[ $field ] = static fn( Candidate $row ): bool|string => self::term( $row->id, 'pa_' . $field, $slug );
			}
		}
		$text = $this->text;
		if ( '' !== $text ) {
			$this->checks['text'] = static fn( Candidate $row ): bool => $row->contains( $text );
		}
	}

	/**
	 * Exclude on the first conflict. Otherwise carry the unknowns forward for
	 * ranking and reporting, including matches beyond the display limit.
	 *
	 * @param Candidate $row Current candidate.
	 * @return string|list<string> First exclusion key or list of unknown filters.
	 */
	public function evaluate( Candidate $row ): string|array {
		$unknown = array();
		foreach ( $this->checks as $field => $check ) {
			$verdict = $check( $row );
			if ( false === $verdict ) {
				return $field;
			}
			if ( SelectionFactSet::UNKNOWN === $verdict ) {
				$unknown[] = $field;
			}
		}
		return $unknown;
	}

	/**
	 * The card's factual reasons retain the public field names.
	 *
	 * @param Candidate $row Qualified product.
	 * @return list<array{field:string,value:mixed,match:true|'unknown'}>
	 */
	public function why( Candidate $row ): array {
		$facts = $row->facts();
		$why   = array();
		foreach ( $this->reasons as $field ) {
			$value = 'kwh' === $field ? $row->energy() : $facts->$field;
			$why[] = array(
				'field' => $field,
				'value' => $value,
				'match' => SelectionFactSet::UNKNOWN === $value ? SelectionFactSet::UNKNOWN : true,
			);
		}
		return $why;
	}

	/**
	 * Retain zero as an explicit bound.
	 *
	 * @param mixed $value Requested numerical bound.
	 */
	private static function number( mixed $value ): ?float {
		return is_numeric( $value ) ? (float) $value : null;
	}

	/**
	 * An unknown fact is retained for a single equality filter.
	 *
	 * @param int|string $actual Current fact.
	 * @param mixed      $expected Requested value.
	 * @return bool|'unknown'
	 */
	private static function same( int|string $actual, mixed $expected ): bool|string {
		if ( SelectionFactSet::UNKNOWN === $actual ) {
			return SelectionFactSet::UNKNOWN;
		}
		return $actual == $expected; // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- phase is int, JSON may send 3.0.
	}

	/**
	 * Match any slug, or the name of a single term. Missing terms are unknown.
	 *
	 * @param int    $id Product ID.
	 * @param string $taxonomy Brand or series.
	 * @param string $wanted Normalized term.
	 * @return bool|'unknown'
	 */
	private static function term( int $id, string $taxonomy, string $wanted ): bool|string {
		$slugs = ProductText::term_slugs( $id, $taxonomy );
		foreach ( $slugs as $slug ) {
			if ( mb_strtolower( $slug, 'UTF-8' ) === $wanted ) {
				return true;
			}
		}
		$name = ProductText::term_name( $id, $taxonomy );
		if ( array() === $slugs && null === $name ) {
			return SelectionFactSet::UNKNOWN;
		}
		return null !== $name && mb_strtolower( $name, 'UTF-8' ) === $wanted;
	}
}

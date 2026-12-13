<?php
/**
 * Product ranking and extreme values.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Abilities\Search;

use Linker\Commerce\Gating\CommerceState;
use Linker\Commerce\Storefront\CanonicalProductFamilies;

/** Rank once per match. No comparison during sorting reads Woo or account data. */
final class Ranking {
	/**
	 * Only an approved cheapest query may compare prices.
	 *
	 * @var CommerceState|null
	 */
	private readonly ?CommerceState $prices;

	/**
	 * Determine whether prices can be compared for this request.
	 *
	 * @param Filters $filters Normalized selection criteria.
	 */
	public function __construct( private readonly Filters $filters ) {
		$state        = 'cheapest' === $filters->extreme ? new CommerceState() : null;
		$this->prices = $state?->visitor_sees_prices() ? $state : null;
	}

	/**
	 * The smallest key wins. Unknown measures and hidden product prices sort
	 * last. When the account has no prices, cheapest uses the smallest measure
	 * for display only and never names a winner.
	 *
	 * @param Candidate $row Qualified product.
	 * @param int       $unknowns Count of unknown applied filters.
	 * @return list<int|float>
	 */
	public function key( Candidate $row, int $unknowns ): array {
		$kind = $this->filters->extreme;
		if ( null === $kind ) {
			return $this->ordinary( $row, $unknowns );
		}
		$value = null !== $this->prices ? $this->visible_price( $row ) : ( $this->measure( $row )['value'] ?? null );
		if ( null === $value ) {
			return array( 1, 0, $row->id );
		}
		return array( 0, 'largest' === $kind ? -$value : $value, $row->id );
	}

	/**
	 * Exact models, evidence and PV proximity first. Outside residential
	 * selection, prefer commercial equipment and family leads over components.
	 *
	 * @param Candidate $row Qualified product.
	 * @param int       $unknowns Count of unknown applied filters.
	 * @return list<int|float>
	 */
	private function ordinary( Candidate $row, int $unknowns ): array {
		$text     = $this->filters->text;
		$exact    = '' !== $text && ( mb_strtolower( $row->sku(), 'UTF-8' ) === $text || mb_strtolower( $row->model(), 'UTF-8' ) === $text );
		$facts    = $row->facts();
		$pv       = $this->filters->pv_kwp;
		$distance = 0.0;
		if ( null !== $pv ) {
			$distance = is_float( $facts->ac_power_kw ) ? abs( $facts->ac_power_kw - $pv ) : PHP_FLOAT_MAX;
		}
		$rank = array( (int) ! $exact, $unknowns, $distance );
		if ( ! $this->filters->home ) {
			$power     = is_float( $facts->ac_power_kw ) ? $facts->ac_power_kw : 0.0;
			$storage   = is_float( $facts->usable_kwh ) ? $facts->usable_kwh : 0.0;
			$inverter  = $row->is_inverter();
			$equipment = $inverter || $row->is_battery();
			$sku       = $row->sku();
			$family    = CanonicalProductFamilies::definition( $sku );
			$rank[]    = (int) ! $equipment;
			$rank[]    = (int) ( $power < 30 && $storage < 50 );
			$rank[]    = (int) ( 'commercial' !== $facts->application );
			$rank[]    = (int) ( null === $family || $sku !== $family['lead_sku'] );
			$rank[]    = (int) ! $inverter;
			$rank[]    = -$power;
			$rank[]    = -$storage;
		}
		$rank[] = $row->id;
		return $rank;
	}

	/**
	 * Summarize the first ranked row, retaining the public no-result reasons.
	 *
	 * @param Candidate|null $winner First row, if there are matches.
	 * @return array<string,mixed>|null
	 */
	public function extreme( ?Candidate $winner ): ?array {
		$kind = $this->filters->extreme;
		if ( null === $kind ) {
			return null;
		}
		if ( 'cheapest' === $kind && null === $this->prices ) {
			return array(
				'kind'    => 'cheapest',
				'applied' => false,
				'reason'  => 'price_hidden',
			);
		}
		$measure = null !== $winner ? $this->measure( $winner ) : null;
		if ( null === $winner || ( 'cheapest' === $kind ? null === $this->visible_price( $winner ) : null === $measure ) ) {
			return array(
				'kind'    => $kind,
				'applied' => false,
				'reason'  => 'none',
			);
		}
		$hit = array(
			'kind'       => $kind,
			'applied'    => true,
			'product_id' => $winner->id,
		);
		if ( null !== $measure ) {
			$hit['field'] = $measure['field'];
			$hit['value'] = $measure['value'];
		}
		if ( 1 === preg_match( '/(?<![\w.])(?=[A-Z0-9.\/-]*[A-Z])[A-Z0-9]+(?:[.,][0-9]+)?(?:[-\/][A-Z0-9]+(?:[.,][0-9]+)?)+(?![\w])/', $winner->title(), $found ) ) {
			$hit['model'] = $found[0];
		}
		return $hit;
	}

	/**
	 * AC power for kW searches, otherwise usable or nominal energy or the low
	 * end of a stated range for battery and kWh searches.
	 *
	 * @param Candidate $row Qualified product.
	 * @return array{field:string,value:float}|null
	 */
	private function measure( Candidate $row ): ?array {
		$facts = $row->facts();
		if ( ! $this->filters->by_energy ) {
			return is_float( $facts->ac_power_kw ) ? array(
				'field' => 'ac_power_kw',
				'value' => $facts->ac_power_kw,
			) : null;
		}
		$energy = $row->energy();
		if ( is_array( $energy ) ) {
			return array(
				'field' => 'kwh',
				'value' => $energy['min'],
			);
		}
		return is_float( $energy ) ? array(
			'field' => is_float( $facts->usable_kwh ) ? 'usable_kwh' : 'nominal_kwh',
			'value' => $energy,
		) : null;
	}

	/**
	 * Access the stored value only after the account and product checks.
	 *
	 * @param Candidate $row Qualified product.
	 */
	private function visible_price( Candidate $row ): ?float {
		$product = $row->product();
		if ( null === $product || ! $this->prices?->shows_price( $product ) ) {
			return null;
		}
		$raw = $product->get_price( 'edit' );
		return is_numeric( $raw ) ? (float) $raw : null;
	}
}

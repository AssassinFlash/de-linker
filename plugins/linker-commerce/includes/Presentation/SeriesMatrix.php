<?php
/**
 * Server-rendered series comparisons.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use Linker\Commerce\Products\CompatibilityIndex;
use Linker\Commerce\Products\Materials;
use Linker\Commerce\Storefront\GridThresholdPairs;
use Linker\Commerce\Storefront\ModelProfile;
use Linker\Commerce\Storefront\ProductGroupIndex;

/** Product details and archive navigation use the same series roster as JSON-LD. */
final class SeriesMatrix {
	/**
	 * Compare every model in the displayed series.
	 *
	 * @param int $id Current model.
	 */
	public static function product( int $id ): string {
		$index   = ProductGroupIndex::current();
		$members = $index->members_for( $id );
		if ( count( $members ) < 2 ) {
			return '';
		}
		$manifest = CompatibilityIndex::manifest();
		$rows     = array();
		foreach ( $members as $member ) {
			$rating          = $index->rating( $member );
			$rows[ $member ] = array(
				'model' => $rating['model'],
				'cells' => ModelProfile::cells( $member, $rating, $manifest ),
			);
		}
		return self::comparison( $id, $index->rating( $id )['series'], $rows, Materials::is_de() );
	}

	/**
	 * Compare like equipment within the canonical series roster.
	 *
	 * @param int                                                       $id Current localized product.
	 * @param string                                                    $series Canonical series name.
	 * @param array<int,array{model:string,cells:array<string,string>}> $models Published model facts in rating order.
	 * @param bool                                                      $de German page.
	 */
	private static function comparison( int $id, string $series, array $models, bool $de ): string {
		$groups = array();
		foreach ( $models as $member => $row ) {
			$group                       = self::subheading( $series, $row['model'], $de );
			$groups[ $group ][ $member ] = $row;
		}
		$title = $de ? 'Modelle dieser Serie im Vergleich' : 'Compare models in this series';
		$html  = '';
		foreach ( $groups as $heading => $rows ) {
			$cells   = array_column( $rows, 'cells' );
			$columns = array_keys( array_merge( ...$cells ) );
			foreach ( array( $de ? 'Phasen' : 'Phases', $de ? 'Modulspannung' : 'Module voltage' ) as $optional ) {
				if ( count( array_column( $cells, $optional ) ) < count( $cells ) ) {
					$columns = array_diff( $columns, array( $optional ) );
				}
			}
			$body = '';
			foreach ( $rows as $member => $row ) {
				$current = $member === $id;
				$model   = esc_html( $row['model'] );
				$body   .= '<tr' . ( $current ? ' class="is-current" aria-current="page"' : '' ) . '><th scope="row">' . ( $current ? $model : '<a href="' . esc_url( (string) get_permalink( $member ) ) . '">' . $model . '</a>' ) . '</th>';
				foreach ( $columns as $column ) {
					$body .= '<td data-label="' . esc_attr( $column ) . '">' . esc_html( $row['cells'][ $column ] ?? '—' ) . '</td>';
				}
				$body .= '</tr>';
			}
			if ( '' !== $heading ) {
				$html .= '<h3 class="lk-series-matrix-subhead">' . esc_html( $heading ) . '</h3>';
			}
			$html .= self::grid( '' !== $heading ? $heading : $title, array_merge( array( $de ? 'Modell' : 'Model' ), $columns ), $body );
		}
		return self::table( $title, $html );
	}

	/**
	 * Distinguish assemblies from their components within a mixed product series.
	 *
	 * @param string $series Canonical series name.
	 * @param string $model  Model in the series.
	 * @param bool   $de     German page.
	 */
	private static function subheading( string $series, string $model, bool $de ): string {
		$labels = match ( $series ) {
			'SAJ CHS2 / CB2' => ( str_starts_with( $model, 'CHS2-' ) ? array( 'All-in-One Systems', 'Komplettsysteme' ) : array( 'Battery Cabinets', 'Batterieschränke' ) ),
			'SAJ BU2 / BC2'  => ( str_starts_with( $model, 'BU2-' ) ? array( 'LFP Battery', 'LFP-Speicher' ) : array( 'Battery Controller', 'Batteriesteuerung' ) ),
			'SAJ B2 / BU3'   => ( str_starts_with( $model, 'B2-' ) ? array( 'B2-HV1 High-Voltage Stacks', 'B2-HV1 Hochvolt-Stapel' ) : array( 'DC/DC-Optimized Module', 'DC/DC-optimiertes Modul' ) ),
			default          => array( '', '' ),
		};
		return $labels[ (int) $de ];
	}

	/** Series and representative models in the current term archive. */
	public static function archive(): string {
		$groups = ProductGroupIndex::archive_groups();
		if ( ! $groups ) {
			return '';
		}
		$index  = ProductGroupIndex::current();
		$de     = Materials::is_de();
		$html   = '';
		$labels = $de ? array( 'Serie', 'Anzahl', 'Auslegung', 'Modelle' ) : array( 'Series', 'Count', 'Ratings', 'Models' );
		foreach ( $groups as $group ) {
			$members = $index->members_for( $group );
			$ranges  = array();
			$phases  = array();
			$voltage = array();
			$links   = array();
			foreach ( $members as $pos => $id ) {
				$r = $index->rating( $id );
				foreach ( array(
					'ac_power_kw' => 'kW',
					'nominal_kwh' => 'kWh',
				) as $key => $unit ) {
					if ( is_numeric( $r[ $key ] ) ) {
						$ranges[ $unit ][] = $r[ $key ];
					}
				}
				if ( is_int( $r['phase'] ) ) {
					$phases[ $r['phase'] ] = $r['phase'] . ( $de ? '-phasig' : '-phase' );
				}
				$band = ModelProfile::battery_voltage( $r['figures'] );
				if ( '' !== $band ) {
					$voltage[ (string) $band ] = Materials::de_number( str_replace( '~', '–', (string) $band ) );
				}
				if ( 0 === $pos || '' !== GridThresholdPairs::badge( (string) get_post_meta( $r['product_id'], '_sku', true ), Materials::locale() ) ) {
					$links[] = '<a href="' . esc_url( (string) get_permalink( $id ) ) . '">' . esc_html( $r['model'] ) . '</a>';
				}
			}
			$span = array();
			foreach ( $ranges as $unit => $values ) {
				$span[] = Materials::de_number( implode( '–', array_unique( array( min( $values ), max( $values ) ) ) ) ) . ' ' . $unit;
			}
			$ratings = array_map( 'esc_html', array_merge( $span, array_values( $phases ) ) );
			foreach ( $voltage as $band ) {
				if ( str_contains( $band, '/' ) ) {
					$chips = array();
					foreach ( explode( '/', $band ) as $range ) {
						$chips[] = '<span class="lk-volt-chip">' . esc_html( trim( $range ) . ' V' ) . '</span>';
					}
					$ratings[] = '<span class="lk-volt-chips">' . implode( ' ', $chips ) . '</span>';
				} else {
					$ratings[] = esc_html( $band . ' V' );
				}
			}
			$html .= '<tr><th scope="row">' . esc_html( $index->rating( $group )['series'] ) . '</th><td data-label="' . esc_attr( $labels[1] ) . '">' . count( $members ) . '</td><td data-label="' . esc_attr( $labels[2] ) . '">' . ( $ratings ? implode( ' · ', $ratings ) : '—' ) . '</td><td data-label="' . esc_attr( $labels[3] ) . '"><span class="lk-series-model-chips">' . implode( ' ', $links ) . '</span></td></tr>';
		}
		$title = $de ? 'Modellserien im Vergleich' : 'Compare model series';
		return self::table( $title, self::grid( $title, $labels, $html ), false );
	}

	/**
	 * Render one comparison section containing its scrollable grids.
	 *
	 * @param string $title Section heading.
	 * @param string $grids Rendered comparison grids.
	 * @param bool   $standalone Use the shared outer container on a product page.
	 */
	private static function table( string $title, string $grids, bool $standalone = true ): string {
		return '<section class="lk-series-matrix pdp-block' . ( $standalone ? ' sf-container' : '' ) . '"><h2 class="pdp-section-title">' . esc_html( $title ) . '</h2>' . $grids . '</section>';
	}

	/**
	 * Render a scrollable table with accessible headings.
	 *
	 * @param string   $title Section title.
	 * @param string[] $labels Column headings.
	 * @param string   $rows Escaped table rows.
	 */
	private static function grid( string $title, array $labels, string $rows ): string {
		$html = '<div class="lk-series-matrix-scroll" tabindex="0" role="region" aria-label="' . esc_attr( $title ) . '"><table class="lk-series-matrix-table"><thead><tr>';
		foreach ( $labels as $label ) {
			$html .= '<th scope="col">' . esc_html( $label ) . '</th>';
		}
		return $html . '</tr></thead><tbody>' . $rows . '</tbody></table></div>';
	}

	/**
	 * Highlight the displayed model’s key selection facts.
	 *
	 * @param int $id Displayed product.
	 */
	public static function intro( int $id ): string {
		$index  = ProductGroupIndex::current();
		$rating = $index->rating( $id );
		if ( ! $rating ) {
			return '';
		}
		$cells = ModelProfile::cells( $id, $rating, CompatibilityIndex::manifest() );
		if ( ! $cells ) {
			return '';
		}
		$de   = Materials::is_de();
		$keys = $de ? array( 'AC-Grenzwert', 'AC-Nennleistung', 'Max. PV-Leistung', 'Nutzbare Energie', 'Nennenergie', 'MPPT', 'Batteriespannung', 'Passende Wechselrichter', 'Passende Speicher', 'Netznorm' ) : array( 'AC limit', 'Rated AC output', 'Max PV input', 'Usable energy', 'Nominal energy', 'MPPT', 'Battery voltage', 'Matched inverters', 'Matched batteries', 'Grid standard' );
		if ( in_array( $rating['device_class'], array( 'home-storage', 'battery-systems' ), true ) ) {
			$members  = $index->members_for( $id );
			$position = array_search( $id, $members, true );
			$label    = $de ? 'Position in der Serie' : 'Position in series';
			if ( false !== $position && count( $members ) > 1 ) {
				$cells[ $label ] = sprintf( $de ? '%1$d von %2$d · %3$s' : '%1$d of %2$d · %3$s', $position + 1, count( $members ), $rating['series'] );
			}
			$keys = $de
				? array( 'Nutzbare Energie', 'Batteriespannung', 'Schutzart', 'Modulspannung', 'Passende Wechselrichter', $label, 'Nennenergie' )
				: array( 'Usable energy', 'Battery voltage', 'Protection', 'Module voltage', 'Matched inverters', $label, 'Nominal energy' );
		}
		$html = '<dl class="pdp-intro-facts" aria-label="' . ( $de ? 'Modell-Eckdaten' : 'Key model figures' ) . '">';
		foreach ( array_slice( array_intersect_key( array_flip( $keys ), $cells ) + $cells, 0, 5, true ) as $key => $_ ) {
			$html .= '<div class="pdp-intro-fact"><dt>' . esc_html( $key ) . '</dt><dd>' . esc_html( $cells[ $key ] ) . '</dd></div>';
		}
		return $html . '</dl>';
	}
}

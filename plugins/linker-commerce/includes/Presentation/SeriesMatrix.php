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
use Linker\Commerce\Products\ProductLanguage;
use Linker\Commerce\Storefront\CanonicalProductFamilies;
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
				'sku'   => (string) get_post_meta( $rating['product_id'], '_sku', true ),
				'role'  => ModelProfile::comparison_role( $rating ),
				'cells' => ModelProfile::cells( $member, $rating, $manifest ),
			);
		}
		return self::comparison( $id, $index->rating( $id )['series'], $rows, ProductLanguage::is_de() );
	}

	/**
	 * Compare like equipment within the canonical series roster.
	 *
	 * @param int                                                                              $id Current localized product.
	 * @param string                                                                           $series Canonical series name.
	 * @param array<int,array{model:string,sku:string,role:string,cells:array<string,string>}> $models Published model facts in rating order.
	 * @param bool                                                                             $de German page.
	 */
	private static function comparison( int $id, string $series, array $models, bool $de ): string {
		$groups = array();
		foreach ( $models as $member => $row ) {
			$group = self::subheading( $series, $row['model'], $de );
			$groups[ '' !== $group ? $group : $row['role'] ][ $member ] = $row;
		}
		$title = $de ? 'Modelle dieser Serie im Vergleich' : 'Compare models in this series';
		$html  = '';
		foreach ( $groups as $heading => $rows ) {
			if ( count( $groups ) > 1 ) {
				$html .= '<div class="lk-series-role"><h3 class="lk-series-role-label lk-series-matrix-subhead">' . esc_html( $heading ) . '</h3>';
				$html .= self::model_table( $heading, $rows, $id, $de ) . '</div>';
			} else {
				$html .= self::model_table( $title, $rows, $id, $de );
			}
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

	/**
	 * Compare shared figures in columns and keep model-specific figures with their model.
	 *
	 * @param string                                                                           $title Accessible table name.
	 * @param array<int,array{model:string,sku:string,role:string,cells:array<string,string>}> $models Models in rating order.
	 * @param int                                                                              $id Current product.
	 * @param bool                                                                             $de German page.
	 */
	private static function model_table( string $title, array $models, int $id, bool $de ): string {
		$rows   = array_map( static fn( array $model ): array => $model['cells'], $models );
		$shared = array_intersect_key( ...array_values( $rows ) );
		if ( count( $shared ) < 2 ) {
			$specs = array();
			foreach ( array_keys( $rows ) as $member ) {
				$product          = wc_get_product( $member );
				$specs[ $member ] = $product instanceof \WC_Product ? Materials::specs( $product ) : array();
			}
			foreach ( array( 'ip', 'interface', 'dimensions', 'weight' ) as $key ) {
				$column = array_column( $specs, $key );
				if ( count( $column ) !== count( $rows ) ) {
					continue;
				}
				$label            = $column[0]['label'];
				$shared[ $label ] = '';
				foreach ( array_keys( $rows ) as $member ) {
					$rows[ $member ][ $label ] ??= $specs[ $member ][ $key ]['value'];
				}
				if ( count( $shared ) >= 2 ) {
					break;
				}
			}
		}
		$sku_label = $de ? 'Produktnr.' : 'Item no.';
		$html      = '';
		foreach ( $rows as $member => $cells ) {
			$model = ProductThumbnail::render( $member, 'lk-series-chip-thumb', (string) $models[ $member ]['model'] ) . esc_html( $models[ $member ]['model'] );
			$html .= '<tr' . ( $member === $id ? ' class="is-current" aria-current="page"' : '' ) . '><th scope="row">';
			$html .= $member === $id ? $model : '<a href="' . esc_url( (string) get_permalink( $member ) ) . '">' . $model . '</a>';
			$extra = array_diff_key( $cells, $shared );
			if ( $extra ) {
				$html .= '<dl class="lk-series-model-facts">';
				foreach ( $extra as $label => $value ) {
					$html .= '<div><dt>' . esc_html( $label ) . '</dt> <dd>' . self::cell_value( $label, $value ) . '</dd></div>';
				}
				$html .= '</dl>';
			}
			$html .= '</th><td data-label="' . esc_attr( $sku_label ) . '">' . esc_html( $models[ $member ]['sku'] ) . '</td>';
			foreach ( array_keys( $shared ) as $label ) {
				$html .= '<td data-label="' . esc_attr( $label ) . '">' . self::cell_value( $label, $cells[ $label ] ) . '</td>';
			}
			$html .= '</tr>';
		}
		return self::grid( $title, array_merge( array( $de ? 'Modell' : 'Model', $sku_label ), array_keys( $shared ) ), $html );
	}

	/** Series and representative models in the current term archive. */
	public static function archive(): string {
		$groups = ProductGroupIndex::archive_groups();
		if ( ! $groups ) {
			return '';
		}
		$index  = ProductGroupIndex::current();
		$de     = ProductLanguage::is_de();
		$html   = '';
		$labels = $de ? array( 'Serie', 'Anzahl', 'Auslegung', 'Modelle' ) : array( 'Series', 'Count', 'Ratings', 'Models' );
		foreach ( $groups as $group ) {
			$members = $index->members_for( $group );
			$ranges  = array();
			$phases  = array();
			$voltage = array();
			foreach ( $members as $id ) {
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
					$voltage[ (string) $band ] = ProductLanguage::de_number( str_replace( '~', '–', (string) $band ) );
				}
			}
			$lead_id     = CanonicalProductFamilies::lead_id_for( $group );
			$lead_rating = $index->rating( $lead_id ) ? $index->rating( $lead_id ) : $index->rating( $group );
			$links       = array(
				'<a href="' . esc_url( CanonicalProductFamilies::canonical_url( $lead_id ) ) . '">' . ProductThumbnail::render( $lead_id, 'lk-series-chip-thumb', (string) $lead_rating['model'] ) . esc_html( (string) $lead_rating['model'] ) . '</a>',
			);
			$span        = array();
			foreach ( $ranges as $unit => $values ) {
				$span[] = ProductLanguage::de_number( implode( '–', array_unique( array( min( $values ), max( $values ) ) ) ) ) . ' ' . $unit;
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
		$section = $standalone ? '<section id="series-models" class="pdp-block sf-container lk-series-matrix">' : '<section class="lk-series-matrix pdp-block">';
		return $section . '<h2 class="pdp-section-title">' . esc_html( $title ) . '</h2>' . $grids . '</section>';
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
	 * Numeric alternatives sharing an electrical unit. Ratio and wiring labels retain their printed form.
	 *
	 * @param string $label Localized figure label.
	 * @param string $value Localized figure with unit.
	 * @return list<string> Individual values with their shared unit.
	 */
	public static function numeric_options( string $label, string $value ): array {
		if ( substr_count( $value, '/' ) < 2 || preg_match( '/ratio|verhältnis|verdrahtung|wiring/iu', $label )
			|| ! preg_match( '/^(.+?)\s*(kWh|V|A)$/uD', $value, $parts ) ) {
			return array();
		}
		$options = array();
		foreach ( explode( '/', $parts[1] ) as $part ) {
			$number = trim( $part );
			if ( ! preg_match( '/^\d+(?:[.,]\d+)?(?:\s*[-–~]\s*\d+(?:[.,]\d+)?)?$/uD', $number ) ) {
				return array();
			}
			$options[] = $number . ' ' . $parts[2];
		}
		return $options;
	}

	/**
	 * Render a plain value or a set of voltage range badges.
	 *
	 * @param string $label Localized figure label.
	 * @param string $value Localized figure with unit.
	 */
	private static function cell_value( string $label, string $value ): string {
		$ranges = self::numeric_options( $label, $value );
		return $ranges ? self::option_chips( $ranges ) : esc_html( $value );
	}

	/**
	 * Keep each range and unit together inside the cell.
	 *
	 * @param string[] $ranges Voltage ranges with units.
	 * @param bool     $dark Overview style.
	 * @param bool     $interactive Ranges map to published stack sizes.
	 */
	private static function option_chips( array $ranges, bool $dark = false, bool $interactive = false ): string {
		$chips = array();
		foreach ( $ranges as $i => $range ) {
			$chips[] = '<span class="lk-volt-chip' . ( $interactive && 0 === $i ? ' is-active' : '' ) . '"' . ( $interactive ? ' data-tier-index="' . $i . '"' : '' ) . '>' . esc_html( $range ) . '</span>';
		}
		return '<span class="lk-volt-chips' . ( $dark ? ' lk-volt-chips--dark' : '' ) . '">' . implode( ' ', $chips ) . '</span>';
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
		$de   = ProductLanguage::is_de();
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
		$html      = '<dl class="pdp-intro-facts" aria-label="' . ( $de ? 'Modell-Eckdaten' : 'Key model figures' ) . '">';
		$selectors = array();
		foreach ( array_slice( array_intersect_key( array_flip( $keys ), $cells ) + $cells, 0, 5, true ) as $key => $_ ) {
			$value  = $cells[ $key ];
			$ranges = self::numeric_options( $key, $value );
			$output = esc_html( $value );
			if ( $ranges ) {
				$first       = (int) ( $rating['figures']['modules_per_stack_min']['value'] ?? 0 );
				$last        = (int) ( $rating['figures']['modules_per_stack_max']['value'] ?? 0 );
				$interactive = ( $de ? 'Batteriespannung' : 'Battery voltage' ) === $key && $first > 0 && count( $ranges ) === $last - $first + 1;
				$output      = self::option_chips( $ranges, true, $interactive );
				if ( $interactive ) {
					foreach ( $ranges as $i => $range ) {
						$selected    = 0 === $i ? ' class="is-active" aria-pressed="true"' : ' aria-pressed="false"';
						$selectors[] = '<button type="button" data-pdp-tier-btn="' . $i . '"' . $selected . '>' . ( $first + $i ) . '× · ' . esc_html( $range ) . '</button>';
					}
				}
			}
			$html .= '<div class="pdp-intro-fact"><dt>' . esc_html( $key ) . '</dt><dd>' . $output . '</dd></div>';
		}
		$html .= '</dl>';
		if ( ! $selectors ) {
			return '';
		}
		return $html . '<div class="pdp-tier-bar" role="group" aria-label="' . ( $de ? 'Batteriemodule je Stapel' : 'Battery modules per stack' ) . '" hidden>' . implode( ' ', $selectors ) . '</div>';
	}
}

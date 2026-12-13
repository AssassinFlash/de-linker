<?php
/**
 * Localized quantities for product specifications.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Products;

/** Keep displayed units, power classes and qualifiers together. */
final class SpecificationValue {

	/**
	 * Spec keys whose maintained condition prints beside the value.
	 *
	 * `temp` is the long-standing row. The others are the GoodWe BAT-C user
	 * manual's own conditional figures (Australia-only rated charge/discharge,
	 * note 2, pdf p. 83) and its partial certification list (note 5). Leaving
	 * them out prints an unconditional rating; widening the list changes
	 * customer-visible rows on other products and needs its own review.
	 */
	private const QUALIFIED_ROWS = array( 'temp', 'rated_charge_discharge_current_a', 'rated_charge_discharge_power_kw', 'certification' );

	/**
	 * Format one display value using its own units and any manufacturer conditions.
	 *
	 * @param string               $key     The vocabulary key.
	 * @param string               $field   The registry field.
	 * @param array<string, mixed> $fact    The fact row.
	 * @param bool                 $de      Whether the page is German.
	 * @param array<string,string> $translations Product-specific translations.
	 * @return array{value: string, german: bool, label_key: string, unit: string}
	 */
	public static function format( string $key, string $field, array $fact, bool $de, array $translations ): array {
		$value  = \trim( (string) ( $fact['value'] ?? '' ) );
		$german = false;
		if ( $de && \trim( (string) ( $fact['value_de'] ?? '' ) ) !== '' ) {
			$value  = \trim( (string) $fact['value_de'] );
			$german = true;
		} elseif ( $de ) {
			$twin   = $translations[ $value ] ?? $value;
			$german = $twin !== $value;
			$value  = $twin;
		}
		if ( 'phase' === $key ) {
			$value = self::phase_words( $value, $de );
		}
		$raw_unit = (string) ( $fact['unit'] ?? '' );
		$unit     = self::unit_label( $raw_unit, $de );
		$split    = self::unit_split( $unit );
		$unit     = $split[0];
		$note     = $split[1];
		if ( '' !== $note ) {
			$value = \trim( (string) \preg_replace( '/\s*[*\x{2020}\x{2021}]+\s*$/u', '', $value ) );
		}
		$value     = self::value_with_unit( $value, $unit );
		$label_key = $key;
		$base_unit = self::unit_split( $raw_unit )[0];
		$power_row = self::is_power_field( $field . ' ' . (string) ( $fact['label'] ?? '' ), $base_unit );
		$value     = self::customer_power( $value, $power_row, $german, $de );
		if ( '' !== $note ) {
			$note = self::customer_power( $note, $power_row, $german, $de );
		}
		if ( 'ac_power' === $key && 'VA' === $power_row ) {
			$label_key = 'ac_apparent_power';
		}
		if ( 'ac_output_kw_max' === $key && 'VA' === $power_row ) {
			$label_key = 'ac_apparent_power_max';
		}
		if ( '' !== $note ) {
			$value .= ' (' . $note . ')';
		}
		// A maintained condition belongs beside the value it limits. The set is
		// explicit because every key with a qualifier would otherwise change a
		// customer-visible row at once: 36 rows across 24 other products carry
		// conditions that were never reviewed for the page. `temp` keeps its
		// long-standing behaviour; the BAT-C rows are the manual's own
		// Australia-only rating (note 2) and its partial certification list.
		if ( \in_array( $key, self::QUALIFIED_ROWS, true ) && \is_array( $fact['qualifier'] ?? null ) ) {
			$qualifier = \trim( (string) ( $fact['qualifier'][ $de ? 'de' : 'en' ] ?? '' ) );
			if ( '' !== $qualifier ) {
				$value .= ' (' . $qualifier . ')';
			}
		}
		return array(
			'value'     => $value,
			'german'    => $german,
			'label_key' => $label_key,
			'unit'      => $base_unit,
		);
	}

	/**
	 * The phase count as words in the page's language.
	 *
	 * @param string $value The value.
	 * @param bool   $de Whether the page is German.
	 */
	private static function phase_words( string $value, bool $de ): string {
		$map = array(
			'1'            => $de ? '1-phasig' : '1-phase',
			'3'            => $de ? '3-phasig' : '3-phase',
			'one'          => $de ? '1-phasig' : '1-phase',
			'three'        => $de ? '3-phasig' : '3-phase',
			'single'       => $de ? '1-phasig' : '1-phase',
			'three_phase'  => $de ? '3-phasig' : '3-phase',
			'three phase'  => $de ? 'Dreiphasig' : 'Three-phase',
			'single phase' => $de ? 'Einphasig' : 'Single-phase',
			'three-phase'  => $de ? 'Dreiphasig' : 'Three-phase',
			'single-phase' => $de ? 'Einphasig' : 'Single-phase',
		);
		$key = \strtolower( \trim( $value ) );
		return $map[ $key ] ?? $value;
	}

	/**
	 * The unit as printed: symbol units untouched, word units German on German
	 * pages, label-like units dropped (tv_b2b_material_unit_label).
	 *
	 * @param string $unit The unit.
	 * @param bool   $german Whether the page is German.
	 */
	private static function unit_label( string $unit, bool $german ): string {
		$unit = \trim( $unit );
		$bare = \trim( $unit, " \t\n\r\0\x0B\xC2\xA0" );
		if ( '' === $bare || \in_array( \strtolower( $bare ), array( '-', '--', "\u{2013}", "\u{2014}", 'n/a', 'na', 'none' ), true ) ) {
			return '';
		}
		$key = \strtolower( $bare );
		if ( \in_array( $key, array( 'count', 'counts', 'class', 'classes', 'nos', 'no.', 'qty' ), true ) ) {
			return '';
		}
		if ( ! $german ) {
			return $unit;
		}
		// The HS3 registry's W, VA and A notes qualify the Ireland variant;
		// localize their words while retaining the source marker and quantity.
		if ( \preg_match( '/^(W|VA|A @230Vac) \(footnote (\*{1,2}): (\d+(?:\.\d+)? (?:W|VA|A)) for Ireland variant\)$/D', $bare, $note ) ) {
			return $note[1] . ' (Fußnote ' . $note[2] . ': ' . $note[3] . ' für die Irland-Variante)';
		}
		$words = array(
			'kg, inverter only'         => 'kg (nur Wechselrichter)',
			'mm (h*w*d), inverter only' => 'mm (H×B×T, nur Wechselrichter)',
			'mm (w*d*h, w/o inverter)'  => 'mm (B×T×H, ohne Wechselrichter)',
			'phase'                     => '',
			'phases'                    => '',
			'year'                      => 'Jahr',
			'years'                     => 'Jahre',
			'month'                     => 'Monat',
			'months'                    => 'Monate',
			'pack'                      => 'Pack',
			'packs'                     => 'Packs',
			'pc'                        => 'Stück',
			'pcs'                       => 'Stück',
			'piece'                     => 'Stück',
			'pieces'                    => 'Stück',
			'module'                    => 'Modul',
			'modules'                   => 'Module',
			'cycle'                     => 'Zyklus',
			'cycles'                    => 'Zyklen',
			'device'                    => 'Gerät',
			'devices'                   => 'Geräte',
			'inverter'                  => 'Wechselrichter',
			'inverters'                 => 'Wechselrichter',
			'tower'                     => 'Turm',
			'towers'                    => 'Türme',
			'unit'                      => 'Einheit',
			'units'                     => 'Einheiten',
			'set'                       => 'Satz',
			'sets'                      => 'Sätze',
			'string'                    => 'Strang',
			'strings'                   => 'Stränge',
			'group'                     => 'Gruppe',
			'groups'                    => 'Gruppen',
			'cell'                      => 'Zelle',
			'cells'                     => 'Zellen',
			'ton'                       => 'Tonne',
			'tons'                      => 'Tonnen',
			'tonne'                     => 'Tonne',
			'tonnes'                    => 'Tonnen',
			'rack'                      => 'Rack',
			'racks'                     => 'Racks',
			'channel'                   => 'Kanal',
			'channels'                  => 'Kanäle',
			'port'                      => 'Port',
			'ports'                     => 'Ports',
			'phase(s)'                  => '',
		);
		return \array_key_exists( $key, $words ) ? $words[ $key ] : $unit;
	}

	/**
	 * A unit split into its symbol and its qualifier note.
	 *
	 * @return array{0: string, 1: string}
	 * @param string $unit The unit.
	 */
	private static function unit_split( string $unit ): array {
		$unit = \trim( $unit );
		if ( '' === $unit ) {
			return array( '', '' );
		}
		if ( \preg_match( '/^([^([]+)\s*[(\[]([^)\]]+)[)\]]\s*$/', $unit, $m ) ) {
			return array( \trim( $m[1] ), \trim( $m[2] ) );
		}
		return array( $unit, '' );
	}

	/**
	 * Print the multiplication sign between numeric dimensions or fastener sizes.
	 *
	 * @param string $text Published display value.
	 */
	public static function normalize_dimensions( string $text ): string {
		return (string) preg_replace( '/(?<=\d)\s*\*\s*(?=\d)/u', ' × ', $text );
	}

	/**
	 * The value with its unit joined as the live formatter joins them
	 * (tv_b2b_material_value_with_unit).
	 *
	 * @param string $value The value.
	 * @param string $unit The unit.
	 */
	public static function value_with_unit( string $value, string $unit ): string {
		$value = self::normalize_dimensions( \trim( $value ) );
		$unit  = \trim( $unit );
		if ( '' === $value || '' === $unit ) {
			return $value;
		}
		$lead_pattern = '/^([<>≤≥~±+-]?\s*\d[\d.,]*(?:\s*(?:[-–~]|to|bis)\s*[+-]?\d[\d.,]*)?)(\s+(?:for|für)\s.+|\s*\([^()]*\))$/u';
		if ( \strpos( $value, ' / ' ) === false && \strpos( $value, '; ' ) === false && \preg_match( $lead_pattern, $value, $lead ) ) {
			return $lead[1] . ' ' . $unit . ' ' . \trim( $lead[2] );
		}
		$symbol     = \explode( ' ', $unit, 2 )[0];
		$kilo_class = (bool) \preg_match( '/^(?:W|Wp|VA)$/', $symbol )
			&& (bool) \preg_match( '/(?<![A-Za-z])[kM]' . \preg_quote( $symbol, '/' ) . '(?![A-Za-z])/u', $value );
		if ( $kilo_class
			|| \preg_match( '/(?<![A-Za-z])' . \preg_quote( $symbol, '/' ) . '(?![A-Za-z])/u', $value )
			|| ( \strlen( $symbol ) > 2 && \stripos( $value, $symbol ) !== false )
			|| ( '°C' === $symbol && \strpos( $value, '℃' ) !== false ) ) {
			$rest = \trim( \substr( $unit, \strlen( $symbol ) ) );
			return '' !== $rest ? $value . ' ' . $rest : $value;
		}
		$parts = \preg_split( '/;\s+/u', $value );
		if ( \is_array( $parts ) && \count( $parts ) > 1 ) {
			$figures = true;
			foreach ( $parts as $part ) {
				if ( ! \preg_match( '/\d$/u', \trim( $part ) ) && ! \preg_match( $lead_pattern, \trim( $part ) ) ) {
					$figures = false;
					break;
				}
			}
			if ( $figures ) {
				return \implode( '; ', \array_map( static fn( $part ): string => self::value_with_unit( $part, $unit ), $parts ) );
			}
		}
		if ( ! \preg_match( '/^(?:mm|cm|m|M)(?![A-Za-z])/u', $unit )
			&& \preg_match( '/^(\d+(?:[.,]\d+)?)\s*[×x*]\s*(\d+(?:[.,]\d+)?)$/u', $value, $times ) ) {
			return (float) \str_replace( ',', '.', $times[1] ) >= (float) \str_replace( ',', '.', $times[2] )
				? $times[1] . ' ' . $unit . ' × ' . $times[2]
				: $times[1] . ' × ' . $times[2] . ' ' . $unit;
		}
		$items = \preg_split( '/,\s+/u', $value );
		if ( \is_array( $items ) && \count( $items ) > 1 ) {
			foreach ( $items as $item ) {
				if ( ! \preg_match( '/^(?:\p{L}[^:,]*:\s*)?\d+(?:[.,]\d+)?(?:\/\d+(?:[.,]\d+)?)*$/u', \trim( $item ) ) ) {
					return $value . ' ' . $unit;
				}
			}
			return \implode( ', ', \array_map( static fn( $item ): string => \trim( $item ) . ' ' . $unit, $items ) );
		}
		return $value . ' ' . $unit;
	}

	/**
	 * A power row's unit family, false when the row is not power
	 * (tv_woo_b2b_is_power_field).
	 *
	 * @return string|false
	 * @param string $name The field or unit name.
	 * @param string $unit The unit.
	 */
	private static function is_power_field( string $name, string $unit ): string|false {
		$unit = \trim( $unit );
		if ( '' !== $unit && \preg_match( '/^(?:W|kW|MW|Wp|kWp|VA|kVA|MVA|Watts?)$/i', $unit ) ) {
			$family = \strtoupper( (string) \preg_replace( '/^k/i', '', $unit ) );
			return 'WATTS' === $family ? 'W' : $family;
		}
		$name = \strtolower( \trim( $name ) );
		if ( ! \preg_match( '/power|leistung|watt|\bk?va\b|\bk?wp\b|\bk?w\b|_k?w(?:_|$)|_k?wp(?:_|$)|_k?va(?:_|$)/', $name ) ) {
			return false;
		}
		if ( \preg_match( '/\bk?va\b|_k?va(?:_|$)|apparent|schein/', $name ) ) {
			return 'VA';
		}
		if ( \preg_match( '/\bk?wp\b|_k?wp(?:_|$)/', $name ) ) {
			return 'Wp';
		}
		return 'W';
	}

	/**
	 * A power figure in its kilowatt class, as the customer-facing printer
	 * writes it (tv_woo_b2b_customer_power).
	 *
	 * @param string       $value The value.
	 * @param string|false $bare_unit The unit without its qualifier.
	 * @param bool         $localise Whether to localise the number.
	 * @param bool         $de Whether the page is German.
	 */
	private static function customer_power( string $value, string|false $bare_unit, bool $localise, bool $de ): string {
		if ( '' === $value ) {
			return $value;
		}
		if ( \is_string( $bare_unit ) && '' !== $bare_unit && \preg_match( '/^\s*(\d{4,6})\s*$/', $value, $bare ) ) {
			$shown = self::power_class( (int) $bare[1], $bare_unit, $localise, $de );
			if ( null !== $shown ) {
				return $shown;
			}
		}
		return (string) \preg_replace_callback(
			'/(?<![A-Za-z0-9.])(\d{1,2}[.,]\d{3}|\d{4,6})\s*(kWp|kVA|kW|Wp|VA|Watts?|W)(?![A-Za-z0-9])/u',
			static function ( $m ) use ( $localise, $de ) {
				$raw = \str_replace( array( ',', '.' ), '', $m[1] );
				if ( '' === $raw || ! \ctype_digit( $raw ) ) {
					return $m[0];
				}
				$shown = self::power_class( (int) $raw, $m[2], $localise, $de );
				return null !== $shown ? $shown : $m[0];
			},
			$value
		);
	}

	/**
	 * One power figure in its kilowatt class name (tv_woo_b2b_customer_power_class).
	 *
	 * @param int    $watts The power in watts.
	 * @param string $unit The unit.
	 * @param bool   $localise Whether to localise the number.
	 * @param bool   $de Whether the page is German.
	 */
	private static function power_class( int $watts, string $unit, bool $localise, bool $de ): ?string {
		if ( $watts < 1000 ) {
			return null;
		}
		$kilo   = $watts / 1000.0;
		$symbol = \strtoupper( (string) \preg_replace( '/^k/i', '', $unit ) );
		$symbol = 'WATTS' === $symbol ? 'W' : $symbol;
		if ( ! \in_array( $symbol, array( 'W', 'VA', 'WP' ), true ) ) {
			return null;
		}
		$label = 'WP' === $symbol ? 'kWp' : ( 'VA' === $symbol ? 'kVA' : 'kW' );
		// The live cards keep the figure's own precision: 5750 W prints
		// "5.75 kW", 29999 W "29.999 kW" (measured on the live catalogue's
		// GW29.999K-ETA-G20 and OCEAN 2 HD-P1-5K75 cards 2026-10-12); the
		// separator is the page's, the trailing zeros are dropped.
		$printed = \rtrim( \rtrim( \number_format( $kilo, 3, '.', '' ), '0' ), '.' );
		if ( $de && $localise ) {
			$printed = \str_replace( '.', ',', $printed );
		}
		return $printed . ' ' . $label;
	}
}

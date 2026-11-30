<?php
/**
 * Publish or restore the cited Woo figures used by the series matrices.
 *
 * @package Linker\Migrate
 */

namespace Linker\Commerce\Migrate\Sf02\Figures;

use Linker\Commerce\Products\Publication;
use Linker\Commerce\Products\Publication\EvidenceBindings;
use Linker\Commerce\Products\SelectionFacts;
use RuntimeException;

/**
 * OEM table cells keyed by their canonical Woo product ID.
 *
 * @return array<int,array<string,array<string,mixed>>>
 */
function reviewed(): array {
	$uploads = rtrim( wp_get_upload_dir()['baseurl'], '/' ) . '/2026/';
	$rows    = array();
	$add     = static function ( string $file, int $page, string $key, string $unit, array $values ) use ( &$rows, $uploads ): void {
		foreach ( $values as $id => $value ) {
			$row = array(
				'value'    => is_array( $value ) ? $value[0] : (string) $value,
				'unit'     => $unit,
				'citation' => array(
					'url'  => $uploads . $file,
					'page' => $page,
				),
			);
			if ( is_array( $value ) ) {
				$row['value_de'] = $value[1];
			}
			$rows[ $id ][ $key ] = $row;
		}
	};

	$b2      = '09/B2-5-25K-HV1HV5-datasheet-EN-BEU.pdf';
	$modules = array(
		1832 => 1,
		2067 => 2,
		2068 => 3,
		2069 => 4,
		2070 => 5,
	);
	$b2_ids  = array_keys( $modules );
	$add( $b2, 2, 'modules_per_stack_min', 'modules', $modules );
	$add( $b2, 2, 'modules_per_stack_max', 'modules', $modules );
	$add( $b2, 2, 'ip_rating', '', array_fill_keys( $b2_ids, 'IP65' ) );
	$add( $b2, 2, 'module_voltage_range_v', 'V', array_fill_keys( $b2_ids, '89.6-115.2' ) );
	$add(
		$b2,
		2,
		'system_operating_voltage_range_v',
		'V',
		array(
			1832 => '89.6-115.2',
			2067 => '179.2-230.4',
			2068 => '268.8-345.6',
			2069 => '358.4-460.8',
			2070 => '448-576.0',
		)
	);

	$bat_c = '07/delinker-goodwe_batc208-datasheet.pdf';
	$add( $bat_c, 2, 'operating_voltage_range_v', 'V', array( 1957 => '700 ~ 1000' ) );
	$add( $bat_c, 2, 'ip_rating', '', array( 1957 => 'IP55' ) );

	$esa     = '09/GW_ESA-5-30kW_Datasheet-EN.pdf';
	$new_eta = array( 6512, 6513, 6514, 6515, 6516, 6517, 6518 );
	$bat_d   = array( 6519, 6520, 6521, 6522 );
	$add( $esa, 1, 'system_energy_kwh_range', 'kWh', array_fill_keys( array_merge( $new_eta, $bat_d ), '5-108' ) );
	$add( $esa, 2, 'ip_rating', '', array_fill_keys( $new_eta, 'IP66' ) );
	$add( $esa, 3, 'ip_rating', '', array_fill_keys( $bat_d, 'IP66' ) );
	$add(
		$esa,
		2,
		'max_apparent_power_kva',
		'kVA',
		array(
			6512 => 5,
			6513 => 6,
			3583 => 8,
			6514 => '9.999',
			3556 => 10,
			3584 => 12,
			3585 => 15,
			6515 => 20,
			6516 => 25,
			6517 => '29.999',
			6518 => 30,
		)
	);

	$etr       = '09/GW_ETR_Datasheet_EMEA-EN_V1.1.pdf';
	$etr_power = array(
		6507 => 88,
		6508 => '99.99',
		6509 => 110,
		6510 => 121,
		6511 => '124.99',
		3595 => '137.5',
	);
	$add( $etr, 3, 'ip_rating', '', array_fill_keys( array_keys( $etr_power ), 'IP66' ) );
	$add( $etr, 2, 'max_apparent_power_kva', 'kVA', $etr_power );

	$et = '09/GW_ET-75-100kW_Datasheet-EN-20260708-V2.1.pdf';
	$add( $et, 2, 'ip_rating', '', array( 6506 => 'IP66' ) );
	$add(
		$et,
		2,
		'max_apparent_power_kva',
		'kVA',
		array(
			6506 => 75,
			1946 => 88,
			1947 => '99.99',
			1948 => 110,
		)
	);

	$h2 = '09/H2-10-30K-T2T3-datasheet-EN-BEU.pdf';
	$add(
		$h2,
		1,
		'max_apparent_power_kva',
		'kVA',
		array(
			4107 => 11,
			4108 => '13.2',
			2063 => '16.5',
			2064 => 22,
		)
	);
	$add( $h2, 1, 'certification', '', array_fill_keys( array( 4107, 4108, 2063, 2064, 1179, 1181 ), 'EN 50549, VDE-AR-N 4105' ) );
	$add( '10/SAJ_CHS2_30-50K_Datasheet_EN-BEU.pdf', 1, 'max_apparent_power_kva', 'kVA', array( 1961 => 55 ) );

	$ez = '10/GW_EzManager3000_Datasheet_EMEA-EN_V1.1.pdf';
	$add( $ez, 1, 'ip_rating', '', array( 2415 => 'IP20' ) );
	$add( $ez, 1, 'power_supply', '', array( 2415 => '100 ~ 240 V, 50/60 Hz' ) );
	$add( $ez, 1, 'output_interface', '', array( 2415 => 'RS485 × 4, LAN, Wi-Fi, Bluetooth 5.2, CAN' ) );
	$add( $ez, 1, 'protocol', '', array( 2415 => 'Modbus-TCP, Modbus-RTU' ) );
	$sec = '09/GW_SEC3000C_Datasheet_EMEA-EN.pdf';
	$add( $sec, 1, 'output_interface', '', array( 2409 => 'RS485 × 4, 2 × RJ45 Ethernet, 4G (optional)' ) );
	$add( $sec, 1, 'protocol', '', array( 2409 => 'Modbus' ) );

	$meters = array(
		2394 => '07/goodwe_gm330_datasheet_en-1.pdf',
		2397 => '10/GW_GMK330_Datasheet_EMEA-EN_V1.0.pdf',
	);
	foreach ( $meters as $id => $file ) {
		$add( $file, 1, 'ip_rating', '', array( $id => 'IP20' ) );
		$add( $file, 1, 'output_interface', '', array( $id => 'RS485' ) );
		$add( $file, 1, 'accuracy_class', '', array( $id => array( 'Class 0.5', 'Klasse 0,5' ) ) );
		$add( $file, 1, 'supported_grid_types', '', array( $id => '1P2W / 3P3W / 3P4W' ) );
	}
	$add( $meters[2394], 1, 'current_transformer_ratio', '', array( 2394 => array( 'External nA:5A CT', 'Externer Stromwandler nA:5A' ) ) );
	$add( $meters[2397], 1, 'current_transformer_ratio', '', array( 2397 => array( '3 × 120A:40mA CTs', '3 × 120A:40mA Stromwandler' ) ) );

	$ats = '10/SAJ_ATS1_Datasheet_EN-BEU.pdf';
	$add( $ats, 2, 'ip_rating', '', array( 1178 => 'IP54' ) );
	$add( $ats, 2, 'max_current_a', 'A', array( 1178 => 63 ) );
	$add( $ats, 2, 'switching_time_ms', 'ms', array( 1178 => 50 ) );
	ksort( $rows );
	return $rows;
}

/**
 * Read the two native metadata values, distinguishing an absent row from an empty one.
 *
 * @param int $id Canonical Woo product.
 * @return array<string,mixed>
 */
function read_rows( int $id ): array {
	$values = array();
	foreach ( array( SelectionFacts::FIGURES_META_KEY, EvidenceBindings::META_KEY ) as $key ) {
		$values[ $key ] = metadata_exists( 'post', $id, $key ) ? get_post_meta( $id, $key, true ) : null;
	}
	return $values;
}

/**
 * Check a published row, allowing the site's own hostname to differ on a review instance.
 *
 * @param array<string,mixed> $actual Published figure.
 * @param array<string,mixed> $wanted Reviewed figure.
 */
function matches( array $actual, array $wanted ): bool {
	return (string) ( $actual['value'] ?? '' ) === $wanted['value']
		&& (string) ( $actual['unit'] ?? '' ) === $wanted['unit']
		&& ( $actual['citation']['page'] ?? null ) === $wanted['citation']['page']
		&& wp_parse_url( (string) ( $actual['citation']['url'] ?? '' ), PHP_URL_PATH ) === wp_parse_url( $wanted['citation']['url'], PHP_URL_PATH )
		&& ( ! isset( $wanted['value_de'] ) || ( $actual['value_de'] ?? null ) === $wanted['value_de'] );
}

/**
 * Snapshot raw Woo values and compute their exact successors from the public document projection.
 *
 * @return array<int,array<string,mixed>>
 * @throws RuntimeException When a canonical product is missing or figure metadata cannot be decoded.
 */
function snapshot(): array {
	$manifest = Publication::catalog();
	$state    = array();
	foreach ( reviewed() as $id => $fields ) {
		if ( ! Publication::published_in_manifest( $id, $manifest ) || Publication::canonical_id( $id ) !== $id ) {
			throw new RuntimeException( esc_html( "Expected canonical published product $id." ) );
		}
		$before  = read_rows( $id );
		$raw     = $before[ SelectionFacts::FIGURES_META_KEY ];
		$figures = is_string( $raw ) ? json_decode( $raw, true, 512, JSON_THROW_ON_ERROR ) : ( $raw ?? array() );
		if ( ! is_array( $figures ) ) {
			throw new RuntimeException( esc_html( "Unexpected technical figures on product $id." ) );
		}
		$current = Publication::figures_in_manifest( $id, $manifest );
		$desired = $figures;
		foreach ( $fields as $key => $wanted ) {
			if ( ! matches( $current[ $key ] ?? array(), $wanted ) ) {
				$desired[ $key ] = $wanted;
			}
		}
		$after        = ( $desired === $figures ) ? $raw : ( is_array( $raw ) ? $desired : wp_json_encode( $desired, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
		$state[ $id ] = array(
			'before' => $before,
			'after'  => $after,
		);
	}
	return $state;
}

/**
 * Write a native figure or binding row and require the exact stored value.
 *
 * @param int    $id    Canonical product.
 * @param string $key   Postmeta key.
 * @param mixed  $value Stored value; null denotes no row.
 * @throws RuntimeException When a database write does not take effect.
 */
function write_row( int $id, string $key, mixed $value ): void {
	if ( null === $value ) {
		delete_post_meta( $id, $key );
	} else {
		update_post_meta( $id, $key, wp_slash( $value ) );
	}
	if ( ( metadata_exists( 'post', $id, $key ) ? get_post_meta( $id, $key, true ) : null ) !== $value ) {
		throw new RuntimeException( esc_html( "Cannot persist product $id metadata $key." ) );
	}
}

/**
 * Apply reviewed values inside the caller's transaction and verify the public projection.
 *
 * @param array<int,array<string,mixed>> $snapshot Saved batch snapshot.
 * @throws RuntimeException When evidence is unavailable or rows have drifted.
 */
function apply( array $snapshot ): int {
	$changed  = 0;
	$manifest = Publication::catalog();
	foreach ( reviewed() as $id => $fields ) {
		$saved   = $snapshot[ $id ];
		$current = read_rows( $id );
		$key     = SelectionFacts::FIGURES_META_KEY;
		if ( $current !== $saved['before'] && $current[ $key ] !== $saved['after'] ) {
			throw new RuntimeException( esc_html( "Product $id changed since the figure snapshot." ) );
		}
		if ( $current[ $key ] !== $saved['after'] ) {
			write_row( $id, $key, $saved['after'] );
			EvidenceBindings::capture( $id );
			++$changed;
		}
		$published = Publication::figures_in_manifest( $id, $manifest );
		foreach ( $fields as $field => $wanted ) {
			if ( ! matches( $published[ $field ] ?? array(), $wanted ) ) {
				throw new RuntimeException( esc_html( "Unpublished or mismatched product $id figure $field." ) );
			}
		}
	}
	return $changed;
}

/**
 * Restore original figures and their original document bindings in the caller's transaction.
 *
 * @param array<int,array<string,mixed>> $snapshot Saved batch snapshot.
 * @throws RuntimeException When a later edit needs to be preserved.
 */
function restore( array $snapshot ): int {
	$changed = 0;
	foreach ( array_keys( reviewed() ) as $id ) {
		$saved   = $snapshot[ $id ];
		$current = read_rows( $id );
		if ( $current === $saved['before'] ) {
			continue;
		}
		if ( $current[ SelectionFacts::FIGURES_META_KEY ] !== $saved['after'] ) {
			throw new RuntimeException( esc_html( "Product $id changed since the figures were published." ) );
		}
		foreach ( array_keys( $current ) as $key ) {
			$value = $saved['before'][ $key ];
			if ( $current[ $key ] !== $value ) {
				write_row( $id, $key, $value );
			}
		}
		++$changed;
	}
	return $changed;
}

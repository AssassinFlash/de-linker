<?php
/**
 * Bilingual homepage search fields. Run with wp eval-file m24-home-seo-meta.php
 * snapshot, apply <private-snapshot.json> or restore <private-snapshot.json>.
 *
 * @package Linker\Migrate
 */

namespace Linker\Commerce\Migrate\MonitoringM24;

use Linker\Commerce\Mail\NativeTransaction;
use RuntimeException;
use WP_CLI;

const COPY = array(
	13   => array(
		'_seopress_titles_title' => 'C&I BESS 30 kW–5 MWh & LFP Solar Storage B2B | Linker',
		'_seopress_titles_desc'  => 'Matched 30 kW–5 MWh C&I BESS, hybrid inverters & LFP storage (GoodWe, SAJ, Pylontech) from Barleben, Germany: VDE 4105/4110, EnWG § 14a & EPC engineering.',
	),
	6913 => array(
		'_seopress_titles_title' => 'Gewerbespeicher 30 kW–5 MWh & PV-Speicher B2B | Linker',
		'_seopress_titles_desc'  => 'Abgestimmte 30 kW–5 MWh Gewerbespeicher & Dreiphasen-PV (GoodWe, SAJ, Pylontech) aus Barleben: VDE-AR-N 4105/4110, § 14a EnWG & Projektangebot für EPCs.',
	),
);

/**
 * Read each single-value field while preserving the distinction between empty and absent.
 *
 * @return array<int,array<string,array{exists:bool,value:string|null}>>
 * @throws RuntimeException When a field cannot be restored from a single text value.
 */
function current(): array {
	$rows = array();
	foreach ( COPY as $id => $fields ) {
		wp_cache_delete( $id, 'post_meta' );
		foreach ( array_keys( $fields ) as $key ) {
			$values = metadata_exists( 'post', $id, $key ) ? get_post_meta( $id, $key, false ) : array();
			if ( ! is_array( $values ) || count( $values ) > 1 || ( $values && ! is_string( $values[0] ) ) ) {
				throw new RuntimeException( 'Expected a single homepage SEO value.' );
			}
			$rows[ $id ][ $key ] = array(
				'exists' => (bool) $values,
				'value'  => $values[0] ?? null,
			);
		}
	}
	return $rows;
}

/**
 * Read the four original values from this site's private recovery image.
 *
 * @param string $file Snapshot path.
 * @return array<int,array<string,array{exists:bool,value:string|null}>>
 * @throws RuntimeException When the original fields cannot be restored exactly.
 */
function load_snapshot( string $file ): array {
	$bytes = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local private snapshot.
	if ( false === $bytes ) {
		throw new RuntimeException( 'Cannot read the homepage SEO snapshot.' );
	}
	$image = json_decode( $bytes, true, 512, JSON_THROW_ON_ERROR );
	if ( get_option( 'home' ) !== ( $image['site'] ?? null ) ) {
		throw new RuntimeException( 'Snapshot belongs to another site.' );
	}
	$before = array();
	foreach ( COPY as $id => $fields ) {
		foreach ( array_keys( $fields ) as $key ) {
			$row = $image['before'][ $id ][ $key ] ?? null;
			if ( ! is_bool( $row['exists'] ?? null ) || ! array_key_exists( 'value', $row ) ||
				( $row['exists'] ? ! is_string( $row['value'] ) : null !== $row['value'] ) ) {
				throw new RuntimeException( 'Invalid homepage SEO snapshot field.' );
			}
			$before[ $id ][ $key ] = array(
				'exists' => $row['exists'],
				'value'  => $row['value'],
			);
		}
	}
	return $before;
}

/**
 * Run a homepage metadata command and return its WP-CLI response.
 *
 * @param string[] $args Mode and optional private snapshot path.
 * @throws RuntimeException When the requested site, homepages or fields differ.
 */
function run( array $args ): string {
	$mode = $args[0] ?? '';
	if ( array( 'snapshot' ) === $args ) {
		$before = array();
	} elseif ( in_array( $mode, array( 'apply', 'restore' ), true ) && 2 === count( $args ) && is_readable( $args[1] ) ) {
		$before = load_snapshot( $args[1] );
	} else {
		throw new RuntimeException( 'Use snapshot, apply <snapshot.json> or restore <snapshot.json>.' );
	}
	try {
		return NativeTransaction::run(
			static function () use ( $mode, $before ): string {
				global $wpdb;
				if ( 2 !== $wpdb->query( "SELECT ID FROM $wpdb->posts WHERE ID IN (13,6913) AND post_type = 'page' AND post_status = 'publish' FOR UPDATE" ) ||
					'page' !== get_option( 'show_on_front' ) || ! isset( COPY[ (int) get_option( 'page_on_front' ) ] ) ||
					6913 !== (int) pll_get_post( 13, 'de' ) || 13 !== (int) pll_get_post( 6913, 'en' ) ) {
					throw new RuntimeException( 'The published bilingual homepage pair has changed.' );
				}
				if ( false === $wpdb->query( "SELECT meta_id FROM $wpdb->postmeta WHERE post_id IN (13,6913) AND meta_key IN ('_seopress_titles_title','_seopress_titles_desc') FOR UPDATE" ) ) {
					throw new RuntimeException( 'Cannot lock the homepage SEO fields.' );
				}
				$now = current();
				if ( 'snapshot' === $mode ) {
					$image = array(
						'site'   => get_option( 'home' ),
						'before' => $now,
					);
					return json_encode( $image, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- The recovery image must encode exactly or fail.
				}
				$published = array();
				foreach ( COPY as $id => $fields ) {
					foreach ( $fields as $key => $value ) {
						$published[ $id ][ $key ] = array(
							'exists' => true,
							'value'  => $value,
						);
					}
				}
				$desired = 'apply' === $mode ? $published : $before;
				if ( $desired === $now ) {
					return 'four fields already current';
				}
				if ( ( 'apply' === $mode ? $before : $published ) !== $now ) {
					throw new RuntimeException( 'Homepage SEO fields have changed since the snapshot.' );
				}
				foreach ( $desired as $id => $fields ) {
					foreach ( $fields as $key => $row ) {
						if ( $now[ $id ][ $key ] === $row ) {
							continue;
						}
						if ( $row['exists'] ) {
							update_post_meta( $id, $key, wp_slash( $row['value'] ) );
						} else {
							delete_post_meta( $id, $key );
						}
					}
				}
				if ( current() !== $desired ) {
					throw new RuntimeException( 'Homepage SEO metadata readback differs.' );
				}
				return 'four fields written and verified';
			}
		);
	} finally {
		foreach ( array_keys( COPY ) as $id ) {
			wp_cache_delete( $id, 'post_meta' );
		}
	}
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	( static function ( array $arguments ): void {
		$result = run( $arguments );
		if ( 'snapshot' === $arguments[0] ) {
			WP_CLI::log( $result );
		} else {
			WP_CLI::success( $arguments[0] . ': ' . $result . '.' );
		}
	} )( $args ?? array() );
}

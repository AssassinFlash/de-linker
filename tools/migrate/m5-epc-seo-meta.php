<?php
/**
 * EPC page SEO metadata. Run with wp eval-file m5-epc-seo-meta.php snapshot,
 * apply <private-snapshot.json>, or restore <private-snapshot.json>.
 *
 * @package Linker\Migrate
 */

namespace Linker\Commerce\Migrate\MonitoringM5;

use Linker\Commerce\Mail\NativeTransaction;
use RuntimeException;
use WP_CLI;

const TARGET = array(
	842  => array(
		'_seopress_titles_title' => array(
			'exists' => true,
			'value'  => 'B2B Commercial & Utility BESS Supply for EPCs | Linker',
		),
		'_seopress_titles_desc'  => array(
			'exists' => true,
			'value'  => 'Matched 30 kW–5 MWh C&I battery cabinets, containerized BESS, VDE-AR-N 4105/4110 compliance and engineering support for European EPCs and developers.',
		),
	),
	6867 => array(
		'_seopress_titles_title' => array(
			'exists' => true,
			'value'  => 'B2B Gewerbe- & Großspeicher (BESS) für EPCs | Linker',
		),
		'_seopress_titles_desc'  => array(
			'exists' => true,
			'value'  => 'Abgestimmte 30 kW–5 MWh Gewerbe- und Großspeicher, Containerspeicher, VDE-AR-N 4105/4110 Konformität und technischer Projektsupport für EPCs in Europa.',
		),
	),
);

/**
 * Verify the published EPC pages and their translation pair in both directions.
 *
 * @throws RuntimeException When either owner changed.
 */
function check_owners(): void {
	foreach ( array(
		842  => 'for-epc',
		6867 => 'fuer-epc',
	) as $id => $slug ) {
		$post = get_post( $id );
		if ( ! $post || 'page' !== $post->post_type || 'publish' !== $post->post_status || $slug !== $post->post_name ) {
			throw new RuntimeException( esc_html( "EPC page $id no longer matches $slug." ) );
		}
	}
	if ( 6867 !== (int) pll_get_post( 842, 'de' ) || 842 !== (int) pll_get_post( 6867, 'en' ) ) {
		throw new RuntimeException( 'The EPC translation pair has changed.' );
	}
}

/**
 * Read the four persisted fields, distinguishing absent and empty values.
 *
 * @return array<int,array<string,array{exists:bool,value:mixed}>>
 */
function current(): array {
	$rows = array();
	foreach ( TARGET as $id => $fields ) {
		wp_cache_delete( $id, 'post_meta' );
		foreach ( array_keys( $fields ) as $key ) {
			$exists              = metadata_exists( 'post', $id, $key );
			$rows[ $id ][ $key ] = array(
				'exists' => $exists,
				'value'  => $exists ? get_post_meta( $id, $key, true ) : null,
			);
		}
	}
	return $rows;
}

/**
 * Load the four fields captured on this site.
 *
 * @param string $file Private snapshot path.
 * @return array<int,array<string,array{exists:bool,value:string|null}>>
 * @throws RuntimeException When the snapshot cannot restore the four fields.
 */
function load_snapshot( string $file ): array {
	$bytes = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local private snapshot.
	if ( false === $bytes ) {
		throw new RuntimeException( 'Cannot read the EPC metadata snapshot.' );
	}
	$image = json_decode( $bytes, true, 512, JSON_THROW_ON_ERROR );
	if ( get_option( 'home' ) !== ( $image['site'] ?? null ) ) {
		throw new RuntimeException( 'Snapshot belongs to another site.' );
	}
	$before = array();
	foreach ( TARGET as $id => $fields ) {
		foreach ( array_keys( $fields ) as $key ) {
			$row = $image['before'][ $id ][ $key ] ?? null;
			if ( ! is_bool( $row['exists'] ?? null ) || ! array_key_exists( 'value', $row ) ||
				( $row['exists'] ? ! is_string( $row['value'] ) : null !== $row['value'] ) ) {
				throw new RuntimeException( esc_html( "Invalid snapshot entry for $id $key." ) );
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
 * Snapshot, apply or restore the EPC page metadata.
 *
 * @param string[] $args WP-CLI mode and optional snapshot path.
 * @throws RuntimeException When the pages, stored fields or readback differ.
 */
function run( array $args ): void {
	global $wpdb;
	$mode = $args[0] ?? '';
	if ( 'snapshot' === $mode && 1 === count( $args ) ) {
		$before = array();
	} elseif ( in_array( $mode, array( 'apply', 'restore' ), true ) && 2 === count( $args ) && is_readable( $args[1] ) ) {
		$before = load_snapshot( $args[1] );
	} else {
		throw new RuntimeException( 'Use snapshot, apply <snapshot.json> or restore <snapshot.json>.' );
	}
	try {
		$result = NativeTransaction::run(
			static function () use ( $wpdb, $mode, $before ): string {
				if ( 2 !== $wpdb->query( "SELECT ID FROM $wpdb->posts WHERE ID IN (842,6867) FOR UPDATE" ) ) {
					throw new RuntimeException( 'Cannot lock the EPC pages.' );
				}
				check_owners();
				if ( false === $wpdb->query( "SELECT meta_id FROM $wpdb->postmeta WHERE post_id IN (842,6867) AND meta_key IN ('_seopress_titles_title','_seopress_titles_desc') FOR UPDATE" ) ) {
					throw new RuntimeException( 'Cannot lock the EPC SEO fields.' );
				}
				$now = current();
				if ( 'snapshot' === $mode ) {
					$snapshot = array(
						'site'   => get_option( 'home' ),
						'before' => $now,
					);
					return json_encode( $snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Emit the private snapshot or fail.
				}
				$restore = 'restore' === $mode;
				$desired = $restore ? $before : TARGET;
				if ( $now === $desired ) {
					return 'four fields already current';
				}
				if ( ( $restore ? TARGET : $before ) !== $now ) {
					throw new RuntimeException( 'EPC SEO fields have changed since the snapshot.' );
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
					throw new RuntimeException( 'EPC SEO metadata readback differs.' );
				}
				return 'four fields written and verified';
			}
		);
	} finally {
		foreach ( array_keys( TARGET ) as $id ) {
			wp_cache_delete( $id, 'post_meta' );
		}
	}
	if ( 'snapshot' === $mode ) {
		WP_CLI::log( $result );
	} else {
		WP_CLI::success( $mode . ': ' . $result . '.' );
	}
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	run( $args ?? array() );
}

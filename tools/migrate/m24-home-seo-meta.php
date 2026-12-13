<?php
/**
 * Bilingual homepage search fields. Run with wp eval-file m24-home-seo-meta.php
 * snapshot, apply <private-snapshot.json> or restore <private-snapshot.json>.
 *
 * @package Linker\Migrate
 */

namespace Linker\Commerce\Migrate\MonitoringM24;

use Linker\Commerce\Mail\{ConnectionFence, NativeTransaction};
use Linker\I18n\Translation\{Fields, HtmlTokenizer, Segmenter, State};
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
 * The public SEO fields and the German baseline used on subsequent English saves.
 *
 * @param int $id Home page ID.
 * @return string[]
 */
function keys( int $id ): array {
	$keys = array_keys( COPY[ $id ] );
	return 6913 === $id ? array_merge( $keys, array( State::UNITS, State::SOURCE_HASH ) ) : $keys;
}

/**
 * Fingerprint the translatable page with the original or reviewed English metadata.
 * Keep the field sequence from Fields, including newly populated or removed SEO fields.
 *
 * @param array<string,string> $english Reviewed SEO replacements, or empty for the persisted page.
 * @throws RuntimeException When the homepage is missing.
 */
function source_hash( array $english ): string {
	$page = get_post( 13 );
	if ( ! $page ) {
		throw new RuntimeException( 'The English homepage is missing.' );
	}
	$fields = new Fields();
	$live   = $fields->of_post( $page );
	$parts  = array();
	foreach ( $live as $key => list( $value ) ) {
		if ( ! str_starts_with( $key, Fields::META ) ) {
			$parts[] = $key . "\0" . $value;
		}
	}
	foreach ( $fields->meta_keys( $page ) as $key ) {
		$field = Fields::META . $key;
		$value = $english[ $key ] ?? $live[ $field ][0] ?? null;
		if ( is_string( $value ) && '' !== trim( $value ) ) {
			$parts[] = $field . "\0" . $value;
		}
	}
	return sha1( implode( "\1", $parts ) );
}

/**
 * Adopt just the two reviewed translations. A pre-existing unsynced page stays unsynced.
 *
 * @param array<int,array<string,array{exists:bool,value:string|null}>> $before Recovery image.
 * @param string                                                        $original_hash Fingerprint of the whole English page when the snapshot was captured.
 * @param string                                                        $reviewed_hash Fingerprint of that same page with the reviewed English wording.
 * @return array<int,array<string,array{exists:bool,value:string|null}>>
 * @throws RuntimeException When German segment data cannot be preserved.
 */
function published( array $before, string $original_hash, string $reviewed_hash ): array {
	$target = $before;
	foreach ( COPY as $id => $fields ) {
		foreach ( $fields as $key => $value ) {
			$target[ $id ][ $key ] = array(
				'exists' => true,
				'value'  => $value,
			);
		}
	}
	$units = json_decode( $before[6913][ State::UNITS ]['value'] ?? '{}', true, 512, JSON_THROW_ON_ERROR );
	if ( ! is_array( $units ) ) {
		throw new RuntimeException( 'Invalid German translation units.' );
	}
	$segmenter = new Segmenter( new HtmlTokenizer() );
	foreach ( COPY[13] as $key => $english ) {
		$units[ Fields::META . $key ] = array(
			'src'      => $segmenter->text( $english )->hashes(),
			'out'      => $segmenter->text( COPY[6913][ $key ] )->hashes(),
			'conflict' => false,
		);
	}
	$target[6913][ State::UNITS ] = array(
		'exists' => true,
		'value'  => json_encode( $units, JSON_THROW_ON_ERROR ), // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Preserve the recoverable JSON or fail.
	);
	if ( $original_hash === $before[6913][ State::SOURCE_HASH ]['value'] ) {
		$target[6913][ State::SOURCE_HASH ]['value'] = $reviewed_hash;
	}
	return $target;
}

/**
 * Read each single-value field while preserving the distinction between empty and absent.
 *
 * @return array<int,array<string,array{exists:bool,value:string|null}>>
 * @throws RuntimeException When a field cannot be restored from a single text value.
 */
function current(): array {
	$rows = array();
	foreach ( array_keys( COPY ) as $id ) {
		wp_cache_delete( $id, 'post_meta' );
		foreach ( keys( $id ) as $key ) {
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
 * Read the original SEO fields and translation baseline from the private recovery image.
 *
 * @param string $file Snapshot path.
 * @return array{before:array<int,array<string,array{exists:bool,value:string|null}>>,after:array<int,array<string,array{exists:bool,value:string|null}>>}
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
	foreach ( array_keys( COPY ) as $id ) {
		foreach ( keys( $id ) as $key ) {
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
	$original_hash = $image['source_hashes']['original'] ?? null;
	$reviewed_hash = $image['source_hashes']['reviewed'] ?? null;
	foreach ( array( $original_hash, $reviewed_hash ) as $hash ) {
		if ( ! is_string( $hash ) || ! preg_match( '/^[0-9a-f]{40}$/D', $hash ) ) {
			throw new RuntimeException( 'Invalid homepage translation fingerprint in snapshot.' );
		}
	}
	return array(
		'before' => $before,
		'after'  => published( $before, $original_hash, $reviewed_hash ),
	);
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
		$images = null;
	} elseif ( in_array( $mode, array( 'apply', 'restore' ), true ) && 2 === count( $args ) && is_readable( $args[1] ) ) {
		$images = load_snapshot( $args[1] );
	} else {
		throw new RuntimeException( 'Use snapshot, apply <snapshot.json> or restore <snapshot.json>.' );
	}
	if ( ConnectionFence::transaction_active() ) {
		throw new RuntimeException( 'The homepage migration needs its own transaction to lock missing metadata.' );
	}
	// The command owns its WP-CLI transaction. Protect missing rows until commit.
	$isolation = static fn( string $sql ): string => 'SET TRANSACTION ISOLATION LEVEL READ COMMITTED' === $sql ? 'SET TRANSACTION ISOLATION LEVEL SERIALIZABLE' : $sql;
	add_filter( 'query', $isolation, PHP_INT_MAX );
	try {
		return NativeTransaction::run(
			static function () use ( $mode, $images ): string {
				global $wpdb;
				if ( 2 !== $wpdb->query( "SELECT ID FROM $wpdb->posts WHERE ID IN (13,6913) AND post_type = 'page' AND post_status = 'publish' FOR UPDATE" ) ||
					'page' !== get_option( 'show_on_front' ) || ! isset( COPY[ (int) get_option( 'page_on_front' ) ] ) ||
					6913 !== (int) pll_get_post( 13, 'de' ) || 13 !== (int) pll_get_post( 6913, 'en' ) ) {
					throw new RuntimeException( 'The published bilingual homepage pair has changed.' );
				}
				if ( false === $wpdb->query( "SELECT meta_id FROM $wpdb->postmeta FORCE INDEX (post_id) WHERE post_id IN (13,6913) FOR UPDATE" ) ) {
					throw new RuntimeException( 'Cannot lock the homepage SEO fields.' );
				}
				$now = current();
				if ( null === $images ) {
					wp_cache_delete( 13, 'posts' );
					$image = array(
						'site'          => get_option( 'home' ),
						'before'        => $now,
						'source_hashes' => array(
							'original' => source_hash( array() ),
							'reviewed' => source_hash( COPY[13] ),
						),
					);
					return json_encode( $image, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- The recovery image must encode exactly or fail.
				}
				$desired = 'apply' === $mode ? $images['after'] : $images['before'];
				if ( $desired === $now ) {
					return 'four fields already current';
				}
				if ( ( 'apply' === $mode ? $images['before'] : $images['after'] ) !== $now ) {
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
		remove_filter( 'query', $isolation, PHP_INT_MAX );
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

<?php
/**
 * Publish or restore the bilingual homepage SEO fields and Pylontech title overrides.
 *
 * @package Linker\Migrate
 */

namespace Linker\Commerce\Migrate\Titles01;

use Linker\Commerce\Mail\NativeTransaction;
use Linker\I18n\{Languages, LinkLocalizer, Twins};
use Linker\I18n\Translation\{Aligner, DeepSeekClient, Fields, HtmlTokenizer, Planner, Rules, Segmenter, State, Translator, Validator};
use Linker\I18n\Woo\Projection;
use RuntimeException;
use WP_CLI;

const PAIRS     = array(
	13   => 6913,
	2003 => 6769,
);
const HOME_COPY = array(
	13   => array(
		'C&I BESS 30 kW–5 MWh & LFP Solar Storage B2B | Linker',
		'Matched 30 kW–5 MWh C&I BESS, hybrid inverters & LFP storage (GoodWe, SAJ, Pylontech) from Barleben, Germany: VDE 4105/4110, EnWG § 14a & EPC engineering.',
	),
	6913 => array(
		'Gewerbespeicher 30 kW–5 MWh & PV-Speicher B2B | Linker',
		'Abgestimmte 30 kW–5 MWh Gewerbespeicher & Dreiphasen-PV (GoodWe, SAJ, Pylontech) aus Barleben: VDE-AR-N 4105/4110, § 14a EnWG & Projektangebot für EPCs.',
	),
);

/**
 * Read the SEO fields and translation state owned by these two pairs.
 *
 * @return array<int,array<string,array{exists:bool,value:mixed}>> Scoped preimage.
 * @throws RuntimeException When the translation pair has changed.
 */
function state(): array {
	$rows = array();
	foreach ( PAIRS as $en => $de ) {
		if ( (int) pll_get_post( $en, 'de' ) !== $de ) {
			throw new RuntimeException( esc_html( "Translation pair mismatch for $en." ) );
		}
		foreach ( array( $en, $de ) as $id ) {
			$keys = isset( HOME_COPY[ $id ] ) ? Fields::SEO_META : array( '_seopress_titles_title' );
			$keys = array_merge( $keys, array( '_linker_i18n_pair_json', '_linker_i18n_hash', State::STATUS ), $id === $en ? array( State::NOTE ) : array( State::UNITS, State::SOURCE_HASH ) );
			foreach ( $keys as $key ) {
				$exists              = metadata_exists( 'post', $id, $key );
				$rows[ $id ][ $key ] = array(
					'exists' => $exists,
					'value'  => $exists ? get_post_meta( $id, $key, true ) : null,
				);
			}
		}
	}
	return $rows;
}

/**
 * Derive the reviewed SEO fields from their preimage.
 *
 * @param array<int,array<string,array{exists:bool,value:mixed}>> $before Original fields.
 * @return array<int,array<string,array{exists:bool,value:mixed}>> Target fields.
 */
function target_rows( array $before ): array {
	foreach ( HOME_COPY as $id => list( $title, $description ) ) {
		foreach ( Fields::SEO_META as $key ) {
			$before[ $id ][ $key ] = array(
				'exists' => true,
				'value'  => str_ends_with( $key, '_title' ) ? $title : $description,
			);
		}
	}
	foreach ( array( 2003, 6769 ) as $id ) {
		$before[ $id ]['_seopress_titles_title'] = array(
			'exists' => false,
			'value'  => null,
		);
	}
	return $before;
}

/**
 * Update only changed values and verify the persisted result.
 *
 * @param array<int,array<string,array{exists:bool,value:mixed}>> $now Current fields.
 * @param array<int,array<string,array{exists:bool,value:mixed}>> $target Requested fields.
 * @throws RuntimeException When metadata readback differs.
 */
function write_rows( array $now, array $target ): void {
	foreach ( $target as $id => $fields ) {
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
	if ( state() !== $target ) {
		throw new RuntimeException( 'Scoped metadata readback differs.' );
	}
}

/**
 * Confirm that the installed translator recognizes the published English and German fields.
 *
 * @param bool $adopt Adopt both translations after a title change.
 * @throws RuntimeException When the translation baseline differs.
 */
function check_pairs( bool $adopt ): void {
	$languages = new Languages();
	$tokenizer = new HtmlTokenizer();
	$links     = new LinkLocalizer( $languages, $tokenizer );
	$rules     = Rules::load( WP_PLUGIN_DIR . '/linker-i18n/data' );
	$service   = new Translator( $languages, new Planner( new Segmenter( $tokenizer ), new Aligner() ), new Fields(), new State(), DeepSeekClient::from_environment( $rules ), new Validator( $rules ), new Twins( $languages, $links, new Projection( $languages ) ), $links );
	foreach ( array_keys( PAIRS ) as $en ) {
		$status = $adopt ? $service->adopt_current( State::POST, $en ) : get_post_meta( $en, State::STATUS, true );
		if ( State::SYNCED !== $status || ! $service->current( State::POST, $en ) ) {
			throw new RuntimeException( esc_html( "Translation baseline differs for $en." ) );
		}
	}
}

/**
 * Publish a complete private receipt or rewrite file by same-directory rename.
 *
 * @param string $path Destination on the local filesystem.
 * @param string $body Complete file contents.
 * @param int    $mode Permissions to preserve.
 * @throws RuntimeException When staging or publication fails.
 */
function publish( string $path, string $body, int $mode ): void {
	$tmp = tempnam( dirname( $path ), '.titles-' );
	if ( false === $tmp ) {
		throw new RuntimeException( esc_html( "Cannot stage $path." ) );
	}
	try {
		// phpcs:ignore WordPress.WP.AlternativeFunctions -- Install by same-directory rename with the original permissions.
		if ( ! chmod( $tmp, $mode ) || strlen( $body ) !== file_put_contents( $tmp, $body ) || ! rename( $tmp, $path ) ) {
			throw new RuntimeException( esc_html( "Cannot publish $path." ) );
		}
	} finally {
		if ( is_file( $tmp ) ) {
			wp_delete_file( $tmp );
		}
	}
}

/**
 * A recovery image always retains its original preimage.
 *
 * @param string              $file    Recovery path.
 * @param array<string,mixed> $receipt Scoped before and after images.
 */
function save_image( string $file, array $receipt ): void {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- A recovery image must encode exactly or fail.
	publish( $file, json_encode( $receipt, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), 0600 );
}

/**
 * Execute one atomic operation on this installation.
 *
 * @param string[] $args Mode and recovery path.
 * @throws RuntimeException When the command or recovery image differs from the scoped state.
 */
function run( array $args ): void {
	if ( '--' === ( $args[0] ?? null ) ) {
		array_shift( $args );
	}
	$mode = array_shift( $args );
	if ( 'snapshot' === $mode && '--out' === ( $args[0] ?? null ) ) {
		array_shift( $args );
	}
	if ( ! in_array( $mode, array( 'snapshot', 'apply', 'restore' ), true ) || count( $args ) > 1 || ( 'apply' !== $mode && empty( $args[0] ) ) ) {
		throw new RuntimeException( 'Use snapshot [--out] <file>, apply [<file>], or restore <file>.' );
	}
	$file = $args[0] ?? getenv( 'HOME' ) . '/de-linker-data/acceptance/titles-batch-1/pre-migration-snapshot.json';
	$site = get_option( 'home' );
	try {
		$result = NativeTransaction::run(
			static function () use ( $mode, $file, $site ): string {
				global $wpdb;
				if ( 4 !== count( $wpdb->get_col( "SELECT ID FROM $wpdb->posts WHERE ID IN (13,2003,6769,6913) ORDER BY ID FOR UPDATE" ) ) ||
					false === $wpdb->query( "SELECT meta_id FROM $wpdb->postmeta WHERE post_id IN (13,2003,6769,6913) FOR UPDATE" ) ) {
					throw new RuntimeException( 'Cannot lock the four reviewed posts and their metadata.' );
				}
				foreach ( array_merge( array_keys( PAIRS ), PAIRS ) as $id ) {
					wp_cache_delete( $id, 'post_meta' );
				}
				$now = state();
				if ( 'snapshot' === $mode && ! file_exists( $file ) ) {
					save_image(
						$file,
						array(
							'site'   => $site,
							'before' => $now,
						)
					);
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local recovery image.
				$image = json_decode( (string) file_get_contents( $file ), true, 512, JSON_THROW_ON_ERROR );
				if ( $image['site'] !== $site ) {
					throw new RuntimeException( 'Recovery image belongs to another installation.' );
				}
				$before = $image['before'];
				$after  = $image['after'] ?? null;
				if ( 'snapshot' === $mode ) {
					if ( $before !== $now ) {
						throw new RuntimeException( 'Existing snapshot differs from the current preimage.' );
					}
					return 'saved';
				}
				if ( $now !== $before && $now !== $after ) {
					throw new RuntimeException( 'Scoped metadata has changed since the recovery image.' );
				}
				$apply = 'apply' === $mode;
				if ( ( $apply ? $after : $before ) === $now ) {
					if ( $apply ) {
						check_pairs( false );
					}
					return 'unchanged';
				}
				write_rows( $now, $apply ? ( $after ?? target_rows( $before ) ) : $before );
				if ( $apply ) {
					check_pairs( null === $after );
					$image['after'] = state();
					if ( null !== $after && $after !== $image['after'] ) {
						throw new RuntimeException( 'Reapplied translation state differs.' );
					}
					if ( null === $after ) {
						save_image( $file, $image );
					}
				}
				return 'changed';
			}
		);
	} finally {
		foreach ( array_merge( array_keys( PAIRS ), PAIRS ) as $id ) {
			clean_post_cache( $id );
		}
	}
	WP_CLI::success( $mode . ': ' . $result . '.' );
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	run( $args ?? array() );
} elseif ( 'cli' === PHP_SAPI ) {
	( static function ( array $params ): void {
		$cmd = array( 'wp' );
		if ( getenv( 'WP_PATH' ) ) {
			$cmd[] = '--path=' . getenv( 'WP_PATH' );
		}
		if ( 'snapshot' === ( $params[0] ?? '' ) && '--out' === ( $params[1] ?? '' ) ) {
			array_splice( $params, 1, 1 );
		}
		$cmd = array_merge( $cmd, array( 'eval-file', __FILE__ ), $params );
		passthru( implode( ' ', array_map( 'escapeshellarg', $cmd ) ), $status ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_passthru -- Delegate to WP-CLI with separate quoted arguments.
		exit( (int) $status );
	} )( array_slice( $argv, 1 ) );
}

<?php
/**
 * Publish or restore the bilingual search copy, homepage media and blog indexing.
 *
 * Run with wp eval-file, or with php and WP_CLI_CONFIG_PATH / WP_PATH set for
 * the selected WordPress installation. snapshot [--out] <file> saves the
 * recovery image. apply and restore accept that same file.
 *
 * @package Linker\Migrate
 */

namespace Linker\Commerce\Migrate\Sf01;

use Linker\Commerce\Mail\NativeTransaction;
use Linker\Commerce\Presentation\HomepageImages;
use Linker\I18n\{Languages, LinkLocalizer, Twins};
use Linker\I18n\Translation\{Aligner, DeepSeekClient, Fields, HtmlTokenizer, Planner, Rules, Segmenter, State, Translator, Validator};
use Linker\I18n\Woo\Projection;
use RuntimeException;
use WP_CLI;

const PAIRS    = array(
	13   => 6913,
	932  => 6863,
	1755 => 6917,
	746  => 6871,
);
const PAGED    = array( 'seopress_titles_paged_noindex', 'seopress_titles_archives_paged_noindex' );
const OPTION   = 'seopress_titles_option_name';
const COPY     = array(
	6863 => array(
		'Datenblätter & Handbücher: GoodWe, SAJ, Pylontech | Linker',
		'GoodWe-, SAJ- und Pylontech-Datenblätter, Handbücher, VDE-Zertifikate und Kompatibilitätslisten direkt ohne Anmeldung laden – plus Projekt-FAQ.',
	),
	932  => array(
		'GoodWe, SAJ & Pylontech Datasheets and Manuals | Linker',
		'Download GoodWe, SAJ, and Pylontech datasheets, manuals, VDE certificates, and compatibility lists with no login — plus B2B project and sizing FAQs.',
	),
	6917 => array(
		'Batteriegroßspeicher & Container-BESS (MWh) | Linker',
		'Batteriegroßspeicher und Container-BESS im Megawatt-Bereich für Netz-, Park- und Energieprojekte: flüssigkeitsgekühlte LFP-Systeme und Projektauslegung.',
	),
	746  => array(
		'Battery Storage Solutions: Home, C&I & Utility | Linker',
		'Compare 5 kWh home batteries, 50–261 kWh C&I cabinets, and MWh utility containers with VDE certificates, compatibility tables, and direct OEM datasheets.',
	),
	1755 => array(
		'Utility-Scale BESS & Container Battery Storage | Linker',
		'Containerized utility-scale BESS for renewable integration, energy shifting, and grid projects — liquid-cooled LFP blocks with engineering documentation.',
	),
);
const HEADINGS = array(
	6917 => array( 'Wenn Speicher zur Infrastruktur werden.', 'Batteriegroßspeicher für Netz- und Energieprojekte.' ),
	1755 => array( 'When storage becomes infrastructure.', 'Utility-Scale Container Battery Storage Systems.' ),
);

/**
 * Read only the page fields, option keys and translation metadata this batch owns.
 *
 * @return array{posts:array<int,string>,meta:array<int,array<string,mixed>>,paged:array<string,mixed>} Original selected rows.
 * @throws RuntimeException When a reviewed translation pair changed.
 */
function db_state(): array {
	$state = array(
		'posts' => array(),
		'meta'  => array(),
		'paged' => array_intersect_key( get_option( OPTION ), array_flip( PAGED ) ),
	);
	foreach ( PAIRS as $en => $de ) {
		if ( (int) pll_get_post( $en, 'de' ) !== $de ) {
			throw new RuntimeException( esc_html( "Expected the registered translation of page $en." ) );
		}
		foreach ( array( $en, $de ) as $id ) {
			if ( in_array( $id, array( 13, 6913, 6917, 1755 ), true ) ) {
				$state['posts'][ $id ] = get_post_field( 'post_content', $id, 'raw' );
			}
			$keys = $en === $id ? array( State::STATUS, State::NOTE ) : array( State::SOURCE_HASH, State::UNITS );
			if ( isset( COPY[ $id ] ) ) {
				$keys = array_merge( $keys, Fields::SEO_META );
			}
			foreach ( $keys as $key ) {
				$state['meta'][ $id ][ $key ] = metadata_exists( 'post', $id, $key ) ? get_post_meta( $id, $key, true ) : null;
			}
		}
	}
	return $state;
}

/**
 * Calculate the reviewed post and option values from the original data.
 *
 * @param array{posts:array<int,string>,meta:array<int,array<string,mixed>>,paged:array<string,mixed>} $before Original selected rows.
 * @return array{posts:array<int,string>,meta:array<int,array<string,mixed>>,paged:array<string,mixed>} Requested rows.
 * @throws RuntimeException When a utility heading differs from its preimage.
 */
function targets( array $before ): array {
	$next = $before;
	foreach ( array( 13, 6913 ) as $id ) {
		$next['posts'][ $id ] = HomepageImages::responsive_content( $before['posts'][ $id ] );
	}
	foreach ( HEADINGS as $id => list( $old, $new ) ) {
		$next['posts'][ $id ] = str_replace( "<h1>$old</h1>", "<h1>$new</h1>", $before['posts'][ $id ], $count );
		if ( 1 !== $count && ! ( 0 === $count && 1 === substr_count( $before['posts'][ $id ], "<h1>$new</h1>" ) ) ) {
			throw new RuntimeException( esc_html( "Unexpected utility heading on page $id." ) );
		}
	}
	foreach ( COPY as $id => list( $title, $description ) ) {
		foreach ( Fields::SEO_META as $key ) {
			$next['meta'][ $id ][ $key ] = str_ends_with( $key, '_title' ) ? $title : $description;
		}
	}
	$next['paged'] = array();
	return $next;
}

const INITIAL_MIME = array( '<IfModule mod_mime.c>', 'AddType text/javascript .js .mjs', 'AddCharset utf-8 .js .mjs', '</IfModule>' );
const JS_MIME      = array(
	'<IfModule mod_mime.c>',
	'AddType text/javascript .js .mjs',
	'</IfModule>',
	'<IfModule mod_headers.c>',
	'<FilesMatch "\.(js|mjs)$">',
	'Header set Content-Type "text/javascript; charset=utf-8" "expr=%{REQUEST_STATUS} == 200"',
	'</FilesMatch>',
	'</IfModule>',
);

/**
 * Add the MIME mapping inside the existing asset-cache block.
 *
 * @param string   $original Original rewrite file.
 * @param string[] $mapping  JavaScript media directives.
 * @throws RuntimeException When the managed block is missing or ambiguous.
 */
function mime_block( string $original, array $mapping = JS_MIME ): string {
	$begin = '# BEGIN Linker static asset cache';
	$end   = '# END Linker static asset cache';
	if ( 1 !== substr_count( $original, $begin ) || 1 !== substr_count( $original, $end ) || strpos( $original, $begin ) >= strpos( $original, $end ) ) {
		throw new RuntimeException( 'Expected one Linker static asset cache block.' );
	}
	$nl    = str_contains( $original, "\r\n" ) ? "\r\n" : "\n";
	$rules = implode( $nl, $mapping ) . $nl;
	return str_contains( $original, $rules . $end ) ? $original : str_replace( $end, $rules . $end, $original );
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
	$tmp = tempnam( dirname( $path ), '.sf01-' );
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
 * Write the selected rows without triggering translation jobs or revisions.
 *
 * @param array{posts:array<int,string>,meta:array<int,array<string,mixed>>,paged:array<string,mixed>} $old Current rows.
 * @param array{posts:array<int,string>,meta:array<int,array<string,mixed>>,paged:array<string,mixed>} $desired Requested rows.
 * @throws RuntimeException When a post update or readback fails.
 */
function write_db( array $old, array $desired ): void {
	global $wpdb;
	foreach ( $desired['posts'] as $id => $body ) {
		if ( $old['posts'][ $id ] !== $body ) {
			if ( 1 !== $wpdb->update(
				$wpdb->posts,
				array( 'post_content' => $body ),
				array(
					'ID'           => $id,
					'post_content' => $old['posts'][ $id ],
				)
			) ) {
				throw new RuntimeException( esc_html( "Cannot update page $id." ) );
			}
			clean_post_cache( $id );
		}
	}
	foreach ( $desired['meta'] as $id => $fields ) {
		foreach ( $fields as $key => $value ) {
			if ( $old['meta'][ $id ][ $key ] === $value ) {
				continue;
			}
			if ( null === $value ) {
				delete_post_meta( $id, $key );
			} else {
				update_post_meta( $id, $key, wp_slash( $value ) );
			}
		}
	}
	if ( $desired['paged'] !== $old['paged'] ) {
		update_option( OPTION, array_diff_key( get_option( OPTION ), array_flip( PAGED ) ) + $desired['paged'] );
	}
	if ( db_state() !== $desired ) {
		throw new RuntimeException( 'Post, option or metadata readback differs.' );
	}
}

/**
 * Record the approved paired edits through the installed translator.
 *
 * @param array{posts:array<int,string>,meta:array<int,array<string,mixed>>,paged:array<string,mixed>} $before Original selected rows.
 * @throws RuntimeException When the reviewed translation cannot be recorded.
 */
function record_pairs( array $before ): void {
	$languages = new Languages();
	$tokenizer = new HtmlTokenizer();
	$links     = new LinkLocalizer( $languages, $tokenizer );
	$rules     = Rules::load( WP_PLUGIN_DIR . '/linker-i18n/data' );
	$service   = new Translator( $languages, new Planner( new Segmenter( $tokenizer ), new Aligner() ), new Fields(), new State(), DeepSeekClient::from_environment( $rules ), new Validator( $rules ), new Twins( $languages, $links, new Projection( $languages ) ), $links );
	foreach ( PAIRS as $en => $de ) {
		// Only synchronized pairs can adopt whole-page units. The solution hub has an existing structural mismatch.
		if ( State::SYNCED === $before['meta'][ $en ][ State::STATUS ] ) {
			if ( State::SYNCED !== $service->adopt_current( State::POST, $en ) || ! $service->current( State::POST, $en ) ) {
				throw new RuntimeException( esc_html( "Cannot record the reviewed translation for page $en." ) );
			}
		}
	}
}

/**
 * Read the exact contents of a local recovery image or rewrite file.
 *
 * @param string $file Local path.
 * @throws RuntimeException When the file cannot be read.
 */
function read_file( string $file ): string {
	$bytes = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Exact local file bytes.
	if ( false === $bytes ) {
		throw new RuntimeException( esc_html( "Cannot read $file." ) );
	}
	return $bytes;
}

/**
 * Encode the complete preimage before publishing it.
 *
 * @param array<string,mixed> $receipt Recovery data.
 */
function encode_receipt( array $receipt ): string {
	return json_encode( $receipt, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Exact JSON or an exception.
}

/**
 * Snapshot, publish or restore the selected WordPress installation.
 *
 * @param string[] $args Mode and recovery path.
 * @throws RuntimeException When the snapshot differs or the migration cannot complete.
 * @throws \Throwable When the transaction fails.
 */
function run( array $args ): void {
	if ( '--' === ( $args[0] ?? null ) ) {
		array_shift( $args );
	}
	$mode = array_shift( $args );
	if ( 'snapshot' === $mode && '--out' === ( $args[0] ?? null ) ) {
		array_shift( $args );
	}
	$file = $args[0] ?? ( getenv( 'HOME' ) . '/de-linker-data/acceptance/sf-batch-1/pre-migration-snapshot.json' );
	if ( count( $args ) > 1 || ! in_array( $mode, array( 'snapshot', 'apply', 'restore' ), true ) ) {
		throw new RuntimeException( 'Use snapshot [--out] <file>, apply <file>, or restore <file>.' );
	}
	$edge = ABSPATH . '.htaccess';
	$body = read_file( $edge );
	$site = get_option( 'home' );
	$perm = fileperms( $edge ) & 0777;
	if ( 'snapshot' === $mode && ! file_exists( $file ) ) {
		mime_block( $body );
		$receipt = array(
			'site'        => $site,
			'permissions' => $perm,
			'htaccess'    => $body,
			'before'      => db_state(),
		);
		publish( $file, encode_receipt( $receipt ), 0600 );
	}
	$receipt = json_decode( read_file( $file ), true, 512, JSON_THROW_ON_ERROR );
	if ( $site !== $receipt['site'] || $perm !== $receipt['permissions'] ) {
		throw new RuntimeException( 'The recovery image belongs to a different installation or permissions changed.' );
	}
	if ( 'snapshot' === $mode ) {
		WP_CLI::success( 'Recovery image: ' . $file );
		return;
	}
	$apply  = 'apply' === $mode;
	$before = $receipt['before'];
	$after  = $receipt['after'] ?? null;
	$rules  = mime_block( $receipt['htaccess'] );
	$target = $apply ? $rules : $receipt['htaccess'];
	if ( ! in_array( $body, array( $rules, $receipt['htaccess'], mime_block( $receipt['htaccess'], INITIAL_MIME ) ), true ) ) {
		throw new RuntimeException( 'The rewrite file changed since the snapshot.' );
	}
	try {
		$changed = NativeTransaction::run(
			static function () use ( $apply, $before, $after, $body, $target, $edge, $file, $receipt, $perm ): bool {
				$now = db_state();
				$new = $apply ? $after : $before;
				if ( $now !== $new ) {
					if ( ( $apply ? $before : $after ) !== $now ) {
						throw new RuntimeException( 'The scoped data changed since the recovery image.' );
					}
					write_db( $now, $new ?? targets( $before ) );
					if ( $apply && null === $after ) {
						record_pairs( $before );
						$receipt['after'] = db_state();
						publish( $file, encode_receipt( $receipt ), 0600 );
					}
				}
				if ( $target !== $body ) {
					publish( $edge, $target, $perm );
				}
				return $now !== $new || $body !== $target;
			}
		);
	} catch ( \Throwable $error ) {
		if ( $target !== $body && read_file( $edge ) === $target ) {
			publish( $edge, $body, $perm );
		}
		throw $error;
	} finally {
		foreach ( array_merge( array_keys( PAIRS ), PAIRS ) as $id ) {
			clean_post_cache( $id );
		}
		wp_cache_delete( OPTION, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
	}
	WP_CLI::success( $mode . ( $changed ? ': changed.' : ': unchanged.' ) );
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

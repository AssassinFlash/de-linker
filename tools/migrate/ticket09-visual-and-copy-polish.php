<?php
/**
 * Polish Ticket 09 About and Utility visuals, mobile topic dimensions and blog copy.
 *
 * Run with wp eval-file, or php with WP_PATH set to the selected installation.
 * snapshot [--out] <file>, apply [<file>], restore <file>.
 *
 * @package Linker\Migrate
 */

namespace Linker\Commerce\Migrate\Ticket09Polish;

use Linker\Commerce\Mail\NativeTransaction;
use Linker\Commerce\Products\Materials;
use Linker\I18n\Languages;
use Linker\I18n\LinkLocalizer;
use Linker\I18n\Translation\Aligner;
use Linker\I18n\Translation\DeepSeekClient;
use Linker\I18n\Translation\Fields;
use Linker\I18n\Translation\HtmlTokenizer;
use Linker\I18n\Translation\Planner;
use Linker\I18n\Translation\Rules;
use Linker\I18n\Translation\Segmenter;
use Linker\I18n\Translation\State;
use Linker\I18n\Translation\Translator;
use Linker\I18n\Translation\Validator;
use Linker\I18n\Twins;
use Linker\I18n\Woo\Projection;
use RuntimeException;
use WP_CLI;
use WP_HTML_Tag_Processor;

const PAGES             = array( 862, 6865, 2748, 6700, 842, 6867, 1755, 6917 );
const COPY_POSTS        = array( 559, 9877, 10257, 10323, 10324 );
const COPY_REPLACEMENTS = array(
	559   => array( 'even when wholesale prices dip below zero' => 'even when spot-market power prices dip below zero' ),
	9877  => array( 'Europäische Großhandelstabellen von Memodo zeigen' => 'Europäische Markttabellen von Memodo zeigen' ),
	10257 => array( 'Tiefst- und Höchstwert im Großhandel lag 2025' => 'Tiefst- und Höchstwert am Strom-Spotmarkt lag 2025' ),
	10323 => array( 'wholesale arbitrage' => 'spot-market arbitrage' ),
	10324 => array(
		'Großhandels-Arbitrage'                       => 'Spotmarkt-Arbitrage',
		'die in Großhandels-Schlagzeilen fehlen'      => 'die in Katalog-Schlagzeilen fehlen',
		'Ältere deutsche Großhandelsblätter aus 2024' => 'Ältere deutsche Fachblätter aus 2024',
	),
);
const EN_SOURCES        = array( 862, 2748, 842, 1755, 559, 9876, 10256, 10323, 2003 );
const LEGACY_ACF        = '_tv_legacy_acf_json';
const GERMAN_ACF        = '_linker_de_acf_json';

/**
 * Fail the migration when a reviewed precondition does not hold.
 *
 * @param bool   $condition Precondition.
 * @param string $message   Failure message.
 * @throws RuntimeException When the precondition fails.
 */
function fail( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( esc_html( $message ) );
	}
}

/**
 * Turn the URLs in a generated srcset into root-relative upload paths.
 *
 * @param string $srcset Generated attachment srcset.
 * @return string
 */
function root_relative_srcset( string $srcset ): string {
	return (string) preg_replace_callback(
		'~https?://[^\s,]+~i',
		static function ( array $matches ): string {
			$path = wp_parse_url( $matches[0], PHP_URL_PATH );
			return is_string( $path ) && str_starts_with( $path, '/wp-content/uploads/' ) ? $path : $matches[0];
		},
		$srcset
	);
}

/**
 * Replace the matching image with a full-size attachment and explicit dimensions.
 *
 * @param string      $html       Stored post content.
 * @param callable    $match_fn   Selects the one IMG tag to replace.
 * @param int         $new_att_id Replacement attachment.
 * @param string      $sizes      Responsive sizes attribute.
 * @param string|null $alt        Optional replacement alt text.
 * @return string
 * @throws RuntimeException When the attachment or matching tag is missing or ambiguous.
 */
function replace_img_at( string $html, callable $match_fn, int $new_att_id, string $sizes, ?string $alt = null ): string {
	$src    = wp_get_attachment_image_src( $new_att_id, 'full' );
	$srcset = wp_get_attachment_image_srcset( $new_att_id, 'full' );
	if ( ! is_array( $src ) || '' === $src[0] ) {
		throw new RuntimeException( esc_html( "Missing full image for attachment $new_att_id." ) );
	}
	$tags    = new WP_HTML_Tag_Processor( $html );
	$changed = 0;
	while ( $tags->next_tag( array( 'tag_name' => 'IMG' ) ) ) {
		if ( ! $match_fn( $tags ) ) {
			continue;
		}
		$existing = (string) $tags->get_attribute( 'src' );
		$new_src  = (string) $src[0];
		$relative = str_starts_with( $existing, '/wp-content/' );
		if ( $relative ) {
			$path = wp_parse_url( $new_src, PHP_URL_PATH );
			if ( is_string( $path ) && str_starts_with( $path, '/wp-content/uploads/' ) ) {
				$new_src = $path;
			}
		}
		$tags->set_attribute( 'src', $new_src );
		$tags->set_attribute( 'width', (string) (int) $src[1] );
		$tags->set_attribute( 'height', (string) (int) $src[2] );
		if ( is_string( $srcset ) && '' !== $srcset ) {
			$tags->set_attribute( 'srcset', $relative ? root_relative_srcset( $srcset ) : $srcset );
		} else {
			$tags->remove_attribute( 'srcset' );
		}
		$tags->set_attribute( 'sizes', $sizes );
		if ( null !== $alt ) {
			$tags->set_attribute( 'alt', $alt );
		}
		++$changed;
	}
	fail( 1 === $changed, "Expected one matching image for attachment $new_att_id, found $changed." );
	return $tags->get_updated_html();
}

/**
 * Stamp fixed dimensions on the mobile photo topic images once.
 *
 * @param string $html Stored page content.
 * @return string
 * @throws RuntimeException When the mobile-photo-topics.js markers are missing.
 */
function stamp_mobile_topic_dimensions( string $html ): string {
	if ( ! str_contains( $html, 'photo.width =' ) ) {
		$html = str_replace(
			"photo.className = 'mt-photo';",
			"photo.className = 'mt-photo'; photo.width = 760; photo.height = 428;",
			$html
		);
	}
	if ( ! str_contains( $html, 'thumbnail.width =' ) ) {
		$html = str_replace(
			'thumbnail.src = photos[i];',
			'thumbnail.src = photos[i]; thumbnail.width = 160; thumbnail.height = 100;',
			$html
		);
	}
	fail( str_contains( $html, 'photo.width = 760;' ) && str_contains( $html, 'thumbnail.width = 160;' ), 'Missing mobile-photo-topics.js markers.' );
	return $html;
}

/**
 * Apply the reviewed copy replacements to one page or post.
 *
 * @param int    $id   Post id.
 * @param string $html Stored post content.
 * @return string
 * @throws RuntimeException When replacements are missing, unchanged or incomplete.
 */
function transform_copy( int $id, string $html ): string {
	fail( array_key_exists( $id, COPY_REPLACEMENTS ), "Missing copy replacements for $id." );
	$updated = strtr( $html, COPY_REPLACEMENTS[ $id ] );
	fail( $updated !== $html, "Copy replacements did not change $id." );
	$plain = (string) preg_replace( '/(?:(?:EPEX\s+Spot|SMARD|day-ahead|intraday|negative|negativen?|half-hourly|min-to-max|spot)\b[^.!?\n]{0,45}\b(?:wholesal\w*|gro(?:ß|ss)handel\w*)|\b(?:wholesal\w*|gro(?:ß|ss)handel\w*)[^.!?\n]{0,40}\b(?:day-ahead|intraday|spot|spreads?|power|electricity|stunden|markt|märkten|strom\w*|vs\.\s*(?:retail|endkunden)))/iu', ' ', wp_strip_all_tags( $updated ) );
	fail( 1 !== preg_match( '/(?:wholesal\w*|gro(?:ß|ss)h[aä]nd\w*)/iu', $plain ), "Unreviewed wholesale wording remains in $id." );
	return $updated;
}

/**
 * Apply the reviewed image and copy updates to one page.
 *
 * @param int    $id   Page id.
 * @param string $html Stored page content.
 * @return string
 * @throws RuntimeException For an unexpected page id.
 */
function transform_page( int $id, string $html ): string {
	return match ( $id ) {
		862, 6865 => replace_img_at( stamp_mobile_topic_dimensions( $html ), static fn ( WP_HTML_Tag_Processor $tags ): bool => true === $tags->has_class( 'scene-card-photo' ), 6199, '(max-width: 600px) 580px, (max-width: 1024px) 314px, 413px' ),
		2748, 6700, 842, 6867 => stamp_mobile_topic_dimensions( $html ),
		1755, 6917 => replace_img_at( $html, static fn ( WP_HTML_Tag_Processor $tags ): bool => true === $tags->has_class( 'us-final-image' ), 6183, '100vw' ),
		default => throw new RuntimeException( esc_html( "Unexpected page $id." ) ),
	};
}

/**
 * Products whose ACF JSON holds the reviewed feature image.
 *
 * @return int[]
 */
function acf_product_ids(): array {
	$ids = array( 2003 );
	if ( metadata_exists( 'post', 6769, LEGACY_ACF ) || metadata_exists( 'post', 6769, GERMAN_ACF ) ) {
		$ids[] = 6769;
	}
	return $ids;
}

/**
 * Replace the reviewed feature card image id in stored ACF JSON.
 *
 * @param string $raw Stored ACF JSON.
 * @return string
 * @throws RuntimeException When a changed document cannot be encoded.
 */
function replace_feature_image( string $raw ): string {
	$data = json_decode( $raw, true, 512, JSON_THROW_ON_ERROR );
	if ( ! is_array( $data ) || ! isset( $data['feature_cards'] ) || ! is_array( $data['feature_cards'] ) ) {
		return $raw;
	}
	$changed = false;
	foreach ( $data['feature_cards'] as $index => $card ) {
		if ( ! is_array( $card ) || ! isset( $card['feature_image'] ) || ! is_scalar( $card['feature_image'] ) ) {
			continue;
		}
		if ( 1993 === (int) $card['feature_image'] || 6187 === (int) $card['feature_image'] ) {
			$data['feature_cards'][ $index ]['feature_image'] = 9258;
			$changed = true;
		}
	}
	if ( ! $changed ) {
		return $raw;
	}
	$encoded = wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	if ( ! is_string( $encoded ) ) {
		throw new RuntimeException( 'Cannot encode product ACF JSON.' );
	}
	return $encoded;
}

/**
 * English sources with a synced German twin tracked by linker-i18n.
 *
 * @return array<int,int> English source id mapped to its German twin id.
 */
function synced_sources(): array {
	$pairs = array();
	if ( ! class_exists( Translator::class ) || ! class_exists( State::class ) || ! function_exists( 'pll_get_post_language' ) || ! function_exists( 'pll_get_post' ) ) {
		return $pairs;
	}
	foreach ( EN_SOURCES as $id ) {
		if ( 'en' !== pll_get_post_language( $id ) || State::SYNCED !== get_post_meta( $id, State::STATUS, true ) ) {
			continue;
		}
		$twin = (int) pll_get_post( $id, 'de' );
		if ( 0 < $twin && $id !== $twin ) {
			$pairs[ $id ] = $twin;
		}
	}
	return $pairs;
}

/**
 * Build the linker-i18n translator used to adopt reviewed English sources.
 *
 * @return Translator
 */
function translator(): Translator {
	$languages = new Languages();
	$tokenizer = new HtmlTokenizer();
	$links     = new LinkLocalizer( $languages, $tokenizer );
	$rules     = Rules::load( WP_PLUGIN_DIR . '/linker-i18n/data' );
	return new Translator( $languages, new Planner( new Segmenter( $tokenizer ), new Aligner() ), new Fields(), new State(), DeepSeekClient::from_environment( $rules ), new Validator( $rules ), new Twins( $languages, $links, new Projection( $languages ) ), $links );
}

/**
 * Adopt the written English sources as their current translation baseline.
 *
 * @throws RuntimeException When a reviewed source cannot be marked synced.
 */
function adopt_sources(): void {
	$pairs = synced_sources();
	if ( array() === $pairs ) {
		return;
	}
	$service = translator();
	foreach ( array_keys( $pairs ) as $source ) {
		fail( State::SYNCED === $service->adopt_current( State::POST, $source ) && $service->current( State::POST, $source ), "Cannot adopt reviewed translation for $source." );
	}
	foreach ( $pairs as $source => $twin ) {
		clean_post_cache( $source );
		clean_post_cache( $twin );
	}
}

/**
 * Complete scoped preimage and readback state.
 *
 * @return array<string,mixed>
 * @throws RuntimeException When a reviewed post or product is missing or unpublished.
 */
function capture_state(): array {
	$pages = array();
	foreach ( PAGES as $id ) {
		$post = get_post( $id );
		if ( ! $post instanceof \WP_Post || 'page' !== $post->post_type || 'publish' !== $post->post_status ) {
			throw new RuntimeException( esc_html( "Expected published page $id." ) );
		}
		$pages[ $id ] = (string) get_post_field( 'post_content', $id, 'raw' );
	}
	$posts = array();
	foreach ( COPY_POSTS as $id ) {
		$post = get_post( $id );
		if ( ! $post instanceof \WP_Post || 'post' !== $post->post_type || 'publish' !== $post->post_status ) {
			throw new RuntimeException( esc_html( "Expected published post $id." ) );
		}
		$posts[ $id ] = (string) get_post_field( 'post_content', $id, 'raw' );
	}
	$meta     = static function ( int $id, array $keys ): array {
		$out = array();
		foreach ( $keys as $key ) {
			$exists      = metadata_exists( 'post', $id, $key );
			$out[ $key ] = array(
				'exists' => $exists,
				'value'  => $exists ? get_post_meta( $id, $key, true ) : null,
			);
		}
		return $out;
	};
	$ids      = acf_product_ids();
	$products = array();
	foreach ( $ids as $id ) {
		$post = get_post( $id );
		if ( ! $post instanceof \WP_Post || 'product' !== $post->post_type || 'publish' !== $post->post_status ) {
			throw new RuntimeException( esc_html( "Expected published product $id." ) );
		}
		$keys            = array( LEGACY_ACF, GERMAN_ACF );
		$products[ $id ] = array( 'meta' => $meta( $id, $keys ) );
	}
	$i18n_meta = array();
	foreach ( synced_sources() as $source => $twin ) {
		foreach ( array( $source, $twin ) as $id ) {
			$i18n_meta[ $id ] = $meta( $id, array( State::STATUS, State::SOURCE_HASH, State::UNITS ) );
		}
	}
	return array(
		'pages'     => $pages,
		'posts'     => $posts,
		'products'  => $products,
		'i18n_meta' => $i18n_meta,
	);
}

/**
 * Compute the complete desired state from the preimage.
 *
 * @param array<string,mixed> $before Original scoped state.
 * @return array<string,mixed>
 */
function build_targets( array $before ): array {
	$next = $before;
	foreach ( PAGES as $id ) {
		$next['pages'][ $id ] = transform_page( $id, (string) $before['pages'][ $id ] );
	}
	foreach ( COPY_POSTS as $id ) {
		$next['posts'][ $id ] = transform_copy( $id, (string) $before['posts'][ $id ] );
	}
	foreach ( acf_product_ids() as $id ) {
		if ( ! isset( $before['products'][ $id ] ) ) {
			continue;
		}
		foreach ( array( LEGACY_ACF, GERMAN_ACF ) as $key ) {
			$entry = $before['products'][ $id ]['meta'][ $key ] ?? null;
			if ( ! is_array( $entry ) || empty( $entry['exists'] ) || ! is_string( $entry['value'] ) || '' === $entry['value'] ) {
				continue;
			}
			$next['products'][ $id ]['meta'][ $key ] = array(
				'exists' => true,
				'value'  => replace_feature_image( $entry['value'] ),
			);
		}
	}
	return $next;
}

/**
 * Write the scoped state, then verify the exact readback.
 *
 * @param array<string,mixed> $old     Current scoped state.
 * @param array<string,mixed> $targets Desired scoped state.
 * @return int Changed fields.
 * @throws RuntimeException When a write or readback differs from the target.
 */
function apply_state( array $old, array $targets ): int {
	global $wpdb;
	$write_meta = static function ( array $from, array $to, int $id ): int {
		$count = 0;
		foreach ( $to as $key => $entry ) {
			fail( array_key_exists( $key, $from ), "Unknown metadata key $key for $id." );
			if ( $entry === $from[ $key ] ) {
				continue;
			}
			if ( $entry['exists'] ) {
				update_post_meta( $id, (string) $key, wp_slash( $entry['value'] ) );
			} else {
				delete_post_meta( $id, (string) $key );
			}
			++$count;
		}
		return $count;
	};
	$count      = 0;
	foreach ( $targets['pages'] as $id => $content ) {
		$id = (int) $id;
		if ( $old['pages'][ $id ] === $content ) {
			continue;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Direct content update preserves modification dates.
		fail( 1 === $wpdb->update( $wpdb->posts, array( 'post_content' => $content ), array( 'ID' => $id ) ), "Cannot update page content for $id." );
		clean_post_cache( $id );
		++$count;
	}
	foreach ( $targets['posts'] as $id => $content ) {
		$id = (int) $id;
		if ( $old['posts'][ $id ] === $content ) {
			continue;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Direct content update preserves post_modified_gmt.
		fail( 1 === $wpdb->update( $wpdb->posts, array( 'post_content' => $content ), array( 'ID' => $id ) ), "Cannot update post content for $id." );
		clean_post_cache( $id );
		++$count;
	}
	foreach ( $targets['products'] as $id => $row ) {
		$id     = (int) $id;
		$count += $write_meta( $old['products'][ $id ]['meta'], $row['meta'], $id );
	}
	foreach ( $targets['i18n_meta'] ?? array() as $id => $entries ) {
		$id     = (int) $id;
		$count += $write_meta( $old['i18n_meta'][ $id ] ?? array(), $entries, $id );
	}
	fail( capture_state() === $targets, 'Written state differs from the requested target.' );
	Materials::reset_cache();
	return $count;
}

// phpcs:disable WordPress.WP.AlternativeFunctions -- This CLI migration needs exact local file bytes, POSIX permissions and same-filesystem renames.

/**
 * Publish the private, site-bound recovery receipt atomically.
 *
 * @param string              $file    Recovery path.
 * @param array<string,mixed> $receipt Site identity, preimage and publication record.
 */
function save_receipt( string $file, array $receipt ): void {
	$tmp = tempnam( dirname( $file ), '.ticket09-' );
	fail( false !== $tmp, 'Cannot stage the recovery receipt.' );
	$tmp = (string) $tmp;
	try {
		$json = json_encode( $receipt, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		fail( chmod( $tmp, 0600 ) && strlen( $json ) === file_put_contents( $tmp, $json ) && rename( $tmp, $file ), 'Cannot publish the private recovery receipt.' );
	} finally {
		if ( is_file( $tmp ) ) {
			wp_delete_file( $tmp );
		}
	}
}

/**
 * Run one operation under row locks, compensating on failure.
 *
 * @param string[] $args Operation and recovery path.
 * @throws RuntimeException When the requested operation or state is invalid.
 */
function run( array $args ): void {
	$mode = array_shift( $args );
	if ( 'snapshot' === $mode && '--out' === ( $args[0] ?? null ) ) {
		array_shift( $args );
	}
	fail( in_array( $mode, array( 'snapshot', 'apply', 'restore' ), true ) && count( $args ) <= 1 && ( 'apply' === $mode || ! empty( $args[0] ) ), 'Use snapshot [--out] <file>, apply [<file>], or restore <file>.' );
	$file = $args[0] ?? getenv( 'HOME' ) . '/de-linker-data/acceptance/ticket-09/pre-polish-snapshot.json';
	$ids  = array_values( array_unique( array_merge( PAGES, COPY_POSTS, EN_SOURCES, array_values( synced_sources() ), acf_product_ids() ) ) );
	sort( $ids, SORT_NUMERIC );
	// Keep uncommitted rows out of persistent caches while other pages are read.
	global $wp_object_cache;
	$shared_cache    = $wp_object_cache;
	$wp_object_cache = clone $shared_cache; // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- This WP-CLI operation owns a private view of the native post caches.
	wp_cache_add_non_persistent_groups( array( 'posts', 'post_meta', 'options' ) );
	$changed = false;
	try {
		$result = NativeTransaction::run(
			static function () use ( $mode, $file, $ids, &$changed ): string {
				global $wpdb;
				$list = implode( ',', array_map( 'intval', $ids ) );
				// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed reviewed scope of integer IDs.
				fail( count( $ids ) === count( $wpdb->get_col( "SELECT ID FROM $wpdb->posts WHERE ID IN ($list) ORDER BY ID FOR UPDATE" ) ) && false !== $wpdb->query( "SELECT meta_id FROM $wpdb->postmeta WHERE post_id IN ($list) FOR UPDATE" ), 'Cannot lock the reviewed rows and their metadata.' );
				// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				foreach ( $ids as $id ) {
					wp_cache_delete( $id, 'posts' );
					wp_cache_delete( $id, 'post_meta' );
				}
				wp_cache_delete( 'alloptions', 'options' );
				foreach ( synced_sources() as $twin ) {
					wp_cache_delete( $twin, 'posts' );
					wp_cache_delete( $twin, 'post_meta' );
				}
				if ( 'snapshot' === $mode && ! file_exists( $file ) ) {
					$now = capture_state();
					wp_mkdir_p( dirname( $file ) );
					save_receipt(
						$file,
						array(
							'site'   => get_option( 'home' ),
							'before' => $now,
						)
					);
					return 'saved ' . count( PAGES ) . ' pages and ' . count( $ids ) . ' records';
				}
				fail( is_file( $file ), 'A site-specific snapshot is required.' );
				$image = (array) json_decode( (string) file_get_contents( $file ), true, 512, JSON_THROW_ON_ERROR );
				fail( get_option( 'home' ) === ( $image['site'] ?? null ), 'The recovery receipt belongs to another installation.' );
				$before = (array) ( $image['before'] ?? array() );
				$now    = capture_state();
				if ( 'snapshot' === $mode ) {
					fail( ( $image['before'] ?? null ) === $now, 'The existing snapshot differs from the current state.' );
					return '0 writes';
				}
				$after = $image['after'] ?? null;
				$apply = 'apply' === $mode;
				if ( ( $apply && null !== $after && $now === $after ) || ( ! $apply && $now === $before ) ) {
					return '0 writes';
				}
				fail( $apply ? $now === $before : ( null !== $after && $now === $after ), 'Scoped data changed after the snapshot.' );
				$changed = true;
				if ( ! $apply ) {
					$fields = apply_state( $now, $before );
					return "restored $fields fields";
				}
				$targets = build_targets( $before );
				$fields  = apply_state( $before, $targets );
				adopt_sources();
				$after                = capture_state();
				$targets['i18n_meta'] = $after['i18n_meta'];
				fail( $after === $targets, 'Written state differs from the requested target.' );
				$image['after'] = $after;
				wp_mkdir_p( dirname( $file ) );
				save_receipt( $file, $image );
				return "published $fields fields";
			}
		);
	} finally {
		$wp_object_cache = $shared_cache; // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- Restore the process's original cache after the transaction closes.
		if ( $changed ) {
			foreach ( $ids as $id ) {
				clean_post_cache( $id );
			}
			wp_cache_delete( 'alloptions', 'options' );
			Materials::reset_cache();
		}
	}
	WP_CLI::success( $mode . ': ' . $result . '.' );
}

// phpcs:enable WordPress.WP.AlternativeFunctions
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	run( $args ?? array() );
} elseif ( 'cli' === PHP_SAPI && realpath( $argv[0] ) === __FILE__ ) {
	( static function ( array $params ): void {
		$cmd = array( 'wp' );
		if ( getenv( 'WP_PATH' ) ) {
			$cmd[] = '--path=' . getenv( 'WP_PATH' );
		}
		if ( 'snapshot' === ( $params[0] ?? '' ) && '--out' === ( $params[1] ?? '' ) ) {
			array_splice( $params, 1, 1 );
		}
		$cmd = array_merge( $cmd, array( 'eval-file', __FILE__ ), $params );
		passthru( implode( ' ', array_map( 'escapeshellarg', $cmd ) ), $status ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_passthru -- Delegate to WP-CLI using individually quoted arguments.
		exit( (int) $status );
	} )( array_slice( $argv, 1 ) );
}

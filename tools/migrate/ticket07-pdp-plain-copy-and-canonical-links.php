<?php
/**
 * Publish the reviewed plain product copy, FAQ corrections and canonical product links.
 *
 * Run with wp eval-file, or php with WP_PATH set to the selected installation.
 * snapshot [--out] <file>, apply [<file>], restore <file>.
 *
 * @package Linker\Migrate
 */

namespace Linker\Commerce\Migrate\Ticket07Pdp;

use Linker\Commerce\Mail\NativeTransaction;
use Linker\Commerce\Products\{Faqs, Publication};
use Linker\Commerce\Products\Publication\{EvidenceBindings, Module as PublicationModule};
use Linker\I18n\{Languages, LinkLocalizer, Twins};
use Linker\I18n\Translation\{Aligner, DeepSeekClient, Fields, HtmlTokenizer, Planner, Rules, Segmenter, State, Translator, Validator};
use Linker\I18n\Woo\Projection;
use RuntimeException;
use WP_CLI;
use WP_HTML_Tag_Processor;

const LEGACY       = '_tv_legacy_acf_json';
const GERMAN       = '_linker_de_acf_json';
const MANAGED      = '_linker_faqs_managed';
const SHOP_KEYS    = array( '_seopress_titles_title', '_seopress_titles_desc' );
const I18N_KEYS    = array( '_linker_i18n_pair_json', '_linker_i18n_hash', State::STATUS, State::NOTE, State::UNITS, State::SOURCE_HASH );
const PRODUCT_KEYS = array( LEGACY, GERMAN, Faqs::META_KEY, EvidenceBindings::FAQ_META_KEY, MANAGED, '_linker_i18n_pair_json', '_linker_i18n_hash', State::STATUS, State::NOTE, State::UNITS, State::SOURCE_HASH );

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
 * Load and merge the seven reviewed dataset shards.
 *
 * @return array<string,mixed>
 */
function dataset(): array {
	static $data;
	if ( null === $data ) {
		$data = array( 'shop_meta' => array(), 'products' => array(), 'faq_patches' => array(), 'child_to_lead_paths' => array(), 'content_post_ids' => array() ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One compact scope definition.
		for ( $i = 1; $i <= 7; $i++ ) {
			$shard             = (array) json_decode( (string) file_get_contents( __DIR__ . '/data/ticket07-pdp-shard-' . $i . '.json' ), true, 512, JSON_THROW_ON_ERROR ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reviewed local release data.
			$data['shop_meta'] = $shard['shop_meta'] ?? $data['shop_meta'];
			foreach ( $shard['products'] ?? array() as $product ) {
				$data['products'][] = $product;
			}
			foreach ( $shard['faq_patches'] ?? array() as $sku => $rows ) {
				$data['faq_patches'][ $sku ] = array_replace_recursive( $data['faq_patches'][ $sku ] ?? array(), (array) $rows );
			}
			$data['child_to_lead_paths'] = array_replace( $data['child_to_lead_paths'], $shard['child_to_lead_paths'] ?? array() );
			$data['content_post_ids']    = isset( $shard['content_post_ids'] ) ? array_values( array_map( 'intval', (array) $shard['content_post_ids'] ) ) : $data['content_post_ids'];
		}
	}
	return $data;
}
/**
 * Rewrite child product links to their canonical lead paths.
 *
 * @param string               $html Content HTML.
 * @param array<string,string> $map  Child path to lead path map.
 * @return string
 */
function rewrite_child_links( string $html, array $map ): string {
	$tags = new WP_HTML_Tag_Processor( $html );
	while ( $tags->next_tag( array( 'tag_name' => 'A' ) ) ) {
		$href  = $tags->get_attribute( 'href' );
		$parts = is_string( $href ) ? wp_parse_url( $href ) : false;
		if ( ! is_array( $parts ) || ! is_string( $parts['path'] ?? null ) ) {
			continue;
		}
		$host   = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
		$scheme = isset( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) : '';
		if ( '' !== $host && ( ! in_array( $scheme, array( 'http', 'https' ), true ) || ! in_array( $host, array( 'de-linker.com', 'www.de-linker.com' ), true ) ) ) {
			continue;
		}
		if ( '' === $host && '' !== $scheme ) {
			continue;
		}
		$raw_path = $parts['path'];
		if ( ! str_starts_with( $raw_path, '/' ) || '' === trim( $raw_path, '/' ) ) {
			continue;
		}
		$path = '/' . trim( $raw_path, '/' ) . '/';
		if ( ! isset( $map[ $path ] ) ) {
			continue;
		}
		$offset = strpos( (string) $href, $raw_path );
		if ( false !== $offset ) {
			$tags->set_attribute( 'href', substr( (string) $href, 0, $offset ) . $map[ $path ] . substr( (string) $href, $offset + strlen( $raw_path ) ) );
		}
	}
	return $tags->get_updated_html();
}
/**
 * Resolve every content post ID in scope for locking, snapshots and readback.
 *
 * @param array<string,mixed>      $data   Reviewed dataset.
 * @param array<string,mixed>|null $before Optional snapshot preimage.
 * @return int[]
 */
function scoped_content_ids( array $data, ?array $before = null ): array {
	if ( is_array( $before['content_posts'] ?? null ) ) {
		$ids = array_map( 'intval', array_keys( $before['content_posts'] ) );
		sort( $ids, SORT_NUMERIC );
		return $ids;
	}
	global $wpdb;
	$ids      = array_map( 'intval', (array) $data['content_post_ids'] );
	$front    = (int) get_option( 'page_on_front' );
	$front_de = $front > 0 ? (int) pll_get_post( $front, 'de' ) : 0;
	$is_front = static function ( int $id ) use ( $front, $front_de ): bool {
		return $front > 0 && ( $id === $front || ( $front_de > 0 && $id === $front_de ) );
	};
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Published content scope discovery for product link rewrites.
	$candidates = $wpdb->get_col( "SELECT ID FROM $wpdb->posts WHERE post_status = 'publish' AND post_type IN ('post', 'page') AND (post_content LIKE '%/product/%' OR post_content LIKE '%/de/produkt/%')" );
	foreach ( array_map( 'intval', (array) $candidates ) as $candidate ) {
		if ( $candidate <= 0 || $is_front( $candidate ) || 'publish' !== get_post_status( $candidate ) ) {
			continue;
		}
		$content = (string) get_post_field( 'post_content', $candidate, 'raw' );
		if ( rewrite_child_links( $content, (array) $data['child_to_lead_paths'] ) !== $content ) {
			$ids[] = $candidate;
		}
	}
	$de_ids = $ids;
	foreach ( $de_ids as $id ) {
		if ( 'de' !== pll_get_post_language( $id, 'slug' ) ) {
			continue;
		}
		$en = (int) pll_get_post( $id, 'en' );
		if ( $en <= 0 || $is_front( $en ) || 'publish' !== get_post_status( $en ) ) {
			continue;
		}
		$ids[] = $en;
	}
	$ids = array_values( array_unique( $ids ) );
	sort( $ids, SORT_NUMERIC );
	return $ids;
}
/**
 * Complete scoped preimage and readback state.
 *
 * @param int[] $content_ids Scoped content post IDs.
 * @return array<string,array<int,array<string,mixed>>>
 * @throws RuntimeException When a scoped post is missing or unpublished.
 */
function capture_state( array $content_ids ): array {
	$data = dataset();
	$meta = static function ( int $id, array $keys ): array {
		$out = array();
		foreach ( $keys as $key ) {
			$exists      = metadata_exists( 'post', $id, $key );
			$out[ $key ] = array( 'exists' => $exists, 'value' => $exists ? get_post_meta( $id, $key, true ) : null ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One meta state pair.
		}
		return $out;
	};
	$rows = array( 'products' => array(), 'shop_pages' => array(), 'content_posts' => array() ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One compact scope definition.
	foreach ( $data['products'] as $product ) {
		$en  = (int) $product['en_id'];
		$de  = (int) $product['de_id'];
		$sku = (string) $product['sku'];
		fail( (int) pll_get_post( $en, 'de' ) === $de && get_post_meta( $en, '_sku', true ) === $sku && ! metadata_exists( 'post', $de, GERMAN ), "Product pair or German ACF owner differs for $en." );
		foreach ( array( $en, $de ) as $id ) {
			$post = get_post( $id );
			if ( ! $post instanceof \WP_Post || 'product' !== $post->post_type || 'publish' !== $post->post_status ) {
				throw new RuntimeException( esc_html( "Expected published product $id." ) );
			}
			$rows['products'][ $id ] = array( 'post_title' => $post->post_title, 'post_excerpt' => $post->post_excerpt, 'meta' => $meta( $id, PRODUCT_KEYS ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One product state row.
		}
	}
	foreach ( $data['shop_meta'] as $shop ) {
		$id                        = (int) $shop['id'];
		$rows['shop_pages'][ $id ] = array( 'meta' => $meta( $id, SHOP_KEYS ) );
	}
	$front    = (int) get_option( 'page_on_front' );
	$front_de = $front > 0 ? (int) pll_get_post( $front, 'de' ) : 0;
	foreach ( $content_ids as $id ) {
		$id = (int) $id;
		fail( ! ( $front > 0 && ( $id === $front || ( $front_de > 0 && $id === $front_de ) ) ), "Front page $id must not be rewritten." );
		$post = get_post( $id );
		if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status ) {
			throw new RuntimeException( esc_html( "Expected published content post $id." ) );
		}
		$rows['content_posts'][ $id ] = array( 'post_content' => $post->post_content, 'meta' => $meta( $id, I18N_KEYS ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One content state row.
	}
	return $rows;
}
/**
 * Compute the complete desired state from the preimage.
 *
 * @param array<string,mixed> $before Original scoped state.
 * @return array<string,mixed>
 */
function build_targets( array $before ): array {
	$data     = dataset();
	$next     = $before;
	$acf_copy = static function ( array $acf, array $copy ): array {
		$acf['product_short_intro']           = (string) $copy['post_excerpt'];
		$acf['value_prop']                    = is_array( $acf['value_prop'] ?? null ) ? $acf['value_prop'] : array();
		$acf['value_prop']['benefit_bullets'] = $copy['benefit_bullets'];
		foreach ( $copy['feature_patches'] ?? array() as $index => $patch ) {
			$i = (int) $index;
			if ( isset( $acf['feature_cards'][ $i ] ) && is_array( $acf['feature_cards'][ $i ] ) ) {
				$acf['feature_cards'][ $i ] = array_merge( $acf['feature_cards'][ $i ], $patch );
			}
		}
		foreach ( $copy['scenario_patches'] ?? array() as $index => $patch ) {
			$i = (int) $index;
			if ( ! isset( $acf['application_scenarios'][ $i ] ) || ! is_array( $acf['application_scenarios'][ $i ] ) ) {
				continue;
			}
			$scen =& $acf['application_scenarios'][ $i ];
			foreach ( array( 'title', 'fit', 'verdict' ) as $from ) {
				if ( isset( $patch[ $from ] ) ) {
					$scen[ 'scenario_' . $from ] = $patch[ $from ];
				}
			}
			if ( isset( $patch['situation'] ) ) {
				$to          = array_key_exists( 'scenario_situation', $scen ) || ! array_key_exists( 'scenario_body', $scen ) ? 'scenario_situation' : 'scenario_body';
				$scen[ $to ] = $patch['situation'];
			}
			foreach ( ( isset( $patch['checklist'] ) && is_array( $scen['scenario_checklist'] ?? null ) ) ? $patch['checklist'] : array() as $c_index => $text ) {
				$c = (int) $c_index;
				if ( isset( $scen['scenario_checklist'][ $c ] ) ) {
					$scen['scenario_checklist'][ $c ] = is_array( $scen['scenario_checklist'][ $c ] ) ? array_merge( $scen['scenario_checklist'][ $c ], array( 'check_text' => $text ) ) : $text;
				}
			}
		}
		foreach ( ( isset( $acf['stats_claim'] ) && is_array( $acf['stats_claim'] ) ) ? ( $copy['stats_claim_patches'] ?? array() ) : array() as $key => $value ) {
			$acf['stats_claim'][ $key ] = $value;
		}
		return $acf;
	};
	foreach ( $data['shop_meta'] as $shop ) {
		$id = (int) $shop['id'];
		$next['shop_pages'][ $id ]['meta'][ SHOP_KEYS[0] ] = array( 'exists' => true, 'value' => (string) $shop['seopress_title'] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One meta state pair.
		$next['shop_pages'][ $id ]['meta'][ SHOP_KEYS[1] ] = array( 'exists' => true, 'value' => (string) $shop['seopress_desc'] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One meta state pair.
	}
	foreach ( $data['products'] as $product ) {
		$sku = (string) $product['sku'];
		$en  = (int) $product['en_id'];
		$de  = (int) $product['de_id'];
		foreach ( array( $en, $de ) as $id ) {
			$lang                                    = $id === $en ? 'en' : 'de';
			$copy                                    = $product[ $lang ];
			$next['products'][ $id ]['post_excerpt'] = $copy['post_excerpt'];
			$next['products'][ $id ]['post_title']   = isset( $copy['post_title'] ) ? $copy['post_title'] : $before['products'][ $id ]['post_title'];

			$key = 'en' === $lang ? LEGACY : GERMAN;
			$raw = $before['products'][ $en ]['meta'][ $key ]['value'];
			fail( is_string( $raw ) && '' !== $raw, "Missing ACF JSON for $sku / $lang." );
			$acf     = (array) json_decode( (string) $raw, true, 512, JSON_THROW_ON_ERROR );
			$encoded = wp_json_encode( $acf_copy( $acf, $copy ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			fail( is_string( $encoded ), "Cannot encode ACF JSON for $sku / $lang." );
			$next['products'][ $en ]['meta'][ $key ] = array( 'exists' => true, 'value' => $encoded ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One meta state pair.
		}
		if ( isset( $data['faq_patches'][ $sku ] ) ) {
			$raw = $before['products'][ $en ]['meta'][ Faqs::META_KEY ]['value'];
			fail( is_string( $raw ), "Missing FAQ rows for $sku." );
			$faq_rows  = (array) json_decode( (string) $raw, true, 512, JSON_THROW_ON_ERROR );
			$citations = array();
			foreach ( $data['faq_patches'][ $sku ] as $index => $patch ) {
				$i = (int) $index;
				fail( isset( $faq_rows[ $i ] ) && is_array( $faq_rows[ $i ] ) && is_array( $faq_rows[ $i ]['citation'] ?? null ), "FAQ row $index missing for $sku." );
				$citations[ $i ] = $faq_rows[ $i ]['citation'];
				foreach ( $patch as $field => $text ) {
					fail( in_array( $field, array( 'question', 'answer', 'question_de', 'answer_de' ), true ), "Unsupported FAQ field $field for $sku." );
					$faq_rows[ $i ][ $field ] = (string) $text;
				}
			}
			$json    = Faqs::encode( $faq_rows );
			$decoded = (array) json_decode( $json, true, 512, JSON_THROW_ON_ERROR );
			foreach ( $citations as $i => $citation ) {
				fail( ( $decoded[ $i ]['citation'] ?? null ) === $citation, "FAQ citation changed for $sku / $i." );
			}
			$next['products'][ $en ]['meta'][ Faqs::META_KEY ] = array( 'exists' => true, 'value' => $json ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One meta state pair.
			$next['products'][ $de ]['meta'][ Faqs::META_KEY ] = array( 'exists' => true, 'value' => $json ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One meta state pair.
			$next['products'][ $en ]['meta'][ MANAGED ]        = array( 'exists' => true, 'value' => '1' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One meta state pair.
		}
	}
	foreach ( array_keys( $before['content_posts'] ) as $id ) {
		$id   = (int) $id;
		$html = (string) $before['content_posts'][ $id ]['post_content'];

		$next['content_posts'][ $id ]['post_content'] = rewrite_child_links( $html, (array) $data['child_to_lead_paths'] );
	}
	return $next;
}
/** Keep FAQ evidence capture explicit during publication and restoration. */
function explicit_capture(): void {
	global $wp_filter;
	foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
		foreach ( $wp_filter[ $hook ]->callbacks[10] ?? array() as $callback ) {
			$handler = $callback['function'];
			if ( is_array( $handler ) && $handler[0] instanceof PublicationModule && 'managed_documents' === $handler[1] ) {
				remove_action( $hook, $handler, 10 );
			}
		}
	}
}
/**
 * Write columns directly to preserve modification dates, then verify readback.
 *
 * @param array<string,mixed> $old     Current scoped state.
 * @param array<string,mixed> $targets Desired scoped state.
 */
function apply_state( array $old, array $targets ): int {
	global $wpdb;
	explicit_capture();
	$write_meta = static function ( array $from, array $to, int $id ): int {
		$count = 0;
		foreach ( $to as $key => $entry ) {
			fail( array_key_exists( $key, $from ), "Unknown metadata key $key for $id." );
			if ( $entry === $from[ $key ] ) {
				continue;
			}
			if ( $entry['exists'] ) {
				update_post_meta( $id, $key, wp_slash( $entry['value'] ) );
			} else {
				delete_post_meta( $id, $key );
			}
			++$count;
		}
		return $count;
	};

	$count = 0;
	foreach ( $targets['products'] as $id => $row ) {
		$id      = (int) $id;
		$from    = $old['products'][ $id ];
		$columns = array_filter( array( 'post_title' => $row['post_title'], 'post_excerpt' => $row['post_excerpt'] ), static fn( mixed $value, string|int $column ): bool => $from[ $column ] !== $value, ARRAY_FILTER_USE_BOTH ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One product column diff.
		if ( array() !== $columns ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Direct product columns preserve modification dates.
			fail( 1 === $wpdb->update( $wpdb->posts, $columns, array( 'ID' => $id ) ), "Cannot update product columns for $id." );
			clean_post_cache( $id );
			$count += count( $columns );
		}
		$count += $write_meta( $old['products'][ $id ]['meta'], $row['meta'], $id );
	}
	foreach ( $targets['shop_pages'] as $id => $row ) {
		$id     = (int) $id;
		$count += $write_meta( $old['shop_pages'][ $id ]['meta'], $row['meta'], $id );
	}
	foreach ( $targets['content_posts'] as $id => $row ) {
		$id = (int) $id;
		if ( $old['content_posts'][ $id ]['post_content'] !== $row['post_content'] ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Direct content column preserves modification dates.
			fail( 1 === $wpdb->update( $wpdb->posts, array( 'post_content' => $row['post_content'] ), array( 'ID' => $id ) ), "Cannot update content for $id." );
			clean_post_cache( $id );
			++$count;
		}
		$count += $write_meta( $old['content_posts'][ $id ]['meta'], $row['meta'], $id );
	}
	fail( capture_state( array_map( 'intval', array_keys( $targets['content_posts'] ) ) ) === $targets, 'Written state differs from the requested target.' );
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
	$tmp = tempnam( dirname( $file ), '.ticket07-' );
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
 */
function run( array $args ): void {
	$mode = array_shift( $args );
	if ( 'snapshot' === $mode && '--out' === ( $args[0] ?? null ) ) {
		array_shift( $args );
	}
	fail( in_array( $mode, array( 'snapshot', 'apply', 'restore' ), true ) && count( $args ) <= 1 && ( 'apply' === $mode || ! empty( $args[0] ) ), 'Use snapshot [--out] <file>, apply [<file>], or restore <file>.' );
	$file        = $args[0] ?? getenv( 'HOME' ) . '/de-linker-data/acceptance/ticket-07/pre-migration-snapshot.json';
	$data        = dataset();
	$content_ids = scoped_content_ids( $data );
	$ids         = array_values( array_unique( array_map( 'intval', array_merge( array_column( $data['products'], 'en_id' ), array_column( $data['products'], 'de_id' ), array_column( $data['shop_meta'], 'id' ), $content_ids ) ) ) );
	sort( $ids, SORT_NUMERIC );
	// Keep uncommitted rows out of persistent caches while other pages are read.
	global $wp_object_cache;
	$shared_cache    = $wp_object_cache;
	$wp_object_cache = clone $shared_cache; // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- This WP-CLI operation owns a private view of the native post caches.
	wp_cache_add_non_persistent_groups( array( 'posts', 'post_meta' ) );
	$changed = false;
	try {
		$result = NativeTransaction::run(
			static function () use ( $mode, $file, $data, $ids, $content_ids, &$changed ): string {
				global $wpdb;
				$list = implode( ',', array_map( 'intval', $ids ) );
				// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed integer scope from the approved dataset.
				fail( count( $ids ) === count( $wpdb->get_col( "SELECT ID FROM $wpdb->posts WHERE ID IN ($list) ORDER BY ID FOR UPDATE" ) ) && false !== $wpdb->query( "SELECT meta_id FROM $wpdb->postmeta WHERE post_id IN ($list) FOR UPDATE" ), 'Cannot lock the reviewed rows and their metadata.' );
				// phpcs:enable
				foreach ( $ids as $id ) {
					wp_cache_delete( $id, 'posts' );
					wp_cache_delete( $id, 'post_meta' );
				}
				if ( 'snapshot' === $mode && ! file_exists( $file ) ) {
					$now = capture_state( $content_ids );
					wp_mkdir_p( dirname( $file ) );
					save_receipt( $file, array( 'site' => get_option( 'home' ), 'before' => $now ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One receipt preimage.
					return 'saved ' . count( $data['products'] ) . ' product pairs, 2 shop roots and ' . count( $content_ids ) . ' content posts';
				}
				fail( is_file( $file ), 'A site-specific snapshot is required.' );
				$image = (array) json_decode( (string) file_get_contents( $file ), true, 512, JSON_THROW_ON_ERROR ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local recovery receipt.
				fail( get_option( 'home' ) === ( $image['site'] ?? null ), 'The recovery receipt belongs to another installation.' );
				$before      = (array) ( $image['before'] ?? array() );
				$content_ids = scoped_content_ids( $data, $before );
				$now         = capture_state( $content_ids );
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
				$languages       = new Languages();
				$tokenizer       = new HtmlTokenizer();
				$links           = new LinkLocalizer( $languages, $tokenizer );
				$rules           = Rules::load( WP_PLUGIN_DIR . '/linker-i18n/data' );
				$service         = new Translator( $languages, new Planner( new Segmenter( $tokenizer ), new Aligner() ), new Fields(), new State(), DeepSeekClient::from_environment( $rules ), new Validator( $rules ), new Twins( $languages, $links, new Projection( $languages ) ), $links );
				$content_current = array();
				foreach ( $data['content_post_ids'] as $content_id ) {
					$language = pll_get_post_language( (int) $content_id, 'slug' );
					$source   = 'de' === $language ? (int) pll_get_post( (int) $content_id, 'en' ) : ( 'en' === $language ? (int) $content_id : 0 );
					if ( $source > 0 && metadata_exists( 'post', $source, State::STATUS ) ) {
						$content_current[ $source ] = $service->current( State::POST, $source );
					}
				}
				$content_sources = array_keys( $content_current );
				$targets         = build_targets( $before );
				$fields          = apply_state( $now, $targets );
				$manifest        = Publication::catalog();
				foreach ( $data['products'] as $product ) {
					$sku  = (string) $product['sku'];
					$en   = (int) $product['en_id'];
					$faqs = Faqs::of( $en );
					if ( isset( $data['faq_patches'][ $sku ] ) || metadata_exists( 'post', $en, Faqs::META_KEY ) ) {
						EvidenceBindings::capture_faqs( $en );
					}
					fail( array() === $faqs || count( Publication::faqs_for( $en, $manifest ) ) >= 2, "Fewer than two published answers for $en." );
					fail( State::SYNCED === $service->adopt_current( State::POST, $en ) && $service->current( State::POST, $en ), "Cannot adopt reviewed product pair $en." );
				}
				foreach ( $content_sources as $source ) {
					$status = $service->adopt_current( State::POST, $source );
					fail( '' !== $status, "Cannot adopt content pair $source." );
					fail( true !== ( $content_current[ $source ] ?? false ) || ( State::SYNCED === $status && $service->current( State::POST, $source ) ), "Cannot adopt synced content pair $source." );
				}
				$after   = capture_state( $content_ids );
				$mutable = array_flip( array( EvidenceBindings::FAQ_META_KEY, '_linker_i18n_pair_json', '_linker_i18n_hash', State::STATUS, State::NOTE, State::UNITS, State::SOURCE_HASH ) );
				foreach ( $targets['products'] as $id => $row ) {
					$actual = $after['products'][ $id ];
					fail( $actual['post_title'] === $row['post_title'] && $actual['post_excerpt'] === $row['post_excerpt'] && array_diff_key( $row['meta'], $mutable ) === array_diff_key( $actual['meta'], $mutable ), "Product readback differs for $id." );
				}
				fail( $after['shop_pages'] === $targets['shop_pages'], 'Shop page metadata readback differs.' );
				fail( array_column( $after['content_posts'], 'post_content' ) === array_column( $targets['content_posts'], 'post_content' ), 'Content link readback differs.' );
				$image['after'] = $after;
				wp_mkdir_p( dirname( $file ) );
				save_receipt( $file, $image );
				return "published $fields fields; " . count( $data['products'] ) . ' translation pairs current';
			}
		);
	} finally {
		$wp_object_cache = $shared_cache; // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- Restore the process's original cache after the transaction closes.
		if ( $changed ) {
			foreach ( $ids as $id ) {
				clean_post_cache( $id );
			}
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

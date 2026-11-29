<?php
/**
 * Publish the engineering pages and correct the catalog fields in one transaction.
 *
 * Usage: wp eval-file batch-deepening-11-compliance-brand-compat-and-sku-fixes.php snapshot > before.json
 * wp eval-file batch-deepening-11-compliance-brand-compat-and-sku-fixes.php apply|restore before.json
 *
 * @package Linker\Migrate
 */

namespace Linker\Commerce\Migrate\Deepening11;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- WP-CLI prints native error messages, product IDs, and the selected page paths.

use Linker\Commerce\Mail\NativeTransaction;
use Linker\Commerce\Products\Publication\Module as PublicationModule;
use Linker\Commerce\Storefront\BrandCompatibilityProfiles;
use Linker\Commerce\Storefront\ComplianceHubs;
use Linker\I18n\Jobs;
use Linker\I18n\Languages;
use Linker\I18n\LinkLocalizer;
use Linker\I18n\Twins;
use Linker\I18n\Translation\{Aligner, DeepSeekClient, Fields, HtmlTokenizer, Planner, Rules, Segmenter, State, Translator, Validator};
use Linker\I18n\Woo\Projection;
use RuntimeException;
use WP_CLI;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

require_once __DIR__ . '/deepening-11-product-fields.php';

/**
 * Page pairs in parent-first order, using the native WordPress paths.
 *
 * @return array<string,array<string,array<string,string>>>
 */
function definitions(): array {
	$pairs = ComplianceHubs::definitions();
	foreach ( $pairs as $key => &$pair ) {
		foreach ( $pair as $lang => &$page ) {
			$page['parent'] = 'overview' === $key ? '' : $pairs['overview'][ $lang ]['slug'];
		}
		unset( $page );
	}
	unset( $pair );
	foreach ( BrandCompatibilityProfiles::pages() as $brand => $pair ) {
		foreach ( array( 'en', 'de' ) as $lang ) {
			$page                     = $pair[ $lang ];
			$pairs[ $brand ][ $lang ] = array(
				'slug'      => $brand,
				'title'     => $page['title'],
				'parent'    => 'de' === $lang ? 'wechselrichter-speicher-kompatibilitaet' : 'inverter-battery-compatibility',
				'content'   => '[linker_compatibility_matrix brand="' . $brand . '"]',
				'seo_title' => $page['seo_title'],
				'seo_desc'  => $page['seo_description'],
			);
		}
	}
	return $pairs;
}

/**
 * SEOPress metadata shared by search and social previews.
 *
 * @param array<string,string> $page Localized page definition.
 * @return array<string,string>
 */
function page_meta( array $page ): array {
	return array(
		'_wp_page_template'              => 'page-templates/empty.php',
		'_seopress_titles_title'         => $page['seo_title'],
		'_seopress_titles_desc'          => $page['seo_desc'],
		'_seopress_social_fb_title'      => $page['seo_title'],
		'_seopress_social_fb_desc'       => $page['seo_desc'],
		'_seopress_social_twitter_title' => $page['seo_title'],
		'_seopress_social_twitter_desc'  => $page['seo_desc'],
	);
}

/**
 * Native parent and child path for one language edition.
 *
 * @param array<string,string> $page Localized page definition.
 */
function page_path( array $page ): string {
	return ltrim( $page['parent'] . '/' . $page['slug'], '/' );
}

/**
 * Read the exact rows needed to restore a product field.
 *
 * @param int    $id Woo product post ID.
 * @param string $key Native metadata name.
 * @return array<int,array<string,string>>
 * @throws RuntimeException When the database read fails.
 */
function meta_rows( int $id, string $key ): array {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id,meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s ORDER BY meta_id", $id, $key ), ARRAY_A );
	if ( '' !== $wpdb->last_error ) {
		throw new RuntimeException( "Cannot read field $key for post $id." );
	}
	return $rows;
}

/**
 * Capture the fields and verify that the new page paths are free.
 *
 * @param array<string,array<string,array<string,string>>> $pairs Page definitions in parent-first order.
 * @return array<string,mixed>
 * @throws RuntimeException When a target page already exists.
 */
function snapshot( array $pairs ): array {
	foreach ( $pairs as $pair ) {
		foreach ( $pair as $page ) {
			if ( get_page_by_path( page_path( $page ), OBJECT, 'page' ) ) {
				throw new RuntimeException( 'Page already exists at ' . page_path( $page ) . '. Reuse the original snapshot.' );
			}
		}
	}
	$fields = array();
	foreach ( \linker_d11_product_changes() as $id => $changes ) {
		foreach ( $changes as $key => $target ) {
			$fields[ $id ][ $key ] = array(
				'before' => meta_rows( $id, $key ),
				'target' => $target,
			);
		}
	}
	return array(
		'home'   => get_option( 'home' ),
		'fields' => $fields,
	);
}

/** Use the native translator to record the existing German edition. */
function translator(): Translator {
	$languages = new Languages();
	$tokenizer = new HtmlTokenizer();
	$links     = new LinkLocalizer( $languages, $tokenizer );
	$rules     = Rules::load( WP_PLUGIN_DIR . '/linker-i18n/data' );
	return new Translator( $languages, new Planner( new Segmenter( $tokenizer ), new Aligner() ), new Fields(), new State(), DeepSeekClient::from_environment( $rules ), new Validator( $rules ), new Twins( $languages, $links, new Projection( $languages ) ), $links );
}

/** The batch writes both the reviewed translations and the associated document bindings. */
function pause_batch_hooks(): void {
	global $wp_filter;
	foreach ( array( 'pre_post_update', 'wp_after_insert_post' ) as $hook ) {
		foreach ( $wp_filter[ $hook ]->callbacks[10] ?? array() as $callback ) {
			$handler = $callback['function'];
			if ( is_array( $handler ) && $handler[0] instanceof Jobs ) {
				remove_action( $hook, $handler, 10 );
			}
		}
	}
	// The snapshot includes the reviewed evidence bindings as well as their source rows.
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
 * Find the published page that matches the reviewed edition.
 *
 * @param array<string,string> $page Expected page fields.
 * @param string               $lang Edition language.
 * @throws RuntimeException When an existing page differs from the reviewed content.
 */
function page_id( array $page, string $lang ): int {
	$post = get_page_by_path( page_path( $page ), OBJECT, 'page' );
	if ( ! $post ) {
		return 0;
	}
	if ( $post->post_title !== $page['title'] || $post->post_content !== $page['content'] || 'publish' !== $post->post_status || pll_get_post_language( $post->ID ) !== $lang ) {
		throw new RuntimeException( 'Page changed at ' . page_path( $page ) );
	}
	foreach ( page_meta( $page ) as $key => $value ) {
		if ( get_post_meta( $post->ID, $key, true ) !== $value ) {
			throw new RuntimeException( 'Page metadata changed at ' . page_path( $page ) );
		}
	}
	return (int) $post->ID;
}

/**
 * Create the localized edition under its native parent.
 *
 * @param array<string,string> $page Reviewed page fields.
 * @param string               $lang Edition language.
 * @throws RuntimeException When the parent, insertion or readback fails.
 */
function create_page( array $page, string $lang ): int {
	$parent = '' === $page['parent'] ? null : get_page_by_path( $page['parent'], OBJECT, 'page' );
	if ( '' !== $page['parent'] && ( ! $parent || pll_get_post_language( $parent->ID ) !== $lang ) ) {
		throw new RuntimeException( 'Missing localized parent for ' . page_path( $page ) );
	}
	$id = wp_insert_post(
		wp_slash(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_name'    => $page['slug'],
				'post_parent'  => $parent ? $parent->ID : 0,
				'post_title'   => $page['title'],
				'post_content' => $page['content'],
				'meta_input'   => page_meta( $page ),
			)
		),
		true
	);
	if ( is_wp_error( $id ) ) {
		throw new RuntimeException( $id->get_error_message() );
	}
	pll_set_post_language( $id, $lang );
	if ( page_id( $page, $lang ) !== $id ) {
		throw new RuntimeException( 'Cannot publish ' . page_path( $page ) );
	}
	return $id;
}

/**
 * Create and pair the editions, or remove them in child-first order.
 *
 * @param array<string,array<string,array<string,string>>> $pairs The eight reviewed pairs.
 * @param bool                                             $apply Publish the pages when true, restore their absence otherwise.
 * @throws RuntimeException When the translation or deletion fails.
 */
function write_pages( array $pairs, bool $apply ): int {
	$service = translator();
	$count   = 0;
	foreach ( $apply ? $pairs : array_reverse( $pairs ) as $pair ) {
		$ids = array();
		foreach ( $pair as $lang => $page ) {
			$ids[ $lang ] = page_id( $page, $lang );
		}
		if ( ! $apply ) {
			foreach ( array_filter( $ids ) as $id ) {
				if ( ! wp_delete_post( $id, true ) ) {
					throw new RuntimeException( "Cannot remove page $id." );
				}
				++$count;
			}
			continue;
		}
		foreach ( $ids as $lang => $id ) {
			if ( ! $id ) {
				$ids[ $lang ] = create_page( $pair[ $lang ], $lang );
				++$count;
			}
		}
		if ( (int) pll_get_post( $ids['en'], 'de' ) !== $ids['de'] ) {
			pll_save_post_translations( $ids );
		}
		if ( ! $service->current( State::POST, $ids['en'] ) ) {
			$service->adopt_current( State::POST, $ids['en'] );
		}
		if ( (int) pll_get_post( $ids['de'], 'en' ) !== $ids['en'] || ! $service->current( State::POST, $ids['en'] ) ) {
			throw new RuntimeException( 'Cannot record translation for ' . $pair['en']['slug'] );
		}
	}
	return $count;
}

/**
 * Write or restore exactly the catalog fields captured by the snapshot.
 *
 * @param array<int,array<string,array{target:mixed,before:array<int,array<string,string>>}>> $fields Target values and original database rows grouped by product ID.
 * @param bool                                                                                $apply Set the reviewed values when true, restore original rows otherwise.
 * @throws RuntimeException When a field was concurrently edited, cannot be written or fails readback.
 */
function write_fields( array $fields, bool $apply ): int {
	global $wpdb;
	$count = 0;
	foreach ( $fields as $id => $changes ) {
		$previous_count = $count;
		foreach ( $changes as $key => $field ) {
			$current = meta_rows( (int) $id, $key );
			$before  = $field['before'];
			$after   = array_fill( 0, max( 1, count( $before ) ), (string) maybe_serialize( $field['target'] ) );
			$applied = array_column( $current, 'meta_value' ) === $after;
			if ( $apply ? $applied : $current === $before ) {
				continue;
			}
			if ( $apply ? $current !== $before : ! $applied ) {
				throw new RuntimeException( "Field $key on post $id changed since the snapshot." );
			}
			if ( $apply ) {
				update_post_meta( $id, $key, wp_slash( $field['target'] ) );
			} else {
				delete_post_meta( $id, $key );
				foreach ( $before as $row ) {
					if ( false === $wpdb->insert(
						$wpdb->postmeta,
						$row + array(
							'post_id'  => $id,
							'meta_key' => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Restore a captured metadata row by its original ID.
						)
					) ) {
						throw new RuntimeException( "Cannot restore $key on post $id." );
					}
				}
			}
			$read = meta_rows( (int) $id, $key );
			if ( $apply ? array_column( $read, 'meta_value' ) !== $after : $read !== $before ) {
				throw new RuntimeException( "Readback failed for $key on post $id." );
			}
			++$count;
		}
		if ( $count !== $previous_count ) {
			clean_post_cache( $id );
			wc_delete_product_transients( $id );
		}
	}
	return $count;
}

( static function ( array $args ): void {
	$mode  = $args[0] ?? '';
	$pairs = definitions();
	if ( 'snapshot' === $mode ) {
		echo wp_json_encode( snapshot( $pairs ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR ) . "\n";
		return;
	}
	if ( ! in_array( $mode, array( 'apply', 'restore' ), true ) || empty( $args[1] ) ) {
		WP_CLI::error( 'Use snapshot or apply|restore <snapshot.json>.' );
	}
	$saved = json_decode( (string) file_get_contents( $args[1] ), true, 512, JSON_THROW_ON_ERROR ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Private local pre-image.
	if ( get_option( 'home' ) !== $saved['home'] ) {
		WP_CLI::error( 'Snapshot belongs to a different installation.' );
	}
	$apply = 'apply' === $mode;
	pause_batch_hooks();
	try {
		list( $pages, $fields ) = NativeTransaction::run(
			static fn(): array => array( write_pages( $pairs, $apply ), write_fields( $saved['fields'], $apply ) )
		);
	} finally {
		// A rolled-back write must also expire the object cache outside the database transaction.
		foreach ( array_keys( $saved['fields'] ) as $id ) {
			clean_post_cache( (int) $id );
		}
		wp_cache_set_posts_last_changed();
	}
	if ( $pages ) {
		foreach ( array_unique( array( 1000, (int) apply_filters( 'seopress_sitemaps_max_posts_per_sitemap', 1000 ) ) ) as $size ) { // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- SEOPress's native sitemap page size.
			delete_transient( 'seopress_sitemap_lastmod_all_page_' . $size );
		}
	}
	WP_CLI::success( sprintf( '%d changes (%d pages, %d catalog fields).', $pages + $fields, $pages, $fields ) );
} )( $args ?? array() );

<?php
/**
 * Publish Chester's localized profile, §1 of the sales terms, and registered preview artwork.
 *
 * WP-CLI: eval-file <script> snapshot [private-file] | apply|restore <private-file>
 *
 * @package Linker\Migrate
 */

namespace Linker\Commerce\Migrate\Deepening12;

use Linker\Commerce\Mail\NativeTransaction;
use Linker\I18n\Jobs;
use Linker\I18n\Languages;
use Linker\I18n\LinkLocalizer;
use Linker\I18n\Translation\{Aligner, DeepSeekClient, Fields, HtmlTokenizer, Planner, Rules, Segmenter, State, Translator, Validator};
use Linker\I18n\Twins;
use Linker\I18n\Woo\Projection;
use RuntimeException;
use WP_CLI;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}
require_once __DIR__ . '/deepening-12-social-artwork.php';

const PROFILE_BODY = '[linker_expert_profile]';
const PARENTS      = array(
	'en' => 862,
	'de' => 6865,
);
const TERMS        = array(
	'en' => 1674,
	'de' => 6825,
);

/**
 * SEO and sharing use the approved text for each language edition.
 *
 * @param string $lang Profile language.
 * @return array<string,string>
 */
function profile_meta( string $lang ): array {
	$title = 'en' === $lang ? 'Chester John — Storage Solutions Specialist | Linker' : 'Chester John — Spezialist für Speicherlösungen | Linker';
	$desc  = 'en' === $lang ? 'Chester John, Storage Solutions Specialist at Linker Technology GmbH in Barleben: 5–261 kWh sizing, OEM pairing, VDE/ZEREZ review, and 11 engineering guides.' : 'Chester John, Spezialist für Speicherlösungen bei Linker Technology GmbH in Barleben: 5–261 kWh Auslegung, Hersteller-Freigaben, VDE/ZEREZ und 11 Leitfäden.';
	return array(
		'_wp_page_template'              => 'page-templates/empty.php',
		'_seopress_titles_title'         => $title,
		'_seopress_titles_desc'          => $desc,
		'_seopress_social_fb_title'      => $title,
		'_seopress_social_fb_desc'       => $desc,
		'_seopress_social_twitter_title' => $title,
		'_seopress_social_twitter_desc'  => $desc,
	);
}

/**
 * Replace precisely the opening eligibility sentence and retain the rest of §1, markup included.
 *
 * @param string $body Full saved legal page.
 * @param string $lang Edition language.
 * @throws RuntimeException When the opening sentence is missing or ambiguous.
 */
function revised_terms( string $body, string $lang ): string {
	if ( 'en' === $lang ) {
		$original = 'All offers on de-linker.com are directed exclusively at businesses, installers, and EPCs.';
		$revised  = 'All offers on de-linker.com are directed exclusively at business customers (Unternehmer per § 14 BGB) — including solar installers, electrical contractors, EPC firms, system integrators, project developers, energy businesses, and commercial resellers or distribution partners. Commercial net pricing, availability, freight, and delivery schedules apply exclusively per formal written project quotation.';
	} else {
		$original = 'Alle Angebote auf de-linker.com richten sich ausschließlich an Unternehmen, Installateure und EPCs.';
		$revised  = 'Alle Angebote auf de-linker.com richten sich ausschließlich an Unternehmer im Sinne des § 14 BGB – insbesondere an Installations- und Elektrofachbetriebe, EPC-Unternehmen, Systemintegratoren, Projektentwickler, Energieunternehmen sowie gewerbliche Fachhändler und Wiederverkäufer. Netto-Projektpreise, Verfügbarkeit, Frachtkonditionen und Liefertermine gelten ausschließlich gemäß individuellem schriftlichem Projektangebot.';
	}
	if ( 1 === substr_count( $body, $revised ) ) {
		return $body;
	}
	if ( 1 !== substr_count( $body, $original ) ) {
		throw new RuntimeException( 'Cannot identify the original §1 eligibility sentence.' );
	}
	return str_replace( $original, $revised, $body );
}

/**
 * Find the author page using its verified native parent in the requested language.
 *
 * @param string $lang Edition language.
 * @throws RuntimeException When the parent identity has changed.
 */
function profile_id( string $lang ): int {
	$parent = get_post( PARENTS[ $lang ] );
	$slug   = 'en' === $lang ? 'about' : 'ueber-uns';
	if ( ! $parent || $slug !== $parent->post_name || pll_get_post_language( $parent->ID ) !== $lang ) {
		throw new RuntimeException( 'Missing localized About page.' );
	}
	$post = get_page_by_path( $slug . '/chester-john', OBJECT, 'page' );
	return $post ? (int) $post->ID : 0;
}

/**
 * Snapshot the edited native post fields and the translation baseline without changing row IDs.
 *
 * @param int    $id Native post ID, or zero for a missing profile.
 * @param string $lang Edition language.
 * @param bool   $profile Include profile presentation metadata.
 * @return array<string,mixed>
 * @throws RuntimeException When the expected page or metadata is unavailable.
 */
function edition( int $id, string $lang, bool $profile ): array {
	global $wpdb;
	$post = get_post( $id );
	if ( ! $post || 'page' !== $post->post_type || pll_get_post_language( $id ) !== $lang ) {
		throw new RuntimeException( 'Missing localized edition ' . (int) $id );
	}
	$keys = 'en' === $lang ? array( State::STATUS, State::NOTE ) : array( State::SOURCE_HASH, State::UNITS );
	if ( $profile ) {
		$keys = array_merge( $keys, array_keys( profile_meta( $lang ) ) );
	}
	$meta = array();
	foreach ( $keys as $key ) {
		$meta[ $key ] = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s ORDER BY meta_id", $id, $key ), ARRAY_A );
		if ( $wpdb->last_error ) {
			throw new RuntimeException( 'Cannot read native page metadata.' );
		}
	}
	return array(
		'id'           => $id,
		'post'         => array_intersect_key( $post->to_array(), array_flip( array( 'post_title', 'post_status', 'post_content', 'post_modified', 'post_modified_gmt' ) ) ),
		'meta'         => $meta,
		'translations' => pll_get_post_translations( $id ),
	);
}

/**
 * Capture the exact production data, scoped to this pair of profiles, both legal pages and their media.
 *
 * @return array<string,mixed>
 */
function snapshot(): array {
	$data = array(
		'home'     => get_option( 'home' ),
		'profiles' => array(),
		'terms'    => array(),
		'artwork'  => artwork_snapshot(),
	);
	foreach ( TERMS as $lang => $id ) {
		$profile_id                = profile_id( $lang );
		$data['profiles'][ $lang ] = $profile_id ? edition( $profile_id, $lang, true ) : null;
		$data['terms'][ $lang ]    = edition( $id, $lang, false );
		revised_terms( $data['terms'][ $lang ]['post']['post_content'], $lang );
	}
	return $data;
}

/**
 * Restore the original metadata values and IDs, preserving unrelated page or plugin metadata.
 *
 * @param int                                      $id Original post ID.
 * @param array<string,list<array<string,string>>> $meta Original metadata rows.
 * @throws RuntimeException When a native row cannot be recovered.
 */
function restore_meta( int $id, array $meta ): void {
	global $wpdb;
	foreach ( $meta as $key => $rows ) {
		$current = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s ORDER BY meta_id", $id, $key ), ARRAY_A );
		if ( $current === $rows ) {
			continue;
		}
		delete_post_meta( $id, $key );
		foreach ( $rows as $row ) {
			if ( false === $wpdb->insert(
				$wpdb->postmeta,
				array_merge(
					$row,
					array(
						'post_id'  => $id,
						'meta_key' => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Restoring the captured native row.
					)
				)
			) ) {
				throw new RuntimeException( 'Cannot restore page metadata.' );
			}
		}
		wp_cache_delete( $id, 'post_meta' );
	}
}

/**
 * Update only the specified fields. Avoid editorial revisions and preserve the original timestamps on restore.
 *
 * @param int                  $id Native page ID.
 * @param array<string,string> $fields Post columns to update.
 * @throws RuntimeException When the database update fails.
 */
function set_fields( int $id, array $fields ): void {
	global $wpdb;
	if ( false === $wpdb->update( $wpdb->posts, $fields, array( 'ID' => $id ) ) ) {
		throw new RuntimeException( 'Cannot update page ' . (int) $id );
	}
	clean_post_cache( $id );
}

/**
 * Apply or restore the approved two-language change after checking for intervening edits.
 *
 * @param array<string,array<string,mixed>> $pages Original legal editions.
 * @param bool                              $apply Publish the new text, or restore the originals.
 * @throws RuntimeException When a later editorial change would be overwritten.
 */
function change_legal( array $pages, bool $apply ): int {
	$count = 0;
	foreach ( $pages as $lang => $record ) {
		$id     = TERMS[ $lang ];
		$post   = get_post( $id );
		$before = $record['post']['post_content'];
		$after  = revised_terms( $before, $lang );
		if ( ! $post || 'page' !== $post->post_type || pll_get_post_language( $id ) !== $lang ) {
			throw new RuntimeException( 'Missing legal page.' );
		}
		$current = $post->post_content;
		$wanted  = $apply ? $after : $before;
		if ( $current !== $wanted ) {
			if ( ( $apply ? $before : $after ) !== $current ) {
				throw new RuntimeException( 'Sales terms have been edited since the snapshot.' );
			}
			set_fields(
				$id,
				array(
					'post_content'      => $wanted,
					'post_modified'     => $apply ? current_time( 'mysql' ) : $record['post']['post_modified'],
					'post_modified_gmt' => $apply ? current_time( 'mysql', true ) : $record['post']['post_modified_gmt'],
				)
			);
			++$count;
		}
		if ( ! $apply ) {
			restore_meta( $id, $record['meta'] );
		}
	}
	return $count;
}

/**
 * Save or restore the native bilingual author profile.
 *
 * @param array<string,array<string,mixed>|null> $profiles The two captured profiles.
 * @param bool                                   $apply Publish the profiles, or restore their previous state.
 * @throws RuntimeException When a native profile cannot be published or restored.
 */
function change_profiles( array $profiles, bool $apply ): int {
	$count = 0;
	$ids   = array();
	foreach ( $profiles as $lang => $record ) {
		$id     = profile_id( $lang );
		$fields = array(
			'post_title'   => 'Chester John',
			'post_status'  => 'publish',
			'post_content' => PROFILE_BODY,
		);
		$meta   = profile_meta( $lang );
		if ( $record && ( ! $id || $id !== $record['id'] ) ) {
			throw new RuntimeException( 'The profile identity has changed.' );
		}
		if ( ! $id && ! $apply ) {
			continue;
		}
		if ( ! $id ) {
			$id = wp_insert_post(
				wp_slash(
					$fields + array(
						'post_type'   => 'page',
						'post_name'   => 'chester-john',
						'post_parent' => PARENTS[ $lang ],
						'meta_input'  => $meta,
					)
				),
				true
			);
			if ( is_wp_error( $id ) ) {
				throw new RuntimeException( esc_html( $id->get_error_message() ) );
			}
			pll_set_post_language( $id, $lang );
			++$count;
		} else {
			$post = get_post( $id );
			if ( ! $post ) {
				throw new RuntimeException( 'Missing author page.' );
			}
			$live      = array_intersect_key( $post->to_array(), $fields );
			$published = ! array_diff_assoc( $fields, $live );
			if ( ! $published && ( ! $record || array_diff_assoc( $live, $record['post'] ) ) ) {
				throw new RuntimeException( 'The author page has been edited since the snapshot.' );
			}
			if ( ! $apply ) {
				if ( ! $record ) {
					foreach ( $meta as $key => $value ) {
						if ( get_post_meta( $id, $key, true ) !== $value ) {
							throw new RuntimeException( 'The published profile metadata has changed.' );
						}
					}
					if ( ! wp_delete_post( $id, true ) ) {
						throw new RuntimeException( 'Cannot remove the new profile.' );
					}
					++$count;
				} else {
					if ( array_diff_assoc( $record['post'], $post->to_array() ) ) {
						set_fields( $id, $record['post'] );
						++$count;
					}
					restore_meta( $id, $record['meta'] );
					if ( pll_get_post_translations( $id ) !== $record['translations'] ) {
						pll_save_post_translations( $record['translations'] );
					}
				}
				continue;
			}
			if ( ! $published ) {
				set_fields(
					$id,
					$fields + array(
						'post_modified'     => current_time( 'mysql' ),
						'post_modified_gmt' => current_time( 'mysql', true ),
					)
				);
				++$count;
			}
			foreach ( $meta as $key => $value ) {
				if ( get_post_meta( $id, $key, true ) !== $value ) {
					update_post_meta( $id, $key, wp_slash( $value ) );
					++$count;
				}
			}
		}
		if ( profile_id( $lang ) !== $id || pll_get_post_language( $id ) !== $lang ) {
			throw new RuntimeException( 'Profile path or language differs from its definition.' );
		}
		$ids[ $lang ] = $id;
	}
	if ( $apply && (int) pll_get_post( $ids['en'], 'de' ) !== $ids['de'] ) {
		pll_save_post_translations( $ids );
	}
	return $count;
}

/** Record the already-reviewed native language pair through the translator's public API. */
function translator(): Translator {
	$languages = new Languages();
	$tokenizer = new HtmlTokenizer();
	$links     = new LinkLocalizer( $languages, $tokenizer );
	$rules     = Rules::load( WP_PLUGIN_DIR . '/linker-i18n/data' );
	return new Translator( $languages, new Planner( new Segmenter( $tokenizer ), new Aligner() ), new Fields(), new State(), DeepSeekClient::from_environment( $rules ), new Validator( $rules ), new Twins( $languages, $links, new Projection( $languages ) ), $links );
}

( static function ( array $args ): void {
	$mode = $args[0] ?? '';
	$file = $args[1] ?? '';
	if ( 'snapshot' === $mode ) {
		$json = wp_json_encode( snapshot(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR ) . "\n";
		if ( '' === $file ) {
			echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WP-CLI JSON only.
		} else {
			umask( 0077 );
			$handle = fopen( $file, 'xb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( ! $handle || strlen( $json ) !== fwrite( $handle, $json ) || ! fclose( $handle ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				WP_CLI::error( 'Cannot write private snapshot. Use a new filename.' );
			}
		}
		return;
	}
	if ( ! in_array( $mode, array( 'apply', 'restore' ), true ) || ! $file ) {
		WP_CLI::error( 'Use snapshot [private-file] or apply|restore <private-file>.' );
	}
	$saved = json_decode( image_bytes( $file ), true, 512, JSON_THROW_ON_ERROR );
	if ( get_option( 'home' ) !== $saved['home'] ) {
		WP_CLI::error( 'Snapshot belongs to a different site.' );
	}
	global $wp_filter;
	foreach ( array( 'pre_post_update', 'wp_after_insert_post' ) as $hook ) {
		foreach ( $wp_filter[ $hook ]->callbacks[10] ?? array() as $callback ) {
			$handler = $callback['function'];
			if ( is_array( $handler ) && $handler[0] instanceof Jobs ) {
				remove_action( $hook, $handler, 10 );
			}
		}
	}
	$apply = 'apply' === $mode;
	$undo  = array();
	try {
		list( $pages, $legal, $media ) = NativeTransaction::run(
			static function () use ( $saved, $apply, &$undo ): array {
				$pages = change_profiles( $saved['profiles'], $apply );
				$legal = change_legal( $saved['terms'], $apply );
				if ( $apply ) {
					$service = translator();
					foreach ( array( profile_id( 'en' ), TERMS['en'] ) as $en ) {
						if ( ! $service->current( State::POST, $en ) ) {
							$service->adopt_current( State::POST, $en );
						}
						if ( ! $service->current( State::POST, $en ) ) {
							throw new RuntimeException( 'Cannot adopt the reviewed translation for ' . (int) $en );
						}
					}
				}
				return array( $pages, $legal, write_artwork( $saved['artwork'], $apply ? 'after' : 'before', $undo ) );
			}
		);
	} catch ( \Throwable $error ) {
		foreach ( $undo as $path => $bytes ) {
			replace_image( $path, $bytes );
		}
		wp_cache_flush();
		throw $error;
	}
	if ( $pages || $legal || $media ) {
		flush_rewrite_rules( false );
		foreach ( array_unique( array( 1000, (int) apply_filters( 'seopress_sitemaps_max_posts_per_sitemap', 1000 ) ) ) as $size ) { // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- SEOPress's native page sitemap.
			delete_transient( 'seopress_sitemap_lastmod_all_page_' . $size );
		}
		do_action( 'litespeed_purge_all' ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Purge both the new shared footer and the updated page heads.
	}
	WP_CLI::success( sprintf( '%d changes (%d profile changes, %d legal pages, %d image files).', $pages + $legal + $media, $pages, $legal, $media ) );
} )( $args ?? array() );

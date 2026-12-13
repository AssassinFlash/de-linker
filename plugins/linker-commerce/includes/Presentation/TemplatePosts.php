<?php
/**
 * Native template post identities shared by sync, drift and rollback.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use WP_Post;

/** The published assignment and tool slugs have different status rules. */
final class TemplatePosts {
	/** LiveCanvas dynamic template post type. */
	public const POST_TYPE = 'lc_dynamic_template';

	/**
	 * Only a positive post ID confirms a native insert or update.
	 *
	 * @param int|\WP_Error $result WordPress post write result.
	 * @param string        $failure Context for the command log.
	 * @return positive-int
	 * @throws \RuntimeException On a refused write or absent post ID.
	 */
	public static function written_id( int|\WP_Error $result, string $failure ): int {
		if ( is_wp_error( $result ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Operator diagnostic.
			throw new \RuntimeException( $failure . ': ' . $result->get_error_message() );
		}
		if ( $result <= 0 ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Operator diagnostic.
			throw new \RuntimeException( $failure . ': no post ID' );
		}
		return $result;
	}

	/**
	 * Scan all published owners with primed meta, independent of the active language.
	 *
	 * @return array<int, WP_Post>
	 */
	public static function published(): array {
		return get_posts(
			array(
				'post_type'              => self::POST_TYPE,
				'post_status'            => 'publish',
				'posts_per_page'         => -1,
				'lang'                   => '',
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'update_post_meta_cache' => true,
			)
		);
	}

	/**
	 * The live template of a slug, 0 when there is none. The lookup is sync's
	 * own (template_by_slug reads every status, because a tool page's template
	 * is found by its post name and updated in place either way).
	 *
	 * @param string $slug Template slug (the post name).
	 */
	public static function existing_id_by_slug( string $slug ): int {
		$post = self::template_by_slug( $slug );
		return null === $post ? 0 : (int) $post->ID;
	}

	/**
	 * A template of any status matching the native tool slug, or null.
	 *
	 * @param string $slug Template slug (the post name).
	 */
	public static function template_by_slug( string $slug ): ?WP_Post {
		$posts = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'any',
				'name'           => $slug,
				'posts_per_page' => 1,
			)
		);

		return $posts[0] ?? null;
	}

	/**
	 * The published template assigned to a LiveCanvas meta key, or 0.
	 *
	 * @param string $meta Assignment meta (is_cart_page, …).
	 */
	public static function existing_id( string $meta ): int {
		$posts = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'meta_key'       => $meta, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- LiveCanvas's own lookup.
				'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- LiveCanvas stores the assignment as "1".
				'posts_per_page' => 1,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);
		return isset( $posts[0] ) ? (int) $posts[0]->ID : 0;
	}

	/**
	 * The German twin of an English post, by Polylang's translation group, or 0.
	 *
	 * The one lookup every German twin goes through. There is no slug fallback
	 * here: the German post's name is derived from its German title (Twins), so
	 * a same-slug lookup would miss it, and without the language layer there is
	 * no German page type for a twin to serve.
	 *
	 * @param int $english English post id.
	 */
	public static function german_twin( int $english ): int {
		if ( ! function_exists( 'pll_get_post' ) ) {
			return 0;
		}
		return (int) pll_get_post( $english, 'de' );
	}

	/**
	 * Resolves the English source slug, then its native translation pair.
	 * German page renames must not detach the template that present owns.
	 *
	 * @param string $page_slug Page slug.
	 * @param string $language  `en` or `de`.
	 */
	public static function page_id( string $page_slug, string $language ): int {
		$posts = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'name'           => $page_slug,
				'posts_per_page' => -1,
				'lang'           => '', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Polylang's own query var; without Polylang WordPress ignores it.
			)
		);
		if ( ! function_exists( 'pll_get_post_language' ) ) {
			return isset( $posts[0] ) ? (int) $posts[0]->ID : 0;
		}
		foreach ( $posts as $post ) {
			if ( 'en' === pll_get_post_language( $post->ID ) && 'en' !== $language && function_exists( 'pll_get_post' ) ) {
				$id = pll_get_post( $post->ID, $language );
				if ( $id > 0 && get_post( $id ) instanceof WP_Post ) {
					return $id;
				}
			}
			if ( pll_get_post_language( $post->ID ) === $language ) {
				return (int) $post->ID;
			}
		}

		return 0;
	}
}

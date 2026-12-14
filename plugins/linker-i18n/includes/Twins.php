<?php
/**
 * Writes German versions of English posts and terms.
 *
 * @package Linker\I18n
 */

declare( strict_types = 1 );

namespace Linker\I18n;

use Linker\I18n\Translation\Fields;
use Linker\I18n\Woo\Projection;

/**
 * Creates and updates the German version of an English object: a post or
 * term of its own, in Polylang's translation group, with the English
 * object's structure (parent, order, template, image, categories,
 * attributes, LiveCanvas settings) and the German text it is given.
 *
 * A new German object gets its slug in a second step, once it has its
 * language, so a slug shared with the English object is allowed
 * (docs/research/2026-10-09/i18n-opensource-replication.md §5.3). Content is
 * written without WordPress's HTML filter: it is the English content's
 * markup, which an editor allowed to post unfiltered HTML wrote, and
 * background jobs run without a user, for whom kses would strip the
 * LiveCanvas scripts and styles.
 */
final class Twins {

	/**
	 * Meta copied from the English post as it is: the page template, the
	 * featured image (media is not translated), LiveCanvas's switch and
	 * template choice (`_lc_livecanvas_enabled`, `lc_use_template_of_slug`;
	 * LiveCanvas 4.9.3 livecanvas-plugin-index.php:233, modules/templating.php:110),
	 * and `_linker_post_css`, the per-post extracted stylesheet meta.
	 */
	private const COPIED_META = array( '_wp_page_template', '_thumbnail_id', '_lc_livecanvas_enabled', 'lc_use_template_of_slug', '_linker_post_css' );

	/**
	 * Meta mirrored as a whole key: copied when the English post carries it,
	 * deleted from the German twin when it does not. The indexing override
	 * `_seopress_robots_index = yes` is the owner's per-page ruling (the
	 * English thank-you page carries it, 2026-10-29), and a twin that keeps
	 * its own value after the English page drops it would split the pair's
	 * indexing policy — the copied-only-when-present rule above cannot remove
	 * a key, so these keys get both directions (SEOPress 10.3 reads the meta
	 * per post, src/Services/Options/TitleOption.php::getTaxNoIndex and its
	 * post twin; it is the only `_seopress_robots%` key in use on the site).
	 */
	private const MIRRORED_META = array( '_seopress_robots_index' );

	/**
	 * Term meta copied from the English term as it is: WooCommerce's
	 * category order, display type and image (media is not translated).
	 */
	private const COPIED_TERM_META = array( 'order', 'display_type', 'thumbnail_id' );

	/**
	 * Term meta mirrored as a whole key in the translation path. The category
	 * value also gates this PR's blog-category schema, so its presence and
	 * absence must be symmetric.
	 */
	private const MIRRORED_TERM_META = array( '_seopress_robots_index' );

	/**
	 * Post types whose `is_*` meta says where LiveCanvas uses them
	 * (is_header, is_single_product, …). The German copy needs it too: on a
	 * German page Polylang shows LiveCanvas only German partials and
	 * templates (LiveCanvas 4.9.3 modules/templating.php:149).
	 */
	private const LIVECANVAS_TYPES = array( 'lc_partial', 'lc_dynamic_template' );

	/**
	 * The published posts and their category, as the pre-cutover snapshot
	 * records them (docs/debt/DE-PARITY-2026-10-13.md §2: posts 551–560 on
	 * terms 10–14, two posts each). The live database no longer has these
	 * rows, so a repair cannot discover them from the term.
	 *
	 * The ids are the live snapshot's, not a sequence a fresh install mints.
	 * restore_post_category() and assign_term() only write when the post
	 * really is a post and the term still carries the snapshot's slug
	 * (POST_CATEGORY_SLUGS), so a database whose ids landed elsewhere is
	 * left alone.
	 *
	 * @var array<int, int>
	 */
	public const POST_CATEGORIES = array(
		551 => 10,
		552 => 10,
		553 => 11,
		554 => 11,
		555 => 12,
		556 => 12,
		557 => 13,
		558 => 13,
		559 => 14,
		560 => 14,
	);

	/**
	 * The slug each snapshot category term must still have (the live German
	 * archives answer on these; docs/debt/DE-PARITY-2026-10-13.md §4.1). A
	 * term id holding another slug is a different object in this database,
	 * and the repair must not hang posts 551–560 on it.
	 *
	 * @var array<int, string>
	 */
	private const POST_CATEGORY_SLUGS = array(
		10 => 'system-design',
		11 => 'battery-storage-blog',
		12 => 'installation-commissioning',
		13 => 'monitoring-energy-management',
		14 => 'applications-blog',
	);

	/**
	 * The slug a snapshot term must hold, empty when the id is not a
	 * snapshot term at all. One lookup for both guards (restore_post_category()
	 * and assign_term()), so the two can never drift apart; the empty answer
	 * matches no real slug and skips the write.
	 *
	 * @param int $term_id Term ID.
	 */
	private static function snapshot_slug( int $term_id ): string {
		return self::POST_CATEGORY_SLUGS[ $term_id ] ?? '';
	}

	/**
	 * Whether this class is writing (its own saves are not edits by a person).
	 *
	 * @var bool
	 */
	private bool $writing = false;

	/**
	 * Whether the post currently carries no category at all.
	 *
	 * The runtime hooks (post() and assign_term()) are fill-only: they write
	 * the snapshot's category only into emptiness, never over something. Any
	 * category already on the post — a previous repair's or an editor's — is
	 * left alone, so a person's manual categorization survives later
	 * translates (docs/specs/9-i18n.md, 2026-10-15 修订: the runtime hooks
	 * restore only while the post has no categories; repair-post-categories,
	 * the migration's authority, stays full and does not consult this check).
	 *
	 * @param int $post_id Post ID.
	 */
	private function post_has_no_category( int $post_id ): bool {
		$terms = get_the_terms( $post_id, 'category' );
		return false === $terms || array() === $terms;
	}

	/**
	 * Sets up the writer.
	 *
	 * @param Languages     $languages  The site's languages.
	 * @param LinkLocalizer $links      Rewrites links to German pages.
	 * @param Projection    $projection Copies a product's commerce fields.
	 */
	public function __construct(
		private readonly Languages $languages,
		private readonly LinkLocalizer $links,
		private readonly Projection $projection
	) {}

	/**
	 * Whether this class is writing right now.
	 */
	public function writing(): bool {
		return $this->writing;
	}

	/**
	 * Creates or updates the German version of an English post.
	 *
	 * @param int                   $source_id English post ID.
	 * @param array<string, string> $values    German values: post_title, post_excerpt, post_content, meta:<key>.
	 * @param string|null           $slug      Reviewed German slug; otherwise derived from the German title.
	 * @param bool                  $localize Whether whole-field link localisation is needed (imports/new content).
	 * @return int German post ID.
	 * @throws \RuntimeException When WordPress refuses the post.
	 */
	public function post( int $source_id, array $values, ?string $slug = null, bool $localize = true ): int {
		$source = get_post( $source_id );
		if ( ! $source instanceof \WP_Post ) {
			throw new \RuntimeException( esc_html( sprintf( 'No post %d.', $source_id ) ) );
		}
		$twin = $this->languages->post_translation( $source_id, Languages::TARGET );
		if ( null !== $slug ) {
			$german_slug = GermanSlugs::translated( $slug );
			$current     = null === $twin ? null : get_post( $twin );
			// Repeat imports can still carry the pre-migration English slug.
			// Preserve an established German address when that old value returns.
			$slug = $current instanceof \WP_Post && $german_slug !== $slug && GermanSlugs::translated( $current->post_name ) === $current->post_name ? null : $german_slug;
		}
		$postarr       = array(
			'post_type'      => $source->post_type,
			'post_status'    => $source->post_status,
			'post_author'    => $source->post_author,
			'post_parent'    => $this->parent( $source ),
			'menu_order'     => $source->menu_order,
			'comment_status' => $source->comment_status,
			'ping_status'    => $source->ping_status,
			'post_password'  => $source->post_password,
			'post_title'     => $values['post_title'] ?? '',
			'post_excerpt'   => $localize ? $this->links->localize( $values['post_excerpt'] ?? '' ) : ( $values['post_excerpt'] ?? '' ),
			'post_content'   => $localize ? $this->links->localize( $values['post_content'] ?? '' ) : ( $values['post_content'] ?? '' ),
		);
		$this->writing = true;
		$kses          = $this->suspend_kses();
		$defaulting    = $this->suspend_default_category();
		try {
			// Before the insert. wp_insert_post() gives a new post with no
			// category the default one, and Polylang's taxonomy sync
			// (sync on, Setup::OPTIONS) then writes that empty category
			// back onto the English post. The snapshot's category has to
			// be on the English post first, so the sync copies it instead
			// of clearing it. Measured on the 2026-10-14 cutover: categories
			// were imported before posts 551–560, and those posts then had
			// no category.
			// Fill-only: the write happens only while neither the English
			// post nor its German version carries a category — anything
			// already there is an editor's choice (or an earlier repair)
			// and must stay (docs/specs/9-i18n.md, 2026-10-15 修订).
			if ( $this->post_has_no_category( $source_id ) && ( null === $twin || $this->post_has_no_category( $twin ) ) ) {
				$this->restore_post_category( $source_id );
			}
			if ( null === $twin ) {
				$postarr['post_date']     = $source->post_date;
				$postarr['post_date_gmt'] = $source->post_date_gmt;
				$twin                     = $this->insert( $postarr );
				$this->ensure_post_pair( $source_id, $twin );
				$this->update(
					array(
						'ID'        => $twin,
						'post_name' => $slug ?? GermanSlugs::from_title( $postarr['post_title'] ),
					)
				);
			} else {
				$update = array( 'ID' => $twin ) + $postarr;
				if ( null !== $slug ) {
					// An adopt() that names a slug renames the German version:
					// the migration is the authority for it (a re-run after a
					// slug correction must take, or the first run's slug stays
					// forever). translate() passes none and keeps the slug.
					$update['post_name'] = $slug;
				}
				$this->ensure_post_pair( $source_id, $twin );
				$this->update( $update );
			}
			$this->meta( $source, $twin, $values );
			$this->terms( $source, $twin );
			if ( is_post_type_hierarchical( $source->post_type ) ) {
				$this->adopt_children( $source_id, $twin );
			}
		} finally {
			$this->restore_kses( $kses );
			$this->restore_default_category( $defaulting );
			$this->writing = false;
		}
		if ( 'product' === $source->post_type ) {
			$this->projection->project( $source_id );
		}
		return $twin;
	}

	/**
	 * Suspends WooCommerce's default-category forcing while the German
	 * product's terms mirror the English ones: an empty list is the English
	 * product having none, and the forced default is an English term - its
	 * assignment would make Polylang's term sync create the German default
	 * term, a category the site's German has no use for (the ones language
	 * creation makes are removed by Setup::drop_default_terms()).
	 *
	 * @return bool Whether the hook was there.
	 */
	private function suspend_default_category(): bool {
		return remove_action( 'set_object_terms', array( \WC_Post_Data::class, 'force_default_term' ), 10 );
	}

	/**
	 * Puts the suspended hook back.
	 *
	 * @param bool $suspended What suspend_default_category() returned.
	 */
	private function restore_default_category( bool $suspended ): void {
		if ( $suspended ) {
			add_action( 'set_object_terms', array( \WC_Post_Data::class, 'force_default_term' ), 10, 5 );
		}
	}

	/**
	 * Creates or updates the German version of an English term.
	 *
	 * @param int                   $term_id English term ID.
	 * @param array<string, string> $values  German values: name, description.
	 * @param string|null           $slug    Slug of a new German term; the German name's by default.
	 * @param bool                  $localize Whether whole-field link localisation is needed.
	 * @return int German term ID.
	 * @throws \RuntimeException When WordPress refuses the term.
	 */
	public function term( int $term_id, array $values, ?string $slug = null, bool $localize = true ): int {
		$source = get_term( $term_id );
		if ( ! $source instanceof \WP_Term ) {
			throw new \RuntimeException( esc_html( sprintf( 'No term %d.', $term_id ) ) );
		}
		$twin          = $this->languages->term_translation( $term_id, Languages::TARGET );
		$parent        = 0 === $source->parent ? 0 : absint( $this->languages->term_translation( $source->parent, Languages::TARGET ) );
		$args          = array(
			'name'        => $values['name'] ?? $source->name,
			'description' => $localize ? $this->links->localize( $values['description'] ?? '' ) : ( $values['description'] ?? '' ),
			'parent'      => $parent,
		);
		$this->writing = true;
		$kses          = $this->suspend_kses();
		$defaulting    = $this->suspend_default_category();
		try {
			if ( null === $twin ) {
				// A placeholder slug first: the German slug may equal the English one,
				// which is allowed only once the term has its language (SameSlug\TermSlugs).
				$created = wp_insert_term( wp_slash( $args['name'] ), $source->taxonomy, wp_slash( array( 'slug' => 'linker-i18n-' . wp_generate_uuid4() ) + $args ) );
				if ( is_wp_error( $created ) ) {
					throw new \RuntimeException( esc_html( $created->get_error_message() ) );
				}
				$twin = (int) $created['term_id'];
				$this->ensure_term_pair( $term_id, $twin );
				$args['slug'] = null === $slug ? GermanSlugs::from_title( $args['name'] ) : GermanSlugs::translated( $slug );
			} else {
				$this->ensure_term_pair( $term_id, $twin );
				if ( null !== $slug ) {
					// An adopt() that names a slug renames the German term:
					// the migration is the authority for it (a re-run after a
					// slug correction must take, or the first run's slug stays
					// forever). translate() passes none and keeps the slug.
					$current     = get_term( $twin, $source->taxonomy );
					$german_slug = GermanSlugs::translated( $slug );
					if ( ! $current instanceof \WP_Term || $german_slug === $slug || GermanSlugs::translated( $current->slug ) !== $current->slug ) {
						$args['slug'] = $german_slug;
					}
				}
			}
			$updated = wp_update_term( $twin, $source->taxonomy, wp_slash( $args ) );
			if ( is_wp_error( $updated ) ) {
				throw new \RuntimeException( esc_html( $updated->get_error_message() ) );
			}
			foreach ( self::COPIED_TERM_META as $key ) {
				$value = get_term_meta( $term_id, $key, true );
				if ( '' !== $value ) {
					update_term_meta( $twin, $key, $value );
				}
			}
			foreach ( self::MIRRORED_TERM_META as $key ) {
				$value = get_term_meta( $term_id, $key, true );
				if ( is_string( $value ) && '' !== $value ) {
					update_term_meta( $twin, $key, $value );
				} else {
					delete_term_meta( $twin, $key );
				}
			}
			// On every write, not only the first: the German term may already
			// exist when the English posts get their categories (the
			// migration creates the term before the posts), and a later
			// adopt() must put the posts back. Polylang's term sync runs on
			// set_object_terms while writing is still true, so it does not
			// treat this as a person's edit. assign_term() itself is
			// fill-only (docs/specs/9-i18n.md, 2026-10-15 修订): it writes only a
			// post that carries no category on either side.
			$this->assign_term( $source );
		} finally {
			$this->restore_kses( $kses );
			$this->restore_default_category( $defaulting );
			$this->writing = false;
		}
		return $twin;
	}

	/**
	 * Gives the German post the status of the English one, when it has a
	 * German post: an English page taken offline takes its German page with it.
	 *
	 * @param int $source_id English post ID.
	 */
	public function follow_status( int $source_id ): void {
		$source = get_post( $source_id );
		$twin   = $this->languages->post_translation( $source_id, Languages::TARGET );
		if ( ! $source instanceof \WP_Post || null === $twin || get_post_status( $twin ) === $source->post_status ) {
			return;
		}
		$this->writing = true;
		try {
			if ( 'trash' === $source->post_status ) {
				wp_trash_post( $twin );
			} else {
				$this->update(
					array(
						'ID'          => $twin,
						'post_status' => $source->post_status,
					)
				);
			}
		} finally {
			$this->writing = false;
		}
	}

	/**
	 * Makes an English post and its German version a proper Polylang pair:
	 * both carry their language and the translation group names them.
	 *
	 * A source without a language is the snapshot's LiveCanvas partial
	 * (a header or footer arrives languageless); Polylang's
	 * pll_save_post_translations() silently skips a languageless member,
	 * which left the German partial unpaired and LiveCanvas's ID-ordered
	 * partial lookup grabbing it for every language. The source is English,
	 * so it says so before pairing, and an update of an already-written pair
	 * repairs the languages the same way.
	 *
	 * @param int $source_id English post ID.
	 * @param int $twin      German post ID.
	 */
	private function ensure_post_pair( int $source_id, int $twin ): void {
		if ( Languages::SOURCE !== $this->languages->of_post( $source_id ) ) {
			$this->languages->set_post_language( $source_id, Languages::SOURCE );
		}
		if ( Languages::TARGET !== $this->languages->of_post( $twin ) ) {
			$this->languages->set_post_language( $twin, Languages::TARGET );
		}
		if ( null === $this->languages->post_translation( $source_id, Languages::TARGET ) ) {
			$this->languages->pair_posts( $source_id, $twin );
		}
	}

	/**
	 * The terms' counterpart of ensure_post_pair().
	 *
	 * @param int $term_id English term ID.
	 * @param int $twin    German term ID.
	 */
	private function ensure_term_pair( int $term_id, int $twin ): void {
		if ( Languages::SOURCE !== $this->languages->of_term( $term_id ) ) {
			$this->languages->set_term_language( $term_id, Languages::SOURCE );
		}
		if ( Languages::TARGET !== $this->languages->of_term( $twin ) ) {
			$this->languages->set_term_language( $twin, Languages::TARGET );
		}
		if ( null === $this->languages->term_translation( $term_id, Languages::TARGET ) ) {
			$this->languages->pair_terms( $term_id, $twin );
		}
	}

	/**
	 * Inserts a post.
	 *
	 * @param array<string, mixed> $postarr Post fields.
	 * @throws \RuntimeException When WordPress refuses it.
	 */
	private function insert( array $postarr ): int {
		$id = wp_insert_post( wp_slash( $postarr ), true );
		if ( is_wp_error( $id ) ) {
			throw new \RuntimeException( esc_html( $id->get_error_message() ) );
		}
		return $id;
	}

	/**
	 * Updates a post.
	 *
	 * @param array<string, mixed> $postarr Post fields with ID.
	 * @throws \RuntimeException When WordPress refuses it.
	 */
	private function update( array $postarr ): void {
		$id = wp_update_post( wp_slash( $postarr ), true );
		if ( is_wp_error( $id ) ) {
			throw new \RuntimeException( esc_html( $id->get_error_message() ) );
		}
	}

	/**
	 * The German parent of a post: the German version of its English parent.
	 *
	 * @param \WP_Post $source English post.
	 */
	private function parent( \WP_Post $source ): int {
		if ( 0 === $source->post_parent ) {
			return 0;
		}
		return $this->languages->post_translation( $source->post_parent, Languages::TARGET ) ?? 0;
	}

	/**
	 * Copies the structural meta and writes the translated meta.
	 *
	 * @param \WP_Post              $source English post.
	 * @param int                   $twin   German post ID.
	 * @param array<string, string> $values German values.
	 */
	private function meta( \WP_Post $source, int $twin, array $values ): void {
		$all = get_post_meta( $source->ID );
		foreach ( $all as $key => $meta ) {
			$key    = (string) $key;
			$copied = in_array( $key, self::COPIED_META, true ) || ( in_array( $source->post_type, self::LIVECANVAS_TYPES, true ) && str_starts_with( $key, 'is_' ) );
			if ( $copied && isset( $meta[0] ) ) {
				update_post_meta( $twin, $key, wp_slash( maybe_unserialize( $meta[0] ) ) );
			}
		}
		foreach ( self::MIRRORED_META as $key ) {
			$value = get_post_meta( $source->ID, $key, true );
			if ( is_string( $value ) && '' !== $value ) {
				update_post_meta( $twin, $key, wp_slash( $value ) );
			} else {
				delete_post_meta( $twin, $key );
			}
		}
		$this->translated_post_meta( $twin, $values );
	}

	/**
	 * Writes only translated metadata, without touching post content or structure.
	 *
	 * @param int                   $twin German post ID.
	 * @param array<string, string> $values Changed translated fields.
	 */
	public function translated_post_meta( int $twin, array $values ): int {
		foreach ( $values as $field => $value ) {
			if ( ! str_starts_with( $field, Fields::META ) ) {
				continue;
			}
			$key = substr( $field, strlen( Fields::META ) );
			if ( '' === $value ) {
				delete_post_meta( $twin, $key );
			} else {
				update_post_meta( $twin, $key, wp_slash( $value ) );
			}
		}
		return $twin;
	}

	/**
	 * Gives the German post the English post's terms: the German term of a
	 * translated taxonomy (when there is one), the same term otherwise.
	 *
	 * @param \WP_Post $source English post.
	 * @param int      $twin   German post ID.
	 */
	private function terms( \WP_Post $source, int $twin ): void {
		foreach ( get_object_taxonomies( $source->post_type ) as $taxonomy ) {
			if ( in_array( $taxonomy, array( 'language', 'post_translations' ), true ) ) {
				continue;
			}
			$ids = wp_get_object_terms( $source->ID, $taxonomy, array( 'fields' => 'ids' ) );
			if ( ! is_array( $ids ) ) {
				continue;
			}
			$ids = array_map( 'intval', $ids );
			if ( $this->languages->translates_taxonomy( $taxonomy ) ) {
				$ids = array_values( array_filter( array_map( fn( int $id ): ?int => $this->languages->term_translation( $id, Languages::TARGET ), $ids ) ) );
			}
			// An empty category list is the English relationships already
			// gone, not a post that has no category. Writing it would clear
			// the German post too (wp_set_object_terms replaces). The
			// snapshot's category is the one to keep; while its German term
			// is not in this database yet, the German post's category is
			// left as it is.
			if ( 'category' === $taxonomy && array() === $ids && isset( self::POST_CATEGORIES[ $source->ID ] ) ) {
				$german_term = $this->languages->term_translation( self::POST_CATEGORIES[ $source->ID ], Languages::TARGET );
				if ( null === $german_term ) {
					continue;
				}
				$ids = array( $german_term );
			}
			wp_set_object_terms( $twin, $ids, $taxonomy );
		}
	}

	/**
	 * Puts one of the snapshot's posts back on the category the snapshot
	 * records, and its German version on that category's German term.
	 *
	 * Does not read the relationships that are already there: on the live
	 * database those rows are gone, so a lookup by the English term finds
	 * nothing. A post that is not a post, or a term whose slug is not the
	 * snapshot's, is skipped: the ids are the live snapshot's, and another
	 * database may have reused them.
	 *
	 * @param int $post_id English post ID.
	 * @return bool Whether the English post was written.
	 */
	public function restore_post_category( int $post_id ): bool {
		$term_id = self::POST_CATEGORIES[ $post_id ] ?? 0;
		$post    = get_post( $post_id );
		if ( 0 === $term_id || ! $post instanceof \WP_Post || 'post' !== $post->post_type ) {
			return false;
		}
		$source = get_term( $term_id, 'category' );
		// The snapshot ids are the English terms. A database whose id 10
		// holds the German system-design term (same slug, other language) or
		// no language at all is not proven to be this snapshot's term.
		if ( ! $source instanceof \WP_Term || 'category' !== $source->taxonomy
			|| Languages::SOURCE !== $this->languages->of_term( $term_id )
			|| self::snapshot_slug( $term_id ) !== $source->slug ) {
			return false;
		}
		// Replace, do not append. Post 558 was left on Uncategorized when the
		// relationships went (docs/debt/DE-PARITY-2026-10-13.md §2); appending
		// the snapshot term would leave it on both, and the single page
		// prints every category.
		wp_set_object_terms( $post_id, array( $source->term_id ), 'category', false );
		$german_post = $this->languages->post_translation( $post_id, Languages::TARGET );
		$german_term = $this->languages->term_translation( $source->term_id, Languages::TARGET );
		if ( null !== $german_post && null !== $german_term ) {
			wp_set_object_terms( $german_post, array( $german_term ), 'category', false );
		}
		return true;
	}

	/**
	 * Puts every post of POST_CATEGORIES back on its category.
	 *
	 * @return int How many English posts were written. A post that is
	 *             missing, is not a post, or whose term does not carry the
	 *             snapshot's slug is not counted.
	 */
	public function restore_post_categories(): int {
		$restored = 0;
		foreach ( array_keys( self::POST_CATEGORIES ) as $post_id ) {
			if ( $this->restore_post_category( $post_id ) ) {
				++$restored;
			}
		}
		return $restored;
	}

	/**
	 * Gives the German term to the English posts the snapshot records for
	 * it, and to their German versions.
	 *
	 * The posts are the snapshot list, not get_objects_in_term(): that
	 * lookup is empty once the relationships are gone, which is the state
	 * a re-run has to repair. Only the blog posts' own category: product
	 * categories and attribute terms already copy their objects while the
	 * German post is written (terms()), and this snapshot list applied to
	 * another taxonomy would hang posts 551–560 on a product term.
	 *
	 * @param \WP_Term $source English term.
	 */
	private function assign_term( \WP_Term $source ): void {
		if ( 'category' !== $source->taxonomy
			|| Languages::SOURCE !== $this->languages->of_term( $source->term_id )
			|| self::snapshot_slug( $source->term_id ) !== $source->slug ) {
			return;
		}
		foreach ( self::POST_CATEGORIES as $post_id => $term_id ) {
			if ( $term_id !== $source->term_id ) {
				continue;
			}
			// Fill-only: a post that already carries a category — on either
			// side — is an editor's choice or an earlier repair, and the
			// runtime write must not replace it (docs/specs/9-i18n.md,
			// 2026-10-15). The migration's repair-post-categories command
			// stays the full authority and skips no such post.
			$twin = $this->languages->post_translation( $post_id, Languages::TARGET );
			if ( $this->post_has_no_category( $post_id ) && ( null === $twin || $this->post_has_no_category( $twin ) ) ) {
				$this->restore_post_category( $post_id );
			}
		}
	}

	/**
	 * Hangs the German versions of the English children under the new German parent.
	 *
	 * @param int $source_id English parent ID.
	 * @param int $twin      German parent ID.
	 */
	private function adopt_children( int $source_id, int $twin ): void {
		foreach ( get_children(
			array(
				'post_parent' => $source_id,
				'post_type'   => get_post_type( $source_id ),
			)
		) as $child ) {
			$german = $this->languages->post_translation( $child->ID, Languages::TARGET );
			if ( null !== $german && wp_get_post_parent_id( $german ) !== $twin ) {
				$this->update(
					array(
						'ID'          => $german,
						'post_parent' => $twin,
					)
				);
			}
		}
	}

	/**
	 * Takes WordPress's HTML filter off for this write.
	 *
	 * @return bool Whether it was on.
	 */
	private function suspend_kses(): bool {
		$on = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		if ( $on ) {
			kses_remove_filters();
		}
		return $on;
	}

	/**
	 * Puts WordPress's HTML filter back when it was on.
	 *
	 * @param bool $was_on What suspend_kses() returned.
	 */
	private function restore_kses( bool $was_on ): void {
		if ( $was_on ) {
			kses_init_filters();
		}
	}
}

<?php
/**
 * LiveCanvas dynamic templates, exported as HTML in the plugin.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use Linker\Commerce\Products\Publication;
use WP_Post;

/**
 * One HTML file per Woo page type. sync() writes them into lc_dynamic_template
 * posts with LiveCanvas's official meta keys (modules/templating.php).
 */
final class Templates {

	/**
	 * LiveCanvas post type of a dynamic template.
	 */
	public const POST_TYPE = TemplatePosts::POST_TYPE;

	/**
	 * Template posts this instance has inserted and not yet reported.
	 * present() reads this from a finally block: a header refusal after the
	 * inserts must still be able to register those ids for rollback.
	 *
	 * @var list<int>
	 */
	private array $created_ids = array();

	/** Tool page bindings used for sync, drift and command snapshots. */
	private const PAGES = TemplateExports::PAGES;

	/**
	 * Template post ids inserted by the current sync(), including a sync
	 * that later refused the header twin. Empty before sync() and after a
	 * sync that inserted nothing.
	 *
	 * @return list<int>
	 */
	public function created_ids(): array {
		return $this->created_ids;
	}

	/**
	 * Compare installed templates with the sources without making writes.
	 *
	 * @param list<string>|null $header_partials Explicit header exports for preflight.
	 * @return list<array{surface:string,target:string,detail:string}>
	 */
	public function drift( ?array $header_partials = null ): array {
		return ( new TemplateDrift() )->drift( $header_partials );
	}

	/**
	 * Exact pre-present metadata for only the existing owned archive pair.
	 *
	 * @return array<int, array<string, list<mixed>>>
	 */
	public function archive_assignment_snapshot(): array {
		$assignments = new ArchiveAssignments();
		return $assignments->snapshot( $assignments->targets() );
	}

	/**
	 * The header partials `present` installs, English then German. Both
	 * must be readable and non-empty before a run may write: an empty
	 * source would blank the live header.
	 *
	 * @return list<string> Absolute paths.
	 */
	public static function header_partials(): array {
		return TemplatePartials::header()->files();
	}

	/**
	 * The footer partials `present` installs, English then German.
	 *
	 * Same shape as the headers: the German file is already localized,
	 * and the live twin is `pll_get_post` of the English `footer` partial
	 * (slug `fuszeile` on the instances, not `footer`).
	 *
	 * @return list<string> Absolute paths.
	 */
	public static function footer_partials(): array {
		return TemplatePartials::footer()->files();
	}

	/**
	 * Absolute paths of the exported HTML, keyed by LiveCanvas meta.
	 *
	 * @return array<string, string>
	 */
	public static function paths(): array {
		return TemplateExports::paths();
	}

	/**
	 * Creates or updates each template so the instance matches the files.
	 *
	 * @param list<string>|null $header_partials Header exports to install, the two
	 *                                           files from header_partials() when null.
	 *                                           Proved non-empty before any write.
	 * @return array{created: int, updated: int, unchanged: int, created_ids: list<int>, de_twins_updated: int, de_twins_missing: list<string>, archive_assignments_updated: int}
	 *         The ids of the posts this sync created (a rollback deletes them;
	 *         the ones it only updated keep their pre-run content in the backup),
	 *         the German page-type twins it wrote, and the page types whose twin
	 *         this site does not have (see sync_page_type_twins()).
	 * @throws \RuntimeException On missing sources, assignment conflicts or refused writes.
	 */
	public function sync( ?array $header_partials = null ): array {
		$this->created_ids = array();
		$this->require_header_partials( $header_partials );
		$assignments = new ArchiveAssignments();
		$assignments->preflight( $assignments->targets() );
		$counts = array(
			'created'   => 0,
			'updated'   => 0,
			'unchanged' => 0,
		);
		foreach ( TemplateExports::FILES as $meta => $file ) {
			$result = $this->sync_template( $meta, $file, TemplateExports::TITLES[ $meta ], false );
			++$counts[ $result ];
		}
		foreach ( self::PAGES as $slug => $page ) {
			$result = $this->sync_template( $slug, $page[0], $page[1], true );
			++$counts[ $result ];
		}
		$this->assign_pages();
		$twins               = $this->sync_page_type_twins();
		$updated             = $counts['updated'] + $twins['updated'];
		$archive_assignments = $assignments->sync( $assignments->targets() );
		$updated            += TemplatePartials::header()->sync( $header_partials );
		// After the header write. A missing German header twin refuses
		// the run before the footer is touched, so a header refusal does
		// not also create footer posts.
		$updated += $this->sync_footer_partials();

		return array(
			'created'                     => $counts['created'],
			'updated'                     => $updated,
			'unchanged'                   => $counts['unchanged'],
			'created_ids'                 => $this->created_ids,
			'de_twins_updated'            => $twins['updated'],
			'de_twins_missing'            => $twins['missing'],
			'archive_assignments_updated' => $archive_assignments,
		);
	}

	/**
	 * Both header exports, after proving each is readable and non-empty.
	 *
	 * Called from present() before backup and from sync() before any
	 * template write. A missing or empty export is a refusal, not a write:
	 * writing '' would blank the live header, and discovering it after the
	 * templates are written leaves nothing to roll back.
	 *
	 * @param list<string>|null $files Paths to prove, the two exports when null.
	 *                                 A test passes a missing or empty export here
	 *                                 and then calls sync(); sync() reads the same list.
	 * @return list<string> Absolute paths, English then German.
	 * @throws \RuntimeException When a source is missing or empty.
	 */
	public function require_header_partials( ?array $files = null ): array {
		return TemplatePartials::header()->require_files( $files );
	}

	/**
	 * Both footer exports, after proving each is readable and non-empty.
	 *
	 * A missing export is a refusal, not a write: writing '' would blank
	 * the live footer. Called from sync() before the footer write.
	 *
	 * @return list<string> Absolute paths, English then German.
	 * @throws \RuntimeException When a source is missing or empty.
	 */
	public function require_footer_partials(): array {
		return TemplatePartials::footer()->require_files();
	}

	/**
	 * Syncs the existing English footer and its Polylang twin from the LC exports.
	 *
	 * The English partial is the anchor (`post_name` footer). The German
	 * partial is that post's Polylang twin, not a second lookup by the
	 * English slug: Twins derives the German slug from the German title,
	 * so the live pair is footer/en and fuszeile/de. A site with an English
	 * footer and no resolvable German twin is refused. A site with no
	 * footer partial at all has nothing to sync.
	 *
	 * @throws \RuntimeException When a source is missing or empty, the German twin cannot be resolved, or WordPress refuses the update.
	 */
	public function sync_footer_partials(): int {
		return TemplatePartials::footer()->sync();
	}

	/**
	 * A page type owns its assignment key and body. A tool page also owns
	 * its slug and title, including templates that are still drafts.
	 *
	 * @param string $key Assignment key or tool page template slug.
	 * @param string $file Export without .html.
	 * @param string $title Native title.
	 * @param bool   $by_slug Resolve a tool by its slug instead of a page type.
	 * @return 'created'|'updated'|'unchanged'
	 * @throws \RuntimeException When WordPress refuses a template write.
	 */
	private function sync_template( string $key, string $file, string $title, bool $by_slug ): string {
		$html = Tokens::read( TemplateExports::path( $file ) );
		if ( $by_slug ) {
			$post = TemplatePosts::template_by_slug( $key );
			$id   = (int) ( $post->ID ?? 0 );
		} else {
			$id   = TemplatePosts::existing_id( $key );
			$post = $id > 0 ? get_post( $id ) : null;
		}
		if ( $post instanceof WP_Post && $post->post_content === $html && ( ! $by_slug || $post->post_title === $title ) ) {
			return 'unchanged';
		}

		$fields = array(
			'post_content' => wp_slash( $html ),
			'post_title'   => $title,
			'post_status'  => 'publish',
		);
		if ( $id > 0 ) {
			$this->update_template( $id, $fields, 'the ' . $key . ' template' );
			$this->assign_source_language( $id );
			return 'updated';
		}
		$fields['post_type'] = self::POST_TYPE;
		if ( $by_slug ) {
			$fields['post_name'] = $key;
		}
		$id = TemplatePosts::written_id( wp_insert_post( $fields, true ), sprintf( 'wp_insert_post refused the %s template', $key ) );
		// Record the post before either metadata or language hooks can interrupt sync.
		$this->created_ids[] = $id;
		if ( ! $by_slug ) {
			$this->assign( $id, $key, '1' );
		}
		$this->assign_source_language( $id );
		return 'created';
	}

	/**
	 * Stop synchronization before a refused update is counted.
	 *
	 * @param int                                                              $id Existing template.
	 * @param array{post_content:string,post_title?:string,post_status:string} $fields Native content and publication fields.
	 * @param string                                                           $target Assignment in the operator log.
	 * @throws \RuntimeException When the update was refused.
	 */
	private function update_template( int $id, array $fields, string $target ): void {
		$result = wp_update_post( array( 'ID' => $id ) + $fields, true );
		TemplatePosts::written_id( $result, 'wp_update_post refused ' . $target );
	}

	/**
	 * WordPress can return false for an unchanged value as well as a refusal.
	 *
	 * @param int    $id Native page or template post.
	 * @param string $key LiveCanvas assignment.
	 * @param string $value Expected assignment value.
	 * @throws \RuntimeException When the assignment is missing after a refusal.
	 */
	private function assign( int $id, string $key, string $value ): void {
		if ( false === update_post_meta( $id, $key, $value ) && get_post_meta( $id, $key, true ) !== $value ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Operator diagnostic.
			throw new \RuntimeException( sprintf( 'Could not set %s on post %d.', $key, $id ) );
		}
	}

	/**
	 * Gives each tool page its template: the LiveCanvas per-post choice
	 * (`lc_use_template_of_slug`), which its template loader reads from the
	 * queried post — so the German page carries the German template, and the
	 * German page is the translation of the English one when the language
	 * layer is loaded. An assignment that is already right is left alone.
	 */
	private function assign_pages(): void {
		foreach ( self::PAGES as $slug => $page ) {
			list( , , $page_slug, $language ) = $page;
			$id                               = TemplatePosts::page_id( $page_slug, $language );
			if ( 'linker-faq' === $slug && $id > 0 ) {
				update_option( Publication::LIBRARY_PAGE_OPTION, $id, true );
			}
			if ( 0 === $id || get_post_meta( $id, 'lc_use_template_of_slug', true ) === $slug ) {
				continue;
			}
			$this->assign( $id, 'lc_use_template_of_slug', $slug );
		}
	}

	/**
	 * Writes each German page-type export into its template's German twin.
	 *
	 * The English post is the anchor: it carries the LiveCanvas assignment,
	 * and on a German page LiveCanvas looks that assignment up in the request's
	 * language, so the German page type renders through the anchor's German
	 * twin (modules/templating.php under Polylang's language-scoped query). A
	 * twin that already holds the file is left alone, so a second run writes
	 * nothing.
	 *
	 * A page type without a twin is reported, not guessed at: this site has no
	 * German page type for that export to serve (no Polylang, or no German
	 * language), and inventing one here would make a translation decision this
	 * class does not own. present() prints the list.
	 *
	 * @return array{updated: int, missing: list<string>} Twins written, and the
	 *         LiveCanvas meta keys whose anchor has no German twin.
	 * @throws \RuntimeException When WordPress refuses the update.
	 */
	private function sync_page_type_twins(): array {
		$updated = 0;
		$missing = array();
		foreach ( TemplateExports::DE_FILES as $meta => $file ) {
			$anchor = TemplatePosts::existing_id( $meta );
			if ( 0 === $anchor ) {
				continue; // No English template of this page type: nothing to twin.
			}
			$twin = TemplatePosts::german_twin( $anchor );
			if ( 0 === $twin ) {
				// Only a site with a language layer can be missing a German
				// page type; without one the German export has nothing to
				// serve, and its absence is not a gap to report.
				if ( function_exists( 'pll_get_post' ) ) {
					$missing[] = $meta;
				}
				continue;
			}
			$html = Tokens::read( TemplateExports::path( $file ) );
			$post = get_post( $twin );
			if ( $post instanceof WP_Post && $post->post_content === $html ) {
				continue;
			}
			$this->update_template(
				$twin,
				array(
					'post_content' => wp_slash( $html ),
					'post_status'  => 'publish',
				),
				sprintf( 'the German twin %d of the %s template', $twin, $meta )
			);
			++$updated;
		}
		return array(
			'updated' => $updated,
			'missing' => $missing,
		);
	}

	/**
	 * Gives a template without a language the site's source language, when
	 * Polylang runs: a German twin is later found only through its
	 * translation group, and Polylang silently skips a languageless member
	 * when the twin is paired (#11's LiveCanvas forensics, 2026-10-10). The
	 * default language is the one objects are written in (`wp linker-i18n
	 * setup` makes it English); a template that already carries a language
	 * keeps it. Without Polylang there is nothing to answer to, and the
	 * setup's own assignment covers the templates later.
	 *
	 * @param int $id Template post id.
	 */
	private function assign_source_language( int $id ): void {
		if ( ! function_exists( 'pll_set_post_language' ) || ! function_exists( 'pll_default_language' ) || ! function_exists( 'pll_get_post_language' ) ) {
			return;
		}
		$source = pll_default_language();
		if ( is_string( $source ) && false === pll_get_post_language( $id ) ) {
			pll_set_post_language( $id, $source );
		}
	}
}

<?php
/**
 * Source files and native assignments of the LiveCanvas exports.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

/** One registry for writing and checking the displayed templates. */
final class TemplateExports {
	/**
	 * Directory of the exported HTML, relative to this plugin.
	 */
	private const RELATIVE_DIR = 'content/livecanvas';

	/**
	 * LiveCanvas assignment meta key → filename (without .html).
	 *
	 * The three blog faces below are the assignments the instance's old
	 * templates carried (`is_blog_posts_index`, `is_search`,
	 * `is_archive_for_tax_category`): sync() reclaims those posts by their own
	 * key, so `present` replaces the old implementation in place instead of
	 * installing a second template (#175).
	 */
	public const FILES = array(
		'is_shop_page'                     => 'shop_page',
		'is_cart_page'                     => 'cart_page',
		'is_checkout_page'                 => 'checkout_page',
		'is_account_page'                  => 'account_page',
		'is_single_product'                => 'single_product',
		'is_archive_for_post_type_product' => 'archive_product',
		'is_single_post'                   => 'blog_single',
		'is_blog_posts_index'              => 'blog_index',
		'is_search'                        => 'search',
		'is_404'                           => 'not_found',
		'is_archive_for_tax_category'      => 'category_archive',
	);

	/**
	 * Titles of the templates, in English (the editor list).
	 */
	public const TITLES = array(
		'is_shop_page'                     => 'Shop page',
		'is_cart_page'                     => 'Solution draft',
		'is_checkout_page'                 => 'Inquiry',
		'is_account_page'                  => 'Account',
		'is_single_product'                => 'Single product',
		'is_archive_for_post_type_product' => 'Product archive',
		'is_single_post'                   => 'Blog single post',
		'is_blog_posts_index'              => 'Blog posts index',
		'is_search'                        => 'Blog search results',
		'is_404'                           => 'Page not found',
		'is_archive_for_tax_category'      => 'Blog category archive',
	);

	/**
	 * Page types whose German page carries an export of its own, keyed by the
	 * LiveCanvas assignment meta of the English template.
	 *
	 * A Woo page type is not a page: LiveCanvas looks its assignment up in the
	 * request's language (livecanvas 4.9.3 modules/templating.php,
	 * lc_get_template_id(), whose get_posts() Polylang narrows to the current
	 * language). The English post is the anchor and the German page type
	 * renders through the anchor's German twin, so a German export belongs on
	 * the twin — the same write the German header partial gets. The four
	 * structural page types need none: their markup is shortcodes and their
	 * words come out of the shortcodes' own translations, and
	 * Linker\I18n\DynamicTemplates answers a German request with the English
	 * template when no German one exists. The product page prints a model's
	 * breadcrumb, section titles and tab labels — words of its own — and it is
	 * the page both languages show, so it has a German markup file
	 * (content/livecanvas/de/single_product.html). Measured 2026-10-13 on the
	 * review instance before this: /product/<slug>/ rendered the export by
	 * template 234 while /de/produkt/<slug>/ fell through to the legacy
	 * template the snapshot carried, because nothing ever wrote that twin.
	 *
	 * The product archive (the shop and the category pages that share its
	 * export) is the second such type: its English anchor is the legacy
	 * `is_archive_for_post_type_product` template the sync reclaims by its
	 * meta key (#231), the German page resolves that key to its own legacy
	 * twin (#6915), and the export carries words ("Filters", the two aria
	 * labels) — so the twin gets a German file too.
	 *
	 * The blog single post is the third. Its words — the rail's labels, the
	 * checkpoints, the band's heading and both of its buttons, the related
	 * grid's title — are markup, not shortcode output, so the German face
	 * needs a file of its own. The sync reclaims the legacy templates the
	 * snapshot carries by the same `is_single_post` key (the live pair), which
	 * is what closes the blog face out of the instance's old implementation.
	 *
	 * The blog posts index, the search results and the category archive are
	 * the three faces #175 brought in. Their markup is English words too (the
	 * hero, the section headings, the card labels), the instance's old
	 * template pair carries each of their assignments (`is_blog_posts_index`,
	 * `is_search`, `is_archive_for_tax_category`), and the German twin holds
	 * the German export the way the faces above do. Their card links were the
	 * defect: the old templates wrote `/{Field name}/`, the slug under the
	 * site root, so every article a German archive listed linked out of the
	 * German tree into a 404 (issue #175).
	 */
	public const DE_FILES = array(
		'is_single_product'                => 'de/single_product',
		'is_archive_for_post_type_product' => 'de/archive_product',
		'is_single_post'                   => 'de/blog_single',
		'is_blog_posts_index'              => 'de/blog_index',
		'is_search'                        => 'de/search',
		'is_404'                           => 'de/not_found',
		'is_archive_for_tax_category'      => 'de/category_archive',
	);

	/**
	 * Templates of single pages, by template slug (the LiveCanvas post name):
	 * file, title, the page slug they render and that page's language. A page
	 * of this kind is not a Woo page type — it is one page, and LiveCanvas
	 * gives it its template through its own per-post choice,
	 * `lc_use_template_of_slug` (modules/templating.php), which this class
	 * writes onto the page. Two files and two pages per tool: English has no
	 * prefix, German lives under /de/ with its own words
	 * (docs/specs/19-tool-pages.md).
	 */
	public const PAGES = array(
		'linker-compare'         => array( 'compare_page', 'Compare products', 'compare-products', 'en' ),
		'linker-compare-de'      => array( 'de/compare_page', 'Produkte vergleichen', 'compare-products', 'de' ),
		'linker-faq'             => array( 'faq_page', 'FAQ & documents', 'faq-download', 'en' ),
		'linker-faq-de'          => array( 'de/faq_page', 'FAQ & Dokumente', 'faq-download', 'de' ),
		'linker-advisor'         => array( 'advisor_page', 'Genie', 'genie', 'en' ),
		'linker-advisor-de'      => array( 'de/advisor_page', 'Genie', 'genie', 'de' ),
		// The Solution Configurator's page: the tool is a React app and the
		// template prints its mount point, so the page needs this template
		// instead of the application markup the old site stored in its body
		// (docs/specs/14-solution-configurator.md). The page lives at
		// `solution-configurator` (German `/de/loesungskonfigurator/`) since
		// the owner's 2026-10-12 ruling; the former addresses redirect
		// (Redirects). One file serves both languages: the mount and its
		// words come from the app.
		'linker-configurator'    => array( 'configurator_page', 'Solution Configurator', 'solution-configurator', 'en' ),
		'linker-configurator-de' => array( 'configurator_page', 'Lösungskonfigurator', 'loesungskonfigurator', 'de' ),
	);

	/**
	 * Resolve a versioned LiveCanvas export inside this plugin.
	 *
	 * @param string $file Exported HTML path without its extension.
	 */
	public static function path( string $file ): string {
		return dirname( __DIR__, 2 ) . '/' . self::RELATIVE_DIR . '/' . $file . '.html';
	}

	/**
	 * Absolute paths of the exported HTML, keyed by LiveCanvas meta.
	 *
	 * @return array<string, string>
	 */
	public static function paths(): array {
		$out = array();
		foreach ( self::FILES as $meta => $file ) {
			$out[ $meta ] = self::path( $file );
		}
		foreach ( self::PAGES as $slug => $page ) {
			$out[ $slug ] = self::path( $page[0] );
		}
		foreach ( self::DE_FILES as $meta => $file ) {
			$out[ $meta . '__de' ] = self::path( $file );
		}
		return $out;
	}
}

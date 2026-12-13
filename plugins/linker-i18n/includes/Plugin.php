<?php
/**
 * Plugin bootstrap.
 *
 * @package Linker\I18n
 */

declare( strict_types = 1 );

namespace Linker\I18n;

use Linker\I18n\Admin\StatusColumn;
use Linker\I18n\Cli\Command;
use Linker\I18n\Rest\RestLang;
use Linker\I18n\SameSlug\Lookup;
use Linker\I18n\SameSlug\PostSlugs;
use Linker\I18n\SameSlug\TermSlugs;
use Linker\I18n\Translation\Aligner;
use Linker\I18n\Translation\DeepSeekClient;
use Linker\I18n\Translation\DigestBlock;
use Linker\I18n\Translation\Fields;
use Linker\I18n\Translation\HtmlTokenizer;
use Linker\I18n\Translation\Planner;
use Linker\I18n\Translation\Rules;
use Linker\I18n\Translation\Segmenter;
use Linker\I18n\Translation\State;
use Linker\I18n\Translation\Translator;
use Linker\I18n\Translation\Validator;
use Linker\I18n\Woo\AttributeLabels;
use Linker\I18n\Woo\Orders;
use Linker\I18n\Woo\Projection;
use Linker\I18n\Woo\Storefront;

/**
 * Hooks Linker i18n into WordPress, Polylang and WooCommerce. Every hook the
 * plugin uses is listed here.
 */
final class Plugin {

	/**
	 * Sets up the plugin.
	 *
	 * @param string $file Absolute path of the main plugin file.
	 */
	public function __construct( private readonly string $file ) {}

	/**
	 * Adds the hooks that do not need Polylang, and the rest once Polylang
	 * has loaded its API (`pll_init`; on the front end only when languages
	 * exist, so the plugin does nothing before `wp linker-i18n setup`).
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'load_textdomain' ) );
		// Polylang caches this declaration before pll_init. Terms stay shared;
		// native archive routes and product queries still need the language.
		add_filter( 'pll_filtered_taxonomies', array( new TranslatedTypes(), 'shared_archives' ) );
		add_action( 'pll_init', array( $this, 'hook' ) );
	}

	/**
	 * Loads the translations shipped in the plugin's languages/ directory.
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain( 'linker-i18n', false, dirname( plugin_basename( $this->file ) ) . '/languages' );
	}

	/**
	 * Adds the plugin's hooks.
	 */
	public function hook(): void {
		$languages  = new Languages();
		$tokenizer  = new HtmlTokenizer();
		$state      = new State();
		$links      = new LinkLocalizer( $languages, $tokenizer );
		$projection = new Projection( $languages );
		$twins      = new Twins( $languages, $links, $projection );
		$rules      = Rules::load( dirname( $this->file ) . '/data' );
		$translator = new Translator( $languages, new Planner( new Segmenter( $tokenizer ), new Aligner() ), new Fields(), $state, DeepSeekClient::from_environment( $rules ), new Validator( $rules ), $twins, $links );
		$jobs       = new Jobs( $languages, $translator, $twins, $state );
		( new IndexingMeta( $languages ) )->register();

		// What Polylang translates.
		$types = new TranslatedTypes();
		add_filter( 'pll_get_post_types', array( $types, 'post_types' ), 10, 2 );
		add_filter( 'pll_get_taxonomies', array( $types, 'taxonomies' ), 10, 2 );
		add_action( 'woocommerce_product_query', array( $types, 'shared_archive_query' ) );
		add_filter( 'pll_hide_archive_translation_url', array( $types, 'hide_shared_archive' ), 10, 3 );

		// One slug for an English object and its German version.
		$post_slugs = new PostSlugs( $languages );
		$term_slugs = new TermSlugs( $languages );
		$lookup     = new Lookup( $languages );
		add_filter( 'wp_unique_post_slug', array( $post_slugs, 'unique' ), 10, 6 );
		add_filter( 'wp_update_term_parent', array( $term_slugs, 'note' ), 10, 3 );
		add_filter( 'get_terms_args', array( $term_slugs, 'narrow' ), 20 );
		add_filter( 'request', array( $lookup, 'request' ), 20 );
		add_filter( 'rest_dispatch_request', array( $lookup, 'store_product' ), 10, 3 );

		// German URL segments.
		$segments = new UrlSegments( $languages );
		add_filter( 'rewrite_rules_array', array( $segments, 'rules' ) );
		add_filter( 'pll_modify_rewrite_rule', array( $segments, 'polylang_rule' ), 10, 4 );
		add_action( 'wp_loaded', array( $segments, 'refresh' ), 20 );
		add_filter( 'post_type_link', array( $segments, 'link' ), 30 );
		add_filter( 'term_link', array( $segments, 'link' ), 30 );
		add_filter( 'post_type_archive_link', array( $segments, 'link' ), 30 );
		add_filter( 'pll_translation_url', array( $segments, 'link' ) );

		// Stored content keeps the request's language even before a translation
		// job has rewritten its links (docs/research/2026-10-17-i18n-audit/
		// AUDIT.md, H3, M2; the render-time fallback of S2).
		$render_links = new RenderLinks( $links, $languages );
		add_filter( 'the_content', array( $render_links, 'content' ), 20 );
		add_filter( 'the_excerpt', array( $render_links, 'content' ), 20 );
		add_filter( 'widget_text_content', array( $render_links, 'content' ), 20 );

		// hreflang and 404.
		$seo           = new Seo();
		$german_titles = new GermanTitles( $languages );
		add_filter( 'seopress_titles_title', array( $german_titles, 'title' ), 40 );
		add_filter( 'pre_get_document_title', array( $german_titles, 'title' ), 40 );
		add_filter( 'seopress_titles_desc', array( $german_titles, 'shop_description' ), 40 );
		add_filter( 'seopress_social_og_title', array( $german_titles, 'shop_social_title' ), 40 );
		add_filter( 'seopress_social_twitter_card_title', array( $german_titles, 'shop_social_title' ), 40 );
		add_filter( 'seopress_social_og_desc', array( $german_titles, 'shop_social_description' ), 40 );
		add_filter( 'seopress_social_twitter_card_desc', array( $german_titles, 'shop_social_description' ), 40 );
		add_filter( 'seopress_titles_canonical', array( $german_titles, 'canonical' ), 40 );
		add_filter( 'seopress_social_og_thumb', array( $german_titles, 'social_image_alt' ), 30 );
		add_filter( 'seopress_social_og_url', array( $german_titles, 'canonical' ), 40 );
		add_filter( 'seopress_titles_canonical_on_noindex', array( $german_titles, 'category_canonical' ) );
		$german_urls   = new GermanUrlMigration( $languages );
		$german_routes = new GermanRoutes( $languages );
		add_action( 'wp', array( $german_routes, 'pagination' ) );
		add_filter( 'rewrite_rules_array', array( $german_routes, 'rules' ), 40 );
		add_filter( 'term_link', array( $german_routes, 'link' ), 40 );
		add_filter( 'get_pagenum_link', array( $german_routes, 'link' ) );
		add_filter( 'woocommerce_get_endpoint_url', array( $german_routes, 'link' ), 40 );
		add_filter( 'woocommerce_edit_address_slugs', array( $german_routes, 'addresses' ) );
		add_filter( 'pll_translation_url', array( $german_routes, 'translation_url' ), 40, 2 );
		add_filter( 'pll_rel_hreflang_attributes', array( $german_routes, 'hreflangs' ), 40 );

		// A same-site address in a query value keeps its /de/ through the
		// canonical redirect (AUDIT.md M8); the team's source link must not
		// become a 404.
		$canonical_query = new CanonicalQuery();
		add_filter( 'pll_check_canonical_url', array( $canonical_query, 'url' ), 99, 2 );
		add_filter( 'redirect_canonical', array( $canonical_query, 'redirect' ), 99, 2 );
		add_filter( 'old_slug_redirect_post_id', array( $german_urls, 'old_post' ) );
		add_filter( 'old_slug_redirect_url', array( $german_routes, 'old_url' ) );
		add_filter( 'linker_tools_retired_url', array( $german_urls, 'retired_url' ), 10, 2 );
		add_action( 'wp_head', array( $seo, 'paged_blog_hreflangs' ) );
		add_filter( 'seopress_titles_title', array( $seo, 'paged_blog_title' ), 41 );
		add_filter( 'pre_get_document_title', array( $seo, 'paged_blog_title' ), 41 );
		add_filter( 'wp_headers', array( $seo, 'content_language' ), 20 );
		add_filter( 'pll_rel_hreflang_attributes', array( $seo, 'hreflangs' ), 99 );
		add_filter( 'do_redirect_guess_404_permalink', array( $seo, 'guess_404' ) );
		add_filter( 'seopress_titles_title', array( $seo, 'not_found_title' ) );
		add_filter( 'seopress_titles_noindex_bypass', array( $seo, 'twin_noindex' ) );
		add_filter( 'seopress_titles_robots_attrs', array( $seo, 'twin_robots' ) );

			// A German WooCommerce page with no German dynamic template of its own
			// renders through the English one, which LiveCanvas's language-scoped
			// lookup would otherwise miss.
			add_filter( 'lc_modify_template_id', array( new DynamicTemplates( $languages ), 'template' ) );

			// REST lists in one language.
			$rest = new RestLang( $languages );
		add_filter( 'rest_request_before_callbacks', array( $rest, 'enter' ), 10, 3 );
		add_filter( 'rest_request_after_callbacks', array( $rest, 'leave' ) );
		add_action( 'pre_get_posts', array( $rest, 'posts' ) );
		add_filter( 'get_terms_args', array( $rest, 'terms' ), 10, 2 );

		// Translation on save.
		add_action( 'pre_post_update', array( $jobs, 'before_post_saved' ) );
		add_action( 'edit_terms', array( $jobs, 'before_term_saved' ) );
		add_action( 'wp_after_insert_post', array( $jobs, 'post_saved' ), 10, 2 );
		add_action( 'created_term', array( $jobs, 'term_saved' ), 10, 3 );
		add_action( 'edited_term', array( $jobs, 'term_saved' ), 10, 3 );
		add_action( Jobs::HOOK, array( $jobs, 'run' ), 10, 4 );
		$cover_alt = new CoverAlt( $languages, $translator, $jobs, $twins, $state );
		add_filter( 'get_post_metadata', array( $cover_alt, 'display' ), 10, 3 );
		foreach ( array( 'add_post_metadata', 'update_post_metadata', 'delete_post_metadata' ) as $filter ) {
			add_filter( $filter, array( $cover_alt, 'before_meta' ), 20, 3 );
		}
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $action ) {
			add_action( $action, array( $cover_alt, 'after_meta' ), 20, 3 );
		}
		add_action( 'delete_attachment', array( $cover_alt, 'before_attachment_delete' ) );
		add_action( 'deleted_post', array( $cover_alt, 'after_post_delete' ) );

		// WooCommerce: commerce fields, the storefront, orders and their emails.
		foreach ( array( 'woocommerce_new_product', 'woocommerce_update_product', 'woocommerce_product_set_stock_status', 'woocommerce_updated_product_stock' ) as $action ) {
			add_action( $action, array( $projection, 'changed' ), 20 );
		}
		$storefront = new Storefront( $languages );
		add_filter( 'woocommerce_add_to_cart_product_id', array( $storefront, 'cart_product' ) );
		add_filter( 'linker_commerce_facts_product_id', array( $storefront, 'facts_product_id' ) );
		add_filter( 'woocommerce_store_api_add_to_cart_data', array( $storefront, 'store_cart_product' ) );
		add_filter( 'woocommerce_product_get_name', array( $storefront, 'name' ), 10, 2 );
		add_filter( 'woocommerce_add_to_cart_item_name_in_quotes', array( $storefront, 'quoted_item_name' ), 10, 2 );
		add_filter( 'woocommerce_cart_item_permalink', array( $storefront, 'cart_item_permalink' ), 10, 2 );
		add_filter( 'woocommerce_cart_item_thumbnail', array( $storefront, 'cart_item_thumbnail' ) );
		// Before RestLang::leave and StoreApiPrices (both priority 10). The
		// language is the request's `lang`, and a null `prices` is still a
		// product, so either neighbour moving earlier still leaves the German
		// permalink in place. The priority itself is locked by a test.
		add_filter( 'rest_request_after_callbacks', array( $storefront, 'store_product_links' ), Storefront::PRODUCT_LINKS_PRIORITY, 3 );
		add_filter( 'woocommerce_product_get_sku', array( $storefront, 'sku' ), 10, 2 );
		foreach ( array( 'shop', 'cart', 'checkout', 'myaccount', 'terms' ) as $page ) {
			add_filter( "woocommerce_get_{$page}_page_id", array( $storefront, 'page_id' ) );
		}
		$orders = new Orders( $languages );
		add_action( 'woocommerce_checkout_create_order', array( $orders, 'record' ) );
		add_action( 'woocommerce_store_api_checkout_update_order_meta', array( $orders, 'record' ) );
		add_filter( 'woocommerce_email_actions', array( $orders, 'notifications' ), PHP_INT_MAX );
		add_filter( 'woocommerce_allow_switching_email_locale', array( $orders, 'email' ), 10, 2 );
		add_filter( 'woocommerce_email_setup_locale', array( $orders, 'setup_customer_email' ) );
		add_filter( 'woocommerce_email_restore_locale', array( $orders, 'restore_customer_email' ) );
		add_filter( 'woocommerce_attribute_label', array( new AttributeLabels(), 'label' ) );

		add_filter( 'linker_commerce_digest_blocks', array( $this, 'digest_blocks' ) );

		// The German column of the admin lists.
		$column = new StatusColumn( $languages, $state, $jobs );
		foreach ( StatusColumn::POST_TYPES as $post_type ) {
			add_filter( "manage_{$post_type}_posts_columns", array( $column, 'columns' ) );
			add_action( "manage_{$post_type}_posts_custom_column", array( $column, 'cell' ), 10, 2 );
		}
		add_filter( 'page_row_actions', array( $column, 'row_actions' ), 10, 2 );
		add_filter( 'post_row_actions', array( $column, 'row_actions' ), 10, 2 );
		add_action( 'admin_post_' . StatusColumn::ACTION, array( $column, 'retranslate' ) );
		add_action( 'admin_notices', array( $column, 'notice' ) );

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'linker-i18n', new Command( $languages, new Setup(), $translator, $jobs, $state, $links, $twins ) );
			\WP_CLI::add_command( 'linker-i18n german-urls', new \Linker\I18n\Cli\GermanUrlsCommand() );
			\WP_CLI::add_command( 'linker-i18n german-copy', new \Linker\I18n\Cli\GermanCopyCommand( $translator ) );
		}
	}
	/**
	 * Adds the translation block when the optional commerce consumer is present.
	 *
	 * @param array<object> $blocks Existing digest blocks.
	 * @return array<object>
	 */
	public function digest_blocks( array $blocks ): array {
		if ( interface_exists( \Linker\Commerce\Digest\Block::class ) ) {
			$blocks[] = new DigestBlock();
		}
		return $blocks;
	}
}

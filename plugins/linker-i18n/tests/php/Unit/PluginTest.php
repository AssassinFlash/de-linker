<?php
/**
 * Tests for the plugin bootstrap.
 *
 * @package Linker\I18n
 */

declare( strict_types = 1 );

namespace Linker\I18n\Tests\Unit;

use Linker\I18n\CanonicalQuery;
use Linker\I18n\CoverAlt;
use Linker\I18n\DynamicTemplates;
use Linker\I18n\Plugin;
use Linker\I18n\RenderLinks;
use Linker\I18n\Admin\StatusColumn;
use Linker\I18n\Jobs;
use Linker\I18n\GermanTitles;
use Linker\I18n\GermanRoutes;
use Linker\I18n\GermanUrlMigration;
use Linker\I18n\IndexingMeta;
use Linker\I18n\Rest\RestLang;
use Linker\I18n\SameSlug\Lookup;
use Linker\I18n\SameSlug\PostSlugs;
use Linker\I18n\SameSlug\TermSlugs;
use Linker\I18n\Seo;
use Linker\I18n\TranslatedTypes;
use Linker\I18n\UrlSegments;
use Linker\I18n\Woo\AttributeLabels;
use Linker\I18n\Woo\Orders;
use Linker\I18n\Woo\Projection;
use Linker\I18n\Woo\Storefront;
use WP_Mock;
use WP_Mock\Matcher\AnyInstance;
use WP_Mock\Tools\TestCase;

/**
 * Tests for Plugin.
 *
 * @covers \Linker\I18n\Plugin
 */
final class PluginTest extends TestCase {

	private const FILE = '/srv/www/wp-content/plugins/linker-i18n/linker-i18n.php';

	/**
	 * Every hook of the plugin: type, hook, class and method of the callback,
	 * priority, number of arguments.
	 */
	private const HOOKS = array(
		array( 'filter', 'pll_get_post_types', TranslatedTypes::class, 'post_types', 10, 2 ),
		array( 'filter', 'pll_get_taxonomies', TranslatedTypes::class, 'taxonomies', 10, 2 ),
		array( 'action', 'woocommerce_product_query', TranslatedTypes::class, 'shared_archive_query', 10, 1 ),
		array( 'filter', 'pll_hide_archive_translation_url', TranslatedTypes::class, 'hide_shared_archive', 10, 3 ),
		array( 'filter', 'wp_unique_post_slug', PostSlugs::class, 'unique', 10, 6 ),
		array( 'filter', 'wp_update_term_parent', TermSlugs::class, 'note', 10, 3 ),
		array( 'filter', 'get_terms_args', TermSlugs::class, 'narrow', 20, 1 ),
		array( 'filter', 'request', Lookup::class, 'request', 20, 1 ),
		array( 'filter', 'rest_dispatch_request', Lookup::class, 'store_product', 10, 3 ),
		array( 'filter', 'rewrite_rules_array', UrlSegments::class, 'rules', 10, 1 ),
		array( 'filter', 'pll_modify_rewrite_rule', UrlSegments::class, 'polylang_rule', 10, 4 ),
		array( 'action', 'wp_loaded', UrlSegments::class, 'refresh', 20, 1 ),
		array( 'filter', 'post_type_link', UrlSegments::class, 'link', 30, 1 ),
		array( 'filter', 'term_link', UrlSegments::class, 'link', 30, 1 ),
		array( 'filter', 'post_type_archive_link', UrlSegments::class, 'link', 30, 1 ),
		array( 'filter', 'pll_translation_url', UrlSegments::class, 'link', 10, 1 ),
		array( 'filter', 'seopress_titles_title', GermanTitles::class, 'title', 40, 1 ),
		array( 'filter', 'pre_get_document_title', GermanTitles::class, 'title', 40, 1 ),
		array( 'filter', 'seopress_titles_desc', GermanTitles::class, 'shop_description', 40, 1 ),
		array( 'filter', 'seopress_social_og_title', GermanTitles::class, 'shop_social_title', 40, 1 ),
		array( 'filter', 'seopress_social_twitter_card_title', GermanTitles::class, 'shop_social_title', 40, 1 ),
		array( 'filter', 'seopress_social_og_desc', GermanTitles::class, 'shop_social_description', 40, 1 ),
		array( 'filter', 'seopress_social_twitter_card_desc', GermanTitles::class, 'shop_social_description', 40, 1 ),
		array( 'filter', 'seopress_titles_canonical', GermanTitles::class, 'canonical', 40, 1 ),
		array( 'filter', 'seopress_social_og_thumb', GermanTitles::class, 'social_image_alt', 30, 1 ),
		array( 'filter', 'seopress_social_og_url', GermanTitles::class, 'canonical', 40, 1 ),
		array( 'filter', 'seopress_titles_canonical_on_noindex', GermanTitles::class, 'category_canonical', 10, 1 ),
		array( 'action', 'wp', GermanRoutes::class, 'pagination', 10, 1 ),
		array( 'filter', 'rewrite_rules_array', GermanRoutes::class, 'rules', 40, 1 ),
		array( 'filter', 'term_link', GermanRoutes::class, 'link', 40, 1 ),
		array( 'filter', 'get_pagenum_link', GermanRoutes::class, 'link', 10, 1 ),
		array( 'filter', 'woocommerce_get_endpoint_url', GermanRoutes::class, 'link', 40, 1 ),
		array( 'filter', 'woocommerce_edit_address_slugs', GermanRoutes::class, 'addresses', 10, 1 ),
		array( 'filter', 'pll_translation_url', GermanRoutes::class, 'translation_url', 40, 2 ),
		array( 'filter', 'pll_rel_hreflang_attributes', GermanRoutes::class, 'hreflangs', 40, 1 ),
		array( 'filter', 'old_slug_redirect_post_id', GermanUrlMigration::class, 'old_post', 10, 1 ),
		array( 'filter', 'old_slug_redirect_url', GermanUrlMigration::class, 'old_url', 10, 1 ),
		array( 'filter', 'linker_tools_retired_url', GermanUrlMigration::class, 'retired_url', 10, 2 ),
		array( 'action', 'wp_head', Seo::class, 'paged_blog_hreflangs', 10, 1 ),
		array( 'filter', 'pre_get_document_title', Seo::class, 'paged_blog_title', 41, 1 ),
		array( 'filter', 'seopress_titles_title', Seo::class, 'paged_blog_title', 41, 1 ),
		array( 'filter', 'wp_headers', Seo::class, 'content_language', 20, 1 ),
		array( 'filter', 'pll_rel_hreflang_attributes', Seo::class, 'hreflangs', 99, 1 ),
		array( 'filter', 'do_redirect_guess_404_permalink', Seo::class, 'guess_404', 10, 1 ),
		array( 'filter', 'seopress_titles_title', Seo::class, 'not_found_title', 10, 1 ),
		array( 'filter', 'seopress_titles_noindex_bypass', Seo::class, 'twin_noindex', 10, 1 ),
		array( 'filter', 'seopress_titles_robots_attrs', Seo::class, 'twin_robots', 10, 1 ),
		array( 'filter', 'lc_modify_template_id', DynamicTemplates::class, 'template', 10, 1 ),
		array( 'filter', 'rest_request_before_callbacks', RestLang::class, 'enter', 10, 3 ),
		array( 'filter', 'rest_request_after_callbacks', RestLang::class, 'leave', 10, 1 ),
		array( 'action', 'pre_get_posts', RestLang::class, 'posts', 10, 1 ),
		array( 'filter', 'get_terms_args', RestLang::class, 'terms', 10, 2 ),
		array( 'action', 'pre_post_update', Jobs::class, 'before_post_saved', 10, 1 ),
		array( 'action', 'edit_terms', Jobs::class, 'before_term_saved', 10, 1 ),
		array( 'action', 'wp_after_insert_post', Jobs::class, 'post_saved', 10, 2 ),
		array( 'action', 'created_term', Jobs::class, 'term_saved', 10, 3 ),
		array( 'action', 'edited_term', Jobs::class, 'term_saved', 10, 3 ),
		array( 'action', 'linker_i18n_translate', Jobs::class, 'run', 10, 4 ),
		array( 'action', 'added_post_meta', IndexingMeta::class, 'post_changed', 10, 4 ),
		array( 'action', 'updated_post_meta', IndexingMeta::class, 'post_changed', 10, 4 ),
		array( 'action', 'deleted_post_meta', IndexingMeta::class, 'post_deleted', 10, 4 ),
		array( 'action', 'added_term_meta', IndexingMeta::class, 'term_changed', 99, 4 ),
		array( 'action', 'updated_term_meta', IndexingMeta::class, 'term_changed', 99, 4 ),
		array( 'action', 'deleted_term_meta', IndexingMeta::class, 'term_deleted', 99, 4 ),
		array( 'filter', 'get_post_metadata', CoverAlt::class, 'display', 10, 3 ),
		array( 'filter', 'add_post_metadata', CoverAlt::class, 'before_meta', 20, 3 ),
		array( 'filter', 'update_post_metadata', CoverAlt::class, 'before_meta', 20, 3 ),
		array( 'filter', 'delete_post_metadata', CoverAlt::class, 'before_meta', 20, 3 ),
		array( 'action', 'added_post_meta', CoverAlt::class, 'after_meta', 20, 3 ),
		array( 'action', 'updated_post_meta', CoverAlt::class, 'after_meta', 20, 3 ),
		array( 'action', 'deleted_post_meta', CoverAlt::class, 'after_meta', 20, 3 ),
		array( 'action', 'delete_attachment', CoverAlt::class, 'before_attachment_delete', 10, 1 ),
		array( 'action', 'deleted_post', CoverAlt::class, 'after_post_delete', 10, 1 ),
		array( 'action', 'woocommerce_new_product', Projection::class, 'changed', 20, 1 ),
		array( 'action', 'woocommerce_update_product', Projection::class, 'changed', 20, 1 ),
		array( 'action', 'woocommerce_product_set_stock_status', Projection::class, 'changed', 20, 1 ),
		array( 'action', 'woocommerce_updated_product_stock', Projection::class, 'changed', 20, 1 ),
		array( 'filter', 'woocommerce_add_to_cart_product_id', Storefront::class, 'cart_product', 10, 1 ),
		array( 'filter', 'linker_commerce_facts_product_id', Storefront::class, 'facts_product_id', 10, 1 ),
		array( 'filter', 'woocommerce_store_api_add_to_cart_data', Storefront::class, 'store_cart_product', 10, 1 ),
		array( 'filter', 'woocommerce_product_get_name', Storefront::class, 'name', 10, 2 ),
		array( 'filter', 'woocommerce_add_to_cart_item_name_in_quotes', Storefront::class, 'quoted_item_name', 10, 2 ),
		array( 'filter', 'woocommerce_cart_item_permalink', Storefront::class, 'cart_item_permalink', 10, 2 ),
		array( 'filter', 'woocommerce_cart_item_thumbnail', Storefront::class, 'cart_item_thumbnail', 10, 1 ),
		array( 'filter', 'rest_request_after_callbacks', Storefront::class, 'store_product_links', 9, 3 ),
		array( 'filter', 'woocommerce_product_get_sku', Storefront::class, 'sku', 10, 2 ),
		array( 'filter', 'woocommerce_get_shop_page_id', Storefront::class, 'page_id', 10, 1 ),
		array( 'filter', 'woocommerce_get_cart_page_id', Storefront::class, 'page_id', 10, 1 ),
		array( 'filter', 'woocommerce_get_checkout_page_id', Storefront::class, 'page_id', 10, 1 ),
		array( 'filter', 'woocommerce_get_myaccount_page_id', Storefront::class, 'page_id', 10, 1 ),
		array( 'filter', 'woocommerce_get_terms_page_id', Storefront::class, 'page_id', 10, 1 ),
		array( 'action', 'woocommerce_checkout_create_order', Orders::class, 'record', 10, 1 ),
		array( 'action', 'woocommerce_store_api_checkout_update_order_meta', Orders::class, 'record', 10, 1 ),
		array( 'filter', 'woocommerce_email_actions', Orders::class, 'notifications', PHP_INT_MAX, 1 ),
		array( 'filter', 'woocommerce_allow_switching_email_locale', Orders::class, 'email', 10, 2 ),
		array( 'filter', 'woocommerce_email_setup_locale', Orders::class, 'setup_customer_email', 10, 1 ),
		array( 'filter', 'woocommerce_email_restore_locale', Orders::class, 'restore_customer_email', 10, 1 ),
		array( 'filter', 'woocommerce_attribute_label', AttributeLabels::class, 'label', 10, 1 ),
		array( 'filter', 'manage_page_posts_columns', StatusColumn::class, 'columns', 10, 1 ),
		array( 'action', 'manage_page_posts_custom_column', StatusColumn::class, 'cell', 10, 2 ),
		array( 'filter', 'manage_post_posts_columns', StatusColumn::class, 'columns', 10, 1 ),
		array( 'action', 'manage_post_posts_custom_column', StatusColumn::class, 'cell', 10, 2 ),
		array( 'filter', 'manage_product_posts_columns', StatusColumn::class, 'columns', 10, 1 ),
		array( 'action', 'manage_product_posts_custom_column', StatusColumn::class, 'cell', 10, 2 ),
		array( 'filter', 'page_row_actions', StatusColumn::class, 'row_actions', 10, 2 ),
		array( 'filter', 'post_row_actions', StatusColumn::class, 'row_actions', 10, 2 ),
		array( 'action', 'admin_post_linker_i18n_retranslate', StatusColumn::class, 'retranslate', 10, 1 ),
		array( 'action', 'admin_notices', StatusColumn::class, 'notice', 10, 1 ),
		array( 'filter', 'linker_commerce_digest_blocks', Plugin::class, 'digest_blocks', 10, 1 ),
		array( 'filter', 'the_content', RenderLinks::class, 'content', 20, 1 ),
		array( 'filter', 'the_excerpt', RenderLinks::class, 'content', 20, 1 ),
		array( 'filter', 'widget_text_content', RenderLinks::class, 'content', 20, 1 ),
		array( 'filter', 'pll_check_canonical_url', CanonicalQuery::class, 'url', 99, 2 ),
		array( 'filter', 'redirect_canonical', CanonicalQuery::class, 'redirect', 99, 2 ),
	);

	/**
	 * Registering loads the text domain on init and waits for Polylang's API.
	 */
	public function test_register_waits_for_polylang(): void {
		$plugin = new Plugin( self::FILE );

		WP_Mock::expectActionAdded( 'init', array( $plugin, 'load_textdomain' ) );
		WP_Mock::expectActionAdded( 'pll_init', array( $plugin, 'hook' ) );
		WP_Mock::expectHookAdded( 'filter', 'pll_filtered_taxonomies', array( new AnyInstance( TranslatedTypes::class ), 'shared_archives' ), 10, 1 );

		$plugin->register();

		$this->assertConditionsMet();
	}

	/**
	 * Once Polylang is loaded every hook is added, and only these (strict
	 * mode fails on any other).
	 */
	public function test_hook_adds_every_hook(): void {
		foreach ( self::HOOKS as list( $type, $hook, $class, $method, $priority, $arguments ) ) {
			WP_Mock::expectHookAdded( $type, $hook, array( new AnyInstance( $class ), $method ), $priority, $arguments );
		}

		( new Plugin( dirname( __DIR__, 3 ) . '/linker-i18n.php' ) )->hook();

		$this->assertConditionsMet();
	}

	/**
	 * Translations load from the plugin's own languages/ directory.
	 */
	public function test_load_textdomain_uses_the_languages_directory(): void {
		WP_Mock::userFunction(
			'plugin_basename',
			array(
				'args'   => array( self::FILE ),
				'return' => 'linker-i18n/linker-i18n.php',
			)
		);
		WP_Mock::userFunction(
			'load_plugin_textdomain',
			array(
				'times' => 1,
				'args'  => array( 'linker-i18n', false, 'linker-i18n/languages' ),
			)
		);

		( new Plugin( self::FILE ) )->load_textdomain();

		$this->assertConditionsMet();
	}
}

<?php
/**
 * Tests for the plugin bootstrap.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit;

use Linker\Commerce\Abilities\Registrar;
use Linker\Commerce\Admin\DocumentsMetaBox;
use Linker\Commerce\Admin\FaqsMetaBox;
use Linker\Commerce\Admin\FiguresMetaBox;
use Linker\Commerce\Products\ProductSearchController;
use Linker\Commerce\Products\EngineeringFeedController;
use Linker\Commerce\Products\SearchScope;
use Linker\Commerce\Products\SelectionFactsController;
use Linker\Commerce\Contact\Module as ContactModule;
use Linker\Commerce\Health\Monitor;
use Linker\Commerce\Plugin;
use Linker\Commerce\Storefront\ProductFilters;
use Linker\Commerce\Storefront\PageSchema;
use Linker\Commerce\Storefront\PageIndexing;
use Linker\Commerce\Storefront\ProductSchema;
use Linker\Commerce\Storefront\SchemaGraph;
use Linker\Commerce\Storefront\ProductView;
use WP_Mock;
use WP_Mock\Matcher\AnyInstance;
use WP_Mock\Tools\TestCase;

/**
 * Tests for Plugin.
 *
 * @covers \Linker\Commerce\Plugin
 */
final class PluginTest extends TestCase {

	private const FILE = '/srv/www/wp-content/plugins/linker-commerce/linker-commerce.php';

	/**
	 * The plugin hooks text domain loading (first thing on init), both Abilities
	 * API registration points, both REST routes, the figure and FAQ meta boxes,
	 * the inquiry chain (once all plugins are loaded) and the presentation CLI.
	 */
	public function test_register_adds_the_hooks(): void {
		$d      = $this->dependencies();
		[
			'abilities'       => $abilities,
			'selection_facts' => $selection_facts,
			'engineering'     => $engineering,
			'product_search'  => $product_search,
			'search_scope'    => $search_scope,
			'figures'         => $figures,
			'faqs'            => $faqs,
			'documents'       => $documents,
		]       = $d;
		$plugin = new Plugin( self::FILE, $abilities, $selection_facts, $engineering, $product_search, $search_scope, new ContactModule(), $figures, $faqs, $documents );

		WP_Mock::expectActionAdded( 'init', array( $plugin, 'load_textdomain' ), 0 );
		WP_Mock::expectActionAdded( 'wp_abilities_api_categories_init', array( $abilities, 'register_category' ) );
		WP_Mock::expectActionAdded( 'wp_abilities_api_init', array( $abilities, 'register_abilities' ) );
		WP_Mock::expectActionAdded( 'rest_api_init', array( $selection_facts, 'register_routes' ) );
		WP_Mock::expectActionAdded( 'rest_api_init', array( \Linker\Commerce\Presentation\DraftCountEndpoint::class, 'register' ) );
		WP_Mock::expectActionAdded( 'rest_api_init', array( new AnyInstance( \Linker\Commerce\Landing\ArrivalEndpoint::class ), 'register_routes' ) ); // @phpstan-ignore argument.type (WP_Mock matcher)
		WP_Mock::expectActionAdded( 'rest_api_init', array( new AnyInstance( \Linker\Commerce\Landing\InquiryEndpoint::class ), 'register_routes' ) ); // @phpstan-ignore argument.type (WP_Mock matcher)
		WP_Mock::expectActionAdded( 'admin_menu', array( new AnyInstance( \Linker\Commerce\Landing\AttachmentReview::class ), 'menu' ) ); // @phpstan-ignore argument.type (WP_Mock matcher)
		WP_Mock::expectActionAdded( 'admin_post_linker_lp_attachment', array( new AnyInstance( \Linker\Commerce\Landing\AttachmentReview::class ), 'download' ) ); // @phpstan-ignore argument.type (WP_Mock matcher)
		WP_Mock::expectActionAdded( 'plugins_loaded', array( $plugin, 'register_commerce' ) );
		WP_Mock::expectFilterAdded( 'rest_post_dispatch', array( new AnyInstance( \Linker\Commerce\Products\Publication\FreshRest::class ), 'response' ), 20, 3 ); // @phpstan-ignore argument.type (WP_Mock matcher)
		WP_Mock::expectActionAdded( 'rest_api_init', array( $engineering, 'register_routes' ) );
		WP_Mock::expectActionAdded( 'rest_api_init', array( $product_search, 'register_routes' ) );
		WP_Mock::expectActionAdded( 'add_meta_boxes', array( $figures, 'register' ) );
		WP_Mock::expectActionAdded( 'save_post_product', array( $figures, 'save' ) );
		WP_Mock::expectActionAdded( 'admin_notices', array( $figures, 'notice_refused' ) );
		WP_Mock::expectActionAdded( 'add_meta_boxes', array( $faqs, 'register' ) );
		WP_Mock::expectActionAdded( 'save_post_product', array( $faqs, 'save' ) );
		WP_Mock::expectActionAdded( 'admin_notices', array( $faqs, 'notice_refused' ) );
		WP_Mock::expectActionAdded( 'add_meta_boxes', array( $documents, 'register' ) );
		WP_Mock::expectActionAdded( 'save_post_product', array( $documents, 'save' ) );
		WP_Mock::expectFilterAdded( 'pre_attachment_url_to_postid', array( \Linker\Commerce\Products\Publication\DocumentFiles::class, 'manifest_attachment_id' ), PHP_INT_MAX, 2 );
		WP_Mock::expectActionAdded( 'add_meta_boxes', array( new AnyInstance( \Linker\Commerce\Products\Publication\CompatibilityEditor::class ), 'box' ) ); // @phpstan-ignore argument.type (WP_Mock matcher)
		WP_Mock::expectActionAdded( 'save_post_product', array( new AnyInstance( \Linker\Commerce\Products\Publication\CompatibilityEditor::class ), 'save' ), 30 ); // @phpstan-ignore argument.type (WP_Mock matcher)
		WP_Mock::expectActionAdded( 'admin_notices', array( new AnyInstance( \Linker\Commerce\Products\Publication\CompatibilityEditor::class ), 'notice' ) ); // @phpstan-ignore argument.type (WP_Mock matcher)
		WP_Mock::expectActionAdded( 'add_meta_boxes', array( new AnyInstance( \Linker\Commerce\Products\Publication\PackageContentsEditor::class ), 'box' ) ); // @phpstan-ignore argument.type (WP_Mock matcher)
		WP_Mock::expectActionAdded( 'save_post_product', array( new AnyInstance( \Linker\Commerce\Products\Publication\PackageContentsEditor::class ), 'save' ), 30 ); // @phpstan-ignore argument.type (WP_Mock matcher)
		WP_Mock::expectActionAdded( 'admin_notices', array( new AnyInstance( \Linker\Commerce\Products\Publication\PackageContentsEditor::class ), 'notice' ) ); // @phpstan-ignore argument.type (WP_Mock matcher)
		WP_Mock::expectActionAdded( 'cli_init', array( $plugin, 'register_cli' ) );
		WP_Mock::expectActionAdded( 'plugins_loaded', array( $plugin, 'stand_down_legacy_template_preemption' ) );

		// The contact module mounts its shortcode and handler and keeps the
		// email classes known to WooCommerce.
		$shortcode = null;
		WP_Mock::userFunction(
			'add_shortcode',
			array(
				'times'  => 1,
				'return' => static function ( string $tag, $callback ) use ( &$shortcode ): void {
					$shortcode = array( $tag, $callback );
				},
			)
		);
		WP_Mock::expectActionAdded( 'rest_api_init', array( new AnyInstance( \Linker\Commerce\Contact\SessionEndpoint::class ), 'register_routes' ) ); // @phpstan-ignore argument.type (WP_Mock matcher)
		WP_Mock::expectActionAdded( 'rest_api_init', array( new AnyInstance( \Linker\Commerce\Contact\SubmitEndpoint::class ), 'register_routes' ) ); // @phpstan-ignore argument.type (WP_Mock matcher)
		WP_Mock::expectActionAdded( 'template_redirect', array( new AnyInstance( ContactModule::class ), 'prepare_form_owner' ) ); // @phpstan-ignore argument.type
		WP_Mock::expectActionAdded( 'template_redirect', array( new AnyInstance( ContactModule::class ), 'render_article_form' ), 100 ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'the_content', array( new AnyInstance( ContactModule::class ), 'mount_form' ), 9 ); // @phpstan-ignore argument.type
		WP_Mock::expectActionAdded( 'wp_enqueue_scripts', array( new AnyInstance( ContactModule::class ), 'enqueue_language' ) ); // @phpstan-ignore argument.type (WP_Mock AnyInstance matcher fixture)
		WP_Mock::expectActionAdded( 'wp_enqueue_scripts', array( \Linker\Commerce\Contact\DirectInquiryModal::class, 'enqueue' ) );
		WP_Mock::expectActionAdded( 'wp_enqueue_scripts', array( \Linker\Commerce\Presentation\FloatingInquiry::class, 'enqueue' ) );
		WP_Mock::expectActionAdded( 'wp_footer', array( \Linker\Commerce\Contact\DirectInquiryModal::class, 'render' ) );
		WP_Mock::expectActionAdded( 'wp_footer', array( \Linker\Commerce\Presentation\FloatingInquiry::class, 'render' ) );
		WP_Mock::expectActionAdded( 'admin_post_nopriv_linker_contact', array( new \WP_Mock\Matcher\AnyInstance( \Linker\Commerce\Contact\Handler::class ), 'handle' ) ); // @phpstan-ignore argument.type
		WP_Mock::expectActionAdded( 'admin_post_linker_contact', array( new \WP_Mock\Matcher\AnyInstance( \Linker\Commerce\Contact\Handler::class ), 'handle' ) ); // @phpstan-ignore argument.type
		WP_Mock::expectActionAdded( 'woocommerce_admin_order_data_after_order_details', array( new AnyInstance( \Linker\Commerce\Contact\SelectionView::class ), 'admin' ) ); // @phpstan-ignore argument.type (WP_Mock AnyInstance matcher fixture)
		WP_Mock::expectActionAdded( 'woocommerce_email_order_meta', array( new AnyInstance( \Linker\Commerce\Contact\SelectionView::class ), 'email' ), 10, 4 ); // @phpstan-ignore argument.type (WP_Mock AnyInstance matcher fixture)
		WP_Mock::expectFilterAdded( 'woocommerce_privacy_remove_order_personal_data_meta', array( new AnyInstance( \Linker\Commerce\Contact\SelectionView::class ), 'erase' ) ); // @phpstan-ignore argument.type (WP_Mock AnyInstance matcher fixture)
		WP_Mock::expectActionAdded( 'pre_get_posts', array( $search_scope, 'scope' ) );
		WP_Mock::expectFilterAdded( 'woocommerce_redirect_single_search_result', '__return_false' );
		WP_Mock::expectFilterAdded( 'posts_search', array( $search_scope, 'include_models' ), 10, 2 );
		WP_Mock::expectFilterAdded( 'posts_search_orderby', array( $search_scope, 'rank_power_matches' ), 10, 2 );

		// AnyInstance matches the object the registration constructs.
		WP_Mock::expectActionAdded( 'template_redirect', array( new AnyInstance( ProductFilters::class ), 'normalize_query' ), 0 ); // @phpstan-ignore argument.type
		WP_Mock::expectActionAdded( 'pre_get_posts', array( new AnyInstance( ProductFilters::class ), 'filter' ), 99 ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'woocommerce_structured_data_type_for_page', array( new AnyInstance( PageSchema::class ), 'strip_online_store_type' ) ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'woocommerce_structured_data_online_store', '__return_false' );
		WP_Mock::expectFilterAdded( 'woocommerce_structured_data_product', '__return_false' );
		WP_Mock::expectFilterAdded( 'seopress_schemas_website', array( new AnyInstance( PageSchema::class ), 'website' ) ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'seopress_schemas_auto_article_json', array( new AnyInstance( PageSchema::class ), 'article_schema' ) ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'seopress_pro_get_json_data_author', array( new AnyInstance( PageSchema::class ), 'author_schema' ), 10, 2 ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'seopress_get_json_data_organization', array( new AnyInstance( PageSchema::class ), 'organization' ) ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'seopress_schemas_auto_custom_html', array( new AnyInstance( PageSchema::class ), 'about_publisher' ) ); // @phpstan-ignore argument.type
		WP_Mock::expectActionAdded( 'wp_head', array( new AnyInstance( PageSchema::class ), 'print_blocks' ) ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'seopress_schemas_graph_enabled', '__return_false', 99 );
		WP_Mock::expectActionAdded( 'wp_head', array( new AnyInstance( SchemaGraph::class ), 'start_buffer' ), -1000 ); // @phpstan-ignore argument.type
		WP_Mock::expectActionAdded( 'wp_head', array( new AnyInstance( SchemaGraph::class ), 'flush_buffer' ), 9999 ); // @phpstan-ignore argument.type
		foreach ( array( 'seopress_titles_title', 'pre_get_document_title' ) as $hook ) {
			WP_Mock::expectFilterAdded( $hook, array( new AnyInstance( PageIndexing::class ), 'brand_title' ), 45 ); // @phpstan-ignore argument.type
		}
		foreach ( array( 'seopress_social_og_title', 'seopress_social_twitter_card_title' ) as $hook ) {
			WP_Mock::expectFilterAdded( $hook, array( new AnyInstance( PageIndexing::class ), 'brand_social_title' ), 45 ); // @phpstan-ignore argument.type
		}
		WP_Mock::expectFilterAdded( 'seopress_titles_noindex_bypass', array( new AnyInstance( PageIndexing::class ), 'noindex' ) ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'seopress_titles_robots_attrs', array( new AnyInstance( PageIndexing::class ), 'robots' ) ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'wp_robots', array( new AnyInstance( PageIndexing::class ), 'native_robots' ) ); // @phpstan-ignore argument.type
		$markdown = new AnyInstance( \Linker\Commerce\Storefront\AgentMarkdown::class );
		WP_Mock::expectFilterAdded( 'do_parse_request', array( $markdown, 'serve_well_known' ), -1 ); // @phpstan-ignore argument.type
		WP_Mock::expectActionAdded( 'wp_head', array( $markdown, 'print_discovery_links' ), 5 ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'rest_index', array( $markdown, 'rest_index_description' ) ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'seopress_agent_ready_api_catalog', array( $markdown, 'api_catalog_payload' ), 20 ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'seopress_agent_ready_link_headers', array( $markdown, 'archive_links' ) ); // @phpstan-ignore argument.type
		WP_Mock::expectActionAdded( 'template_redirect', \Mockery::type( \Closure::class ), 11 );
		WP_Mock::expectFilterAdded( 'seopress_agent_ready_markdown_post_types', array( $markdown, 'markdown_post_types' ) ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'seopress_agent_ready_html_to_markdown', array( $markdown, 'html_to_markdown' ), 10, 2 ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'seopress_agent_ready_markdown_body', array( $markdown, 'markdown_body' ), 20, 2 ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'seopress_agent_ready_home_markdown_body', array( $markdown, 'home_markdown_body' ), 20 ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'seopress_agent_ready_a2a_agent_card', array( $markdown, 'a2a_card' ), 20 ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'seopress_agent_ready_mcp_card', array( $markdown, 'mcp_card' ), 20 ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'seopress_agent_ready_agent_skills', array( $markdown, 'clean_well_known_card' ), 20 ); // @phpstan-ignore argument.type
		$crawl = new AnyInstance( \Linker\Commerce\Storefront\CrawlHygiene::class );
		WP_Mock::expectFilterAdded( 'the_content', array( $crawl, 'content_links' ), 8 ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'robots_txt', array( $crawl, 'robots_txt' ), 99, 2 ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'seopress_agent_ready_content_signal', array( $crawl, 'content_signal' ) ); // @phpstan-ignore argument.type
		WP_Mock::expectActionAdded( 'send_headers', array( $crawl, 'feed_link_headers' ), 15 ); // @phpstan-ignore argument.type
		WP_Mock::expectActionAdded( 'pre_get_posts', array( $crawl, 'product_feed' ), 100 ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'the_guid', array( $crawl, 'feed_guid' ), 5, 2 ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'self_link', array( $crawl, 'feed_self_link' ) ); // @phpstan-ignore argument.type
		WP_Mock::expectActionAdded( 'rss2_head', array( $crawl, 'rss2_hub' ) ); // @phpstan-ignore argument.type
		WP_Mock::expectActionAdded( 'atom_head', array( $crawl, 'atom_hub' ) ); // @phpstan-ignore argument.type
		foreach ( array( 'publish_product', 'woocommerce_new_product', 'woocommerce_update_product' ) as $hook ) {
			WP_Mock::expectActionAdded( $hook, array( $crawl, 'queue_product' ) ); // @phpstan-ignore argument.type
		}
		WP_Mock::expectActionAdded( 'shutdown', array( $crawl, 'ping_changed_products' ) ); // @phpstan-ignore argument.type
		WP_Mock::expectActionAdded( 'publish_post', array( $crawl, 'ping_websub' ), 20, 2 ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'wp_headers', array( $crawl, 'headers' ) ); // @phpstan-ignore argument.type
		WP_Mock::expectActionAdded( 'template_redirect', array( $crawl, 'respond' ), 2 ); // @phpstan-ignore argument.type
		WP_Mock::expectActionAdded( 'init', array( $crawl, 'register_instant_indexing' ), 20 ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'seopress_instant_indexing_post_request_args', array( $crawl, 'indexnow_args' ) ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'pre_http_request', array( $crawl, 'skip_empty_indexnow' ), 10, 3 ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'wp_headers', array( new AnyInstance( PageIndexing::class ), 'headers' ) ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'pll_rel_hreflang_attributes', array( new AnyInstance( PageIndexing::class ), 'alternates' ), 50 ); // @phpstan-ignore argument.type
		WP_Mock::expectActionAdded( 'wp_head', array( new AnyInstance( PageIndexing::class ), 'unpaired_product_alternates' ), 2 ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'seopress_titles_canonical_on_noindex', array( new AnyInstance( PageIndexing::class ), 'canonical' ), 50 ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'seopress_titles_canonical', array( new AnyInstance( PageIndexing::class ), 'canonical_tag' ), 20 ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'seopress_social_og_url', array( new AnyInstance( PageIndexing::class ), 'product_og_url' ), 20 ); // @phpstan-ignore argument.type
		foreach ( array( \Linker\Commerce\Storefront\PdfSitemap::class, \Linker\Commerce\Products\ToolkitEndpoint::class ) as $endpoint ) {
			WP_Mock::expectFilterAdded( 'do_parse_request', array( new AnyInstance( $endpoint ), 'serve' ), 1 ); // @phpstan-ignore argument.type
		}
		$sync = new AnyInstance( \Linker\Commerce\Storefront\SitemapSync::class );
		WP_Mock::expectFilterAdded( 'seopress_sitemaps_urlset', array( $sync, 'xmlns' ) ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'seopress_sitemaps_single_img', array( $sync, 'page_images' ), 20, 2 ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'seopress_sitemaps_single_url', array( $sync, 'post_entry' ), 30, 2 ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'seopress_sitemaps_term_single_url', array( $sync, 'term_entry' ), 30, 2 ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'seopress_sitemaps_no_archive_link', array( $sync, 'archive_xml' ), 20, 2 ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'seopress_sitemaps_xml_index', array( $sync, 'index_xml' ) ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'seopress_sitemaps_url', array( $sync, 'entry_xml' ), 20, 2 ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'seopress_sitemaps_cache_duration', array( $sync, 'cache_duration' ) ); // @phpstan-ignore argument.type
		foreach ( array( 'clean_term_cache', 'set_object_terms' ) as $hook ) {
			WP_Mock::expectActionAdded( $hook, array( $sync, 'clear_dates' ), 10, 0 ); // @phpstan-ignore argument.type
		}
		foreach ( array( 'save_post', 'deleted_post' ) as $hook ) {
			WP_Mock::expectActionAdded( $hook, array( $sync, 'post_changed' ), 10, 2 ); // @phpstan-ignore argument.type
		}
		WP_Mock::expectActionAdded( 'transition_post_status', array( $sync, 'transition' ), 10, 3 ); // @phpstan-ignore argument.type
		foreach ( array( 'woocommerce_new_product', 'woocommerce_update_product' ) as $hook ) {
			WP_Mock::expectActionAdded( $hook, array( $sync, 'product_changed' ), 10, 0 ); // @phpstan-ignore argument.type
		}
		WP_Mock::expectFilterAdded( 'seopress_sitemaps_single_url', array( new AnyInstance( PageIndexing::class ), 'sitemap' ), 20, 2 ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'seopress_titles_desc', array( new AnyInstance( ProductSchema::class ), 'description' ), 45 ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'seopress_titles_title', array( new AnyInstance( ProductSchema::class ), 'title' ), 45 ); // @phpstan-ignore argument.type
		$page_copy_hooks = array(
			'the_title'                         => array( 'guide_title', 2 ),
			'seopress_titles_desc'              => array( 'description', 1 ),
			'seopress_social_og_desc'           => array( 'guide_social_description', 1 ),
			'seopress_social_twitter_card_desc' => array( 'guide_social_description', 1 ),
		);
		foreach ( $page_copy_hooks as $hook => list( $callback, $args ) ) {
			WP_Mock::expectFilterAdded( $hook, array( new AnyInstance( PageIndexing::class ), $callback ), 45, $args ); // @phpstan-ignore argument.type
		}
		foreach ( array( 'seopress_social_og_title', 'seopress_social_twitter_card_title', 'seopress_social_og_desc', 'seopress_social_twitter_card_desc' ) as $hook ) {
			WP_Mock::expectFilterAdded( $hook, array( new AnyInstance( ProductSchema::class ), 'social' ), 45 ); // @phpstan-ignore argument.type
		}
		WP_Mock::expectActionAdded( 'wp_head', array( new AnyInstance( ProductSchema::class ), 'print_block' ) ); // @phpstan-ignore argument.type
		WP_Mock::expectActionAdded( 'wp_head', array( new AnyInstance( \Linker\Commerce\Storefront\ArchiveSchema::class ), 'print_block' ) ); // @phpstan-ignore argument.type
		WP_Mock::expectActionAdded( 'init', array( new AnyInstance( Monitor::class ), 'schedule' ) ); // @phpstan-ignore argument.type
		WP_Mock::expectActionAdded( Monitor::HOOK, array( new AnyInstance( Monitor::class ), 'run' ) ); // @phpstan-ignore argument.type
		WP_Mock::userFunction( 'register_deactivation_hook' );

		WP_Mock::expectActionAdded( 'template_redirect', array( new AnyInstance( \Linker\Commerce\Consent\BasicMode::class ), 'read_conversion' ), 99 ); // @phpstan-ignore argument.type
		WP_Mock::expectActionAdded( 'wp_enqueue_scripts', array( new AnyInstance( \Linker\Commerce\Consent\BasicMode::class ), 'enqueue_withdrawal' ), 0 ); // @phpstan-ignore argument.type
		WP_Mock::expectActionAdded( 'wp_enqueue_scripts', array( new AnyInstance( \Linker\Commerce\Consent\BasicMode::class ), 'google_loader_purpose' ), 2 ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'seopress_clarity_tracking_js', array( new AnyInstance( \Linker\Commerce\Consent\BasicMode::class ), 'clarity_project' ) ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'wp_get_consent_type', array( new AnyInstance( \Linker\Commerce\Consent\BasicMode::class ), 'opt_in' ) ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'script_loader_tag', array( new AnyInstance( \Linker\Commerce\Consent\BasicMode::class ), 'hold_google_tag' ), 30, 2 ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'option_seopress_google_analytics_option_name', array( new AnyInstance( \Linker\Commerce\Consent\BasicMode::class ), 'hold_seopress_custom_tracking' ) ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'googlesitekit_consent_defaults', array( new AnyInstance( \Linker\Commerce\Consent\BasicMode::class ), 'deny_everywhere' ) ); // @phpstan-ignore argument.type
		WP_Mock::expectActionAdded( 'wp_enqueue_scripts', array( new AnyInstance( \Linker\Commerce\Presentation\BlockStyles::class ), 'drop_global_styles' ), 100 ); // @phpstan-ignore argument.type
		WP_Mock::expectActionAdded( 'wp_footer', array( new AnyInstance( \Linker\Commerce\Presentation\BlockStyles::class ), 'drop_global_styles' ), 2 ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'should_load_separate_core_block_assets', '__return_true' );
		WP_Mock::expectFilterAdded( 'googlesitekit_consent_category_map', array( new AnyInstance( \Linker\Commerce\Consent\BasicMode::class ), 'without_personalized_ads' ) ); // @phpstan-ignore argument.type
		WP_Mock::expectFilterAdded( 'option_cky_banner_template', array( new AnyInstance( \Linker\Commerce\Consent\BasicMode::class ), 'banner_close_alt' ) ); // @phpstan-ignore argument.type

		$publication = \Linker\Commerce\Products\Publication\Module::class;
		$visibility  = \Linker\Commerce\Products\Publication\Visibility::class;
		foreach ( array( 'rest_product_query', 'rest_post_search_query' ) as $hook ) {
			WP_Mock::expectFilterAdded( $hook, array( new AnyInstance( $visibility ), 'mark_rest_read' ), 100 ); // @phpstan-ignore argument.type (WP_Mock matcher)
		}
		$preparation = \Linker\Commerce\Products\Publication\PreparationJobs::class;
		$access      = \Linker\Commerce\Products\Publication\DocumentAccess::class;
		$controller  = \Linker\Commerce\Products\Publication\Controller::class;
		$reference   = \Linker\Commerce\Products\EngineeringReference::class;
		WP_Mock::expectActionAdded( 'woocommerce_product_options_general_product_data', array( new AnyInstance( $reference ), 'fields' ) ); // @phpstan-ignore argument.type (WP_Mock callback matcher)
		WP_Mock::expectActionAdded( 'woocommerce_admin_process_product_object', array( new AnyInstance( $reference ), 'save' ) ); // @phpstan-ignore argument.type (WP_Mock callback matcher)
		WP_Mock::expectActionAdded( 'woocommerce_after_product_object_save', array( new AnyInstance( $reference ), 'remove_category' ) ); // @phpstan-ignore argument.type (WP_Mock callback matcher)
		WP_Mock::expectActionAdded( 'set_object_terms', array( new AnyInstance( $reference ), 'assigned_categories' ), 20, 4 ); // @phpstan-ignore argument.type (WP_Mock callback matcher)
		WP_Mock::expectActionAdded( 'wc_schedule_update_product_default_cat', array( new AnyInstance( $reference ), 'remove_default_categories' ), 20 ); // @phpstan-ignore argument.type (WP_Mock callback matcher)
		WP_Mock::expectFilterAdded( 'woocommerce_is_purchasable', array( new AnyInstance( $visibility ), 'purchasable' ), 20, 2 ); // @phpstan-ignore argument.type (WP_Mock callback matcher)
		foreach ( array( array( 'rest_api_init', $controller, 'register_routes', 10, 1 ), array( 'linker_publication_reconcile', $preparation, 'reconcile', 10, 1 ), array( 'woocommerce_after_product_object_save', $publication, 'product_saved', 10, 1 ), array( 'template_redirect', $access, 'serve', 0, 1 ), array( 'pre_get_posts', $visibility, 'query', 100, 1 ), array( 'template_redirect', $visibility, 'single_product', 0, 1 ), array( 'woocommerce_cart_loaded_from_session', $visibility, 'prune', 1, 1 ), array( 'woocommerce_before_calculate_totals', $visibility, 'prune', 1, 1 ) ) as [ $hook, $class, $method, $priority, $args ] ) {
			WP_Mock::expectActionAdded( $hook, array( new AnyInstance( $class ), $method ), $priority, $args ); // @phpstan-ignore argument.type (WP_Mock matcher)
		}
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			WP_Mock::expectActionAdded( $hook, array( new AnyInstance( $publication ), 'managed_documents' ), 10, 3 ); // @phpstan-ignore argument.type (WP_Mock matcher)
		}
		foreach ( array( 'save_post_product', 'set_object_terms', 'deleted_term_relationships', 'add_attachment', 'edit_attachment', 'delete_attachment', 'pll_save_post', 'woocommerce_update_product' ) as $hook ) {
			WP_Mock::expectActionAdded( $hook, array( new AnyInstance( $publication ), 'source_changed' ) ); // @phpstan-ignore argument.type (WP_Mock matcher)
		}
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			WP_Mock::expectActionAdded( $hook, array( new AnyInstance( $publication ), 'metadata_changed' ), 10, 3 ); // @phpstan-ignore argument.type (WP_Mock matcher)
		}
		foreach ( array( array( 'transition_post_status', 'status_changed', 3 ), array( 'deleted_post', 'source_deleted', 2 ), array( 'edited_term', 'term_changed', 3 ), array( 'created_term', 'term_changed', 3 ), array( 'delete_term', 'term_changed', 3 ) ) as [ $hook, $method, $args ] ) {
			WP_Mock::expectActionAdded( $hook, array( new AnyInstance( $publication ), $method ), 10, $args ); // @phpstan-ignore argument.type (WP_Mock matcher)
		}
		foreach ( array( array( 'rest_request_before_callbacks', $visibility, 'enter', 1, 3 ), array( 'rest_request_after_callbacks', $visibility, 'leave', 1, 3 ), array( 'woocommerce_product_is_visible', $visibility, 'visible', 10, 2 ), array( 'mod_rewrite_rules', $access, 'rewrite_rules', 10, 1 ), array( 'attachment_fields_to_edit', $publication, 'attachment_fields', 10, 2 ), array( 'attachment_fields_to_save', $publication, 'save_attachment', 10, 2 ) ) as [ $hook, $class, $method, $priority, $args ] ) {
			WP_Mock::expectFilterAdded( $hook, array( new AnyInstance( $class ), $method ), $priority, $args ); // @phpstan-ignore argument.type (WP_Mock matcher)
		}

		WP_Mock::expectActionAdded( 'wp_enqueue_scripts', array( \Linker\Commerce\Products\Publication\DocumentPreview::class, 'enqueue' ) );
		WP_Mock::expectFilterAdded( 'mod_rewrite_rules', array( \Linker\Commerce\Products\Publication\DocumentCache::class, 'request_rules' ), 20 );

		$plugin->register();

		$this->assertSame( 'linker_contact_form', $shortcode[0] ?? null );
		$this->assertInstanceOf( \Linker\Commerce\Contact\Form::class, $shortcode[1][0] ?? null );
		$this->assertSame( 'render', $shortcode[1][1] ?? null );
		$this->assertConditionsMet();
	}

	/**
	 * The plugin's dependencies, fresh for one test.
	 *
	 * @return array{abilities: Registrar, selection_facts: SelectionFactsController, engineering: EngineeringFeedController, product_search: ProductSearchController, search_scope: SearchScope, figures: FiguresMetaBox, faqs: FaqsMetaBox, documents: DocumentsMetaBox}
	 */
	private function dependencies(): array {
		return array(
			'abilities'       => new Registrar( self::FILE ),
			'selection_facts' => new SelectionFactsController(),
			'engineering'     => new EngineeringFeedController(),
			'product_search'  => new ProductSearchController(),
			'search_scope'    => new SearchScope(),
			'figures'         => new FiguresMetaBox(),
			'faqs'            => new FaqsMetaBox(),
			'documents'       => new DocumentsMetaBox(),
		);
	}

	/**
	 * The legacy commerce renderer (terravolt-b2b-core) filters
	 * template_include at PHP_INT_MAX, above LiveCanvas's 99998, and takes the
	 * commerce page types away from the dynamic templates for as long as it is
	 * installed. The stand-down removes exactly that callback; without the old
	 * plugin it removes nothing.
	 */
	public function test_stand_down_removes_the_legacy_template_filter(): void {
		WP_Mock::userFunction(
			'remove_filter',
			array(
				'times' => 1,
				'args'  => array( 'template_include', 'tv_b2b_template_include', PHP_INT_MAX ),
			)
		);

		$d = $this->dependencies();
		( new Plugin( self::FILE, $d['abilities'], $d['selection_facts'], $d['engineering'], $d['product_search'], $d['search_scope'], new ContactModule(), $d['figures'], $d['faqs'], $d['documents'] ) )->stand_down_legacy_template_preemption();

		$this->assertConditionsMet();
	}

	/**
	 * Without WooCommerce the inquiry chain adds nothing (WP_Mock's strict mode would fail on any hook).
	 * The full chain is wired against a real WooCommerce in tests/php/Integration.
	 */
	public function test_register_commerce_needs_woocommerce(): void {
		$d = $this->dependencies();
		( new Plugin( self::FILE, $d['abilities'], $d['selection_facts'], $d['engineering'], $d['product_search'], $d['search_scope'], new ContactModule(), $d['figures'], $d['faqs'], $d['documents'] ) )->register_commerce();

		$this->assertFalse( class_exists( 'WooCommerce' ) );
	}

	/**
	 * Translations load from the plugin's own languages/ directory.
	 */
	public function test_load_textdomain_uses_the_languages_directory(): void {
		WP_Mock::userFunction(
			'plugin_basename',
			array(
				'args'   => array( self::FILE ),
				'return' => 'linker-commerce/linker-commerce.php',
			)
		);
		WP_Mock::userFunction(
			'load_plugin_textdomain',
			array(
				'times' => 1,
				'args'  => array( 'linker-commerce', false, 'linker-commerce/languages' ),
			)
		);

		$d = $this->dependencies();
		( new Plugin( self::FILE, $d['abilities'], $d['selection_facts'], $d['engineering'], $d['product_search'], $d['search_scope'], new ContactModule(), $d['figures'], $d['faqs'], $d['documents'] ) )->load_textdomain();

		$this->assertConditionsMet();
	}
}

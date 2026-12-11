<?php
/**
 * Tests for the plugin bootstrap.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Tests\Unit;

use Linker\Tools\Assets;
use Linker\Tools\Configurator\EngineProxy;
use Linker\Tools\Configurator\Mount;
use Linker\Tools\Genie\ContactRequest;
use Linker\Tools\Genie\Conversations;
use Linker\Tools\Genie\PageContext;
use Linker\Tools\Genie\Entries;
use Linker\Tools\Genie\Hero;
use Linker\Tools\Genie\ConversationMail;
use Linker\Tools\Genie\InquiryRequest;
use Linker\Tools\Genie\PageCache;
use Linker\Tools\Genie\PageIndexing;
use Linker\Tools\Genie\Preview;
use Linker\Tools\Genie\Proxy;
use Linker\Tools\Genie\QualityPage;
use Linker\Tools\Genie\QualityRoute;
use Linker\Tools\Genie\QualityStore;
use Linker\Tools\Genie\Thread;
use Linker\Tools\Genie\Retention;
use Linker\Tools\Genie\UserContext;
use Linker\Tools\Genie\WindPress;
use Linker\Tools\Plugin;
use Linker\Tools\Redirects;
use Linker\Tools\SiteChrome;
use WP_Mock;
use WP_Mock\Tools\TestCase;

/**
 * Tests for Plugin.
 *
 * @covers \Linker\Tools\Plugin
 */
final class PluginTest extends TestCase {


	private const FILE = '/srv/www/wp-content/plugins/linker-tools/linker-tools.php';

	/**
	 * The plugin registers its scripts, conversations, redirects and chrome,
	 * the proxy on rest_api_init, the entries' hooks, the retention's hooks, the
	 * identity seam and the scan provider's hooks during registration.
	 */
	public function test_register_adds_the_hooks(): void {
		$assets        = new Assets( self::FILE );
		$redirects     = new Redirects();
		$chrome        = new SiteChrome( self::FILE );
		$conversations = new RecordingConversations();
		$proxy         = new RecordingProxy( $conversations );
		$entries       = new RecordingEntries( self::FILE );
		$retention     = new Retention( self::FILE );
		$browser_claim = new \Linker\Tools\Genie\BrowserClaim( self::FILE );
		$user_context  = new class() extends UserContext {
			/**
			 * Records instead of hooking.
			 *
			 * @var bool
			 */
			public bool $registered = false;

			/**
			 * Records the call.
			 */
			public function register(): void {
				$this->registered = true;
			}
		};
		$windpress     = new WindPress();
		$mount         = new Mount();
		$engine        = new EngineProxy();
		$quality       = new QualityStore();
		$quality_route = new QualityRoute( $quality, 'token' );
		$quality_page  = new QualityPage( $quality, new Thread() );
		$preview       = new Preview();
		$mail          = new ConversationMail( $conversations, new Thread() );
		$contact       = new ContactRequest( $conversations, new Thread(), new PageContext() );
		$inquiry       = new \Linker\Tools\Genie\InquirySummary( $conversations, new Thread() );
		$inquiry_card  = new InquiryRequest( $conversations, new Thread(), new PageContext() );
		$hero          = new Hero();
		$page_cache    = new PageCache( null, 'token' );
		$page_indexing = new PageIndexing();

		WP_Mock::expectActionAdded( 'init', array( $assets, 'register' ) );
		WP_Mock::expectActionAdded( 'init', array( $assets, 'load_text_domain' ) );
		WP_Mock::expectActionAdded( 'init', array( $conversations, 'register' ) );
		WP_Mock::expectActionAdded( 'rest_api_init', array( $proxy, 'register' ) );
		WP_Mock::expectActionAdded( 'before_delete_post', array( $proxy, 'forget' ) );
		WP_Mock::expectActionAdded( 'rest_api_init', array( $engine, 'register' ) );
		WP_Mock::expectActionAdded( 'rest_api_init', array( $quality_route, 'register' ) );
		WP_Mock::expectActionAdded( 'rest_api_init', array( $contact, 'register' ) );
		WP_Mock::expectActionAdded( 'rest_api_init', array( $inquiry_card, 'register' ) );
		WP_Mock::expectFilterAdded( 'do_parse_request', array( \Linker\Tools\LlmsTxt::class, 'serve' ), -1 );
		WP_Mock::expectFilterAdded( QualityStore::SUMMARY_FILTER, array( $quality, 'filter_summary' ), 10, 2 );
		WP_Mock::expectFilterAdded( 'linker_commerce_digest_blocks', array( $quality, 'digest_blocks' ) );
		WP_Mock::expectActionAdded( 'admin_menu', array( $quality_page, 'menu' ) );
		// Priority 1: the retired addresses answer ahead of WordPress's own
		// canonical redirects (Redirects::register()).
		WP_Mock::expectActionAdded( 'template_redirect', array( $redirects, 'normalize_case' ), -5 );
		WP_Mock::expectActionAdded( 'template_redirect', WP_Mock\Functions::type( 'Closure' ), 1 );
		WP_Mock::expectActionAdded( 'wp_enqueue_scripts', array( $chrome, 'assets' ) );
		WP_Mock::expectActionAdded( 'init', array( $retention, 'schedule' ) );
		WP_Mock::expectActionAdded( Retention::HOOK, array( $retention, 'sweep' ) );
		WP_Mock::expectActionAdded( Retention::DELETE_HOOK, array( $retention, 'delete' ) );
		WP_Mock::expectActionAdded( 'init', array( $browser_claim, 'schedule' ) );
		WP_Mock::expectActionAdded( \Linker\Tools\Genie\BrowserClaim::HOOK, array( $browser_claim, 'sweep' ) );
		WP_Mock::expectFilterAdded( 'f!windpress/core/cache:compile.providers', array( $windpress, 'providers' ) );
		// The configurator page's LiveCanvas template prints this shortcode.
		WP_Mock::userFunction(
			'add_shortcode',
			array(
				'times' => 1,
				'args'  => array( 'linker_configurator', array( $mount, 'shortcode' ) ),
			)
		);
		// Genie's preview card: its script on the pages that carry it, the
		// card in the footer (ticket #249).
		WP_Mock::expectActionAdded( 'wp_enqueue_scripts', array( $preview, 'assets' ) );
		WP_Mock::expectActionAdded( 'wp_footer', array( $preview, 'card' ) );
		WP_Mock::userFunction( 'register_deactivation_hook' );
		// The confirmation link of a guest's "email me" (ticket #235).
		WP_Mock::expectActionAdded( 'admin_post_nopriv_' . ConversationMail::CONFIRM_ACTION, array( $mail, 'handle_link' ) );
		WP_Mock::expectActionAdded( 'admin_post_' . ConversationMail::CONFIRM_ACTION, array( $mail, 'handle_link' ) );
		WP_Mock::expectFilterAdded( 'linker_commerce_conversation_mail_source_current', array( $mail, 'source_current' ), 10, 3 );
		/**
		 * WP_Mock supports a nested instance matcher for a method callback.
		 *
		 * @phpstan-ignore argument.type
		 */
		WP_Mock::expectFilterAdded( 'linker_commerce_inquiry_assessment_context', array( WP_Mock\Functions::type( \Linker\Tools\Genie\InquiryAssessmentContext::class ), 'read' ), 10, 3 );
		// The inquiry's conversation summary (#244).
		WP_Mock::expectFilterAdded( \Linker\Tools\Genie\InquirySummary::FILTER, array( $inquiry, 'answer' ), 10, 2 );
		// The home hero's entry (#232).
		WP_Mock::expectActionAdded( 'wp_enqueue_scripts', array( $hero, 'assets' ) );
		WP_Mock::expectActionAdded( 'wp_footer', array( $hero, 'config' ) );
		// A saved page drops Genie's cached copy (#405).
		WP_Mock::expectActionAdded( 'pre_post_update', array( $page_cache, 'before_post_saved' ) );
		WP_Mock::expectActionAdded( 'wp_after_insert_post', array( $page_cache, 'post_saved' ), 10, 4 );
		WP_Mock::expectActionAdded( 'edit_terms', array( $page_cache, 'before_term_saved' ), 10, 2 );
		WP_Mock::expectActionAdded( 'edited_term', array( $page_cache, 'term_saved' ), 10, 3 );
		WP_Mock::expectActionAdded( 'set_object_terms', array( $page_cache, 'object_terms_set' ), 10, 6 );
		// The workspace page stays out of the index and the XML sitemap.
		WP_Mock::expectFilterAdded( 'seopress_titles_noindex_bypass', array( $page_indexing, 'noindex' ) );
		WP_Mock::expectFilterAdded( 'seopress_titles_robots_attrs', array( $page_indexing, 'seopress_robots' ) );
		WP_Mock::expectFilterAdded( 'wp_headers', array( $page_indexing, 'headers' ) );
		WP_Mock::expectFilterAdded( 'wp_robots', array( $page_indexing, 'robots' ) );
		WP_Mock::expectFilterAdded( 'pll_rel_hreflang_attributes', array( $page_indexing, 'alternates' ), 50 );
		WP_Mock::expectFilterAdded( 'seopress_titles_desc', array( $page_indexing, 'description' ), 50 );
		WP_Mock::expectFilterAdded( 'seopress_sitemaps_single_url', array( $page_indexing, 'drop_from_sitemap' ), 10, 2 );

		$replies         = new \Linker\Tools\Protection\Replies();
		$resources       = new \Linker\Tools\Protection\Resources( $replies );
		$provider_budget = new \Linker\Tools\Protection\ProviderBudget();
		WP_Mock::expectFilterAdded( 'linker_tools_provider_debit', array( $provider_budget, 'take' ), 10, 2 );
		WP_Mock::expectFilterAdded( 'rest_dispatch_request', array( $resources, 'dispatch' ), 10, 4 );
		WP_Mock::expectFilterAdded( 'linker_commerce_public_business_context', array( $resources, 'context' ) );
		WP_Mock::expectActionAdded( 'init', array( $replies, 'register' ) );
		WP_Mock::expectActionAdded( 'linker_tools_expire_genie_turn', array( $proxy, 'expire' ), 10, 2 );
		WP_Mock::expectActionAdded( 'linker_tools_reply_cleanup', array( $replies, 'expire' ) );
		WP_Mock::expectActionAdded( 'wp_print_footer_scripts', array( $resources, 'assets' ), 0 );
		WP_Mock::userFunction( 'wp_next_scheduled', array( 'return' => 1 ) );

		( new Plugin( $assets, $redirects, $chrome, $conversations, $proxy, $entries, $retention, $browser_claim, $user_context, $windpress, $mount, $engine, $quality, $quality_route, $quality_page, $preview, $mail, $contact, $inquiry, $inquiry_card, $hero, $page_cache, $page_indexing, $resources, $provider_budget ) )->register();

		$this->assertSame( array( 'registered' ), $entries->calls );
		$this->assertTrue( $user_context->registered, 'the identity seam is hooked' );
		$this->assertConditionsMet();
	}
}

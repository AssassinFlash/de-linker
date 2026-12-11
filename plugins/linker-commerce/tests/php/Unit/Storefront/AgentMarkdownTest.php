<?php
/**
 * Public Markdown representations.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Storefront;

use Linker\Commerce\Storefront\AgentMarkdown;
use WP_Mock;
use WP_Mock\Tools\TestCase;

/**
 * Verify the alternate public representations.
 *
 * @covers \Linker\Commerce\Storefront\AgentMarkdown
 */
final class AgentMarkdownTest extends TestCase {
	/**
	 * Variant pages still serve requested Markdown while omitting both discovery links.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_secondary_model_markdown_is_available_without_alternates(): void {
		$this->site_root();
		$families = \Mockery::mock( 'alias:Linker\Commerce\Storefront\CanonicalProductFamilies' );
		$families->shouldReceive( 'is_canonical_product' )->with( 31 )->andReturn( false );
		foreach ( array( 'is_admin', 'is_feed', 'is_404', 'is_search', 'is_tax' ) as $flag ) {
			WP_Mock::userFunction( $flag )->andReturn( false );
		}
		WP_Mock::userFunction( 'is_singular' )->andReturnUsing( static fn( string $type ): bool => 'product' === $type );
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( new \WP_Post( (object) array( 'post_type' => 'product' ) ) );
		WP_Mock::userFunction( 'get_queried_object_id' )->andReturn( 31 );
		WP_Mock::userFunction( 'get_post_type' )->andReturn( 'product' );
		WP_Mock::userFunction( 'get_post_status' )->andReturn( 'publish' );
		WP_Mock::userFunction( 'get_post_meta' )->andReturn( '' );
		WP_Mock::userFunction( 'has_filter' )->andReturn( false );
		WP_Mock::userFunction( 'wp_cache_supports' )->andReturn( true );
		WP_Mock::userFunction( 'wp_cache_flush_runtime' )->andReturn( true );
		WP_Mock::passthruFunction( 'esc_url' );
		WP_Mock::passthruFunction( 'esc_url_raw' );
		$markdown = new AgentMarkdown();
		$native   = '<https://linker.test/product/variant/?format=md>; rel="alternate"; type="text/markdown"';
		self::assertContains( 'product', $markdown->markdown_post_types( array( 'post', 'page' ) ) );
		self::assertNotContains( $native, $markdown->archive_links( array( $native ) ) );
		ob_start();
		$markdown->print_discovery_links();
		$head = (string) ob_get_clean();
		self::assertStringNotContainsString( 'text/markdown', $head );
		self::assertStringContainsString( 'llms.txt', $head );
	}

	/** Product publication and sales scope decide whether the alternate is advertised. */
	public function test_product_scope(): void {
		WP_Mock::userFunction( 'is_singular' )->andReturnUsing( static fn( string $type ): bool => 'product' === $type );
		WP_Mock::userFunction( 'wp_cache_supports' )->andReturn( true );
		WP_Mock::userFunction( 'wp_cache_flush_runtime' )->andReturn( true );
		WP_Mock::userFunction( 'get_queried_object_id' )->andReturn( 31, 32, 33 );
		WP_Mock::userFunction( 'get_post_type' )->andReturn( 'product' );
		WP_Mock::userFunction( 'get_post_status' )->andReturnUsing( static fn( int $id ): string => 32 === $id ? 'draft' : 'publish' );
		WP_Mock::userFunction( 'get_post_meta' )->andReturnUsing( static fn( int $id ): string => 33 === $id ? 'reference_cable' : '' );
		WP_Mock::userFunction( 'has_filter' )->andReturn( false );
		$markdown = new AgentMarkdown();
		$types    = array( 'page', 'post' );
		$this->assertContains( 'product', $markdown->markdown_post_types( $types ) );
		$this->assertNotContains( 'product', $markdown->markdown_post_types( $types ) );
		$this->assertNotContains( 'product', $markdown->markdown_post_types( $types ) );
	}

	/** Translated WooCommerce transaction pages retain their original representation. */
	public function test_private_page_scope(): void {
		WP_Mock::userFunction( 'is_singular' )->andReturnUsing( static fn( string $type ): bool => 'page' === $type );
		WP_Mock::userFunction( 'get_queried_object' )->andReturn(
			new \WP_Post(
				(object) array(
					'ID'        => 42,
					'post_type' => 'page',
				)
			)
		);
		WP_Mock::userFunction( 'pll_get_post' )->andReturn( 41 );
		WP_Mock::userFunction( 'get_option' )->andReturnUsing( static fn( string $name ): int => 'woocommerce_myaccount_page_id' === $name ? 41 : 1 );
		$this->assertNotContains( 'page', ( new AgentMarkdown() )->markdown_post_types( array( 'page', 'post' ) ) );
	}

	/** Discovery cards describe B2B engineering and retain distinct MCP resources and servers. */
	public function test_discovery_resources(): void {
		WP_Mock::userFunction( 'get_option' )->andReturn( 'https://linker.test' );
		WP_Mock::userFunction( 'trailingslashit' )->andReturnUsing( static fn( $url ) => rtrim( $url, '/' ) . '/' );
		WP_Mock::userFunction( 'rest_url' )->andReturn( 'https://linker.test/wp-json/linker/v1/engineering-feed' );
		$markdown = new AgentMarkdown();
		$card     = array(
			'name'        => 'Linker R&amp;D',
			'description' => 'Residential and C&amp;I energy storage systems',
		);
		$skills   = $markdown->clean_well_known_card( $card );
		$a2a      = $markdown->a2a_card( $card + array( 'skills' => array( array( 'examples' => array( '?s=hello' ) ) ) ) );
		$server   = array( 'url' => 'https://example.test/mcp' );
		$mcp      = $markdown->mcp_card(
			$card + array(
				'serverInfo' => array( 'name' => 'R&amp;D' ),
				'resources'  => array(),
				'servers'    => array( $server ),
			)
		);
		foreach ( array( $skills, $a2a, $mcp ) as $result ) {
			$this->assertSame( 'Linker R&D', $result['name'] );
			$this->assertSame( AgentMarkdown::B2B_DISCOVERY_DESCRIPTION, $result['description'] );
			$this->assertStringNotContainsString( 'Residential', $result['description'] );
			$this->assertStringNotContainsString( '?s=hello', (string) json_encode( $result ) );
		}
		$this->assertSame( array( 'search', 'fetch-markdown', 'engineering-feed' ), array_column( $a2a['skills'], 'id' ) );
		$this->assertSame( 'R&D', $mcp['serverInfo']['name'] );
		$this->assertSame( array( 'llms-full', 'engineering-feed' ), array_column( $mcp['resources'], 'name' ) );
		$this->assertSame( $server, $mcp['servers'][0] );
		$this->assertSame( AgentMarkdown::PUBLIC_MCP_ENDPOINT, $mcp['servers'][1]['url'] );
		$this->assertSame( 'streamable-http', $mcp['servers'][1]['transport'] );
		$this->assertSame( '1.1.0', $mcp['servers'][1]['version'] );
		$this->assertSame( AgentMarkdown::PUBLIC_MCP_ENDPOINT, $mcp['servers'][1]['endpoint'] );
		$this->assertSame( AgentMarkdown::PUBLIC_MCP_ENDPOINT, $mcp['endpoint'] );
		$this->assertSame( $mcp['endpoint'], $mcp['serverUrl'] );
		$this->assertSame( $mcp['endpoint'], $mcp['transport']['endpoint'] );
		$this->assertSame( $mcp['endpoint'], $mcp['remotes'][0]['url'] );
		$this->assertSame( array( 'listChanged' => false ), $mcp['capabilities']['tools'] );
		$this->assertSame( array( 'listChanged' => false ), $mcp['capabilities']['resources'] );
		$this->assertSame( $mcp, $markdown->mcp_card( $mcp ) );
		$legacy = $mcp;
		unset( $legacy['servers'][1]['version'], $legacy['servers'][1]['endpoint'] );
		$updated = $markdown->mcp_card( $legacy );
		$this->assertSame( $mcp['servers'][1]['version'], $updated['servers'][1]['version'] );
		$this->assertSame( $mcp['endpoint'], $updated['servers'][1]['endpoint'] );
		$this->assertCount( 2, $updated['servers'] );
		$api  = array(
			'name'     => 'api-catalog',
			'uri'      => 'https://linker.test/.well-known/api-catalog',
			'mimeType' => 'application/json',
		);
		$card = $markdown->mcp_card(
			array(
				'resources'    => array( $api ),
				'capabilities' => array( 'resources' => array( 'subscribe' => false ) ),
			)
		);
		$this->assertSame( array( 'api-catalog', 'llms-full', 'engineering-feed' ), array_column( $card['resources'], 'name' ) );
		$this->assertSame( 'application/linkset+json', $card['resources'][0]['mimeType'] );
		$this->assertSame( array( 'subscribe' => false ), $card['capabilities']['resources'] );
	}

	/** The public MCP card describes the live connection, its four tools and the site resources. */
	public function test_public_mcp_server_card(): void {
		$this->site_root();
		$root = 'https://linker.test/';
		WP_Mock::userFunction( 'rest_url' )->andReturnUsing( static fn( string $path = '' ): string => $root . 'wp-json/' . $path );
		$card = ( new AgentMarkdown() )->mcp_server_card_payload();
		$this->assertEqualsCanonicalizing(
			array( 'schemaVersion', 'protocolVersion', 'name', 'title', 'version', 'description', 'homepage', 'documentationUrl', 'endpoint', 'serverUrl', 'transport', 'remotes', 'authentication', 'serverInfo', 'capabilities', 'tools', 'resources', 'servers' ),
			array_keys( $card )
		);
		$this->assertSame( '2025-06-18', $card['schemaVersion'] );
		$this->assertSame( '2025-03-26', $card['protocolVersion'] );
		$this->assertSame( 'io.github.Linker-Technology-GmbH/eu-bess-grid-mcp', $card['name'] );
		$this->assertSame( 'EU C&I BESS Grid Compliance & Datasheet Reference', $card['title'] );
		$this->assertSame( '1.1.0', $card['version'] );
		$this->assertSame( AgentMarkdown::B2B_DISCOVERY_DESCRIPTION, $card['description'] );
		$this->assertSame( $root, $card['homepage'] );
		$this->assertSame( $root . 'llms.txt', $card['documentationUrl'] );
		$this->assertSame( AgentMarkdown::PUBLIC_MCP_ENDPOINT, $card['endpoint'] );
		$this->assertSame( $card['endpoint'], $card['serverUrl'] );
		$this->assertSame( 'streamable-http', $card['transport']['type'] );
		$this->assertSame( $card['endpoint'], $card['transport']['url'] );
		$this->assertSame( $card['endpoint'], $card['transport']['endpoint'] );
		$this->assertCount( 1, $card['remotes'] );
		$this->assertSame( 'streamable-http', $card['remotes'][0]['type'] );
		$this->assertSame( $card['endpoint'], $card['remotes'][0]['url'] );
		$this->assertFalse( $card['authentication']['required'] );
		$this->assertSame( 'none', $card['authentication']['type'] );
		foreach ( array( 'name', 'title', 'version' ) as $key ) {
			$this->assertSame( $card[ $key ], $card['serverInfo'][ $key ] );
			$this->assertSame( $card[ $key ], $card['servers'][0][ $key ] );
		}
		$this->assertSame( array( 'listChanged' => false ), $card['capabilities']['tools'] );
		$this->assertSame( array( 'listChanged' => false ), $card['capabilities']['resources'] );
		$this->assertSame(
			array( 'lookup_eu_bess_grid_standard', 'lookup_bess_customs_adr_classification', 'search_ci_bess_specs', 'check_inverter_battery_pairing' ),
			array_column( $card['tools'], 'name' )
		);
		foreach ( $card['tools'] as $tool ) {
			$this->assertNotSame( '', trim( $tool['description'] ) );
		}
		$this->assertSame(
			array(
				'sitemap'          => $root . 'sitemaps.xml',
				'llms'             => $root . 'llms.txt',
				'llms-full'        => $root . 'llms-full.txt',
				'api-catalog'      => $root . '.well-known/api-catalog',
				'agent-skills'     => $root . '.well-known/agent-skills/index.json',
				'rest-api'         => $root . 'wp-json/',
				'engineering-feed' => $root . 'wp-json/linker/v1/engineering-feed',
			),
			array_column( $card['resources'], 'uri', 'name' )
		);
		$this->assertSame( array( 'application/xml', 'text/plain', 'text/plain', 'application/linkset+json', 'application/json', 'application/json', 'application/json' ), array_column( $card['resources'], 'mimeType' ) );
	}

	/** Both planner URLs use the live guide, including its GFM sizing table. */
	public function test_planner_guide_replaces_stored_page_brief(): void {
		if ( ! class_exists( \Linker\Tools\Planner\Application::class ) ) {
			require_once dirname( __DIR__, 5 ) . '/linker-tools/includes/Planner/Application.php';
		}
		WP_Mock::userFunction( 'get_permalink' )->andReturnUsing( static fn( $post ) => 'https://linker.test/' . $post->post_name . '/' );
		WP_Mock::userFunction( 'esc_url_raw', array( 'return_arg' => 0 ) );
		WP_Mock::userFunction( 'get_the_title' )->andReturn( 'Systems &amp; storage' );
		WP_Mock::userFunction( 'get_post_modified_time' )->andReturn( '2026-11-27T00:00:00Z' );
		WP_Mock::userFunction( 'wp_strip_all_tags', array( 'return_arg' => 0 ) );
		WP_Mock::userFunction( 'esc_html__', array( 'return_arg' => 0 ) );
		WP_Mock::userFunction( 'get_page_by_path' )->andReturn( null );
		WP_Mock::userFunction( 'strip_shortcodes', array( 'return_arg' => 0 ) );
		foreach ( array( 'solution-configurator', 'loesungskonfigurator' ) as $slug ) {
			$post = new \WP_Post(
				(object) array(
					'post_type' => 'page',
					'post_name' => $slug,
				)
			);
			$text = ( new AgentMarkdown() )->markdown_body( 'superseded wrapper', $post );
			$this->assertStringStartsWith( "# Systems & storage\n\n> URL: https://linker.test/" . $slug . '/', $text );
			$this->assertStringContainsString( '| Project segment | Typical sizing range |', $text );
			$this->assertStringContainsString( '| Utility-scale storage |', $text );
			$this->assertStringNotContainsString( 'superseded wrapper', $text );
		}
	}

	/** Preserve engineering tables, links and definitions while omitting UI and shortcodes. */
	public function test_semantic_content(): void {
		WP_Mock::userFunction( 'strip_shortcodes', array( 'return_arg' => 0 ) );
		WP_Mock::userFunction( 'esc_url_raw', array( 'return_arg' => 0 ) );
		$html = '<h2>Geräte</h2><nav><a href="/a/">Alpha</a><a href="/b/">Beta</a></nav><table><tr><th>Model</th><th>Power</th></tr><tr><td><a href="/saj/">SAJ</a></td><td>10 kW</td></tr></table><dl><div><dt>Strom</dt><dd>10 A</dd></div></dl><dialog>PRIVATE</dialog><div hidden>HIDDEN</div>[linker_create_account][lc_if x="1"][/lc_if]';
		$text = ( new AgentMarkdown() )->html_to_markdown( null, $html );
		$this->assertStringContainsString( '## Geräte', $text );
		$this->assertStringContainsString( "| Model | Power |\n| --- | --- |\n| [SAJ](/saj/) | 10 kW |", $text );
		$this->assertStringContainsString( '- **Strom**: 10 A', $text );
		$this->assertStringContainsString( '[Alpha](/a/) [Beta](/b/)', $text );
		$this->assertDoesNotMatchRegularExpression( '/PRIVATE|HIDDEN|linker_create|lc_if/', $text );
	}

	/** Canonical site origin used by absolute links and machine-readable documents. */
	private function site_root(): void {
		WP_Mock::passthruFunction( 'wp_unslash' );
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( 'https://linker.test' );
		WP_Mock::userFunction( 'trailingslashit' )->andReturnUsing( static fn( string $url ): string => rtrim( $url, '/' ) . '/' );
	}

	/** Frozen destinations and their wrappers disappear from rendered HTML and native Markdown. */
	public function test_html_to_markdown_strips_frozen_en_and_de_links_without_empty_wrappers(): void {
		$this->site_root();
		WP_Mock::userFunction( 'strip_shortcodes', array( 'return_arg' => 0 ) );
		WP_Mock::userFunction( 'esc_url_raw', array( 'return_arg' => 0 ) );
		$markdown = new AgentMarkdown();
		$frozen   = array( '/solution-configurator/?compare=preliminary', '/de/loesungskonfigurator/', '/genie/', '/de/genie/', 'https://linker.test/my-account/register/', '//linker.test/genie/', 'https://linker.test/de/mein-konto/registrieren/', '/cart/', '/de/loesungsentwurf/' );
		$public   = array( '/contact/', 'https://wa.me/8613312892178', 'mailto:sales@de-linker.com', '/eu-grid-compliance/', 'https://other.test/my-account/', 'https://linker.test/contact/?topic=/genie/' );
		$html     = '';
		foreach ( $frozen as $url ) {
			$html .= '<h2><a href="' . $url . '">Frozen</a></h2><ul><li><strong><a href="' . $url . '">Frozen</a></strong></li></ul>';
		}
		foreach ( $public as $url ) {
			$html .= '<li><a href="' . $url . '">Public</a></li>';
		}
		$result = $markdown->html_to_markdown( null, $html );
		$this->assertDoesNotMatchRegularExpression( '/Frozen|^\s*#|^\s*-\s*$|\*{4}/m', $result );
		foreach ( $public as $url ) {
			$this->assertStringContainsString( '- [Public](' . $url . ')', $result );
		}

		WP_Mock::userFunction( 'pll_current_language' )->andReturn( 'en' );
		WP_Mock::userFunction( 'pll_home_url' )->andReturn( 'https://linker.test/' );
		$source = "> URL: https://linker.test/genie/\n\n- [Frozen](/genie/)\n- [Public](/contact/)";
		$this->assertSame( "> URL: https://linker.test/genie/\n\n- [Public](/contact/)\n", $markdown->home_markdown_body( $source ) );
	}

	/** The REST root retains native metadata and its response object. */
	public function test_rest_index_description_uses_pure_b2b_copy(): void {
		$native   = new \WP_REST_Response(
			array(
				'name'        => 'Linker',
				'description' => 'Residential and C&amp;I',
			)
		);
		$filtered = ( new AgentMarkdown() )->rest_index_description( $native );
		$this->assertSame( $native, $filtered );
		$this->assertSame(
			array(
				'name'        => 'Linker',
				'description' => AgentMarkdown::B2B_DISCOVERY_DESCRIPTION,
			),
			$native->get_data()
		);
	}

	/** TDMRep, ARD and RFC 9727 expose the B2B engineering resources in their native formats. */
	public function test_well_known_payloads_match_w3c_tdmrep_ard_and_rfc9727(): void {
		$this->site_root();
		WP_Mock::userFunction( 'rest_url' )->andReturnUsing( static fn( string $path = '' ): string => 'https://linker.test/wp-json/' . $path );
		$markdown = new AgentMarkdown();
		$this->assertSame(
			array(
				array(
					'location'        => '/',
					'tdm-reservation' => 0,
				),
			),
			$markdown->tdmrep_payload()
		);
		$ard = $markdown->ard_payload();
		$this->assertSame( '1.0', $ard['specVersion'] );
		$this->assertSame( 'Linker Technology GmbH', $ard['host']['displayName'] );
		$this->assertSame(
			array( AgentMarkdown::PUBLIC_MCP_ENDPOINT, 'https://linker.test/.well-known/mcp/server-card.json', 'https://linker.test/.well-known/agent-card.json', 'https://linker.test/.well-known/agent-skills/index.json', 'https://linker.test/wp-json/linker/v1/engineering-feed' ),
			array_column( $ard['entries'], 'url' )
		);
		foreach ( $ard['entries'] as $entry ) {
			$this->assertMatchesRegularExpression( '~^urn:air:de-linker\.com:[a-zA-Z0-9._:/-]+$~', $entry['identifier'] );
			$this->assertArrayNotHasKey( 'data', $entry );
			$this->assertGreaterThanOrEqual( 2, count( $entry['representativeQueries'] ) );
			$this->assertLessThanOrEqual( 5, count( $entry['representativeQueries'] ) );
		}
		$this->assertDoesNotMatchRegularExpression( '~configurator|genie|residential~i', (string) json_encode( $ard ) );
		$links = $markdown->api_catalog_payload()['linkset'];
		$this->assertSame( 'https://linker.test/wp-json/linker/v1/engineering-feed', $links[0]['anchor'] );
		$this->assertSame( 'https://linker.test/wp-json/', $links[1]['service-desc'][0]['href'] );
		$this->assertSame( 'https://linker.test/llms.txt', $links[0]['service-doc'][0]['href'] );
	}

	/**
	 * Discovery stays available on utility pages. Only public pages advertise a Markdown rendition.
	 *
	 * @dataProvider discovery_views
	 * @param string $view Current WordPress view.
	 */
	public function test_print_discovery_links_mirrors_describedby_ard_and_markdown_alternate( string $view ): void {
		$this->site_root();
		WP_Mock::userFunction( 'is_admin' )->andReturn( false );
		WP_Mock::userFunction( 'is_feed' )->andReturn( false );
		WP_Mock::userFunction( 'is_404' )->andReturn( '404' === $view );
		WP_Mock::userFunction( 'is_search' )->andReturn( 'search' === $view );
		WP_Mock::userFunction( 'is_tax' )->andReturn( false );
		WP_Mock::userFunction( 'is_post_type_archive' )->andReturn( false );
		WP_Mock::userFunction( 'is_category' )->andReturn( false );
		WP_Mock::userFunction( 'is_front_page' )->andReturn( 'home-de' === $view );
		WP_Mock::userFunction( 'is_home' )->andReturn( false );
		WP_Mock::userFunction( 'pll_current_language' )->andReturn( 'de' );
		WP_Mock::userFunction( 'pll_home_url' )->with( 'de' )->andReturn( 'https://linker.test/de/' );
		WP_Mock::userFunction( 'get_queried_object' )->andReturn(
			new \WP_Post(
				(object) array(
					'ID'        => 42,
					'post_type' => 'page',
				)
			)
		);
		WP_Mock::userFunction( 'pll_get_post' )->andReturn( 42 );
		WP_Mock::userFunction( 'get_option' )->with( 'woocommerce_cart_page_id' )->andReturn( 'excluded' === $view ? 42 : 50 );
		WP_Mock::userFunction( 'get_option' )->with( 'woocommerce_checkout_page_id' )->andReturn( 51 );
		WP_Mock::userFunction( 'get_option' )->with( 'woocommerce_myaccount_page_id' )->andReturn( 52 );
		WP_Mock::userFunction( 'is_singular' )->andReturnUsing( static fn( $types ): bool => in_array( 'page', (array) $types, true ) );
		WP_Mock::userFunction( 'get_queried_object_id' )->andReturn( 42 );
		WP_Mock::userFunction( 'get_permalink' )->with( 42 )->andReturn( 'https://linker.test/eu-grid-compliance/' );
		WP_Mock::userFunction( 'add_query_arg' )->andReturnUsing( static fn( $key, $value, $url ) => $url . '?' . $key . '=' . $value );
		WP_Mock::userFunction( 'esc_url', array( 'return_arg' => 0 ) );
		WP_Mock::userFunction( 'esc_url_raw', array( 'return_arg' => 0 ) );
		$markdown = new AgentMarkdown();
		ob_start();
		$markdown->print_discovery_links();
		$head = (string) ob_get_clean();
		$this->assertStringContainsString( '<link rel="describedby" type="text/plain" href="https://linker.test/llms.txt"', $head );
		$this->assertStringContainsString( '<link rel="ard" type="application/json" href="https://linker.test/.well-known/ard.json"', $head );
		$path      = 'home-de' === $view ? 'de/' : 'eu-grid-compliance/';
		$alternate = 'https://linker.test/' . $path . '?format=md';
		$native    = '<' . $alternate . '>; rel="alternate"; type="text/markdown"';
		$ard       = '<https://linker.test/.well-known/ard.json>; rel="ard"';
		$links     = $markdown->archive_links( array( $native ) );
		if ( 'guide' === $view || 'home-de' === $view ) {
			$this->assertStringContainsString( '<link rel="alternate" type="text/markdown" href="' . $alternate . '"', $head );
			$this->assertSame( array( $native, $ard ), $links );
		} else {
			$this->assertStringNotContainsString( 'rel="alternate"', $head );
			$this->assertSame( array( $ard ), $links );
		}
		$this->assertSame( $links, $markdown->archive_links( $links ) );
	}

	/**
	 * Public and excluded WordPress views.
	 *
	 * @return array<string,array{string}>
	 */
	public static function discovery_views(): array {
		return array(
			'compliance guide' => array( 'guide' ),
			'German home'      => array( 'home-de' ),
			'not found'        => array( '404' ),
			'search results'   => array( 'search' ),
			'transaction page' => array( 'excluded' ),
		);
	}
}

<?php
/**
 * Genie gets the ordered public products on the comparison page in either language.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Tests\Integration;

/**
 * Match localized WooCommerce comparisons before issuing a private chat ticket.
 *
 * @coversNothing
 */
final class GenieComparisonPageTest extends SiteTestCase {
	/** Only native comparison URLs describe a selection. Raw browser fields have no authority. */
	public function test_comparison_ids_follow_the_localized_page_without_forwarding_its_query(): void {
		$script = <<<'PHP'
		wp_set_current_user( 0 );
		$pages = new \Linker\Tools\Genie\PageContext();
		$base = untrailingslashit( get_option( 'home' ) );
		$result = array();
		foreach ( array(
			array( 'en', '/compare-products/?ids=4108,4107' ),
			array( 'de', '/de/produkte-vergleichen/?ids=6628,4108,4107&utm_source=example' ),
			array( 'en', '/compare-products/?ids=4108,4108' ),
			array( 'de', '/de/produkte-vergleichen/?ids[]=4107&ids[]=4108' ),
			array( 'en', '/products/?ids=4108,4107' ),
			array( 'de', '/compare-products/?ids=4108,4107' ),
			array( 'en', 'https://example.test/compare-products/?ids=4108,4107' ),
			array( 'en', '/compare-products/' ),
		) as list( $language, $path ) ) {
			$url = str_starts_with( $path, '/' ) ? $base . $path : $path;
			$page = $pages->sanitize( array( 'type' => 'other', 'url' => $url, 'comparison_ids' => array( 2, 3 ) ) );
			$result[] = $pages->comparison_ids( $page, $language );
		}
		echo wp_json_encode( $result );
		PHP;
		$rows   = json_decode( self::wp( array( 'eval', $script ) ), true );
		$this->assertSame( array( array( 4108, 4107 ), array( 4107, 4108 ), array(), array(), null, null, null, array() ), $rows );
	}

	/** Read the same private callback as the service. Keep the public ticket and the draft separate. */
	public function test_chat_keeps_the_displayed_columns_without_copying_query_data_or_claiming_a_draft(): void {
		$script = <<<'PHP'
		use Linker\Tools\Genie\{PageContext,ChatCapability,ChatRoutes,Conversations,Thread,UserContext,ServiceEndpoint,ChatContext};
		wp_set_current_user( 0 );
		$signer = new ChatCapability( wp_generate_password( 50, false ) );
		$secret = wp_generate_password( 40, false );
		$posts  = new Conversations();
		$routes = new ChatRoutes( $posts, new Thread(), new PageContext(), new UserContext(), $secret, $signer );
		$base   = untrailingslashit( get_option( 'home' ) );
		$entry  = new WP_REST_Request( 'POST' );
		$entry->set_body( '{}' );
		$before = ( new PageContext() )->draft_lines();
		$entry->set_header( 'origin', $base );
		$entry->set_param( 'locale', 'de' );
		$entry->set_param( 'page', array(
			'type'           => 'other',
			'url'            => $base . '/de/produkte-vergleichen/?ids=6627,6628&example=omit',
			'comparison_ids' => array( 2, 3 ),
		) );
		$session = $routes->session( $entry )->get_data();
		$read    = new WP_REST_Request( 'POST' );
		$read->set_header( ChatCapability::HEADER, $session['cap'] );
		$read->set_header( ServiceEndpoint::TOKEN_HEADER, $secret );
		try {
			$context = $routes->context( $read )->get_data();
			echo wp_json_encode( array(
				isset( $session['comparison_ids'] ),
				$context['page_context']['url'] === $base . '/de/produkte-vergleichen/',
				$context['comparison_ids'],
				$before === $context['draft'],
			) );
		} finally {
			ChatContext::revoke( $signer->verify( $session['cap'], time() ) );
			$posts->discard_unanswered_guest();
		}
		PHP;
		$read   = json_decode( self::wp( array( 'eval', $script ) ), true );
		$this->assertSame( array( false, true, array( 4108, 4107 ), true ), $read );
	}
}

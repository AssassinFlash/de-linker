<?php
/**
 * Origin-cache eligibility for the public family member rows.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Presentation;

use Linker\Commerce\Presentation\FamilyCardsEndpoint;
use Linker\Commerce\Products\EngineeringReference;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;

/**
 * Public cache permission and WordPress credentials.
 *
 * @covers \Linker\Commerce\Presentation\FamilyCardsEndpoint
 */
final class FamilyCardsEndpointTest extends TestCase {
	/**
	 * Requests accepted by the REST server do not all select a public cache entry.
	 *
	 * @return array<string,array{string,int,list<int>,string,bool,string,bool}>
	 */
	public static function requests(): array {
		return array(
			'english'              => array( '/wp-json/linker/v1/family-cards?family=6529&lang=en', 6529, array( 6529, 6530 ), 'en', false, '', true ),
			'german'               => array( '/wp-json/linker/v1/family-cards?family=6529&lang=de', 6529, array( 6529, 6530 ), 'de', false, '', true ),
			'zero family'          => array( '/wp-json/linker/v1/family-cards?family=0&lang=en', 0, array( 6529, 6530 ), 'en', false, '', false ),
			'empty ids'            => array( '/wp-json/linker/v1/family-cards?family=6529&lang=en', 6529, array(), 'en', false, '', false ),
			'single id'            => array( '/wp-json/linker/v1/family-cards?family=6529&lang=en', 6529, array( 6529 ), 'en', false, '', false ),
			'other parameter'      => array( '/wp-json/linker/v1/family-cards?family=6529&lang=en&_fields=id', 6529, array( 6529, 6530 ), 'en', false, '', false ),
			'other route'          => array( '/wp-json/other/v1/page?family=6529&lang=en', 6529, array( 6529, 6530 ), 'en', false, '', false ),
			'logged in'            => array( '/wp-json/linker/v1/family-cards?family=6529&lang=en', 6529, array( 6529, 6530 ), 'en', true, '', false ),
			'credential'           => array( '/wp-json/linker/v1/family-cards?family=6529&lang=en', 6529, array( 6529, 6530 ), 'en', false, 'authorization', false ),
			'language and consent' => array( '/wp-json/linker/v1/family-cards?family=6529&lang=en', 6529, array( 6529, 6530 ), 'en', false, 'pll_language=en; cookieyes-consent=consent', true ),
			'login cookie'         => array( '/wp-json/linker/v1/family-cards?family=6529&lang=en', 6529, array( 6529, 6530 ), 'en', false, 'pll_language=en; wordpress_logged_in_fixture=present', false ),
			'Woo session'          => array( '/wp-json/linker/v1/family-cards?family=6529&lang=en', 6529, array( 6529, 6530 ), 'en', false, 'wp_woocommerce_session_fixture=present', false ),
			'nonce'                => array( '/wp-json/linker/v1/family-cards?family=6529&lang=en', 6529, array( 6529, 6530 ), 'en', false, 'x-wp-nonce', false ),
		);
	}

	/**
	 * Request families without a canonical lead or two published non-reference members.
	 *
	 * @return array<string,array{int}>
	 */
	public static function rejected_families(): array {
		return array(
			'unknown product' => array( 999 ),
			'one sale member' => array( 6529 ),
		);
	}

	/**
	 * Only the two uncredentialed browser GET URLs opt into LiteSpeed's public tag and TTL.
	 *
	 * @dataProvider requests
	 * @param string $uri       Exact URI.
	 * @param int    $family_id Requested family lead id.
	 * @param int[]  $ids       Validated family member ids.
	 * @param string $lang      Validated language.
	 * @param bool   $logged_in Active WordPress user.
	 * @param string $header    Credential header.
	 * @param bool   $cacheable Whether the shared cache may store this response.
	 */
	public function test_family_cards_cache( string $uri, int $family_id, array $ids, string $lang, bool $logged_in, string $header, bool $cacheable ): void {
		$server                    = $_SERVER;
		$_SERVER['REQUEST_URI']    = $uri;
		$_SERVER['REQUEST_METHOD'] = 'GET';
		WP_Mock::passthruFunction( 'wp_unslash' );
		WP_Mock::userFunction( 'rest_url' )->andReturn( 'https://linker.test/wp-json/linker/v1/family-cards' );
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing( 'parse_url' );
		WP_Mock::userFunction( 'is_user_logged_in' )->andReturn( $logged_in );
		if ( $cacheable ) {
			WP_Mock::expectAction( 'litespeed_tag_add', 'PT.product' );
			WP_Mock::expectAction( 'litespeed_control_force_public', 'Public family cards index' );
			WP_Mock::expectAction( 'litespeed_control_set_ttl', HOUR_IN_SECONDS );
		}
		$request  = new \WP_REST_Request( 'GET', '/linker/v1/family-cards' );
		$response = new \WP_REST_Response( array() );
		if ( str_contains( $header, '=' ) ) {
			$request->set_header( 'cookie', $header );
		} elseif ( '' !== $header ) {
			$request->set_header( $header, 'present' );
		}
		try {
			( new \ReflectionMethod( FamilyCardsEndpoint::class, 'cache_policy' ) )->invoke( null, $request, $response, $family_id, $ids, $lang );
			$headers = $response->get_headers();
			$this->assertSame( $cacheable ? 'public, max-age=3600' : 'no-cache', $headers['X-LiteSpeed-Cache-Control'] );
			$this->assertSame( $cacheable ? 'public, max-age=3600, stale-while-revalidate=600' : 'private, no-store, max-age=0', $headers['Cache-Control'] );
			$this->assertConditionsMet();
		} finally {
			$_SERVER = $server;
		}
	}

	/**
	 * The endpoint returns no rows and private headers for a non-canonical or incomplete family.
	 *
	 * @dataProvider rejected_families
	 * @param int $family Requested family lead id.
	 */
	public function test_response_rejects_non_canonical_family( int $family ): void {
		$server                    = $_SERVER;
		$_SERVER['REQUEST_URI']    = '/wp-json/linker/v1/family-cards?family=' . $family . '&lang=en';
		$_SERVER['REQUEST_METHOD'] = 'GET';
		WP_Mock::passthruFunction( 'wp_unslash' );
		WP_Mock::userFunction( 'rest_url' )->andReturn( 'https://linker.test/wp-json/linker/v1/family-cards' );
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing( 'parse_url' );
		WP_Mock::userFunction( 'pll_get_post_language' )->andReturn( 'en' );
		WP_Mock::userFunction( 'get_posts' )->andReturn( array( 6529, 6530 ) );
		WP_Mock::userFunction( 'get_post_type' )->andReturn( 'product' );
		WP_Mock::userFunction( 'get_post_status' )->andReturn( 'publish' );
		WP_Mock::userFunction( 'get_post_meta' )->andReturnUsing(
			static function ( int $id, string $key ): string {
				return match ( true ) {
					'_sku' === $key && 6529 === $id => 'DLK-GOODWE-GW100KETG10',
					'_sku' === $key && 6530 === $id => 'DLK-GOODWE-GW75KETG10',
					EngineeringReference::ROLE_META_KEY === $key && 6530 === $id => EngineeringReference::CABLE,
					default => '',
				};
			}
		);
		$request = new \WP_REST_Request( 'GET', '/linker/v1/family-cards' );
		$request->set_param( 'family', $family );
		$request->set_param( 'lang', 'en' );
		try {
			$response = FamilyCardsEndpoint::response( $request );
			$headers  = $response->get_headers();
			$this->assertSame( array(), $response->get_data() );
			$this->assertSame( 'noindex, nofollow', $headers['X-Robots-Tag'] );
			$this->assertSame( 'private, no-store, max-age=0', $headers['Cache-Control'] );
			$this->assertSame( 'no-cache', $headers['X-LiteSpeed-Cache-Control'] );
			$this->assertConditionsMet();
		} finally {
			$_SERVER = $server;
		}
	}
}

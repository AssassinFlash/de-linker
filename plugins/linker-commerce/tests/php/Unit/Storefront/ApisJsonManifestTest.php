<?php
/**
 * Public APIs.json discovery manifest.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Storefront;

use Linker\Commerce\Storefront\AgentMarkdown;
use Linker\Commerce\Storefront\ApisJsonManifest;
use WP_Mock;
use WP_Mock\Tools\TestCase;

/**
 * Verify the public APIs.json manifest.
 *
 * @covers \Linker\Commerce\Storefront\ApisJsonManifest
 */
final class ApisJsonManifestTest extends TestCase {

	/**
	 * The manifest advertises the public interfaces with APIs.json 0.20 fields.
	 */
	public function test_spec_and_payload(): void {
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( 'https://linker.test' );
		WP_Mock::userFunction( 'trailingslashit' )->andReturnUsing( static fn( string $url ): string => rtrim( $url, '/' ) . '/' );
		WP_Mock::userFunction( 'rest_url' )->andReturnUsing( static fn( string $path = '' ): string => 'https://linker.test/wp-json/' . $path );

		$spec    = ApisJsonManifest::spec( AgentMarkdown::B2B_DISCOVERY_DESCRIPTION, AgentMarkdown::PUBLIC_MCP_ENDPOINT );
		$payload = ApisJsonManifest::payload( AgentMarkdown::B2B_DISCOVERY_DESCRIPTION, AgentMarkdown::PUBLIC_MCP_ENDPOINT );

		self::assertSame( 'application/json; charset=utf-8', $spec['content_type'] );
		self::assertSame( $payload, $spec['payload'] );
		self::assertSame( '0.20', $payload['specificationVersion'] );
		self::assertSame( 'de-linker-com', $payload['aid'] );
		self::assertSame( 'https://linker.test/apis.json', $payload['url'] );
		self::assertCount( 14, $payload['common'] );
		self::assertSame(
			array(
				'type' => 'Website',
				'url'  => 'https://linker.test/',
			),
			$payload['common'][0]
		);
		self::assertCount( 5, $payload['apis'] );
		$apis = array_column( $payload['apis'], null, 'aid' );
		self::assertArrayHasKey( 'de-linker-com:commercial-equipment-api', $apis );
		self::assertSame( 'EU C&I BESS Equipment Specifications API', $apis['de-linker-com:commercial-equipment-api']['name'] );
		self::assertSame( 'https://linker.test/products/', $apis['de-linker-com:commercial-equipment-api']['humanURL'] );
		self::assertSame( 'https://linker.test/inverter-battery-compatibility/', $apis['de-linker-com:compatibility-api']['humanURL'] );
		self::assertSame( 'https://linker.test/eu-grid-compliance/', $apis['de-linker-com:customs-adr-api']['humanURL'] );

		$base  = dirname( AgentMarkdown::PUBLIC_MCP_ENDPOINT );
		$links = array(
			array(
				'type' => 'OpenAPI',
				'url'  => $base . '/openapi.json',
			),
			array(
				'type' => 'Documentation',
				'url'  => $base . '/docs',
			),
			array(
				'type' => 'MCP',
				'url'  => AgentMarkdown::PUBLIC_MCP_ENDPOINT,
			),
		);
		foreach ( array( 'de-linker-com:grid-compliance-api', 'de-linker-com:commercial-equipment-api', 'de-linker-com:compatibility-api', 'de-linker-com:customs-adr-api' ) as $aid ) {
			self::assertSame( $links, $apis[ $aid ]['properties'] );
		}

		self::assertDoesNotMatchRegularExpression( '~catalog|article|SignUp|my-account|configurator|genie|residential|wholesale|distributor|reseller~i', (string) json_encode( $payload ) );
	}

	/**
	 * The manifest matches only the root and well-known APIs.json paths.
	 */
	public function test_matches(): void {
		self::assertTrue( ApisJsonManifest::matches( 'apis.json' ) );
		self::assertTrue( ApisJsonManifest::matches( '.well-known/apis.json' ) );
		self::assertFalse( ApisJsonManifest::matches( 'foo/apis.json' ) );
	}
}

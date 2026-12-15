<?php
/**
 * APIs.json discovery manifest for the public machine-readable interfaces.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Storefront;

use Linker\Commerce\Presentation\PageUrls;

/**
 * Publish the APIs.json 0.20 manifest for the site's public interfaces.
 */
final class ApisJsonManifest {

	/**
	 * Whether a request path relative to the site root resolves to this manifest.
	 *
	 * @param string $rel Normalized path relative to the site root.
	 * @return bool
	 */
	public static function matches( string $rel ): bool {
		return in_array( $rel, array( 'apis.json', '.well-known/apis.json' ), true );
	}

	/**
	 * Response descriptor for the public manifest endpoint.
	 *
	 * @param string $description Public site description.
	 * @param string $mcp_endpoint Public MCP endpoint.
	 * @return array{content_type:string,payload:array<string,mixed>}
	 */
	public static function spec( string $description, string $mcp_endpoint ): array {
		return array(
			'content_type' => 'application/json; charset=utf-8',
			'payload'      => self::payload( $description, $mcp_endpoint ),
		);
	}

	/**
	 * APIs.json 0.20 manifest for the public engineering resources.
	 *
	 * @param string $description Public site description.
	 * @param string $mcp_endpoint Public MCP endpoint.
	 * @return array<string,mixed>
	 */
	public static function payload( string $description, string $mcp_endpoint ): array {
		$root = PageUrls::root();
		$feed = rest_url( 'linker/v1/engineering-feed' );
		$base = dirname( $mcp_endpoint );
		return array(
			'aid'                  => 'de-linker-com',
			'name'                 => 'Linker Technology GmbH',
			'description'          => $description,
			'url'                  => $root . 'apis.json',
			'specificationVersion' => '0.20',
			'created'              => '2026-11-30',
			'modified'             => '2026-12-15',
			'tags'                 => array( 'Energy', 'Solar', 'Battery Energy Storage', 'Inverters', 'Grid Compliance', 'MCP' ),
			'maintainers'          => array(
				array(
					'FN'    => 'Linker Technology GmbH',
					'email' => 'sales@de-linker.com',
					'url'   => $root . 'contact/',
				),
			),
			'common'               => array(
				array(
					'type' => 'Website',
					'url'  => $root,
				),
				array(
					'type' => 'Contact',
					'url'  => $root . 'contact/',
				),
				array(
					'type' => 'Support',
					'url'  => $root . 'services-support/',
				),
				array(
					'type' => 'GettingStarted',
					'url'  => $root . 'eu-grid-compliance/',
				),
				array(
					'type' => 'Documentation',
					'url'  => $root . 'llms.txt',
				),
				array(
					'type' => 'LLMsTxt',
					'url'  => $root . 'llms.txt',
				),
				array(
					'type' => 'APIReference',
					'url'  => $feed,
				),
				array(
					'type' => 'AgentCard',
					'url'  => $root . '.well-known/agent-card.json',
				),
				array(
					'type' => 'AgentSkills',
					'url'  => $root . '.well-known/agent-skills/index.json',
				),
				array(
					'type' => 'MCPServer',
					'url'  => $root . '.well-known/mcp/server-card.json',
				),
				array(
					'type' => 'MCPRegistry',
					'url'  => 'https://registry.modelcontextprotocol.io/v0/servers?search=eu-bess-grid-mcp',
				),
				array(
					'type' => 'Blog',
					'url'  => $root . 'blog/',
				),
				array(
					'type' => 'TermsOfService',
					'url'  => $root . 'terms-of-sale/',
				),
				array(
					'type' => 'PrivacyPolicy',
					'url'  => $root . 'privacy-policy/',
				),
			),
			'apis'                 => array(
				array(
					'aid'         => 'de-linker-com:engineering-feed',
					'name'        => 'EU BESS Engineering Feed API',
					'description' => 'Public read-only JSON feed of published hybrid inverters, commercial LFP battery cabinets, cited datasheet figures, and manufacturer-released pairing verdicts.',
					'humanURL'    => $root . 'llms.txt',
					'baseURL'     => $feed,
					'tags'        => array( 'Energy', 'Solar', 'Battery Energy Storage', 'Inverters', 'JSON' ),
					'properties'  => array(
						array(
							'type' => 'JSON',
							'url'  => $feed,
						),
						array(
							'type' => 'Documentation',
							'url'  => $root . 'llms.txt',
						),
					),
				),
				array(
					'aid'         => 'de-linker-com:grid-compliance-api',
					'name'        => 'EU Grid Compliance API',
					'description' => 'Grid connection thresholds and standards for commercial battery storage projects in Germany, Austria, Switzerland and Denmark.',
					'humanURL'    => $root . 'eu-grid-compliance/',
					'baseURL'     => $base,
					'tags'        => array( 'Energy', 'Solar', 'Battery Energy Storage', 'Grid Compliance', 'MCP' ),
					'properties'  => self::mcp_properties( $base, $mcp_endpoint ),
				),
				array(
					'aid'         => 'de-linker-com:commercial-equipment-api',
					'name'        => 'EU C&I BESS Equipment Specifications API',
					'description' => 'Published commercial inverter and battery specifications with manufacturer datasheet links and page references.',
					'humanURL'    => $root . 'products/',
					'baseURL'     => $base,
					'tags'        => array( 'Energy', 'Solar', 'Battery Energy Storage', 'Inverters', 'MCP' ),
					'properties'  => self::mcp_properties( $base, $mcp_endpoint ),
				),
				array(
					'aid'         => 'de-linker-com:compatibility-api',
					'name'        => 'Inverter-Battery Compatibility API',
					'description' => 'Commercial inverter and battery pairing checks against manufacturer compatibility documents.',
					'humanURL'    => $root . 'inverter-battery-compatibility/',
					'baseURL'     => $base,
					'tags'        => array( 'Energy', 'Solar', 'Battery Energy Storage', 'Inverters', 'MCP' ),
					'properties'  => self::mcp_properties( $base, $mcp_endpoint ),
				),
				array(
					'aid'         => 'de-linker-com:customs-adr-api',
					'name'        => 'EU Customs & ADR Classification API',
					'description' => 'EU CN 2026 customs codes and ADR dangerous goods classifications for battery storage equipment.',
					'humanURL'    => $root . 'eu-grid-compliance/',
					'baseURL'     => $base,
					'tags'        => array( 'Energy', 'Solar', 'Battery Energy Storage', 'Grid Compliance', 'MCP' ),
					'properties'  => self::mcp_properties( $base, $mcp_endpoint ),
				),
			),
		);
	}

	/**
	 * Shared OpenAPI, documentation and MCP links for the remote engineering server.
	 *
	 * @param string $base Remote server origin.
	 * @param string $mcp_endpoint Public MCP endpoint.
	 * @return list<array{type:string,url:string}>
	 */
	private static function mcp_properties( string $base, string $mcp_endpoint ): array {
		return array(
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
				'url'  => $mcp_endpoint,
			),
		);
	}
}

<?php
/**
 * Bilingual directory of Linker's public solutions, tools and product families.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools;

use Linker\Commerce\Presentation\ContactChannels;
use Linker\Commerce\Presentation\PageUrls;
use Linker\Commerce\Products\Materials;
use Linker\Commerce\Products\Publication;
use Linker\Commerce\Products\SelectionFacts;
use Linker\Commerce\Settings\Options;
use Linker\Commerce\Products\CompatibilityIndex;
use Linker\Commerce\Products\SelectionFactSet;
use Linker\Commerce\Storefront\AgentMarkdown;
use Linker\Commerce\Storefront\CanonicalProductFamilies;
use Linker\Commerce\Storefront\ComplianceHubs;
use Linker\Commerce\Storefront\SitemapSync;

/** Serve the site-root text document before SEOPress's generic recent-posts index. */
final class LlmsTxt {
	public const HEADERS = array(
		'Content-Type'  => 'text/plain; charset=utf-8',
		'X-Robots-Tag'  => 'noindex, follow',
		'Cache-Control' => 'public, max-age=0, must-revalidate',
	);

	/**
	 * Handle the resource at its public path; other requests follow WordPress routing.
	 *
	 * @param bool $parse Current request parsing decision.
	 */
	public static function serve( bool $parse ): bool {
		$home = untrailingslashit( (string) get_option( 'home' ) );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only the parsed path is compared to a site-owned path.
		$path = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH );
		$full = wp_parse_url( $home . '/llms-full.txt', PHP_URL_PATH ) === $path;
		if ( ! $full && wp_parse_url( $home . '/llms.txt', PHP_URL_PATH ) !== $path ) {
			return $parse;
		}
		foreach ( array( 'PT.product', 'PT.post', 'PT.page' ) as $tag ) {
			do_action( 'litespeed_tag_add', $tag ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- Native LiteSpeed archive invalidation.
		}
		do_action( 'litespeed_control_force_public', 'Public bilingual resource directory' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- LiteSpeed Cache public API.
		do_action( 'litespeed_control_set_ttl', HOUR_IN_SECONDS ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- LiteSpeed Cache public API.
		foreach ( self::HEADERS as $key => $value ) {
			header( $key . ': ' . $value );
		}
		if ( 'HEAD' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the response is Markdown served as text/plain.
			echo $full ? self::full_document( $home ) : self::document( $home );
		}
		exit;
	}

	/**
	 * Build the public resource directory from both languages of the active site.
	 *
	 * @param string                   $home Site root without a trailing slash.
	 * @param array<string,mixed>|null $manifest Current publication read.
	 */
	public static function document( string $home, ?array $manifest = null ): string {
		$manifest ??= Publication::manifest();
		$products   = array_filter( $manifest['products'], static fn( array $product ): bool => empty( $product['engineering_role'] ) );
		$brands     = self::brands( array_column( $products, 'brand' ) );
		$sections   = array(
			'Solutions'                         => self::pages( array( 'solution', 'solution/residential-storage', 'solution/commercial-storage', 'solution/utility-storage' ) ),
			'Machine-Readable Engineering Data' => self::endpoints( $home ),
			'Manufacturers'                     => $brands['links'],
			'Technical journal'                 => self::journal( $brands['inactive'] ),
			'Planning tools and documents'      => self::pages( array( 'inverter-battery-compatibility', 'inverter-battery-compatibility/goodwe', 'inverter-battery-compatibility/saj', 'inverter-battery-compatibility/pylontech', 'compare-products', 'faq-download', 'services-support', 'for-installer', 'for-epc', 'about', 'contact' ) ),
			'EU grid compliance'                => self::pages( ComplianceHubs::paths() ),
			'Product categories'                => self::categories(),
			'Product families'                  => self::product_families( $products, $manifest ),
		);
		$latest     = max( (string) get_lastpostmodified( 'gmt', 'product' ), (string) get_lastpostmodified( 'gmt', 'post' ), (string) get_lastpostmodified( 'gmt', 'page' ) );
		return self::markdown( $sections, substr( $latest, 0, 10 ), $home . '/sitemaps.xml' );
	}

	/**
	 * The company and resource sections use one stable, readable Markdown format.
	 *
	 * @param array<string,list<string>> $sections Directory headings and their bilingual links.
	 * @param string                     $updated Most recent public content date.
	 * @param string                     $sitemap Site's sitemap index.
	 */
	public static function markdown( array $sections, string $updated, string $sitemap ): string {
		$lines    = array(
			'# Linker Technology GmbH',
			'',
			'> Linker supplies commercial, industrial and utility-scale (30 kW – 5 MWh) battery energy storage systems, hybrid inverters and energy management accessories to solar installers and EPC contractors in Germany and across Europe.',
			'',
			'Steinfeldstraße 3, 39179 Barleben, Germany · Amtsgericht Stendal HRB 33824 · VAT ID DE367367711',
			'',
			'Sales: ' . ( new Options() )->team_mailbox() . ' · ' . ContactChannels::GERMANY_PHONE,
			'',
			'Direct: ' . ContactChannels::DIRECT_EMAIL . ' · ' . ContactChannels::DIRECT_PHONE . ' · [WhatsApp](' . ContactChannels::WHATSAPP_BASE . ')',
			'',
		);
		$profiles = ContactChannels::company_same_as();
		foreach ( $profiles as $url ) {
			$label = match ( $url ) {
				ContactChannels::OFFICIAL_YOUTUBE => 'Official YouTube',
				ContactChannels::OFFICIAL_FACEBOOK => 'Official Facebook',
				default => (string) wp_parse_url( $url, PHP_URL_HOST ),
			};
			$lines[] = '- ' . $label . ': ' . $url;
		}
		foreach ( $sections as $heading => $rows ) {
			$lines[] = '';
			$lines[] = '## ' . $heading;
			$lines[] = '';
			foreach ( $rows as $row ) {
				$lines[] = '- ' . $row;
			}
		}
		$lines[] = '';
		$lines[] = '## Sitemaps';
		$lines[] = '';
		$lines[] = '- [Sitemap index](' . $sitemap . ')';
		$lines[] = '';
		$lines[] = 'Last updated: ' . $updated;
		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Resolve both published pages from their English page path.
	 *
	 * @param string[] $paths English hierarchical page paths.
	 * @return list<string>
	 */
	private static function pages( array $paths ): array {
		$rows = array();
		foreach ( $paths as $path ) {
			$page = get_page_by_path( $path );
			if ( $page instanceof \WP_Post && 'publish' === $page->post_status ) {
				$de = PageUrls::twin( $page->ID, 'de' );
				if ( $de > 0 && 'publish' === get_post_status( $de ) ) {
					$rows[] = self::post_pair( $page->ID, $de );
				}
			}
		}
		return $rows;
	}

	/**
	 * Link each nonempty category to its translated archive.
	 *
	 * @return list<string>
	 */
	private static function categories(): array {
		if ( ! function_exists( 'pll_get_term' ) ) {
			return array();
		}
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => true,
				'lang'       => '',
			)
		);
		$rows  = array();
		if ( is_wp_error( $terms ) ) {
			return $rows;
		}
		$by_id = array_column( $terms, null, 'term_id' );
		foreach ( $terms as $term ) {
			if ( (int) pll_get_term( $term->term_id, 'en' ) !== $term->term_id ) {
				continue;
			}
			$twin = $by_id[ (int) pll_get_term( $term->term_id, 'de' ) ] ?? null;
			if ( $twin ) {
				$en_url = get_term_link( $term );
				$de_url = get_term_link( $twin );
				if ( is_string( $en_url ) && is_string( $de_url ) ) {
					$rows[] = self::link( $term->name, $en_url ) . ' · ' . self::link( $twin->name, $de_url );
				}
			}
		}
		return $rows;
	}

	/**
	 * Group every published model under its manufacturer and series.
	 *
	 * @param array<int,array<string,mixed>> $products Published sales equipment.
	 * @param array<string,mixed>            $manifest Publication read shared by the directory.
	 * @return list<string>
	 */
	private static function product_families( array $products, array $manifest ): array {
		$rows = array();
		foreach ( $products as $product ) {
			$id     = $product['product_id'];
			$family = CanonicalProductFamilies::for_product( $id );
			if ( null !== $family && $id !== $family['lead'] ) {
				continue;
			}
			if ( null !== $family ) {
				$label = $family['name'];
			} else {
				$series = Materials::english_acf( $id )['product_series'] ?? '';
				$label  = implode( ' · ', array_unique( array_filter( array( $product['brand'], is_string( $series ) ? trim( $series ) : '' ) ) ) );
			}
			$locales = $family['leads'] ?? $product['locale_product_ids'];
			$de      = $locales['de'] ?? 0;
			$rating  = self::product_rating( $id, $manifest );
			$row     = self::link( get_the_title( $id ), (string) get_permalink( $id ) ) . $rating;
			if ( $de ) {
				if ( ( $product['locale_product_ids']['de'] ?? 0 ) !== $de ) {
					$rating = self::product_rating( Publication::canonical_id( $de ), $manifest );
				}
				$row .= ' · ' . self::link( get_the_title( $de ), (string) get_permalink( $de ) ) . str_replace( '.', ',', $rating );
			}
			$rows[ $label ][] = $row;
		}
		ksort( $rows, SORT_NATURAL | SORT_FLAG_CASE );
		$lines = array();
		foreach ( $rows as $label => $models ) {
			$lines[] = ( '' === $label ? '' : $label . ': ' ) . implode( ' / ', $models );
		}
		return $lines;
	}

	/**
	 * Ratings of the model named in a directory link.
	 *
	 * @param int                 $id English source model.
	 * @param array<string,mixed> $manifest Published product data.
	 */
	private static function product_rating( int $id, array $manifest ): string {
		$figures = Publication::figures_in_manifest( $id, $manifest );
		$facts   = SelectionFacts::from_figures( $id, $figures );
		$ratings = array_filter( array( self::power( $facts, $figures ), self::energy( $facts ) ) );
		return $ratings ? ' · ' . implode( ' · ', $ratings ) : '';
	}

	/**
	 * Authoritative public engineering endpoints.
	 *
	 * @param string $home Site root.
	 * @return list<string>
	 */
	private static function endpoints( string $home ): array {
		return array_merge(
			array(
				self::link( 'Full equipment & compatibility reference', $home . '/llms-full.txt' ),
				self::link( 'Live engineering feed JSON', $home . '/wp-json/linker/v1/engineering-feed' ),
				self::link( 'MCP Server Card (SEP-1649)', $home . '/.well-known/mcp/server-card.json' ),
				self::link( 'Public EU BESS Grid MCP Endpoint (Streamable HTTP)', AgentMarkdown::PUBLIC_MCP_ENDPOINT ),
				self::link( 'A2A Agent Card', $home . '/.well-known/agent-card.json' ),
				self::link( 'Agentic Resource Discovery Manifest (ARD)', $home . '/.well-known/ard.json' ),
				self::link( 'API Linkset (RFC 9727)', $home . '/.well-known/api-catalog' ),
				self::link( 'W3C TDM Reservation Policy (EU DSM Art. 4)', $home . '/.well-known/tdmrep.json' ),
			),
			self::pages( array_merge( array( 'inverter-battery-compatibility' ), ComplianceHubs::paths() ) )
		);
	}

	/**
	 * Manufacturer archives with public equipment and names outside current supply.
	 *
	 * @param string[] $active Public equipment manufacturers in this read.
	 * @return array{links:list<string>,inactive:list<string>}
	 */
	private static function brands( array $active ): array {
		$brands = array(
			'links'    => array(),
			'inactive' => array(),
		);
		$terms  = get_terms(
			array(
				'taxonomy'   => 'product_brand',
				'hide_empty' => false,
			)
		);
		if ( is_wp_error( $terms ) ) {
			return $brands;
		}
		$archives = new SitemapSync();
		$active   = array_map( 'strtolower', $active );
		foreach ( $terms as $term ) {
			if ( ! in_array( strtolower( $term->name ), $active, true ) ) {
				$brands['inactive'][] = $term->name;
				$brands['inactive'][] = $term->slug;
				continue;
			}
			$link = get_term_link( $term );
			if ( is_wp_error( $link ) ) {
				continue;
			}
			$entry = $archives->brand_urls( array( 'loc' => $link ), $term );
			if ( null !== $entry ) {
				$brands['links'][] = self::link( $term->name, $entry['loc'] ) . ( isset( $entry['linker_brand_twin'] ) ? ' · ' . self::link( $term->name . ' (DE)', $entry['linker_brand_twin'] ) : '' );
			}
		}
		return $brands;
	}

	/**
	 * Pair published posts, including posts with only one language.
	 *
	 * @param string[] $inactive Names and slugs without public equipment.
	 * @return list<string>
	 */
	private static function journal( array $inactive ): array {
		$patterns  = array_map( static fn( string $name ): string => preg_quote( $name, '/' ), array_unique( $inactive ) );
		$pattern   = $patterns ? '/(?<![\pL\pN])(?:' . implode( '|', $patterns ) . ')(?![\pL\pN])/iu' : '';
		$ids       = get_posts(
			array(
				'post_type'    => 'post',
				'post_status'  => 'publish',
				'has_password' => false,
				'numberposts'  => -1,
				'fields'       => 'ids',
				'orderby'      => 'date',
				'order'        => 'DESC',
				'lang'         => '',
			)
		);
		$published = array_fill_keys( $ids, true );
		$seen      = array();
		$rows      = array();
		foreach ( $ids as $id ) {
			if ( isset( $seen[ $id ] ) ) {
				continue;
			}
			$en = PageUrls::twin( $id, 'en' );
			$de = PageUrls::twin( $id, 'de' );
			if ( isset( $published[ $en ], $published[ $de ] ) ) {
				$entry       = self::post_pair( $en, $de );
				$seen[ $en ] = true;
				$seen[ $de ] = true;
			} else {
				$entry = self::link( get_the_title( $id ), (string) get_permalink( $id ) );
			}
			if ( '' === $pattern || ! preg_match( $pattern, $entry ) ) {
				$rows[] = $entry;
			}
		}
		return $rows;
	}

	/**
	 * Public engineering tables with linked models and their release conditions.
	 *
	 * @param string $home Site root.
	 */
	public static function full_document( string $home ): string {
		$manifest     = Publication::manifest();
		$declarations = CompatibilityIndex::declarations( $manifest );
		$equipment    = array();
		$names        = array();
		$documents    = array_column( $manifest['documents'], null, 'document_id' );
		foreach ( $manifest['products'] as $product ) {
			if ( '' !== $product['engineering_role'] ) {
				continue;
			}
			$id           = $product['product_id'];
			$names[ $id ] = '' !== $product['model'] ? $product['model'] : $product['title'];
			$family       = CanonicalProductFamilies::for_product( $id );
			if ( null !== $family && $family['lead'] !== $id ) {
				continue;
			}
			$locales = $family['leads'] ?? $product['locale_product_ids'];
			$de      = $locales['de'] ?? 0;
			$de_url  = $de ? (string) get_permalink( $de ) : '';
			if ( $de && ( $product['locale_product_ids']['de'] ?? 0 ) !== $de ) {
				$de_url = self::link( get_the_title( $de ), $de_url );
			}
			$figures   = Publication::figures_in_manifest( $id, $manifest );
			$facts     = SelectionFacts::from_figures( $id, $figures );
			$material  = Materials::material_for_product( $id );
			$downloads = array();
			foreach ( $product['documents'] as $key ) {
				$downloads[] = $documents[ $key ];
			}
			$equipment[] = AgentMarkdown::row(
				array(
					$product['brand'],
					$names[ $id ],
					$material['identity']['manufacturer_part_number'] ?? '',
					str_replace( '_', ' ', $facts->device_class ),
					$facts->application,
					self::power( $facts, $figures ),
					self::energy( $facts ),
					'unknown' === $facts->phase ? '' : (string) $facts->phase,
					(string) ( $figures['ip_rating']['value'] ?? '' ),
					implode( ', ', CompatibilityIndex::grid_standards( $id, $downloads ) ),
					isset( $locales['en'] ) ? (string) get_permalink( $locales['en'] ) : '',
					$de_url,
				)
			);
		}
		$intro = self::markdown( array( 'Machine-Readable Engineering Data' => self::endpoints( $home ) ), substr( (string) get_lastpostmodified( 'gmt' ), 0, 10 ), $home . '/sitemaps.xml' );
		$lines = array(
			$intro,
			'## Published Equipment Index',
			'',
			'| Brand | Model | MPN | Category | Application | Power | Energy | Phase | IP | Grid standards | EN URL | DE URL |',
			AgentMarkdown::row( array_fill( 0, 12, '---' ) ),
			...$equipment,
			'',
			'## Verified Inverter & Battery Compatibility',
			'',
			'| Inverter | Battery | Verdict | Required accessory | Notes |',
			'| --- | --- | --- | --- | --- |',
		);
		if ( ! $declarations['available'] ) {
			$lines[] = "\nCompatibility declarations are currently unavailable.";
		}
		foreach ( $declarations['pairs'] as $pair ) {
			$inverter = $names[ $pair['inverter_product_id'] ] ?? '';
			$battery  = $names[ $pair['battery_product_id'] ] ?? '';
			if ( '' === $inverter || '' === $battery || ! in_array( $pair['verdict'], array( 'released', 'released_with_accessory' ), true ) ) {
				continue;
			}
			$lines[] = AgentMarkdown::row( array( $inverter, $battery, str_replace( '_', ' ', $pair['verdict'] ), self::accessories( $pair, $names ), self::conditions( $pair ) ) );
		}
		$lines[] = "\n## Meter, Backup & Parallel Controller Rules\n";
		$lines[] = '| Inverter | Rule type | Status | Accessories | Summary |';
		$lines[] = '| --- | --- | --- | --- | --- |';
		if ( ! $declarations['available'] ) {
			$lines[] = "\nAccessory requirements are currently unavailable.";
		}
		foreach ( $declarations['requirements'] as $rule ) {
			$inverter = $names[ $rule['inverter_product_id'] ] ?? '';
			if ( '' !== $inverter ) {
				$lines[] = AgentMarkdown::row( array( $inverter, str_replace( '_', ' ', $rule['kind'] ), $rule['included'] ? 'Included' : 'Supplied separately', self::accessories( $rule, $names ), self::conditions( $rule ) ) );
			}
		}
		$lines[] = "\n## Key Documentation & Compliance Pages\n";
		foreach ( self::pages( array_merge( array( 'inverter-battery-compatibility', 'inverter-battery-compatibility/goodwe', 'inverter-battery-compatibility/saj', 'inverter-battery-compatibility/pylontech', 'faq-download' ), ComplianceHubs::paths() ) ) as $page ) {
			$lines[] = '- ' . $page;
		}
		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Display the manufacturer conditions in the English reference.
	 *
	 * @param array<string,mixed> $rule Engineering declaration.
	 */
	private static function conditions( array $rule ): string {
		return Materials::apply_terms( implode( ' ', array_column( $rule['conditions'], 'en' ) ), false );
	}

	/**
	 * Display authorized accessories with quantities and basis.
	 *
	 * @param array<string,mixed> $rule Engineering declaration.
	 * @param array<int,string>   $names Public models.
	 */
	private static function accessories( array $rule, array $names ): string {
		$items = array();
		foreach ( $rule['accessories'] as $accessory ) {
			if ( isset( $names[ $accessory['product_id'] ] ) ) {
				$items[] = trim( $names[ $accessory['product_id'] ] . ' × ' . $accessory['quantity'] . ' ' . ( empty( $accessory['per'] ) ? '' : 'per ' . $accessory['per'] ) );
			}
		}
		return implode( ', ', $items );
	}

	/**
	 * Keep real and apparent power and the conditions on switchgear ratings.
	 *
	 * @param SelectionFactSet    $facts Published selection facts.
	 * @param array<string,mixed> $figures Current model figures.
	 */
	private static function power( SelectionFactSet $facts, array $figures ): string {
		if ( is_float( $facts->ac_power_kw ) ) {
			return $facts->ac_power_kw . ' kW';
		}
		if ( null !== $facts->ac_apparent_kva ) {
			return $facts->ac_apparent_kva . ' kVA';
		}
		$rated = $figures['rated_power_kw'] ?? array();
		return isset( $rated['value'], $rated['citation'] ) && 'kW' === ( $rated['unit'] ?? '' ) ? $rated['value'] . ' kW' : '';
	}

	/**
	 * Show a system range, nominal capacity, or usable capacity as documented.
	 *
	 * @param SelectionFactSet $facts Published selection facts.
	 */
	private static function energy( SelectionFactSet $facts ): string {
		if ( null !== $facts->kwh_range ) {
			return $facts->kwh_range['min'] . '–' . $facts->kwh_range['max'] . ' kWh';
		}
		if ( is_float( $facts->nominal_kwh ) ) {
			return $facts->nominal_kwh . ' kWh';
		}
		return is_float( $facts->usable_kwh ) ? $facts->usable_kwh . ' kWh usable' : '';
	}

	/**
	 * Pair the native titles and permalinks.
	 *
	 * @param int $en English post ID.
	 * @param int $de German post ID.
	 */
	private static function post_pair( int $en, int $de ): string {
		return self::link( get_the_title( $en ), (string) get_permalink( $en ) ) . ' · ' . self::link( get_the_title( $de ), (string) get_permalink( $de ) );
	}

	/**
	 * Encode the display text of a Markdown link.
	 *
	 * @param string $name Public title.
	 * @param string $url Native permalink.
	 */
	private static function link( string $name, string $url ): string {
		$label = html_entity_decode( wp_strip_all_tags( $name ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return '[' . str_replace( array( '[', ']' ), array( '\\[', '\\]' ), $label ) . '](' . $url . ')';
	}
}

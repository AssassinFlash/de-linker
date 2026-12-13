<?php
/**
 * Open engineering reference tables and live WooCommerce CSV projections.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Products;

use Linker\Commerce\Presentation\PageUrls;

/** Public CSV distributions served through the engineering toolkit route. */
final class OpenDatasetRegistry {
	public const LICENSE_URL        = 'https://creativecommons.org/licenses/by/4.0/';
	public const ZENODO_DOI         = 'https://doi.org/10.5281/zenodo.24770020';
	public const SPATIAL_COVERAGE   = 'Europe (primary), worldwide (secondary)';
	public const LAST_MODIFIED      = '2026-12-04';
	public const VDE_THRESHOLDS_CSV = 'eu-bess-vde-4105-vs-4110-thresholds.csv';
	public const COUNTRY_RULES_CSV  = 'eu-bess-de-at-ch-dk-grid-rules.csv';
	public const CN2026_ADR_CSV     = 'eu-bess-cn2026-adr-classification.csv';
	public const COMPATIBILITY_CSV  = 'linker-inverter-battery-compatibility-matrix.csv';
	public const DOCUMENTS_CSV      = 'linker-manufacturer-documents-index.csv';

	/** Canonical download URL.
	 *
	 * @param string $filename Registered distribution.
	 */
	public static function url( string $filename ): string {
		return PageUrls::root() . ToolkitRegistry::ROUTE_PREFIX . $filename;
	}

	/** Structured DataDownload for a registered CSV edition.
	 *
	 * @param string $filename Registered distribution.
	 * @return array<string,string>
	 * @throws \InvalidArgumentException For an unregistered CSV.
	 */
	public static function distribution( string $filename ): array {
		$name = match ( $filename ) {
			self::VDE_THRESHOLDS_CSV => 'VDE-AR-N 4105 vs VDE-AR-N 4110 Thresholds for EU C&I BESS (CSV)',
			self::COUNTRY_RULES_CSV => 'DE / AT / CH / DK Commercial BESS Grid-Connection Rules (CSV)',
			self::CN2026_ADR_CSV => 'EU CN 2026 HS Codes & ADR Dangerous-Goods Classification for BESS (CSV)',
			self::COMPATIBILITY_CSV => 'Linker Inverter & HV Battery Compatibility Matrix (CSV)',
			self::DOCUMENTS_CSV => 'Linker Manufacturer Technical Document Register (CSV)',
			default => throw new \InvalidArgumentException( 'Unknown CSV distribution.' ),
		};
		return array(
			'@type'          => 'DataDownload',
			'name'           => $name,
			'encodingFormat' => 'text/csv',
			'contentUrl'     => self::url( $filename ),
		);
	}

	/** Page modification date or the reference tables' publication date.
	 *
	 * @param \WP_Post|null $post Dataset landing page.
	 */
	public static function modified_date( ?\WP_Post $post = null ): string {
		$modified = $post->post_modified_gmt ?? '';
		return '' === $modified || '0000-00-00 00:00:00' === $modified ? self::LAST_MODIFIED : substr( $modified, 0, 10 );
	}

	/** Path to a registered static reference table.
	 *
	 * @param string $filename Requested basename.
	 */
	public static function static_path( string $filename ): ?string {
		if ( ! in_array( $filename, array( self::VDE_THRESHOLDS_CSV, self::COUNTRY_RULES_CSV, self::CN2026_ADR_CSV ), true ) ) {
			return null;
		}
		return dirname( __DIR__, 2 ) . '/data/open-datasets/' . $filename;
	}

	/** Resolve a public file or the response status for an unavailable distribution.
	 *
	 * @param string $filename Requested basename.
	 * @return array{filename:string,url:string,tags:list<string>,lastmod:int,body:string}|array{error:int}|null
	 */
	public static function resolve( string $filename ): ?array {
		$path = self::static_path( $filename );
		if ( null !== $path ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- An allowlisted table bundled with this plugin.
			$body = is_readable( $path ) ? file_get_contents( $path ) : false;
			if ( false === $body ) {
				return array( 'error' => 404 );
			}
			$tags    = array( 'LK.toolkit', 'LK.dataset.' . pathinfo( $filename, PATHINFO_FILENAME ) );
			$lastmod = (int) filemtime( $path );
		} else {
			switch ( $filename ) {
				case self::COMPATIBILITY_CSV:
					$body = self::render_compatibility_csv();
					$tags = array( 'LK.toolkit', 'LK.dataset.compat', 'PT.product' );
					break;
				case self::DOCUMENTS_CSV:
					$body = self::render_documents_csv();
					$tags = array( 'LK.toolkit', 'LK.dataset.documents', 'LK.pdf', 'PT.product' );
					break;
				default:
					return null;
			}
			if ( null === $body ) {
				return array( 'error' => 503 );
			}
			$lastmod = time();
		}
		return array(
			'filename' => $filename,
			'url'      => self::url( $filename ),
			'tags'     => $tags,
			'lastmod'  => $lastmod,
			'body'     => $body,
		);
	}

	/** Released Woo inverter and battery pairs with their accessories, conditions and citations.
	 *
	 * @param array<string,mixed>|null $manifest     Current Woo publication.
	 * @param array<string,mixed>|null $declarations Declarations for that publication.
	 */
	public static function render_compatibility_csv( ?array $manifest = null, ?array $declarations = null ): ?string {
		try {
			$manifest     ??= Publication::catalog();
			$declarations ??= CompatibilityIndex::declarations( $manifest );
		} catch ( \RuntimeException $error ) {
			return null;
		}
		if ( ! ( $declarations['available'] ?? false ) ) {
			return null;
		}
		$products = self::sale_products( $manifest );
		foreach ( $products as &$product ) {
			$id                = $product['locale_product_ids']['en'] ?? $product['product_id'];
			$product['url_en'] = in_array( $id, $product['published_locale_ids'], true ) ? (string) get_permalink( $id ) : '';
		}
		unset( $product );
		$documents = array();
		foreach ( $manifest['documents'] as $document ) {
			$documents[ (string) wp_parse_url( $document['url'], PHP_URL_PATH ) ] = $document['url'];
		}

		$rows = array();
		foreach ( $declarations['pairs'] as $pair ) {
			$inverter = $products[ $pair['inverter_product_id'] ] ?? null;
			$battery  = $products[ $pair['battery_product_id'] ] ?? null;
			if ( ! $inverter || ! $battery || ! in_array( $pair['verdict'], array( 'released', 'released_with_accessory' ), true ) ) {
				continue;
			}
			$accessories = array();
			foreach ( $pair['accessories'] as $part ) {
				if ( ! isset( $products[ $part['product_id'] ] ) ) {
					continue 2;
				}
				$accessories[] = $products[ $part['product_id'] ]['model'] . ' × ' . $part['quantity'] . ' per ' . $part['per'];
			}
			$conditions = array_map( static fn( array $condition ): string => ProductLanguage::apply_terms( $condition['en'], false ), $pair['conditions'] );
			if ( isset( $pair['modules'] ) ) {
				$conditions[] = $pair['modules']['min'] . '–' . $pair['modules']['max'] . ' battery modules';
			}
			$sources = array();
			foreach ( $pair['documents'] as $source ) {
				$path = (string) wp_parse_url( $source['url'], PHP_URL_PATH );
				if ( isset( $documents[ $path ] ) ) {
					$sources[] = $documents[ $path ] . ( isset( $source['page'] ) ? '#page=' . $source['page'] : '' );
				}
			}
			$rows[] = array( $inverter['brand'], $inverter['model'], $battery['model'], $pair['verdict'], implode( '; ', $accessories ), implode( '; ', $conditions ), $inverter['url_en'], $battery['url_en'], implode( '; ', $sources ) );
		}
		usort(
			$rows,
			static function ( array $left, array $right ): int {
				foreach ( array( 0, 1, 2 ) as $column ) {
					$comparison = strnatcasecmp( $left[ $column ], $right[ $column ] );
					if ( 0 !== $comparison ) {
						return $comparison;
					}
				}
				return 0;
			}
		);

		return self::csv( array( 'brand', 'inverter_model', 'battery_model', 'verdict', 'required_accessories', 'conditions_en', 'inverter_url_en', 'battery_url_en', 'source_documents' ), $rows );
	}

	/** Published original document editions and the sale models that use them.
	 *
	 * @param array<string,mixed>|null $manifest Current Woo publication.
	 */
	public static function render_documents_csv( ?array $manifest = null ): ?string {
		try {
			$manifest ??= Publication::catalog();
		} catch ( \RuntimeException $error ) {
			return null;
		}
		$products = self::sale_products( $manifest );
		$rows     = array();
		foreach ( $manifest['documents'] as $document ) {
			$models = array_intersect_key( $products, array_flip( $document['product_ids'] ) );
			if ( ! $models ) {
				continue;
			}
			$brands = array_unique( array_column( $models, 'brand' ) );
			$names  = array_unique( array_column( $models, 'model' ) );
			natcasesort( $brands );
			natcasesort( $names );
			$rows[ $document['url'] ] = array( implode( '; ', $brands ), $document['title'], $document['type'], $document['lang'], $document['url'], implode( '; ', $names ) );
		}
		ksort( $rows, SORT_STRING );
		return self::csv( array( 'brand', 'document_title', 'document_type', 'language', 'document_url', 'product_models' ), $rows );
	}

	/** Models with a published sales edition, keyed by the canonical product ID.
	 *
	 * @param array<string,mixed> $manifest Current Woo publication.
	 * @return array<int,array<string,mixed>>
	 */
	private static function sale_products( array $manifest ): array {
		$products = array();
		foreach ( $manifest['products'] as $product ) {
			if ( '' === $product['engineering_role'] && $product['published_locale_ids'] ) {
				if ( '' === $product['model'] ) {
					$product['model'] = $product['title'];
				}
				$products[ $product['product_id'] ] = $product;
			}
		}
		return $products;
	}

	/** Write escaped UTF-8 fields with one CRLF-terminated record per line.
	 *
	 * @param string[]                      $header Column names.
	 * @param array<array-key,list<string>> $rows   Ordered records.
	 */
	private static function csv( array $header, array $rows ): ?string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- A request-local memory stream.
		$stream = fopen( 'php://memory', 'w+' );
		if ( false === $stream ) {
			return null;
		}
		fputcsv( $stream, $header, ',', '"', '', "\r\n" );
		foreach ( $rows as $row ) {
			$row = str_replace( array( "\r\n", "\r", "\n" ), ' ', $row );
			fputcsv( $stream, $row, ',', '"', '', "\r\n" );
		}
		rewind( $stream );
		$body = stream_get_contents( $stream );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Release the memory stream.
		fclose( $stream );
		return false === $body ? null : $body;
	}
}

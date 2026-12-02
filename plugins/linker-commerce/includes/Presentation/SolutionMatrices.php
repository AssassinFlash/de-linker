<?php
/**
 * Bilingual engineering tables and supporting manufacturer documents.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use Linker\Commerce\Storefront\SolutionProducts;
use WC_Product;

/** Product selection evidence for each solution scope. */
final class SolutionMatrices {
	/** Render the matrices for the solution page.
	 *
	 * @param array<string,string>|string $atts Shortcode scope.
	 */
	public static function render( $atts = array() ): string {
		$scope = is_array( $atts ) ? ( $atts['scope'] ?? 'hub' ) : 'hub';
		if ( ! in_array( $scope, array( 'hub', 'residential', 'commercial', 'utility' ), true ) ) {
			return '';
		}
		$dir = dirname( __DIR__, 2 ) . '/data/';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Versioned bilingual product data.
		$pack = json_decode( (string) file_get_contents( $dir . 'solutions-100-alts-and-matrices.json' ), true, 512, JSON_THROW_ON_ERROR );
		$de   = str_starts_with( determine_locale(), 'de' );
		$lang = $de ? 'de' : 'en';

		do_action( 'litespeed_tag_add', 'PT.product' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- LiteSpeed Cache public API.

		do_action( 'litespeed_tag_add', 'LK.pdf' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- LiteSpeed Cache public API.
		$html = '<section class="lk-sol-matrices" id="engineering-matrices">';
		foreach ( $pack['solution_engineering_matrices'] as $id => $matrix ) {
			$table = $matrix[ $lang ];
			if ( 'ci_capacity_tier_matrix' === $id ) {
				if ( ! in_array( $scope, array( 'commercial', 'utility' ), true ) ) {
					continue;
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Plant-level connection guidance for the five capacity tiers.
				$grid = json_decode( (string) file_get_contents( $dir . 'solution-grid-checks.json' ), true, 512, JSON_THROW_ON_ERROR )[ $lang ];
				foreach ( $table['rows'] as $i => &$row ) {
					$row['grid_threshold'] = $grid[ $i ];
				}
				unset( $row );
				$table['rows'][4]['models']        = str_replace( array( 'up to 8× = 2.09 MWh', 'bis 8× = 2,09 MWh' ), array( '8 × 261.25 kWh = 2.09 MWh; up to 20 units in parallel', '8 × 261,25 kWh = 2,09 MWh, bis zu 20 Einheiten parallel' ), $table['rows'][4]['models'] );
				$table['rows'][4]['power_current'] = $de ? 'GoodWe: 125 kW nominal, bei 400 V maximal 137,5 kW / 137,5 kVA. Pylontech: 125 kW Nennleistung, maximal 181 A.' : 'GoodWe: 125 kW nominal, 137.5 kW / 137.5 kVA maximum at 400 V. Pylontech: 125 kW rated, 181 A maximum.';
				$html                             .= self::table( $id, $table, array( 'tier', 'models', 'power_current', 'grid_threshold', 'cert_status' ), $lang );
			} elseif ( 'three_phase_sts_ats_matrix' === $id ) {
				if ( ! in_array( $scope, array( 'residential', 'commercial' ), true ) ) {
					continue;
				}
				$html .= self::table( $id, $table, array( 'model', 'grid_backup_port', 'inverter_port_limit', 'switchover', 'status' ), $lang );
			} else {
				$table['columns'] = array( __( 'Equipment series', 'linker-commerce' ), 'VDE-AR-N 4105', 'VDE-AR-N 4110', __( 'Manufacturer documents', 'linker-commerce' ) );
				$html            .= self::table( $id, $table, array( 'series', 'vde_4105', 'vde_4110', 'hosted_pdfs' ), $lang );
			}
		}
		$html .= '<div class="lk-sol-toolkit-bar"><a href="' . esc_url( PageUrls::translated( 'faq-download' ) ) . '">' . esc_html__( 'Download the bilingual Comparison Handbook, Compatibility List, C&I Intake Sheet & 15-min Load Profile CSV', 'linker-commerce' ) . '</a>';
		$html .= '<a href="' . esc_url( PageUrls::translated( 'compare-products' ) ) . '">' . esc_html__( 'Open Side-by-Side Comparison Hub →', 'linker-commerce' ) . '</a></div>';
		return $html . '<div class="lk-inquiry-actions">' . DirectInquiryLink::actions( __( 'Request project quote', 'linker-commerce' ), DirectInquiryLink::context( 'solution' ), PageUrls::page( 'contact' ) ) . '</div></section>';
	}

	/**
	 * Render an accessible table using the selected language's columns.
	 *
	 * @param string              $id    Matrix identifier.
	 * @param array<string,mixed> $data  Localized table.
	 * @param string[]            $keys  Fields in column order.
	 * @param string              $lang  Page language.
	 */
	private static function table( string $id, array $data, array $keys, string $lang ): string {
		$products = SolutionProducts::localized_ids( array_column( $data['rows'], 'sku' ), $lang );
		$columns  = count( $keys );
		$html     = '<article class="lk-sol-matrix" aria-labelledby="' . esc_attr( $id ) . '"><h2 id="' . esc_attr( $id ) . '">' . esc_html( $data['title'] ) . '</h2><p>' . esc_html( $data['subtitle'] ) . '</p>';
		$html    .= '<div class="lk-sol-table-frame"><div class="lk-sol-table-scroll" role="region" tabindex="0" aria-labelledby="' . esc_attr( $id ) . '"><table><colgroup class="lk-sol-columns-' . $columns . '">' . str_repeat( '<col>', $columns ) . '</colgroup><thead><tr>';
		foreach ( $data['columns'] as $label ) {
			$html .= '<th scope="col">' . esc_html( $label ) . '</th>';
		}
		$html .= '</tr></thead><tbody>';
		foreach ( $data['rows'] as $number => $row ) {
			$html .= '<tr>';
			foreach ( $keys as $index => $key ) {
				if ( 0 === $index ) {
					$product_id = $products[ $row['sku'] ?? '' ] ?? 0;
					$product    = $product_id ? wc_get_product( $product_id ) : false;
					$visible    = $product instanceof WC_Product && 'hidden' !== $product->get_catalog_visibility();
					$dot        = isset( $row['status_tier'] ) ? '<span aria-hidden="true" class="lk-sol-dot ' . esc_attr( $row['status_tier'] ) . '"></span>' : '';
					$html      .= '<th scope="row"><span class="lk-arch-idx" aria-hidden="true">' . sprintf( '%02d', $number + 1 ) . '</span> ';
					if ( ! $visible || 'model' !== $key ) {
						$html .= '<span class="lk-sol-row-label">' . $dot . esc_html( $row[ $key ] ) . '</span> ';
					}
					if ( $visible ) {
						$context = DirectInquiryLink::context( 'solution-matrix', $product );
						$title   = 'model' === $key ? $row[ $key ] : $context['title'];
						$html   .= '<div class="lk-sol-row-model">' . ProductThumbnail::render( $product_id, 'lk-sol-row-thumb' )
							. '<a class="lk-model-card-link" href="' . esc_url( $context['url'] ) . '">' . esc_html( $title ) . '</a></div>';
						$html   .= '<button type="button" class="lk-quote-pill lk-quote-pill--xs" aria-haspopup="dialog" aria-label="' . esc_attr( __( 'Quote', 'linker-commerce' ) . ' · ' . $context['title'] ) . '"' . DirectInquiryLink::attribute( $context ) . '>' . esc_html__( 'Quote', 'linker-commerce' ) . '</button>';
					}
					$html .= '</th>';
				} elseif ( 'hosted_pdfs' === $key ) {
					$html .= '<td><div class="lk-sol-pdfs">';
					foreach ( $row[ $key ] as $pdf ) {
						$url   = (string) wp_parse_url( $pdf['pdf_url'], PHP_URL_PATH );
						$html .= '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $pdf['label'] ) . '</a>';
					}
					$html .= '</div></td>';
				} elseif ( 'inverter_port_limit' === $key && 'DLK-GOODWE-GW60KSTSG10' === $row['sku'] ) {
					$html .= '<td><strong class="lk-sol-port-limit">' . esc_html( $row[ $key ] ) . '</strong></td>';
				} else {
					$html .= '<td>' . esc_html( $row[ $key ] ) . '</td>';
				}
			}
			$html .= '</tr>';
		}
		$html .= '</tbody></table></div></div>';
		if ( isset( $data['engineering_note'] ) ) {
			$html .= '<p class="lk-sol-engineering-note">' . esc_html( $data['engineering_note'] ) . '</p>';
		}
		return $html . '</article>';
	}
}

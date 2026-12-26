<?php
/**
 * Public inverter and battery declarations, accessories and grid certificates.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use Linker\Commerce\Storefront\GuideEquipmentMesh;
use Linker\Commerce\Storefront\BrandCompatibilityProfiles;

use Linker\Commerce\Products\CompatibilityIndex;
use Linker\Commerce\Products\DocumentLabels;
use Linker\Commerce\Products\Materials;
use Linker\Commerce\Products\ProductLanguage;
use Linker\Commerce\Products\OpenDatasetRegistry;
use Linker\Commerce\Products\Publication;
use Linker\Commerce\Products\SelectionFacts;
use Linker\Commerce\Products\ToolkitRegistry;
use Linker\Commerce\Storefront\ProductView;

/** Server-rendered compatibility reference in the current page language. */
final class CompatibilityMatrixPage {
	/** Register the matrix and its localized entry. */
	public function register(): void {
		add_shortcode( 'linker_compatibility_matrix', array( $this, 'render' ) );
		add_shortcode( 'linker_compatibility_matrix_link', array( $this, 'link' ) );
	}

	/**
	 * Link to the published language twin.
	 *
	 * @param string|array<string,string> $atts LiveCanvas attributes.
	 */
	public function link( $atts = array() ): string {
		$url = PageUrls::translated( 'inverter-battery-compatibility' );
		if ( '' === $url ) {
			return '';
		}
		$atts = shortcode_atts(
			array(
				'class' => '',
				'label' => __( 'Compatibility matrix', 'linker-commerce' ),
			),
			is_array( $atts ) ? $atts : array()
		);
		return '<a class="' . esc_attr( $atts['class'] ) . '" href="' . esc_url( $url ) . '">' . esc_html( $atts['label'] ) . '</a>';
	}

	/**
	 * Project the current public Woo revision into the reference tables.
	 *
	 * @param array<string,string>|string $atts Optional manufacturer slug.
	 */
	public function render( $atts = array() ): string {
		$atts  = shortcode_atts( array( 'brand' => '' ), is_array( $atts ) ? $atts : array() );
		$brand = strtolower( trim( $atts['brand'] ) );
		if ( '' !== $brand && ! isset( BrandCompatibilityProfiles::pages()[ $brand ] ) ) {
			return '';
		}
		do_action( 'litespeed_tag_add', 'PT.product' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- Invalidate the matrix when a product changes.
		$manifest = CompatibilityIndex::manifest();
		$claims   = CompatibilityIndex::declarations( $manifest );
		if ( ! $claims['available'] ) {
			return self::body( array(), $claims, array(), $brand );
		}
		$asset = 'assets/compatibility-matrix.js';
		wp_enqueue_script( 'linker-matrix-filter', plugins_url( $asset, dirname( __DIR__, 2 ) . '/linker-commerce.php' ), array(), AssetVersion::of( dirname( __DIR__, 2 ) . '/' . $asset ), true );
		$language = ProductLanguage::locale();
		$view     = new ProductView();
		$products = BrandCompatibilityProfiles::models( $manifest, $language );
		foreach ( $products as $source => $product ) {
			$id    = $product['id'];
			$item  = wc_get_product( $id );
			$image = $item instanceof \WC_Product ? (int) $item->get_image_id() : 0;
			if ( ! $image && $source !== $id ) {
				$image = (int) get_post_thumbnail_id( $source );
			}
			$facts   = SelectionFacts::from_figures( $source, Publication::figures_in_manifest( $source, $manifest ) );
			$ratings = array();
			if ( is_float( $facts->ac_power_kw ) ) {
				$ratings[] = ProductLanguage::de_number( (string) $facts->ac_power_kw ) . ' kW';
			}
			if ( is_int( $facts->phase ) ) {
				$ratings[] = 3 === $facts->phase ? __( 'Three-phase', 'linker-commerce' ) : __( 'Single-phase', 'linker-commerce' );
			}
			$certificates = array();
			foreach ( $view->downloads( $id, $manifest ) as $doc ) {
				$standards = CompatibilityIndex::document_standards( $doc );
				if ( $standards ) {
					$certificates[] = array(
						'url'       => $doc['url'],
						'standards' => $standards,
					);
				}
			}
			$categories           = get_the_terms( $id, 'product_cat' );
			$products[ $source ] += array(
				'thumb_url'    => $image ? (string) wp_get_attachment_image_url( $image, 'woocommerce_thumbnail' ) : '',
				'application'  => $facts->application,
				'series'       => Materials::english_acf( $source )['product_series'] ?? $product['model'],
				'rating'       => implode( ' · ', $ratings ),
				'category'     => is_array( $categories ) ? implode( ', ', wp_list_pluck( $categories, 'name' ) ) : '',
				'certificates' => $certificates,
			);
		}
		$documents = array();
		foreach ( $manifest['documents'] as $doc ) {
			$path               = (string) wp_parse_url( $doc['url'], PHP_URL_PATH );
			$documents[ $path ] = array(
				'url'         => $doc['url'],
				'name'        => DocumentLabels::title( $doc['title'], null, $doc['url'] ),
				'brand_kind'  => DocumentLabels::kind( $doc['role'], $doc['type'] ),
				'product_ids' => $doc['product_ids'],
			);
		}
		return self::body( $products, $claims, $documents, $brand );
	}

	/**
	 * Localized public models, declarations and their document references.
	 *
	 * @param array<int,array<string,mixed>>    $products Sales models keyed by canonical ID.
	 * @param array<string,mixed>               $claims Current declarations.
	 * @param array<string,array<string,mixed>> $documents Published PDFs keyed by uploads path.
	 * @param string                            $brand Manufacturer slug or the complete matrix.
	 */
	public static function body( array $products, array $claims, array $documents, string $brand = '' ): string {
		$title = __( 'Inverter & HV Battery Compatibility Matrix', 'linker-commerce' );
		$html  = '<div id="linker-compatibility-matrix" class="lk-matrix lk-matrix-shell"><nav class="lk-matrix-crumb" aria-label="' . esc_attr__( 'Breadcrumb', 'linker-commerce' ) . '"><a href="' . esc_url( PageUrls::home() ) . '">' . esc_html_x( 'Home', 'breadcrumb', 'linker-commerce' ) . '</a> / <span aria-current="page">' . esc_html__( 'Compatibility matrix', 'linker-commerce' ) . '</span></nav><header><h1>' . esc_html( $title ) . '</h1>';
		if ( ! $claims['available'] ) {
			if ( '' !== $brand ) {
				return BrandCompatibilityPage::unavailable( $brand );
			}
			return $html . '<p>' . esc_html__( 'The compatibility reference is temporarily unavailable. Please try again later or contact the Linker team.', 'linker-commerce' ) . '</p></header>' . self::faq_section() . self::destinations() . '</div>';
		}
		$sections               = array(
			'residential-pairings'    => __( 'Residential inverter and battery pairings', 'linker-commerce' ),
			'commercial-pairings'     => __( 'Commercial and industrial pairings', 'linker-commerce' ),
			'system-requirements'     => __( 'Meters, backup switches and parallel controllers', 'linker-commerce' ),
			'grid-certificates'       => __( 'European grid-code certificates', 'linker-commerce' ),
			'not-released-boundaries' => __( 'Documented non-released combinations', 'linker-commerce' ),
		);
		$tables                 = array_fill_keys( array_keys( $sections ), array() );
		$pairs                  = array();
		$accessory_pairs        = array();
		$accessory_declarations = 0;
		$boundaries             = array();
		$brand_releases         = array();
		$brand_certificates     = array();
		foreach ( $claims['pairs'] as $pair ) {
			$i = $pair['inverter_product_id'];
			$b = $pair['battery_product_id'];
			if ( ! isset( $products[ $i ], $products[ $b ] ) ) {
				continue;
			}
			$inverter = $products[ $i ];
			$battery  = $products[ $b ];
			if ( '' !== $brand && 0 !== strcasecmp( $inverter['brand'], $brand ) && 0 !== strcasecmp( $battery['brand'], $brand ) ) {
				continue;
			}
			if ( 'not_released' === $pair['verdict'] ) {
				$series = self::series_label( $inverter['brand'], $inverter['series'] );
				$group  = $series . ' × ' . self::series_label( $battery['brand'], $battery['series'] );
				$boundaries[ $series ][ $group ][ $inverter['name'] ][ $battery['name'] ] = true;
				continue;
			}
			$section = match ( $inverter['application'] ) {
				'home' => 'residential-pairings',
				'commercial' => 'commercial-pairings',
				default => '',
			};
			if ( '' === $section || ! in_array( $pair['verdict'], array( 'released', 'released_with_accessory' ), true ) || array_diff( array_column( $pair['accessories'], 'product_id' ), array_keys( $products ) ) ) {
				continue;
			}
			if ( '' === $brand ) {
				foreach ( array_unique( array( strtolower( $inverter['brand'] ), strtolower( $battery['brand'] ) ) ) as $slug ) {
					$brand_releases[ $slug ] = ( $brand_releases[ $slug ] ?? 0 ) + 1;
				}
			}
			$key             = $i . ':' . $b;
			$pairs[ $key ]   = true;
			$needs_accessory = 'released_with_accessory' === $pair['verdict'];
			if ( $needs_accessory ) {
				$accessory_pairs[ $key ] = true;
				++$accessory_declarations;
			}
			$status                          = $needs_accessory ? __( 'Accessory required', 'linker-commerce' ) : __( 'Released', 'linker-commerce' );
			$series                          = self::series_label( $inverter['brand'], $inverter['series'] );
			$tables[ $section ][ $series ][] = array(
				self::product_link( $inverter ) . '<small>' . esc_html( $inverter['rating'] ) . '</small>',
				self::product_link( $battery ),
				'<span class="lk-matrix-status' . ( $needs_accessory ? ' lk-matrix-accessory' : '' ) . '">' . esc_html( $status ) . '</span>',
				self::conditions( $pair, $products ),
				self::sources( $pair['documents'], $documents ),
			);
		}
		$kinds = array(
			'meter'               => __( 'Smart meter', 'linker-commerce' ),
			'backup'              => __( 'Backup switch', 'linker-commerce' ),
			'parallel_controller' => __( 'Parallel controller', 'linker-commerce' ),
		);
		foreach ( $claims['requirements'] as $rule ) {
			$id = $rule['inverter_product_id'];
			if ( ! isset( $products[ $id ] ) || ( '' !== $brand && 0 !== strcasecmp( $products[ $id ]['brand'], $brand ) ) || array_diff( array_column( $rule['accessories'], 'product_id' ), array_keys( $products ) ) ) {
				continue;
			}
			$series                                     = self::series_label( $products[ $id ]['brand'], $products[ $id ]['series'] );
			$tables['system-requirements'][ $series ][] = array(
				self::product_link( $products[ $id ] ),
				esc_html( $kinds[ $rule['kind'] ] ),
				$rule['included'] ? esc_html__( 'Included', 'linker-commerce' ) : esc_html__( 'Supplied separately', 'linker-commerce' ),
				self::conditions( $rule, $products ),
				self::sources( $rule['documents'], $documents ),
			);
		}
		$certificate_urls = array();
		foreach ( $products as $product ) {
			if ( '' !== $brand && 0 !== strcasecmp( $product['brand'], $brand ) ) {
				continue;
			}
			$standards = array();
			$links     = array();
			foreach ( $product['certificates'] as $pdf ) {
				if ( '' === $brand ) {
					$brand_certificates[ strtolower( $product['brand'] ) ][ $pdf['url'] ] = true;
				}
				$certificate_urls[ $pdf['url'] ] = true;
				$standards                       = array_merge( $standards, $pdf['standards'] );
				$links[]                         = self::sources( array( $pdf ), $documents );
			}
			if ( $links ) {
				$series                                   = self::series_label( $product['brand'], $product['series'] );
				$tables['grid-certificates'][ $series ][] = array( self::product_link( $product ), esc_html( implode( ' · ', array_filter( array( $product['category'], $product['rating'] ) ) ) ), esc_html( implode( ', ', array_unique( $standards ) ) ), self::drawer( __( 'Certificate PDFs', 'linker-commerce' ), implode( '', $links ), 'lk-matrix-certs' ) );
			}
		}
		$kpis                           = array(
			__( 'Release declarations', 'linker-commerce' ) => array_sum( array_map( 'count', $tables['residential-pairings'] ) ) + array_sum( array_map( 'count', $tables['commercial-pairings'] ) ),
			__( 'Declarations requiring an accessory', 'linker-commerce' ) => $accessory_declarations,
			__( 'System requirements', 'linker-commerce' ) => array_sum( array_map( 'count', $tables['system-requirements'] ) ),
			__( 'Grid-code certificate PDFs', 'linker-commerce' ) => count( $certificate_urls ),
		);
		$headers                        = array(
			'residential-pairings' => array( __( 'Inverter (power and phase)', 'linker-commerce' ), __( 'Compatible HV battery', 'linker-commerce' ), __( 'Release status', 'linker-commerce' ), __( 'Accessory and conditions', 'linker-commerce' ), __( 'Manufacturer document', 'linker-commerce' ) ),
			'system-requirements'  => array( __( 'Inverter', 'linker-commerce' ), __( 'Accessory role', 'linker-commerce' ), __( 'Scope', 'linker-commerce' ), __( 'Accessory and conditions', 'linker-commerce' ), __( 'Manufacturer document', 'linker-commerce' ) ),
			'grid-certificates'    => array( __( 'Brand and model', 'linker-commerce' ), __( 'Category and rating', 'linker-commerce' ), __( 'Verified standards', 'linker-commerce' ), __( 'Certificate PDFs', 'linker-commerce' ) ),
		);
		$headers['commercial-pairings'] = $headers['residential-pairings'];
		if ( '' === $brand ) {
			$html .= '<p>' . sprintf(
				/* translators: 1: number of distinct model pairs, 2: number requiring an accessory. */
				esc_html__( 'The manufacturer documents cover %1$d inverter and battery combinations. An accessory is required for %2$d of them. Find the inverter model to see which batteries it supports and which control modules it needs. Each entry links to its source. The meter and backup requirements and grid-code certificates are listed separately for the models they cover.', 'linker-commerce' ),
				count( $pairs ),
				count( $accessory_pairs )
			) . '</p><dl class="lk-matrix-kpis">';
			foreach ( $kpis as $label => $value ) {
				$html .= '<div><dt>' . esc_html( $label ) . '</dt><dd>' . (int) $value . '</dd></div>';
			}
			$html       .= '</dl></header>';
			$series_rows = $tables['commercial-pairings'] + $tables['residential-pairings'];
			$featured    = array_column( array_slice( $series_rows, 0, 18 ), 0 );
			return $html . self::hub( $headers['residential-pairings'], $featured, $brand_releases, $brand_certificates )
				. self::faq_section() . BlogShortcodes::guide_links( GuideEquipmentMesh::for_matrix() ) . self::destinations() . '</div>';
		}

		$html = '';
		foreach ( array_keys( $sections ) as $id ) {
			if ( ! $tables[ $id ] && ( 'not-released-boundaries' !== $id || ! $boundaries ) ) {
				unset( $sections[ $id ] );
			}
		}
		$html     .= '<nav class="lk-matrix-anchors" aria-label="' . esc_attr__( 'On this page', 'linker-commerce' ) . '">';
		$permalink = (string) get_permalink();
		foreach ( $sections as $id => $label ) {
			$html .= '<a href="' . esc_url( $permalink . '#' . $id ) . '">' . esc_html( $label ) . '</a>';
		}
		$html .= '</nav>';
		if ( ! $sections ) {
			$html = '';
		}
		foreach ( $sections as $id => $label ) {
			$html        .= '<section id="' . esc_attr( $id ) . '"><h2>' . esc_html( $label ) . '</h2>';
			$is_boundary  = 'not-released-boundaries' === $id;
			$series_names = array_keys( $is_boundary ? $boundaries : $tables[ $id ] );
			sort( $series_names, SORT_NATURAL | SORT_FLAG_CASE );
			if ( $is_boundary ) {
				$html .= '<p>' . esc_html__( 'For the specific models below, the cited documents do not establish a release. Open a series to see the exact models.', 'linker-commerce' ) . '</p>';
			}
			if ( count( $series_names ) > 1 ) {
				$html .= '<div class="lk-matrix-filters" role="group" aria-label="' . esc_attr( $label ) . '" hidden>';
				$html .= '<button type="button" data-series-filter="" aria-pressed="true">' . esc_html( ProductLanguage::is_de() ? 'Alle' : 'All' ) . '</button>';
				foreach ( $series_names as $series ) {
					$html .= '<button type="button" data-series-filter="' . esc_attr( $series ) . '" aria-pressed="false">' . esc_html( $series ) . '</button>';
				}
				$html .= '</div>';
			}
			foreach ( $series_names as $series ) {
				$html .= '<details class="lk-matrix-series" data-matrix-series="' . esc_attr( $series ) . '"><summary>' . esc_html( $series ) . '</summary>';
				$html .= $is_boundary ? self::boundary_list( $boundaries[ $series ] ) : self::table( $label, $headers[ $id ], $tables[ $id ][ $series ] );
				$html .= '</details>';
			}
			$html .= '</section>';
		}
		return BrandCompatibilityPage::render( $brand, $products, $documents, $kpis, $html );
	}

	/**
	 * Manufacturer entry points and one released pairing per inverter series.
	 *
	 * @param array<int,string>                $columns Pairing table headings.
	 * @param array<int,list<string>>          $featured Escaped representative rows.
	 * @param array<string,int>                $brand_releases Declarations involving each manufacturer.
	 * @param array<string,array<string,bool>> $brand_certificates Distinct certificate URLs by manufacturer.
	 */
	private static function hub( array $columns, array $featured, array $brand_releases, array $brand_certificates ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- The hub template prints the per-brand counts.
		$de             = ProductLanguage::is_de();
		$labels         = array(
			'manufacturer-matrices' => __( 'Compatibility by manufacturer', 'linker-commerce' ),
			'featured-pairings'     => $de ? 'Ausgewählte Modellkombinationen' : 'Featured inverter and battery pairings',
			'compatibility-toolkit' => $de ? 'Freigabeliste und Datensatz' : 'Compatibility list and dataset',
			'faq'                   => __( 'Buyer Q&A', 'linker-commerce' ),
		);
		$permalink      = (string) get_permalink();
		$pdf            = ToolkitRegistry::find_by_filename( $de ? 'linker-speicher-freigabeliste-kompatibilitaet-2026-11-de.pdf' : 'linker-inverter-battery-compatibility-list-2026-11-en.pdf' );
		$csv_url        = OpenDatasetRegistry::url( OpenDatasetRegistry::COMPATIBILITY_CSV );
		$featured_table = self::table( $labels['featured-pairings'], $columns, $featured );
		ob_start();
		require dirname( __DIR__, 2 ) . '/templates/compatibility/hub.php';
		return (string) ob_get_clean();
	}

	/**
	 * Buyer questions shared by the parent matrix and its FAQPage.
	 *
	 * @return list<array{question:string,answer:string}>
	 */
	public static function faqs(): array {
		return array(
			array(
				'question' => __( 'Has the manufacturer approved this battery for my inverter?', 'linker-commerce' ),
				'answer'   => __( 'Find the exact inverter and battery models in the table and check their release status. Open the cited manufacturer document to check the permitted module count and any firmware or controller requirements.', 'linker-commerce' ),
			),
			array(
				'question' => __( 'Which accessories should I include in my quotation request?', 'linker-commerce' ),
				'answer'   => __( 'Include the control modules listed for the battery stack. For metering, backup power or parallel operation, check the system requirements for the inverter to see which devices are included and which are supplied separately.', 'linker-commerce' ),
			),
			array(
				'question' => __( 'Which certificate can I give my grid operator?', 'linker-commerce' ),
				'answer'   => __( 'Look for the exact inverter model in the certificate table. If a certificate is listed, compare its standard and voltage level with the requirements at your grid connection point.', 'linker-commerce' ),
			),
			array(
				'question' => __( 'What do you need to quote an extension to an existing system?', 'linker-commerce' ),
				'answer'   => __( 'Send the inverter and battery model numbers, the number of installed modules and the additional capacity you need. Nameplate photos and the installed firmware version help us check the proposed extension against the manufacturer documentation.', 'linker-commerce' ),
			),
		);
	}

	/** Render the parent matrix questions in the same disclosure style as the brand pages. */
	private static function faq_section(): string {
		$html = '<section id="faq"><h2>' . esc_html__( 'Buyer Q&A', 'linker-commerce' ) . '</h2>';
		foreach ( self::faqs() as $faq ) {
			$html .= '<details class="lk-matrix-details"><summary>' . esc_html( $faq['question'] ) . '</summary><p>' . esc_html( $faq['answer'] ) . '</p></details>';
		}
		return $html . '</section>';
	}

	/**
	 * The exact non-released models, by battery series, inside this inverter series.
	 *
	 * @param array<string,array<string,array<string,bool>>> $groups Paired model names.
	 */
	private static function boundary_list( array $groups ): string {
		$html = '';
		ksort( $groups, SORT_NATURAL | SORT_FLAG_CASE );
		foreach ( $groups as $group => $models ) {
			$html .= '<details class="lk-matrix-details"><summary>' . esc_html( $group ) . '</summary><dl>';
			ksort( $models, SORT_NATURAL | SORT_FLAG_CASE );
			foreach ( $models as $name => $batteries ) {
				ksort( $batteries, SORT_NATURAL | SORT_FLAG_CASE );
				$html .= '<dt>' . esc_html( $name ) . '</dt><dd>' . esc_html( implode( ', ', array_keys( $batteries ) ) ) . '</dd>';
			}
			$html .= '</dl></details>';
		}
		return $html;
	}

	/**
	 * Native disclosure keeps every condition and cited document in the source.
	 *
	 * @param string $label Localized disclosure label.
	 * @param string $content Escaped declaration text or document links.
	 * @param string $css_class Component class.
	 */
	private static function drawer( string $label, string $content, string $css_class ): string {
		return '<details class="lk-drawer ' . esc_attr( $css_class ) . '"><summary><span class="lk-cond-preview">' . esc_html( $label ) . '</span><span class="lk-cond-more" aria-hidden="true">+</span></summary><div class="lk-drawer-body lk-cond-full">' . $content . '</div></details>';
	}

	/**
	 * Display the manufacturer's series name once.
	 *
	 * @param string $brand Manufacturer.
	 * @param string $series Series or model name from Woo.
	 */
	private static function series_label( string $brand, string $series ): string {
		$brand  = trim( $brand );
		$series = trim( $series );
		if ( '' === $series ) {
			return $brand;
		}
		if ( '' === $brand || 0 === strcasecmp( $brand, $series ) || 0 === strncasecmp( $series, $brand . ' ', strlen( $brand ) + 1 ) ) {
			return $series;
		}
		return $brand . ' ' . $series;
	}

	/** Planning and contact destinations, including when the reference is unavailable. */
	private static function destinations(): string {
		$lang = str_starts_with( ProductLanguage::locale(), 'de' ) ? 'de' : 'en';
		$html = ExternalAuthorityProof::middleman_stage( $lang, true ) . '<footer class="lk-matrix-handoff">' . DirectInquiryLink::handoff( 'compatibility' );
		foreach ( array(
			'faq-download' => __( 'FAQ and documents', 'linker-commerce' ),
		) as $slug => $label ) {
			$url = PageUrls::translated( $slug );
			if ( '' !== $url ) {
				$html .= '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
			}
		}
		return $html . '</footer>' . ComplianceHubPage::links( ProductLanguage::locale() );
	}

	/**
	 * Published product permalink and model.
	 *
	 * @param array<string,mixed> $product Localized public model.
	 */
	private static function product_link( array $product ): string {
		return '<span class="lk-compat-product">' . self::thumbnail( $product['thumb_url'], 36, (string) $product['name'] )
			. '<a class="lk-model-card-link" href="' . esc_url( $product['url'] ) . '">' . esc_html( $product['name'] ) . '</a></span>';
	}

	/**
	 * Woo thumbnail beside the single named product link.
	 *
	 * @param string $url  Resolved attachment URL.
	 * @param int    $size Square display size in pixels.
	 * @param string $alt  Alternative text naming what the thumbnail shows.
	 */
	public static function thumbnail( string $url, int $size, string $alt ): string {
		return '' === $url ? '' : '<span class="lk-compat-thumb"><img src="' . esc_url( $url ) . '" alt="' . esc_attr( $alt ) . '" loading="lazy" decoding="async" width="' . $size . '" height="' . $size . '"></span>';
	}

	/**
	 * Quantities and manufacturer conditions applying to the declaration.
	 *
	 * @param array<string,mixed>            $row Manufacturer declaration.
	 * @param array<int,array<string,mixed>> $products Sales models.
	 */
	private static function conditions( array $row, array $products ): string {
		$lines = array();
		$basis = array(
			'stack'  => __( 'per stack', 'linker-commerce' ),
			'system' => __( 'per system', 'linker-commerce' ),
			'unit'   => __( 'per unit', 'linker-commerce' ),
		);
		foreach ( $row['accessories'] as $part ) {
			$lines[] = self::product_link( $products[ $part['product_id'] ] ) . ' × ' . (int) $part['quantity'] . ' ' . esc_html( $basis[ $part['per'] ] );
		}
		if ( isset( $row['modules'] ) ) {
			/* translators: 1 and 2: minimum and maximum number of battery modules. */
			$lines[] = sprintf( esc_html__( '%1$d–%2$d battery modules', 'linker-commerce' ), $row['modules']['min'], $row['modules']['max'] );
		}
		foreach ( $row['conditions'] as $condition ) {
			$lines[] = esc_html( ProductLanguage::apply_terms( $condition[ ProductLanguage::locale() ] ) );
		}
		$content = implode( '<br>', $lines );
		if ( mb_strlen( wp_strip_all_tags( $content ) ) <= 90 ) {
			return $content;
		}
		$preview = wp_strip_all_tags( $lines[0] );
		$label   = mb_strlen( $preview ) <= 64 ? $preview : __( 'Accessory and conditions', 'linker-commerce' );
		return self::drawer( $label, $content, 'lk-matrix-cond' );
	}

	/**
	 * Link each statement to its cited file and page.
	 *
	 * @param array<int,array<string,mixed>>     $sources Document URLs and optional cited page.
	 * @param array<string,array<string,string>> $documents Public documents keyed by local path.
	 */
	private static function sources( array $sources, array $documents ): string {
		$html = '';
		foreach ( $sources as $source ) {
			$doc = $documents[ (string) wp_parse_url( $source['url'], PHP_URL_PATH ) ] ?? null;
			if ( ! $doc ) {
				continue;
			}
			$url  = $doc['url'];
			$name = $doc['name'];
			if ( isset( $source['page'] ) ) {
				$url .= '#page=' . (int) $source['page'];
				/* translators: %d: PDF page number. */
				$name .= ', ' . sprintf( __( 'p. %d', 'linker-commerce' ), $source['page'] );
			}
			$html .= '<a class="lk-matrix-source" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $name ) . '</a>';
		}
		return $html;
	}

	/**
	 * Semantic comparison with a scrollable table on narrow screens.
	 *
	 * @param string                  $title Section title.
	 * @param array<int,string>       $columns Column headings.
	 * @param array<int,list<string>> $rows Escaped display cells.
	 */
	private static function table( string $title, array $columns, array $rows ): string {
		$html = '<div class="lk-matrix-table-wrap" role="region" tabindex="0" aria-label="' . esc_attr( $title ) . '"><table><thead><tr>';
		foreach ( $columns as $column ) {
			$html .= '<th scope="col">' . esc_html( $column ) . '</th>';
		}
		$html .= '</tr></thead><tbody>';
		usort( $rows, static fn ( $a, $b ) => strnatcasecmp( wp_strip_all_tags( $a[0] . ' ' . $a[1] ), wp_strip_all_tags( $b[0] . ' ' . $b[1] ) ) );
		foreach ( $rows as $row ) {
			$html .= '<tr>';
			foreach ( $row as $index => $cell ) {
				$tag   = 0 === $index ? 'th' : 'td';
				$html .= '<' . $tag . ( 0 === $index ? ' scope="row"' : '' ) . ' data-label="' . esc_attr( $columns[ $index ] ) . '"><div class="lk-matrix-cell-value">' . $cell . '</div></' . $tag . '>';
			}
			$html .= '</tr>';
		}
		return $html . '</tbody></table></div>';
	}
}

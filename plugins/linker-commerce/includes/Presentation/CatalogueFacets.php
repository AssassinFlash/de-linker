<?php
/**
 * Category navigation, current filters and canonical URLs for the catalogue.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use Linker\Commerce\Storefront\ProductFilters;
use WP_Term;

/** Category navigation, current filters and canonical URLs for the catalogue. */
final class CatalogueFacets {

	/**
	 * The rows the rail's Category section prints inside a group's expansion
	 * although the term is not one of that group's children, keyed by the
	 * group's English slug.
	 *
	 * The live rail expands Commercial Storage with three rows — Inverters,
	 * All-in-One Systems, Battery Systems — on the category itself and on
	 * every page of its branch (the captures of the live pages of
	 * 2026-10-13, `cat-aio-en-1440-live.png` and `cat-aio-de-1440-live.png`:
	 * Inverters / All-in-One Systems / Battery Systems under Commercial
	 * Storage, German Wechselrichter / All-in-One-Systeme / Batteriesysteme
	 * under Gewerbespeicher; the same three on the live Commercial Storage
	 * page, `cat-cstorage-en-1440-live.png`). Two of the three are the
	 * group's children in the data this build carries; Inverters is not —
	 * its term is flat at the top level, and /product-category/inverters/ is
	 * the address the products and the retired shelf slugs are served to, so
	 * the term tree stays as it is and the row is built here, in the
	 * navigation's own markup, as a second link to that term: the English
	 * one on the English page, the term's German twin (Wechselrichter) on
	 * the German one, the anchoring the crumb's name reads too.
	 *
	 * @var array<string, list<string>>
	 */
	private const RAIL_GROUP_ROWS = array( 'commercial-storage' => array( 'inverters' ) );

	/**
	 * Use the current request's catalogue data.
	 *
	 * @param ProductFilters $filters The catalogue facet data.
	 */
	public function __construct( private readonly ProductFilters $filters ) {}

	/**
	 * The filter rail: category links, the facet sections, the two power and
	 * energy range forms, the configurator help and the Clear / Show actions.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function products_filters( $atts = array() ): string {
		unset( $atts );
		$queried    = get_queried_object();
		$is_term    = $queried instanceof WP_Term;
		$selected   = $this->filters->requested();
		$archive    = $this->filters->archive_product_ids();
		$facets     = $this->filters->facet_counts( $archive, $selected );
		$ranges     = $this->filters->range_folds( $archive );
		$applied    = $this->filters->applied_count( $is_term, $selected );
		$base_url   = $this->filters_reset_url();
		$has_facets = \count( \array_diff_key( $selected, array( 'q' => '' ) ) ) > 0;

		$html  = '<button type="button" class="product-filter-close" id="product-filter-close" aria-label="' . esc_attr__( 'Close filters', 'linker-commerce' ) . '">&times;</button>';
		$html .= '<details class="rail-fold" open>';
		// The rail-fold's summary is the live rail's own element, hidden there
		// as here (`#linker-products .rail-summary { display: none; }` in
		// storefront.css, outside any media query): the live shop and archive
		// markup both print this summary and neither shows it, the visible
		// line reading just "Filters". It carries the rail's applied
		// arithmetic — one for the category the visitor is on, one per
		// selected facet — which is the same number the narrow viewports'
		// "Filters · n" badge prints (products_actions()). The count is not
		// visible on the desktop rail; its visible symptom there is the Reset
		// link below.
		$html .= '<summary class="rail-summary"><span>' . ( $has_facets || ! $is_term
			? esc_html__( 'Filters', 'linker-commerce' )
			: esc_html( sprintf( /* translators: %d: number of selected filters. */ __( 'Filters (%d)', 'linker-commerce' ), $applied ) ) )
			. '</span><span class="rail-summary-mark" aria-hidden="true"></span></summary>';
		$html .= '<div class="rail-body">';
		// The visible header, and the row the filtered rail shows its Reset on:
		// the live filtered shelves read "Filters … Reset" at the rail's left
		// edge with the applied chips on the same line in the grid column
		// (the 2026-10-14 shelf captures; the recheck's family-10 "no Reset"
		// finding). Without a facet there is no Reset to offer.
		$html .= '<div class="rail-head"><span class="rail-head-label">' . esc_html__( 'Filters', 'linker-commerce' ) . '</span>'
			. ( $has_facets ? '<a class="rail-reset" href="' . esc_url( $base_url ) . '">' . esc_html__( 'Reset', 'linker-commerce' ) . '</a>' : '' )
			. '</div>';

		$categories = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => true,
				'parent'     => 0,
				'exclude'    => array( (int) get_option( 'default_product_cat' ) ),
			)
		);
		if ( \is_array( $categories ) && array() !== $categories ) {
			$html .= '<details class="filter-section fgroup rail-nav" open>';
			$html .= '<summary class="filter-title">' . esc_html__( 'Category', 'linker-commerce' ) . '</summary>';
			$html .= '<div class="filter-options">';
			// The live rail marks the shelf the visitor is on: on the shop page
			// the "All products" row carries aria-current="page" and the copied
			// live rule `#linker-products .family-link[aria-current="page"]`
			// lifts it to 600; on a category page it stays plain (measured
			// 2026-10-12: live "All products" aria-current=page fw 600 on
			// /products/ and /de/produkte/, absent on the archives — t16 showed
			// 400 everywhere because the attribute was never printed).
			$html .= '<a class="family-link"' . ( $is_term ? '' : ' aria-current="page"' ) . ' href="' . esc_url( (string) wc_get_page_permalink( 'shop' ) ) . '"><span>' . esc_html__( 'All products', 'linker-commerce' ) . '</span></a>';
			// The branch's ancestor ids, read once for the whole section
			// (each row asks whether it is on the queried term's line).
			$branch_ids = $is_term
				? array_map( static fn( WP_Term $term ): int => (int) $term->term_id, $this->term_ancestors( $queried ) )
				: array();
			foreach ( $categories as $category ) {
				$html .= $this->category_nav_row( $category, $is_term ? $queried : null, $branch_ids );
			}
			$html .= '</div></details>';
		}

		$facet_titles = array(
			'application' => __( 'Application', 'linker-commerce' ),
			'brand'       => __( 'Brand', 'linker-commerce' ),
			'phase'       => __( 'Phase', 'linker-commerce' ),
			'power'       => __( 'Power', 'linker-commerce' ),
		);
		foreach ( $facet_titles as $facet => $facet_title ) {
			if ( empty( $facets[ $facet ] ) ) {
				continue;
			}
			$html .= '<details class="filter-section fgroup' . ( 'power' === $facet ? ' rail-pills' : '' ) . '" open>';
			$html .= '<summary class="filter-title">' . esc_html( $facet_title ) . '</summary>';
			$html .= '<div class="filter-options">';
			foreach ( $facets[ $facet ] as $value => $option ) {
				if ( $option['count'] > 0 ) {
					$active = isset( $selected[ $facet ] ) && in_array( (string) $value, explode( ',', (string) $selected[ $facet ] ), true );
					$html  .= '<a class="filter-option' . ( $active ? ' active' : '' ) . '" href="' . esc_url( $this->filter_url( $facet, (string) $value ) ) . '" rel="nofollow">';
					$html  .= '<span class="filter-checkbox-wrap"><span class="filter-checkbox"></span><span>' . esc_html( $option['label'] ) . '</span></span>';
					$html  .= '<span class="filter-count">' . esc_html( (string) $option['count'] ) . '</span></a>';
				} else {
					$html .= '<span class="filter-option is-disabled" aria-disabled="true">';
					$html .= '<span class="filter-checkbox-wrap"><span class="filter-checkbox"></span><span>' . esc_html( $option['label'] ) . '</span></span>';
					$html .= '<span class="filter-count">0</span></span>';
				}
			}
			$html .= '</div></details>';
		}

		if ( $ranges['has_power'] > 0 ) {
			$html .= $this->range_form( __( 'AC power', 'linker-commerce' ), 'kw', __( 'Minimum AC power in kilowatts', 'linker-commerce' ), __( 'Maximum AC power in kilowatts', 'linker-commerce' ), 'kW', $selected );
		}
		if ( $ranges['has_energy'] > 0 ) {
			$html .= $this->range_form( __( 'Usable energy', 'linker-commerce' ), 'kwh', __( 'Minimum usable energy in kilowatt hours', 'linker-commerce' ), __( 'Maximum usable energy in kilowatt hours', 'linker-commerce' ), 'kWh', $selected );
		}

		$html .= '</div></details>';
		// The live page's sidebar tool card, at the same place (after the
		// filter folds, before the actions), with the review's copy for the
		// renamed tool (docs/acceptance/2026-10-10/12/copy-review.md).
		$configurator = CatalogueLinks::configurator_page_url();
		if ( '' !== $configurator ) {
			$html .= '<div class="rail-help">'
				. '<b>' . esc_html__( 'Plan with the Solution Configurator', 'linker-commerce' ) . '</b>'
				. '<p>' . esc_html__( 'Configure a storage system from your site data; the result is a solution draft you can send as an inquiry.', 'linker-commerce' ) . '</p>'
				. '<a class="rail-help-btn" href="' . esc_url( $configurator ) . '">' . esc_html__( 'Open the Solution Configurator', 'linker-commerce' ) . '</a>'
				. ContactChannels::link( __( 'Ask via WhatsApp →', 'linker-commerce' ) )
				. '</div>';
		}
		$html .= '<div class="product-filter-actions">';
		$html .= '<a href="' . esc_url( $base_url ) . '">' . esc_html__( 'Clear', 'linker-commerce' ) . '</a>';
		$html .= '<button type="button" id="product-filter-apply">' . esc_html__( 'Show products', 'linker-commerce' ) . '</button>';
		$html .= '</div>';
		return $html;
	}

	/**
	 * A min–max range form: one GET navigation that keeps the other facets.
	 *
	 * @param string                      $title      Section title.
	 * @param string                      $prefix     Parameter prefix (kw, kwh).
	 * @param string                      $min_label  Min input aria-label.
	 * @param string                      $max_label  Max input aria-label.
	 * @param string                      $unit       Unit shown after the inputs.
	 * @param array<string, string|float> $selected   The request's selections.
	 */
	private function range_form( string $title, string $prefix, string $min_label, string $max_label, string $unit, array $selected ): string {
		$html             = '<details class="filter-section fgroup" open>';
		$html            .= '<summary class="filter-title">' . esc_html( $title ) . '</summary>';
		$html            .= '<div class="filter-options"><form class="frange" method="get" action="' . esc_url( $this->archive_root_url() ) . '">';
		$selected['sort'] = $this->filters->requested_sort();
		foreach ( $selected as $key => $value ) {
			if ( "{$prefix}_min" === $key || "{$prefix}_max" === $key ) {
				continue;
			}
			$html .= '<input type="hidden" name="' . esc_attr( (string) $key ) . '" value="' . esc_attr( (string) $value ) . '" />';
		}
		$html .= '<span class="frange-row">';
		$html .= '<input type="number" name="' . esc_attr( $prefix ) . '_min" inputmode="decimal" step="0.1" min="0" placeholder="min" value="' . esc_attr( (string) ( $selected[ "{$prefix}_min" ] ?? '' ) ) . '" aria-label="' . esc_attr( $min_label ) . '" /><i>&ndash;</i>';
		$html .= '<input type="number" name="' . esc_attr( $prefix ) . '_max" inputmode="decimal" step="0.1" min="0" placeholder="max" value="' . esc_attr( (string) ( $selected[ "{$prefix}_max" ] ?? '' ) ) . '" aria-label="' . esc_attr( $max_label ) . '" /><b>' . esc_html( $unit ) . '</b>';
		$html .= '<button type="submit" class="frange-go">' . esc_html__( 'Set', 'linker-commerce' ) . '</button>';
		$html .= '</span></form></div></details>';
		return $html;
	}

	/**
	 * A filter link: the current request's address with one facet set.
	 *
	 * @param string $facet The facet's query parameter.
	 * @param string $value The facet's value.
	 */
	private function filter_url( string $facet, string $value ): string {
		return (string) add_query_arg( $facet, rawurlencode( $value ), $this->archive_base_url() );
	}

	/**
	 * The result strip's sort select: the catalogue's own orders, the request's
	 * other facets kept as hidden inputs.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function products_sort( $atts = array() ): string {
		unset( $atts );
		$selected = $this->filters->requested();
		$sort     = $this->filters->requested_sort();
		$labels   = array(
			'recommended' => __( 'Recommended', 'linker-commerce' ),
			'newest'      => __( 'Newest first', 'linker-commerce' ),
			'name'        => __( 'Name A-Z', 'linker-commerce' ),
			'power-desc'  => __( 'Power high-low', 'linker-commerce' ),
			'power-asc'   => __( 'Power low-high', 'linker-commerce' ),
		);
		$html     = '<form class="wbsort woocommerce-ordering" method="get" action="' . esc_url( $this->archive_root_url() ) . '">';
		foreach ( $selected as $key => $value ) {
			$html .= '<input type="hidden" name="' . esc_attr( (string) $key ) . '" value="' . esc_attr( (string) $value ) . '" />';
		}
		$html .= '<select class="select-dropdown" id="sort-select" name="sort" aria-label="' . esc_attr__( 'Sort products', 'linker-commerce' ) . '">';
		foreach ( $labels as $value => $label ) {
			$html .= '<option value="' . esc_attr( $value ) . '"' . selected( $sort, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		$html .= '</select></form>';
		return $html;
	}

	/**
	 * The empty answer names the active search and filters, only when the
	 * archive's query has no products. Reading the loop does not advance it.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function products_empty( $atts = array() ): string {
		unset( $atts );
		if ( have_posts() ) {
			return '';
		}
		$selected = $this->filters->requested();
		$search   = isset( $selected['q'] );
		$facets   = array() !== \array_diff_key( $selected, array( 'q' => '' ) );
		if ( $search && $facets ) {
			$message = esc_html__( 'No products match your search and selected filters. Try another search term or change a filter.', 'linker-commerce' );
		} elseif ( $search ) {
			$message = esc_html__( 'No products match your search. Try another search term.', 'linker-commerce' );
		} elseif ( $facets ) {
			$message = esc_html__( 'No products match the selected filters. Try changing or clearing a filter.', 'linker-commerce' );
		} else {
			$message = esc_html__( 'No products are listed here.', 'linker-commerce' );
		}
		return '<div class="wb-empty"><p class="tv-empty-state">' . $message . '</p></div>';
	}

	/**
	 * The mobile actions bar: the Filters button with the applied count, the
	 * two tool entries and the AI entry — the live page's own
	 * `catalog-mobile-actions` (measured 2026-10-12 on the live shop and
	 * archives; the 2026-10-14 recheck found the deployed bar down to the
	 * one chip). The count's arithmetic is the rail's
	 * (ProductFilters::applied_count): the live bar reads "Filters · 0" on
	 * the shop, "Filters · 1" on a category, one more per selected facet.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function products_actions( $atts = array() ): string {
		unset( $atts );
		$queried = get_queried_object();
		$is_term = $queried instanceof WP_Term;
		$applied = $this->filters->applied_count( $is_term, $this->filters->requested() );
		$html    = '<nav class="product-mobile-actions" aria-label="' . esc_attr__( 'Product actions', 'linker-commerce' ) . '">';
		$html   .= '<button type="button" id="product-filter-open" aria-controls="sidebar-filters" aria-expanded="false"><span>' . esc_html__( 'Filters', 'linker-commerce' ) . '</span> &middot; <span data-linker-applied-filter-count>' . esc_html( (string) $applied ) . '</span></button>';
		$html   .= do_shortcode( '[linker_genie_chips page_type="category"]' );
		return $html . '</nav>';
	}

	/**
	 * The results strip's applied-filter chips, the live page's own
	 * `.wbc` content: one pill per selected facet that removes it, and the
	 * "Clear all" link (measured 2026-10-12 on the live shop filtered by
	 * GoodWe: a "GoodWe ×" pill and "Clear all"; recheck 2026-10-14 found
	 * the deployed strip empty). The search term stays in the search box,
	 * not a chip.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function products_chips( $atts = array() ): string {
		unset( $atts );
		$selected = \array_diff_key( $this->filters->requested(), array( 'q' => '' ) );
		if ( array() === $selected ) {
			return '';
		}
		$labels     = $this->selection_labels( isset( $selected['brand'] ) );
		$html       = '';
		$range_keys = array(
			'kw'  => array( __( 'AC power', 'linker-commerce' ), __( 'kW', 'linker-commerce' ), 'kw_min', 'kw_max' ),
			'kwh' => array( __( 'Usable energy', 'linker-commerce' ), __( 'kWh', 'linker-commerce' ), 'kwh_min', 'kwh_max' ),
		);
		foreach ( array( 'application', 'brand', 'phase', 'power' ) as $facet ) {
			if ( ! isset( $selected[ $facet ] ) ) {
				continue;
			}
			$value = (string) $selected[ $facet ];
			if ( str_contains( $value, ',' ) ) {
				$labels[ $facet ][ $value ] = implode( ', ', array_map( static fn( string $item ): string => $labels[ $facet ][ $item ] ?? $item, explode( ',', $value ) ) );
			}
			$html .= '<a class="wbchip" href="' . esc_url( $this->facet_remove_url( $facet ) ) . '" rel="nofollow">' . esc_html( $labels[ $facet ][ $value ] ?? ( 'brand' === $facet ? __( 'Brand', 'linker-commerce' ) : $value ) ) . ' <span aria-hidden="true">&times;</span></a>';
		}
		foreach ( $range_keys as $range ) {
			list( $title, $unit, $min_key, $max_key ) = $range;
			if ( ! isset( $selected[ $min_key ] ) && ! isset( $selected[ $max_key ] ) ) {
				continue;
			}
			$min   = isset( $selected[ $min_key ] ) ? self::trim_number( (float) $selected[ $min_key ] ) : '';
			$max   = isset( $selected[ $max_key ] ) ? self::trim_number( (float) $selected[ $max_key ] ) : '';
			$label = $title . ' ' . $min . '&ndash;' . $max . ' ' . $unit;
			$html .= '<a class="wbchip" href="' . esc_url( $this->facet_remove_url( $min_key, $max_key ) ) . '" rel="nofollow">' . wp_kses_post( $label ) . ' <span aria-hidden="true">&times;</span></a>';
		}
		$html .= '<a class="wbclear" href="' . esc_url( $this->filters_reset_url() ) . '" rel="nofollow">' . esc_html__( 'Clear all', 'linker-commerce' ) . '</a>';
		return $html;
	}

	/**
	 * The facet values' printed labels, for the chips: the rail's own words
	 * (the facet data owns them), plus the brands' term names.
	 *
	 * @param bool $has_brand The request includes a brand filter.
	 * @return array<string, array<int|string, string>> Labels by facet and value. The phase values are
	 *                                                   PHP's numeric strings: '3' lives under the int key 3,
	 *                                                   and lookups by either spelling reach it.
	 */
	private function selection_labels( bool $has_brand ): array {
		$labels = $this->filters->value_labels();
		if ( ! $has_brand ) {
			return $labels;
		}
		$ids = $this->filters->archive_product_ids();
		if ( array() === $ids ) {
			return $labels;
		}
		$brands = get_terms(
			array(
				'taxonomy'   => 'pa_brand',
				'object_ids' => $ids,
				'hide_empty' => false,
			)
		);
		foreach ( \is_array( $brands ) ? $brands : array() as $brand ) {
			$labels['brand'][ $brand->slug ] = $brand->name;
		}
		return $labels;
	}

	/**
	 * A number without trailing zeros, for a range chip's bound.
	 *
	 * @param float $value The bound.
	 */
	private static function trim_number( float $value ): string {
		$printed = (string) round( $value, 2 );
		return str_contains( $printed, '.' ) ? rtrim( rtrim( $printed, '0' ), '.' ) : $printed;
	}

	/**
	 * Native archive root with one facet (or both range bounds) removed.
	 * Other validated selections and sort remain; a changed set starts on page one.
	 *
	 * @param string ...$facets The query parameters to drop.
	 */
	private function facet_remove_url( string ...$facets ): string {
		return (string) remove_query_arg( $facets, $this->archive_base_url() );
	}

	/**
	 * The category's name in the request's language: the queried term's own
	 * name (the German term on a German archive), never the English twin's.
	 * Polylang hands the request the term of its language (owner ruling
	 * 2026-10-17: a German page is German-only; ticket #264 H5).
	 *
	 * @param WP_Term $term The queried category or one of its ancestors.
	 */
	public function category_crumb_name( WP_Term $term ): string {
		// Term names are stored HTML-encoded ("Energiezähler &amp; Stromwandler");
		// uppercasing the entity would print "&AMP;", so decode first and let
		// esc_html() encode the clean name once.
		return \html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * A term's English side: the twin the language layer links in the site's
	 * canonical language, the term itself where none runs.
	 *
	 * @param WP_Term $term The term.
	 */
	private function english_term( WP_Term $term ): WP_Term {
		if ( \function_exists( 'pll_get_term' ) ) {
			$english = (int) pll_get_term( (int) $term->term_id, 'en' );
			if ( $english > 0 ) {
				$source = get_term( $english, 'product_cat' );
				if ( $source instanceof WP_Term ) {
					return $source;
				}
			}
		}
		return $term;
	}

	/**
	 * The address of the current catalogue view without its page number.
	 */
	private function archive_root_url(): string {
		$queried = get_queried_object();
		return $queried instanceof \WP_Term ? $this->term_link( $queried ) : (string) wc_get_page_permalink( 'shop' );
	}

	/** Native root with the request's validated selection and order. */
	public function archive_base_url(): string {
		return $this->archive_url( $this->selection_parameters() );
	}

	/** Reset the facets while keeping the search, sort and current archive. */
	private function filters_reset_url(): string {
		$kept = \array_intersect_key(
			$this->selection_parameters(),
			array(
				'q'    => '',
				'sort' => '',
			)
		);
		return $this->archive_url( $kept );
	}

	/**
	 * The current native archive with validated selection parameters.
	 *
	 * @param array<string, string|float> $parameters Selection to carry.
	 */
	private function archive_url( array $parameters ): string {
		$encoded = array_map( static fn( $value ): string => rawurlencode( (string) $value ), $parameters );
		return (string) add_query_arg( $encoded, $this->archive_root_url() );
	}

	/**
	 * Selection is shared by links and GET forms; a change starts at page one.
	 *
	 * @return array<string, string|float> Validated facets, search and sort.
	 */
	public function selection_parameters(): array {
		$selected = $this->filters->requested();
		$sort     = $this->filters->requested_sort();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Native catalog ordering is a public GET selection.
		if ( isset( $_GET['orderby'] ) && is_string( $_GET['orderby'] ) ) {
			$selected['orderby'] = sanitize_key( wp_unslash( $_GET['orderby'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		if ( 'recommended' !== $sort ) {
			$selected['sort'] = $sort;
		}
		return $selected;
	}

	/**
	 * A term's link, '' when WordPress refuses it.
	 *
	 * @param WP_Term $term The term.
	 */
	public function term_link( WP_Term $term ): string {
		$link = get_term_link( $term );
		return is_wp_error( $link ) ? '' : $link;
	}

	/**
	 * The category's ancestors, nearest parent first, as the crumb walks
	 * them: the term's parent chain up to the top level.
	 *
	 * @param WP_Term $term The category.
	 * @return list<WP_Term> The ancestors, top level last.
	 */
	public function term_ancestors( WP_Term $term ): array {
		$ancestors = array();
		$parent_id = (int) $term->parent;
		$guard     = 0;
		while ( $parent_id > 0 && $guard < 10 ) {
			$parent = get_term( $parent_id, 'product_cat' );
			// A refused id answers a WP_Error, which is no WP_Term.
			if ( ! $parent instanceof WP_Term ) {
				break;
			}
			$ancestors[] = $parent;
			$parent_id   = (int) $parent->parent;
			++$guard;
		}
		return array_reverse( $ancestors );
	}

	/**
	 * One row of the rail's Category section, with the reference rail's own
	 * nesting: on a category page the branch the visitor is in expands — the
	 * group's own rows first (RAIL_GROUP_ROWS), then the children the term
	 * tree holds, the children indented under the group.
	 *
	 * Rows and indentation are the reference captures of 2026-10-13: the
	 * all-in-one page prints Inverters / All-in-One Systems / Battery
	 * Systems under Commercial Storage, the accessories page Meters &
	 * Current Transformers / Backup Power under Accessories, each child
	 * indented (measured 2026-10-12; `cat-aio-en-1440-live.png`,
	 * `cat-aio-de-1440-live.png`, `cat-cstorage-en-1440-live.png`). The
	 * deployed tree carries no such nesting — the recheck of 2026-10-14
	 * found its rail a flat list there, the nested rows and the crumb's
	 * parent segment gone (docs/debt/ADJUDICATION-2026-10-14.md, the
	 * Category EN recheck row, still `reproduced`). This expansion restores
	 * the reference's composition, not the deployed tree's.
	 *
	 * @param WP_Term      $category   The top-level category of this row.
	 * @param WP_Term|null $current    The category on display, null on the shop.
	 * @param array<int>   $branch_ids The queried category's ancestor ids, its own line in the section.
	 */
	private function category_nav_row( WP_Term $category, ?WP_Term $current, array $branch_ids = array() ): string {
		$row = $this->category_nav_link( $category, null !== $current && $current->term_id === $category->term_id );
		// The branch expands for the category on display, for its children's
		// parent and for its ancestors (a deep child keeps its whole line
		// open); the caller reads the ancestor ids once for the section.
		$expand = null !== $current
			&& ( $current->term_id === $category->term_id || $current->parent === $category->term_id || \in_array( (int) $category->term_id, $branch_ids, true ) );
		if ( ! $expand ) {
			return $row;
		}
		$children = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => true,
				'parent'     => (int) $category->term_id,
			)
		);
		if ( ! \is_array( $children ) ) {
			return $row;
		}
		foreach ( $this->group_rows( $category, $children ) as $own ) {
			$row .= $this->category_nav_link( $own, $current->term_id === $own->term_id, 'family-link--child' );
		}
		foreach ( $children as $child ) {
			$row .= $this->category_nav_link( $child, $current->term_id === $child->term_id, 'family-link--child' );
		}
		return $row;
	}

	/**
	 * The rows a group's expansion carries above the children the term tree
	 * holds, in the order the live rail prints them.
	 *
	 * The map is a display addition, so a term the tree has since made a
	 * child keeps its one row: a row the children already carry is left out.
	 *
	 * @param WP_Term             $group    The group whose expansion is being built.
	 * @param array<int, WP_Term> $children The children the expansion carries.
	 * @return list<WP_Term> The group's own rows; empty for every group but the one the map names.
	 */
	private function group_rows( WP_Term $group, array $children ): array {
		$slugs = self::RAIL_GROUP_ROWS[ $this->english_term( $group )->slug ] ?? array();
		if ( array() === $slugs ) {
			return array();
		}
		$taken = array_map( static fn( WP_Term $child ): int => (int) $child->term_id, $children );
		$rows  = array();
		foreach ( $slugs as $slug ) {
			$term = $this->localized_category( $slug );
			if ( ! $term instanceof WP_Term || \in_array( (int) $term->term_id, $taken, true ) ) {
				continue;
			}
			$rows[] = $term;
		}
		return $rows;
	}

	/**
	 * A product category by its English slug, as the language on display
	 * shows it; null when the catalogue holds no such term.
	 *
	 * The lookup is anchored on the canonical side where the site runs a
	 * language layer — its `lang` argument narrows it, the scoping the
	 * redirects' own term reads use — and the twin that answers is the one
	 * the page prints.
	 *
	 * @param string $slug The term's English slug.
	 */
	public function localized_category( string $slug ): ?WP_Term {
		$args = array(
			'taxonomy'   => 'product_cat',
			'slug'       => $slug,
			'hide_empty' => true,
			'number'     => 1,
		);
		if ( \function_exists( 'pll_languages_list' ) ) {
			$args['lang'] = 'en';
		}
		$terms = get_terms( $args );
		if ( ! \is_array( $terms ) || array() === $terms ) {
			return null;
		}
		// A non-empty term answer carries terms; the read matches the
		// redirects' own lookup.
		$term = reset( $terms );
		if ( \function_exists( 'pll_get_term' ) ) {
			$twin = (int) pll_get_term( (int) $term->term_id );
			if ( $twin > 0 ) {
				$localized = get_term( $twin, 'product_cat' );
				if ( $localized instanceof WP_Term ) {
					return $localized;
				}
			}
		}
		return $term;
	}

	/**
	 * One link of the Category section.
	 *
	 * @param WP_Term $term    The category.
	 * @param bool    $current Whether it is the category on display.
	 * @param string  $variant Extra class (the child rows indent).
	 */
	private function category_nav_link( WP_Term $term, bool $current, string $variant = '' ): string {
		return '<a class="family-link' . ( '' !== $variant ? ' ' . $variant : '' ) . ( $current ? ' is-current' : '' ) . '" href="' . esc_url( $this->term_link( $term ) ) . '"' . ( $current ? ' aria-current="page"' : '' ) . '><span>' . esc_html( $term->name ) . '</span></a>';
	}
}

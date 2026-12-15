<?php
/**
 * Register catalogue and product blocks and share the same family page with archive readers.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use Linker\Commerce\Products\ProductLanguage;
use Linker\Commerce\Products\ToolkitRegistry;
use Linker\Commerce\Settings\Options;
use Linker\Commerce\Storefront\ArchiveHubs;
use Linker\Commerce\Storefront\BrandCompatibilityProfiles;
use Linker\Commerce\Storefront\CanonicalProductFamilies;
use Linker\Commerce\Storefront\ComplianceHubs;
use Linker\Commerce\Storefront\GuideEquipmentMesh;
use Linker\Commerce\Storefront\ProductFilters;
use Linker\Commerce\Storefront\ProductView;
use Linker\Commerce\Storefront\SolutionProducts;
use WC_Product;
use WP_Term;

/** Register catalogue and product blocks and share the same family page with archive readers. */
final class ProductShortcodes {

	/**
	 * One request-local grouping and page for grid, result line and navigation.
	 *
	 * @var FamilyPage|null
	 */
	private ?FamilyPage $family_page = null;

	/** Public callbacks registered with WordPress.
	 *
	 * @var FamilyCards
	 */
	public readonly FamilyCards $cards;
	/** Archive facet callbacks and selection parameters.
	 *
	 * @var CatalogueFacets
	 */
	public readonly CatalogueFacets $facets;
	/** Published product identity and business actions.
	 *
	 * @var ProductSummary
	 */
	public readonly ProductSummary $summary;
	/** Gallery and features.
	 *
	 * @var ProductMedia
	 */
	public readonly ProductMedia $media;
	/** Evidence and technical attributes.
	 *
	 * @var ProductSpecifications
	 */
	public readonly ProductSpecifications $specs;
	/** Header navigation.
	 *
	 * @var CatalogueLinks
	 */
	public readonly CatalogueLinks $links;

	/**
	 * Share the product view and filter state across all callbacks.
	 *
	 * @param ProductFilters $filters The catalogue's facet data.
	 * @param ProductView    $views   Published product fields.
	 */
	public function __construct(
		private readonly ProductFilters $filters,
		private readonly ProductView $views
	) {
		$current       = new ActiveProduct( $views );
		$this->cards   = new FamilyCards( $views );
		$this->facets  = new CatalogueFacets( $filters );
		$this->summary = new ProductSummary( $current );
		$this->media   = new ProductMedia( $current );
		$this->specs   = new ProductSpecifications( $current );
		$this->links   = new CatalogueLinks();
	}

	/**
	 * Registers the shortcodes.
	 */
	public function register(): void {
		( new FamilyNavigation( $this->family_page( ... ), $this->facets->archive_base_url( ... ) ) )->register();
		add_shortcode( 'linker_archive_faqs', array( $this, 'archive_faqs' ) );
		add_shortcode( 'linker_archive_guides', array( $this, 'archive_guides' ) );
		add_shortcode( 'linker_products_head', array( $this, 'products_head' ) );
		add_shortcode( 'linker_products_filters', array( $this->facets, 'products_filters' ) );
		add_shortcode( 'linker_products_sort', array( $this->facets, 'products_sort' ) );
		add_shortcode( 'linker_products_empty', array( $this->facets, 'products_empty' ) );
		add_shortcode( 'linker_products_card', array( $this->cards, 'products_card' ) );
		add_shortcode( 'linker_products_families', array( $this, 'products_families' ) );
		add_shortcode( 'linker_products_actions', array( $this->facets, 'products_actions' ) );
		add_shortcode( 'linker_products_chips', array( $this->facets, 'products_chips' ) );
		add_shortcode( 'linker_header_utilities', array( $this->links, 'header_utilities' ) );
		add_shortcode( 'linker_language_switch', array( $this->links, 'language_switch' ) );
		add_shortcode( 'linker_products_family_count', array( $this, 'products_family_count' ) );
		add_shortcode( 'linker_products_family_pagination', array( $this, 'products_family_pagination' ) );
		add_shortcode( 'linker_products_equipment_index', array( $this, 'products_equipment_index' ) );
		add_shortcode( 'linker_products_contact', array( $this, 'products_contact' ) );
		add_shortcode( 'linker_pdp_brand_class', array( $this->summary, 'pdp_brand_class' ) );
		add_shortcode( 'linker_pdp_brand', array( $this->summary, 'pdp_brand' ) );
		add_shortcode( 'linker_archive_series_matrix', array( SeriesMatrix::class, 'archive' ) );
		add_shortcode( 'linker_pdp_family_cards', array( $this->cards, 'pdp_family_cards' ) );
		add_shortcode( 'linker_pdp_family', array( $this->cards, 'pdp_family' ) );
		add_shortcode( 'linker_solution_products', array( $this, 'solution_products' ) );
		add_shortcode( 'linker_pdp_model', array( $this->summary, 'pdp_model' ) );
		add_shortcode( 'linker_pdp_brand_logo', array( $this->summary, 'pdp_brand_logo' ) );
		add_shortcode( 'linker_pdp_designation', array( $this->summary, 'pdp_designation' ) );
		add_shortcode( 'linker_pdp_sku', array( $this->summary, 'pdp_sku' ) );
		add_shortcode( 'linker_pdp_price', array( $this->summary, 'pdp_price' ) );
		add_shortcode( 'linker_pdp_key_stats', array( $this->summary, 'pdp_key_stats' ) );
		add_shortcode( 'linker_pdp_availability', array( $this->summary, 'pdp_availability' ) );
		add_filter( 'woocommerce_loop_add_to_cart_args', array( $this, 'loop_cart_attributes' ), 10, 2 );
		add_shortcode( 'linker_pdp_cta', array( $this->summary, 'pdp_cta' ) );
		add_shortcode( 'linker_pdp_ask', array( $this->summary, 'pdp_ask' ) );
		add_shortcode( 'linker_pdp_tools', array( $this->summary, 'pdp_tools' ) );
		add_shortcode( 'linker_pdp_configurator', array( $this->summary, 'pdp_configurator' ) );
		add_shortcode( 'linker_pdp_project_choices', array( $this->summary, 'pdp_project_choices' ) );
		add_shortcode( 'linker_pdp_gallery_pair', array( $this->media, 'pdp_gallery_pair' ) );
		add_shortcode( 'linker_pdp_gallery_thumbs', array( $this->media, 'pdp_gallery_thumbs' ) );
		add_shortcode( 'linker_pdp_intro', array( $this->media, 'pdp_intro' ) );
		add_shortcode( 'linker_pdp_multimodal', array( $this->summary, 'pdp_multimodal' ) );
		add_shortcode( 'linker_pdp_grid_threshold', array( $this->media, 'pdp_grid_threshold' ) );
		add_shortcode( 'linker_pdp_benefits', array( $this->media, 'pdp_benefits' ) );
		add_shortcode( 'linker_pdp_customs_logistics', array( $this->specs, 'pdp_customs_logistics' ) );
		add_shortcode( 'linker_pdp_specs', array( $this->specs, 'pdp_specs' ) );
		add_shortcode( 'linker_pdp_scenes', array( $this->specs, 'pdp_scenes' ) );
		add_shortcode( 'linker_pdp_downloads', array( $this->specs, 'pdp_downloads' ) );
		add_shortcode( 'linker_pdp_pairings', array( $this->specs, 'pdp_pairings' ) );
		add_shortcode( 'linker_pdp_compatibility_check', array( $this->specs, 'pdp_compatibility_check' ) );
		add_shortcode( 'linker_pdp_disclosures', array( $this->media, 'pdp_disclosures' ) );
		add_shortcode( 'linker_pdp_faq_side', array( $this->media, 'pdp_faq_side' ) );
		add_shortcode( 'linker_pdp_features', array( $this->media, 'pdp_features' ) );
		add_filter(
			'wp_get_attachment_image_attributes',
			array( $this, 'related_image_attributes' ),
			10,
			3,
		);
	}

	/**
	 * Keep related-product actions out of the crawl graph.
	 *
	 * @param array<string,mixed> $args WooCommerce loop button arguments.
	 * @param \WC_Product         $product Product shown by the button.
	 * @return array<string,mixed>
	 */
	public function loop_cart_attributes( array $args, \WC_Product $product ): array {
		if ( str_contains( $product->add_to_cart_url(), 'add-to-cart=' ) ) {
			$args['attributes']['rel'] = 'nofollow';
		}
		return $args;
	}

	/**
	 * Give Woo's native related-product thumbnails one explicit source size.
	 *
	 * WordPress converts a named image size to a width/height array before
	 * `wp_calculate_image_sizes`, so that filter cannot distinguish
	 * `woocommerce_thumbnail`. The attributes filter still receives the requested
	 * name and runs after core has added lazy `auto, ...`, so replacing the
	 * attribute here is the native exact hook. Measured 2026-11-05, the same
	 * 305px card selected 300w on live and the original 1000w file locally;
	 * Woo's registered thumbnail width is 300px.
	 *
	 * @param array<string,string> $attr Image attributes.
	 * @param mixed                $attachment Image attachment post.
	 * @param string|int[]         $size Requested image size.
	 * @return array<string,string> Attributes with a stable Woo thumbnail size.
	 */
	public function related_image_attributes( array $attr, $attachment, $size ): array {
		if ( 'woocommerce_thumbnail' !== $size ) {
			return $attr;
		}
		$attr['sizes'] = '300px';
		if ( '' === trim( (string) ( $attr['alt'] ?? '' ) ) ) {
			global $product;
			$fallback = $product instanceof \WC_Product ? trim( wp_strip_all_tags( (string) $product->get_name() ) ) : '';
			if ( '' === $fallback && $attachment instanceof \WP_Post ) {
				$fallback = trim( wp_strip_all_tags( (string) $attachment->post_title ) );
			}
			if ( '' !== $fallback ) {
				$attr['alt'] = $fallback;
			}
		}
		return $attr;
	}

	/**
	 * The catalogue head: breadcrumb row, title and intro, the search box,
	 * the tool entries and the category scope pills. On the shop page the
	 * title says Products; on a category archive it is the category's name.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function products_head( $atts = array() ): string {
		unset( $atts );
		$queried  = get_queried_object();
		$is_term  = $queried instanceof WP_Term;
		$shop_url = (string) wc_get_page_permalink( 'shop' );
		$action   = $is_term ? $this->facets->term_link( $queried ) : $shop_url;
		$q        = (string) ( $this->filters->requested()['q'] ?? '' );

		$hub      = ArchiveHubs::for_term( $is_term ? $queried : null );
		$show_hub = null !== $hub && ArchiveHubs::is_first_page();
		$html     = '<div class="wb-head' . ( $show_hub ? ' wb-head--hub' : '' ) . '">';
		// The page's own crumb: "HOME / PRODUCTS" on the shop (the second
		// entry bold, not a link), "HOME / PRODUCTS / COMMERCIAL STORAGE /
		// ALL-IN-ONE SYSTEMS" on a nested category (every ancestor of the
		// term linked, the term itself bold), all words uppercase as the
		// live page printed them (measured 2026-10-12; the recheck of
		// 2026-10-14 found the parent segment missing on the deployed tree).
		// Since the 2026-10-17 ruling every German page is German-only: the
		// home link follows the request's language (the shared PageUrls door
		// #263 added) and the category names are the queried terms' own
		// (German) names, not their English twins. The last live German
		// archive read "STARTSEITE / PRODUKTE / INVERTERS" above its own
		// "Wechselrichter" heading; that copy is the defect, not the
		// reference.
		$html .= '<div class="wb-metarow sf-container"><span class="wbm-l"><a href="' . esc_url( PageUrls::home() ) . '">' . esc_html( self::upper( _x( 'Home', 'breadcrumb', 'linker-commerce' ) ) ) . '</a> / ';
		if ( $is_term ) {
			$html .= '<a href="' . esc_url( $shop_url ) . '">' . esc_html( self::upper( __( 'Products', 'linker-commerce' ) ) ) . '</a>';
			foreach ( $this->facets->term_ancestors( $queried ) as $ancestor ) {
				$html .= ' / <a href="' . esc_url( $this->facets->term_link( $ancestor ) ) . '">' . esc_html( self::upper( $this->facets->category_crumb_name( $ancestor ) ) ) . '</a>';
			}
			$html .= ' / <b>' . esc_html( self::upper( $this->facets->category_crumb_name( $queried ) ) ) . '</b>';
		} else {
			$html .= '<b>' . esc_html( self::upper( __( 'Products', 'linker-commerce' ) ) ) . '</b>';
		}
		$html .= '</span></div>';
		$html .= '<div class="wb-bar sf-container">';
		if ( $show_hub ) {
			$replacements = $this->hub_replacements( $hub );
			$html        .= $this->hub_hero( $hub, '' !== $replacements ) . $replacements;
			$html        .= '<div class="wb-hub-dock">' . $this->hub_chips( $hub );
		} else {
			$title = $is_term ? $queried->name : __( 'Products', 'linker-commerce' );
			$intro = null !== $hub ? ArchiveHubs::meta_description( $hub ) : __( 'Search products or filter by category and project requirements.', 'linker-commerce' );
			$html .= '<div class="wb-copy' . ( null !== $hub ? ' wb-hub-context' : '' ) . '"><h1 class="wb-title">' . esc_html( $title ) . '</h1><p class="wb-intro">' . esc_html( $intro ) . '</p></div>';
		}
		$html .= '<div class="wb-search-cluster"><form class="wb-search" data-search-failed="' . esc_attr__( 'Press Search to reload the results.', 'linker-commerce' ) . '" method="get" action="' . esc_url( $action ) . '" role="search">';
		foreach ( $this->facets->selection_parameters() as $key => $value ) {
			if ( 'q' !== $key ) {
				$html .= '<input type="hidden" name="' . esc_attr( (string) $key ) . '" value="' . esc_attr( (string) $value ) . '">';
			}
		}
		$html .= '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>';
		$html .= '<input id="search-box" name="q" type="search" placeholder="' . esc_attr__( 'Search model or item number', 'linker-commerce' ) . '" value="' . esc_attr( $q ) . '" aria-label="' . esc_attr__( 'Search products', 'linker-commerce' ) . '">';
		$html .= '<button type="submit" class="wb-go">' . esc_html__( 'Search', 'linker-commerce' ) . '</button>';
		$html .= '</form>';
		// The catalogue's AI entry, at the position the live page keeps its
		// toolbar chips: the delivered chip shows itself when the typed text
		// reads as a question (spec 13 §C); the live page's other two chips
		// (batch item numbers, nameplate photo) are owner-ruled out.
		$html .= '<div class="wb-acts">' . do_shortcode( '[linker_genie_chips page_type="category"]' ) . do_shortcode( '[linker_genie_ask]' ) . '</div>';
		$html .= '<p class="wb-search-feedback" role="status" data-catalog-search-status></p></div>';
		if ( $show_hub ) {
			$html .= '</div>';
		}
		$html .= '</div>';
		$html .= $this->scope_nav( $shop_url, $is_term ? $queried->term_id : 0 );
		$html .= do_shortcode( '[linker_brand_links variant="scope"]' );
		$html .= '</div>';
		return $html;
	}

	/** Full introductions and buyer questions belong on the unfiltered first family page. */
	public function is_canonical_hub_view(): bool {
		$term = get_queried_object();
		return $term instanceof WP_Term && null !== ArchiveHubs::for_term( $term ) && ArchiveHubs::is_first_page();
	}

	/**
	 * Technical span and paths through the localized product range.
	 *
	 * @param array<string,mixed> $hub     Verified copy and metrics.
	 * @param bool                $compact Fold technical details above a replacement guide.
	 */
	private function hub_hero( array $hub, bool $compact ): string {
		$label = esc_html__( 'Key technical span', 'linker-commerce' );
		$html  = '<div class="lk-hub-hero"><div class="lk-hub-copy"><span class="lk-hub-eyebrow">' . esc_html( $hub['eyebrow'] ) . '</span><h1 class="wb-title">' . esc_html( $hub['h1'] ) . '</h1></div>';
		$html .= $compact
			? '<details class="lk-hub-slab"><summary class="lk-hub-eyebrow">' . $label . '</summary>'
			: '<div class="lk-hub-slab"><p class="lk-hub-eyebrow">' . $label . '</p>';
		$html .= '<dl class="lk-hub-kpis">';
		foreach ( $hub['kpi_pills'] as $kpi ) {
			$html .= '<div><dt>' . esc_html( $kpi['label'] ) . '</dt><dd>' . esc_html( $kpi['value'] ) . '</dd></div>';
		}
		$html .= '</dl><div class="lk-hub-lead">';
		foreach ( ArchiveHubs::hero_paragraphs( $hub['hero_lead'] ) as $paragraph ) {
			$html .= '<p>' . esc_html( $paragraph ) . '</p>';
		}
		$matrix_url = BrandCompatibilityProfiles::url( $hub['brand_slug'] ?? '', $hub['lang'] );
		if ( '' === $matrix_url ) {
			$matrix_url = PageUrls::translated( BrandCompatibilityProfiles::PARENT );
		}
		$html .= '</div><div class="lk-hub-actions"><a href="#archive-faq">' . esc_html__( 'Buyer Q&A', 'linker-commerce' ) . ' <span aria-hidden="true">↓</span></a><a href="' . esc_url( $matrix_url ) . '">' . esc_html__( 'Compatibility matrix', 'linker-commerce' ) . ' <span aria-hidden="true">→</span></a></div>';
		return $html . ( $compact ? '</details>' : '</div>' ) . '</div>';
	}

	/**
	 * Always-open two-column generation handoff banner (Variant C) below the hub hero.
	 *
	 * @param array<string,mixed> $hub Verified localized hub record.
	 */
	private function hub_replacements( array $hub ): string {
		$banner = ArchiveHubs::replacement_banner( $hub );
		if ( null === $banner ) {
			return '';
		}
		$html = '<section class="lk-hub-replacements" aria-label="' . esc_attr( $banner['aria_label'] ) . '">';
		foreach ( $banner['cards'] as $card ) {
			$mod   = 'dark' === $card['theme'] ? 'lk-hub-rep-card--dark' : 'lk-hub-rep-card--light';
			$html .= '<div class="lk-hub-rep-card ' . $mod . '"><div class="lk-hub-rep-body">'
				. '<span class="lk-hub-rep-status">' . esc_html( $card['status'] ) . '</span>'
				. '<p class="lk-hub-rep-legacy">' . esc_html( $card['legacy'] ) . '</p>'
				. '<h2 class="lk-hub-rep-active">' . esc_html( $card['active_name'] ) . '</h2>'
				. '<p class="lk-hub-rep-spec">' . esc_html( $card['active_spec'] ) . '</p>'
				. '</div><div class="lk-hub-rep-actions">'
				. '<a class="lk-hub-rep-btn lk-hub-rep-btn--primary" href="' . esc_url( $card['pdp_url'] ) . '">' . esc_html( $card['pdp_text'] ) . '</a>'
				. '<a class="lk-hub-rep-btn lk-hub-rep-btn--ghost" href="' . esc_url( $card['doc_url'] ) . '">' . esc_html( $card['doc_text'] ) . '</a>'
				. '</div></div>';
		}
		return $html . '</section>';
	}

	/**
	 * Navigation for this hub's project scenarios.
	 *
	 * @param array<string,mixed> $hub Localized archive data.
	 */
	private function hub_chips( array $hub ): string {
		$html = '<nav class="lk-hub-chips" aria-label="' . esc_attr__( 'Project scenarios', 'linker-commerce' ) . '">';
		foreach ( $hub['topology_chips'] as $chip ) {
			$link = ArchiveHubs::resolve_chip_url( $chip['anchor_or_url'], $hub['lang'] );
			if ( '' === $link['url'] ) {
				continue;
			}
			$html .= '<a href="' . esc_url( $link['url'] ) . '"' . ( $link['nofollow'] ? ' rel="nofollow"' : '' ) . '>' . esc_html( $chip['label'] ) . '</a>';
		}
		return $html . '</nav>';
	}

	/** Buyer questions for this archive, in the order printed in the graph. */
	public function archive_faqs(): string {
		$term = get_queried_object();
		$hub  = ArchiveHubs::for_term( $term instanceof WP_Term ? $term : null );
		if ( ! $hub || ! $hub['faqs'] || ! $this->is_canonical_hub_view() ) {
			return '';
		}
		$html = '<section id="archive-faq" class="lk-archive-faq" aria-labelledby="archive-faq-heading"><div class="lk-archive-faq-head"><span class="lk-hub-eyebrow">' . esc_html( $hub['h1'] ) . '</span><h2 id="archive-faq-heading">' . esc_html__( 'Buyer Q&A', 'linker-commerce' ) . '</h2></div><div class="lk-archive-faq-list">';
		foreach ( $hub['faqs'] as $i => $faq ) {
			$html .= '<details class="lk-faq-item" open><summary class="lk-faq-summary"><span class="lk-faq-ring lk-faq-ring--' . ( $i % 3 + 1 ) . '" aria-hidden="true">' . ( $i + 1 ) . '</span><span class="lk-faq-q">' . esc_html( $faq['question'] ) . '</span><span class="lk-faq-toggle" aria-hidden="true"></span></summary><div class="lk-faq-answer"><p>' . esc_html( $faq['answer'] ) . '</p></div></details>';
		}
		return $html . '</div></section>';
	}

	/**
	 * Products represented by this page's family cards, in their rendered order.
	 *
	 * @return list<array{name:string,url:string}>
	 */
	public function visible_family_links(): array {
		$links = array();
		foreach ( $this->family_page()->rows as $row ) {
			$product = wc_get_product( $row['lead'] );
			if ( $product instanceof WC_Product ) {
				$card    = $this->views->card_titles( $product );
				$links[] = array(
					'name' => count( $row['ids'] ) > 1 ? FamilyCards::series_title( $card['series'], $card['brand'], $card['title'] ) : $card['title'],
					'url'  => CanonicalProductFamilies::canonical_url( $row['lead'] ),
				);
			}
		}
		return $links;
	}

	/**
	 * The category scope pills: all products plus every top-level product
	 * category, the current one marked.
	 *
	 * @param string $shop_url      The shop page address.
	 * @param int    $current_term  The category on display, 0 on the shop page.
	 */
	private function scope_nav( string $shop_url, int $current_term ): string {
		$categories = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => true,
				'parent'     => 0,
				'exclude'    => array( (int) get_option( 'default_product_cat' ) ),
			)
		);
		if ( ! \is_array( $categories ) || array() === $categories ) {
			return '';
		}
		$html  = '<nav class="wb-scope sf-container" aria-label="' . esc_attr__( 'Product categories', 'linker-commerce' ) . '">';
		$html .= '<a class="wbs' . ( 0 === $current_term ? ' on' : '' ) . '" href="' . esc_url( $shop_url ) . '">' . esc_html__( 'All products', 'linker-commerce' ) . '</a>';
		foreach ( $categories as $category ) {
			$on    = $category->term_id === $current_term ? ' on' : '';
			$html .= '<a class="wbs' . $on . '" href="' . esc_url( $this->facets->term_link( $category ) ) . '">' . esc_html( $category->name ) . '</a>';
		}
		$html .= '</nav>';
		return $html;
	}

	/** Planning guides on the first unfiltered shop, category or manufacturer page. */
	public function archive_guides(): string {
		if ( $this->facets->selection_parameters() || $this->family_page()->current > 1 ) {
			return '';
		}
		$term = get_queried_object();
		return BlogShortcodes::guide_links( GuideEquipmentMesh::for_archive( $term instanceof WP_Term ? $term : null ) );
	}

	/**
	 * Model links and the next catalogue or planning destinations for a solution.
	 *
	 * @param array<string,string>|string $atts Shortcode attributes.
	 */
	public function solution_products( $atts = array() ): string {
		$scope = (string) ( ( (array) $atts )['scope'] ?? 'hub' );
		$rows  = SolutionProducts::featured( $scope );
		if ( ! $rows ) {
			return '';
		}
		$categories = match ( $scope ) {
			'residential' => array( 'home-storage', 'inverters' ),
			'commercial'  => array( 'all-in-one-systems', 'battery-systems' ),
			'utility'     => array( 'battery-systems' ),
			default       => array( 'home-storage', 'commercial-storage' ),
		};
		$html = '<section class="lk-solution-products"><h2>' . esc_html__( 'Inverters and battery systems', 'linker-commerce' ) . '</h2>' . FamilyCards::model_links( $rows ) . '<div class="lk-solution-categories">';
		foreach ( $categories as $slug ) {
			$category = $this->facets->localized_category( $slug );
			if ( $category ) {
				$html .= '<a href="' . esc_url( $this->facets->term_link( $category ) ) . '">' . esc_html( $this->facets->category_crumb_name( $category ) ) . '</a>';
			}
		}
		$capability = PageUrls::translated( 'about/capability' );
		if ( '' !== $capability ) {
			$html .= '<a href="' . esc_url( $capability ) . '">' . esc_html__( 'Barleben Pre-Delivery Checks, Certificates & Project Supply', 'linker-commerce' ) . '</a>';
		}
		foreach ( ComplianceHubs::links( array( 'enwg-14a-solarspitzengesetz', 'vde-ar-n-4105-vs-4110', 'zerez-id-nelev-4' ), ProductLanguage::locale() ) as $link ) {
			$html .= '<a href="' . esc_url( $link['url'] ) . '">' . esc_html( $link['name'] ) . '</a>';
		}
		return $html . ProductSpecifications::matrix_link( 'residential' === $scope ? '' : 'Pylontech' ) . '</div></section>';
	}

	/**
	 * The catalogue's family grid: the live shop lists one card per family
	 * (docs/acceptance/2026-10-11/16/working/replica-r4/EVIDENCE.md §6-2).
	 *
	 * The rows come from the same product set the filters scope
	 * (filtered_product_ids(): published, catalog-visible, the queried
	 * category and the selected facets), grouped by the family the data
	 * defines.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function products_families( $atts = array() ): string {
		unset( $atts );
		$page = $this->family_page();
		$html = '';
		foreach ( array_values( $page->rows ) as $index => $row ) {
			$html .= $this->cards->render_card( $row['lead'], $row, $index );
		}
		return $html;
	}

	/**
	 * The result line of the family view: "1-24 / 65 product families".
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function products_family_count( $atts = array() ): string {
		unset( $atts );
		$state = $this->family_page();
		$total = $state->total;
		$from  = $state->from;
		$to    = $state->to;
		return '<b>' . esc_html( $from . '-' . $to ) . '</b> / ' . esc_html( sprintf( /* translators: %d: number of product families. */ _n( '%d product family', '%d product families', $total, 'linker-commerce' ), $total ) );
	}

	/**
	 * The family view's pagination: the live page's own `product-page`
	 * addresses, one per family page.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function products_family_pagination( $atts = array() ): string {
		unset( $atts );
		$state = $this->family_page();
		$pages = $state->last;
		if ( $pages < 2 ) {
			return '';
		}
		$page = $state->current;
		$base = $this->facets->archive_base_url();
		$html = '<nav class="tv-woo-pagination" aria-label="' . esc_attr__( 'Product pagination', 'linker-commerce' ) . '">';
		$rel  = str_contains( $base, '?' ) ? ' rel="nofollow"' : '';
		if ( $page > 1 ) {
			$html .= '<a class="prev page-numbers"' . $rel . ' href="' . esc_url( FamilyNavigation::page_url( $base, $page - 1 ) ) . '">' . esc_html__( 'Previous', 'linker-commerce' ) . '</a>';
		}
		for ( $i = 1; $i <= $pages; $i++ ) {
			$url   = FamilyNavigation::page_url( $base, $i );
			$html .= $i === $page
				? '<span aria-current="page" class="page-numbers current">' . esc_html( (string) $i ) . '</span>'
				: '<a class="page-numbers"' . $rel . ' href="' . esc_url( $url ) . '">' . esc_html( (string) $i ) . '</a>';
		}
		if ( $page < $pages ) {
			$html .= '<a class="next page-numbers"' . $rel . ' href="' . esc_url( FamilyNavigation::page_url( $base, $page + 1 ) ) . '">' . esc_html__( 'Next', 'linker-commerce' ) . '</a>';
		}
		return $html . '</nav>';
	}

	/** Direct links from the unfiltered shop to all published families and engineering resources. */
	public function products_equipment_index(): string {
		if ( ! is_shop() || is_paged() || get_queried_object() instanceof WP_Term || ! ArchiveHubs::is_first_page() || $this->filters->requested() ) {
			return '';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Legacy German facet names are also excluded from indexing.
		if ( array_intersect( array( 'marke', 'stromart', 'leistung' ), array_keys( $_GET ) ) || 1 !== $this->family_page()->current ) {
			return '';
		}
		$lang       = ProductLanguage::locale();
		$de         = 'de' === $lang;
		$categories = array();
		$terms      = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => true,
				'lang'       => $lang,
			)
		);
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$categories[ $this->facets->term_link( $term ) ] = $term->name;
		}

		$brands = array();
		$terms  = get_terms(
			array(
				'taxonomy'   => 'product_brand',
				'hide_empty' => true,
			)
		);
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$brands[ PageUrls::brand_archive( $term->slug, $lang ) ] = $term->name;
		}
		foreach ( BrandCompatibilityProfiles::pages() as $slug => $profile ) {
			$brands[ BrandCompatibilityProfiles::url( $slug, $lang ) ] = $profile['name'] . ( $de ? ' – Kompatibilität' : ' compatibility' );
		}

		$models = array();
		foreach ( $this->family_page()->leads as $id ) {
			$product = wc_get_product( $id );
			if ( $product instanceof WC_Product ) {
				$model                               = $product->get_attribute( 'pa_model' );
				$models[ $product->get_permalink() ] = '' !== $model ? trim( $product->get_attribute( 'pa_brand' ) . ' ' . $model ) : $product->get_name();
			}
		}
		natcasesort( $models );

		$guides = array();
		foreach ( ToolkitRegistry::pdfs() as $item ) {
			if ( $lang === $item['lang'] ) {
				$guides[ $item['url'] ] = $item['title'] . ' (PDF)';
			}
		}

		$html  = '<nav class="lk-equipment-index" aria-labelledby="lk-equipment-index-heading">';
		$html .= '<h2 id="lk-equipment-index-heading">' . esc_html( $de ? 'Geräte und technische Unterlagen' : 'Equipment and engineering resources' ) . '</h2>';
		$html .= self::equipment_group( $de ? 'Produktkategorien' : 'Product categories', $categories );
		$html .= self::equipment_group( $de ? 'Marken und Kompatibilität' : 'Brands and compatibility', $brands );
		$html .= self::equipment_group( ( $de ? 'Referenzmodelle nach Marke' : 'Reference models by brand' ) . ' (' . count( $models ) . ')', $models );
		$html .= self::equipment_group( $de ? 'Technische Leitfäden und Netzanschluss' : 'Engineering and grid compliance', $guides );
		return $html . '</nav>';
	}

	/**
	 * One group of public, localized destinations.
	 *
	 * @param string               $heading Group heading.
	 * @param array<string,string> $links   Labels keyed by canonical URL.
	 */
	private static function equipment_group( string $heading, array $links ): string {
		$html = '';
		foreach ( $links as $url => $label ) {
			if ( '' !== $url && ! str_contains( $url, '?' ) ) {
				$html .= '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
			}
		}
		return '' === $html ? '' : '<section><h3>' . esc_html( $heading ) . '</h3><div>' . $html . '</div></section>';
	}

	/**
	 * The catalogue's contact invitation: the live page's own
	 * `section.linker-contact-invitation.linker-contact-products`, the last
	 * block of the results column after the pagination. The words are the
	 * live page's (verbatim, EN and DE, read off its four catalogue pages
	 * 2026-10-12); the address carries this page as the request's context,
	 * the contact page of the page's language as its target, the team
	 * mailbox beneath (the live page's own shape).
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function products_contact( $atts = array() ): string {
		unset( $atts );
		$queried = get_queried_object();
		$is_term = $queried instanceof WP_Term;
		$shop_id = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'shop' ) : 0;
		$source  = $is_term
			? $this->facets->term_link( $queried )
			: ( $shop_id > 0 ? (string) get_permalink( $shop_id ) : (string) wc_get_page_permalink( 'shop' ) );
		$name    = $is_term
			? (string) $queried->name
			: ( $shop_id > 0 ? (string) get_the_title( $shop_id ) : __( 'Products', 'linker-commerce' ) );
		$title   = $is_term
			/* translators: %s: product category name. */
			? sprintf( __( 'Category: %s', 'linker-commerce' ), $name )
			/* translators: %s: shop page title. */
			: sprintf( __( 'Archives: %s', 'linker-commerce' ), $name );
		$request           = $this->filters->requested();
		$selection         = $request;
		$selection['sort'] = $this->filters->requested_sort();
		$context           = array(
			'surface'    => 'products',
			'title'      => $title,
			'url'        => $source,
			'sku'        => '',
			'selection'  => $selection,
			'intent'     => 'product',
			'product_id' => 0,
			'thumb_url'  => '',
		);
		$url               = (string) add_query_arg(
			array(
				'intent' => 'product',
				\Linker\Commerce\Contact\SelectionContext::FIELD => rawurlencode(
					(string) wp_json_encode(
						array(
							'source'    => $source,
							'selection' => $selection,
						)
					)
				),
			),
			Shortcodes::contact_page_url()
		);

		$html  = '<section class="linker-contact-invitation linker-contact-products">';
		$html .= '<div>';
		$html .= '<span class="linker-contact-eyebrow">' . esc_html__( 'CONTACT LINKER', 'linker-commerce' ) . '</span>';
		$html .= '<h2>' . esc_html__( 'Not sure which model to look for?', 'linker-commerce' ) . '</h2>';
		$html .= '<p>' . esc_html__( 'We reply within one business day.', 'linker-commerce' ) . '</p>';
		$html .= '</div>';
		$html .= '<div class="linker-contact-invitation-actions">';
		$html .= '<div class="lk-inquiry-actions">' . DirectInquiryLink::actions( __( 'Need help choosing?', 'linker-commerce' ), $context, $url, 'linker-contact-primary' ) . '</div>';
		$html .= '<a class="linker-contact-email" href="mailto:' . esc_attr( ( new Options() )->team_mailbox() ) . '">' . esc_html( ( new Options() )->team_mailbox() ) . '</a>';
		$html .= '</div>';
		return $html . '</section>';
	}

	/**
	 * A crumb word as the live page prints it: uppercase.
	 *
	 * @param string $word The word.
	 */
	private static function upper( string $word ): string {
		return \function_exists( 'mb_strtoupper' ) ? \mb_strtoupper( $word ) : \strtoupper( $word );
	}

	/** One grouped family result, reused by every current request consumer. */
	private function family_page(): FamilyPage {
		if ( null === $this->family_page ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- FamilyPage validates the public page before arithmetic or output.
			$requested         = array_key_exists( 'product-page', $_GET ) ? wp_unslash( $_GET['product-page'] ) : get_query_var( 'paged', 1 );
			$this->family_page = new FamilyPage( $this->family_rows( array_values( $this->filters->filtered_product_ids() ) ), $requested, FamilyPage::PAGE_SIZE );
		}
		return $this->family_page;
	}

	/**
	 * Group the filtered products before sorting and paginating the family cards.
	 *
	 * @param array<int> $ids The catalogue's product ids, in display order.
	 * @return array<int, array{lead: int, ids: array<int>}>
	 */
	private function family_rows( array $ids ): array {
		$rows = $this->filters->families( $this->filters->archive_product_ids() )->rows( $ids );
		$sort = $this->filters->requested_sort();
		if ( 'power-asc' === $sort || 'power-desc' === $sort ) {
			$position = array_flip( $ids );
			usort( $rows, static fn( array $a, array $b ): int => $position[ $a['lead'] ] <=> $position[ $b['lead'] ] );
		}
		if ( 'name' === $sort ) {
			// Sort complete families before pagination by the title the card prints.
			$titles = array();
			foreach ( $rows as $row ) {
				$product                = wc_get_product( $row['lead'] );
				$card                   = $product instanceof \WC_Product ? $this->views->card_titles( $product ) : array();
				$title                  = (string) ( $card['title'] ?? '' );
				$titles[ $row['lead'] ] = \count( $row['ids'] ) > 1
					? FamilyCards::series_title( (string) ( $card['series'] ?? '' ), (string) ( $card['brand'] ?? '' ), $title )
					: $title;
			}
			usort( $rows, static fn( array $a, array $b ): int => strcasecmp( $titles[ $a['lead'] ], $titles[ $b['lead'] ] ) );
		}
		return $rows;
	}
}

<?php
/**
 * Product identity, commercial terms and customer actions.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use Linker\Commerce\Products\Materials;
use Linker\Commerce\Products\ProductLanguage;
use Linker\Commerce\Products\Publication;
use Linker\Commerce\Products\SelectionFacts;
use Linker\Commerce\Storefront\PdpMultimodal;
use WC_Product;
use WP_Term;

/** Product identity, commercial terms and customer actions. */
final class ProductSummary {

	/**
	 * Use the current request's catalogue data.
	 *
	 * @param ActiveProduct $product Request-local published product view.
	 */
	public function __construct( private readonly ActiveProduct $product ) {}

	/**
	 * The product page root's brand class: the page treats a brand's own
	 * scenes and photography with its own image boxing
	 * (`pdp-brand-<slug>` on `#tv-storefront-pdp`).
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function pdp_brand_class( $atts = array() ): string {
		unset( $atts );
		$view = $this->product->current_view();
		if ( null === $view || '' === (string) $view['brand_slug'] ) {
			return '';
		}
		return 'pdp-brand-' . sanitize_html_class( (string) $view['brand_slug'] );
	}

	/**
	 * The brand name: the breadcrumb's middle segment and the purchase
	 * panel's plain-text fallback when the library holds no logo.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function pdp_brand( $atts = array() ): string {
		unset( $atts );
		$view = $this->product->current_view();
		return null === $view ? '' : esc_html( (string) $view['brand'] );
	}

	/**
	 * The model designation: the H1, the breadcrumb's tail and the project
	 * entry's title.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function pdp_model( $atts = array() ): string {
		unset( $atts );
		$view = $this->product->current_view();
		return null === $view ? '' : esc_html( (string) $view['model'] );
	}

	/** The engineering schematic and silent hardware loop on the selected models. */
	public function pdp_multimodal(): string {
		$view = $this->product->current_view();
		$deck = null === $view ? null : PdpMultimodal::for_product( (int) $view['id'] );
		if ( null === $deck ) {
			return '';
		}

		ob_start();
		?>
		<section id="engineering-visuals" class="pdp-block pdp-multimodal sf-container">
			<div class="pdp-mm-head">
				<p class="pdp-kicker"><?php echo esc_html( $deck['kicker'] ); ?></p>
				<h2 class="pdp-section-title"><?php echo esc_html( $deck['title'] ); ?></h2>
			</div>
			<div class="pdp-mm-grid">
				<article class="pdp-mm-card">
					<button type="button" class="pdp-mm-media-btn" data-pdp-image data-src="<?php echo esc_url( $deck['card_url'] ); ?>" data-caption="<?php echo esc_attr( $deck['card_caption'] ); ?>" aria-label="<?php echo esc_attr( $deck['card_title'] ); ?>">
						<img src="<?php echo esc_url( $deck['card_url'] ); ?>" alt="<?php echo esc_attr( $deck['card_alt'] ); ?>" width="1600" height="1000" loading="lazy" decoding="async">
						<span class="pdp-mm-zoom-hint"><?php echo esc_html( $deck['zoom_hint'] ); ?></span>
					</button>
					<div class="pdp-mm-meta">
						<h3 class="pdp-mm-card-title"><?php echo esc_html( $deck['card_title'] ); ?></h3>
						<p class="pdp-mm-card-copy"><?php echo esc_html( $deck['card_caption'] ); ?></p>
					</div>
				</article>
				<article class="pdp-mm-card">
					<div class="pdp-mm-video-wrap">
						<video class="pdp-mm-video" data-pdp-mm-video muted loop playsinline webkit-playsinline disablepictureinpicture preload="none" poster="<?php echo esc_url( $deck['poster_url'] ); ?>" width="1280" height="800" aria-hidden="true">
							<source data-src="<?php echo esc_url( $deck['webm_url'] ); ?>" type="video/webm">
							<source data-src="<?php echo esc_url( $deck['mp4_url'] ); ?>" type="video/mp4">
						</video>
						<span class="pdp-mm-source-pill"><?php echo esc_html( $deck['loop_badge'] ); ?></span>
					</div>
					<div class="pdp-mm-meta">
						<h3 class="pdp-mm-card-title"><?php echo esc_html( $deck['loop_title'] ); ?></h3>
						<p class="pdp-mm-card-copy"><?php echo esc_html( $deck['loop_caption'] ); ?></p>
					</div>
				</article>
			</div>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * The purchase panel's brand mark: the brand's light logo image, or the
	 * brand's plain name when the library holds no logo file.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function pdp_brand_logo( $atts = array() ): string {
		unset( $atts );
		$view = $this->product->current_view();
		if ( null === $view ) {
			return '';
		}
		$terms = get_the_terms( (int) $view['id'], 'product_brand' );
		$term  = is_array( $terms ) ? reset( $terms ) : false;
		if ( ! $term && '' !== $view['brand_slug'] ) {
			$term = get_term_by( 'slug', $view['brand_slug'], 'product_brand' );
		}
		$link  = $term instanceof WP_Term ? get_term_link( $term ) : false;
		$open  = is_string( $link ) ? '<a class="pdp-brand-link" href="' . esc_url( $link ) . '" aria-label="' . esc_attr( $term->name ) . '">' : '';
		$close = '' !== $open ? '</a>' : '';
		if ( \is_array( $view['brand_logo'] ) ) {
			$logo = $view['brand_logo'];
			$html = '<div class="pdp-brand pdp-brand--logo">' . $open . '<img class="pdp-brand-logo" src="' . esc_url( (string) $logo['src'] ) . '"';
			if ( '' !== (string) $logo['srcset'] ) {
				$html .= ' srcset="' . esc_attr( (string) $logo['srcset'] ) . '"';
				if ( '' !== (string) ( $logo['sizes'] ?? '' ) ) {
					$html .= ' sizes="' . esc_attr( (string) $logo['sizes'] ) . '"';
				}
			}
			return $html . ' width="' . (int) $logo['width'] . '" height="' . (int) $logo['height'] . '" alt="' . esc_attr( (string) $logo['alt'] ) . '" loading="eager" decoding="async" />' . $close . '</div>';
		}
		if ( '' === (string) $view['brand'] ) {
			return '';
		}
		return '<div class="pdp-brand">' . $open . '<span class="pdp-brand-text">' . esc_html( (string) $view['brand'] ) . '</span>' . $close . '</div>';
	}

	/**
	 * The line under the H1: what the product name says besides brand and
	 * model.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function pdp_designation( $atts = array() ): string {
		unset( $atts );
		$view = $this->product->current_view();
		if ( null === $view ) {
			return '';
		}
		if ( '' !== $view['designation'] ) {
			return esc_html( (string) $view['designation'] );
		}

		$id       = Materials::source_product_id( (int) $view['id'] );
		$material = Materials::material_for_product( $id );
		$kind     = $material['identity']['kind'] ?? '';
		$model    = $material['identity']['model'] ?? '';
		$label    = match ( true ) {
			'BC2-HV1' === $model => __( 'B2 battery control unit', 'linker-commerce' ),
			'ATS1-T63-A' === $model => __( 'Automatic transfer switch', 'linker-commerce' ),
			'transfer_switch' === $kind => __( 'Static transfer switch', 'linker-commerce' ),
			'meter' === $kind => __( 'Three-phase energy meter', 'linker-commerce' ),
			'ems' === $kind => __( 'Energy management controller', 'linker-commerce' ),
			'storage_system' === $kind => __( 'Commercial battery storage cabinet', 'linker-commerce' ),
			in_array( $kind, array( 'battery_system', 'battery_module' ), true ) => __( 'Lithium-ion storage battery', 'linker-commerce' ),
			default => '',
		};
		if ( in_array( $kind, array( 'hybrid_inverter', 'string_inverter' ), true ) ) {
			$facts = SelectionFacts::for_product( $id );
			$label = match ( $kind ) {
				'hybrid_inverter' => 3 === $facts->phase ? __( 'Three-phase hybrid inverter', 'linker-commerce' ) : __( 'Hybrid inverter', 'linker-commerce' ),
				'string_inverter' => 3 === $facts->phase ? __( 'Three-phase string inverter', 'linker-commerce' ) : __( 'String inverter', 'linker-commerce' ),
			};
			if ( is_numeric( $facts->ac_power_kw ) ) {
				$label = ProductLanguage::de_number( (string) $facts->ac_power_kw ) . ' kW ' . $label;
			}
		}
		if ( in_array( $kind, array( 'storage_system', 'battery_system', 'battery_module' ), true ) ) {
			$facts = SelectionFacts::for_product( $id );
			$kwh   = is_numeric( $facts->nominal_kwh ) ? $facts->nominal_kwh : $facts->usable_kwh;
			if ( is_numeric( $kwh ) ) {
				$label = ProductLanguage::de_number( (string) $kwh ) . ' kWh ' . $label;
			}
		}
		return '' === $label ? '' : esc_html( $label );
	}

	/**
	 * The bare item number (the template prints the "Item number:" label).
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function pdp_sku( $atts = array() ): string {
		unset( $atts );
		$view = $this->product->current_view();
		return null === $view ? '' : esc_html( (string) $view['sku'] );
	}

	/**
	 * The price area: the sign-in prompt and its link for a visitor without
	 * prices, the product's net price for one with (the business gate is the
	 * one authority on which of the two shows).
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function pdp_price( $atts = array() ): string {
		unset( $atts );
		$view = $this->product->current_view();
		if ( null === $view ) {
			return '';
		}
		if ( '' !== (string) $view['price']['url'] ) {
			return '<a class="pdp-price-login" rel="nofollow" href="' . esc_url( (string) $view['price']['url'] ) . '">' . esc_html( (string) $view['price']['html'] ) . '</a> ' . AccountLinks::registration( array( 'redirect_to' => rawurlencode( (string) get_permalink( (int) $view['id'] ) ) ) );
		}
		return '<span class="pdp-price-net">' . wp_kses_post( (string) $view['price']['html'] ) . '</span>';
	}

	/**
	 * The purchase panel's key figures, one row each: the registry's first
	 * figures of the product type, in the type's own order.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function pdp_key_stats( $atts = array() ): string {
		unset( $atts );
		$view = $this->product->current_view();
		if ( null === $view ) {
			return '';
		}
		$product = wc_get_product( (int) $view['id'] );
		if ( ! $product instanceof WC_Product ) {
			return '';
		}
		$html = '';
		foreach ( Materials::key_stats( $product, 4 ) as $stat ) {
			$value = self::pdp_stat_value( (string) $stat['value'] );
			if ( SeriesMatrix::numeric_options( (string) $stat['label'], (string) $stat['value'] ) ) {
				$value = str_replace( '/', '/<wbr>', $value );
			}
			$html .= '<div><span class="pdp-app-stat-icon" data-pdp-fact="' . esc_attr( (string) $stat['key'] ) . '" aria-hidden="true"></span>'
				. '<dt>' . esc_html( (string) $stat['label'] ) . '</dt><dd>' . $value . '</dd></div>';
		}
		return $html;
	}

	/**
	 * Preserve the source text while marking distinct semicolon-separated facts.
	 * A semicolon inside parentheses belongs to the same fact, not a new one.
	 *
	 * @param string $value The complete formatted fact from Materials.
	 */
	private static function pdp_stat_value( string $value ): string {
		$parts = array();
		$start = 0;
		$depth = 0;
		$size  = strlen( $value );
		for ( $i = 0; $i < $size; ++$i ) {
			if ( '(' === $value[ $i ] ) {
				++$depth;
			} elseif ( ')' === $value[ $i ] ) {
				if ( 0 === $depth ) {
					return esc_html( $value );
				}
				--$depth;
			} elseif ( ';' === $value[ $i ] && 0 === $depth ) {
				$parts[] = substr( $value, $start, $i - $start + 1 );
				$start   = $i + 1;
			}
		}
		if ( 0 !== $depth || array() === $parts ) {
			return esc_html( $value );
		}
		$parts[] = substr( $value, $start );
		foreach ( $parts as $part ) {
			if ( '' === trim( $part, " \t\n\r\0\x0B;" ) ) {
				return esc_html( $value );
			}
		}
		return implode( '', array_map( static fn( string $part ): string => '<span class="pdp-spec-option">' . esc_html( $part ) . '</span>', $parts ) );
	}

	/**
	 * Project supply and freight information for the purchase panel.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function pdp_availability( $atts = array() ): string {
		unset( $atts );
		$view = $this->product->current_view();
		if ( null === $view ) {
			return '';
		}
		return '<p class="pdp-avail-label">' . esc_html( (string) $view['availability'] ) . '</p>'
			. "\n" . '<p class="pdp-avail-note">' . esc_html__( 'Commercial freight and delivery schedule within Europe are confirmed in your written project quotation.', 'linker-commerce' ) . '</p>';
	}

	/**
	 * The purchase panel's direct link to add an available product to the draft.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function pdp_cta( $atts = array() ): string {
		unset( $atts );
		$view = $this->product->current_view();
		if ( null === $view || '' === $view['cta_url'] ) {
			return '';
		}
		return '<a class="pdp-btn pdp-btn-secondary" rel="nofollow" href="' . esc_url( (string) $view['cta_url'] ) . '">' . esc_html( (string) $view['cta_label'] ) . '</a>';
	}

	/**
	 * Quote and product-specific chat actions for the purchase panel and mobile bar.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function pdp_ask( $atts = array() ): string {
		$view = $this->product->current_view();
		if ( null === $view ) {
			return '';
		}
		$mobile  = 'mobile' === ( $atts['placement'] ?? '' );
		$product = wc_get_product( (int) $view['id'] );
		$context = DirectInquiryLink::context( $mobile ? 'product-mobile' : 'product', $product instanceof WC_Product ? $product : null );
		$url     = (string) $view['ask_url'];
		$classes = 'pdp-btn pdp-btn-dark';
		if ( $mobile ) {
			return ContactChannels::link( 'WhatsApp', DirectInquiryLink::message( $context ), 'lk-wa-pill' )
				. DirectInquiryLink::quote( __( 'Request Quote', 'linker-commerce' ), $context, $url, 'lk-quote-pill ' . $classes );
		}
		return '<div class="lk-inquiry-actions">' . DirectInquiryLink::actions( __( 'Request project quote', 'linker-commerce' ), $context, $url, $classes ) . '</div>';
	}

	/**
	 * Compare and document actions in the purchase panel.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function pdp_tools( $atts = array() ): string {
		unset( $atts );
		$view = $this->product->current_view();
		if ( null === $view ) {
			return '';
		}
		$product_id = (int) $view['id'];
		return '<button type="button" class="pdp-tool" data-compare-identities="' . esc_attr( (string) wp_json_encode( ComparePage::identities( array( $product_id ) ) ) ) . '" data-compare-product="' . Publication::canonical_id( $product_id ) . '" aria-pressed="false">' . CatalogueLinks::icon( 'compare' )
			. '<span data-compare-label>' . esc_html__( 'Compare', 'linker-commerce' ) . '</span><svg class="compare-selected-mark" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m5 12 4 4 10-10"/></svg></button>'
			. '<a class="pdp-tool" href="#downloads">' . CatalogueLinks::icon( 'file' )
			. esc_html__( 'Documents', 'linker-commerce' ) . '</a>';
	}

	/**
	 * The project-check action into the same Solution Configurator.
	 * The LiveCanvas region owns placement; this only carries the canonical product.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function pdp_configurator( $atts = array() ): string {
		unset( $atts );
		$view = $this->product->current_view();
		if ( null === $view ) {
			return '';
		}
		$planner = CatalogueLinks::configurator_page_url();
		if ( '' === $planner ) {
			return '';
		}
		$canonical = Publication::canonical_id( (int) $view['id'] );
		if ( $canonical < 1 ) {
			return '';
		}
		return '<a class="pdp-project-choice" rel="nofollow" href="' . esc_url(
			add_query_arg(
				array(
					'step'       => 'equipment',
					'product_id' => (string) $canonical,
				),
				$planner
			)
		) . '">' . esc_html__( 'Open the Solution Configurator', 'linker-commerce' ) . '</a>';
	}

	/**
	 * The project entry's ways into the Advisor: one button per planning
	 * stage, each with its own opening message.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function pdp_project_choices( $atts = array() ): string {
		unset( $atts );
		$view = $this->product->current_view();
		if ( null === $view ) {
			return '';
		}
		$product_id = (int) $view['id'];
		$material   = Materials::material_for_product( $product_id );
		$shared     = array(
			'data-linker-project-product-prompt' => '',
			'data-product-id'                    => (string) $product_id,
			'data-material-id'                   => \is_array( $material ) ? (string) ( $material['material_id'] ?? '' ) : '',
			'data-material-revision'             => \is_array( $material ) ? (string) ( $material['revision'] ?? '' ) : '',
			'data-product-model'                 => (string) $view['model'],
		);
		$stages     = array(
			array(
				'label' => __( 'New system', 'linker-commerce' ),
				/* translators: %s: product name with item number. */
				'lead'  => __( 'I am planning a new system with %s.', 'linker-commerce' ),
			),
			array(
				'label' => __( 'Extend an existing system', 'linker-commerce' ),
				/* translators: %s: product name with item number. */
				'lead'  => __( 'I am extending an existing system with %s.', 'linker-commerce' ),
			),
			array(
				'label' => __( 'Replace an existing unit', 'linker-commerce' ),
				/* translators: %s: product name with item number. */
				'lead'  => __( 'I am replacing a unit in an existing system with %s.', 'linker-commerce' ),
			),
		);
		$tail       = __( 'Then ask one question at a time for what you still need (existing model, quantity, installation postcode, installation date) and check compatibility, missing system components and delivery windows against current Linker data.', 'linker-commerce' );
		$html       = '';
		foreach ( $stages as $stage ) {
			$message = sprintf( (string) $stage['lead'], trim( (string) $view['title'] . ' (' . (string) $view['sku'] . ')' ) ) . ' ' . $tail;
			$html   .= '<button type="button" class="pdp-project-choice"';
			foreach ( $shared as $attribute => $value ) {
				$html .= ' ' . $attribute . '="' . esc_attr( $value ) . '"';
			}
			$html .= ' data-project-message="' . esc_attr( $message ) . '">' . esc_html( (string) $stage['label'] ) . '</button>';
		}
		return $html;
	}
}

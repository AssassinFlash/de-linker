<?php
/**
 * Product cards and the model selector shared by product and family pages.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use Linker\Commerce\Gating\CommerceState;
use Linker\Commerce\Products\Materials;
use Linker\Commerce\Products\ProductLanguage;
use Linker\Commerce\Products\Publication;
use Linker\Commerce\Products\SelectionFacts;
use Linker\Commerce\Storefront\CanonicalProductFamilies;
use Linker\Commerce\Storefront\GridThresholdPairs;
use Linker\Commerce\Storefront\ProductGroupIndex;
use Linker\Commerce\Storefront\ProductView;
use WC_Product;

/** Product cards and the model selector shared by product and family pages. */
final class FamilyCards {

	/**
	 * Use the current request's catalogue data.
	 *
	 * @param ProductView $views Published product fields.
	 */
	public function __construct( private readonly ProductView $views ) {}

	/**
	 * The current product's catalogue card (inside [lc_loop], or called by the
	 * family grid with a family context).
	 *
	 * With a `family` context (the catalogue's family view, spec: the live
	 * shop lists one card per family) the card carries the live page's family
	 * anatomy: `data-linker-family-card`, the on-demand member endpoint in
	 * `data-linker-family-url`, the series label as the title and the model
	 * picker in place of the single-article model row.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes (`family`).
	 */
	public function products_card( $atts = array() ): string {
		$parsed = \is_array( $atts ) ? $atts : shortcode_parse_atts( (string) $atts );
		$family = isset( $parsed['family'] ) && \is_array( $parsed['family'] ) ? $parsed['family'] : null;
		return $this->render_card( (int) get_the_ID(), $family );
	}

	/**
	 * Render the supplied model without setting up a second WordPress loop.
	 *
	 * @param int                      $product_id The visible model.
	 * @param array<string,mixed>|null $family Family members in archive order.
	 * @param int                      $index Position in the archive grid.
	 */
	public function render_card( int $product_id, ?array $family, int $index = 4 ): string {
		$card = $this->views->card_fields( $product_id );
		if ( array() === $card ) {
			return '';
		}
		$product = wc_get_product( $product_id );
		$facts   = SelectionFacts::for_product( $product_id );
		$series  = (string) ( $card['series'] ?? '' );
		$multi   = null !== $family && \count( (array) $family['ids'] ) > 1;
		$title   = $multi ? self::series_title( $series, (string) $card['brand'], (string) $card['title'] ) : (string) $card['title'];
		// The picker's anchor only when the card actually shows the series.
		$label = $multi && $title !== (string) $card['title'] ? $series : '';
		$gated = '' !== (string) ( $card['price']['url'] ?? '' );
		$data  = array(
			'data-product-id="' . esc_attr( (string) $product_id ) . '"',
			'data-can-order="' . ( $gated ? '0' : '1' ) . '"',
			'data-sku="' . esc_attr( $card['sku'] ) . '"',
			'data-brand="' . esc_attr( $card['brand_slug'] ) . '"',
			'data-phase="' . esc_attr( (string) $facts->phase ) . '"',
			'data-power="' . esc_attr( \is_float( $facts->ac_power_kw ) ? (string) $facts->ac_power_kw : '0' ) . '"',
			'data-application="' . esc_attr( (string) $facts->application ) . '"',
			'data-compare-identities="' . esc_attr( (string) wp_json_encode( ComparePage::identities( null === $family ? array( $product_id ) : (array) $family['ids'] ) ) ) . '"',
		);
		if ( $multi ) {
			$data[] = 'data-linker-family-url="' . esc_url( rest_url( 'linker/v1/family-cards' ) . '?family=' . CanonicalProductFamilies::lead_id_for( $product_id ) . '&lang=' . ( ProductLanguage::is_de() ? 'de' : 'en' ) ) . '"';
		}
		$url   = (string) get_permalink( $product_id );
		$pills = $multi ? $this->pill_rows( (array) $family['ids'] ) : array();

		$html  = '<article class="sf-card product-card" data-linker-family-card ' . implode( ' ', $data ) . '>';
		$html .= '<div class="sf-card-media card-media">';
		$html .= '<a data-card-media-link href="' . esc_url( $url ) . '" aria-label="' . esc_attr( $title ) . '">';
		foreach ( \array_slice( (array) $card['gallery'], 0, 1 ) as $image_id ) {
			$image = wp_get_attachment_image_src( (int) $image_id, 'medium' );
			if ( $image ) {
				$srcset = wp_get_attachment_image_srcset( (int) $image_id, 'medium' );
				$html  .= '<img data-card-image src="' . esc_url( $image[0] ) . '" width="' . (int) $image[1] . '" height="' . (int) $image[2] . '" alt="' . esc_attr( (string) $card['title'] ) . '" decoding="async" loading="' . ( $index < 4 ? 'eager' : 'lazy' ) . '" sizes="' . ( $index < 4 ? '' : 'auto, ' ) . '(max-width: 760px) 70vw, 240px"'
					. ( 0 === $index ? ' fetchpriority="high"' : '' )
					. ( $srcset ? ' srcset="' . esc_attr( $srcset ) . '"' : '' ) . '>';
			}
		}
		$html .= '</a>';
		$html .= '<button type="button" class="card-compare-checkbox" data-compare-product="' . esc_attr( (string) Publication::canonical_id( $product_id ) ) . '" aria-pressed="false" aria-label="'
			. esc_attr( sprintf( /* translators: %s: product name. */ __( 'Compare: %s', 'linker-commerce' ), (string) $card['title'] ) ) . '">' . CatalogueLinks::icon( 'compare' )
			. '<span data-compare-label>' . esc_html__( 'Compare', 'linker-commerce' ) . '</span><svg class="compare-selected-mark" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m5 12 4 4 10-10"/></svg></button>';
		$html .= '</div>';
		$html .= '<div class="card-identity">';
		if ( '' !== $card['brand'] ) {
			$html .= '<p class="sf-card-brand">' . esc_html( $card['brand'] ) . '</p>';
		}
		$html .= '<a class="sf-card-title" data-card-title data-card-series-title="' . esc_attr( $label ) . '" href="' . esc_url( $url ) . '">' . esc_html( $title ) . '</a>';
		// The live catalogue card carries brand, title and item number only:
		// no designation line (measured 2026-10-12, 0/65 cards).
		if ( '' !== $card['sku'] ) {
			$html .= '<p class="sf-card-sku">' . esc_html__( 'Item no.', 'linker-commerce' ) . ' <span data-card-sku>' . esc_html( $card['sku'] ) . '</span></p>';
		}
		$html .= '</div>';
		$facts = $product instanceof WC_Product ? Materials::card_facts( $product, 4 ) : array();
		if ( $multi ) {
			$html .= $this->family_picker( $pills, $product_id );
		} else {
			$model_terms = get_the_terms( $product_id, 'pa_model' );
			$model       = \is_array( $model_terms ) && array() !== $model_terms ? (string) reset( $model_terms )->name : '';
			if ( '' !== trim( $model ) ) {
				$html .= '<span class="card-product" data-linker-exact-product><small>' . esc_html__( 'Model', 'linker-commerce' ) . '</small> <strong data-card-selection>' . esc_html( $model ) . '</strong></span>';
			}
		}
		if ( array() !== $facts ) {
			$html .= '<dl class="card-facts" data-card-facts aria-label="' . esc_attr__( 'Key product data', 'linker-commerce' ) . '">';
			$html .= self::card_fact_rows( $facts ) . '</dl>';
		}
		$html .= '<div class="sf-card-price" data-card-price>';
		if ( '' !== $card['price']['url'] ) {
			$html .= '<a class="sf-card-price-login" data-card-gate rel="nofollow" href="' . esc_url( $card['price']['url'] ) . '">' . esc_html( $card['price']['html'] ) . '</a>';
		} else {
			$html .= '<span class="sf-card-price-net">' . wp_kses_post( $card['price']['html'] ) . '</span>';
		}
		$html   .= '</div>';
		$html   .= '<p class="sf-card-availability" data-card-availability>' . esc_html( $card['availability'] ) . '</p>';
		$context = DirectInquiryLink::context( 'product-card', $product instanceof WC_Product ? $product : null );
		$ask_url = $product instanceof WC_Product ? PageUrls::product_contact( $product ) : Shortcodes::contact_page_url();
		$html   .= '<div class="sf-card-actions"><div class="lk-inquiry-actions">';
		$html   .= DirectInquiryLink::quote( __( 'Quick quote', 'linker-commerce' ), $context, $ask_url, 'lk-quote-pill' );
		$html   .= ContactChannels::link( 'WhatsApp', DirectInquiryLink::message( $context ), 'lk-wa-pill lk-wa-icon', 'screen-reader-text' );
		$html   .= '</div><a class="sf-card-view tv-woo-card-action tv-woo-card-action--secondary" data-card-view href="' . esc_url( $url ) . '">' . esc_html__( 'View product', 'linker-commerce' ) . '</a>';
		$html   .= '<a class="sf-card-atc tv-woo-card-action tv-woo-card-action--secondary" rel="nofollow" data-card-atc' . ( '' === $card['cta_url'] ? ' hidden' : ' href="' . esc_url( $card['cta_url'] ) . '"' ) . '>+ ' . esc_html__( 'Add to solution draft', 'linker-commerce' ) . '</a>';
		if ( $gated ) {
			$html .= AccountLinks::registration( array( 'redirect_to' => rawurlencode( $url ) ) );
		}
		$html .= '</div></article>';
		return $html;
	}

	/**
	 * Render card facts for both the first model and its picker alternatives.
	 *
	 * @param array<int,array{label:string,value:string}> $facts Published selection facts.
	 */
	private static function card_fact_rows( array $facts ): string {
		$html = '';
		foreach ( $facts as $fact ) {
			$value = esc_html( $fact['value'] );
			if ( substr_count( $value, '/' ) >= 3 ) {
				$value = str_replace( '/', '/<wbr>', $value );
			}
			$html .= '<div><dt>' . esc_html( $fact['label'] ) . '</dt><dd>' . $value . '</dd></div>';
		}
		return $html;
	}

	/** Same-language models, ratings and permitted net prices in the purchase rail. */
	public function pdp_family_cards(): string {
		do_action( 'litespeed_tag_add', 'PT.product' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- Model links share the product archive cache tag.
		$id     = get_queried_object_id();
		$family = CanonicalProductFamilies::for_product( $id );
		if ( null === $family || count( $family['ids'] ) < 2 ) {
			return '';
		}

		$index = ProductGroupIndex::current();
		$state = new CommerceState();
		$rows  = array();
		foreach ( $family['ids'] as $member_id ) {
			$product = wc_get_product( $member_id );
			if ( ! $product instanceof WC_Product ) {
				continue;
			}
			$rating = $index->rating( $member_id );
			$rows[] = array(
				'id'    => $member_id,
				'model' => $rating['model'] ?? $product->get_name(),
				'url'   => get_permalink( $member_id ),
				'note'  => self::model_note( $rating ),
				'price' => self::model_price( $product, $state ),
			);
		}
		if ( count( $rows ) < 2 ) {
			return '';
		}
		$rows                   = self::with_model_labels( $rows );
		list( $visible, $more ) = self::split_models( $rows, 6, array( $id, $family['lead'] ) );
		/* translators: %d: number of models in the series. */
		$heading = sprintf( __( 'Models in this series (%d)', 'linker-commerce' ), count( $rows ) );
		$html    = '<nav class="pdp-family-switcher" aria-label="' . esc_attr( $heading ) . '"><p class="pdp-family-heading">' . esc_html( $heading ) . '</p>';
		$html   .= self::model_cards( $visible, $id );
		if ( $more ) {
			$html .= '<details class="pdp-mcards-more"><summary>+' . count( $more ) . ' <span>' . ( ProductLanguage::is_de() ? 'weitere' : 'more' ) . '</span></summary>' . self::model_cards( $more, $id ) . '</details>';
		}
		return $html . '</nav>';
	}

	/**
	 * Price text for one microcard, including the approved partner's project-only model.
	 *
	 * @param WC_Product    $product Series member.
	 * @param CommerceState $state   Visitor and product price rules.
	 */
	private static function model_price( WC_Product $product, CommerceState $state ): string {
		if ( $state->shows_price( $product ) ) {
			return wp_strip_all_tags( $product->get_price_html() );
		}
		return CommerceState::PROJECT === $state->reason( $product, CommerceState::PAGE )
			? __( 'Quoted per project', 'linker-commerce' )
			: '';
	}

	/**
	 * Engineering details accompanying a model's rating.
	 *
	 * @param array<string,mixed> $rating Published model figures.
	 */
	private static function model_note( array $rating ): string {
		$de       = ProductLanguage::is_de();
		$figures  = $rating['figures'] ?? array();
		$notes    = array();
		$apparent = $figures['nominal_apparent_power_kva']['value'] ?? $figures['max_apparent_power_kva']['value'] ?? null;
		if ( is_numeric( $apparent ) ) {
			$notes[] = ProductLanguage::de_number( (string) (float) $apparent ) . ' kVA';
		} elseif ( is_numeric( $rating['usable_kwh'] ?? null ) ) {
			$notes[] = ProductLanguage::de_number( (string) $rating['usable_kwh'] ) . ( $de ? ' kWh nutzbar' : ' kWh usable' );
		}

		$mppt    = $figures['n_mppt']['value'] ?? null;
		$modules = $figures['modules_per_stack_min']['value'] ?? null;
		if ( is_numeric( $mppt ) ) {
			$notes[] = $mppt . ' MPPT';
		} elseif ( is_numeric( $modules ) && ( $figures['modules_per_stack_max']['value'] ?? null ) === $modules ) {
			$notes[] = $modules . ( $de ? ( 1 === (int) $modules ? ' Modul' : ' Module' ) : ( 1 === (int) $modules ? ' module' : ' modules' ) );
		} elseif ( 1 === ( $rating['phase'] ?? null ) || 3 === ( $rating['phase'] ?? null ) ) {
			$notes[] = $de ? $rating['phase'] . '-phasig' : $rating['phase'] . '-phase';
		}
		return implode( ' · ', $notes );
	}

	/**
	 * Render the same link structure in the primary grid and overflow drawer.
	 *
	 * @param array<int,array<string,mixed>> $rows       Displayed models.
	 * @param int                            $current_id Current page product.
	 */
	private static function model_cards( array $rows, int $current_id ): string {
		$html = '<div class="pdp-microcards">';
		foreach ( $rows as $row ) {
			$html .= '<a class="pdp-mcard" href="' . esc_url( $row['url'] ) . '" title="' . esc_attr( $row['model'] ) . '"' . ( $row['id'] === $current_id ? ' aria-current="page"' : '' ) . '>';
			$html .= '<span class="pdp-mcard-top"><strong class="pdp-mcard-kw">' . esc_html( $row['shortLabel'] ) . '</strong>';
			if ( '' !== $row['price'] ) {
				$html .= '<span class="pdp-mcard-price">' . esc_html( $row['price'] ) . '</span>';
			}
			$note  = implode( ' · ', array_filter( array( $row['note'], $row['gridBadge'] ) ) );
			$html .= '</span><span class="pdp-mcard-note">' . esc_html( '' === $note ? $row['model'] : $note ) . '</span></a>';
		}
		return $html . '</div>';
	}

	/** Published sibling links on the current product page. */
	public function pdp_family(): string {
		do_action( 'litespeed_tag_add', 'PT.product' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- A published sibling or its translation can change this page.
		return SeriesMatrix::product( get_queried_object_id() );
	}

	/**
	 * Print a list of models with their current ratings.
	 *
	 * @param list<array{id:int,url:string,model:string,brand:string,rating:string,thumb_html:string,inquiry_context:array<string,int|string>}> $rows Model links.
	 * @param int                                                                                                                               $current Current PDP, if any.
	 */
	public static function model_links( array $rows, int $current = 0 ): string {
		$show_series = ! $current && ! ( function_exists( 'is_product' ) && is_product() );
		$html        = '<ul class="lk-model-links" data-model-count="' . count( $rows ) . '">';
		foreach ( $rows as $index => $row ) {
			$url   = esc_url( $row['url'] );
			$html .= '<li class="lk-model-card"><span class="lk-arch-idx" aria-hidden="true">' . sprintf( '%02d', $index + 1 ) . '</span>';
			if ( '' !== $row['thumb_html'] ) {
				$html .= '<a class="lk-equipment-media" href="' . $url . '" tabindex="-1" aria-hidden="true">' . $row['thumb_html'] . '</a>';
			}
			$html  .= '<div class="lk-equipment-meta">';
			$series = $show_series ? CanonicalProductFamilies::series_link( $row['id'] ) : null;
			if ( $series ) {
				$html .= '<a class="lk-equipment-brand" href="' . esc_url( $series['url'] ) . '">' . esc_html( $series['name'] ) . '</a> ';
			} elseif ( '' !== $row['brand'] ) {
				$html .= '<span class="lk-equipment-brand">' . esc_html( $row['brand'] ) . '</span> ';
			}
			$html .= '<a class="lk-model-card-link" href="' . $url . '"' . ( $current === $row['id'] ? ' aria-current="page"' : '' ) . '>' . esc_html( $row['model'] ) . '</a>';
			if ( '' !== $row['rating'] ) {
				$html .= ' <small>' . esc_html( $row['rating'] ) . '</small>';
			}
			$html .= '</div><div class="lk-inquiry-actions">' . DirectInquiryLink::compact_actions( $row['inquiry_context'] ) . '</div></li>';
		}
		return $html . '</ul>';
	}

	/**
	 * The family card's title: the data's series label, as the live page
	 * prints it ("ESA Series", "GoodWe BAT-C") — unless the label is the
	 * brand's own name and says nothing the brand line above doesn't: the
	 * SAJ CHS2 records carry product_series "SAJ", and the live all-in-one
	 * page printed their full model names ("SAJ CHS2-50K-T6-X", measured
	 * 2026-10-12; recheck 2026-10-14 found the deployed card reading just
	 * "SAJ").
	 *
	 * @param string $series The product's series label.
	 * @param string $brand  The product's brand name.
	 * @param string $title  The product's own name.
	 */
	public static function series_title( string $series, string $brand, string $title ): string {
		if ( '' !== $series && 0 !== strcasecmp( $series, $brand ) ) {
			return $series;
		}
		return $title;
	}

	/**
	 * The card's model line: the product's own first key figure plus the model
	 * — live's `.card-product` ("RS485 · GW60K-STS-G10",
	 * "Class B / 1.0 · DTSU666").
	 *
	 * @param array<int,array{key:string,label:string,value:string}> $facts The card facts.
	 * @param array<string, mixed>                                   $card    The card fields.
	 */
	private function selection_line( array $facts, array $card ): string {
		$first = (string) ( $facts[0]['value'] ?? '' );
		if ( '' === $first ) {
			$first = (string) ( \is_array( $card['stats'] ) ? ( $card['stats'][0]['value'] ?? '' ) : '' );
		}
		return '' !== $first ? $first . ' · ' . (string) $card['model'] : (string) $card['model'];
	}

	/**
	 * Public model picker response, one row per member.
	 *
	 * @param array<int> $ids The family's article ids.
	 * @return array<int, array<string, mixed>>
	 */
	private function family_payload( array $ids ): array {
		$payload = array();
		foreach ( $ids as $id ) {
			$card = $this->views->card_fields( (int) $id );
			if ( array() === $card ) {
				continue;
			}
			$product   = wc_get_product( (int) $id );
			$gated     = '' !== (string) ( $card['price']['url'] ?? '' );
			$facts     = $product instanceof WC_Product ? Materials::card_facts( $product, 4 ) : array();
			$factshtml = self::card_fact_rows( $facts );
			$image_id  = (int) ( $card['gallery'][0] ?? 0 );
			$image     = wp_get_attachment_image_src( $image_id, 'medium' );
			$context   = DirectInquiryLink::context( 'product-card', $product instanceof WC_Product ? $product : null );
			$payload[] = array(
				'quoteTitle'   => $context['title'],
				'quoteUrl'     => $product instanceof WC_Product ? PageUrls::product_contact( $product ) : Shortcodes::contact_page_url(),
				'whatsappUrl'  => ContactChannels::url( DirectInquiryLink::message( $context ) ),
				'id'           => (int) $id,
				'compareId'    => Publication::canonical_id( (int) $id ),
				/* translators: %s: product name. */
				'compareLabel' => sprintf( __( 'Compare: %s', 'linker-commerce' ), (string) $card['title'] ),
				'sku'          => (string) $card['sku'],
				'name'         => (string) $card['title'],
				'model'        => (string) $card['model'],
				'url'          => (string) get_permalink( (int) $id ),
				'image'        => $image[0] ?? '',
				'imageSrcset'  => $image ? (string) wp_get_attachment_image_srcset( $image_id, 'medium' ) : '',
				'imageWidth'   => $image[1] ?? 0,
				'imageHeight'  => $image[2] ?? 0,
				'priceHtml'    => $gated
					? '<a class="sf-card-price-login" data-card-gate rel="nofollow" href="' . esc_url( (string) $card['price']['url'] ) . '">' . esc_html( (string) $card['price']['html'] ) . '</a>'
					: '<span class="sf-card-price-net">' . esc_html( wp_strip_all_tags( (string) $card['price']['html'] ) ) . '</span>',
				'availability' => (string) $card['availability'],
				'addToCartUrl' => (string) $card['cta_url'],
				'selection'    => $this->selection_line( $facts, $card ),
				'factsHtml'    => $factshtml,
			);
		}
		return self::with_model_labels( $payload );
	}

	/**
	 * Lightweight picker rows for the family without building full member cards.
	 *
	 * @param array<int> $ids Family member ids.
	 * @return array<int,array<string,mixed>>
	 */
	private function pill_rows( array $ids ): array {
		$rows = array();
		foreach ( $ids as $id ) {
			$card = $this->views->card_fields( (int) $id );
			if ( array() === $card ) {
				continue;
			}
			$rows[] = array(
				'id'    => (int) $id,
				'model' => (string) $card['model'],
				'url'   => (string) get_permalink( (int) $id ),
			);
		}
		return self::with_model_labels( $rows );
	}

	/**
	 * Public family member rows for the on-demand archive picker.
	 *
	 * @param array<int> $ids Family member ids.
	 * @return array<int,array<string,mixed>>
	 */
	public function members_payload( array $ids ): array {
		$members = array();
		foreach ( $this->family_payload( $ids ) as $member ) {
			unset( $member['model'], $member['shortLabel'], $member['gridBadge'] );
			$members[] = $member;
		}
		return $members;
	}

	/**
	 * Format the public rating and distinguish equal-capacity models by their differing model tokens.
	 *
	 * @param array<int,array<string,mixed>> $rows Models in family order.
	 * @return array<int,array<string,mixed>>
	 */
	private static function with_model_labels( array $rows ): array {
		$groups = array();
		foreach ( $rows as $i => $row ) {
			$facts = SelectionFacts::for_product( $row['id'] );
			$label = $row['model'];
			foreach ( array( array( $facts->ac_power_kw, 'kW' ), array( $facts->ac_apparent_kva, 'kVA' ), array( $facts->nominal_kwh, 'kWh' ), array( $facts->usable_kwh, 'kWh' ) ) as list( $value, $unit ) ) {
				if ( is_numeric( $value ) ) {
					$label = ( ProductLanguage::is_de() ? wc_format_localized_decimal( (string) $value ) : (string) $value ) . ' ' . $unit;
					break;
				}
			}
			$sku                      = (string) get_post_meta( Publication::canonical_id( $row['id'] ), '_sku', true );
			$rows[ $i ]['gridBadge']  = GridThresholdPairs::threshold_badge( $sku );
			$rows[ $i ]['shortLabel'] = $label;
			$groups[ $label ][ $i ]   = explode( '-', $row['model'] );
		}
		foreach ( $groups as $models ) {
			if ( count( $models ) < 2 ) {
				continue;
			}
			$common = array_intersect( ...array_values( $models ) );
			foreach ( $models as $i => $parts ) {
				$suffix                    = implode( '-', array_diff( $parts, $common ) );
				$rows[ $i ]['shortLabel'] .= ' ' . ( '' === $suffix ? $rows[ $i ]['model'] : $suffix );
			}
		}
		return $rows;
	}

	/**
	 * Keep selected and primary models in view while preserving the power order in each group.
	 *
	 * @param array<int,array<string,mixed>> $rows     Family models.
	 * @param int                            $limit    Visible slots.
	 * @param int[]                          $required Models that must stay visible.
	 * @return array{list<array<string,mixed>>,list<array<string,mixed>>}
	 */
	private static function split_models( array $rows, int $limit, array $required ): array {
		$ids      = array_column( $rows, 'id' );
		$required = array_intersect( $ids, $required );
		$visible  = array_merge( $required, array_slice( array_diff( $ids, $required ), 0, $limit - count( $required ) ) );
		$groups   = array( array(), array() );
		foreach ( $rows as $row ) {
			$groups[ in_array( $row['id'], $visible, true ) ? 0 : 1 ][] = $row;
		}
		return $groups;
	}

	/**
	 * In-card model selection with a detail URL for unavailable family data.
	 *
	 * @param array<int,array<string,mixed>> $payload    Models and their ratings.
	 * @param int                            $current_id Selected model.
	 */
	private function family_picker( array $payload, int $current_id ): string {
		list( $visible, $more ) = self::split_models( $payload, 5, array( $current_id ) );
		$html                   = '<div class="sf-card-variants sf-card-pills-wrap">' . self::model_pills( $visible, $current_id );
		if ( $more ) {
			$html .= '<details class="sf-card-pills-more card-product-picker"><summary aria-label="' . esc_attr__( 'All models', 'linker-commerce' ) . '">+' . count( $more ) . '</summary><div class="sf-card-pills-drawer">' . self::model_pills( $more, $current_id ) . '</div></details>';
		}
		return $html . '</div>';
	}

	/**
	 * The archive's compact rating buttons, including each model's grid threshold.
	 *
	 * @param array<int,array<string,mixed>> $rows       Displayed models.
	 * @param int                            $current_id Selected model.
	 */
	private static function model_pills( array $rows, int $current_id ): string {
		$html = '';
		foreach ( $rows as $row ) {
			$html .= '<button type="button" class="sf-card-pill" title="' . esc_attr( $row['model'] ) . '" data-linker-select-product="' . (int) $row['id'] . '"' . ( $row['id'] === $current_id ? ' aria-current="true"' : '' ) . ' data-linker-model-url="' . esc_url( $row['url'] ) . '">' . esc_html( $row['shortLabel'] );
			if ( '' !== $row['gridBadge'] ) {
				$html .= ' <small>' . esc_html( $row['gridBadge'] ) . '</small>';
			}
			$html .= '</button>';
		}
		return $html;
	}
}

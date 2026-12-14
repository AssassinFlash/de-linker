<?php
/**
 * Specifications, product documents, compatibility and approved pairings.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use Linker\Commerce\Products\CompatibilityIndex;
use Linker\Commerce\Products\DocumentLibrary;
use Linker\Commerce\Products\DocumentLabels;
use Linker\Commerce\Products\Materials;
use Linker\Commerce\Products\Publication;
use Linker\Commerce\Products\SelectionFacts;
use Linker\Commerce\Storefront\BrandCompatibilityProfiles;
use Linker\Commerce\Storefront\CustomsLogistics;
use WC_Product;

/** Specifications, product documents, compatibility and approved pairings. */
final class ProductSpecifications {

	/**
	 * Use the current request's catalogue data.
	 *
	 * @param ActiveProduct $product Request-local published product view.
	 */
	public function __construct( private readonly ActiveProduct $product ) {}

	/** EU tariff and road transport reference for the current model. */
	public function pdp_customs_logistics(): string {
		$view = $this->product->current_view();
		if ( null === $view ) {
			return '';
		}
		$product = wc_get_product( Materials::source_product_id( (int) $view['id'] ) );
		return $product instanceof WC_Product ? CustomsLogistics::card( $product ) : '';
	}

	/**
	 * The technical data: the spec groups as the tab deck the page shows —
	 * one tab per group, one panel per tab, the first one open.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function pdp_specs( $atts = array() ): string {
		unset( $atts );
		$view  = $this->product->current_view();
		$html  = '';
		$decks = array();
		$group = \is_array( $view['spec_groups'] ?? null ) ? $view['spec_groups'] : array();
		if ( array() !== $group ) {
			foreach ( $group as $spec_group ) {
				$body = '<table class="pdp-stat-wrap"><tbody>';
				foreach ( $spec_group['rows'] as $row ) {
					$value = trim( (string) $row['value'] . ' ' . (string) $row['unit'] );
					$body .= '<tr class="pdp-stat-row"><th scope="row">' . esc_html( $row['label'] ) . '</th><td>' . esc_html( $value );
					if ( '' !== $row['note'] ) {
						$body .= '<div class="pdp-reading pdp-muted">' . esc_html( $row['note'] ) . '</div>';
					}
					$body .= '</td></tr>';
				}
				$body   .= '</tbody></table>';
				$decks[] = array(
					'title' => (string) $spec_group['title'],
					'body'  => $body,
				);
			}
		}
		if ( array() === $decks ) {
			$attributes = \is_array( $view['attributes'] ?? null ) ? $view['attributes'] : array();
			if ( array() !== $attributes ) {
				$body = '<table class="pdp-stat-wrap"><tbody>';
				foreach ( $attributes as $row ) {
					$body .= '<tr class="pdp-stat-row"><th scope="row">' . esc_html( $row['label'] ) . '</th><td>' . esc_html( $row['value'] ) . '</td></tr>';
				}
				$body   .= '</tbody></table>';
				$decks[] = array(
					'title' => __( 'Specifications', 'linker-commerce' ),
					'body'  => $body,
				);
			}
		}
		if ( array() === $decks ) {
			return '<p class="tv-empty-state">' . esc_html__( 'The specification table for this product is in preparation. Ask us for the datasheet.', 'linker-commerce' ) . '</p>';
		}
		$html .= '<div class="pdp-stats-layout">' . $this->stats_summary( $view, $group ) . '<div class="pdp-info-deck pdp-spec-deck pdp-all-panels">';
		$html .= '<div class="pdp-info-tabs" role="tablist" aria-label="' . esc_attr__( 'Specification group', 'linker-commerce' ) . '">';
		foreach ( $decks as $index => $deck ) {
			$html .= '<button type="button" id="pdp-spec-tab-' . $index . '" role="tab" aria-controls="pdp-spec-panel-' . $index . '" aria-selected="' . ( 0 === $index ? 'true' : 'false' ) . '" tabindex="' . ( 0 === $index ? '0' : '-1' ) . '">' . esc_html( $deck['title'] ) . '</button>';
		}
		$html .= '</div>';
		foreach ( $decks as $index => $deck ) {
			$html .= '<div class="pdp-info-panel" id="pdp-spec-panel-' . $index . '" role="tabpanel" aria-labelledby="pdp-spec-tab-' . $index . '" tabindex="0">'
				. '<details class="pdp-disclose pdp-tab-disclosure" open><summary>' . esc_html( $deck['title'] ) . CatalogueLinks::icon( 'chevron' ) . '</summary>'
				. '<div class="pdp-disclose-body pdp-reading">' . $deck['body'] . '</div></details></div>';
		}
		return $html . '</div></div>';
	}

	/**
	 * The technical data's summary column: the live page's `.pdp-stats-summary`
	 * — the claim's kicker, the highlighted specification rows as a stat wrap,
	 * and the "About these specifications" context. Empty as the live page
	 * leaves it when the product carries no claim and no highlighted rows.
	 *
	 * @param array<string, mixed>|null $view  The product's replica fields.
	 * @param array<mixed>              $group The spec groups.
	 */
	private function stats_summary( ?array $view, array $group ): string {
		$claim = \is_array( $view['stats_claim'] ?? null ) ? $view['stats_claim'] : array();
		$rows  = \is_array( $claim['cards'] ?? null ) ? $claim['cards'] : array();
		if ( array() === $claim && array() === $group ) {
			return '<div class="pdp-stats-summary"></div>';
		}
		$html = '<div class="pdp-stats-summary">';
		if ( '' !== (string) ( $claim['label'] ?? '' ) ) {
			$html .= '<p class="pdp-kicker">' . esc_html( (string) $claim['label'] ) . '</p>';
		}
		if ( array() !== $rows ) {
			$html .= '<dl class="pdp-stat-wrap">';
			foreach ( $rows as $row ) {
				$html .= '<div class="pdp-stat-row"><dt>' . esc_html( (string) $row['label'] ) . '</dt><dd>' . esc_html( (string) $row['value'] ) . '</dd></div>';
			}
			$html .= '</dl>';
		}
		if ( '' !== (string) ( $claim['title'] ?? '' ) || '' !== (string) ( $claim['body'] ?? '' ) ) {
			$html .= '<details class="pdp-stats-context"><summary>' . esc_html__( 'About these specifications', 'linker-commerce' ) . '</summary>';
			if ( '' !== (string) $claim['title'] ) {
				$html .= '<h3 class="pdp-section-title">' . esc_html( (string) $claim['title'] ) . '</h3>';
			}
			if ( '' !== (string) $claim['body'] ) {
				$html .= '<div class="pdp-reading pdp-muted">' . wp_kses_post( $claim['body'] ) . '</div>';
			}
			$html .= '</details>';
		}
		return $html . '</div>';
	}

	/**
	 * The project-fit section's body (#16 GAP-2): the intra-page navigation
	 * aside and one scenario block per `application_scenarios` entry.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function pdp_scenes( $atts = array() ): string {
		unset( $atts );
		$view      = $this->product->current_view();
		$scenarios = \is_array( $view['scenarios'] ?? null ) ? $view['scenarios'] : array();
		if ( array() === $scenarios ) {
			return '';
		}
		$html = '<p class="pdp-reading">' . esc_html(
			sprintf(
				/* translators: %s: product name. */
				__( "Scenarios that show which projects the %s belongs in, and the limits behind our engineers' recommendation.", 'linker-commerce' ),
				(string) $view['title']
			)
		) . '</p>';
		$index = 0;
		foreach ( $scenarios as $scenario ) {
			$kind  = 'application' === (string) ( $scenario['kind'] ?? '' ) ? __( 'Project scenario', 'linker-commerce' ) : __( 'Project note', 'linker-commerce' );
			$html .= '<div class="fit-scn">';
			$html .= '<header class="fit-head"><span class="fit-num">' . esc_html( sprintf( '%02d', $index + 1 ) ) . '</span>'
				. '<div><span class="fit-kind">' . esc_html( $kind ) . '</span>'
				. '<h3>' . esc_html( (string) $scenario['title'] ) . '</h3></div></header>';
			$html .= '<div class="pdp-info-deck pdp-project-deck pdp-all-panels">';
			$html .= '<div class="pdp-info-panel" id="pdp-project-' . $index . '-panel-0"><div class="fit-body">';
			if ( (int) $scenario['image'] > 0 ) {
				$html .= '<figure>' . wp_get_attachment_image( (int) $scenario['image'], 'large', false, array( 'alt' => (string) $scenario['title'] ) ) . '</figure>';
			}
			$html .= '<div class="fit-text">';
			if ( '' !== (string) $scenario['situation'] ) {
				$html .= '<p class="fit-lede">' . esc_html( (string) $scenario['situation'] ) . '</p>';
			}
			if ( '' !== (string) $scenario['fit'] ) {
				$html .= '<div class="fit-prose pdp-reading">' . wp_kses_post( wpautop( (string) $scenario['fit'] ) ) . '</div>';
			}
			$html .= '</div></div></div>';
			$html .= '<div class="pdp-info-panel" id="pdp-project-' . $index . '-panel-1"><div class="fit-checkwrap"><span class="fit-label">' . esc_html__( 'Limits for the configuration', 'linker-commerce' ) . '</span><ul class="fit-check">';
			foreach ( (array) $scenario['checklist'] as $check ) {
				$html .= '<li>' . esc_html( (string) $check ) . '</li>';
			}
			$html .= '</ul></div></div>';
			$html .= '<div class="pdp-info-panel" id="pdp-project-' . $index . '-panel-2"><aside class="fit-verdict"><span class="fit-label">' . esc_html__( "Linker's read", 'linker-commerce' ) . '</span>'
				. '<p>' . esc_html( (string) $scenario['verdict'] ) . '</p></aside></div>';
			$html .= '</div>';
			$html .= '</div>';
			++$index;
		}
		return $html;
	}

	/**
	 * The document cards: one card per hosted document of the product.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function pdp_downloads( $atts = array() ): string {
		unset( $atts );
		$view = $this->product->current_view();
		if ( null === $view ) {
			return '';
		}
		/**
		 * Current permitted documents from the existing page assembly.
		 *
		 * @var list<array{title:string,url:string,type:string,role:string,language:string}> $docs
		 */
		$docs = $view['downloads'];
		if ( array() === $docs ) {
			return '<p class="tv-empty-state">' . esc_html__( 'No documents are available for this product.', 'linker-commerce' ) . '</p>';
		}
		$rank = array(
			'datasheet' => 0,
			'manual'    => 1,
			'warranty'  => 2,
		);
		usort(
			$docs,
			static fn( array $left, array $right ): int =>
				( $rank[ DocumentLibrary::type( $left['type'], $left['role'] ) ] ?? 3 )
				<=> ( $rank[ DocumentLibrary::type( $right['type'], $right['role'] ) ] ?? 3 )
		);
		$html = '';
		foreach ( $docs as $document ) {
			$kind     = DocumentLibrary::type( $document['type'], $document['role'] );
			$language = DocumentLibrary::language( $document['language'] );
			$language = 'MUL' === $language ? __( 'Multilingual', 'linker-commerce' ) : $language;
			$title    = trim( $document['title'] );
			$title    = DocumentLabels::title( '' !== $title ? $title : DocumentLabels::kind_label( $kind ), null, $document['url'] );
			$meta     = array_filter(
				array(
					DocumentLabels::kind_label( $kind ),
					'PDF',
					$language,
				),
				static fn( string $part ): bool => '' !== $part
			);
			$html    .= '<a class="pdp-doc" data-doc-kind="' . esc_attr( $kind ) . '" data-doc-brand="' . esc_attr( (string) $view['brand'] ) . '" href="' . esc_url( (string) $document['url'] ) . '" target="_blank" rel="noopener">';
			$html    .= '<span class="pdp-doc-icon">' . CatalogueLinks::icon( 'file' ) . '</span>';
			$html    .= '<span class="grow">' . esc_html( $title )
				. ' <span class="pdp-doc-meta">' . esc_html( implode( ' · ', $meta ) ) . '</span>'
				. '</span>' . CatalogueLinks::icon( 'download' ) . '</a>';
		}
		return $html;
	}

	/**
	 * Help a customer check a storage pairing when the registry has no matching equipment.
	 *
	 * @param array<string,string>|string $atts Shortcode attributes.
	 */
	public function pdp_compatibility_check( $atts = array() ): string {
		unset( $atts );
		$view = $this->product->current_view();
		if ( ! $view ) {
			return '';
		}
		$id      = (int) $view['id'];
		$product = wc_get_product( $id );
		if ( ! $product instanceof WC_Product ) {
			return '';
		}
		$handoff      = DirectInquiryLink::handoff( 'product-sizing', $product );
		$device_class = SelectionFacts::for_product( $id )->device_class;
		$pairable     = in_array( $device_class, array( 'inverters', 'battery-systems', 'home-storage' ), true );
		$storage      = in_array( $device_class, array( 'battery-systems', 'home-storage' ), true );
		$model        = (string) $view['model'];
		$prompt       = $storage
			/* translators: %s: equipment model. */
			? sprintf( __( 'Which inverters are compatible with %s? Please include the manufacturer documentation.', 'linker-commerce' ), $model )
			/* translators: %s: equipment model. */
			: sprintf( __( 'Which equipment is compatible with %s? Please include the manufacturer documentation.', 'linker-commerce' ), $model );
		$ask    = '<button type="button" class="pdp-btn pdp-btn-secondary" data-pdp-ask data-ask-message="' . esc_attr( $prompt ) . '">' . esc_html__( 'Ask Genie', 'linker-commerce' ) . '</button>';
		$paired = linker_commerce_pdp_has_pairings();
		if ( $paired || ! $pairable || ( ! $storage && 'commercial' !== SelectionFacts::for_product( $id )->application ) ) {
			$matrix = $paired ? '' : self::matrix_link( $view['brand'], true );
			return '<div class="pdp-block sf-container pdp-compatibility-check">' . $handoff . '<div class="pdp-compatibility-actions">' . $ask . '</div>' . $matrix . '</div>';
		}
		$title = $storage ? __( 'Check inverter compatibility', 'linker-commerce' ) : __( 'Check system compatibility', 'linker-commerce' );
		$intro = $storage
			/* translators: %s: equipment model. */
			? sprintf( __( 'Find an inverter for %s or discuss your existing equipment with our team.', 'linker-commerce' ), $model )
			/* translators: %s: equipment model. */
			: sprintf( __( 'Check which equipment works with %s in your project.', 'linker-commerce' ), $model );
		$plan = add_query_arg(
			array(
				'step'       => 'equipment',
				'product_id' => Publication::canonical_id( $id ),
			),
			CatalogueLinks::configurator_page_url()
		);
		return '<section class="pdp-block sf-container pdp-compatibility-check"><h2 class="pdp-section-title">' . esc_html( $title ) . '</h2>'
			. '<p>' . esc_html( $intro ) . '</p>' . $handoff . '<div class="pdp-compatibility-actions">'
			. $ask
			. '<a class="pdp-btn pdp-btn-secondary" rel="nofollow" href="' . esc_url( $plan ) . '">' . esc_html__( 'Open configurator', 'linker-commerce' ) . '</a>'
			. '</div>' . self::matrix_link( $view['brand'] ) . '</section>';
	}

	/**
	 * The compatibility records: the pairing cards from the registry's
	 * relationships, in the order of the paired products' names, and the
	 * constraints the cited documents state.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function pdp_pairings( $atts = array() ): string {
		unset( $atts );
		$view = $this->product->current_view();
		if ( null === $view ) {
			return '';
		}
		$rows = CompatibilityIndex::for_product( (int) $view['id'] )['compatible'];
		return self::pairings_table( $rows, $view['brand'] );
	}

	/**
	 * Render the published local matrix entries.
	 *
	 * @param string $brand Optional product brand.
	 * @param bool   $require_brand Only show the accessory navigation when its brand page exists.
	 */
	public static function matrix_link( string $brand = '', bool $require_brand = false ): string {
		$url       = PageUrls::translated( 'inverter-battery-compatibility' );
		$brand_url = BrandCompatibilityProfiles::url( $brand );
		if ( $require_brand && '' === $brand_url ) {
			return '';
		}
		/* translators: %s: manufacturer name. */
		$link = '' === $brand_url ? '' : '<a class="pdp-matrix-link" href="' . esc_url( $brand_url ) . '">' . esc_html( sprintf( __( '%s compatibility', 'linker-commerce' ), $brand ) ) . '</a>';
		if ( '' !== $url ) {
			$link .= ' <a class="pdp-matrix-link" href="' . esc_url( $url ) . '">' . esc_html__( 'View full inverter & battery compatibility matrix', 'linker-commerce' ) . '</a>';
		}
		return '' === $link ? '' : '<div class="pdp-matrix-links">' . trim( $link ) . '</div>';
	}

	/** Accessible comparison table of manufacturer-released equipment.
	 *
	 * @param array<int,array<string,mixed>> $rows Published compatibility records.
	 * @param string                         $brand Product manufacturer.
	 */
	public static function pairings_table( array $rows, string $brand = '' ): string {
		if ( ! $rows ) {
			return '';
		}
		$html = '<div class="pdp-pairings-table-wrap"><table class="pdp-pairings-table"><thead><tr>';
		foreach ( array( __( 'Compatible model', 'linker-commerce' ), __( 'Category', 'linker-commerce' ), __( 'Rating', 'linker-commerce' ), __( 'Status & required accessory', 'linker-commerce' ) ) as $heading ) {
			$html .= '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		$html .= "</tr></thead>\n<tbody>";
		$notes = array();
		foreach ( $rows as $row ) {
			$status = 'released_with_accessory' === $row['verdict'] ? __( 'Released with accessory', 'linker-commerce' ) : __( 'Released', 'linker-commerce' );
			$media  = ! empty( $row['product_id'] ) ? ProductThumbnail::render( (int) $row['product_id'], 'pdp-pairing-media', (string) $row['name'] ) : '';
			$html  .= '<tr><th scope="row">' . $media . '<a class="pdp-pairing-link" href="' . esc_url( $row['url'] ) . '">' . esc_html( $row['name'] ) . '</a>';
			if ( '' !== $row['sku'] ) {
				$html .= ' <small class="pdp-pairing-sku">' . esc_html__( 'Item number', 'linker-commerce' ) . ' ' . esc_html( $row['sku'] ) . '</small>';
			}
			$html .= '</th><td>' . esc_html( $row['category'] ) . '</td><td>' . esc_html( $row['rating'] ) . '</td><td>' . esc_html( $status );
			foreach ( $row['accessories'] as $part ) {
				$html .= ' <a class="pdp-pairing-accessory" href="' . esc_url( $part['url'] ) . '">' . esc_html( $part['name'] ) . '</a>';
			}
			foreach ( $row['conditions'] as $condition ) {
				$notes[ $condition ] ??= count( $notes ) + 1;
				$n                     = (string) $notes[ $condition ];
				$html                 .= ' <sup><a href="#pdp-pairing-note-' . esc_attr( $n ) . '">[' . esc_html( $n ) . ']</a></sup>';
			}
			$html .= '</td></tr>';
		}
		$html .= '</tbody></table></div>';
		if ( $notes ) {
			$html .= '<ol class="pdp-pairing-footnote pdp-reading pdp-muted">';
			foreach ( $notes as $condition => $n ) {
				$html .= '<li id="pdp-pairing-note-' . esc_attr( (string) $n ) . '">' . esc_html( (string) $condition ) . '</li>';
			}
			$html .= '</ol>';
		}
		return $html . self::matrix_link( $brand );
	}
}

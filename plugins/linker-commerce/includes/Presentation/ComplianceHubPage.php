<?php
/**
 * Reviewed grid-connection guides for installers and EPCs.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use Linker\Commerce\Products\ProductLanguage;
use Linker\Commerce\Products\ToolkitRegistry;
use Linker\Commerce\Storefront\ComplianceHubs;

/** Server-rendered guides and the shared reference navigation. */
final class ComplianceHubPage {
	/** Register the native page shortcode. */
	public function register(): void {
		add_shortcode( 'linker_eu_grid_compliance_hub', array( $this, 'render' ) );
	}

	/** Guide navigation for the document library and compatibility pages.
	 *
	 * @param string $lang Page language.
	 */
	public static function links( string $lang ): string {
		return self::navigation( $lang, '', 'lk-compliance-links' );
	}

	/**
	 * Native links to the overview and four published children.
	 *
	 * @param string $lang Page language.
	 * @param string $current Selected topic ID.
	 * @param string $surface Navigation surface.
	 */
	private static function navigation( string $lang, string $current, string $surface ): string {
		$parent = ComplianceHubs::url( 'overview', $lang );
		if ( '' === $parent ) {
			return '';
		}
		$name = 'de' === $lang ? 'EU-Netzkonformität' : 'EU Grid Compliance';
		$tabs = array(
			'overview' => array(
				'url'   => $parent,
				'short' => $name,
			),
		) + ComplianceHubs::all( $lang );
		$html = '<nav class="' . esc_attr( $surface ) . '" aria-label="' . esc_attr( $name ) . '">';
		foreach ( $tabs as $id => $tab ) {
			if ( '' !== $tab['url'] ) {
				$href  = '' === $current ? wp_make_link_relative( $tab['url'] ) : $tab['url'];
				$html .= '<a href="' . esc_url( $href ) . '"' . ( $id === $current ? ' aria-current="page"' : '' ) . '>' . esc_html( $tab['short'] ) . '</a>';
			}
		}
		return $html . '</nav>';
	}

	/**
	 * Render a complete overview or topic from the reviewed edition.
	 *
	 * @param array<string,mixed>|string $atts Shortcode attributes.
	 */
	public function render( $atts = array() ): string {
		$id = 'overview';
		if ( is_array( $atts ) && isset( $atts['topic'] ) ) {
			$id = (string) $atts['topic'];
		}
		$lang = ProductLanguage::locale();
		$hub  = ComplianceHubs::find( $id, $lang );
		if ( ! $hub ) {
			return '';
		}
		do_action( 'litespeed_tag_add', 'PT.product' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- Native LiteSpeed product dependency.
		return $this->guide( $id, $lang, $hub );
	}

	/**
	 * Render one resolved guide edition.
	 *
	 * @param string              $id Topic ID.
	 * @param string              $lang Page language.
	 * @param array<string,mixed> $hub Published guide and its references.
	 */
	public function guide( string $id, string $lang, array $hub ): string {
		$de       = 'de' === $lang;
		$overview = 'overview' === $id;
		$name     = $de ? 'EU-Netzkonformität' : 'EU Grid Compliance';
		$cards    = ComplianceHubs::all( $lang );
		$html     = '<div class="lk-ch-page" id="linker-compliance-hub"><nav class="lk-ch-crumb" aria-label="' . esc_attr( $de ? 'Brotkrumennavigation' : 'Breadcrumb' ) . '"><a href="' . esc_url( PageUrls::home() ) . '">' . esc_html( $de ? 'Startseite' : 'Home' ) . '</a><span aria-hidden="true">/</span>';
		if ( ! $overview ) {
			$html .= '<a href="' . esc_url( ComplianceHubs::url( 'overview', $lang ) ) . '">' . esc_html( $name ) . '</a><span aria-hidden="true">/</span>';
		}
		$html .= '<span aria-current="page">' . esc_html( $overview ? $name : $cards[ $id ]['short'] ) . '</span></nav><header class="lk-ch-hero"><div class="lk-ch-kicker"><span>' . esc_html( $hub['eyebrow'] ) . '</span><small>' . esc_html( $de ? 'Stand: 11/2026' : 'Checked: 2026-11' ) . '</small></div><h1>' . esc_html( $hub['title'] ) . '</h1><div class="lk-ch-lead">';
		foreach ( $hub['lead_paragraphs'] as $text ) {
			$html .= '<p>' . esc_html( $text ) . '</p>';
		}
		$html .= '</div>' . self::navigation( $lang, $id, 'lk-ch-subnav' ) . '</header><div class="lk-ch-thresholds">';
		foreach ( $hub['threshold_cards'] as $threshold ) {
			$html .= '<article><strong>' . esc_html( $threshold['metric'] ) . '</strong><h2>' . esc_html( $threshold['label'] ) . '</h2><p>' . esc_html( $threshold['detail'] ) . '</p></article>';
		}
		$html .= '</div>';
		$html .= self::guide_toolkit( $id, $de );
		if ( $overview ) {
			$html .= '<section class="lk-ch-topics"><h2>' . esc_html( $de ? 'Leitfäden nach Planungsthema' : 'Guides by project decision' ) . '</h2><div>';
			foreach ( $cards as $card ) {
				$html .= '<article><small>' . esc_html( $card['short'] ) . ' · ' . esc_html( (string) $card['grid_series'] . ( $de ? ' netzgekoppelte Serien' : ' grid-connected series' ) ) . '</small><h3>' . esc_html( $card['scope'] ) . '</h3><p>' . esc_html( $card['summary'] ) . '</p><a href="' . esc_url( $card['url'] ) . '">' . esc_html( $de ? 'Leitfaden öffnen' : 'Read the guide' ) . ' <span aria-hidden="true">↗</span></a></article>';
			}
			$html .= '</div></section>';
		}
		$html .= '<section class="lk-ch-steps"><h2>' . esc_html( $de ? 'Vorgehen für das Projekt' : 'Project filing steps' ) . '</h2><ol>';
		foreach ( $hub['workflow_steps'] as $step ) {
			$html .= '<li><span aria-hidden="true">' . esc_html( $step['step'] ) . '</span><h3>' . esc_html( $step['title'] ) . '</h3><p>' . esc_html( $step['detail'] ) . '</p></li>';
		}
		$html .= '</ol></section>';
		foreach ( $hub['tables'] as $table ) {
			$html .= self::table( $table, $hub['models'] );
		}
		$html .= '<details class="lk-ch-checklist"><summary>' . esc_html( $de ? 'Prüfliste vor der Inbetriebnahme' : 'Pre-commissioning checklist' ) . '</summary><ul>';
		foreach ( $hub['checklist'] as $check ) {
			$html .= '<li>' . esc_html( $check ) . '</li>';
		}
		$html .= '</ul></details>' . self::assets( $hub, $de );
		$html .= '<section id="compliance-faq" class="lk-ch-faq"><h2>' . esc_html( $de ? 'Fragen aus der Projektplanung' : 'Project questions' ) . '</h2>';
		foreach ( $hub['faqs'] as $faq ) {
			$html .= '<details class="lk-faq-item"><summary><span>' . esc_html( $faq['question'] ) . '</span><i aria-hidden="true"></i></summary><p>' . esc_html( $faq['answer'] ) . '</p></details>';
		}
		$html .= '</section>' . DirectInquiryLink::handoff( 'compliance' ) . ExternalAuthorityProof::middleman_stage( $lang, true ) . '<footer class="lk-ch-footer"><p>' . esc_html( $hub['disclaimer'] ) . '</p><nav aria-label="' . esc_attr( $de ? 'Planungswerkzeuge' : 'Planning tools' ) . '">';
		$paths = array(
			'inverter-battery-compatibility'           => $de ? 'Kompatibilitätsmatrix' : 'Compatibility matrix',
			'inverter-battery-compatibility/goodwe'    => 'GoodWe',
			'inverter-battery-compatibility/saj'       => 'SAJ',
			'inverter-battery-compatibility/pylontech' => 'Pylontech',
			'faq-download'                             => $de ? 'Dokumente & Planungsvorlagen' : 'Documents and engineering toolkit',
			'compare-products'                         => $de ? 'Produkte vergleichen' : 'Compare products',
		);
		foreach ( $paths as $path => $title ) {
			$url = PageUrls::translated( $path, $lang );
			if ( '' !== $url ) {
				$html .= '<a href="' . esc_url( $url ) . '">' . esc_html( $title ) . '</a>';
			}
		}
		return $html . '</nav></footer></div>';
	}

	/**
	 * Semantic, keyboard-scrollable engineering table.
	 *
	 * @param array<string,mixed>       $table  Table copy and cell rows.
	 * @param list<array<string,mixed>> $models Published models referenced in this guide.
	 */
	private static function table( array $table, array $models ): string {
		$id   = 'lk-ch-' . $table['table_id'];
		$html = '<section class="lk-ch-table-section" aria-labelledby="' . esc_attr( $id ) . '"><h2 id="' . esc_attr( $id ) . '">' . esc_html( $table['title'] ) . '</h2><div class="lk-ch-table-card"><div class="lk-ch-table-scroll" role="region" aria-labelledby="' . esc_attr( $id ) . '" tabindex="0"><table><thead><tr>';
		foreach ( $table['columns'] as $col ) {
			$html .= '<th scope="col">' . esc_html( $col ) . '</th>';
		}
		$html .= '</tr></thead><tbody>';
		foreach ( $table['rows'] as $row ) {
			$html .= '<tr>';
			foreach ( $row as $i => $text ) {
				if ( 0 === $i ) {
					// Threshold rows name the equipment in their second column; the other tables name it in the row header.
					$equipment = 'vde_threshold_matched_models' === $table['table_id'] ? $row[1] : $text;
					$thumb     = self::row_thumbnail( $equipment, $models );
					$html     .= '<th scope="row">' . ( '' === $thumb ? esc_html( $text ) : '<span class="lk-ch-table-model">' . $thumb . '<span>' . esc_html( $text ) . '</span></span>' ) . '</th>';
					continue;
				}
				$status  = ComplianceHubs::classify_status( $text );
				$content = (string) preg_replace( '/\b(ZE-[A-Z0-9]{4}-[A-Z0-9]{4}-[0-9]{4}|[0-9]{4} [0-9]{2} [0-9]{2}|UN 348[01])\b/u', '<code>$1</code>', esc_html( $text ) );
				$html   .= '<td>' . ( $status ? '<span class="lk-ch-status ' . esc_attr( $status ) . '"><i aria-hidden="true"></i>' . $content . '</span>' : $content ) . '</td>';
			}
			$html .= '</tr>';
		}
		return $html . '</tbody></table></div></div></section>';
	}

	/**
	 * Match an exact nameplate first, then a named family to one of this guide's actual models.
	 *
	 * @param string                    $label  Model or series cell.
	 * @param list<array<string,mixed>> $models Released equipment in editorial order.
	 */
	private static function row_thumbnail( string $label, array $models ): string {
		$matched = null;
		preg_match_all( '/\b[A-Z]{2,}\d*(?:-[A-Z0-9]+)*\b/', $label, $series );
		foreach ( $models as $model ) {
			if ( '' === $model['thumb_url'] ) {
				continue;
			}
			if ( false !== stripos( $label, $model['model'] ) ) {
				$matched = $model;
				break;
			}
			if ( null === $matched ) {
				// SAJ inserts the kW class between the family and edition, e.g. HS2-10K-T2-X in the HS2-T2-X series.
				$series_code = (string) preg_replace( '/-[0-9]+(?:\.[0-9]+)?K-/', '-', $model['model'] );
				foreach ( $series[0] as $family ) {
					// AC and DC describe a connection, not a manufacturer's series.
					if ( in_array( $family, array( 'AC', 'DC' ), true ) ) {
						continue;
					}
					if ( str_starts_with( $series_code . '-', $family . '-' ) || str_contains( '-' . $series_code . '-', '-' . $family . '-' ) ) {
						$matched = $model;
						break;
					}
				}
			}
		}
		if ( null === $matched ) {
			return '';
		}
		$alt = trim( (string) ( $matched['brand'] ?? '' ) . ' ' . (string) $matched['model'] );
		return '<img class="lk-ch-row-thumb" src="' . esc_url( $matched['thumb_url'] ) . '" alt="' . esc_attr( '' !== $alt ? $alt : $label ) . '" width="40" height="40" loading="lazy" decoding="async">';
	}

	/**
	 * Cards use the same localized published records as the public product pages.
	 *
	 * @param array<string,mixed> $hub Resolved product and document references.
	 * @param bool                $de German labels.
	 */
	private static function assets( array $hub, bool $de ): string {
		$labels = $de ? array(
			'blocked_de'        => 'Nicht für DE',
			'ptcer'             => 'Prototypenbestätigung',
			'zerez_pdf_inquiry' => 'ZEREZ aktiv · PDF auf Anfrage',
			'hosted_vde'        => 'VDE-PDF hinterlegt',
			'ht'                => '4110-PDF · Registerstand prüfen',
			'chs2'              => '4105-PDF · 4110 im ZEREZ',
		) : array(
			'blocked_de'        => 'Not for DE',
			'ptcer'             => 'Prototype confirmation',
			'zerez_pdf_inquiry' => 'ZEREZ active · PDF on inquiry',
			'hosted_vde'        => 'Hosted VDE PDF',
			'ht'                => '4110 PDF · check register revision',
			'chs2'              => '4105 PDF · 4110 in ZEREZ',
		);
		$html   = '<section><h2>' . esc_html( $de ? 'Zugehörige Modelle' : 'Referenced models' ) . '</h2><div class="lk-ch-models">';
		foreach ( $hub['models'] as $model ) {
			$html .= '<article>';
			if ( '' !== $model['thumb_url'] ) {
				$html .= '<div class="lk-ch-photo"><img src="' . esc_url( $model['thumb_url'] ) . '" alt="' . esc_attr( trim( $model['brand'] . ' ' . $model['model'] ) ) . '" width="80" height="80" loading="lazy" decoding="async"></div>';
			}
			$html .= '<div><small>' . esc_html( $model['brand'] ) . '</small> <a class="lk-model-card-link" href="' . esc_url( $model['url'] ) . '">' . esc_html( $model['model'] ) . '</a>';
			if ( '' !== $model['rating'] ) {
				$html .= ' <span class="lk-ch-rating">' . esc_html( $model['rating'] ) . '</span>';
			}
			$html .= '</div>';
			if ( isset( $labels[ $model['status'] ] ) ) {
				$state = 'blocked_de' === $model['status'] ? 'blocked' : ( 'hosted_vde' === $model['status'] ? 'verified' : 'caution' );
				$html .= '<span class="lk-ch-status ' . esc_attr( $state ) . '"><i aria-hidden="true"></i>' . esc_html( $labels[ $model['status'] ] ) . '</span>';
			}
			$html .= '<div class="lk-ch-model-actions">' . DirectInquiryLink::compact_actions( $model['context'] ) . '</div></article>';
		}
		$html .= '</div></section><section><h2>' . esc_html( $de ? 'Hinterlegte Herstellerunterlagen' : 'Hosted manufacturer documents' ) . '</h2><div class="lk-ch-pdfs">';
		foreach ( $hub['pdfs'] as $pdf ) {
			$title = str_replace( 'Baumusterprüfbescheinigung', 'Baumusterprüf<wbr>bescheinigung', esc_html( $pdf['title'] ) );
			$html .= '<a href="' . esc_url( $pdf['url'] ) . '" target="_blank" rel="noopener"><span>' . $title . '</span> <small>PDF ↗</small></a>';
		}
		return $html . '</div></section>';
	}

	/**
	 * Topic-specific 8-page bilingual PDF strip from the registered engineering toolkit.
	 *
	 * @param string $id Topic ID.
	 * @param bool   $de German page edition.
	 */
	private static function guide_toolkit( string $id, bool $de ): string {
		$guides = array(
			'zerez-id-nelev-4'            => array(
				'section_id' => 'zerez-toolkit-guide',
				'en_file'    => 'linker-eu-zerez-id-nelev-4-compliance-2026-en.pdf',
				'de_file'    => 'linker-eu-zerez-id-nelev-4-leitfaden-2026-de.pdf',
				'heading_en' => '8-page ZEREZ-ID & NELEV § 4 guide (PDF)',
				'heading_de' => '8-Seiten-Praxisleitfaden als PDF',
			),
			'enwg-14a-solarspitzengesetz' => array(
				'section_id' => 'enwg-14a-toolkit-guide',
				'en_file'    => 'linker-eu-enwg-14a-solarspitzengesetz-guide-2026-en.pdf',
				'de_file'    => 'linker-eu-enwg-14a-solarspitzengesetz-leitfaden-2026-de.pdf',
				'heading_en' => '8-page EnWG § 14a & Solarspitzengesetz guide (PDF)',
				'heading_de' => '8-Seiten-Leitfaden § 14a EnWG & Solarspitzengesetz (PDF)',
			),
		);
		if ( ! isset( $guides[ $id ] ) ) {
			return '';
		}
		$guide   = $guides[ $id ];
		$primary = ToolkitRegistry::find_by_filename( $de ? $guide['de_file'] : $guide['en_file'] );
		$alt     = ToolkitRegistry::find_by_filename( $de ? $guide['en_file'] : $guide['de_file'] );
		if ( null === $primary ) {
			return '';
		}
		$heading = $de ? $guide['heading_de'] : $guide['heading_en'];
		$summary = (string) $primary['description'];
		$meta    = $de
			? 'PDF · 8 Seiten · Rev. ' . (string) $primary['revision'] . ' · ' . (string) $primary['doc_code']
			: 'PDF · 8 pages · Rev. ' . (string) $primary['revision'] . ' · ' . (string) $primary['doc_code'];
		$cta     = $de ? '8-Seiten-PDF laden' : 'Download 8-page PDF';
		$html    = '<section id="' . esc_attr( $guide['section_id'] ) . '" class="lk-ch-toolkit" aria-labelledby="lk-ch-toolkit-title">'
			. '<div class="lk-ch-toolkit-copy"><p class="lk-ch-toolkit-meta">' . esc_html( $meta ) . '</p>'
			. '<h2 id="lk-ch-toolkit-title">' . esc_html( $heading ) . '</h2><p>' . esc_html( $summary ) . '</p></div>'
			. '<div class="lk-ch-toolkit-actions">'
			. '<a class="lk-ch-toolkit-cta" href="' . esc_url( (string) $primary['url'] ) . '" target="_blank" rel="noopener">'
			. esc_html( $cta ) . ' <span aria-hidden="true">→</span></a>';
		if ( null !== $alt ) {
			$alt_label = $de ? 'EN-Ausgabe (PDF)' : 'DE edition (PDF)';
			$html     .= '<a class="lk-ch-toolkit-alt" href="' . esc_url( (string) $alt['url'] ) . '" hreflang="' . esc_attr( (string) $alt['lang'] ) . '" target="_blank" rel="noopener">'
				. esc_html( $alt_label ) . ' <span aria-hidden="true">↗</span></a>';
		}
		return $html . '</div></section>';
	}
}

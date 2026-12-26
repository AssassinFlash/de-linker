<?php
/**
 * On-site authority proof, external publications and verified corporate records.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use WP_Post;

/** Variant C authority proof surfaces shared by the public engineering pages. */
final class ExternalAuthorityProof {

	/** Canonical URL of the EnergyTech engineering feature. */
	public const ENERGYTECH_PUBLICATION_URL = 'https://www.energytech.com/renewables/article/55424197/how-to-keep-rooftop-solar-running-during-a-commercial-power-outage';

	/** Headline of the EnergyTech engineering feature. */
	public const ENERGYTECH_PUBLICATION_TITLE = 'How to Keep Rooftop Solar Running During a Commercial Power Outage';

	/** DOI URL of the Mendeley Data reference dataset. */
	public const MENDELEY_DATASET_DOI_URL = 'https://doi.org/10.17632/hr3xxt24r8.1';

	/** DOI URL of the CERN Zenodo reference archive. */
	public const ZENODO_DATASET_DOI_URL = ContactChannels::DIRECTORY_ZENODO;

	/** Public URL of the Model Context Protocol server registry entry. */
	public const MCP_REGISTRY_SERVER_URL = ContactChannels::DIRECTORY_MCPSERVERS_ORG;

	/**
	 * Whether the shared authority stylesheet was printed in this request.
	 *
	 * @var bool
	 */
	private static bool $styles_printed = false;

	/**
	 * Register the front-end hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'wp_head', array( self::class, 'print_styles' ), 28 );
		add_filter( 'the_content', array( self::class, 'append_page_sections' ), 14 );
	}

	/**
	 * Print the shared authority proof styles once per request.
	 *
	 * @return void
	 */
	public static function print_styles(): void {
		if ( self::$styles_printed ) {
			return;
		}
		if ( function_exists( 'is_front_page' ) && is_front_page() ) {
			return;
		}
		$queried = function_exists( 'get_queried_object' ) ? get_queried_object() : null;
		if ( $queried instanceof WP_Post ) {
			$allowed_post = 'post' === $queried->post_type && in_array( $queried->post_name, array( 'commercial-solar-backup-retrofit-europe', 'gewerbe-pv-notstrom-nachruesten' ), true );
			if ( 'page' !== $queried->post_type && ! $allowed_post ) {
				return;
			}
		} elseif ( function_exists( 'is_singular' ) && ! is_singular( array( 'page', 'post' ) ) ) {
			return;
		}
		self::$styles_printed = true;
		$css                  = <<<'CSS'
.lk-mm-stage{margin:2rem 0;padding:1.5rem;background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px}
.lk-mm-head{margin-bottom:0.25rem}
.lk-mm-eyebrow{margin:0 0 0.35rem;font-size:0.74rem;font-weight:700;letter-spacing:0.06em;text-transform:uppercase;color:#1d4ed8}
.lk-mm-head h2{margin:0;font-size:1.45rem;line-height:1.3;color:#0f172a}
.lk-mm-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:0.875rem;margin-top:1rem}
@media (max-width:1024px){.lk-mm-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media (max-width:640px){.lk-mm-grid{grid-template-columns:1fr}}
.lk-mm-card{display:flex;flex-direction:column;gap:0.4rem;background:#fff;border:1px solid #cbd5e1;border-radius:10px;padding:1rem;text-decoration:none;color:#0f172a}
.lk-mm-card:hover{border-color:#1d4ed8;box-shadow:0 4px 12px rgba(15,23,42,0.07)}
.lk-mm-card strong{font-size:1.02rem;line-height:1.3;color:#0f172a}
.lk-mm-card > span:not(.lk-mm-badge){font-size:0.86rem;line-height:1.5;color:#475569}
.lk-mm-badge{font-size:0.72rem;font-weight:700;text-transform:uppercase;color:#1d4ed8;letter-spacing:0.04em}
.lk-mm-doi-bar{margin-top:1rem;padding-top:0.875rem;border-top:1px solid #e2e8f0;display:flex;flex-wrap:wrap;gap:0.75rem 1.25rem;align-items:center;font-size:0.82rem;color:#475569}
.lk-mm-doi-bar a{color:#1d4ed8;text-decoration:none;font-weight:600}
.lk-ep-ext{margin-top:2.25rem}
.lk-ep-ext-head{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:baseline;gap:0.75rem;margin-bottom:1rem}
.lk-ep-ext-head h2{margin:0;font-size:1.35rem;line-height:1.3;color:#0f172a}
.lk-ep-ext-profile{font-size:0.85rem;font-weight:600;color:#1d4ed8;text-decoration:none}
.lk-ep-ext-featured{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:1rem}
@media (max-width:820px){.lk-ep-ext-featured{grid-template-columns:1fr}}
.lk-ep-ext-card{display:flex;flex-direction:column;justify-content:space-between;padding:1.25rem;background:#f8fafc;border:1px solid #cbd5e1;border-radius:12px}
.lk-ep-ext-card h3{margin:0.25rem 0 0.5rem;font-size:1.05rem;line-height:1.35;color:#0f172a}
.lk-ep-ext-card p{margin:0;font-size:0.88rem;line-height:1.55;color:#334155}
.lk-ep-ext-card > a{margin-top:0.9rem;font-size:0.85rem;font-weight:600;color:#1d4ed8;text-decoration:none}
.lk-ep-ext-meta{display:flex;flex-wrap:wrap;gap:0.5rem;align-items:center;font-size:0.75rem;color:#475569;margin-bottom:0.5rem}
.lk-ep-ext-pill{background:#dbeafe;color:#1e40af;font-weight:700;padding:0.15rem 0.5rem;border-radius:999px;font-size:0.7rem;text-transform:uppercase}
.lk-ep-ext-drawer{margin-top:0.875rem;border:1px solid #e2e8f0;border-radius:10px;background:#fff;padding:0.75rem 1rem}
.lk-ep-ext-drawer > summary{cursor:pointer;font-weight:600;font-size:0.88rem;color:#0f172a}
.lk-ep-ext-archive{list-style:none;margin:0.75rem 0 0;padding:0;display:grid;gap:0.625rem}
.lk-ep-ext-archive li{padding-top:0.625rem;border-top:1px solid #f1f5f9;display:flex;flex-wrap:wrap;justify-content:space-between;gap:0.5rem;align-items:baseline;font-size:0.85rem}
.lk-ep-ext-archive a{color:#1d4ed8;font-weight:600;text-decoration:none}
.lk-ab-trust{padding:3.25rem 0;background:#f8fafc;border-top:1px solid #e2e8f0;border-bottom:1px solid #e2e8f0}
.lk-ab-trust-wrap{max-width:1200px;margin:0 auto;padding:0 1.5rem}
.lk-ab-trust-head{margin-bottom:1.5rem}
.lk-ab-trust-head h2{margin:0;font-size:1.75rem;line-height:1.25;color:#0f172a}
.lk-ab-trust-eyebrow{font-size:0.75rem;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;color:#1d4ed8;display:block;margin-bottom:0.35rem}
.lk-ab-trust-layout{display:grid;grid-template-columns:5fr 7fr;gap:1.25rem;align-items:stretch}
@media (max-width:920px){.lk-ab-trust-layout{grid-template-columns:1fr}}
.lk-ab-legal-card{background:#0f172a;color:#f8fafc;border-radius:14px;padding:1.5rem;display:flex;flex-direction:column;justify-content:space-between}
.lk-ab-legal-card .lk-ab-trust-eyebrow{margin:0 0 0.25rem;color:#93c5fd}
.lk-ab-legal-card dl{margin:1rem 0;display:grid;gap:0.65rem;font-size:0.88rem}
.lk-ab-legal-card dt{color:#94a3b8;font-size:0.74rem;text-transform:uppercase;letter-spacing:0.05em}
.lk-ab-legal-card dd{margin:0.1rem 0 0;color:#f8fafc;font-weight:500}
.lk-ab-legal-links{display:flex;flex-wrap:wrap;gap:0.5rem 1rem;padding-top:0.875rem;border-top:1px solid rgba(148,163,184,0.22);font-size:0.8rem}
.lk-ab-legal-links a{color:#93c5fd;text-decoration:none;font-weight:600}
.lk-ab-dir-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0.875rem}
@media (max-width:600px){.lk-ab-dir-grid{grid-template-columns:1fr}}
.lk-ab-dir-card{background:#fff;border:1px solid #cbd5e1;border-radius:12px;padding:1.125rem;display:flex;flex-direction:column;justify-content:space-between;text-decoration:none;color:#0f172a}
.lk-ab-dir-card:hover{border-color:#1d4ed8;box-shadow:0 4px 12px rgba(15,23,42,0.07)}
.lk-ab-dir-card strong{font-size:0.98rem;line-height:1.3;color:#0f172a}
.lk-ab-dir-card span{margin-top:0.4rem;font-size:0.82rem;color:#475569}
.lk-ab-press-card{margin-top:1.125rem;background:#fff;border:1px solid #cbd5e1;border-left:4px solid #1d4ed8;border-radius:12px;padding:1.25rem 1.5rem;display:flex;align-items:center;justify-content:space-between;gap:1.25rem 1.75rem}
@media (max-width:820px){.lk-ab-press-card{flex-direction:column;align-items:flex-start;padding:1.125rem 1.25rem}}
.lk-ab-press-body{min-width:0;max-width:780px}
.lk-ab-press-meta{display:flex;flex-wrap:wrap;align-items:center;gap:0.45rem 0.65rem;margin-bottom:0.45rem;font-size:0.78rem;color:#475569}
.lk-ab-press-pill{background:#dbeafe;color:#1e40af;font-weight:700;padding:0.15rem 0.55rem;border-radius:999px;font-size:0.7rem;letter-spacing:0.04em;text-transform:uppercase}
.lk-ab-press-venue{font-weight:600;color:#0f172a}
.lk-ab-press-title{margin:0 0 0.35rem;font-size:1.06rem;line-height:1.35;color:#0f172a}
.lk-ab-press-copy{margin:0;font-size:0.87rem;line-height:1.55;color:#334155}
.lk-ab-press-link{flex-shrink:0;display:inline-flex;align-items:center;gap:0.35rem;min-height:2.75rem;padding:0.55rem 1rem;background:#eff6ff;border:1px solid #bfdbfe;border-radius:8px;color:#1d4ed8;font-size:0.85rem;font-weight:600;text-decoration:none;white-space:nowrap}
.lk-ab-press-link:hover{background:#dbeafe;border-color:#1d4ed8;color:#1e40af}
@media (max-width:420px){.lk-ab-press-link{white-space:normal}}
.lk-bk-companion{margin:1.75rem 0;padding:1.25rem 1.35rem;background:#f8fafc;border:1px solid #cbd5e1;border-left:4px solid #1d4ed8;border-radius:10px}
.lk-bk-eyebrow{margin:0 0 0.35rem;font-size:0.74rem;font-weight:700;letter-spacing:0.06em;text-transform:uppercase;color:#1d4ed8}
.lk-bk-title{margin:0 0 0.45rem;font-size:1.05rem;line-height:1.35;color:#0f172a}
.lk-bk-copy{margin:0;font-size:0.88rem;line-height:1.55;color:#334155}
.lk-bk-links{margin-top:0.75rem;display:flex;flex-wrap:wrap;gap:0.75rem 1.25rem;font-size:0.86rem;font-weight:600}
.lk-bk-links a{color:#1d4ed8;text-decoration:none}
CSS;
		echo '<style id="linker-authority-proof-css">' . $css . "</style>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static stylesheet rules.
	}

	/**
	 * System sizing stage with verified commercial storage destinations.
	 *
	 * @param string $lang      Page language.
	 * @param bool   $with_dois Whether to cite the two open reference datasets.
	 * @return string
	 */
	public static function middleman_stage( string $lang, bool $with_dois = true ): string {
		$de      = 'de' === $lang;
		$storage = PageUrls::translated( 'solution/commercial-storage', $lang );
		$utility = PageUrls::translated( 'solution/utility-storage', $lang );
		$series  = PageUrls::translated( 'products', $lang );
		if ( '' === $storage && '' === $utility && '' === $series ) {
			return '';
		}
		$cards = array(
			array(
				'url'   => $storage,
				'badge' => $de ? '30 kW – 5 MWh · Gewerbe' : '30 kW – 5 MWh · C&I',
				'title' => $de ? 'Gewerbliche Speicherlösungen' : 'Commercial & Industrial Storage',
				'copy'  => $de
					? 'Lastspitzenkappung, steuerbare Lasten nach EnWG § 14a und dreiphasige STS/ATS-Notstromkonzepte.'
					: 'Peak shaving, EnWG § 14a controllable loads, and three-phase STS/ATS backup architectures.',
			),
			array(
				'url'   => $utility,
				'badge' => $de ? '200 kWh – 5 MWh+ · Mittelspannung' : '200 kWh – 5 MWh+ · MV',
				'title' => $de ? 'Großspeicher-Systemlösungen' : 'Utility-Scale Storage Systems',
				'copy'  => $de
					? 'Mehrkabinett-LFP-Auslegung sowie Mittelspannungs-Projektierung nach VDE-AR-N 4110 und EN 50549-2.'
					: 'Multi-cabinet LFP configurations and VDE-AR-N 4110 / EN 50549-2 medium-voltage project engineering.',
			),
			array(
				'url'   => PageUrls::product_category( 'commercial-storage', 'gewerbespeicher', $lang ),
				'badge' => $de ? 'Gewerbespeicher-Kategorie' : 'C&I Equipment Category',
				'title' => $de ? 'Gewerbespeicher & Hybrid-Systeme' : 'Commercial Storage Equipment',
				'copy'  => $de ? 'Direktzugang zu dreiphasigen C&I-Speicherschränken, Hybrid-Wechselrichtern und Leistungszählern.' : 'Direct access to three-phase C&I battery cabinets, hybrid inverters, and commercial power meters.',
			),
			array(
				'url'   => $series,
				'badge' => 'GoodWe · SAJ · Pylontech',
				'title' => $de ? 'Alle Geräteserien (30 kW – 5 MWh)' : 'All Equipment Series (30 kW – 5 MWh)',
				'copy'  => $de
					? 'Hybrid-Wechselrichter, C&I-LFP-Speicherschränke, BMS-Steuereinheiten und geprüfte Netzzertifikate.'
					: 'Compare hybrid inverters, C&I outdoor LFP cabinets, BMS controllers, and verified grid certificates.',
			),
		);
		$html  = '';
		foreach ( $cards as $card ) {
			if ( '' === $card['url'] ) {
				continue;
			}
			$html .= '<a class="lk-mm-card" href="' . esc_url( $card['url'] ) . '"><span class="lk-mm-badge">' . esc_html( $card['badge'] ) . '</span><strong>' . esc_html( $card['title'] ) . '</strong><span>' . esc_html( $card['copy'] ) . '</span></a>';
		}
		if ( '' === $html ) {
			return '';
		}
		$stage  = '<section class="lk-mm-stage" aria-label="' . esc_attr( $de ? 'Systemauslegung und Speicherlösungen' : 'System sizing and storage solutions' ) . '">';
		$stage .= '<div class="lk-mm-head"><p class="lk-mm-eyebrow">' . esc_html( $de ? 'SYSTEMAUSLEGUNG & PROJEKTÜBERGANG' : 'SYSTEM SIZING & COMMERCIAL DEPLOYMENT' ) . '</p><h2>' . esc_html( $de ? 'Vom technischen Nachweis zur passenden Speicherlösung' : 'Move from grid verification to matched storage hardware' ) . '</h2></div>';
		$stage .= '<div class="lk-mm-grid">' . $html . '</div>';
		if ( $with_dois ) {
			$stage .= '<div class="lk-mm-doi-bar"><span>' . esc_html( $de ? 'Offene Referenzdatensätze und API-Kataloge:' : 'Open reference datasets and API catalogs:' ) . '</span>';
			$stage .= '<a href="' . esc_url( self::ZENODO_DATASET_DOI_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( 'CERN Zenodo · DOI 10.5281/zenodo.24770020' ) . '</a>';
			$stage .= '<a href="' . esc_url( self::MENDELEY_DATASET_DOI_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( 'Elsevier Mendeley Data · DOI 10.17632/hr3xxt24r8.1' ) . '</a>';
			$stage .= '<a href="' . esc_url( ContactChannels::DIRECTORY_APIS_IO ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( 'APIs.io · EU C&I BESS Grid Compliance API' ) . '</a>';
			$stage .= '</div>';
		}
		return $stage . '</section>';
	}

	/**
	 * Variant C featured external publications and collapsible archive drawer.
	 *
	 * @param string $lang Page language.
	 * @return string
	 */
	public static function expert_publications( string $lang ): string {
		$de       = 'de' === $lang;
		$works    = array(
			array(
				'venue'   => 'EnergyTech · EndeavorB2B',
				'badge'   => $de ? 'Leitpublikation' : 'Lead Feature',
				'date'    => $de ? '15.12.2026' : 'Dec 15, 2026',
				'title'   => self::ENERGYTECH_PUBLICATION_TITLE,
				'summary' => $de
					? 'Ingenieurtechnische Analyse zu Entkupplungsschutz, AC-gekoppelter vs. hybrider BESS-Architektur, STS-Umschaltzeiten und Inbetriebnahmeprüfungen für gewerbliche Dach-PV.'
					: 'Engineering analysis of anti-islanding trip mechanisms, AC-coupled vs. hybrid BESS architecture, STS transfer budgets, and commissioning tests for commercial rooftop solar.',
				'url'     => self::ENERGYTECH_PUBLICATION_URL,
				'cta'     => $de ? 'Bei EnergyTech lesen ↗' : 'Read on EnergyTech ↗',
			),
			array(
				'venue'   => 'Elsevier · Mendeley Data',
				'badge'   => 'CC BY 4.0 · DOI',
				'date'    => $de ? '12.12.2026 · 10.17632/hr3xxt24r8.1' : 'Dec 12, 2026 · 10.17632/hr3xxt24r8.1',
				'title'   => 'European C&I BESS Grid Compliance & Inverter-Battery Compatibility Reference Dataset',
				'summary' => $de
					? 'Maschinenlesbarer Referenzdatensatz zu VDE-AR-N 4105/4110-Schwellenwerten, ZEREZ-ID-Zuordnung, EnWG-§-14a-Auslegung und freigegebenen Hochvolt-Kombinationen.'
					: 'Structured machine-readable reference covering VDE-AR-N 4105/4110 thresholds, ZEREZ-ID mapping, EnWG § 14a controllable-load sizing, and released HV pairing rules.',
				'url'     => ContactChannels::DIRECTORY_MENDELEY,
				'cta'     => $de ? 'Datensatz öffnen ↗' : 'Open dataset ↗',
			),
			array(
				'venue'   => 'CERN · Zenodo',
				'badge'   => 'CC BY 4.0 · DOI',
				'date'    => $de ? '12.12.2026 · 10.5281/zenodo.24770020' : 'Dec 12, 2026 · 10.5281/zenodo.24770020',
				'title'   => 'European C&I BESS Grid Compliance Reference Archive (DOI 10.5281/zenodo.24770020)',
				'summary' => '',
				'url'     => self::ZENODO_DATASET_DOI_URL,
				'cta'     => $de ? 'Datensatz öffnen ↗' : 'Open dataset ↗',
			),
			array(
				'venue'   => 'GitHub · Open Engineering Reference',
				'badge'   => 'Open Source',
				'date'    => '',
				'title'   => 'Linker-Technology-GmbH/eu-ci-bess-grid-reference (Go Package & JSON Schemas)',
				'summary' => '',
				'url'     => ContactChannels::DIRECTORY_GITHUB,
				'cta'     => $de ? 'Repository öffnen ↗' : 'Open repository ↗',
			),
			array(
				'venue'   => 'MCP Registry · SEP-1649',
				'badge'   => 'MCP Server',
				'date'    => '',
				'title'   => 'io.github.Linker-Technology-GmbH/eu-bess-grid-mcp (Model Context Protocol Server)',
				'summary' => '',
				'url'     => self::MCP_REGISTRY_SERVER_URL,
				'cta'     => $de ? 'Eintrag öffnen ↗' : 'Open entry ↗',
			),
			array(
				'venue'   => 'EU C&I BESS Grid Compliance API',
				'badge'   => 'Open API Catalog',
				'date'    => '',
				'title'   => 'APIs.io · Open API Catalog',
				'summary' => '',
				'url'     => ContactChannels::DIRECTORY_APIS_IO,
				'cta'     => $de ? 'Katalogeintrag öffnen ↗' : 'Open catalog entry ↗',
			),
		);
		$featured = array_slice( $works, 0, 2 );
		$archived = array_slice( $works, 2 );
		$html     = '<section class="lk-ep-ext" id="external-publications" aria-labelledby="lk-ep-ext-heading">';
		$html    .= '<div class="lk-ep-ext-head"><h2 id="lk-ep-ext-heading">' . esc_html( $de ? 'Externe Fachpublikationen & offene Referenzdatensätze' : 'External trade publications & open engineering datasets' ) . '</h2>';
		$html    .= '<a class="lk-ep-ext-profile" href="' . esc_url( ContactChannels::CHESTER_ENERGYTECH ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $de ? 'Autorenprofil bei EnergyTech ↗' : 'Verified author profile on EnergyTech ↗' ) . '</a></div>';
		$html    .= '<div class="lk-ep-ext-featured">';
		foreach ( $featured as $work ) {
			$html .= '<article class="lk-ep-ext-card"><div>';
			$html .= '<div class="lk-ep-ext-meta"><span class="lk-ep-ext-pill">' . esc_html( $work['badge'] ) . '</span><span>' . esc_html( $work['venue'] ) . '</span><span>' . esc_html( $work['date'] ) . '</span></div>';
			$html .= '<h3>' . esc_html( $work['title'] ) . '</h3>';
			$html .= '<p>' . esc_html( $work['summary'] ) . '</p>';
			$html .= '</div><a href="' . esc_url( $work['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $work['cta'] ) . '</a></article>';
		}
		$html .= '</div>';
		$label = $de
			? sprintf( 'Weitere verifizierte Ingenieurreferenzen & Registereinträge anzeigen (%d)', count( $archived ) )
			: sprintf( 'Show additional verified engineering datasets & technical registries (%d)', count( $archived ) );
		$html .= '<details class="lk-ep-ext-drawer"><summary>' . esc_html( $label ) . '</summary><ul class="lk-ep-ext-archive">';
		foreach ( $archived as $work ) {
			$html .= '<li><span><strong>' . esc_html( $work['title'] ) . '</strong> · <small>' . esc_html( $work['venue'] ) . '</small></span><a href="' . esc_url( $work['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $work['cta'] ) . '</a></li>';
		}
		return $html . '</ul></details></section>';
	}

	/**
	 * Flagship external works authored or curated by the reviewer.
	 *
	 * @param string $chester_id Canonical Person identifier.
	 * @return list<array<string,mixed>>
	 */
	public static function expert_has_part( string $chester_id ): array {
		return array(
			array(
				'@type'         => 'TechArticle',
				'@id'           => self::ENERGYTECH_PUBLICATION_URL . '#publication',
				'headline'      => self::ENERGYTECH_PUBLICATION_TITLE,
				'name'          => self::ENERGYTECH_PUBLICATION_TITLE,
				'url'           => self::ENERGYTECH_PUBLICATION_URL,
				'datePublished' => '2026-12-15',
				'inLanguage'    => 'en',
				'author'        => array( '@id' => $chester_id ),
				'publisher'     => array(
					'@type' => 'Organization',
					'name'  => 'EnergyTech (EndeavorB2B)',
					'url'   => 'https://www.energytech.com/',
				),
			),
			...self::dataset_references( array( '@id' => $chester_id ) ),
		);
	}

	/**
	 * Flagship external works referenced by the organization node.
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function organization_subject_of(): array {
		return array(
			array(
				'@type'         => 'TechArticle',
				'@id'           => self::ENERGYTECH_PUBLICATION_URL . '#publication',
				'headline'      => self::ENERGYTECH_PUBLICATION_TITLE,
				'name'          => self::ENERGYTECH_PUBLICATION_TITLE,
				'url'           => self::ENERGYTECH_PUBLICATION_URL,
				'datePublished' => '2026-12-15',
				'inLanguage'    => 'en',
				'author'        => array(
					'@type' => 'Person',
					'name'  => 'Chester John',
				),
				'publisher'     => array(
					'@type' => 'Organization',
					'name'  => 'EnergyTech (EndeavorB2B)',
					'url'   => 'https://www.energytech.com/',
				),
			),
			...self::dataset_references(
				array(
					'@type' => 'Organization',
					'name'  => 'Linker Technology GmbH',
				)
			),
		);
	}

	/**
	 * The same published datasets are cited by the expert and the organization.
	 *
	 * @param array<string,string> $creator Creator reference for this page.
	 * @return list<array<string,mixed>>
	 */
	private static function dataset_references( array $creator ): array {
		return array(
			array(
				'@type'       => 'Dataset',
				'@id'         => ContactChannels::DIRECTORY_MENDELEY . '#dataset',
				'name'        => 'European C&I BESS Grid Compliance & Inverter-Battery Compatibility Reference Dataset',
				'description' => 'Reference data on grid connection requirements and inverter compatibility with high-voltage batteries for European commercial storage projects.',
				'url'         => ContactChannels::DIRECTORY_MENDELEY,
				'identifier'  => self::MENDELEY_DATASET_DOI_URL,
				'license'     => 'https://creativecommons.org/licenses/by/4.0/',
				'inLanguage'  => 'en',
				'creator'     => $creator,
			),
			array(
				'@type'       => 'Dataset',
				'@id'         => self::ZENODO_DATASET_DOI_URL . '#dataset',
				'name'        => 'European C&I BESS Grid Compliance Reference Archive',
				'description' => 'Reference tables on grid connection rules in Germany, Austria, Switzerland and Denmark, including German VDE thresholds for commercial battery storage.',
				'url'         => self::ZENODO_DATASET_DOI_URL,
				'identifier'  => self::ZENODO_DATASET_DOI_URL,
				'license'     => 'https://creativecommons.org/licenses/by/4.0/',
				'inLanguage'  => 'en',
				'creator'     => $creator,
			),
		);
	}

	/**
	 * Verified German corporate identity, curated European industry profiles and trade press feature.
	 *
	 * @param string $lang Page language.
	 * @return string
	 */
	public static function about_trust_stage( string $lang ): string {
		$de          = 'de' === $lang;
		$html        = '<section class="lk-ab-trust" id="lk-ab-trust-stage" aria-labelledby="lk-ab-trust-heading"><div class="lk-ab-trust-wrap">';
		$html       .= '<div class="lk-ab-trust-head"><span class="lk-ab-trust-eyebrow">' . esc_html( $de ? 'REGISTERDATEN, INDUSTRIEPROFILE & FACHPRESSE' : 'CORPORATE REGISTRY, INDUSTRY PROFILES & TRADE PRESS' ) . '</span>';
		$html       .= '<h2 id="lk-ab-trust-heading">' . esc_html( $de ? 'Geprüfte Unternehmensidentität in Deutschland und Europa' : 'Verified German corporate identity & European industry records' ) . '</h2></div>';
		$html       .= '<div class="lk-ab-trust-layout"><div class="lk-ab-legal-card"><div>';
		$html       .= '<p class="lk-ab-trust-eyebrow">' . esc_html( 'Linker Technology GmbH' ) . '</p>';
		$html       .= '<dl>';
		$html       .= '<div><dt>' . esc_html( $de ? 'Sitz der Gesellschaft' : 'Registered office' ) . '</dt><dd>' . esc_html( 'Steinfeldstraße 3, 39179 Barleben, ' . ( $de ? 'Sachsen-Anhalt, Deutschland' : 'Saxony-Anhalt, Germany' ) ) . '</dd></div>';
		$html       .= '<div><dt>' . esc_html( $de ? 'Handelsregister' : 'Commercial register' ) . '</dt><dd>' . esc_html( 'Amtsgericht Stendal · HRB 33824' ) . '</dd></div>';
		$html       .= '<div><dt>' . esc_html( $de ? 'USt-IdNr.' : 'VAT ID' ) . '</dt><dd>' . esc_html( 'DE367367711' ) . '</dd></div>';
		$html       .= '<div><dt>' . esc_html( $de ? 'Systembereich' : 'Engineering scope' ) . '</dt><dd>' . esc_html( $de ? '30 kW – 5 MWh+ Gewerbe- & Großspeicher (BESS)' : '30 kW – 5 MWh+ C&I and Utility Energy Storage (BESS)' ) . '</dd></div>';
		$html       .= '</dl></div><div class="lk-ab-legal-links">';
		$html       .= '<a href="' . esc_url( ContactChannels::DIRECTORY_ONLINE_HANDELSREGISTER ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( 'Online-Handelsregister (HRB 33824) ↗' ) . '</a>';
		$html       .= '<a href="' . esc_url( ContactChannels::DIRECTORY_NORTHDATA ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $de ? 'North Data Handelsregisterprofil ↗' : 'North Data Corporate Record ↗' ) . '</a>';
		$html       .= '</div></div>';
		$directories = array(
			array(
				'url'   => ContactChannels::DIRECTORY_EUROPAGES,
				'title' => 'Europages',
				'copy'  => $de ? 'EU B2B-Lieferantenprofil' : 'European B2B Supplier Profile',
			),
			array(
				'url'   => ContactChannels::DIRECTORY_WLW,
				'title' => 'WLW — Wer liefert was',
				'copy'  => $de ? 'DACH Industrie-Verzeichnis' : 'DACH Industrial Directory',
			),
			array(
				'url'   => ContactChannels::DIRECTORY_SECONDSOL,
				'title' => 'SecondSol',
				'copy'  => $de ? 'Europäischer PV-Fachmarktplatz' : 'European PV Trade Platform',
			),
			array(
				'url'   => ContactChannels::DIRECTORY_BATTERY_TECH_ASSOC,
				'title' => 'Battery Tech Association',
				'copy'  => $de ? 'Fachverband Batteriespeicher' : 'Battery Industry Directory',
			),
		);
		$html       .= '<div class="lk-ab-dir-grid">';
		foreach ( $directories as $directory ) {
			$html .= '<a class="lk-ab-dir-card" href="' . esc_url( $directory['url'] ) . '" target="_blank" rel="noopener noreferrer"><strong>' . esc_html( $directory['title'] ) . '</strong><span>' . esc_html( $directory['copy'] ) . ' <span aria-hidden="true">↗</span></span></a>';
		}
		$html      .= '</div></div>';
		$press_copy = $de
			? 'Englischsprachiger Fachbeitrag von Chester John zu Entkupplungsschutz, AC-gekoppelter vs. hybrider BESS-Architektur und STS-Notstromumschaltung für gewerbliche Dach-PV.'
			: 'Engineering feature by Chester John on anti-islanding protection, AC-coupled vs. hybrid BESS architecture, and static transfer switching for commercial rooftop solar.';
		$html      .= '<article class="lk-ab-press-card"><div class="lk-ab-press-body">';
		$html      .= '<div class="lk-ab-press-meta"><span class="lk-ab-press-pill">' . esc_html( $de ? 'Fachpresse' : 'Trade Press' ) . '</span>';
		$html      .= '<span class="lk-ab-press-venue">' . esc_html( 'EnergyTech · EndeavorB2B' ) . '</span><span aria-hidden="true">·</span>';
		$html      .= '<time datetime="2026-12-15">' . esc_html( $de ? '15.12.2026' : 'Dec 15, 2026' ) . '</time></div>';
		$html      .= '<h3 class="lk-ab-press-title">' . esc_html( self::ENERGYTECH_PUBLICATION_TITLE ) . '</h3>';
		$html      .= '<p class="lk-ab-press-copy">' . esc_html( $press_copy ) . '</p></div>';
		$html      .= '<a class="lk-ab-press-link" href="' . esc_url( self::ENERGYTECH_PUBLICATION_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $de ? 'Bei EnergyTech lesen' : 'Read on EnergyTech' ) . ' <span aria-hidden="true">↗</span></a></article>';
		return $html . '</div></section>';
	}

	/**
	 * Cross-standard companion publication callout for EU backup retrofit posts.
	 *
	 * @param string $lang Page language.
	 * @return string
	 */
	public static function backup_companion_callout( string $lang ): string {
		$de      = 'de' === $lang;
		$copy    = $de
			? 'Für nordamerikanische Gewerbe-Microgrids und Dach-PV-Notstromprojekte nach IEEE 1547, UL 1741 und NEC 705 lesen Sie Chester Johns ergänzende englischsprachige Fachpublikation bei EnergyTech (EndeavorB2B, 15.12.2026).'
			: 'For North American commercial microgrids and rooftop PV backup projects governed by IEEE 1547, UL 1741, and NEC 705, read Chester John’s companion engineering feature published in EnergyTech (EndeavorB2B, Dec 15, 2026).';
		$html    = '<aside class="lk-bk-companion" id="lk-bk-companion-callout" aria-label="' . esc_attr( $de ? 'Ergänzende Fachpublikation bei EnergyTech' : 'Companion engineering publication on EnergyTech' ) . '">';
		$html   .= '<p class="lk-bk-eyebrow">' . esc_html( $de ? 'NORDAMERIKANISCHE FACHPUBLIKATION · ENERGYTECH' : 'NORTH AMERICAN COMPANION PUBLICATION · ENERGYTECH' ) . '</p>';
		$html   .= '<h3 class="lk-bk-title">' . esc_html( self::ENERGYTECH_PUBLICATION_TITLE ) . '</h3>';
		$html   .= '<p class="lk-bk-copy">' . esc_html( $copy ) . '</p>';
		$html   .= '<div class="lk-bk-links"><a href="' . esc_url( self::ENERGYTECH_PUBLICATION_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $de ? 'Fachpublikation bei EnergyTech öffnen ↗' : 'Read companion feature on EnergyTech ↗' ) . '</a>';
		$storage = PageUrls::translated( 'solution/commercial-storage', $lang );
		if ( '' !== $storage ) {
			$html .= '<a href="' . esc_url( $storage ) . '">' . esc_html( $de ? 'EU-Gewerbespeicher (30 kW – 5 MWh) →' : 'EU Commercial Storage Solutions (30 kW – 5 MWh) →' ) . '</a>';
		}
		return $html . '</div></aside>';
	}

	/**
	 * Append the Variant C trust and companion sections to their public pages.
	 *
	 * @param string $content Filtered content.
	 * @return string
	 */
	public static function append_page_sections( string $content ): string {
		if ( ( function_exists( 'is_admin' ) && is_admin() ) || ( function_exists( 'is_feed' ) && is_feed() ) ) {
			return $content;
		}
		if ( function_exists( 'is_singular' ) && ! is_singular( array( 'page', 'post' ) ) ) {
			return $content;
		}
		$queried = function_exists( 'get_queried_object' ) ? get_queried_object() : null;
		if ( ! $queried instanceof WP_Post ) {
			return $content;
		}
		$loop = function_exists( 'get_post' ) ? get_post() : null;
		if ( $loop instanceof WP_Post && (int) $loop->ID !== (int) $queried->ID ) {
			return $content;
		}
		$lang = function_exists( 'pll_current_language' ) && 'de' === pll_current_language() ? 'de' : 'en';
		if ( in_array( $queried->post_name, array( 'ueber-uns', 'gewerbe-pv-notstrom-nachruesten' ), true ) ) {
			$lang = 'de';
		}
		$is_about = 'page' === $queried->post_type && (
			str_contains( $content, 'id="about-journal"' )
			|| ( 0 === (int) $queried->post_parent && in_array( $queried->post_name, array( 'about', 'ueber-uns' ), true ) )
		);
		if ( $is_about ) {
			if ( str_contains( $content, 'id="lk-ab-trust-stage"' ) ) {
				return $content;
			}
			$stage    = self::about_trust_stage( $lang );
			$marker   = '<section class="closing closing-c">';
			$position = strpos( $content, $marker );
			if ( false !== $position ) {
				return substr_replace( $content, $stage, $position, 0 );
			}
			return $content . $stage;
		}
		if ( 'post' === $queried->post_type && in_array( $queried->post_name, array( 'commercial-solar-backup-retrofit-europe', 'gewerbe-pv-notstrom-nachruesten' ), true ) ) {
			if ( str_contains( $content, 'id="lk-bk-companion-callout"' ) ) {
				return $content;
			}
			return $content . self::backup_companion_callout( $lang );
		}
		return $content;
	}
}

<?php
/**
 * Capacity routing on the commercial storage solution page.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use Linker\Commerce\Products\ProductLanguage;

/** Connect commercial cabinet projects to the utility-scale solution. */
final class CommercialUtilityRouting {

	/**
	 * Insert the capacity tiers between the cabinet systems and engineering tools.
	 *
	 * @param string $content Page content.
	 */
	public static function inject( string $content ): string {
		if ( ! str_contains( $content, 'id="tv-cs-page-v1"' ) || str_contains( $content, 'id="utility-scale-routing"' ) ) {
			return $content;
		}
		$position = strpos( $content, '<section class="lk-sec" id="engineering-tools">' );
		if ( false === $position ) {
			return $content;
		}
		$de  = ProductLanguage::is_de();
		$url = PageUrls::translated( 'solution/utility-storage', $de ? 'de' : 'en' );
		if ( '' === $url ) {
			return $content;
		}

		$banner = '<section class="lk-sec" id="utility-scale-routing"><div class="lk-container"><div class="lk-ci-utility-split">'
			. '<div class="lk-ci-tier-card lk-ci-tier-card--current"><span class="lk-pill-tag">' . ( $de ? 'AKTUELLER BEREICH · AUF DIESER SEITE' : 'CURRENT SCOPE · ON THIS PAGE' ) . '</span>'
			. '<h2>' . ( $de ? '30 kW – 500 kWh · C&amp;I-Schranksysteme' : '30 kW – 500 kWh · C&amp;I Cabinet Systems' ) . '</h2>'
			. '<p>' . ( $de
				? 'Gewerbedächer, Werkstätten, Logistikstandorte und Ladeinfrastruktur-Puffer bleiben direkt bei den Außenschranksystemen und Planungsmatrizen auf dieser Seite.'
				: 'Commercial rooftops, workshops, logistics depots, and EV charging buffers stay in the outdoor cabinet systems and engineering matrices on this page.' ) . '</p></div>'
			. '<div class="lk-ci-tier-card lk-ci-tier-card--utility"><span class="lk-pill-tag">' . ( $de ? 'KAPAZITÄTSSTUFE · AB 500 KWH' : 'CAPACITY ESCALATION · ≥ 500 KWH' ) . '</span>'
			. '<h2>' . ( $de ? 'Ab 500 kWh bis 5 MWh+ · Container- &amp; Großspeicher' : '500 kWh to 5 MWh+ · Utility-Scale &amp; Container BESS' ) . '</h2>'
			. '<p>' . ( $de
				? 'Planen Sie flüssigkeitsgekühlte LFP-Containerblöcke, Mittelspannungs-Skids oder Solarpark- und Netzprojekte nach VDE-AR-N 4110 / 4120?'
				: 'Planning liquid-cooled LFP container blocks, medium-voltage transformer skids, or solar-park and grid-scale storage under VDE-AR-N 4110 / 4120?' ) . '</p>'
			. '<a class="lk-ci-utility-cta" href="' . esc_url( $url ) . '">' . ( $de ? 'Zu Batteriegroßspeicher &amp; Container-BESS →' : 'Explore Utility-Scale &amp; Container BESS →' ) . '</a>'
			. '</div></div></div></section>';

		return substr_replace( $content, $banner, $position, 0 );
	}
}

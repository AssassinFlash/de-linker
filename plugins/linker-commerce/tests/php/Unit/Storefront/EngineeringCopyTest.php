<?php
/**
 * Buyer-facing certificate boundaries and model references in the bilingual guide packs.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Storefront;

use Linker\Commerce\Tests\TestCase;

/** The technical pages describe evidence for the selected equipment and connection. */
final class EngineeringCopyTest extends TestCase {
	public const INVENTORY_COPY = '/(?<![\d.,])\b(?:0|zero)\s+(?:standalone|hosted|hinterlegte|gehostete|matched|passende|ZEREZ|certs|Zertifikate|PDFs|deutsche|separate|documented|dokumentierte|Austrian|Swiss|Danish|österreichische|Schweizer|dänische)|\b(?:0 of|0 von) 103\b|\b91 (?:published models|active SKUs|aktive Modelle)|\b382 (?:released pairings|Freigaben)|\b(?:156 (?:Pairs|Paare)|175 (?:manufacturer release|Hersteller-Freigabe))|Honest Certificate Boundaries|ehrliche Zertifikatsgrenzen/iu';

	/** Rendered engineering data or escaped markup, excluding URL fragments and model measurements. */
	public function test_bilingual_packs_describe_equipment_and_project_scope(): void {
		foreach ( array( 'eu-grid-compliance-hubs-4-en-de', 'compliance-page-content', 'brand-compatibility-profiles', 'solutions-100-alts-and-matrices', 'archive-hubs-28-en-de', 'living-proof-media' ) as $file ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read the shipped publication data.
			$pack    = json_decode( (string) file_get_contents( dirname( __DIR__, 4 ) . '/data/' . $file . '.json' ), true, 512, JSON_THROW_ON_ERROR );
			$strings = array();
			foreach ( new \RecursiveIteratorIterator( new \RecursiveArrayIterator( $pack ) ) as $line ) {
				if ( is_string( $line ) && ! str_starts_with( $line, 'https://' ) ) {
					$strings[] = $line;
				}
			}
			$this->assertDoesNotMatchRegularExpression( self::INVENTORY_COPY, implode( "\n", $strings ), $file );
		}
	}
}

<?php
/**
 * Localized grid evidence and page definitions.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Storefront;

use Linker\Commerce\Storefront\ComplianceHubs;
use Linker\Commerce\Tests\TestCase;

/**
 * The immutable edition and its published engineering interpretation.
 *
 * @covers \Linker\Commerce\Storefront\ComplianceHubs
 */
final class ComplianceHubsTest extends TestCase {
	/** Parent and child copy is usable in both languages and metadata fits the native site. */
	public function test_all_ten_localized_pages_have_complete_copy(): void {
		$definitions = ComplianceHubs::definitions();
		$this->assertCount( 5, $definitions );
		foreach ( array( 'en', 'de' ) as $lang ) {
			$this->assertCount( 4, ComplianceHubs::all( $lang ) );
			foreach ( $definitions as $id => $pair ) {
				$hub = ComplianceHubs::copy( $id, $lang );
				$this->assertNotNull( $hub );
				$this->assertCount( 4, $hub['threshold_cards'] );
				$this->assertCount( 4, $hub['workflow_steps'] );
				$this->assertCount( 2, $hub['lead_paragraphs'] );
				$this->assertCount( 'overview' === $id ? 4 : 5, $hub['faqs'] );
				$this->assertGreaterThanOrEqual( 4, count( $hub['checklist'] ) );
				$this->assertLessThanOrEqual( 65, mb_strlen( $pair[ $lang ]['seo_title'] ) );
				$this->assertLessThanOrEqual( 160, mb_strlen( $pair[ $lang ]['seo_desc'] ) );
				$this->assertGreaterThanOrEqual( 120, mb_strlen( $pair[ $lang ]['seo_desc'] ) );
				$this->assertDoesNotMatchRegularExpression( '/\b(?:EXW|DAP|Incoterms|Proforma|Warenkorb)\b|sales@de-linker\.com/i', (string) json_encode( $hub ) );
			}
		}
		$this->assertNull( ComplianceHubs::copy( 'unknown', 'en' ) );
		foreach ( array(
			'en' => array( 'Project-specific Austrian', 'Project-specific Swiss', 'Project-specific Danish' ),
			'de' => array( 'Projektbezogene österreichische', 'Projektbezogene Schweizer', 'Projektbezogene dänische' ),
		) as $lang => $conditions ) {
			$country = ComplianceHubs::copy( 'de-at-ch-dk-compliance-boundaries', $lang );
			$this->assertNotNull( $country );
			$this->assertLessThanOrEqual( 62, mb_strlen( $country['title'] ) );
			foreach ( $conditions as $index => $prefix ) {
				$requirement = $country['tables'][0]['rows'][ $index + 1 ][2];
				$this->assertStringStartsWith( $prefix, $requirement );
				$this->assertSame( 'blocked', ComplianceHubs::classify_status( $requirement ) );
			}
			$thresholds = ComplianceHubs::copy( 'vde-ar-n-4105-vs-4110', $lang );
			$this->assertNotNull( $thresholds );
			$this->assertCount( 16, array_unique( $thresholds['referenced_models'] ) );
			$this->assertSame( array( 'GW10K-ETA-G20', 'HS2-10K-T2-X', 'GW125K-STS-G10' ), array_slice( $thresholds['referenced_models'], -3 ) );
		}
	}

	/** All twelve evidence summaries use a consistent status across both register editions. */
	public function test_zerez_series_status_matches_the_hosted_evidence(): void {
		$expected = array( 'verified', 'blocked', 'verified', 'verified', 'caution', 'caution', 'verified', 'caution', 'caution', 'caution', 'caution', 'blocked' );
		foreach ( array( 'en', 'de' ) as $lang ) {
			$hub = ComplianceHubs::copy( 'zerez-id-nelev-4', $lang );
			$this->assertNotNull( $hub );
			$summaries = array_column( $hub['tables'][0]['rows'], 3 );
			$this->assertSame( $expected, array_map( array( ComplianceHubs::class, 'classify_status' ), $summaries ) );
		}
	}

	/** Documentary gaps and transitional reports cannot become a green approval pill. */
	public function test_status_distinguishes_evidence_and_explicit_exclusions(): void {
		$this->assertSame( 'blocked_de', ComplianceHubs::model_status( 'GW5K-EHA-G20' ) );
		$this->assertSame( 'blocked_de', ComplianceHubs::model_status( 'L260-OMNI' ) );
		$this->assertSame( 'ptcer', ComplianceHubs::model_status( 'GW124.99K-ETR-G10' ) );
		$this->assertSame( 'zerez_pdf_inquiry', ComplianceHubs::model_status( 'HS2-10K-T2-X' ) );
		$this->assertSame( 'verified', ComplianceHubs::classify_status( 'Non-dangerous goods' ) );
		$this->assertSame( 'caution', ComplianceHubs::classify_status( 'Active in ZEREZ; PDF pending' ) );
		foreach ( array( 'Not listed in ZEREZ', 'Kein aktiver ZEREZ-Eintrag', 'Outside German ZEREZ scope', 'Außerhalb des deutschen ZEREZ-Einsatzbereichs' ) as $exclusion ) {
			$this->assertSame( 'blocked', ComplianceHubs::classify_status( $exclusion ) );
		}
		$this->assertNull( ComplianceHubs::classify_status( 'Charging power' ) );
	}
}

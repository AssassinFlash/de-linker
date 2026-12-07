<?php
/**
 * The engineering toolkit files approved for publication.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Products;

use Linker\Commerce\Products\ToolkitRegistry;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;

/**
 * Public engineering toolkit registry.
 *
 * @covers \Linker\Commerce\Products\ToolkitRegistry
 */
final class ToolkitRegistryTest extends TestCase {
	/** Every public URL serves its exact approved language edition. */
	public function test_approved_editions_match_original_bytes(): void {
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( 'https://linker.test' );
		$approved = array(
			'linker-b2b-storage-inverter-comparison-2026-en.pdf' => array( 1867569, '1e858e28cdd913618fb9784e674596f557e9a216fdf5a63c53bb2b99359be107', 'en' ),
			'linker-gewerbe-heimspeicher-vergleich-2026-de.pdf' => array( 1871424, '4c41bc2b56908ce6354513dc86c7e398b684ce00c001ab0bec61eec300bd955a', 'de-DE' ),
			'linker-inverter-battery-compatibility-list-2026-11-en.pdf' => array( 363845, '4cf17aafaca34d96b3c79d64bafbd85989ea722d149c36f9d819d00257ceceef', 'en' ),
			'linker-speicher-freigabeliste-kompatibilitaet-2026-11-de.pdf' => array( 368495, '468fb3aea27aef4c31fd7d3c3973d15c51c3939cc1620892fd1021f96ab47f36', 'de-DE' ),
			'linker-ci-storage-project-intake-sheet-en.pdf' => array( 328119, 'fd89a9d23609487e6c30441350c97a89359e72cd734d096ef5f5f8a71bffa22a', 'en' ),
			'linker-projekterfassungsbogen-gewerbespeicher-de.pdf' => array( 335371, '46c62957f139a920ef847b18eef76880ddd2712be164b37b407003010c035275', 'de-DE' ),
			'linker-load-profile-template-15min-en.csv' => array( 5067, 'ab90f6dd1d70da533780906d91cdfb01360a87a02fae05c37aa8700e3fe21d4b', 'en' ),
			'linker-vorlage-lastgang-15min-de.csv'      => array( 5226, '67fd9931c1890004c1cacf602ce7f587dafb59dc36e2a2abeec54b342314f29c', 'de-DE' ),
			'linker-eu-ci-battery-cabinets-100-261-kwh-2026-en.pdf' => array( 5982997, '30faae980156af7f121e6c68f84a5a33a08ad7938634fc9f4644400aff258aec', 'en' ),
			'linker-eu-gewerbespeicher-100-261-kwh-2026-de.pdf' => array( 6027733, 'd2769ebcb06a332cf6b59616d080c4aa7d09f2f2bf4a938e5169c95b6423c15c', 'de-DE' ),
			'linker-eu-zerez-id-nelev-4-compliance-2026-en.pdf' => array( 1676706, '63e24c4156f03ce5a110e83cc794f5557a6bfeaef0194953a75d4922ee222a39', 'en' ),
			'linker-eu-zerez-id-nelev-4-leitfaden-2026-de.pdf' => array( 1704289, '02971ff0de7585ceeabdd5415758e0146e88298d94ac2838c1c672721ee8d150', 'de-DE' ),
			'linker-eu-enwg-14a-solarspitzengesetz-guide-2026-en.pdf' => array( 2130027, 'cd6eea0e6ce1a9f53bb606ceb286642713d6e1432bcecbe39e60acbe23d5c9f3', 'en' ),
			'linker-eu-enwg-14a-solarspitzengesetz-leitfaden-2026-de.pdf' => array( 2157794, 'f88c829047379ae76d45b47b7f438d0c4ee98c31e23b0b3fa347aff8100edad1', 'de-DE' ),
		);
		$items    = ToolkitRegistry::all();
		self::assertSame( array_keys( $approved ), array_column( $items, 'filename' ) );
		foreach ( $items as $asset ) {
			$name                            = $asset['filename'];
			list( $bytes, $hash, $language ) = $approved[ $name ];
			self::assertSame( $bytes, filesize( $asset['path'] ) );
			self::assertSame( $hash, hash_file( 'sha256', $asset['path'] ) );
			self::assertSame( $hash, $asset['sha256'] );
			self::assertSame( $bytes, $asset['bytes'] );
			self::assertSame( $language, $asset['content_language'] );
			self::assertSame( str_ends_with( $name, '.pdf' ) ? 'application/pdf' : 'text/csv; charset=utf-8', $asset['mime'] );
			self::assertSame( 'https://linker.test/downloads/engineering-toolkit/' . $name, $asset['url'] );
			self::assertSame( $asset, ToolkitRegistry::find_by_filename( $name ) );
		}
		self::assertCount( 12, ToolkitRegistry::pdfs() );
		foreach ( array( 'en', 'de' ) as $lang ) {
			$cards = ToolkitRegistry::cards_for_locale( $lang );
			self::assertSame( array( 'comparison', 'compatibility', 'intake', 'load-profile', 'ci-cabinets', 'zerez-nelev', 'enwg-14a' ), array_column( $cards, 'suite' ) );
			foreach ( $cards as $card ) {
				self::assertSame( $lang, $card['lang'] );
				self::assertSame( in_array( $card['suite'], array( 'ci-cabinets', 'zerez-nelev', 'enwg-14a' ), true ) ? '2026-12' : '2026-11', $card['revision'] );
				self::assertNotSame( $lang, $card['alt_lang'] );
				self::assertSame( ToolkitRegistry::find_by_filename( $card['alt_filename'] )['url'] ?? null, $card['alt_url'] );
			}
		}
		self::assertNull( ToolkitRegistry::find_by_filename( '../' . $items[0]['filename'] ) );
		self::assertNull( ToolkitRegistry::find_by_filename( 'absent.pdf' ) );
	}
}

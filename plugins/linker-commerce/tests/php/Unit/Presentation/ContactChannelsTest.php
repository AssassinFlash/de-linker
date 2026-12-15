<?php
/**
 * Public social identities in profile and contact links.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Presentation;

use Linker\Commerce\Presentation\ContactChannels;
use Linker\Commerce\Tests\TestCase;

/**
 * Keep official company profiles and Chester's professional links distinct.
 *
 * @covers \Linker\Commerce\Presentation\ContactChannels
 */
final class ContactChannelsTest extends TestCase {
	/** Render the original text and URLs in unit markup. */
	public function setUp(): void {
		parent::setUp();
		$this->plain_text();
	}

	/** Only the company's verified profiles are official channels. */
	public function test_company_channels_match_the_organization(): void {
		$this->assertSame(
			array(
				'https://www.youtube.com/@linkerenergystorage',
				'https://www.facebook.com/people/Linker-Energy-Storage/61596580037537/',
				'https://www.europages.de/de/firma/linker-technology-gmbh-22436516',
				'https://www.wlw.de/de/firma/linker-technology-gmbh-22436518',
				'https://www.provenexpert.com/de-de/linker-technology-gmbh/',
				'https://www.marktplatz-mittelstand.de/barleben/linker-technology-gmbh-aYGE9H.html',
				'https://de.trustpilot.com/review/de-linker.com',
				'https://www.northdata.de/Linker%20Technology%20GmbH,%20Barleben/Amtsgericht%20Stendal%20HRB%2033824',
				'https://www.11880.com/branchenbuch/barleben/250424085B114309018/linker-technology-gmbh.html',
				'https://www.hotfrog.de/company/AaIcwgYnceK8KVPjsAyONQ/linker-technology-gmbh/barleben/electrical-supplies-services',
				'https://www.online-handelsregister.de/handelsregisterauszug/st/Stendal/HRB/33824/Linker-Technology-GmbH',
				'https://app.implisense.com/de/companies/linker-technology-gmbh-barleben--DE5WQKGDA060',
				'https://www.openstreetmap.org/node/14425788951',
				'https://linkertechnology.wordpress.com/',
				'https://gravatar.com/linkertechnology',
				'https://linker-technology-gmbh.gitbook.io/de-linker',
				'https://mastodon.social/@delinker',
				'https://theorg.com/org/linker-technology-gmbh',
				'https://peerlist.io/company/delinker',
				'https://www.linkcentre.com/profile/linkertechnology/',
				'https://trustburn.com/reviews/de-linker-com',
				'https://enterpriseleague.com/company/linker-technology-gmbh',
				'https://www.secondsol.com/de/business_directory_list/view_user_vendor,Linker-Technology-GmbH,75802.htm',
				'https://www.induux.de/firmen/7785',
				'https://linkiverse.de/companies/barleben/branche/linker-technology-gmbh',
				'https://www.finderr.de/linker.com-elektrogrosshandel-barleben-linker-technology-gmbh-101982282',
				'https://www.suchnadel.de/detail.php?gs_id=9801',
				'https://www.unternehmensauskunft.com/Linker-Technology-GmbH-47899935.html',
				'https://www.business-branchenbuch.de/Linker-Technology-GmbH-47899935.html',
				'https://de-linker.systeme.io/',
				'https://slides.com/delinker',
				'https://link.me/delinker',
				'https://buttondown.com/delinker',
				'https://energypedia.info/wiki/Linker_Technology_GmbH',
				'https://www.citableesg.com/org/linker-technology-gmbh',
				'https://ventiere.com/supplier/linker-technology-gmbh-1795859032821',
				'https://www.energystartups.co/startups/427d751b-083b-405d-894c-82b047e229ae',
				'https://hackaday.io/delinker',
				'https://listacross.eu/en/germany/barleben/linker-technology-gmbh',
				'https://localsuppliers.eu/company/linker-technology-gmbh-qqh1noqj',
				'https://www.mplix.de/firma/d2hX2sW0z9j-linker_technology_gmbh',
				'https://industorya.com/en/entreprise/linker-technology-gmbh',
				'https://itsbetter.com/firmeneintrag/linker-technology-gmbh/',
				'https://branchen-news.de/firma/linker-technology-gmbh',
				'https://firmenschau.com/firmen/czo3OiIzMzM3OTQ0Ijs=/',
				'https://www.dasistnah.de/linker-technology-barleben-3020162.html',
				'https://www.xing.com/pages/linker-technology-gmbh',
				'https://solarsourcing.com/company/linker-technology-gmbh',
				'https://greenya.de/eintrag/linker-technology-gmbh/',
				'https://www.wermachtwas.online/listing/linker-technology-gmbh',
				'https://supptr.com/en/c/company-detail/linker',
				'https://github.com/Linker-Technology-GmbH',
				'https://www.crunchbase.com/organization/linker-technology-gmbh',
				'https://doi.org/10.5281/zenodo.24770020',
				'https://huggingface.co/Linker-Technology-GmbH',
				'https://issuu.com/linker-technology-gmbh',
				'https://eu-ci-bess-grid-reference.readthedocs.io/en/latest/',
				'https://context7.com/linker-technology-gmbh/eu-ci-bess-grid-reference',
				'https://gitlab.com/linker-technology-gmbh',
				'https://glama.ai/mcp/servers/Linker-Technology-GmbH/eu-bess-grid-mcp',
				'https://www.a2a-registry.org/agent/com.de_linker.linker',
				'https://delinker.hashnode.dev/',
				'https://de-linker.pages.dev/',
				'https://linker-technology-gmbh.github.io/',
				'https://sites.google.com/view/linker-technology-gmbh',
				'https://sites.google.com/view/de-linker-gewerbespeicher',
				'https://linker-technology-gmbh.blogspot.com/',
				'https://pkg.go.dev/github.com/Linker-Technology-GmbH/eu-ci-bess-grid-reference/bessgrid',
				'https://eu-bess-grid-mcp.srchesterjohn.workers.dev/',
				'https://huggingface.co/datasets/Linker-Technology-GmbH/eu-ci-bess-grid-reference',
				'https://linker-eu-bess-grid.netlify.app/',
				'https://linker-technology.codeberg.page/',
				'https://pocketcasts.com/podcast/european-ci-bess-grid-compliance-engineering-briefings-linker-technology-gmbh/56f208f0-d751-013f-8429-0afff6cc8737',
				'https://www.podchaser.com/podcasts/european-ci-bess-grid-complian-6704604',
				'https://data.mendeley.com/datasets/hr3xxt24r8/1',
				'https://mcpservers.org/servers/linker-technology-gmbh/eu-bess-grid-mcp',
				'https://apis.io/providers/de-linker-com/',
				'https://mcptry.com/servers/io.github.Linker-Technology-GmbH/eu-bess-grid-mcp',
				'https://www.vergleiche24.de/stadt/barleben/profil/linker-technology-gmbh/',
				'https://batterytechassociation.org/directory/linker-technology-gmbh/',
				'https://mcpcatalog.dev/servers/eu-c-and-i-bess-grid-compliance-mcp',
				'https://tracxn.com/d/companies/linker/__UpskXKXLhZ4eV-PjOaLAWBGeYbfWkYwsey_iatlrWls',
				'https://www.environmentenergyleader.com/directories/371-solutions-directory/listing/93-linker-technology-gmbh',
				'https://pvfirms.com/companies/linker-technology-gmbh',
				'https://de-linker-gewerbespeicher.netlify.app/',
				'https://linker-technology.bitbucket.io/',
			),
			ContactChannels::company_same_as()
		);
		$this->assertCount( 86, array_unique( ContactChannels::company_same_as() ) );
		$hosts = array_map(
			static fn( string $url ): string => strtolower( (string) parse_url( $url, PHP_URL_HOST ) ),
			ContactChannels::company_same_as()
		);
		$this->assertCount( 84, array_unique( $hosts ) );
		$html = ContactChannels::social_links( 'company', 'footer-socials' );
		$this->assertStringContainsString( 'class="footer-socials"', $html );
		$this->assertSame( 2, substr_count( $html, 'target="_blank" rel="noopener noreferrer"' ) );
		$this->assertSame( 2, substr_count( $html, 'aria-label="Linker Energy Storage on ' ) );
		foreach ( array_slice( ContactChannels::company_same_as(), 0, 2 ) as $url ) {
			$this->assertStringContainsString( $url, $html );
		}
		$this->assertStringNotContainsString( 'LinkedIn', $html );
		$this->assertStringNotContainsString( 'sales@', $html );
	}

	/** Chester's card shows the technical channels and his Person has the wider profile set. */
	public function test_chester_channels_are_separate_from_the_company(): void {
		$profiles = ContactChannels::chester_same_as();
		$this->assertSame(
			array(
				'https://www.linkedin.com/in/johnchestersr/',
				'https://www.youtube.com/@chesterjohn.linker',
				'https://x.com/chester_linker',
				'https://www.facebook.com/chesterjohn.linker/',
				'https://www.instagram.com/chesterjohn.linker/',
				'https://www.tiktok.com/@chesterjohn.linker',
				'https://www.energytech.com/home/contact/55424205/chester-john',
			),
			$profiles
		);
		$html = ContactChannels::social_links( 'chester' );
		$this->assertSame( 3, substr_count( $html, 'aria-label="Chester John on ' ) );
		$this->assertSame( 3, substr_count( $html, 'aria-hidden="true" focusable="false"' ) );
		foreach ( array_slice( $profiles, 0, 3 ) as $url ) {
			$this->assertStringContainsString( $url, $html );
		}
		$this->assertStringNotContainsString( 'facebook.com', $html );
	}
}

<?php
/**
 * Public contact channels shared by the storefront, Genie and planner.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use Linker\Commerce\Storefront\InquiryContext;

/** The two public desks and their click-to-chat link. */
final class ContactChannels {

	/**
	 * Open the assistant without leaving the customer's form.
	 *
	 * @param array<string,string>|string $attributes Shortcode attributes.
	 */
	public static function form_assistant( $attributes = array() ): string {
		$genie = sprintf(
			'<a class="linker-form-assistant" rel="nofollow" href="%s" data-linker-genie-open aria-controls="linker-genie-mount" aria-expanded="false">%s</a>',
			esc_url( PageUrls::page( 'genie' ) ),
			esc_html__( 'Ask Genie', 'linker-commerce' )
		);
		if ( '1' !== ( $attributes['whatsapp'] ?? '' ) ) {
			return $genie;
		}
		return '<span class="linker-form-helpers">' . $genie . '<span aria-hidden="true">·</span>' . self::link() . '</span>';
	}
	public const OFFICIAL_YOUTUBE       = 'https://www.youtube.com/@linkerenergystorage';
	public const OFFICIAL_FACEBOOK      = 'https://www.facebook.com/people/Linker-Energy-Storage/61596580037537/';
	public const DIRECTORY_EUROPAGES    = 'https://www.europages.de/de/firma/linker-technology-gmbh-22436516';
	public const DIRECTORY_WLW          = 'https://www.wlw.de/de/firma/linker-technology-gmbh-22436518';
	public const DIRECTORY_PROVENEXPERT = 'https://www.provenexpert.com/de-de/linker-technology-gmbh/';
	public const DIRECTORY_MARKTPLATZ   = 'https://www.marktplatz-mittelstand.de/barleben/linker-technology-gmbh-aYGE9H.html';
	public const DIRECTORY_TRUSTPILOT   = 'https://de.trustpilot.com/review/de-linker.com';
	public const DIRECTORY_NORTHDATA    = 'https://www.northdata.de/Linker%20Technology%20GmbH,%20Barleben/Amtsgericht%20Stendal%20HRB%2033824';
	public const DIRECTORY_11880        = 'https://www.11880.com/branchenbuch/barleben/250424085B114309018/linker-technology-gmbh.html';
	public const DIRECTORY_HOTFROG      = 'https://www.hotfrog.de/company/AaIcwgYnceK8KVPjsAyONQ/linker-technology-gmbh/barleben/electrical-supplies-services';

	public const DIRECTORY_ONLINE_HANDELSREGISTER = 'https://www.online-handelsregister.de/handelsregisterauszug/st/Stendal/HRB/33824/Linker-Technology-GmbH';
	public const DIRECTORY_IMPLISENSE             = 'https://app.implisense.com/de/companies/linker-technology-gmbh-barleben--DE5WQKGDA060';
	public const DIRECTORY_OPENSTREETMAP          = 'https://www.openstreetmap.org/node/14425788951';
	public const DIRECTORY_WORDPRESS              = 'https://linkertechnology.wordpress.com/';
	public const DIRECTORY_GRAVATAR               = 'https://gravatar.com/linkertechnology';
	public const DIRECTORY_GITBOOK                = 'https://linker-technology-gmbh.gitbook.io/de-linker';
	public const DIRECTORY_MASTODON               = 'https://mastodon.social/@delinker';
	public const DIRECTORY_THEORG                 = 'https://theorg.com/org/linker-technology-gmbh';
	public const DIRECTORY_PEERLIST               = 'https://peerlist.io/company/delinker';
	public const DIRECTORY_LINKCENTRE             = 'https://www.linkcentre.com/profile/linkertechnology/';
	public const DIRECTORY_TRUSTBURN              = 'https://trustburn.com/reviews/de-linker-com';
	public const DIRECTORY_ENTERPRISELEAGUE       = 'https://enterpriseleague.com/company/linker-technology-gmbh';
	public const DIRECTORY_SECONDSOL              = 'https://www.secondsol.com/de/business_directory_list/view_user_vendor,Linker-Technology-GmbH,75802.htm';
	public const DIRECTORY_INDUUX                 = 'https://www.induux.de/firmen/7785';
	public const DIRECTORY_LINKIVERSE             = 'https://linkiverse.de/companies/barleben/branche/linker-technology-gmbh';
	public const DIRECTORY_FINDERR                = 'https://www.finderr.de/linker.com-elektrogrosshandel-barleben-linker-technology-gmbh-101982282';
	public const DIRECTORY_SUCHNADEL              = 'https://www.suchnadel.de/detail.php?gs_id=9801';
	public const DIRECTORY_UNTERNEHMENSAUSKUNFT   = 'https://www.unternehmensauskunft.com/Linker-Technology-GmbH-47899935.html';
	public const DIRECTORY_BUSINESS_BRANCHENBUCH  = 'https://www.business-branchenbuch.de/Linker-Technology-GmbH-47899935.html';

	public const DIRECTORY_SYSTEME        = 'https://de-linker.systeme.io/';
	public const DIRECTORY_SLIDES         = 'https://slides.com/delinker';
	public const DIRECTORY_LINKME         = 'https://link.me/delinker';
	public const DIRECTORY_BUTTONDOWN     = 'https://buttondown.com/delinker';
	public const DIRECTORY_ENERGYPEDIA    = 'https://energypedia.info/wiki/Linker_Technology_GmbH';
	public const DIRECTORY_CITABLEESG     = 'https://www.citableesg.com/org/linker-technology-gmbh';
	public const DIRECTORY_VENTIERE       = 'https://ventiere.com/supplier/linker-technology-gmbh-1795859032821';
	public const DIRECTORY_ENERGYSTARTUPS = 'https://www.energystartups.co/startups/427d751b-083b-405d-894c-82b047e229ae';
	public const DIRECTORY_HACKADAY       = 'https://hackaday.io/delinker';
	public const DIRECTORY_LISTACROSS     = 'https://listacross.eu/en/germany/barleben/linker-technology-gmbh';
	public const DIRECTORY_LOCALSUPPLIERS = 'https://localsuppliers.eu/company/linker-technology-gmbh-qqh1noqj';
	public const DIRECTORY_MPLIX          = 'https://www.mplix.de/firma/d2hX2sW0z9j-linker_technology_gmbh';
	public const DIRECTORY_INDUSTORYA     = 'https://industorya.com/en/entreprise/linker-technology-gmbh';
	public const DIRECTORY_ITSBETTER      = 'https://itsbetter.com/firmeneintrag/linker-technology-gmbh/';
	public const DIRECTORY_BRANCHEN_NEWS  = 'https://branchen-news.de/firma/linker-technology-gmbh';
	public const DIRECTORY_FIRMENSCHAU    = 'https://firmenschau.com/firmen/czo3OiIzMzM3OTQ0Ijs=/';
	public const DIRECTORY_DASISTNAH      = 'https://www.dasistnah.de/linker-technology-barleben-3020162.html';

	public const DIRECTORY_XING          = 'https://www.xing.com/pages/linker-technology-gmbh';
	public const DIRECTORY_SOLARSOURCING = 'https://solarsourcing.com/company/linker-technology-gmbh';
	public const DIRECTORY_GREENYA       = 'https://greenya.de/eintrag/linker-technology-gmbh/';
	public const DIRECTORY_WERMACHTWAS   = 'https://www.wermachtwas.online/listing/linker-technology-gmbh';
	public const DIRECTORY_SUPPTR        = 'https://supptr.com/en/c/company-detail/linker';

	public const DIRECTORY_GITHUB      = 'https://github.com/Linker-Technology-GmbH';
	public const DIRECTORY_CRUNCHBASE  = 'https://www.crunchbase.com/organization/linker-technology-gmbh';
	public const DIRECTORY_ZENODO      = 'https://doi.org/10.5281/zenodo.24770020';
	public const DIRECTORY_HUGGINGFACE = 'https://huggingface.co/Linker-Technology-GmbH';
	public const DIRECTORY_ISSUU       = 'https://issuu.com/linker-technology-gmbh';

	public const DIRECTORY_READTHEDOCS      = 'https://eu-ci-bess-grid-reference.readthedocs.io/en/latest/';
	public const DIRECTORY_CONTEXT7         = 'https://context7.com/linker-technology-gmbh/eu-ci-bess-grid-reference';
	public const DIRECTORY_GITLAB           = 'https://gitlab.com/linker-technology-gmbh';
	public const DIRECTORY_GLAMA            = 'https://glama.ai/mcp/servers/Linker-Technology-GmbH/eu-bess-grid-mcp';
	public const DIRECTORY_A2A_REGISTRY     = 'https://www.a2a-registry.org/agent/com.de_linker.linker';
	public const DIRECTORY_HASHNODE         = 'https://delinker.hashnode.dev/';
	public const DIRECTORY_CLOUDFLARE_PAGES = 'https://de-linker.pages.dev/';
	public const DIRECTORY_GITHUB_PAGES     = 'https://linker-technology-gmbh.github.io/';

	public const DIRECTORY_GOOGLE_SITES_EN    = 'https://sites.google.com/view/linker-technology-gmbh';
	public const DIRECTORY_GOOGLE_SITES_DE    = 'https://sites.google.com/view/de-linker-gewerbespeicher';
	public const DIRECTORY_BLOGSPOT           = 'https://linker-technology-gmbh.blogspot.com/';
	public const DIRECTORY_GODOC_BESSGRID     = 'https://pkg.go.dev/github.com/Linker-Technology-GmbH/eu-ci-bess-grid-reference/bessgrid';
	public const DIRECTORY_CF_WORKER          = 'https://eu-bess-grid-mcp.srchesterjohn.workers.dev/';
	public const DIRECTORY_HF_DATASET         = 'https://huggingface.co/datasets/Linker-Technology-GmbH/eu-ci-bess-grid-reference';
	public const DIRECTORY_NETLIFY            = 'https://linker-eu-bess-grid.netlify.app/';
	public const DIRECTORY_CODEBERG_PAGES     = 'https://linker-technology.codeberg.page/';
	public const DIRECTORY_POCKETCASTS        = 'https://pocketcasts.com/podcast/european-ci-bess-grid-compliance-engineering-briefings-linker-technology-gmbh/56f208f0-d751-013f-8429-0afff6cc8737';
	public const DIRECTORY_PODCHASER          = 'https://www.podchaser.com/podcasts/european-ci-bess-grid-complian-6704604';
	public const DIRECTORY_MENDELEY           = 'https://data.mendeley.com/datasets/hr3xxt24r8/1';
	public const DIRECTORY_MCPSERVERS_ORG     = 'https://mcpservers.org/servers/linker-technology-gmbh/eu-bess-grid-mcp';
	public const DIRECTORY_APIS_IO            = 'https://apis.io/providers/de-linker-com/';
	public const DIRECTORY_MCPTRY             = 'https://mcptry.com/servers/io.github.Linker-Technology-GmbH/eu-bess-grid-mcp';
	public const DIRECTORY_VERGLEICHE24       = 'https://www.vergleiche24.de/stadt/barleben/profil/linker-technology-gmbh/';
	public const DIRECTORY_BATTERY_TECH_ASSOC = 'https://batterytechassociation.org/directory/linker-technology-gmbh/';
	public const DIRECTORY_MCPCATALOG         = 'https://mcpcatalog.dev/servers/eu-c-and-i-bess-grid-compliance-mcp';
	public const DIRECTORY_TRACXN             = 'https://tracxn.com/d/companies/linker/__UpskXKXLhZ4eV-PjOaLAWBGeYbfWkYwsey_iatlrWls';
	public const DIRECTORY_ENV_ENERGY_LEADER  = 'https://www.environmentenergyleader.com/directories/371-solutions-directory/listing/93-linker-technology-gmbh';
	public const DIRECTORY_PVFIRMS            = 'https://pvfirms.com/companies/linker-technology-gmbh';
	public const DIRECTORY_NETLIFY_DE         = 'https://de-linker-gewerbespeicher.netlify.app/';
	public const DIRECTORY_BITBUCKET_PAGES    = 'https://linker-technology.bitbucket.io/';

	public const CHESTER_LINKEDIN   = 'https://www.linkedin.com/in/johnchestersr/';
	public const CHESTER_YOUTUBE    = 'https://www.youtube.com/@chesterjohn.linker';
	public const CHESTER_X          = 'https://x.com/chester_linker';
	public const CHESTER_FACEBOOK   = 'https://www.facebook.com/chesterjohn.linker/';
	public const CHESTER_INSTAGRAM  = 'https://www.instagram.com/chesterjohn.linker/';
	public const CHESTER_TIKTOK     = 'https://www.tiktok.com/@chesterjohn.linker';
	public const CHESTER_ENERGYTECH = 'https://www.energytech.com/home/contact/55424205/chester-john';

	public const DIRECT_EMAIL  = 'chester@de-linker.com';
	public const GERMANY_PHONE = '+49 174 4276991';
	public const DIRECT_PHONE  = '+86 133 1289 2178';
	public const WHATSAPP_BASE = 'https://wa.me/8613312892178';

	/**
	 * Official profiles for the company and publisher.
	 *
	 * @return list<string>
	 */
	public static function company_same_as(): array {
		return array(
			self::OFFICIAL_YOUTUBE,
			self::OFFICIAL_FACEBOOK,
			self::DIRECTORY_EUROPAGES,
			self::DIRECTORY_WLW,
			self::DIRECTORY_PROVENEXPERT,
			self::DIRECTORY_MARKTPLATZ,
			self::DIRECTORY_TRUSTPILOT,
			self::DIRECTORY_NORTHDATA,
			self::DIRECTORY_11880,
			self::DIRECTORY_HOTFROG,
			self::DIRECTORY_ONLINE_HANDELSREGISTER,
			self::DIRECTORY_IMPLISENSE,
			self::DIRECTORY_OPENSTREETMAP,
			self::DIRECTORY_WORDPRESS,
			self::DIRECTORY_GRAVATAR,
			self::DIRECTORY_GITBOOK,
			self::DIRECTORY_MASTODON,
			self::DIRECTORY_THEORG,
			self::DIRECTORY_PEERLIST,
			self::DIRECTORY_LINKCENTRE,
			self::DIRECTORY_TRUSTBURN,
			self::DIRECTORY_ENTERPRISELEAGUE,
			self::DIRECTORY_SECONDSOL,
			self::DIRECTORY_INDUUX,
			self::DIRECTORY_LINKIVERSE,
			self::DIRECTORY_FINDERR,
			self::DIRECTORY_SUCHNADEL,
			self::DIRECTORY_UNTERNEHMENSAUSKUNFT,
			self::DIRECTORY_BUSINESS_BRANCHENBUCH,
			self::DIRECTORY_SYSTEME,
			self::DIRECTORY_SLIDES,
			self::DIRECTORY_LINKME,
			self::DIRECTORY_BUTTONDOWN,
			self::DIRECTORY_ENERGYPEDIA,
			self::DIRECTORY_CITABLEESG,
			self::DIRECTORY_VENTIERE,
			self::DIRECTORY_ENERGYSTARTUPS,
			self::DIRECTORY_HACKADAY,
			self::DIRECTORY_LISTACROSS,
			self::DIRECTORY_LOCALSUPPLIERS,
			self::DIRECTORY_MPLIX,
			self::DIRECTORY_INDUSTORYA,
			self::DIRECTORY_ITSBETTER,
			self::DIRECTORY_BRANCHEN_NEWS,
			self::DIRECTORY_FIRMENSCHAU,
			self::DIRECTORY_DASISTNAH,
			self::DIRECTORY_XING,
			self::DIRECTORY_SOLARSOURCING,
			self::DIRECTORY_GREENYA,
			self::DIRECTORY_WERMACHTWAS,
			self::DIRECTORY_SUPPTR,
			self::DIRECTORY_GITHUB,
			self::DIRECTORY_CRUNCHBASE,
			self::DIRECTORY_ZENODO,
			self::DIRECTORY_HUGGINGFACE,
			self::DIRECTORY_ISSUU,
			self::DIRECTORY_READTHEDOCS,
			self::DIRECTORY_CONTEXT7,
			self::DIRECTORY_GITLAB,
			self::DIRECTORY_GLAMA,
			self::DIRECTORY_A2A_REGISTRY,
			self::DIRECTORY_HASHNODE,
			self::DIRECTORY_CLOUDFLARE_PAGES,
			self::DIRECTORY_GITHUB_PAGES,
			self::DIRECTORY_GOOGLE_SITES_EN,
			self::DIRECTORY_GOOGLE_SITES_DE,
			self::DIRECTORY_BLOGSPOT,
			self::DIRECTORY_GODOC_BESSGRID,
			self::DIRECTORY_CF_WORKER,
			self::DIRECTORY_HF_DATASET,
			self::DIRECTORY_NETLIFY,
			self::DIRECTORY_CODEBERG_PAGES,
			self::DIRECTORY_POCKETCASTS,
			self::DIRECTORY_PODCHASER,
			self::DIRECTORY_MENDELEY,
			self::DIRECTORY_MCPSERVERS_ORG,
			self::DIRECTORY_APIS_IO,
			self::DIRECTORY_MCPTRY,
			self::DIRECTORY_VERGLEICHE24,
			self::DIRECTORY_BATTERY_TECH_ASSOC,
			self::DIRECTORY_MCPCATALOG,
			self::DIRECTORY_TRACXN,
			self::DIRECTORY_ENV_ENERGY_LEADER,
			self::DIRECTORY_PVFIRMS,
			self::DIRECTORY_NETLIFY_DE,
			self::DIRECTORY_BITBUCKET_PAGES,
		);
	}

	/**
	 * Verified profiles belonging to Chester John.
	 *
	 * @return list<string>
	 */
	public static function chester_same_as(): array {
		return array( self::CHESTER_LINKEDIN, self::CHESTER_YOUTUBE, self::CHESTER_X, self::CHESTER_FACEBOOK, self::CHESTER_INSTAGRAM, self::CHESTER_TIKTOK, self::CHESTER_ENERGYTECH );
	}

	/**
	 * Social profile links used by public templates.
	 *
	 * @param array<string,string>|string $attributes Shortcode attributes.
	 */
	public static function social_shortcode( $attributes ): string {
		return self::social_links( $attributes['scope'] ?? 'company', $attributes['class'] ?? '' );
	}

	/**
	 * The public channels presented together for one identity.
	 *
	 * @param string $scope Company or Chester.
	 * @param string $classes Layout class supplied by the calling template.
	 */
	public static function social_links( string $scope = 'company', string $classes = '' ): string {
		$links = match ( $scope ) {
			'company' => array(
				'youtube'  => array( self::OFFICIAL_YOUTUBE, __( 'Linker Energy Storage on YouTube', 'linker-commerce' ) ),
				'facebook' => array( self::OFFICIAL_FACEBOOK, __( 'Linker Energy Storage on Facebook', 'linker-commerce' ) ),
			),
			'chester' => array(
				'linkedin' => array( self::CHESTER_LINKEDIN, __( 'Chester John on LinkedIn', 'linker-commerce' ) ),
				'youtube'  => array( self::CHESTER_YOUTUBE, __( 'Chester John on YouTube', 'linker-commerce' ) ),
				'x'        => array( self::CHESTER_X, __( 'Chester John on X', 'linker-commerce' ) ),
			),
			default => array(),
		};
		if ( ! $links ) {
			return '';
		}
		$html = '<div class="' . esc_attr( $classes ) . '">';
		foreach ( $links as $network => list( $url, $label ) ) {
			$html .= '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer" aria-label="' . esc_attr( $label ) . '" title="' . esc_attr( $label ) . '">' . self::social_icon( $network ) . '</a>';
		}
		return $html . '</div>';
	}

	/**
	 * Brand glyph for a social channel or an article share action.
	 *
	 * @param 'youtube'|'facebook'|'linkedin'|'x' $network Social network.
	 * @param int                                 $size Icon width and height in pixels.
	 */
	public static function social_icon( string $network, int $size = 18 ): string {
		list( $view, $path ) = match ( $network ) {
			'youtube' => array( '0 0 24 24', 'M23.5 6.2a3 3 0 0 0-2.1-2.1C19.5 3.6 12 3.6 12 3.6s-7.5 0-9.4.5A3 3 0 0 0 .5 6.2 31 31 0 0 0 0 12a31 31 0 0 0 .5 5.8 3 3 0 0 0 2.1 2.1c1.9.5 9.4.5 9.4.5s7.5 0 9.4-.5a3 3 0 0 0 2.1-2.1A31 31 0 0 0 24 12a31 31 0 0 0-.5-5.8ZM9.6 15.6V8.4l6.3 3.6-6.3 3.6Z' ),
			'facebook' => array( '0 0 320 512', 'M279.14 288l14.22-92.66h-88.91v-60.13c0-25.35 12.42-50.06 52.24-50.06h40.42V6.26S260.43 0 225.36 0c-73.22 0-121.08 44.38-121.08 124.72v70.62H22.89V288h81.39v224h100.17V288z' ),
			'linkedin' => array( '0 0 448 512', 'M100.28 448H7.4V148.9h92.88zM53.79 108.1C24.09 108.1 0 83.5 0 53.8a53.79 53.79 0 0 1 107.58 0c0 29.7-24.1 54.3-53.79 54.3zM447.9 448h-92.68V302.4c0-34.7-.7-79.2-48.29-79.2-48.29 0-55.69 37.7-55.69 76.7V448h-92.78V148.9h89.08v40.8h1.3c12.4-23.5 42.69-48.3 87.88-48.3 94 0 111.28 61.9 111.28 142.3V448z' ),
			'x' => array( '0 0 24 24', 'M18.9 2H22l-6.8 7.8L23.2 22h-6.3L12 14.5 5.4 22H2.2l8.3-9.5L2.7 2h6.4l4.5 6.7L18.9 2Zm-1.1 18h1.7L8.1 3.9H6.3L17.8 20Z' ),
		};
		return '<svg aria-hidden="true" focusable="false" width="' . $size . '" height="' . $size . '" viewBox="' . $view . '" fill="currentColor"><path d="' . $path . '"/></svg>';
	}

	/**
	 * Display or dial value for LiveCanvas contact rows.
	 *
	 * @param array<string,string>|string $attributes Shortcode attributes.
	 */
	public static function value( $attributes ): string {
		return match ( $attributes['channel'] ?? '' ) {
			'direct_email'  => self::DIRECT_EMAIL,
			'germany_phone' => self::GERMANY_PHONE,
			'direct_phone'  => self::DIRECT_PHONE,
			'germany_tel'   => str_replace( ' ', '', self::GERMANY_PHONE ),
			'direct_tel'    => str_replace( ' ', '', self::DIRECT_PHONE ),
			default         => '',
		};
	}

	/** Localized, editable message shown by WhatsApp when the customer opens it. */
	public static function message(): string {
		return InquiryContext::greeting();
	}

	/**
	 * Public chat URL with a localized message.
	 *
	 * @param string $message Product or project message, or the general greeting.
	 */
	public static function url( string $message = '' ): string {
		return self::WHATSAPP_BASE . '?text=' . rawurlencode( '' === $message ? self::message() : $message );
	}

	/** WhatsApp mark shared by native links and in-page chat buttons. */
	public static function whatsapp_icon(): string {
		return '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.7 11.6a8.8 8.8 0 0 1-13.1 7.7L3 20.6l1.3-4.4a8.8 8.8 0 1 1 16.4-4.6Z"/><path d="m8.9 7.5 1.1 2.3-.8 1.2a8.5 8.5 0 0 0 3.8 3.5l1.1-1.3 2.4 1.2c-.2 1.4-1 2.1-2.3 2-3.6-.5-7.2-4.1-7.4-7.2 0-1.1.7-1.8 2.1-1.7Z"/></svg>';
	}

	/**
	 * Chat link for a page or tool row.
	 *
	 * @param string $label   Visible label.
	 * @param string $message Contextual prefill.
	 * @param string $classes Surface-specific styling.
	 * @param string $label_class Optional class for a responsive or screen-reader label.
	 */
	public static function link( string $label = 'WhatsApp', string $message = '', string $classes = '', string $label_class = '' ): string {
		$attrs = '<a class="' . esc_attr( trim( 'linker-whatsapp ' . $classes ) ) . '" href="' . esc_url( self::url( $message ) ) . '" target="_blank" rel="noopener noreferrer"';
		if ( 'screen-reader-text' === $label_class ) {
			return $attrs . ' aria-label="' . esc_attr( $label ) . '">' . self::whatsapp_icon() . '</a>';
		}
		return $attrs . '>' . self::whatsapp_icon()
			. ( '' === $label_class ? esc_html( $label ) : '<span class="' . esc_attr( $label_class ) . '">' . esc_html( $label ) . '</span>' ) . '</a>';
	}

	/**
	 * Page-authored contact link.
	 *
	 * @param array<string,string>|string $attributes Shortcode attributes.
	 */
	public static function shortcode( $attributes ): string {
		$class = match ( $attributes['style'] ?? '' ) {
			'outline' => 'linker-whatsapp-outline',
			'pill'    => 'lk-wa-pill',
			default   => '',
		};
		$message = 'lk-wa-pill' === $class ? InquiryContext::message( InquiryContext::for_surface( 'whatsapp' ) ) : '';
		return self::link( 'WhatsApp', $message, $class );
	}
}

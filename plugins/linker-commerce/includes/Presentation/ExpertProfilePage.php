<?php
/**
 * Public author profile and its native guide index.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use Linker\Commerce\Storefront\GuideEquipmentMesh;
use WP_Post;

/** The engineering profile paired with Chester John's published guides. */
final class ExpertProfilePage {
	/** Connect the native child pages to the profile. */
	public function register(): void {
		add_shortcode( 'linker_expert_profile', array( $this, 'render' ) );
	}

	/** Render the author's public profile in the current language. */
	public function render(): string {
		$lang     = function_exists( 'pll_current_language' ) && 'de' === pll_current_language() ? 'de' : 'en';
		$portrait = plugins_url( 'assets/chester-john.webp', dirname( __DIR__, 2 ) . '/linker-commerce.php' );
		$scope    = array(
			array( __( 'System sizing & architecture', 'linker-commerce' ), __( 'Chester sizes residential high-voltage stacks (5–25 kWh) and commercial cabinets (50–261 kWh). For larger projects, he reviews parallel operation and the limits of three-phase backup with an STS or ATS.', 'linker-commerce' ) ),
			array( __( 'OEM compatibility & datasheet verification', 'linker-commerce' ), __( 'He checks GoodWe, SAJ and Pylontech release matrices and datasheets for approved inverter and battery pairs, BMS control units and meters such as the GM330 and DTSU666. Manufacturer specifications also inform the EU CN 2026 and ADR classification review.', 'linker-commerce' ) ),
			array( __( 'Grid connection documentation', 'linker-commerce' ), __( 'He reviews ZEREZ-IDs under NELEV § 4, EnWG § 14a requirements and the scope of unit and plant certificates under VDE-AR-N 4105 and 4110. The local distribution system operator approves the grid connection. A licensed electrical contractor is responsible for installation.', 'linker-commerce' ) ),
		);
		$tools    = array(
			'solution/commercial-storage'    => 'de' === $lang ? 'Gewerbespeicher (30 kW – 5 MWh)' : 'Commercial & industrial storage',
			'inverter-battery-compatibility' => __( 'Compatibility matrix', 'linker-commerce' ),
			'eu-grid-compliance'             => __( 'EU Grid Compliance Hub', 'linker-commerce' ),
			'faq-download'                   => __( 'Engineering Document Center', 'linker-commerce' ),
		);
		$context  = DirectInquiryLink::context( 'expert' );
		$contact  = PageUrls::page( 'contact' );
		$author   = get_user_by( 'slug', 'chester-john' );
		$guides   = $author ? get_posts(
			array(
				'post_type'        => 'post',
				'post_status'      => 'publish',
				'author'           => $author->ID,
				'lang'             => $lang,
				'numberposts'      => -1,
				'orderby'          => 'modified',
				'order'            => 'DESC',
				'suppress_filters' => false,
			)
		) : array();
		$guides   = array_filter( $guides, static fn( WP_Post $guide ): bool => GuideEquipmentMesh::for_post( $guide )['technical'] ?? false );
		ob_start();
		?>
		<div id="linker-expert-profile" class="lk-ep-page">
			<nav class="lk-ep-crumb" aria-label="<?php echo esc_attr__( 'Breadcrumb', 'linker-commerce' ); ?>">
				<a href="<?php echo esc_url( PageUrls::home() ); ?>"><?php echo esc_html_x( 'Home', 'breadcrumb', 'linker-commerce' ); ?></a><span aria-hidden="true">/</span>
				<a href="<?php echo esc_url( PageUrls::page( 'about' ) ); ?>"><?php esc_html_e( 'About', 'linker-commerce' ); ?></a><span aria-hidden="true">/</span>
				<span aria-current="page">Chester John</span>
			</nav>
			<header class="lk-ep-hero">
				<div class="lk-ep-intro">
					<p class="lk-ep-eyebrow"><?php esc_html_e( 'Technical author & storage specialist', 'linker-commerce' ); ?></p>
					<h1>Chester John</h1>
					<p class="lk-ep-summary"><?php esc_html_e( 'Storage Solutions Specialist at Linker Technology GmbH (Barleben, Germany) — residential and C&I energy storage sizing from 5 to 261+ kWh, OEM pairing verification, and German grid documentation review.', 'linker-commerce' ); ?></p>
					<ul class="lk-ep-metrics"><li><?php esc_html_e( '5–261+ kWh Sizing', 'linker-commerce' ); ?></li><li>VDE 4105/4110 &amp; ZEREZ</li><li><?php echo esc_html( 'de' === $lang ? ( 1 === count( $guides ) ? '1 Fachleitfaden' : sprintf( '%d Fachleitfäden', count( $guides ) ) ) : sprintf( '%d Technical %s', count( $guides ), 1 === count( $guides ) ? 'Guide' : 'Guides' ) ); ?></li></ul>
					<div class="lk-ep-actions">
						<?php echo DirectInquiryLink::actions( __( 'Discuss your project', 'linker-commerce' ) . ' →', $context, $contact, 'lk-ep-primary' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped quote and chat links. ?>
						<?php echo ContactChannels::social_links( 'chester', 'lk-ep-socials' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by ContactChannels. ?>
					</div>
				</div>
				<figure class="lk-ep-identity">
					<img src="<?php echo esc_url( $portrait ); ?>" alt="Chester John" width="240" height="240" loading="eager" fetchpriority="high">
					<figcaption><strong>Linker Technology GmbH</strong><span>Steinfeldstraße 3, 39179 Barleben, <?php esc_html_e( 'Germany', 'linker-commerce' ); ?></span><span>Amtsgericht Stendal HRB 33824</span><span>USt-IdNr. DE367367711</span></figcaption>
				</figure>
			</header>
			<section class="lk-ep-scope"><h2><?php esc_html_e( 'Engineering scope & review boundaries', 'linker-commerce' ); ?></h2>
				<div class="lk-ep-scope-grid">
					<?php foreach ( $scope as list( $heading, $description ) ) : ?>
						<article><h3><?php echo esc_html( $heading ); ?></h3><p><?php echo esc_html( $description ); ?></p></article>
					<?php endforeach; ?>
				</div>
			</section>
			<?php echo ExternalAuthorityProof::expert_publications( $lang ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in ExternalAuthorityProof. ?>
			<section class="lk-ep-guides"><h2><?php esc_html_e( 'Guides written and technically reviewed by Chester', 'linker-commerce' ); ?></h2>
				<ul><?php foreach ( $guides as $guide ) : ?>
					<li><a href="<?php echo esc_url( (string) get_permalink( $guide ) ); ?>">
						<span class="lk-ep-category"><?php echo esc_html( GuideCategories::primary( $guide ) ); ?></span>
						<strong><?php echo esc_html( JournalTitles::label( $guide ) ); ?></strong>
						<span class="lk-ep-date"><?php esc_html_e( 'Technically verified:', 'linker-commerce' ); ?> <time datetime="<?php echo esc_attr( BlogShortcodes::review_date( $guide, 'Y-m-d' ) ); ?>"><?php echo esc_html( BlogShortcodes::review_date( $guide, 'de' === $lang ? 'd.m.Y' : 'M j, Y' ) ); ?></time></span>
						<span class="lk-ep-arrow" aria-hidden="true">↗</span>
					</a></li>
				<?php endforeach; ?></ul>
			</section>
			<section class="lk-ep-tools"><h2><?php esc_html_e( 'Engineering tools & compliance guides', 'linker-commerce' ); ?></h2>
				<ul><?php foreach ( $tools as $path => $label ) : ?>
					<li><a href="<?php echo esc_url( PageUrls::translated( $path, $lang ) ); ?>"><?php echo esc_html( $label ); ?><span aria-hidden="true">→</span></a></li>
				<?php endforeach; ?>
					<li><?php echo DirectInquiryLink::quote( __( 'Request project quote', 'linker-commerce' ), $context, $contact, 'lk-ep-quote' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped contact link. ?></li>
				</ul>
			</section>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}

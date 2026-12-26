<?php
/**
 * Manufacturer references, representative pairings and localized downloads.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

use Linker\Commerce\Presentation\BrandLogo;
use Linker\Commerce\Storefront\BrandCompatibilityProfiles;

$coverage = array(
	'goodwe'    => $de ? 'ET- und ETR-Wechselrichter, Lynx- und BAT-C-Speicher sowie die zugehörigen Steuergeräte.' : 'ET and ETR inverters, Lynx and BAT-C batteries, and the controls each combination needs.',
	'saj'       => $de ? 'H2-Wechselrichter, HS2- und HS3-Heimspeicher sowie CHS2-Gewerbespeicher mit ihren Zählern und Steuermodulen.' : 'H2 inverters, HS2 and HS3 home storage systems, and CHS2 commercial cabinets with their meters and control modules.',
	'pylontech' => $de ? 'Der flüssigkeitsgekühlte OPTIMUS L260-OMNI kombiniert 260 kWh mit einem 125-kW-PCS. Das Systemprofil erläutert den Netzanschluss für EU-Gewerbeprojekte außerhalb Deutschlands.' : 'The liquid-cooled OPTIMUS L260-OMNI pairs a 260 kWh cabinet with a 125 kW PCS. The system profile covers grid connection for EU commercial projects outside Germany.',
);
?>
<nav class="lk-matrix-anchors" aria-label="<?php esc_attr_e( 'On this page', 'linker-commerce' ); ?>">
	<?php foreach ( $labels as $anchor => $label ) : ?>
		<a href="<?php echo esc_url( $permalink . '#' . $anchor ); ?>"><?php echo esc_html( $label ); ?></a>
	<?php endforeach; ?>
</nav>
<section id="manufacturer-matrices" class="lk-matrix-brand-hubs">
	<h2><?php echo esc_html( $labels['manufacturer-matrices'] ); ?></h2>
	<?php foreach ( BrandCompatibilityProfiles::pages() as $slug => $profile ) : ?>
		<?php
		$url = BrandCompatibilityProfiles::url( $slug );
		if ( '' === $url ) {
			continue;
		}
		$logo = BrandLogo::image( $slug, 28 );
		?>
		<article class="lk-matrix-brand-card">
			<h3>
				<?php if ( $logo ) : ?>
					<img src="<?php echo esc_url( $logo['src'] ); ?>" width="<?php echo (int) $logo['width']; ?>" height="<?php echo (int) $logo['height']; ?>" alt="<?php echo esc_attr( $profile['name'] ); ?>">
				<?php endif; ?>
				<?php echo esc_html( $profile['name'] ); ?>
			</h3>
			<p><?php echo esc_html( $coverage[ $slug ] ); ?></p>
			<?php if ( 'pylontech' !== $slug ) : ?>
				<dl>
					<div><dt><?php esc_html_e( 'Release declarations', 'linker-commerce' ); ?></dt><dd><?php echo (int) ( $brand_releases[ $slug ] ?? 0 ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Grid-code certificate PDFs', 'linker-commerce' ); ?></dt><dd><?php echo count( $brand_certificates[ $slug ] ?? array() ); ?></dd></div>
				</dl>
			<?php endif; ?>
			<a class="lk-matrix-brand-cta" href="<?php echo esc_url( $url ); ?>">
				<?php
				$cta = 'pylontech' === $slug ? ( $de ? 'Systemprofil von %s' : '%s system profile' ) : ( $de ? 'Freigabematrix von %s' : 'Full %s matrix' );
				echo esc_html( sprintf( $cta, $profile['name'] ) );
				?>
				<span aria-hidden="true"> →</span>
			</a>
		</article>
	<?php endforeach; ?>
</section>
<section id="featured-pairings">
	<h2><?php echo esc_html( $labels['featured-pairings'] ); ?></h2>
	<?php echo $featured_table; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The matrix renderer escapes the headers and cells. ?>
	<p><?php echo esc_html( $de ? 'Auf den Herstellerseiten finden Sie die vollständigen Modellkombinationen, Anforderungen an Zähler, Transferschalter und Parallelsteuerungen, europäische Netzzertifikate sowie Kombinationen ohne Herstellerfreigabe.' : 'The manufacturer pages list all model pairings, meter, transfer switch and parallel controller requirements, European grid certificates, and combinations without a manufacturer release.' ); ?></p>
</section>
<section id="compatibility-toolkit" class="lk-matrix-toolkit-strip">
	<h2><?php echo esc_html( $labels['compatibility-toolkit'] ); ?></h2>
	<div>
		<?php if ( $pdf ) : ?>
			<a href="<?php echo esc_url( $pdf['url'] ); ?>"><?php echo esc_html( $de ? 'Freigabeliste (PDF)' : 'Compatibility list (PDF)' ); ?></a>
		<?php endif; ?>
		<a href="<?php echo esc_url( $csv_url ); ?>"><?php echo esc_html( $de ? 'Kompatibilitätsmatrix (CSV)' : 'Compatibility matrix (CSV)' ); ?></a>
	</div>
</section>

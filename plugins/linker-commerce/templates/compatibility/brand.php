<?php
/**
 * Branded equipment, release evidence and alternate selection paths.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

use Linker\Commerce\Presentation\ComplianceHubPage;
use Linker\Commerce\Presentation\CompatibilityMatrixPage;
use Linker\Commerce\Presentation\DirectInquiryLink;
use Linker\Commerce\Presentation\ExternalAuthorityProof;
use Linker\Commerce\Presentation\PageUrls;
use Linker\Commerce\Storefront\BrandCompatibilityProfiles;
?>
<div id="linker-compatibility-matrix" class="lk-matrix lk-matrix-shell lk-brand-compat" data-brand="<?php echo esc_attr( $brand ); ?>">
	<nav class="lk-matrix-crumb" aria-label="<?php esc_attr_e( 'Breadcrumb', 'linker-commerce' ); ?>">
		<a href="<?php echo esc_url( PageUrls::home() ); ?>"><?php echo esc_html_x( 'Home', 'breadcrumb', 'linker-commerce' ); ?></a> /
		<a href="<?php echo esc_url( $parent_url ); ?>"><?php esc_html_e( 'Compatibility matrix', 'linker-commerce' ); ?></a> /
		<span aria-current="page"><?php echo esc_html( $profile['name'] ); ?></span>
	</nav>
	<header class="lk-brand-compat-hero">
		<div>
			<?php if ( $logo ) : ?>
				<img class="lk-brand-compat-logo" src="<?php echo esc_url( $logo['src'] ); ?>" width="<?php echo (int) $logo['width']; ?>" height="<?php echo (int) $logo['height']; ?>" alt="<?php echo esc_attr( $profile['name'] ); ?>">
			<?php endif; ?>
			<p class="lk-brand-compat-eyebrow"><?php esc_html_e( 'Verified OEM release matrix', 'linker-commerce' ); ?></p>
			<h1><?php echo esc_html( $edition['title'] ); ?></h1>
			<?php foreach ( $edition['lead'] as $paragraph ) : ?>
				<p><?php echo esc_html( $paragraph ); ?></p>
			<?php endforeach; ?>
			<dl class="lk-matrix-kpis">
				<?php foreach ( $kpis as $label => $value ) : ?>
					<div><dt><?php echo esc_html( $label ); ?></dt><dd><?php echo esc_html( (string) $value ); ?></dd></div>
				<?php endforeach; ?>
			</dl>
		</div>
		<div class="lk-brand-compat-hardware">
			<?php foreach ( $hardware as $item ) : ?>
				<a href="<?php echo esc_url( $item['url'] ); ?>"><img src="<?php echo esc_url( $item['thumb_url'] ); ?>" width="112" height="112" alt="<?php echo esc_attr( $item['model'] ); ?>" loading="lazy" decoding="async"><span><?php echo esc_html( $item['model'] ); ?></span></a>
			<?php endforeach; ?>
		</div>
	</header>
	<nav class="lk-matrix-brand-strip" aria-label="<?php esc_attr_e( 'Compatibility by manufacturer', 'linker-commerce' ); ?>">
		<a href="<?php echo esc_url( $parent_url ); ?>"><?php esc_html_e( 'All brands', 'linker-commerce' ); ?></a>
		<?php foreach ( $profiles as $slug => $entry ) : ?>
			<?php $brand_url = BrandCompatibilityProfiles::url( $slug, $lang ); ?>
			<?php if ( '' !== $brand_url ) : ?>
				<a href="<?php echo esc_url( $brand_url ); ?>" <?php echo $brand === $slug ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $entry['name'] ); ?></a>
			<?php endif; ?>
		<?php endforeach; ?>
	</nav>
	<?php if ( $edition['notice'] ) : ?>
		<aside class="lk-brand-compat-warning"><strong><?php echo esc_html( $edition['notice'][0] ); ?></strong><p><?php echo esc_html( $edition['notice'][1] ); ?></p></aside>
	<?php endif; ?>
	<section class="lk-brand-compat-records">
		<h2><?php echo esc_html( $edition['section'] ); ?></h2>
		<dl><?php foreach ( $edition['rows'] as $row ) : ?>
			<div><dt><?php echo esc_html( $row[0] ); ?></dt><dd><?php echo esc_html( $row[1] ); ?></dd></div>
		<?php endforeach; ?></dl>
		<p><?php esc_html_e( 'Country-specific grid declarations for Austria (AT), Switzerland (CH), and Denmark (DK) are verified per connection point upon quotation request.', 'linker-commerce' ); ?></p>
	</section>
	<?php echo $tables; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Cells and links escaped by CompatibilityMatrixPage. ?>
	<?php if ( $pdfs ) : ?>
		<section id="brand-compat-documents"><h2><?php esc_html_e( 'Manufacturer documents', 'linker-commerce' ); ?></h2>
			<div class="lk-brand-compat-docs">
			<?php foreach ( $pdfs as $pdf ) : ?>
				<a href="<?php echo esc_url( $pdf['url'] ); ?>" target="_blank" rel="noopener"><span aria-hidden="true">PDF</span><?php echo esc_html( $pdf['name'] ); ?></a>
			<?php endforeach; ?>
			</div>
		</section>
	<?php endif; ?>
	<?php if ( $models ) : ?>
		<details class="lk-matrix-details lk-brand-compat-models"><summary><?php esc_html_e( 'Models in this reference', 'linker-commerce' ); ?> (<?php echo count( $models ); ?>)</summary><ul>
		<?php foreach ( $models as $item ) : ?>
			<li>
				<?php echo CompatibilityMatrixPage::thumbnail( $item['thumb_url'], 44, (string) $item['name'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped attachment markup. ?>
				<a class="lk-model-card-link" href="<?php echo esc_url( $item['url'] ); ?>"><?php echo esc_html( $item['name'] ); ?></a>
			</li>
		<?php endforeach; ?>
		</ul></details>
	<?php endif; ?>
	<?php if ( 'pylontech' === $brand ) : ?>
		<section class="lk-brand-compat-alternatives"><h2><?php esc_html_e( 'Cabinets with German grid documentation', 'linker-commerce' ); ?></h2>
			<?php foreach ( array( 6321, 1959, 1961 ) as $alternative_id ) : ?>
				<?php if ( isset( $products[ $alternative_id ] ) ) : ?>
					<a href="<?php echo esc_url( $products[ $alternative_id ]['url'] ); ?>">
						<?php echo CompatibilityMatrixPage::thumbnail( $products[ $alternative_id ]['thumb_url'], 36, (string) $products[ $alternative_id ]['name'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped attachment markup. ?>
						<?php echo esc_html( $products[ $alternative_id ]['name'] ); ?>
					</a>
				<?php endif; ?>
			<?php endforeach; ?>
		</section>
	<?php endif; ?>
	<section id="brand-compat-faq"><h2><?php esc_html_e( 'Buyer Q&A', 'linker-commerce' ); ?></h2>
		<?php foreach ( $edition['faq'] as $faq ) : ?>
			<details class="lk-matrix-details"><summary><?php echo esc_html( $faq['question'] ); ?></summary><p><?php echo esc_html( $faq['answer'] ); ?></p></details>
		<?php endforeach; ?>
	</section>
	<?php echo ExternalAuthorityProof::middleman_stage( str_starts_with( $lang, 'de' ) ? 'de' : 'en', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in ExternalAuthorityProof. ?>
	<footer class="lk-matrix-handoff">
		<?php echo DirectInquiryLink::handoff( 'compatibility' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped quote and chat links. ?>
		<?php if ( '' !== $archive ) : ?>
			<a href="<?php echo esc_url( $archive ); ?>"><?php echo esc_html( $profile['name'] . ' · ' . __( 'Products', 'linker-commerce' ) ); ?></a>
		<?php endif; ?>
		<a href="<?php echo esc_url( $parent_url ); ?>"><?php esc_html_e( 'Compatibility matrix', 'linker-commerce' ); ?></a>
		<?php
		foreach ( array(
			'faq-download'     => __( 'FAQ and documents', 'linker-commerce' ),
			'compare-products' => __( 'Compare products', 'linker-commerce' ),
		) as $slug => $label ) :
			?>
					<?php $page_link = PageUrls::translated( $slug, $lang ); ?>
					<?php if ( '' !== $page_link ) : ?>
				<a href="<?php echo esc_url( $page_link ); ?>"><?php echo esc_html( $label ); ?></a>
			<?php endif; ?>
		<?php endforeach; ?>
	</footer>
	<?php echo ComplianceHubPage::links( $lang ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped localized navigation. ?>
</div>

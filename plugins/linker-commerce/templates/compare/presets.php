<?php
/**
 * Engineering comparisons, available in the original page response.
 *
 * @package Linker\Commerce
 * @var array<int,array<string,mixed>> $presets Published benchmark panels.
 * @var string $toolkit_url Localized downloads page.
 * @var string $lang Storefront language.
 */

declare( strict_types = 1 );
?>
<section class="lk-cmp-hub" data-compare-presets aria-label="<?php esc_attr_e( 'Engineering comparisons', 'linker-commerce' ); ?>">
	<div class="lk-cmp-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Engineering comparisons', 'linker-commerce' ); ?>">
		<?php foreach ( $presets as $index => $preset ) : ?>
			<a class="lk-cmp-tab" id="tab-<?php echo esc_attr( $preset['id'] ); ?>" href="#<?php echo esc_attr( $preset['id'] ); ?>" role="tab" aria-controls="<?php echo esc_attr( $preset['id'] ); ?>" aria-selected="<?php echo 0 === $index ? 'true' : 'false'; ?>" tabindex="<?php echo 0 === $index ? '0' : '-1'; ?>" data-compare-preset-tab><?php echo esc_html( $preset['tab_label'] ); ?></a>
		<?php endforeach; ?>
	</div>
	<button type="button" class="lk-cmp-js lk-cmp-show-all" data-compare-show-all aria-pressed="false">
	<?php
		/* translators: %d: number of published engineering comparisons. */
		echo esc_html( sprintf( __( 'Show all %d benchmarks', 'linker-commerce' ), count( $presets ) ) );
	?>
		</button>
	<noscript><style>@layer base{.lk-cmp-hub .lk-cmp-panel[hidden]{display:block!important}}#linker-compare .lk-cmp-js,.lk-cmp-hub .lk-cmp-tabs{display:none}</style></noscript>
	<?php foreach ( $presets as $index => $preset ) : ?>
		<section id="<?php echo esc_attr( $preset['id'] ); ?>" class="lk-cmp-panel" role="tabpanel" aria-labelledby="tab-<?php echo esc_attr( $preset['id'] ); ?>" data-preset-panel="<?php echo esc_attr( $preset['id'] ); ?>" <?php echo 0 === $index ? '' : 'hidden'; ?>>
			<header class="lk-cmp-panel-intro">
				<h2><?php echo esc_html( $preset['title'] ); ?></h2>
				<p><?php echo esc_html( $preset['subtitle'] ); ?></p>
			</header>
			<div class="lk-cmp-controls">
				<label class="lk-cmp-js linker-compare-differences"><input type="checkbox" data-preset-differences> <?php esc_html_e( 'Show differences only', 'linker-commerce' ); ?></label>
				<a class="lk-cmp-load-btn" href="<?php echo esc_url( $preset['url'] ); ?>" rel="nofollow"><?php esc_html_e( 'Load in interactive comparator', 'linker-commerce' ); ?> <span aria-hidden="true">→</span></a>
			</div>
			<p class="lk-cmp-filter-note" role="status" data-compare-all-differ hidden><?php esc_html_e( 'All specifications shown differ between models.', 'linker-commerce' ); ?></p>
			<p class="linker-compare-hint" data-compare-scroll-hint data-columns="4"><?php esc_html_e( 'Scroll sideways to compare products.', 'linker-commerce' ); ?></p>
			<div class="lk-cmp-scroll linker-compare-scroll" role="region" tabindex="0" aria-label="<?php echo esc_attr( $preset['title'] ); ?>">
				<table class="lk-cmp-matrix linker-compare-table">
					<thead><tr>
						<th class="linker-compare-cell" scope="col"><?php esc_html_e( 'Products', 'linker-commerce' ); ?></th>
						<?php foreach ( $preset['products'] as $product ) : ?>
							<th class="linker-compare-cell" scope="col">
								<a class="lk-cmp-product" href="<?php echo esc_url( $product['url'] ); ?>">
									<?php if ( '' !== $product['image'] ) : ?>
										<img src="<?php echo esc_url( $product['image'] ); ?>" width="80" height="80" loading="<?php echo 0 === $index ? 'eager' : 'lazy'; ?>" alt="<?php echo esc_attr( $product['brand'] . ' ' . $product['model'] ); ?>">
									<?php endif; ?>
									<span class="lk-cmp-brand"><?php echo esc_html( $product['brand'] ); ?></span>
									<strong><?php echo esc_html( $product['model'] ); ?></strong>
								</a>
								<small class="lk-cmp-sku"><?php echo esc_html( $product['sku'] ); ?></small>
							</th>
						<?php endforeach; ?>
					</tr></thead>
					<tbody>
					<?php foreach ( $preset['rows'] as $row ) : ?>
						<tr class="linker-compare-row" data-compare-different="<?php echo $row['diff_highlight'] ? 'true' : 'false'; ?>">
							<th class="linker-compare-cell" scope="row"><?php echo esc_html( $row['label'] ); ?></th>
							<?php foreach ( $row['values'] as $value ) : ?>
								<td class="linker-compare-cell"><?php echo esc_html( $value ); ?></td>
							<?php endforeach; ?>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<div class="lk-cmp-note"><p><?php echo esc_html( $preset['engineering_takeaway'] ); ?></p></div>
			<footer class="lk-cmp-meta">
				<time datetime="<?php echo esc_attr( $preset['date'] ); ?>">
					<?php
					/* translators: %s: date of the published comparison, by month and year. */
					echo esc_html( sprintf( __( 'Checked: %s', 'linker-commerce' ), 'de' === $lang ? implode( '/', array_reverse( explode( '-', $preset['date'] ) ) ) : $preset['date'] ) );
					?>
				</time>
				<?php if ( '' !== $toolkit_url ) : ?>
					<a href="<?php echo esc_url( $toolkit_url ); ?>"><?php esc_html_e( 'Engineering toolkit', 'linker-commerce' ); ?> <span aria-hidden="true">↗</span></a>
				<?php endif; ?>
			</footer>
		</section>
	<?php endforeach; ?>
</section>

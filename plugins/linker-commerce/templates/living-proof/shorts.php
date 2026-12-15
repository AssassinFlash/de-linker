<?php
/**
 * Cabinet films, mobile selector and official partner film player.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

use Linker\Commerce\Presentation\LivingProofSurfaces;

$belgium = $items[3];
$partner = $items[4];
?>
<section id="living-proof-shorts" class="lp-surface" style="background-color:<?php echo esc_attr( $bg ); ?>">
	<div class="lp-inner">
		<header class="lp-shorts-head">
			<div>
				<span class="lp-eyebrow"><?php echo esc_html( $copy['eyebrow'] ); ?></span>
				<h2 class="lp-h2"><?php echo wp_kses( $copy['h2'], array( 'br' => array() ) ); ?></h2>
			</div>
			<div class="lp-channels lp-desktop-only">
				<div class="lp-stat"><strong><?php echo esc_html( $copy['statBig'] ); ?></strong><span><?php echo esc_html( $copy['statSub'] ); ?></span></div>
				<div class="lp-channel-pills">
					<a href="https://www.youtube.com/@linkerenergystorage" target="_blank" rel="noopener">▶ <?php echo esc_html( $copy['ytBrand'] ); ?></a>
					<a href="https://www.youtube.com/@chesterjohn.linker" target="_blank" rel="noopener">▶ <?php echo esc_html( $copy['ytPersonal'] ); ?></a>
				</div>
			</div>
			<a class="lp-mobile-only lp-channel-mobile" href="https://www.youtube.com/@linkerenergystorage" target="_blank" rel="noopener">YouTube ↗</a>
		</header>
		<div class="m1-bento-desktop lp-desktop-only">
			<?php foreach ( array_slice( $items, 0, 3 ) as $i => $item ) : ?>
				<article class="m1-card <?php echo 0 === $i ? 'm1-shape-capsule' : 'm1-shape-rect'; ?>">
					<?php LivingProofSurfaces::video( $item['media'] ); ?>
					<div class="m1-card-shade" aria-hidden="true"></div>
					<a class="m1-play-fab" href="<?php echo esc_url( $item['url'] ); ?>" aria-label="<?php echo esc_attr( $item['title'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $item['icon'] ); ?></a>
					<div class="m1-card-caption">
						<span class="lp-tag<?php echo 2 === $i ? ' lp-tag-pill' : ''; ?>"><?php echo esc_html( $item['tag'] ); ?></span>
						<strong class="lp-caption-title"><?php echo esc_html( $item['title'] ); ?></strong>
						<?php if ( 0 !== $i ) : ?>
							<span class="lp-caption-sub"><?php echo esc_html( $item['sub'] ); ?></span>
						<?php endif; ?>
					</div>
				</article>
			<?php endforeach; ?>
			<div class="m1-split-col">
				<button type="button" class="m1-stadium-top lp-oem-trigger" data-yt-id="<?php echo esc_attr( $belgium['film'] ); ?>" data-yt-title="<?php echo esc_attr( $belgium['title'] ); ?>" aria-haspopup="dialog">
					<img src="<?php echo esc_url( $belgium['media'] . '.webp' ); ?>" width="<?php echo (int) $belgium['width']; ?>" height="<?php echo (int) $belgium['height']; ?>" loading="lazy" alt="<?php echo esc_attr( $belgium['alt'] ); ?>">
					<span class="m1-card-shade" aria-hidden="true"></span>
					<span class="m1-play-fab" aria-hidden="true">▶</span>
					<span class="lp-stadium-caption"><span class="lp-tag"><?php echo esc_html( $belgium['tag'] ); ?></span><strong><?php echo esc_html( $belgium['title'] ); ?></strong></span>
				</button>
				<div class="m1-note-bottom">
					<p><?php echo esc_html( $copy['noteQuote'] ); ?></p>
					<div class="lp-note-author">
						<img src="<?php echo esc_url( $portrait ); ?>" alt="<?php echo esc_attr__( 'Chester John, energy storage advisor at Linker', 'linker-commerce' ); ?>" loading="lazy" width="32" height="32">
						<span>
							<strong>
								<?php if ( $profile ) : ?>
									<a href="<?php echo esc_url( $profile ); ?>"><?php echo esc_html( $copy['noteAuthor'] ); ?></a>
								<?php else : ?>
									<?php echo esc_html( $copy['noteAuthor'] ); ?>
								<?php endif; ?>
							</strong>
							<small><?php echo esc_html( $copy['noteRole'] ); ?></small>
						</span>
					</div>
				</div>
			</div>
			<button type="button" class="m1-card m1-shape-rect lp-partner lp-oem-trigger" data-yt-id="<?php echo esc_attr( $partner['film'] ); ?>" data-yt-title="<?php echo esc_attr( $partner['title'] ); ?>" aria-haspopup="dialog">
				<span class="lp-partner-cover"><img src="<?php echo esc_url( $partner['media'] . '.webp' ); ?>" width="<?php echo (int) $partner['width']; ?>" height="<?php echo (int) $partner['height']; ?>" alt="<?php echo esc_attr( $partner['alt'] ); ?>" loading="lazy"><span class="m1-play-fab" aria-hidden="true">▶</span></span>
				<span class="lp-partner-body">
					<span><span class="lp-tag"><?php echo esc_html( $partner['tag'] ); ?></span><strong class="lp-caption-title"><?php echo esc_html( $partner['title'] ); ?></strong><span class="lp-caption-sub"><?php echo esc_html( $partner['sub'] ); ?></span></span>
					<span class="lp-preview-label"><?php echo 'de' === $lang ? 'Vorschau öffnen ↗' : 'Click to preview ↗'; ?></span>
				</span>
			</button>
		</div>
		<div class="m1-app-stage lp-mobile-only">
			<?php LivingProofSurfaces::video( $items[0]['media'] ); ?>
			<img class="stage-poster" data-lp-poster src="<?php echo esc_url( $belgium['media'] . '.webp' ); ?>" width="<?php echo (int) $belgium['width']; ?>" height="<?php echo (int) $belgium['height']; ?>" alt="<?php echo esc_attr( $belgium['alt'] ); ?>" loading="lazy" hidden>
			<div class="m1-card-shade" aria-hidden="true"></div>
			<div class="m1-app-rail">
				<?php foreach ( array_slice( $items, 0, 4 ) as $i => $item ) : ?>
					<button type="button" class="m1-thumb-btn" data-lp-short="<?php echo (int) $i; ?>" data-lp-item="<?php echo esc_attr( (string) wp_json_encode( $item ) ); ?>" aria-pressed="<?php echo 0 === $i ? 'true' : 'false'; ?>" aria-label="<?php echo esc_attr( $item['title'] ); ?>">
						<img src="<?php echo esc_url( $item['media'] . '.webp' ); ?>" width="<?php echo (int) $item['width']; ?>" height="<?php echo (int) $item['height']; ?>" loading="lazy" alt="<?php echo esc_attr( $item['alt'] ); ?>">
					</button>
				<?php endforeach; ?>
			</div>
			<div class="lp-mobile-caption">
				<span class="lp-tag lp-tag-pill" data-lp-copy="tag"><?php echo esc_html( $items[0]['tag'] ); ?></span>
				<strong class="lp-caption-title" data-lp-copy="title"><?php echo esc_html( $items[0]['title'] ); ?></strong>
				<span class="lp-caption-sub" data-lp-copy="sub"><?php echo esc_html( $items[0]['sub'] ); ?></span>
				<a class="lp-mobile-action" data-lp-short-link href="<?php echo esc_url( $items[0]['url'] ); ?>" target="_blank" rel="noopener"><span data-lp-copy="icon" aria-hidden="true">▶</span> <?php echo 'de' === $lang ? 'Vollvideo / Daten ↗' : 'Full video / specs ↗'; ?></a>
				<button type="button" class="lp-mobile-action lp-oem-trigger" data-yt-id="<?php echo esc_attr( $belgium['film'] ); ?>" data-yt-title="<?php echo esc_attr( $belgium['title'] ); ?>" aria-haspopup="dialog" hidden>▶ <?php echo 'de' === $lang ? 'Vollvideo / Daten ↗' : 'Full video / specs ↗'; ?></button>
			</div>
		</div>
		<?php if ( $profile || $scope ) : ?>
			<p class="lp-short-references lp-channel-pills">
				<?php if ( $profile ) : ?>
					<a class="lp-mobile-only" href="<?php echo esc_url( $profile ); ?>"><?php echo esc_html( $copy['noteAuthor'] ); ?> →</a>
				<?php endif; ?>
				<?php if ( $scope ) : ?>
					<a href="<?php echo esc_url( $scope ); ?>"><?php echo esc_html( 'de' === $lang ? 'Projektunterstützung' : 'Project support' ); ?> →</a>
				<?php endif; ?>
			</p>
		<?php endif; ?>
	</div>
	<dialog class="lp-oem-dialog" aria-labelledby="lp-oem-title">
		<div class="lp-dialog-head"><strong id="lp-oem-title"></strong><button type="button" data-lp-close aria-label="<?php echo 'de' === $lang ? 'Schließen' : 'Close'; ?>">×</button></div>
		<div class="lp-dialog-player"></div>
	</dialog>
</section>

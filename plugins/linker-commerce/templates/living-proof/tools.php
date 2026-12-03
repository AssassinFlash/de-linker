<?php
/**
 * Four-step engineering walkthrough and Chester's project inquiry.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

use Linker\Commerce\Presentation\LivingProofSurfaces;
?>
<section id="living-proof-tools" class="lp-surface" style="background-color:<?php echo esc_attr( $bg ); ?>" data-lp-steps="<?php echo esc_attr( (string) wp_json_encode( $steps ) ); ?>">
	<div class="lp-inner">
		<header class="lp-tool-head">
			<span class="lp-eyebrow lp-desktop-only"><?php echo esc_html( $copy['eyebrow'] ); ?></span><span class="lp-eyebrow lp-mobile-only"><?php echo esc_html( $copy['catLabel'] ); ?></span>
			<h2 class="lp-h2"><?php echo esc_html( $copy['h2'] ); ?></h2>
		</header>
		<div class="m3-split-desktop lp-desktop-only">
			<div class="m3-nav-card">
				<div>
					<div class="lp-nav-title"><?php echo esc_html( $copy['catLabel'] ); ?></div>
					<?php foreach ( $steps as $i => $entry ) : ?>
						<button type="button" class="m3-step-btn" data-lp-step="<?php echo (int) $i; ?>" aria-pressed="<?php echo $active === $i ? 'true' : 'false'; ?>">
							<span class="m3-step-label"><?php echo esc_html( $entry['label'] ); ?></span><span aria-hidden="true">→</span><span class="m3-progress-line" aria-hidden="true"></span>
						</button>
					<?php endforeach; ?>
				</div>
				<div class="lp-tool-expert">
					<img src="<?php echo esc_url( $portrait ); ?>" alt="<?php echo esc_attr__( 'Chester John, energy storage advisor at Linker', 'linker-commerce' ); ?>" loading="lazy" width="56" height="56">
					<div><strong><?php echo esc_html( $copy['expertTitle'] ); ?></strong><small><?php echo esc_html( $copy['expertSub'] ); ?></small><a href="<?php echo esc_url( $inquiry ); ?>"><?php echo esc_html( $copy['expertCta'] ); ?></a></div>
				</div>
			</div>
			<div class="m3-stage-wrap">
				<div class="m3-video-frame"><?php LivingProofSurfaces::video( $step['media'] ); ?></div>
				<div class="m3-hud-dock">
					<div>
						<span data-lp-copy="m1Label"><?php echo esc_html( $step['m1Label'] ); ?></span>
						<div class="lp-primary-reading"><strong data-lp-copy="m1Val"><?php echo esc_html( $step['m1Val'] ); ?></strong><span data-lp-copy="m1Sub"><?php echo esc_html( $step['m1Sub'] ); ?></span></div>
					</div>
					<div>
						<div class="lp-secondary-reading"><span data-lp-copy="m2Label"><?php echo esc_html( $step['m2Label'] ); ?></span><strong data-lp-copy="m2Val"><?php echo esc_html( $step['m2Val'] ); ?></strong></div>
						<div class="m3-tick-bar" aria-hidden="true">
							<?php
							for ( $tick = 0; $tick < 18; ++$tick ) :
								?>
								<span class="m3-tick<?php echo $tick < $step['ticks'] ? ' on' : ''; ?>"></span>
							<?php endfor; ?>
						</div>
						<span class="lp-tick-caption" data-lp-copy="m2Sub"><?php echo esc_html( $step['m2Sub'] ); ?></span>
					</div>
					<a class="lp-open-tool" data-lp-tool-url data-lp-copy="cta" href="<?php echo esc_url( $step['url'] ); ?>"><?php echo esc_html( $step['cta'] ); ?></a>
				</div>
			</div>
		</div>
		<div class="lp-mobile-only">
			<div class="m3-mobile-pills">
				<?php foreach ( $steps as $i => $entry ) : ?>
					<button type="button" class="m3-mpill" data-lp-step="<?php echo (int) $i; ?>" aria-pressed="<?php echo $active === $i ? 'true' : 'false'; ?>">
						<span class="m3-mpill-icon" aria-hidden="true"><?php echo esc_html( $entry['icon'] ); ?></span><?php echo esc_html( $entry['shortPill'] ); ?>
					</button>
				<?php endforeach; ?>
			</div>
			<div class="lp-mobile-tool">
				<div class="m3-video-frame"><?php LivingProofSurfaces::video( $step['media'] ); ?></div>
				<div class="lp-mobile-dock">
					<div><span data-lp-copy="m1Label"><?php echo esc_html( $step['m1Label'] ); ?></span><strong data-lp-copy="m1Val"><?php echo esc_html( $step['m1Val'] ); ?></strong><small data-lp-copy="m1Sub"><?php echo esc_html( $step['m1Sub'] ); ?></small></div>
					<a class="lp-open-tool" data-lp-tool-url href="<?php echo esc_url( $step['url'] ); ?>"><?php echo 'de' === $lang ? 'Öffnen ↗' : 'Open ↗'; ?></a>
				</div>
			</div>
			<a class="lp-mobile-expert" href="<?php echo esc_url( $inquiry ); ?>">
				<img src="<?php echo esc_url( $portrait ); ?>" alt="<?php echo esc_attr__( 'Chester John, energy storage advisor at Linker', 'linker-commerce' ); ?>" loading="lazy" width="40" height="40">
				<span><strong><?php echo esc_html( $copy['expertTitle'] ); ?></strong><small><?php echo esc_html( $copy['expertSub'] ); ?></small></span><b aria-hidden="true">→</b>
			</a>
		</div>
	</div>
</section>

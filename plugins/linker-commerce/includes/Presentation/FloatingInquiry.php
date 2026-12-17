<?php
/**
 * Contextual project desk on commercial pages.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use Linker\Commerce\Products\ProductLanguage;
use WP_Post;

/** The commercial desk and its mobile actions share the direct inquiry dialog. */
final class FloatingInquiry {

	private const SCRIPT = 'linker-floating-inquiry';

	/** Load the client on pages with a commercial inquiry surface. */
	public static function enqueue(): void {
		if ( ! self::eligible() ) {
			return;
		}
		$file = 'assets/floating-inquiry.js';
		$root = dirname( __DIR__, 2 );
		wp_enqueue_script( self::SCRIPT, plugins_url( $file, $root . '/linker-commerce.php' ), array(), AssetVersion::of( $root . '/' . $file ), true );
	}

	/** Match the native route or the commercial page's LiveCanvas content in either language. */
	private static function eligible(): bool {
		if ( is_front_page() || is_singular( array( 'product', 'post' ) ) || ( function_exists( 'is_shop' ) && ( is_shop() || is_product_taxonomy() ) ) ) {
			return true;
		}
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post || 'page' !== $post->post_type ) {
			return false;
		}
		$content = $post->post_content . "\n" . ( $GLOBALS['lc_main_html'] ?? '' );
		return 1 === preg_match( '/\bid\s*=\s*(["\'])(?:tv-(?:solution-v1|rs-page-v1|cs-page-v1|utility-page-v1|solutions-developers-v1|cp-page-v1)|installer-journal|service-redesign)\1|\[linker_(?:compatibility_matrix|eu_grid_compliance_hub|expert_profile)(?=[\s\/\]])/i', $content );
	}

	/** Print inert controls. The phone product bar already belongs to the product template. */
	public static function render(): void {
		if ( ! wp_script_is( self::SCRIPT, 'enqueued' ) ) {
			return;
		}
		$de        = ProductLanguage::is_de();
		$context   = DirectInquiryLink::context( 'dock' );
		$portrait  = plugins_url( 'assets/chester-john.webp', dirname( __DIR__, 2 ) . '/linker-commerce.php' );
		$thumbnail = $context['thumb_url'];
		$advisor   = __( 'Chester John, energy storage advisor at Linker', 'linker-commerce' );
		$desk      = $de ? 'Persönliche Beratung für Speicherprojekte' : '1-on-1 Storage Project Desk';
		$quote     = $de ? 'Angebot anfragen' : 'Request quote';
		?>
		<template id="lk-floating-cta-template">
			<aside class="lk-glass-dock" aria-label="<?php echo esc_attr( $desk ); ?>" data-nosnippet>
				<img class="<?php echo '' === $thumbnail ? 'lk-desk-portrait' : 'lk-desk-product'; ?>" src="<?php echo esc_url( '' === $thumbnail ? $portrait : $thumbnail ); ?>" width="36" height="36" alt="<?php echo esc_attr( '' === $thumbnail ? $advisor : ( '' !== trim( $context['title'] ) ? $context['title'] : $advisor ) ); ?>" loading="lazy" decoding="async">
				<div class="lk-desk-label"><strong><?php echo esc_html( $desk ); ?></strong><span>DE <?php echo esc_html( ContactChannels::GERMANY_PHONE ); ?> · WA <?php echo esc_html( ContactChannels::DIRECT_PHONE ); ?></span></div>
				<?php self::buttons( $context, 'dock', $de ? 'Projektangebot' : '1-Step Quote' ); ?>
			</aside>
			<aside class="lk-proactive-advisor" aria-labelledby="lk-advisor-title" data-nosnippet hidden>
				<div class="lk-advisor-head">
					<img class="lk-desk-portrait" src="<?php echo esc_url( $portrait ); ?>" width="42" height="42" alt="<?php echo esc_attr( $advisor ); ?>" loading="lazy" decoding="async">
					<div><strong id="lk-advisor-title"><?php echo esc_html( $de ? 'Planen Sie ein Speicherprojekt?' : 'Planning a storage project?' ); ?></strong><span>Chester John · <?php echo esc_html( $de ? 'Technische Projektberatung' : 'Engineering Desk' ); ?></span></div>
					<button type="button" data-inq-advisor-close aria-label="<?php echo esc_attr( $de ? 'Beratungshinweis schließen' : 'Dismiss project advisor' ); ?>">×</button>
				</div>
				<p><?php echo esc_html( $de ? 'Nennen Sie mir die gewünschte Leistung (kW) und Kapazität (kWh). Ich prüfe passende Wechselrichter und Batterien sowie die Netzanschlussunterlagen für Ihren Standort.' : 'Share your target power (kW) and capacity (kWh). I’ll check inverter and battery pairings and the grid documents for your site.' ); ?></p>
				<div class="lk-inquiry-actions"><?php self::buttons( $context, 'advisor', $quote ); ?></div>
			</aside>
			<?php if ( ! is_singular( 'product' ) ) : ?>
				<aside class="lk-mobile-cta-bar" aria-label="<?php echo esc_attr( $desk ); ?>" data-nosnippet>
					<?php self::buttons( $context, 'mobile-bar', $quote, true ); ?>
				</aside>
			<?php endif; ?>
		</template>
		<?php
	}

	/**
	 * Open the same item in the requested dialog tab.
	 *
	 * @param array<string,int|string> $context Current product or page.
	 * @param string                   $surface Lead surface.
	 * @param string                   $quote   Localized quote label.
	 * @param bool                     $whatsapp_first Lead with the chat action on phones.
	 */
	private static function buttons( array $context, string $surface, string $quote, bool $whatsapp_first = false ): void {
		$context['surface'] = $surface;
		$quote_button       = '<button type="button" class="lk-quote-pill" aria-haspopup="dialog"' . DirectInquiryLink::attribute( $context ) . '>' . esc_html( $quote ) . '</button>';
		$context['tab']     = 'wa';
		$whatsapp_button    = '<button type="button" class="lk-wa-pill" aria-haspopup="dialog"' . DirectInquiryLink::attribute( $context ) . '>' . ContactChannels::whatsapp_icon() . ' WhatsApp</button>';
		echo $whatsapp_first ? $whatsapp_button . $quote_button : $quote_button . $whatsapp_button; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Labels and context attributes are escaped above; the icon is static markup.
	}
}

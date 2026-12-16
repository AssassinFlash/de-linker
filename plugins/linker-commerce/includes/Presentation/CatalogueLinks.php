<?php
/**
 * Header actions, language switch, configurator link and product icons.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use Linker\Commerce\Planning\DraftContents;
use Linker\Commerce\Products\Publication;
use Linker\Commerce\Products\SelectionFacts;
use WC_Product;

/** Header actions, language switch, configurator link and product icons. */
final class CatalogueLinks {

	/**
	 * The two desktop clusters and the compact bar share a single search dialog
	 * and account menu. The original single-row partial still calls part=all.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function header_utilities( $atts = array() ): string {
		$attributes = shortcode_atts( array( 'part' => 'all' ), (array) $atts );
		if ( 'mobile-language' === $attributes['part'] ) {
			return $this->language_toggle( 'lnk-lang-toggle--mobile' );
		}
		if ( 'contacts' === $attributes['part'] ) {
			$phone = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 3h4l2 5-3 2a16 16 0 0 0 7 7l2-3 5 2v4a2 2 0 0 1-2 2C10 21 3 14 2 5a2 2 0 0 1 2-2Z"/></svg>';
			return '<a class="tv-topbar-tel" href="tel:' . esc_attr( ContactChannels::value( array( 'channel' => 'germany_tel' ) ) ) . '">' . $phone . esc_html( ContactChannels::value( array( 'channel' => 'germany_phone' ) ) ) . '</a>'
				. ContactChannels::link( 'WhatsApp', '', 'tv-header-utility tv-header-whatsapp', 'tv-header-utility-label' );
		}
		$cart_url      = function_exists( 'wc_get_cart_url' ) ? (string) wc_get_cart_url() : '';
		$account       = function_exists( 'wc_get_account_endpoint_url' ) ? (string) wc_get_account_endpoint_url( 'dashboard' ) : '';
		$logged_in     = is_user_logged_in();
		$account_label = $logged_in ? __( 'My account', 'linker-commerce' ) : __( 'Account', 'linker-commerce' );
		$count         = function_exists( 'WC' ) && null !== WC()->cart ? (int) WC()->cart->get_cart_contents_count() : 0;
		$shop          = function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'shop' ) : PageUrls::home();
		$search_icon   = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>';
		$cart_icon     = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="8" y="2" width="8" height="5" rx="2"/><path d="M8 4H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2h-2M8 12h.5m3.5 0h4M8 17h.5m3.5 0h4"/></svg>';
		$user_icon     = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><circle cx="12" cy="8" r="3.4"/><path stroke-linecap="round" d="M5.2 19.4a7 7 0 0 1 13.6 0"/></svg>';
		$html          = '<a href="' . esc_url( $shop . '#search-box' ) . '" class="tv-header-utility tv-header-search" data-tv-header-search data-search-min="' . \Linker\Commerce\Products\ProductSearch::MIN_LENGTH . '" data-search-url="' . esc_url( rest_url( 'linker/v1/catalog-search' ) ) . '" aria-label="' . esc_attr__( 'Search products', 'linker-commerce' ) . '">' . $search_icon . '<span class="tv-header-utility-label">' . esc_html__( 'Search', 'linker-commerce' ) . '</span></a>';
		$count_url     = esc_url( rest_url( 'wc/store/v1/cart' ) );
		$badge         = $count > 0 ? '<span class="tv-b2b-acct-count">' . esc_html( (string) $count ) . '</span>' : '';
		$mobile        = 'mobile' === $attributes['part'];
		$utility       = $mobile ? 'tv-mobile-utility' : 'tv-header-utility';
		$draft         = '<a href="' . esc_url( $cart_url ) . '" class="' . $utility . ' tv-header-cart-link" rel="nofollow" data-cart-count-url="' . $count_url . '" data-draft-count-url="' . esc_url( rest_url( 'linker/v1/draft-count' ) ) . '" aria-label="' . esc_attr__( 'Solution draft', 'linker-commerce' ) . '">' . $cart_icon . '<span class="tv-header-utility-label">' . esc_html__( 'Solution draft', 'linker-commerce' ) . '</span>' . $badge . '</a>';
		if ( $mobile ) {
			$links = $draft . ContactChannels::link( 'WhatsApp', '', 'tv-mobile-utility tv-header-whatsapp', 'tv-header-utility-label' );
			if ( $logged_in ) {
				return $links . '<details class="tv-mobile-account"><summary class="tv-mobile-summary">' . esc_html( $account_label ) . '</summary>' . self::account_menu_links() . '</details>';
			}
			$account_label = __( 'Sign in', 'linker-commerce' );
			return $links . '<a href="' . esc_url( $account ) . '" class="tv-mobile-utility tv-b2b-mobile-portal-link" rel="nofollow" aria-label="' . esc_attr( $account_label ) . '">' . $user_icon . '<span class="tv-header-utility-label">' . esc_html( $account_label ) . '</span></a>' . AccountLinks::create();
		}
		$html   .= $draft;
		$desktop = 'desktop' === $attributes['part'];
		$html   .= $desktop
			? $this->language_toggle( 'lnk-lang-toggle--desktop' )
			: ContactChannels::link( 'WhatsApp', '', 'tv-header-utility tv-header-whatsapp', 'tv-header-utility-label' );
		if ( 'mobile-bar' === $attributes['part'] ) {
			return $html;
		}
		$html .= '<div class="tv-b2b-acct"><button type="button" class="tv-b2b-acct-btn" aria-haspopup="true" aria-controls="linker-header-account-menu" aria-expanded="false" aria-label="' . esc_attr( $account_label ) . '"><span class="tv-b2b-acct-avatar">' . $user_icon . '</span><span class="tv-header-utility-label">' . esc_html( $account_label ) . '</span><span class="tv-b2b-acct-chev"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></span></button>';
		$html .= '<div id="linker-header-account-menu" class="tv-b2b-acct-menu" hidden>';
		if ( $logged_in ) {
			$html .= self::account_menu_links();
		} else {
			$html .= '<a class="tv-b2b-acct-link" rel="nofollow" href="' . esc_url( $account ) . '">' . esc_html__( 'Sign in', 'linker-commerce' ) . '</a>' . AccountLinks::create();
		}
		$html .= '</div></div>';
		return $desktop ? $html : $html . $this->language_toggle( 'lnk-lang-toggle--desktop' );
	}

	/** Woo supplies one set of signed-in destinations for the desktop and native drawer. */
	private static function account_menu_links(): string {
		$html = '';
		// Account\\Menu filters Woo's one menu; every account surface reads it.
		// The sign-out entry is Woo's nonce-carrying URL (one click, ticket
		// #184); the plain endpoint URL would ask for confirmation first.
		foreach ( wc_get_account_menu_items() as $endpoint => $label ) {
			$url   = 'customer-logout' === $endpoint && function_exists( 'linker_commerce_logout_url' ) ? linker_commerce_logout_url() : esc_url_raw( wc_get_account_endpoint_url( $endpoint ) );
			$html .= '<a class="tv-b2b-acct-link' . ( 'customer-logout' === $endpoint ? ' is-out' : '' ) . '" rel="nofollow" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
		}
		return $html;
	}

	/**
	 * The footer's language switcher, from the same implementation as the
	 * header's toggle (LanguageLinks, ticket #263).
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function language_switch( $atts = array() ): string {
		unset( $atts );
		return ( new LanguageLinks() )->footer();
	}

	/**
	 * The language toggle, as the live header carries it.
	 *
	 * @param string $variant The toggle's variant class.
	 */
	private function language_toggle( string $variant ): string {
		return ( new LanguageLinks() )->toggle( $variant );
	}

	/**
	 * The solution configurator page's address in the page's language, ''
	 * when the page does not exist (the sidebar tool card links here).
	 */
	public static function configurator_page_url(): string {
		return PageUrls::translated( 'solution-configurator' );
	}

	/**
	 * The planner takes a single equipment identity, never a purchase quantity.
	 *
	 * @param int $id Local product ID.
	 */
	public static function configurator_product_url( int $id ): string {
		$planner   = self::configurator_page_url();
		$canonical = Publication::canonical_id( $id );
		if ( '' === $planner || $canonical < 1 ) {
			return '';
		}
		return add_query_arg(
			array(
				'step'       => 'equipment',
				'product_id' => (string) $canonical,
			),
			$planner
		);
	}

	/**
	 * Offer an independent design only for equipment outside a report.
	 *
	 * @param array<string,mixed> $line Woo draft line.
	 */
	public static function draft_configurator( array $line ): void {
		$product = $line['data'] ?? null;
		if ( isset( $line[ DraftContents::LINE_META ] ) || ! $product instanceof WC_Product || ! $product->is_visible() ) {
			return;
		}
		$id = (int) $product->get_id();
		if ( ! Publication::published_ids( array( $id ), true ) || ! in_array( SelectionFacts::for_product( $id )->device_class, SelectionFacts::DEVICE_CLASSES, true ) ) {
			return;
		}
		$url = self::configurator_product_url( $id );
		if ( '' !== $url ) {
			echo '<div><a data-linker-draft-configure rel="nofollow" href="' . esc_url( $url ) . '">' . esc_html__( 'Open configurator', 'linker-commerce' ) . '</a></div>';
		}
	}

	/**
	 * One of the page's line icons as the design draws it: a 20px stroke icon
	 * from the page's own icon set. The name maps to the shape; the CSS sizes
	 * and colors it.
	 *
	 * @param string $name The icon name.
	 */
	public static function icon( string $name ): string {
		$paths = array(
			'check'    => '<path d="m5 12 4 4L19 6"/>',
			'chevron'  => '<path d="m6 9 6 6 6-6"/>',
			'compare'  => '<path d="M5 4v16M12 4v16M19 4v16M3 8h4M10 15h4M17 10h4"/>',
			'ask'      => '<path d="M21 15a4 4 0 0 1-4 4H8l-5 4V7a4 4 0 0 1 4-4h10a4 4 0 0 1 4 4z"/>',
			'file'     => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8ZM14 2v6h6M8 13h8M8 17h6"/>',
			'download' => '<path d="M12 3v12m-5-5 5 5 5-5M4 16v5h16v-5"/>',
		);
		$open  = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">';
		return $open . ( $paths[ $name ] ?? '' ) . '</svg>';
	}
}

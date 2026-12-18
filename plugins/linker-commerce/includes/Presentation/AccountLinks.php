<?php
/**
 * Native account addresses and reviewed words for LC guest entry fragments.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use Linker\Commerce\Account\AccountReturn;
use Linker\Commerce\Account\AuthTemplates;

/** LC owns the links' markup; Woo owns whether registration is available. */
final class AccountLinks {

	/** The localised company editor used by the workspace and review notices. */
	public static function company_url(): string {
		return wc_get_endpoint_url( 'edit-address', 'billing', wc_get_page_permalink( 'myaccount' ) );
	}

	/**
	 * Render the primary account link in an email without storefront styles.
	 *
	 * @param string $url   Destination for this recipient.
	 * @param string $label Localized action.
	 */
	public static function email_button( string $url, string $label ): void {
		?>
		<p style="margin: 20px 0;">
			<a href="<?php echo esc_url( $url ); ?>" style="display: block; padding: 16px; background-color: #0c766a; border-radius: 10px; color: #ffffff; font-size: 16px; font-weight: 700; line-height: 24px; text-align: center; text-decoration: none;"><?php echo esc_html( $label ); ?></a>
		</p>
		<?php
	}

	/** Data fragments used by the LC partials and the tool mount. */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'planner_links' ) );
		add_shortcode( 'linker_create_account', array( self::class, 'create' ) );
		add_shortcode( 'linker_guest_account_links', array( self::class, 'guest_links' ) );
		add_shortcode( 'linker_footer_account', array( self::class, 'footer' ) );
		add_shortcode( 'linker_footer_account_count', array( self::class, 'footer_count' ) );
	}

	/** Keep the selected project and unsent message across guest account choices. */
	public function planner_links(): void {
		$checkout = is_checkout();
		if ( is_user_logged_in() || ! is_page() ) {
			return;
		}
		$returning = is_account_page() && '' !== AccountReturn::requested();
		if ( ! $checkout && ! $returning && get_permalink() !== PageUrls::translated( 'solution-configurator' ) ) {
			return;
		}
		$root = dirname( __DIR__, 2 );
		wp_enqueue_script(
			'linker-project-account',
			plugins_url( 'assets/project-account.js', $root . '/linker-commerce.php' ),
			$checkout ? array( 'linker-draft-quantities' ) : array(),
			AssetVersion::of( $root . '/assets/project-account.js' ),
			true
		);
	}

	/** The existing footer account tile, with independent guest destinations. */
	public static function footer(): string {
		return strtr(
			Tokens::read( dirname( __DIR__, 2 ) . '/content/livecanvas/account/footer-entry.html' ),
			array(
				'{{signin-url}}' => esc_url( wc_get_page_permalink( 'myaccount' ) ),
				'{{signin}}'     => esc_html__( 'Sign in', 'linker-commerce' ),
				'{{create}}'     => self::create(),
			)
		);
	}

	/** The number of account destinations in the footer panel. */
	public static function footer_count(): string {
		return '' === self::create() ? '03' : '04';
	}

	/** The guest's two account entries, outside the tool's React root. */
	public static function guest_links(): string {
		if ( is_user_logged_in() ) {
			return '';
		}
		return strtr(
			Tokens::read( dirname( __DIR__, 2 ) . '/content/livecanvas/account/guest-links.html' ),
			array(
				'{{signin-url}}' => esc_url( wc_get_page_permalink( 'myaccount' ) ),
				'{{signin}}'     => esc_html__( 'Sign in', 'linker-commerce' ),
				'{{create}}'     => self::create(),
			)
		);
	}

	/** Localized account destinations for a guest comparison price cell.
	 *
	 * @param string $price Existing safe price prompt.
	 * @param string $return_url Localized comparison URL assembled from the displayed columns.
	 */
	public static function comparison_price( string $price, string $return_url ): string {
		$query  = array( 'redirect_to' => rawurlencode( $return_url ) );
		$create = self::registration( $query );
		if ( '' === $create ) {
			return $price;
		}
		return strtr(
			Tokens::read( dirname( __DIR__, 2 ) . '/content/livecanvas/account/compare-price.html' ),
			array(
				'{{price-label}}' => esc_attr( wp_strip_all_tags( $price ) ),
				'{{signin}}'      => esc_html__( 'Sign in', 'linker-commerce' ),
				'{{signin-url}}'  => esc_url( add_query_arg( $query, wc_get_page_permalink( 'myaccount' ) ) ),
				'{{create}}'      => $create,
			)
		);
	}

	/** One direct registration entry, empty when this visitor cannot register. */
	public static function create(): string {
		return self::registration( array() );
	}

	/**
	 * Registration link with a site-generated destination.
	 *
	 * @param array<string,int|string> $query Local account form parameters.
	 */
	public static function registration( array $query ): string {
		if ( is_user_logged_in() || 'yes' !== get_option( 'woocommerce_enable_myaccount_registration', 'no' ) ) {
			return '';
		}
		$url = AuthTemplates::register_url();
		if ( '' === $url ) {
			return '';
		}
		return strtr(
			Tokens::read( dirname( __DIR__, 2 ) . '/content/livecanvas/account/create-account.html' ),
			array(
				'{{register-url}}' => esc_url( $query ? add_query_arg( $query, $url ) : $url ),
				'{{create}}'       => esc_html__( 'Create account', 'linker-commerce' ),
			)
		);
	}
}

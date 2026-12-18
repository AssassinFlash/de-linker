<?php
/**
 * What the solution draft and the Proforma request page say about prices.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Gating;

use Linker\Commerce\Inquiry\CheckoutRetry;
use Linker\Commerce\Presentation\AccountLinks;
use Linker\Commerce\Presentation\ContactChannels;
use Linker\Commerce\Presentation\Tokens;
use Linker\Commerce\Vocabulary\Terms;
use WC_Order;
use WC_Product;

/**
 * For guests, the solution draft shows no totals but the way to prices: log in
 * and request a quotation, or create an account. For customers, a draft with
 * lines that carry no price says that the quotation prices them.
 */
final class DraftSummary {

	/**
	 * Sets up the summary.
	 *
	 * @param CommerceState $state   The price rule.
	 * @param PriceDisplay  $display The price display (inquiry lines without a price).
	 */
	public function __construct(
		private readonly CommerceState $state,
		private readonly PriceDisplay $display
	) {}

	/**
	 * Replaces the totals box of the solution draft when the visitor sees no
	 * prices. A guest reads the guest box; a signed-in account under review or
	 * restricted reads its own state and never "No account yet? Register" —
	 * it already has an account, and the register page would bounce it back.
	 * Runs on woocommerce_cart_collaterals before WooCommerce prints the totals.
	 * The registration entry observes Woo registration and visitor state.
	 */
	public function guest_totals(): void {
		if ( $this->state->visitor_sees_prices() ) {
			return;
		}
		remove_action( 'woocommerce_cart_collaterals', 'woocommerce_cart_totals', 10 );
		$reason  = $this->state->visitor_reason();
		$message = match ( $reason ) {
			CommerceState::LOGIN => __( 'You can send this solution draft without an account. Net prices are available after account approval.', 'linker-commerce' ),
			CommerceState::APPROVAL => __( 'You can send this solution draft. Your account is under review; net prices appear after approval.', 'linker-commerce' ),
			default => __( 'You can send this solution draft. Net prices are not available for your account.', 'linker-commerce' ),
		};
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- LC markup; dynamic values are escaped below or by the corresponding link helper.
		echo strtr(
			Tokens::read( dirname( __DIR__, 2 ) . '/content/livecanvas/account/draft-summary.html' ),
			array(
				'{{message}}' => esc_html( $message ),
				'{{proceed}}' => $this->proceed_button(),
				'{{create}}'  => AccountLinks::create(),
				'{{genie}}'   => ContactChannels::form_assistant(),
			)
		);
	}

	/**
	 * Associate the summary's submit button with Woo's native cart fields and nonce.
	 *
	 * @param string $output Rendered shortcode.
	 * @param string $tag Shortcode name.
	 */
	public function identify_cart_form( string $output, string $tag ): string {
		if ( 'woocommerce_cart' !== $tag ) {
			return $output;
		}
		$tags = new \WP_HTML_Tag_Processor( $output );
		if ( $tags->next_tag(
			array(
				'tag_name'   => 'FORM',
				'class_name' => 'woocommerce-cart-form',
			)
		) ) {
			$tags->set_attribute( 'id', 'linker-woo-cart-form' );
			while ( $tags->next_tag(
				array(
					'tag_name'   => 'INPUT',
					'class_name' => 'qty',
				)
			) ) {
				if ( str_starts_with( (string) $tags->get_attribute( 'name' ), 'cart[' ) ) {
					$tags->set_attribute( 'required', true );
				}
			}
		}
		return $tags->get_updated_html();
	}

	/**
	 * Preserve the original recovery context on Woo's verified proceed redirect.
	 *
	 * @param bool $updated Whether Woo changed the cart.
	 */
	public function carry_checkout_retry( bool $updated ): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Woo dispatches this filter after verifying the cart nonce.
		$handle = isset( $_POST['proceed'], $_POST[ CheckoutRetry::HANDLE ] ) && is_string( $_POST[ CheckoutRetry::HANDLE ] ) ? sanitize_text_field( wp_unslash( $_POST[ CheckoutRetry::HANDLE ] ) ) : '';
		if ( '' !== $handle && null !== CheckoutRetry::read( $handle ) ) {
			add_filter( 'woocommerce_get_checkout_url', static fn ( string $url ): string => add_query_arg( CheckoutRetry::HANDLE, $handle, $url ) );
		}
		return $updated;
	}

	/** Primary action in the priced and unpriced summaries. */
	private function proceed_button(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This handle is only used on the submitting visitor's validated session.
		$handle = isset( $_GET[ CheckoutRetry::HANDLE ] ) && is_string( $_GET[ CheckoutRetry::HANDLE ] ) ? sanitize_text_field( wp_unslash( $_GET[ CheckoutRetry::HANDLE ] ) ) : '';
		$retry  = '' !== $handle && wp_is_uuid( $handle, 4 ) ? sprintf( '<input type="hidden" form="linker-woo-cart-form" name="%s" value="%s" />', esc_attr( CheckoutRetry::HANDLE ), esc_attr( $handle ) ) : '';
		return strtr(
			Tokens::read( dirname( __DIR__, 2 ) . '/content/livecanvas/account/draft-proceed.html' ),
			array(
				'{{retry}}'   => $retry,
				'{{inquiry}}' => esc_html( Terms::continue_to_inquiry() ),
			)
		);
	}

	/** Woo's priced cart summary. */
	public function proceed(): void {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped button and form assistant fragments.
		echo $this->proceed_button() . ContactChannels::form_assistant();
	}

	/**
	 * Under the totals: lines without a price are priced in the quotation.
	 * Runs on woocommerce_cart_totals_after_order_total and
	 * woocommerce_review_order_after_order_total (inside the totals table).
	 */
	public function unpriced_note(): void {
		if ( ! $this->state->visitor_sees_prices() || ! $this->draft_has_unpriced_lines() ) {
			return;
		}
		printf(
			'<tr class="linker-unpriced-note"><td colspan="2">%s</td></tr>',
			esc_html__( 'For products without a price, we state the price in your quotation.', 'linker-commerce' )
		);
	}

	/**
	 * Under an inquiry's table (confirmation, inquiry page, customer email): lines
	 * without a price are priced in the quotation. The note speaks to the customer,
	 * so the team's email leaves it out. Runs on
	 * woocommerce_order_details_after_order_table and woocommerce_email_after_order_table.
	 *
	 * @param WC_Order $order         Inquiry.
	 * @param bool     $sent_to_admin Whether the email goes to the team.
	 * @param bool     $plain_text    Whether the email is plain text.
	 */
	public function inquiry_note( WC_Order $order, bool $sent_to_admin = false, bool $plain_text = false ): void {
		if ( $sent_to_admin || ! $this->display->has_unpriced_lines( $order ) ) {
			return;
		}
		$note = __( 'For products without a price, we state the price in your quotation.', 'linker-commerce' );
		if ( $plain_text ) {
			echo "\n" . esc_html( $note ) . "\n";
		} else {
			printf( '<p class="linker-unpriced-note">%s</p>', esc_html( $note ) );
		}
	}

	/**
	 * Whether a line of the current solution draft shows a text instead of a price.
	 */
	private function draft_has_unpriced_lines(): bool {
		foreach ( WC()->cart->get_cart() as $line ) {
			$product = $line['data'] ?? null;
			if ( $product instanceof WC_Product && null !== $this->state->reason( $product, CommerceState::CARD ) ) {
				return true;
			}
		}
		return false;
	}
}

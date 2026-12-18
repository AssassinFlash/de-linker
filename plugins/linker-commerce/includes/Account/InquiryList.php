<?php
/**
 * The customer's inquiries.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Account;

use Linker\Commerce\Contact\Form;
use Linker\Commerce\Contact\FormFields;
use Linker\Commerce\Contact\InquiryReference;
use Linker\Commerce\Contact\SelectionContext;
use Linker\Commerce\Genie\ProjectBrief;
use Linker\Commerce\Planning\Context;
use Linker\Commerce\Presentation\ContactChannels;
use Linker\Commerce\Presentation\PageUrls;
use Linker\Commerce\Products\Publication;
use Linker\Commerce\Inquiry\Statuses;
use Linker\Commerce\Quotation\IssuedTerms;
use Linker\Commerce\Quotation\Issuer;

use WC_Abstract_Order;
use WC_Order;
use WC_Order_Item;
use WC_Order_Item_Product;

/**
 * WooCommerce's order list and order page as the list of inquiries: number,
 * date, status, amount, "Request again", and on the inquiry page each
 * product's datasheet (docs/specs/11-commerce.md, journey step 6;
 * account-workspace.md §5.1).
 */
final class InquiryList {

	/**
	 * Product meta with the URL of the product's datasheet, a file in the
	 * site's own media library (live catalogue data, docs/research/2026-10-09/
	 * account-workspace.md §0.3).
	 */
	public const DATASHEET_META = '_delinker_datasheet_url';

	/**
	 * Only contact messages without product lines need a topic instead of a quantity.
	 *
	 * @param WC_Order $order Customer inquiry.
	 */
	public static function message_topic( WC_Order $order ): string {
		if ( self::has_quotation( $order ) || $order->get_items() || 'contact' !== $order->get_meta( '_linker_inquiry_source' ) ) {
			return '';
		}
		return FormFields::intent( $order->get_meta( '_linker_inquiry_topic' ) );
	}

	/**
	 * Keep an attached product on the owner's support request without treating it as an order line.
	 *
	 * @param WC_Order $order Customer inquiry.
	 * @param string   $topic Verified message topic.
	 * @param bool     $owned Include pages and articles on an owned inquiry.
	 * @return array{type:string,title:string,url:string,document:string}|null
	 */
	private static function message_source( WC_Order $order, string $topic, bool $owned = false ): ?array {
		$catalogue = in_array( $topic, array( 'product', 'document', 'offer' ), true );
		if ( '' === $topic || ( ! $owned && ! $catalogue ) ) {
			return null;
		}
		$stored  = SelectionContext::stored( $order->get_meta( SelectionContext::META ) );
		$id      = $stored['id'] ?? null;
		$type    = $stored['type'] ?? '';
		$allowed = 'product' === $type
			? $catalogue || 'support' === $topic
			: $owned && in_array( $type, array( 'page', 'post' ), true );
		if ( ! is_int( $id ) || ! $allowed ) {
			return null;
		}
		$source  = $stored['source'] ?? '';
		$current = SelectionContext::normalize( array( 'source' => $source ) );
		if ( array() === $current || $current['type'] !== $type || $current['id'] !== $id || $current['source'] !== $source ) {
			return null;
		}
		$document = '';
		if ( 'product' === $type ) {
			$product = Publication::is_published( $id ) ? wc_get_product( $id ) : false;
			if ( ! $product || ! $product->is_visible() ) {
				return null;
			}
		} elseif ( 'page' === $type ) {
			$document = SelectionContext::library_document( $source, $topic, $stored['selection']['document'] ?? null );
		}
		return array(
			'type'     => $type,
			'title'    => (string) $current['title'],
			'url'      => (string) $current['source'],
			'document' => $document,
		);
	}

	/**
	 * The account list and the detail share the same owner and erasure checks.
	 *
	 * @param WC_Order $order Customer inquiry.
	 * @param string   $topic Verified contact topic.
	 * @return list<string>
	 */
	private static function discussion( WC_Order $order, string $topic ): array {
		return FormFields::INTENT_DEFAULT === $topic && InquiryReference::owned( $order ) ? ProjectBrief::discussed_models( $order ) : array();
	}

	/**
	 * The overview and the inquiry list describe the same receipt.
	 *
	 * @param WC_Order $order Customer inquiry.
	 */
	public static function items_summary( WC_Order $order ): string {
		$topic = self::message_topic( $order );
		if ( '' !== $topic ) {
			$previous = InquiryReference::previous( $order );
			if ( $previous ) {
				return Form::intent_label( $topic ) . ' · ' . InquiryReference::label( $previous );
			}
			$models = self::discussion( $order, $topic );
			if ( $models ) {
				$excerpt = implode( ', ', array_slice( $models, 0, 2 ) );
				return __( 'Discussed with Genie', 'linker-commerce' ) . ' — ' . $excerpt . ( count( $models ) > 2 ? '…' : '' );
			}
			$product = self::message_source( $order, $topic );
			return null === $product ? Form::intent_label( $topic ) : $product['title'];
		}
		$terms = IssuedTerms::read( $order );
		if ( array() === $terms ) {
			return __( 'Quotation (PDF)', 'linker-commerce' );
		}
		if ( null !== $terms ) {
			$count = array_sum( array_column( $terms['lines'], 'quantity' ) );
		} else {
			$items = $order->get_items();
			if ( ! $items && Context::stored( $order ) ) {
				return __( 'Planning report', 'linker-commerce' );
			}
			$count = 0;
			foreach ( $items as $item ) {
				$count += $item->get_quantity();
			}
		}
		return sprintf(
			/* translators: %s: number of products in the inquiry. */
			_n( '%s product', '%s products', $count, 'linker-commerce' ),
			number_format_i18n( $count )
		);
	}

	/**
	 * Once issued, an inquiry can only be repeated from its verified lines.
	 *
	 * @param WC_Order $order Customer inquiry.
	 */
	private static function has_lines( WC_Order $order ): bool {
		return (bool) ( IssuedTerms::read( $order ) ?? $order->get_items() );
	}

	/**
	 * Show what the buyer already sent before offering to start a new request.
	 *
	 * @param WC_Order $order Original inquiry.
	 */
	private static function sent_requests( WC_Order $order ): void {
		$receipts = InquiryReference::follow_ups( $order );
		if ( ! $receipts ) {
			return;
		}
		echo '<div class="linker-account-topic" data-inquiry-followups>';
		echo '<strong>' . esc_html__( 'Follow-up requests', 'linker-commerce' ) . '</strong>';
		foreach ( $receipts as $receipt ) {
			self::receipt_link( $receipt );
		}
		echo '</div>';
	}

	/**
	 * A buyer may have more than one request on the same quotation.
	 *
	 * @param WC_Order $receipt A visible, direct follow-up.
	 */
	private static function receipt_link( WC_Order $receipt ): void {
		$label   = 'contact' === $receipt->get_meta( '_linker_inquiry_source' )
			? Form::intent_label( FormFields::intent( $receipt->get_meta( '_linker_inquiry_topic' ) ) )
			: __( 'Repeat inquiry', 'linker-commerce' );
		$created = $receipt->get_date_created();
		$summary = '#' . $receipt->get_order_number() . ( $created ? ' · ' . wc_format_datetime( $created ) : '' );
		?>
		<a class="linker-account-btn is-ghost" data-followup-receipt href="<?php echo esc_url( $receipt->get_view_order_url() ); ?>">
			<span class="linker-account-row-main">
				<?php echo esc_html( $label ); ?>
				<span class="linker-account-row-meta">
					<span class="linker-account-row-sub"><?php echo esc_html( $summary ); ?></span>
					<span class="linker-account-pill" data-status="<?php echo esc_attr( $receipt->get_status() ); ?>">
						<span class="linker-account-pill-dot" aria-hidden="true"></span>
						<?php echo esc_html( self::buyer_status( $receipt ) ); ?>
					</span>
				</span>
			</span>
		</a>
		<?php
	}

	/**
	 * Keep Woo's message, address and extension hooks. Only product lines can rebuild a cart.
	 *
	 * @param WC_Order $order Inquiry the current user is entitled to view.
	 */
	public static function details( WC_Order $order ): void {
		$topic   = self::message_topic( $order );
		$empty   = ! self::has_lines( $order );
		$disable = static fn (): array => array();
		$owned   = InquiryReference::owned( $order );
		$source  = self::message_source( $order, $topic, $owned );
		$models  = self::discussion( $order, $topic );
		self::sent_requests( $order );
		if ( '' !== $topic || $owned ) {
			echo '<div class="linker-account-topic">';
			$previous = InquiryReference::previous( $order );
			if ( $previous ) {
				echo wp_kses_post( InquiryReference::link( $previous ) );
			}
			if ( 'product' === ( $source['type'] ?? '' ) ) {
				echo '<strong>';
				if ( 'support' === $topic || $previous ) {
					$label = 'support' === $topic ? Form::intent_label( $topic ) : __( 'Related page', 'linker-commerce' );
					echo '<span class="linker-account-row-sub">' . esc_html( $label ) . '</span>';
				}
				echo '<a href="' . esc_url( $source['url'] ) . '">' . esc_html( $source['title'] ) . '</a></strong>';
				echo '<a class="linker-account-btn is-ghost" href="' . esc_url( $source['url'] . '#downloads' ) . '">' . esc_html__( 'Documents', 'linker-commerce' ) . '</a>';
			} elseif ( $models ) {
				echo '<strong><span class="linker-account-row-sub">' . esc_html__( 'Discussed with Genie', 'linker-commerce' ) . '</span>';
				echo esc_html( implode( ', ', $models ) ) . '</strong>';
			} elseif ( '' !== $topic ) {
				echo '<strong>' . esc_html( Form::intent_label( $topic ) ) . '</strong>';
				if ( null !== $source ) {
					echo '<a data-inquiry-source href="' . esc_url( $source['url'] ) . '">' . esc_html( $source['title'] ) . '</a>';
					if ( '' !== $source['document'] ) {
						echo '<span>' . esc_html( $source['document'] ) . '</span>';
					}
				}
			}
			if ( $owned ) {
				self::follow_up( $order, $topic, $source );
				echo wp_kses_post( ContactChannels::form_assistant() );
			}
			echo '</div>';
		}
		if ( $empty ) {
			add_filter( 'woocommerce_valid_order_statuses_for_order_again', $disable, PHP_INT_MAX );
		}
		try {
			do_action( 'woocommerce_view_order', $order->get_id() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound,WooCommerce.Commenting.CommentHooks -- Woo account hook.
		} finally {
			if ( $empty ) {
				remove_filter( 'woocommerce_valid_order_statuses_for_order_again', $disable, PHP_INT_MAX );
			}
		}
	}

	/**
	 * Keep a follow-up distinct from Woo's request-again action.
	 *
	 * @param WC_Order                                                        $order Current buyer's inquiry.
	 * @param string                                                          $topic Original contact topic, if any.
	 * @param array{type:string,title:string,url:string,document:string}|null $source Verified public source, if still available.
	 */
	private static function follow_up( WC_Order $order, string $topic, ?array $source ): void {
		$contact = PageUrls::translated( 'contact' );
		if ( '' === $contact ) {
			return;
		}
		$intent = '' !== $topic ? $topic : ( self::has_quotation( $order ) || $order->get_items() ? 'offer' : 'project' );
		$query  = array(
			FormFields::INTENT_FIELD => $intent,
			InquiryReference::FIELD  => $order->get_id(),
		);
		if ( null !== $source ) {
			$query['source'] = rawurlencode( $source['url'] );
			if ( '' !== $source['document'] ) {
				$query['document'] = rawurlencode( $source['document'] );
			}
		}
		$url = add_query_arg( $query, $contact ) . '#' . FormFields::ANCHOR;
		echo '<a class="linker-account-btn is-ghost" data-previous-inquiry href="' . esc_url( $url ) . '">' . esc_html__( 'Send another message', 'linker-commerce' ) . '</a>';
		if ( 'support' !== $intent ) {
			$query[ FormFields::INTENT_FIELD ] = 'support';
			unset( $query['source'], $query['document'] );
			$url = add_query_arg( $query, $contact ) . '#' . FormFields::ANCHOR;
			echo '<a class="linker-account-btn is-ghost" data-previous-inquiry href="' . esc_url( $url ) . '">' . esc_html__( 'Request support after delivery', 'linker-commerce' ) . '</a>';
		}
	}

	/**
	 * Column headings of the list; replaces WooCommerce's.
	 *
	 * @return array<string, string>
	 */
	public function columns(): array {
		return array(
			'order-number'  => __( 'Inquiry', 'linker-commerce' ),
			'order-date'    => __( 'Date', 'linker-commerce' ),
			'order-status'  => __( 'Status', 'linker-commerce' ),
			'order-total'   => __( 'Amount', 'linker-commerce' ),
			'order-actions' => __( 'Actions', 'linker-commerce' ),
		);
	}

	/**
	 * Document-aware status in WooCommerce's native account list.
	 *
	 * @param WC_Order $order Inquiry.
	 */
	public function status_column( WC_Order $order ): void {
		echo esc_html( self::buyer_status( $order ) );
	}

	/**
	 * Keep receipt links and the account list consistent for issued documents.
	 *
	 * @param WC_Order $order Customer inquiry.
	 */
	private static function buyer_status( WC_Order $order ): string {
		return Statuses::customer_label( $order, wc_get_order_status_name( $order->get_status() ) );
	}

	/**
	 * The actions of one inquiry: view it, download its Quotation, request it again.
	 *
	 * @param array<string, array{url: string, name: string}> $actions WooCommerce's actions.
	 * @param WC_Order                                        $order   Inquiry.
	 * @return array<string, array{url: string, name: string}>
	 */
	public function actions( array $actions, WC_Order $order ): array {
		$ours = array(
			'view' => array(
				'url'  => $order->get_view_order_url(),
				'name' => __( 'View', 'linker-commerce' ),
			),
		);
		if ( self::has_quotation( $order ) ) {
			$url = DocumentDownload::quotation_url( $order );
			// An empty href is still a download control (#425).
			if ( '' !== $url ) {
				$ours['quotation'] = array(
					'url'  => $url,
					'name' => __( 'Quotation (PDF)', 'linker-commerce' ),
				);
			}
		}
		if ( ! self::has_lines( $order ) ) {
			return $ours;
		}
		/** This filter is documented in woocommerce/includes/wc-template-functions.php */
		$again = apply_filters( 'woocommerce_valid_order_statuses_for_order_again', array( 'completed' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter, applied as woocommerce_order_again_button() applies it.
		// The inquiry page has WooCommerce's own "Request again" button under the table;
		// the confirmation of an inquiry just sent offers none.
		if ( $order->has_status( $again ) && ! is_wc_endpoint_url( 'view-order' ) && ! is_wc_endpoint_url( 'order-received' ) ) {
			$ours['request-again'] = array(
				'url'  => self::request_again_url( $order ),
				'name' => __( 'Request again', 'linker-commerce' ),
			);
		}
		return $ours;
	}

	/**
	 * Older Woo orders can carry a payment method, even though the customer
	 * inquiry workspace offers no payment flow. Keep the stored order and Woo's
	 * other totals intact; this affects only the native account detail render.
	 *
	 * @param array<string, array<string, string>> $totals Woo's total rows.
	 * @return array<string, array<string, string>>
	 */
	public function customer_totals( array $totals ): array {
		if ( doing_action( 'woocommerce_view_order' ) ) {
			unset( $totals['payment_method'] );
		}
		return $totals;
	}

	/**
	 * Woo calculates and formats the historical delivery charge in the current
	 * tax display mode. The old carrier or delivery method is not an offer for a
	 * new inquiry, so omit only its suffix in the account detail.
	 *
	 * @param string $via Woo's formatted method suffix.
	 */
	public function customer_shipping_via( string $via ): string {
		return doing_action( 'woocommerce_view_order' ) ? '' : $via;
	}

	/**
	 * For a zero-cost delivery Woo returns the method name instead of an amount.
	 * Show the recorded amount, with shipping tax only in inclusive mode.
	 *
	 * @param string            $value Woo's formatted shipping value.
	 * @param WC_Abstract_Order $order Woo's order or refund.
	 * @param string            $tax_display Woo's tax display mode.
	 */
	public function customer_shipping_value( string $value, WC_Abstract_Order $order, string $tax_display ): string {
		if ( ! $order instanceof WC_Order || ! doing_action( 'woocommerce_view_order' ) || 0.0 !== (float) $order->get_shipping_total() ) {
			return $value;
		}
		$tax      = (float) $order->get_shipping_tax();
		$excludes = 'excl' === $tax_display;
		$value    = wc_price( $excludes ? 0.0 : $tax, array( 'currency' => $order->get_currency() ) );
		// Match Woo's own tax labels when its stored and display modes differ.
		$stored_including_tax = $order->get_prices_include_tax();
		if ( $tax > 0.0 && ( ( $excludes && $stored_including_tax ) || ( ! $excludes && ! $stored_including_tax ) ) ) {
			$label = $excludes ? WC()->countries->ex_tax_or_vat() : WC()->countries->inc_tax_or_vat();
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound,WooCommerce.Commenting.CommentHooks.MissingHookComment -- Same native filter and markup used by WC_Order::get_shipping_to_display().
			$value .= apply_filters( 'woocommerce_order_shipping_to_display_tax_label', '&nbsp;<small class="tax_label">' . $label . '</small>', $order, $tax_display );
		}
		return $value;
	}

	/**
	 * Whether the inquiry has a Quotation the customer can open.
	 *
	 * The download is the stored document. A status word without a number has
	 * no PDF yet, and is not shown as a download. The Issuer writes the
	 * number when the document is built.
	 *
	 * @param WC_Order $order Inquiry.
	 */
	public static function has_quotation( WC_Order $order ): bool {
		return '' !== self::quotation_number( $order );
	}

	/**
	 * The Quotation number as the customer reads it, or '' when none was stored.
	 *
	 * @param WC_Order $order Inquiry.
	 */
	public static function quotation_number( WC_Order $order ): string {
		return (string) $order->get_meta( Issuer::NUMBER_META );
	}

	/**
	 * The product's datasheet under each line of the inquiry page; runs on
	 * woocommerce_order_item_meta_end.
	 *
	 * @param int           $item_id    Line id.
	 * @param WC_Order_Item $item       Line.
	 * @param WC_Order      $order      Inquiry.
	 * @param bool          $plain_text Whether the output is plain text (emails).
	 */
	public function datasheet_link( int $item_id, WC_Order_Item $item, WC_Order $order, bool $plain_text = false ): void {
		if ( $plain_text || ! $item instanceof WC_Order_Item_Product || ! is_wc_endpoint_url( 'view-order' ) || ! Publication::is_published( $item->get_product_id() ) ) {
			return;
		}
		$product_id = Publication::canonical_id( $item->get_product_id() );
		$legacy     = (string) get_post_meta( $product_id, self::DATASHEET_META, true );
		$documents  = Publication::product_library_read( $item->get_product_id(), $legacy )['documents'];
		if ( array() === $documents ) {
			return;
		}
		$url = '';
		foreach ( $documents as $document ) {
			if ( in_array( $product_id, $document['product_ids'], true ) && ( 'datasheet' === $document['type'] || in_array( $legacy, $document['aliases'], true ) ) ) {
				$url = (string) $document['url'];
				break;
			}
		}
		if ( '' === $url ) {
			return;
		}
		printf(
			'<br><a class="linker-datasheet" href="%1$s" target="_blank" rel="noopener">%2$s</a>',
			esc_url( $url ),
			esc_html__( 'Datasheet (PDF)', 'linker-commerce' )
		);
	}

	/**
	 * WooCommerce's "order again" link of an inquiry: its products into a new solution draft.
	 *
	 * @param WC_Order $order Inquiry.
	 */
	public static function request_again_url( WC_Order $order ): string {
		return wp_nonce_url( add_query_arg( 'order_again', $order->get_id(), wc_get_cart_url() ), 'woocommerce-order_again' );
	}
}

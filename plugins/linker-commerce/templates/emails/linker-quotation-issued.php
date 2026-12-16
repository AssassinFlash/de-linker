<?php
/**
 * Email to the customer: the Quotation is ready.
 *
 * A theme may override it as woocommerce/emails/linker-quotation-issued.php.
 *
 * @package Linker\Commerce
 *
 * @var WC_Order $order              The inquiry.
 * @var string   $quotation_number    Quotation number.
 * @var string   $valid_until        Last day of validity.
 * @var string   $quotation_url      Account entry for this quotation.
 * @var string   $email_heading      Heading.
 * @var string   $additional_content Closing paragraph from the email settings.
 * @var WC_Email $email              The email.
 */

defined( 'ABSPATH' ) || exit;

/** This action is documented in woocommerce/templates/emails/customer-on-hold-order.php */
do_action( 'woocommerce_email_header', $email_heading, $email );
?>
<p>
<?php
/* translators: %s: the customer's full name. */
printf( esc_html__( 'Hello %s,', 'linker-commerce' ), esc_html( $order->get_formatted_billing_full_name() ) );
?>
</p>
<p>
<?php
if ( '' !== $valid_until ) {
	printf(
		/* translators: 1: Quotation number, 2: inquiry number, 3: last day of validity. The sentence follows the salutation "Hello %s,". */
		esc_html__( 'Your Quotation %1$s for inquiry %2$s is ready and valid until %3$s.', 'linker-commerce' ),
		'<strong>' . esc_html( $quotation_number ) . '</strong>',
		esc_html( '#' . $order->get_order_number() ),
		esc_html( $valid_until )
	);
} else {
	/* translators: 1: quotation number, 2: inquiry number. */
	printf( esc_html__( 'Your quotation %1$s for inquiry %2$s is ready. Check the PDF for the validity period.', 'linker-commerce' ), esc_html( $quotation_number ), esc_html( '#' . $order->get_order_number() ) );
}
?>
</p>
<p><a class="button" href="<?php echo esc_url( $quotation_url ); ?>"><?php esc_html_e( 'Open quotation', 'linker-commerce' ); ?></a></p>
<?php
if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

/** This action is documented in woocommerce/templates/emails/customer-on-hold-order.php */
do_action( 'woocommerce_email_footer', $email );

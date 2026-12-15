<?php
/**
 * Email to the customer: the partner account is approved.
 *
 * A theme may override it as woocommerce/emails/linker-approval-approved.php.
 *
 * @package Linker\Commerce
 *
 * @var WP_User  $customer           The customer.
 * @var string   $reason             Not used by this template; an approval carries no reason.
 * @var string   $email_heading      Heading.
 * @var string   $additional_content Closing paragraph from the email settings.
 * @var bool     $sent_to_admin      False.
 * @var bool     $plain_text         False.
 * @var WC_Email $email              The email.
 */

defined( 'ABSPATH' ) || exit;

/** This action is documented in woocommerce/templates/emails/customer-on-hold-order.php */
do_action( 'woocommerce_email_header', $email_heading, $email );
?>
<p><?php esc_html_e( 'Your Linker partner account is approved.', 'linker-commerce' ); ?></p>
<p><?php esc_html_e( 'You can now see net prices where available. You can send your solution draft as an inquiry.', 'linker-commerce' ); ?></p>
<table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%">
	<tr>
		<td align="center" bgcolor="#0c766a" style="background-color: #0c766a; border-radius: 10px; text-align: center;">
			<a href="<?php echo esc_url( (string) wc_get_page_permalink( 'myaccount' ) ); ?>" style="display: block; padding: 17px 20px; color: #ffffff; font-size: 18px; font-weight: 700; line-height: 24px; text-decoration: none;"><?php esc_html_e( 'Go to my account', 'linker-commerce' ); ?></a>
		</td>
	</tr>
	<tr>
		<td align="center" style="padding: 6px 0 10px; text-align: center;">
			<a class="link" href="<?php echo esc_url( (string) wc_get_page_permalink( 'shop' ) ); ?>" style="display: inline-block; padding: 14px 12px; color: #07685d; font-size: 16px; line-height: 24px; text-decoration: underline;"><?php esc_html_e( 'Browse products', 'linker-commerce' ); ?></a>
		</td>
	</tr>
</table>
<?php
if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

/** This action is documented in woocommerce/templates/emails/customer-on-hold-order.php */
do_action( 'woocommerce_email_footer', $email );

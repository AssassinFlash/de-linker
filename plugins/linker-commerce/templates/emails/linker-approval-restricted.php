<?php
/**
 * Email to the customer: the partner account is restricted.
 *
 * A theme may override it as woocommerce/emails/linker-approval-restricted.php.
 *
 * @package Linker\Commerce
 *
 * @var WP_User  $customer           The customer.
 * @var string   $reason             The reason the team gave.
 * @var string   $email_heading      Heading.
 * @var string   $additional_content Closing paragraph from the email settings.
 * @var bool     $sent_to_admin      False.
 * @var bool     $plain_text         False.
 * @var WC_Email $email              The email.
 */

use Linker\Commerce\Presentation\AccountLinks;
use Linker\Commerce\Settings\Options;

defined( 'ABSPATH' ) || exit;

/** This action is documented in woocommerce/templates/emails/customer-on-hold-order.php */
do_action( 'woocommerce_email_header', $email_heading, $email );
?>
<p><?php esc_html_e( 'Your partner account has been limited for now.', 'linker-commerce' ); ?></p>
<p><?php /* translators: %s: public team email address. */ echo esc_html( sprintf( __( 'You can browse products and send inquiries. Net prices remain unavailable while your account is limited. You can also reach us at %s.', 'linker-commerce' ), ( new Options() )->team_mailbox() ) ); ?></p>
<?php if ( '' !== $reason ) : ?>
	<p><strong><?php esc_html_e( 'Our reason:', 'linker-commerce' ); ?></strong><br /><?php echo esc_html( $reason ); ?></p>
<?php endif; ?>
<?php AccountLinks::email_button( AccountLinks::company_url(), __( 'Edit company details', 'linker-commerce' ) ); ?>
<p><?php esc_html_e( 'Write to us and we will look at your account again.', 'linker-commerce' ); ?></p>
<?php
if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

/** This action is documented in woocommerce/templates/emails/customer-on-hold-order.php */
do_action( 'woocommerce_email_footer', $email );

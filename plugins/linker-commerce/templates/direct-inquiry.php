<?php
/**
 * The native project inquiry dialog and its WhatsApp brief.
 *
 * @package Linker\Commerce
 */

use Linker\Commerce\Contact\SessionEndpoint;
use Linker\Commerce\Contact\Submission;
use Linker\Commerce\Contact\SubmitEndpoint;
use Linker\Commerce\Inquiry\PublicGuard;
use Linker\Commerce\Presentation\ContactChannels;
use Linker\Commerce\Presentation\PageUrls;
use Linker\Commerce\Protection\Configuration;
use Linker\Commerce\Settings\Options;

$linker_inq_email   = ( new Options() )->team_mailbox();
$linker_inq_privacy = get_privacy_policy_url();
?>
<dialog id="lk-direct-inquiry-dialog" class="lk-inq-dialog" aria-labelledby="lk-inq-title"
	data-session-url="<?php echo esc_url( rest_url( SessionEndpoint::REST_NAMESPACE . SessionEndpoint::ROUTE ) ); ?>"
	data-submit-url="<?php echo esc_url( rest_url( SubmitEndpoint::NAMESPACE . SubmitEndpoint::ROUTE ) ); ?>"
	<?php if ( is_user_logged_in() ) : ?>
		data-account-session="<?php echo esc_url( admin_url( 'admin-ajax.php?action=rest-nonce' ) ); ?>"
	<?php endif; ?>
	data-whatsapp="<?php echo esc_url( ContactChannels::WHATSAPP_BASE ); ?>"
	data-session-error="<?php esc_attr_e( 'The form could not connect. Try again or open the contact page.', 'linker-commerce' ); ?>"
	data-submit-error="<?php esc_attr_e( 'We could not confirm receipt. Send again to check the same inquiry.', 'linker-commerce' ); ?>">
	<template id="lk-direct-inquiry-template">
		<header class="lk-inq-header">
			<div class="lk-inq-header-lead"><img class="lk-inq-team-photo" src="<?php echo esc_url( plugins_url( 'assets/images/linker-project-desk-colleague.webp', dirname( __DIR__ ) . '/linker-commerce.php' ) ); ?>" alt="<?php esc_attr_e( 'Linker project engineering team in Germany', 'linker-commerce' ); ?>" width="72" height="54" loading="lazy" decoding="async"><div><small><?php esc_html_e( 'Project desk', 'linker-commerce' ); ?></small>
				<p id="lk-inq-title"><?php esc_html_e( 'Request a 1-on-1 Project Quote', 'linker-commerce' ); ?></p>
				<p><?php echo esc_html_x( 'We reply within one business day.', 'project desk subline', 'linker-commerce' ); ?></p></div></div>
			<button type="button" class="lk-inq-close" data-inq-close aria-label="<?php esc_attr_e( 'Close', 'linker-commerce' ); ?>">×</button>
		</header>
		<div class="lk-inq-body">
			<div data-inq-editor>
				<div class="lk-inq-ctx">
					<div><strong data-inq-ctx-title></strong><span data-inq-ctx-sku><?php esc_html_e( 'Project inquiry', 'linker-commerce' ); ?></span></div>
				</div>
				<div class="lk-inq-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Contact options', 'linker-commerce' ); ?>">
					<button type="button" role="tab" id="lk-inq-tab-quote" data-inq-tab="quote" aria-controls="lk-inq-quote" aria-selected="true"><?php esc_html_e( '① Written Quote (1-Step)', 'linker-commerce' ); ?></button>
					<button type="button" role="tab" id="lk-inq-tab-wa" data-inq-tab="wa" aria-controls="lk-inq-wa" aria-selected="false" tabindex="-1"><?php esc_html_e( '② WhatsApp Spec Builder', 'linker-commerce' ); ?></button>
				</div>
				<section id="lk-inq-quote" class="lk-inq-panel" data-inq-panel="quote" role="tabpanel" aria-labelledby="lk-inq-tab-quote">
					<form method="post" data-inq-form>
						<div class="lk-inq-scopes" role="group" aria-label="<?php esc_attr_e( 'Project scope', 'linker-commerce' ); ?>">
							<?php foreach ( array( '30–100 kWh', '100–500 kWh', __( '0.5–5 MWh', 'linker-commerce' ), __( 'Compatibility & Grid Check', 'linker-commerce' ) ) as $linker_inq_scope ) : ?>
								<button type="button" data-inq-scope aria-pressed="false"><?php echo esc_html( $linker_inq_scope ); ?></button>
							<?php endforeach; ?>
						</div>
						<div class="lk-inq-fields">
							<label><?php esc_html_e( 'Name', 'linker-commerce' ); ?> *<input required name="name" autocomplete="name" maxlength="<?php echo (int) Submission::MAX_TEXT; ?>"></label>
							<label><?php esc_html_e( 'Work email', 'linker-commerce' ); ?> *<input required type="email" name="email" autocomplete="email" maxlength="<?php echo (int) Submission::MAX_TEXT; ?>"></label>
							<label class="lk-inq-company"><?php esc_html_e( 'Company & country', 'linker-commerce' ); ?><input name="company" autocomplete="organization" maxlength="<?php echo (int) Submission::MAX_TEXT; ?>"></label>
							<label class="lk-inq-wide"><?php esc_html_e( 'Project capacity, quantity or notes', 'linker-commerce' ); ?> *<textarea required name="message" rows="2" maxlength="<?php echo (int) Submission::MAX_MESSAGE; ?>"></textarea></label>
						</div>
						<?php echo PublicGuard::fields(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared escaped native honeypot. ?>
						<wc-order-attribution-inputs></wc-order-attribution-inputs><div class="lk-attr-inputs" data-linker-attribution-inputs hidden></div>
						<?php if ( Configuration::turnstile_enabled() && ! is_user_logged_in() ) : ?>
							<div data-linker-turnstile="contact" data-action="contact"></div>
						<?php endif; ?>
						<label class="lk-inq-consent"><input type="checkbox" name="consent" value="1" required>
							<span><?php esc_html_e( 'I agree that my details may be used to respond to this message.', 'linker-commerce' ); ?>
								<?php if ( '' !== $linker_inq_privacy ) : ?>
									<a href="<?php echo esc_url( $linker_inq_privacy ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Privacy', 'linker-commerce' ); ?></a>
								<?php endif; ?>
							</span>
						</label>
						<div class="lk-inq-error" data-inq-error hidden role="alert"><span></span>
							<a class="min-h-11 py-3 font-semibold" href="<?php echo esc_url( PageUrls::page( 'contact' ) ); ?>"><?php esc_html_e( 'Open contact page', 'linker-commerce' ); ?></a>
						</div>
						<div class="lk-inq-actions">
							<button type="submit" class="lk-inq-primary"><?php esc_html_e( 'Send inquiry →', 'linker-commerce' ); ?></button>
							<button type="button" class="lk-inq-wa" data-inq-chat><?php esc_html_e( 'Or chat on WhatsApp ↗', 'linker-commerce' ); ?></button>
						</div>
					</form>
				</section>
				<section id="lk-inq-wa" class="lk-inq-panel" data-inq-panel="wa" role="tabpanel" aria-labelledby="lk-inq-tab-wa" hidden>
					<div class="lk-inq-fields">
						<label><?php esc_html_e( 'Target quantity', 'linker-commerce' ); ?>
							<span class="lk-inq-choice">
								<select data-inq-qty>
									<option><?php esc_html_e( '1 unit', 'linker-commerce' ); ?></option>
									<option><?php esc_html_e( '2–5 units', 'linker-commerce' ); ?></option>
									<option><?php esc_html_e( '6+ units / MW project', 'linker-commerce' ); ?></option>
								</select>
								<span aria-hidden="true" data-inq-picked="qty"></span>
							</span>
						</label>
						<label><?php esc_html_e( 'Installation country / grid code', 'linker-commerce' ); ?>
							<span class="lk-inq-choice">
								<select data-inq-grid>
									<option><?php esc_html_e( 'Germany (VDE-AR-N 4105 / 4110)', 'linker-commerce' ); ?></option>
									<option><?php esc_html_e( 'Austria (TOR Erzeuger)', 'linker-commerce' ); ?></option>
									<option><?php esc_html_e( 'Netherlands / Belgium', 'linker-commerce' ); ?></option>
									<option><?php esc_html_e( 'Poland / CEE', 'linker-commerce' ); ?></option>
									<option><?php esc_html_e( 'Switzerland', 'linker-commerce' ); ?></option>
									<option><?php esc_html_e( 'Other EU market', 'linker-commerce' ); ?></option>
								</select>
								<span aria-hidden="true" data-inq-picked="grid"></span>
							</span>
						</label>
					</div>
					<pre class="lk-inq-preview" data-inq-wa-preview
						data-greeting="<?php esc_attr_e( 'Hello Linker team,', 'linker-commerce' ); ?>"
						data-request="<?php esc_attr_e( 'Please send me a project quote and the relevant grid documents.', 'linker-commerce' ); ?>"></pre>
					<a class="lk-inq-wa" data-inq-wa-launch href="<?php echo esc_url( ContactChannels::WHATSAPP_BASE ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open WhatsApp (+86 133 1289 2178) ↗', 'linker-commerce' ); ?></a>
				</section>
			</div>
			<section class="lk-inq-receipt" data-inq-receipt hidden tabindex="-1" role="status">
				<p class="lk-inq-receipt-title"><?php esc_html_e( 'Inquiry received', 'linker-commerce' ); ?> <span data-inq-reference></span></p>
				<p data-inq-message></p>
				<div class="lk-inq-actions">
					<a class="lk-inq-primary" data-inq-view hidden><?php esc_html_e( 'View inquiry', 'linker-commerce' ); ?></a>
					<a class="lk-inq-wa" data-inq-continue href="<?php echo esc_url( ContactChannels::WHATSAPP_BASE ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Continue on WhatsApp ↗', 'linker-commerce' ); ?></a>
				</div>
			</section>
			<div class="lk-inq-desks">
				<div><strong><?php esc_html_e( 'Germany desk', 'linker-commerce' ); ?></strong>
					<a href="tel:<?php echo esc_attr( ContactChannels::value( array( 'channel' => 'germany_tel' ) ) ); ?>"><?php echo esc_html( ContactChannels::GERMANY_PHONE ); ?></a>
					<a href="mailto:<?php echo esc_attr( $linker_inq_email ); ?>"><?php echo esc_html( $linker_inq_email ); ?></a>
				</div>
				<div><strong><?php esc_html_e( 'Direct / WhatsApp', 'linker-commerce' ); ?></strong>
					<a href="tel:<?php echo esc_attr( ContactChannels::value( array( 'channel' => 'direct_tel' ) ) ); ?>"><?php echo esc_html( ContactChannels::DIRECT_PHONE ); ?></a>
					<a href="mailto:<?php echo esc_attr( ContactChannels::DIRECT_EMAIL ); ?>"><?php echo esc_html( ContactChannels::DIRECT_EMAIL ); ?></a>
				</div>
			</div>
		</div>
	</template>
</dialog>

<?php
/**
 * The contact form of the /contact/ page: the fields.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Contact;

use Linker\Commerce\Inquiry\BillingFields;
use Linker\Commerce\Presentation\ContactChannels;
use Linker\Commerce\Presentation\PageUrls;
use Linker\Commerce\Settings\Options;

/**
 * Renders the contact form and its sales and technical support panel.
 */
final class Form {

	/**
	 * Whether the form can share its initial HTML with other visitors.
	 *
	 * @param string $back Embedded article form URL.
	 */
	public static function is_cacheable_shell( string $back = '' ): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- Test only for query presence and the two public read methods.
		if ( '' !== $back || ! empty( $_GET ) || ! in_array( strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ), array( 'GET', 'HEAD' ), true ) || is_user_logged_in() ) {
			return false;
		}
		foreach ( array_keys( $_COOKIE ) as $key ) {
			if ( is_string( $key ) && ( str_starts_with( $key, 'wp_woocommerce_session_' ) || 'woocommerce_items_in_cart' === $key ) ) {
				return false;
			}
		}
		return true;
	}


	/**
	 * The shortcode that mounts the form (the contact page's content).
	 */
	public const SHORTCODE = 'linker_contact_form';

	/**
	 * Who may post the form.
	 */
	public const NONCE_ACTION = FormFields::NONCE_ACTION;

	/**
	 * The nonce field of the form.
	 */
	public const NONCE_FIELD = FormFields::NONCE_FIELD;

	/**
	 * The admin-post action the form submits to.
	 */
	public const ACTION = FormFields::ACTION;

	/**
	 * The query parameter that carries the state back to the page.
	 */
	public const STATE_PARAM = FormFields::STATE_PARAM;

	/** Handler outcomes with a native inquiry receipt. */
	public const RECEIPT_STATES = FormFields::RECEIPT_STATES;

	/**
	 * Order key of a saved contact inquiry, so the confirmation can follow its receipt.
	 */
	public const ORDER_PARAM = FormFields::ORDER_PARAM;

	/** Contact section on the destination page. */
	public const ANCHOR = FormFields::ANCHOR;

	/** Return URL of the form. */
	public const BACK_FIELD = FormFields::BACK_FIELD;

	/** Public query parameter for the article dialog's compact form. */
	public const ARTICLE_VIEW = 'article_contact';

	/** The topics offered by the contact form. */
	public const INTENTS = FormFields::INTENTS;

	/**
	 * Adds the shortcode.
	 */
	public function register(): void {
		add_shortcode( self::SHORTCODE, array( $this, 'render' ) );
	}

	/**
	 * The card, with the state of the last submission above the fields.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes (unused).
	 */
	public function render( $atts = array() ): string {
		unset( $atts );
		LanguageDraft::enqueue();
		return $this->card( '' );
	}

	/**
	 * Embed the contact form in an article.
	 *
	 * @param string $back Absolute URL of the view.
	 */
	public function render_embedded( string $back ): string {
		return $this->card( $back );
	}

	/**
	 * The form and the current submission state.
	 *
	 * @param string $back Embedded view URL, or an empty string on the Contact page.
	 */
	private function card( string $back ): string {
		$root = dirname( __DIR__, 2 );
		wp_enqueue_script(
			'linker-contact-shell',
			plugins_url( 'assets/contact-shell.js', $root . '/linker-commerce.php' ),
			array(),
			substr( (string) md5_file( $root . '/assets/contact-shell.js' ), 0, 12 ),
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		if ( self::is_cacheable_shell( $back ) ) {
			return '<div class="linker-contact-card">' . $this->form( '', '', true ) . $this->rail() . '</div>';
		}
		\Linker\Commerce\Cache\DynamicHtml::forbid( 'contact form' );
		$state = $this->state_message( $back );
		$rail  = '' === $back ? $this->rail() : '';
		if ( str_contains( $state, 'linker-form-success' ) ) {
			return '<div class="linker-contact-card"><div class="linker-contact-form linker-contact-receipt">' . $state . '</div>' . $rail . '</div>';
		}
		if ( ! \Linker\Commerce\Protection\Identity::ensure_browser_cookie() ) {
			return $this->notice( \Linker\Commerce\Protection\Business::verification_message( 'unavailable' ) );
		}
		return '<div class="linker-contact-card">' . $this->form( $state, $back ) . $rail . '</div>';
	}

	/**
	 * The enquiry card: the live card's blocks and fields.
	 *
	 * @param string $state The state message to show above the fields, '' on a fresh visit.
	 * @param string $back  Embedded view URL, or an empty string on the Contact page.
	 * @param bool   $shell Defer the nonce and request ID until the guest interacts.
	 */
	private function form( string $state, string $back, bool $shell = false ): string {
		$embedded = '' !== $back;
		$field    = 'linker-form-input';
		$label    = 'lk-field linker-form-label';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation, rechecked on submission.
		$query     = wp_unslash( $_GET );
		$linked    = ! $embedded && array_key_exists( InquiryReference::FIELD, $query );
		$reference = $linked ? InquiryReference::resolve( $query[ InquiryReference::FIELD ] ) : null;
		if ( $linked && ! $reference ) {
			return $this->notice( __( 'Not available for your account', 'linker-commerce' ) );
		}
		$id       = $reference ? $reference->get_id() : 0;
		$previous = $shell ? array() : \Linker\Commerce\Protection\FormRecovery::consume( InquiryReference::recovery( $id ) );
		if ( ! $embedded && ! $linked && ! $shell && array() === $previous ) {
			$preview = FormFields::direct_preview();
			if ( $preview instanceof \WP_Error ) {
				$state .= $this->notice( $preview->get_error_message() );
			} elseif ( array() !== $preview ) {
				$previous = array(
					'message'               => $preview['message'],
					'intent'                => $this->posted_intent(),
					SelectionContext::FIELD => $preview['selection'],
				) + ( is_user_logged_in() ? BillingFields::reply_details() : array() );
			}
		}
		$raw      = $previous[ SelectionContext::FIELD ] ?? ( is_string( $query[ SelectionContext::FIELD ] ?? null ) ? $query[ SelectionContext::FIELD ] : '' );
		$context  = array() !== $previous ? SelectionContext::normalize( json_decode( $raw, true ) ) : SelectionContext::query( $query );
		$included = ! ( array() !== $previous && '' === $raw && '0' === ( $previous[ SelectionContext::INCLUDE_FIELD ] ?? '' ) );
		// A native failed POST may have removed the optional source. Its language
		// link still carries the current public URL context, not a private old JSON value.
		$draft_context = ! $included && array() === $context ? SelectionContext::query( $query ) : $context;

		// A missing library document is an editable request. Only the optional
		// public page travels separately, so edits cannot leave a stale search.
		$request = '';
		if ( ! $embedded && ! $linked && array() === $previous && array( 'q' ) === array_keys( $context['selection'] ?? array() ) && 'document' === $this->posted_intent() ) {
			$path = ltrim( (string) wp_parse_url( $context['source'], PHP_URL_PATH ), '/' );
			if ( isset( SelectionContext::TOOLKIT_DOCUMENTS[ $path ] ) ) {
				$request              = $context['selection']['q'];
				$context['selection'] = array();
				$context['url']       = $context['source'];
				$raw                  = '';
			}
		}

		$shell_attrs = $shell
			? ' data-linker-contact-shell="1" data-linker-contact-session-url="' . esc_url( rest_url( SessionEndpoint::REST_NAMESPACE . SessionEndpoint::ROUTE ) ) . '"'
			: '';
		$html        = '<form class="linker-contact-form"' . $shell_attrs . ( $embedded ? '' : LanguageDraft::attributes( array() !== $previous, $draft_context, $id ) ) . ' method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$html       .= '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		$html       .= '<input type="hidden" name="lang" value="' . esc_attr( $this->locale() ) . '" />';
		$html       .= '<input type="hidden" name="' . esc_attr( self::BACK_FIELD ) . '" value="' . esc_url( $embedded ? $back : $this->current_url() ) . '" />';
		// Selection transport is submitted only by the inclusion checkbox.
		$html .= $shell
			? '<input type="hidden" id="' . esc_attr( self::NONCE_FIELD ) . '" name="' . esc_attr( self::NONCE_FIELD ) . '" value="" />'
			: wp_nonce_field( InquiryReference::action( $id ), self::NONCE_FIELD, false, false );
		$html .= '<wc-order-attribution-inputs></wc-order-attribution-inputs><div class="lk-attr-inputs" data-linker-attribution-inputs hidden></div>';
		$html .= '<input type="hidden" name="_wp_http_referer" value="' . esc_url( $this->posted_referer() ) . '" />';
		$html .= \Linker\Commerce\Inquiry\PublicGuard::fields();

		if ( '' !== $state ) {
			$html .= $state;
		}

		if ( ! $embedded ) {
			$html .= '<div class="linker-contact-head">';
			$html .= '<h2>' . esc_html__( 'What can we help with?', 'linker-commerce' ) . '</h2>';
			$html .= ContactChannels::form_assistant();
			$html .= '</div>';
			$html .= LanguageDraft::notice();
			if ( $reference ) {
				$reply = ReplyContacts::for_inquiry( $reference, BillingFields::reply_details() );
				$html .= InquiryReference::fields( $reference ) . $reply['choices'];
			}
			$html .= SelectionView::form( $context, $raw, $included );
		}

		$html .= '<div class="linker-form-fields">';
		$html .= '<label class="' . esc_attr( $label ) . '" for="linker-contact-name"><span class="lk-field-heading">' . esc_html__( 'Name', 'linker-commerce' ) . '<span class="lk-required" aria-hidden="true"> *</span></span>'
			. '<input class="' . esc_attr( $field ) . '" id="linker-contact-name" type="text" name="name" maxlength="' . esc_attr( (string) Submission::MAX_TEXT ) . '" autocomplete="name" required /></label>';
		$html .= '<label class="' . esc_attr( $label ) . '" for="linker-contact-email"><span class="lk-field-heading">' . esc_html__( 'Email address', 'linker-commerce' ) . '<span class="lk-required" aria-hidden="true"> *</span></span>'
			. '<input class="' . esc_attr( $field ) . '" id="linker-contact-email" type="email" name="email" maxlength="' . esc_attr( (string) Submission::MAX_TEXT ) . '" autocomplete="email" required /></label>';
		$html .= '<label class="' . esc_attr( $label ) . '" for="linker-contact-company"><span class="lk-field-heading">' . esc_html__( 'Company', 'linker-commerce' ) . ' <small class="linker-form-optional">' . esc_html__( 'optional', 'linker-commerce' ) . '</small></span>'
			. '<input class="' . esc_attr( $field ) . '" id="linker-contact-company" type="text" name="company" maxlength="' . esc_attr( (string) Submission::MAX_TEXT ) . '" autocomplete="organization" /></label>';
		if ( ! $embedded ) {
			$html .= '<label class="' . esc_attr( $label ) . '" for="linker-contact-intent"><span class="lk-field-heading">' . esc_html__( 'This is about', 'linker-commerce' ) . '</span>'
				. '<select class="' . esc_attr( $field ) . '" id="linker-contact-intent" name="' . esc_attr( Submission::INTENT_FIELD ) . '">' . $this->intent_options() . '</select></label>';
		}
		$html .= '</div>';
		$html .= '<label class="' . esc_attr( $label ) . '" for="linker-contact-message"><span class="lk-field-heading">' . esc_html__( 'Your question', 'linker-commerce' ) . '<span class="lk-required" aria-hidden="true"> *</span></span>'
			. '<textarea class="' . esc_attr( $field ) . '" id="linker-contact-message" name="message" rows="4" maxlength="' . esc_attr( (string) Submission::MAX_MESSAGE ) . '"'
			. ( $embedded ? '' : ' placeholder="' . esc_attr__( 'What would you like to know?', 'linker-commerce' ) . '"' ) . ' required></textarea></label>';

		if ( ! $embedded ) {
			$de_note      = 'de' === $this->locale();
			$team_mail    = ( new Options() )->team_mailbox();
			$toolkit_href = $this->site_origin() . ( $de_note ? '/de/faq-dokumente/' : '/faq-download/' ) . '#linker-engineering-toolkit';
			$html        .= '<p class="linker-form-note linker-contact-files">'
				. esc_html( $de_note ? 'Stückliste (BOM), Einlinienschema oder 15-Min.-Lastgang (CSV) vorhanden? Cloud-Link oben einfügen, Anhänge direkt senden an ' : 'Have a BOM, single-line diagram, or 15-min load profile CSV? Paste a cloud link above, email attachments directly to ' )
				. '<a href="mailto:' . esc_attr( $team_mail ) . '">' . esc_html( $team_mail ) . '</a>'
				. esc_html( $de_note ? ' oder ' : ', or use the ' )
				. '<a href="' . esc_url( $toolkit_href ) . '">'
				. esc_html( $de_note ? 'Projekterfassungsbogen & CSV-Vorlage ↗' : 'C&I Project Intake Sheet & CSV template ↗' )
				. '</a>.</p>';
			$html        .= \Linker\Commerce\Inquiry\OrderAttribution::heard_from_fieldset( (string) ( $previous['heard_from'] ?? '' ) );
		}
		$html   .= '<div class="linker-contact-end">';
		$privacy = get_privacy_policy_url();
		$html   .= '<label class="linker-form-consent flex items-start gap-3 text-xs text-neutral-600"><input class="mt-1" type="checkbox" name="consent" value="1" required />'
			. '<span>' . esc_html__( 'I agree that my details may be used to respond to this message.', 'linker-commerce' );
		if ( '' !== $privacy ) {
			$html .= ' <a class="underline" href="' . esc_url( $privacy ) . '"' . ( $embedded ? ' target="_blank" rel="noopener"' : '' ) . '>' . esc_html__( 'Privacy', 'linker-commerce' ) . '</a>';
		}
		$html .= '</span></label>';
		$html .= \Linker\Commerce\Protection\FormFields::render( 'contact', $shell ? null : ( $previous['linker_request_id'] ?? '' ) );
		if ( $shell ) {
			$html .= '<p data-contact-session-error hidden role="alert">' . esc_html( \Linker\Commerce\Protection\Business::verification_message( 'failed' ) ) . '</p>';
		}
		$html .= '<div class="linker-form-submit grid gap-2"><button type="submit" class="linker-form-primary">' . esc_html__( 'Send message', 'linker-commerce' ) . '<span aria-hidden="true">↗</span></button>'
			. '</div>';
		$html .= '</div>';

		$html .= '</form>';
		if ( ! $shell && ! $embedded && array() === $previous && is_user_logged_in() ) {
			$previous           = $reply['defaults'] ?? BillingFields::reply_details();
			$previous['intent'] = $this->posted_intent();
		}
		if ( '' !== $request ) {
			$previous['message'] = $request;
			$previous['intent']  = 'document';
		}
		return FormFields::populate( $html, $previous );
	}

	/**
	 * The options of the "This is about" select, the topic that came in
	 * through the address selected.
	 */
	private function intent_options(): string {
		$current = $this->posted_intent();
		$html    = '';
		foreach ( self::INTENTS as $intent ) {
			$html .= '<option value="' . esc_attr( $intent ) . '"' . ( $intent === $current ? ' selected' : '' ) . '>' . esc_html( self::intent_label( $intent ) ) . '</option>';
		}
		return $html;
	}

	/**
	 * The topic the visitor arrived with: the site's own contact links carry
	 * `intent` (Presentation\Shortcodes), the live card selected it, and a
	 * request without it asks the general question.
	 */
	private function posted_intent(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only preselect, not an action; the value is checked against INTENTS.
		$intent = isset( $_GET[ Submission::INTENT_FIELD ] ) ? sanitize_key( (string) wp_unslash( $_GET[ Submission::INTENT_FIELD ] ) ) : '';
		return in_array( $intent, self::INTENTS, true ) ? $intent : self::INTENTS[0];
	}

	/**
	 * The words of one topic, the live card's (its `labels`).
	 *
	 * @param string $intent One of INTENTS.
	 */
	public static function intent_label( string $intent ): string {
		return match ( $intent ) {
			'product'     => __( 'Product guidance', 'linker-commerce' ),
			'offer'       => __( 'Price & availability', 'linker-commerce' ),
			'document'    => __( 'Product documents', 'linker-commerce' ),
			'project'     => __( 'Discuss a project', 'linker-commerce' ),
			'support'     => __( 'Support after delivery', 'linker-commerce' ),
			'partnership' => __( 'Work with Linker', 'linker-commerce' ),
			default       => __( 'A question', 'linker-commerce' ),
		};
	}

	/**
	 * The public support address, response time and link to Genie.
	 */
	private function rail(): string {
		$email       = ( new Options() )->team_mailbox();
		$html        = '<aside class="linker-contact-rail">';
		$html       .= '<div class="linker-contact-rail-card linker-contact-email">';
		$html       .= '<h2 class="linker-contact-rail-title">' . esc_html__( 'Sales and technical support', 'linker-commerce' ) . '</h2>';
		$html       .= '<a class="linker-contact-address" href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a>';
		$html       .= '<a href="tel:' . esc_attr( ContactChannels::value( array( 'channel' => 'germany_tel' ) ) ) . '">' . esc_html__( 'Germany', 'linker-commerce' ) . ' · ' . esc_html( ContactChannels::GERMANY_PHONE ) . '</a>';
		$html       .= '<div><span class="linker-contact-socials-label">' . esc_html__( 'Official channels', 'linker-commerce' ) . '</span>' . ContactChannels::social_links( 'company', 'linker-contact-socials' ) . '</div>';
		$html       .= '<h3>' . esc_html__( 'Direct contact', 'linker-commerce' ) . '</h3>';
		$html       .= '<a class="linker-contact-address" href="mailto:' . esc_attr( ContactChannels::DIRECT_EMAIL ) . '">' . esc_html( ContactChannels::DIRECT_EMAIL ) . '</a>';
		$html       .= '<a href="tel:' . esc_attr( ContactChannels::value( array( 'channel' => 'direct_tel' ) ) ) . '">' . esc_html( ContactChannels::DIRECT_PHONE ) . '</a>';
		$html       .= ContactChannels::link( __( 'Chat on WhatsApp ↗', 'linker-commerce' ), classes: 'linker-whatsapp-outline' );
		$html       .= '<div><span class="linker-contact-socials-label">' . esc_html__( 'Chester John — Technical channels', 'linker-commerce' ) . '</span>' . ContactChannels::social_links( 'chester', 'linker-contact-socials' ) . '</div>';
		$html       .= '<p>' . esc_html__( 'The Linker team replies within one business day.', 'linker-commerce' ) . '</p>';
		$html       .= '</div>';
		$html       .= '<div class="linker-contact-rail-card linker-contact-explore">';
		$html       .= '<p>' . esc_html__( 'Use Genie to explore the options, then return to your question.', 'linker-commerce' ) . '</p>';
		$html       .= '<a rel="nofollow" href="' . esc_url( $this->genie_url() ) . '">' . esc_html__( 'Explore with Genie', 'linker-commerce' ) . '<span aria-hidden="true">↗</span></a>';
		$html       .= '</div>';
		$de_rail     = 'de' === $this->locale();
		$origin      = $this->site_origin();
		$intake_url  = $origin . '/' . \Linker\Commerce\Products\ToolkitRegistry::ROUTE_PREFIX . ( $de_rail ? 'linker-projekterfassungsbogen-gewerbespeicher-de.pdf' : 'linker-ci-storage-project-intake-sheet-en.pdf' );
		$profile_url = $origin . '/' . \Linker\Commerce\Products\ToolkitRegistry::ROUTE_PREFIX . ( $de_rail ? 'linker-vorlage-lastgang-15min-de.csv' : 'linker-load-profile-template-15min-en.csv' );
		$html       .= '<div class="linker-contact-rail-card linker-contact-toolkit">';
		$html       .= '<h3>' . esc_html( $de_rail ? 'Vorlagen für Stücklisten- & Projektprüfung' : 'BOM & project intake templates' ) . '</h3>';
		$html       .= '<p>' . esc_html( $de_rail ? 'Für eine schnelle Auslegung (30 kW – 5 MWh+) können Sie unseren Erfassungsbogen oder die 15-Min.-Lastgangvorlage ausfüllen und per E-Mail mitsenden.' : 'Preparing a 30 kW – 5 MWh+ scope? Fill out our structured intake sheet or 15-minute load profile CSV and email it to our engineering desk.' ) . '</p>';
		$html       .= '<div class="linker-contact-toolkit-links">'
			. '<a href="' . esc_url( $intake_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $de_rail ? 'Projekterfassungsbogen (PDF) ↗' : 'C&I Project Intake Sheet (PDF) ↗' ) . '</a>'
			. '<a href="' . esc_url( $profile_url ) . '" download>' . esc_html( $de_rail ? '15-Min.-Lastgangvorlage (CSV) ↓' : '15-Min Load Profile (CSV) ↓' ) . '</a>'
			. '</div></div>';
		$html       .= '</aside>';
		return $html;
	}

	/**
	 * The Genie page in the page's language, the language's home when the
	 * page does not exist. The live card linked the assistant the same way
	 * (its advisor page).
	 */
	private function genie_url(): string {
		return PageUrls::page( 'genie' );
	}

	/**
	 * The state message of the last submission, '' when the form opens fresh.
	 *
	 * @param string $back Embedded view URL, or an empty string on the Contact page.
	 */
	private function state_message( string $back ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a state the redirect added, not an action.
		$state = isset( $_GET[ self::STATE_PARAM ] ) ? sanitize_key( (string) wp_unslash( $_GET[ self::STATE_PARAM ] ) ) : '';
		if ( in_array( $state, self::RECEIPT_STATES, true ) ) {
			$order = $this->receipt_order( $state );
			return $order instanceof \WC_Order ? $this->receipt_notice( $order, $back ) : '';
		}
		$text = self::status_message( $state );
		return '' === $text ? '' : $this->notice( $text );
	}

	/**
	 * Plain confirmation or recovery text for the contact page and the dialog.
	 *
	 * @param string         $state Handler outcome.
	 * @param \WC_Order|null $order Inquiry owned by this submission, for a receipt.
	 */
	public static function status_message( string $state, ?\WC_Order $order = null ): string {
		if ( 'saved_review' === $state ) {
			return \Linker\Commerce\Protection\IntakeAdmin::saved_message( $order );
		}
		$text = match ( $state ) {
			'sent', 'receipt_pending' => __( 'Thank you. Your message is with the Linker team.', 'linker-commerce' ),
			'sent_no_receipt'         => __( 'Thank you. Your message is with the Linker team. We have not sent a confirmation email. We reply within one business day.', 'linker-commerce' ),
			'reception_full'          => \Linker\Commerce\Protection\BusinessCapacity::message(),
			'invalid'                 => __( 'Please check your entries and send the form again.', 'linker-commerce' ),
			/* translators: %s: public team email address. */
			'throttled'               => sprintf( __( 'The message limit has been reached. Your entries are still here. You can try again later or email %s.', 'linker-commerce' ), ( new Options() )->team_mailbox() ),
			'verification_failed'     => \Linker\Commerce\Protection\Business::verification_message( 'failed' ),
			'verification_unavailable' => \Linker\Commerce\Protection\Business::verification_message( 'unavailable' ),
			'pending'                 => __( 'The request status could not be confirmed. Please check before sending it again.', 'linker-commerce' ),
			default                   => '',
		};
		/* translators: %s: inquiry number. */
		return $order ? sprintf( __( 'Inquiry #%s', 'linker-commerce' ), $order->get_order_number() ) . ' · ' . $text : $text;
	}

	/**
	 * The contact inquiry named by the confirmation.
	 *
	 * @param string $state Requested receipt state.
	 */
	private function receipt_order( string $state ): ?\WC_Order {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A previous individual-review receipt was bound only to Woo's session.
		if ( 'saved_review' === $state && ! isset( $_GET[ self::ORDER_PARAM ] ) ) {
			$number = (string) WC()->session->get( 'linker_review_saved', '' );
			$order  = ctype_digit( $number ) ? wc_get_order( (int) $number ) : false;
			if ( ! $order instanceof \WC_Order || $number !== (string) $order->get_order_number() || 'individual' !== $order->get_meta( \Linker\Commerce\Protection\IntakeStore::LANE_META ) || 'contact' !== $order->get_meta( '_linker_inquiry_source' ) || $order->has_status( 'trash' ) || $order->get_meta( \Linker\Commerce\Inquiry\Assessment\ReviewState::ERASED ) ) {
				return null;
			}
			$owner = (int) $order->get_customer_id();
			return 0 === $owner || get_current_user_id() === $owner ? $order : null;
		}
		if ( ! isset( $_GET[ self::ORDER_PARAM ] ) || ! function_exists( 'wc_get_order_id_by_order_key' ) || ! function_exists( 'wc_get_order' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the redirect's own order key, rechecked against the contact source.
			return null;
		}
		$key = sanitize_text_field( (string) wp_unslash( $_GET[ self::ORDER_PARAM ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the redirect's own order key, rechecked against the contact source.
		if ( 1 !== preg_match( '/\Awc_order_[A-Za-z0-9]+\z/', $key ) ) {
			return null;
		}
		$id    = wc_get_order_id_by_order_key( $key );
		$order = $id > 0 ? wc_get_order( $id ) : false;
		if ( ! $order instanceof \WC_Order || ! hash_equals( (string) $order->get_order_key(), $key ) || 'contact' !== (string) $order->get_meta( '_linker_inquiry_source' ) ) {
			return null;
		}
		return $order;
	}

	/**
	 * Confirm this saved inquiry using Woo's current order number and mail state.
	 *
	 * @param \WC_Order $order Contact inquiry identified by its key.
	 * @param string    $back  Embedded view URL, or an empty string on the Contact page.
	 */
	private function receipt_notice( \WC_Order $order, string $back ): string {
		$review = 'individual' === $order->get_meta( \Linker\Commerce\Protection\IntakeStore::LANE_META ) && $order->has_status( \Linker\Commerce\Inquiry\Statuses::RECEIVED ) && \Linker\Commerce\Mail\HoldState::held( $order );
		$text   = self::status_message( $review ? 'saved_review' : Handler::receipt_state( $order ), $order );
		$owned  = InquiryReference::owned( $order );
		$url    = $owned ? $order->get_view_order_url() : ( '' !== $back ? $back : $this->current_url() ) . '#' . self::ANCHOR;
		return '<section class="linker-form-success woocommerce-message flex flex-col items-center gap-3" role="status">'
			. '<span class="linker-form-state-icon" aria-hidden="true">✓</span>'
			. '<p>' . esc_html( $text ) . '</p>'
			. '<a class="linker-form-primary" href="' . esc_url( $url ) . '">' . ( $owned ? esc_html__( 'View inquiry', 'linker-commerce' ) : esc_html__( 'Send another message', 'linker-commerce' ) ) . '</a></section>';
	}

	/**
	 * An error above the contact fields.
	 *
	 * @param string $text The message.
	 */
	private function notice( string $text ): string {
		return '<div class="linker-form-error woocommerce-error" role="alert"><span class="linker-form-state-icon" aria-hidden="true">!</span><p>' . esc_html( $text ) . '</p></div>';
	}

	/**
	 * The language of the page: `en` or `de`.
	 */
	private function locale(): string {
		$lang = function_exists( 'determine_locale' ) ? determine_locale() : 'en_US';
		return str_starts_with( strtolower( $lang ), 'de' ) ? 'de' : 'en';
	}

	/**
	 * Site origin without trailing slash or `/de` language prefix.
	 */
	private function site_origin(): string {
		$root = rtrim( home_url(), '/' );
		return str_ends_with( $root, '/de' ) ? substr( $root, 0, -3 ) : $root;
	}

	/**
	 * The current contact path for WordPress' referer field.
	 *
	 * Selection transport stays in the inclusion checkbox. Repeating it here
	 * would keep an excluded search in the native POST.
	 */
	private function posted_referer(): string {
		// Current request path only. It is stripped before display and is not an action.
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( '' === $uri ) {
			$path = wp_parse_url( $this->current_url(), PHP_URL_PATH );
			return is_string( $path ) && '' !== $path ? $path : '/';
		}
		$path  = wp_parse_url( $uri, PHP_URL_PATH );
		$path  = is_string( $path ) && '' !== $path ? $path : '/';
		$query = wp_parse_url( $uri, PHP_URL_QUERY );
		if ( ! is_string( $query ) || '' === $query ) {
			return $path;
		}
		parse_str( $query, $args );
		// These are the public selection transports read by SelectionContext::query.
		foreach ( array( '_wp_http_referer', InquiryReference::FIELD, SelectionContext::FIELD, 'source', 'search', 'filters', 'sort', 'platform', 'document' ) as $key ) {
			unset( $args[ $key ] );
		}
		$rebuilt = http_build_query( $args );
		return '' === $rebuilt ? $path : $path . '?' . $rebuilt;
	}

	/**
	 * The address the form was rendered on.
	 */
	private function current_url(): string {
		$page = get_queried_object();
		if ( $page instanceof \WP_Post ) {
			return (string) get_permalink( $page );
		}
		return PageUrls::page( 'contact' );
	}
}

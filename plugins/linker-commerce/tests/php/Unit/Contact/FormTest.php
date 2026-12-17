<?php
/**
 * Tests for the contact form's markup.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Contact;

use Linker\Commerce\Contact\Form;
use Linker\Commerce\Contact\Submission;
use Linker\Commerce\Tests\TestCase;
use Mockery;
use WC_Order;
use WP_Mock;

/**
 * Tests for Form: the card the live /contact/ pages showed — its blocks and
 * fields in their order, the two side cards, the protections of a public form
 * and the states the redirect leaves (ticket #68; the composition from the
 * 2026-10-12/13 captures, docs/acceptance/2026-10-14/contact-form/).
 *
 * @covers \Linker\Commerce\Contact\Form
 */
final class FormTest extends TestCase {


	/** Cookie value held by the PHPUnit process.
	 *
	 * @var string|null
	 */
	private ?string $original_browser = null;

	/** Represent a form rendered after its template redirect. */
	public function setUp(): void {
		parent::setUp();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Restore the PHPUnit process cookie byte-for-byte in tearDown.
		$this->original_browser                                  = $_COOKIE[ \Linker\Commerce\Protection\Identity::COOKIE ] ?? null;
		$_COOKIE[ \Linker\Commerce\Protection\Identity::COOKIE ] = str_repeat( 'a', 32 );
	}

	/** Restore the original test-process cookie. */
	public function tearDown(): void {
		if ( null === $this->original_browser ) {
			unset( $_COOKIE[ \Linker\Commerce\Protection\Identity::COOKIE ] );
		} else {
			$_COOKIE[ \Linker\Commerce\Protection\Identity::COOKIE ] = $this->original_browser;
		}
		parent::tearDown();
	}

	/**
	 * The card carries the live card's blocks in their order — heading,
	 * question, topic, reply details, consent and the send row — and, inside
	 * them, the live card's fields and the protections of a public form.
	 */
	public function test_renders_the_card(): void {
		$this->plain_text();
		$this->form_environment();
		$this->english_site();

		$html = ( new Form() )->render();

		$this->assertStringContainsString( '<div class="linker-contact-card">', $html );
		$this->assertStringContainsString( '<form class="linker-contact-form', $html );
		$this->assertStringContainsString( 'action="http://site/wp-admin/admin-post.php"', $html );
		$this->assertStringContainsString( 'name="action" value="linker_contact"', $html );
		$this->assertStringContainsString( 'name="lang" value="en"', $html );
		$this->assertStringContainsString( 'name="linker_contact_back" value="http://site/contact/"', $html );
		$this->assertStringContainsString( 'name="linker_contact_nonce"', $html );
		$this->assertStringContainsString( 'name="_wp_http_referer" value="/contact/"', $html );

		// The heading block: eyebrow, heading, lead.
		$this->assertStringContainsString( 'linker-contact-head', $html );
		$this->assertStringContainsString( '<h2>What can we help with?</h2>', $html );

		// The question block: its label and the prompt as the placeholder.
		$this->assertStringContainsString( 'id="linker-contact-message"', $html );
		$this->assertStringContainsString( 'Your question', $html );
		$this->assertStringContainsString( 'placeholder="What would you like to know?"', $html );

		// The topic block: its label and the select.
		$this->assertStringContainsString( 'id="linker-contact-intent"', $html );
		$this->assertStringContainsString( 'This is about', $html );
		$this->assertStringContainsString( 'name="intent"', $html );

		// The reply block: its heading, the fields, the note.
		$this->assertStringContainsString( 'id="linker-contact-email"', $html );
		$this->assertStringContainsString( 'for="linker-contact-name"', $html );
		$this->assertStringContainsString( 'for="linker-contact-email"><span class="lk-field-heading">Email address<span class="lk-required"', $html );
		$this->assertStringContainsString( 'linker-form-fields', $html );
		$this->assertStringContainsString( 'class="linker-form-optional"', $html );

		// The end block: consent with the privacy link, the honeypot, the send row.
		$this->assertStringContainsString( 'linker-contact-end', $html );
		$this->assertStringContainsString( 'href="http://site/privacy-policy/"', $html );
		$this->assertStringContainsString( '<div hidden aria-hidden="true">', $html, 'The honeypot is hidden from people.' );
		$this->assertStringContainsString( 'name="website"', $html );
		$this->assertStringContainsString( 'type="submit"', $html );
		$this->assertStringContainsString( 'I agree that my details may be used to respond to this message.', $html );
		$this->assertStringContainsString( 'Send message', $html );
		$this->assertStringContainsString( 'The Linker team replies within one business day.', $html );

		foreach ( array( 'name="message"', 'name="name"', 'name="email"', 'name="company"', 'name="consent"' ) as $field ) {
			$this->assertStringContainsString( $field, $html );
		}
		$this->assertStringContainsString( 'maxlength="' . Submission::MAX_MESSAGE . '"', $html );

		// The blocks keep the live card's order, the side cards follow the form.
		$order = array(
			'linker-contact-head',
			'id="linker-contact-email"',
			'id="linker-contact-intent"',
			'id="linker-contact-message"',
			'linker-contact-end',
			'</form>',
			'linker-contact-rail',
		);
		$at    = -1;
		foreach ( $order as $block ) {
			$found = strpos( $html, $block );
			$this->assertIsInt( $found, $block . ' is in the card.' );
			$this->assertGreaterThan( $at, $found, $block . ' follows the block before it.' );
			$at = $found;
		}
	}

	/** On an owned follow-up only the buyer can choose between two different addresses. */
	public function test_follow_up_does_not_silently_reuse_a_different_address(): void {
		$this->plain_text();
		$this->form_environment();
		$this->english_site();
		$_GET  = array(
			'regarding' => '27',
			'intent'    => 'support',
		);
		$order = Mockery::mock( WC_Order::class );
		$order->allows( 'get_id' )->andReturn( 27 );
		$order->allows( 'get_order_number' )->andReturn( '27' );
		$order->allows( 'get_view_order_url' )->andReturn( 'http://site/my-account/view-order/27/' );
		$order->allows( 'get_customer_id' )->andReturn( 5 );
		$order->allows( 'get_status' )->andReturn( 'inquiry-received' );
		$order->allows( 'get_meta' )->andReturnUsing( static fn ( string $key ): string => '_linker_inquiry_source' === $key ? 'contact' : '' );
		$order->allows( 'get_formatted_billing_full_name' )->andReturn( 'Alex Project' );
		$order->allows( 'get_billing_email' )->andReturn( 'project@solar.example', 'Billing@solar.example' );
		$order->allows( 'get_billing_company' )->andReturn( 'Original GmbH' );
		WP_Mock::userFunction( 'wc_get_order' )->with( 27 )->andReturn( $order );
		WP_Mock::userFunction( 'wp_nonce_field' )->with( Form::NONCE_ACTION . ':27', Form::NONCE_FIELD, false, false )->andReturn( '<input type="hidden" value="bound" />' );

		$html = ( new Form() )->render();
		$this->assertStringContainsString( 'name="regarding" value="27"', $html );
		$this->assertStringContainsString( 'value="support" selected', $html );
		$this->assertStringContainsString( 'value="Original GmbH"', $html );
		$this->assertStringContainsString( 'project@solar.example', $html );
		$this->assertStringContainsString( 'billing@solar.example', $html );
		$this->assertMatchesRegularExpression( '/name="email"[^>]*value=""/', $html );
		$this->assertSame( 2, substr_count( $html, 'data-reply-contact' ) );

		$same = ( new Form() )->render();
		$this->assertStringNotContainsString( 'data-reply-contact', $same );
		$this->assertStringContainsString( 'value="Billing@solar.example"', $same );
	}

	/** Account contact details are editable and never imply consent. */
	public function test_owned_reply_defaults_keep_the_selected_topic(): void {
		$this->plain_text();
		$this->form_environment();
		$this->english_site();
		$_GET = array( 'intent' => 'partnership' );

		$html = ( new Form() )->render();
		$this->assertStringNotContainsString( 'data-linker-contact-shell', $html );
		$this->assertStringContainsString( 'value="Maria Beispiel"', $html );
		$this->assertStringContainsString( 'value="billing@solar.example"', $html );
		$this->assertStringContainsString( 'value="Solar GmbH"', $html );
		$this->assertStringContainsString( '<option value="partnership" selected>', $html );
		$this->assertStringContainsString( 'name="consent" value="1" required />', $html );
		$this->assertStringNotContainsString( 'readonly', $html );
		$this->assertStringNotContainsString( 'account@solar.example', $html );
	}

	/** Accounts without billing details can still use their name and email. */
	public function test_account_fallback_uses_profile_then_display_name(): void {
		$this->plain_text();
		$this->form_environment();
		$this->english_site();
		WP_Mock::userFunction( 'get_user_meta' )->andReturn( '' );
		$user = (object) array(
			'first_name'   => 'Eva',
			'last_name'    => 'Klein',
			'display_name' => 'Eva K.',
			'user_email'   => 'account@solar.example',
		);
		WP_Mock::userFunction( 'wp_get_current_user' )->andReturn( $user );
		$html = ( new Form() )->render();
		$this->assertStringContainsString( 'value="Eva Klein"', $html );
		$this->assertStringContainsString( 'value="account@solar.example"', $html );
		$user->first_name = '';
		$user->last_name  = '';
		$this->assertStringContainsString( 'value="Eva K."', ( new Form() )->render() );
	}

	/** A shared form prints its protections with visitor fields deferred. */
	public function test_guest_shell_does_not_issue_a_cookie_nonce_or_request_id(): void {
		$this->plain_text();
		$this->form_environment( 'en_US', false );
		$this->english_site();
		unset( $_COOKIE[ \Linker\Commerce\Protection\Identity::COOKIE ] );
		WP_Mock::userFunction( 'rest_url' )->with( 'linker/v1/contact-session' )->andReturn( 'http://site/wp-json/linker/v1/contact-session' );
		WP_Mock::userFunction( 'WC' )->andReturn( (object) array( 'session' => null ) );
		WP_Mock::expectAction( 'linker_commerce_public_protection_assets' );

		$html = ( new Form() )->render();
		$this->assertStringContainsString( 'data-linker-contact-shell="1"', $html );
		$this->assertStringNotContainsString( 'billing@solar.example', $html );
		$this->assertStringNotContainsString( 'Maria Beispiel', $html );
		$this->assertStringContainsString( 'data-linker-contact-session-url="http://site/wp-json/linker/v1/contact-session"', $html );
		$this->assertStringContainsString( 'name="linker_contact_nonce" value=""', $html );
		$this->assertStringContainsString( 'name="linker_request_id" value=""', $html );
		$this->assertStringContainsString( 'data-linker-turnstile="contact"', $html );
		$this->assertStringContainsString( '<wc-order-attribution-inputs>', $html );
		$this->assertStringContainsString( 'name="website"', $html );
		$this->assertArrayNotHasKey( \Linker\Commerce\Protection\Identity::COOKIE, $_COOKIE );
	}

	/**
	 * The topic select offers the live card's topics, the general one selected
	 * when the request brought none.
	 */
	public function test_renders_the_topic_select(): void {
		$this->plain_text();
		$this->form_environment();
		$this->english_site();

		$html = ( new Form() )->render();

		$this->assertStringContainsString( '<select class="linker-form-input" id="linker-contact-intent" name="intent">', $html );
		$this->assertStringContainsString( '<option value="general" selected>A question</option>', $html );
		foreach ( array(
			'product'     => 'Product guidance',
			'offer'       => 'Price & availability',
			'document'    => 'Product documents',
			'project'     => 'Discuss a project',
			'support'     => 'Support after delivery',
			'partnership' => 'Work with Linker',
		) as $value => $label ) {
			$this->assertStringContainsString( '<option value="' . $value . '">' . $label . '</option>', $html );
		}
		$this->assertSame( 1, preg_match_all( '/<option\b[^>]* selected/', $html ), 'One topic is selected.' );
		$this->assertSame( \count( Form::INTENTS ), substr_count( $html, '<option value="' ) );
	}

	/**
	 * A visitor who arrived through a contact link that carries a topic —
	 * `?intent=project`, the address the site's own invitation band builds —
	 * finds that topic selected; an unknown value is the general one.
	 */
	public function test_selects_the_topic_of_the_address(): void {
		$this->plain_text();
		$this->form_environment();
		$this->english_site();

		$_GET    = array( Submission::INTENT_FIELD => 'project' );
		$project = ( new Form() )->render();
		$this->assertStringContainsString( '<option value="project" selected>Discuss a project</option>', $project );
		$this->assertStringNotContainsString( '<option value="general" selected>', $project );

		$_GET  = array( Submission::INTENT_FIELD => 'anything-else' );
		$other = ( new Form() )->render();
		$this->assertStringContainsString( '<option value="general" selected>A question</option>', $other );
		$_GET = array();
	}

	/**
	 * The side cards: the direct address of the team mailbox this form writes
	 * to, and the way into Genie — both under the card, as on the live page.
	 */
	public function test_renders_the_side_cards(): void {
		$this->plain_text();
		$this->form_environment();
		$this->english_site();

		$html = ( new Form() )->render();

		$this->assertStringContainsString( '<aside class="linker-contact-rail">', $html );
		$this->assertStringContainsString( 'linker-contact-email', $html );
		$this->assertStringContainsString( 'Sales and technical support', $html );
		$this->assertStringContainsString( 'href="mailto:sales@de-linker.com"', $html );
		$this->assertStringContainsString( 'The Linker team replies within one business day.', $html );
		$this->assertStringContainsString( 'linker-contact-explore', $html );
		$this->assertStringContainsString( 'Use Genie to explore the options, then return to your question.', $html );
		$this->assertStringContainsString( 'href="http://site/genie/"', $html );
		$this->assertStringContainsString( 'Explore with Genie', $html );
	}

	/** The form and rail hand off BOM and intake templates in English. */
	public function test_renders_bom_and_file_handoff_entries(): void {
		$this->plain_text();
		$this->form_environment();
		$this->english_site();

		$html = ( new Form() )->render();
		$this->assertStringContainsString( 'linker-contact-files', $html );
		$this->assertStringContainsString( 'href="http://site/faq-download/#linker-engineering-toolkit"', $html );
		$this->assertStringContainsString( 'linker-contact-toolkit', $html );
		$this->assertStringContainsString( 'linker-ci-storage-project-intake-sheet-en.pdf', $html );
		$this->assertStringContainsString( 'linker-load-profile-template-15min-en.csv', $html );
	}

	/** The form and rail hand off BOM and intake templates in German. */
	public function test_renders_bom_and_file_handoff_entries_in_german(): void {
		$this->plain_text();
		$this->form_environment( 'de_DE_formal' );
		WP_Mock::userFunction( 'pll_current_language', array( 'return' => 'de' ) );
		WP_Mock::userFunction( 'get_page_by_path', array( 'return' => new \WP_Post( (object) array( 'ID' => 40 ) ) ) );
		WP_Mock::userFunction( 'pll_get_post', array( 'return' => 41 ) );
		$this->settings_environment();
		WP_Mock::userFunction( 'home_url', array( 'return' => static fn ( string $path = '/' ): string => 'http://site' . $path ) );

		$german = ( new Form() )->render();
		$this->assertStringContainsString( 'linker-contact-files', $german );
		$this->assertStringContainsString( 'href="http://site/de/faq-dokumente/#linker-engineering-toolkit"', $german );
		$this->assertStringContainsString( 'linker-contact-toolkit', $german );
		$this->assertStringContainsString( 'linker-projekterfassungsbogen-gewerbespeicher-de.pdf', $german );
		$this->assertStringContainsString( 'linker-vorlage-lastgang-15min-de.csv', $german );
	}

	/**
	 * The German page renders the same card — its blocks, fields and side
	 * cards — posts `de` as the language, and links the German Genie page
	 * (Polylang twin). The German words themselves are the catalog's
	 * (languages/linker-commerce-de_DE_formal.po, gated by `just
	 * i18n-coverage`); the renderer answers the page language for every
	 * string it prints.
	 */
	public function test_renders_in_the_page_language(): void {
		$this->plain_text();
		$this->form_environment( 'de_DE_formal' );
		WP_Mock::userFunction( 'pll_current_language', array( 'return' => 'de' ) );
		WP_Mock::userFunction( 'get_page_by_path', array( 'return' => new \WP_Post( (object) array( 'ID' => 40 ) ) ) );
		WP_Mock::userFunction( 'pll_get_post', array( 'return' => 41 ) );
		$this->settings_environment();
		WP_Mock::userFunction( 'home_url', array( 'return' => static fn ( string $path = '/' ): string => 'http://site' . $path ) );

		$html = ( new Form() )->render();
		$this->assertStringContainsString( 'name="lang" value="de"', $html );
		foreach ( array( 'linker-contact-head', 'id="linker-contact-message"', 'id="linker-contact-intent"', 'id="linker-contact-email"', 'linker-contact-end', 'linker-contact-rail' ) as $block ) {
			$this->assertStringContainsString( $block, $html );
		}
		$this->assertStringContainsString( 'href="http://site/de/genie/"', $html );
	}

	/** A legacy review link identifies only the matching Contact inquiry remembered in this Woo session. */
	public function test_previous_individual_receipts_recover_from_their_native_session(): void {
		$this->plain_text();
		$this->form_environment();
		$this->english_site();
		$session = \Mockery::mock( \WC_Session_Handler::class );
		$session->shouldReceive( 'get' )->with( 'linker_review_saved', '' )->andReturn( '47' );
		WP_Mock::userFunction( 'WC' )->andReturn( (object) array( 'session' => $session ) );
		$order = \Mockery::mock( \WC_Order::class );
		$order->shouldReceive( 'get_order_number' )->andReturn( '47' );
		$owner = 0;
		$order->shouldReceive( 'get_customer_id' )->andReturnUsing(
			static function () use ( &$owner ): int {
				return $owner;
			}
		);
		$order->shouldReceive( 'get_status' )->andReturn( 'inquiry-received' );
		$order->shouldReceive( 'get_view_order_url' )->andReturn( 'http://site/my-account/inquiry/47/' );
		$order->shouldReceive( 'has_status' )->andReturnUsing( static fn ( $status ): bool => 'inquiry-received' === $status );
		$metadata = array(
			'_linker_inquiry_source' => 'contact',
			'_linker_review_lane'    => 'individual',
			'_linker_incident_hold'  => array( 'reason' => 'confirmed_campaign_review' ),
		);
		$order->shouldReceive( 'get_meta' )->andReturnUsing(
			static function ( $key ) use ( &$metadata ) {
				return $metadata[ $key ] ?? '';
			}
		);
		WP_Mock::userFunction( 'wc_get_order' )->with( 47 )->andReturn( $order );
		$_GET  = array( Form::STATE_PARAM => 'saved_review' );
		$guest = ( new Form() )->render();
		$this->assertStringContainsString( 'Your inquiry #47 is saved and waiting for review.', $guest );
		$this->assertStringContainsString( 'Send another message', $guest );
		$this->assertStringNotContainsString( 'View inquiry', $guest );

		$owner = 5;
		$first = ( new Form() )->render();
		$this->assertStringContainsString( 'href="http://site/my-account/inquiry/47/">View inquiry', $first );
		$this->assertStringNotContainsString( 'Send another message', $first );
		$owner = 6;
		$this->assertStringNotContainsString( 'linker-form-success', ( new Form() )->render() );
		$owner                              = 0;
		$metadata['_linker_inquiry_source'] = 'inquiry';
		$this->assertStringNotContainsString( 'linker-form-success', ( new Form() )->render() );
		$metadata['_linker_inquiry_source']                              = 'contact';
		$metadata[ \Linker\Commerce\Inquiry\Assessment\Reviews::ERASED ] = 'yes';
		$this->assertStringNotContainsString( 'linker-form-success', ( new Form() )->render() );
	}

	/**
	 * The redirect's state shows above the fields; a fresh visit shows nothing.
	 * A sent message keeps the card and its side cards, without another form.
	 */
	public function test_state_messages(): void {
		$session = \Mockery::mock( \WC_Session_Handler::class );
		$session->shouldReceive( 'get' )->with( 'linker_review_saved', '' )->andReturn( '' );
		WP_Mock::userFunction( 'WC' )->andReturn( (object) array( 'session' => $session ) );
		$this->plain_text();
		$this->form_environment();
		$this->english_site();

		$_GET = array();
		$this->assertStringNotContainsString( 'role="status"', ( new Form() )->render() );

		foreach ( array( 'receipt_pending', 'sent', 'sent_no_receipt', 'saved_review' ) as $flag ) {
			$_GET = array( Form::STATE_PARAM => $flag );
			$html = ( new Form() )->render();
			$this->assertStringNotContainsString( 'linker-form-success', $html );
			$this->assertStringContainsString( 'name="message"', $html );
		}

		$_GET    = array( Form::STATE_PARAM => 'invalid' );
		$invalid = ( new Form() )->render();
		$this->assertStringContainsString( 'linker-form-error woocommerce-error', $invalid );
		$this->assertStringContainsString( 'role="alert"', $invalid );
		$this->assertStringContainsString( 'type="submit"', $invalid, 'An invalid submission keeps the form available.' );

		$_GET = array( Form::STATE_PARAM => 'throttled' );
		$this->assertStringContainsString( 'You can try again later', ( new Form() )->render() );

		// Both verification states say what the browser says: this attempt sent
		// nothing, so the customer knows the inquiry was not submitted.
		foreach ( array( 'verification_failed', 'verification_unavailable' ) as $state ) {
			$_GET   = array( Form::STATE_PARAM => $state );
			$notice = ( new Form() )->render();
			$this->assertStringContainsString( 'role="alert"', $notice, $state );
			$this->assertStringContainsString( 'No request has been sent in this attempt.', $notice, $state );
			$this->assertStringContainsString( 'Your entries are still here.', $notice, $state );
		}

		// Every review-store refusal keeps its own honest sentence rather than a
		// generic verification verdict.
		foreach ( array( 'reception_full', 'pending' ) as $state ) {
			$_GET   = array( Form::STATE_PARAM => $state );
			$notice = ( new Form() )->render();
			$this->assertStringContainsString( 'role="alert"', $notice, $state );
			$this->assertStringNotContainsString( 'We have not sent a confirmation email.', $notice, $state );
		}
		$_GET = array( Form::STATE_PARAM => 'grouped' );
		$this->assertStringNotContainsString( 'repeated spam submission', ( new Form() )->render() );

		$_GET = array( Form::STATE_PARAM => 'something-else' );
		$this->assertStringNotContainsString( 'role="status"', ( new Form() )->render() );
		$_GET = array();
	}

	/**
	 * Public source page for contact form tests.
	 *
	 * @param string $source Canonical page URL.
	 */
	private function selection_environment( string $source ): void {
		$this->plain_text();
		WP_Mock::userFunction(
			'pll_get_post',
			array(
				'args'   => array( 12, 'en' ),
				'return' => 12,
			)
		);
		WP_Mock::userFunction( 'wp_parse_url', array( 'return' => static fn ( string $url, int $component = -1 ) => parse_url( $url, $component ) ) );
		WP_Mock::userFunction( 'url_to_postid', array( 'return' => 12 ) );
		WP_Mock::userFunction(
			'get_post',
			array(
				'return' => new \WP_Post(
					(object) array(
						'ID'            => 12,
						'post_type'     => 'page',
						'post_title'    => 'Products',
						'post_password' => '',
					)
				),
			)
		);
		WP_Mock::userFunction(
			'get_permalink',
			array(
				'return' => static function ( $post = null ) use ( $source ): string {
					$id = $post instanceof \WP_Post ? (int) $post->ID : (int) $post;
					return 12 === $id ? $source : ( 60 === $id ? 'http://site/genie/' : 'http://site/contact/' );
				},
			)
		);
		WP_Mock::userFunction( 'get_the_title', array( 'return' => 'Products' ) );
		WP_Mock::userFunction( 'sanitize_text_field', array( 'return' => static fn ( string $value ): string => $value ) );
		WP_Mock::userFunction( 'sanitize_textarea_field', array( 'return' => static fn ( string $value ): string => preg_replace( '/%[a-f0-9]{2}/i', '', $value ) ?? '' ) );
		WP_Mock::userFunction( 'wp_json_encode', array( 'return' => static fn ( $value ) => json_encode( $value ) ) );
		WP_Mock::userFunction( 'add_query_arg', array( 'return' => static fn ( array $query, string $url ): string => $url . '?' . http_build_query( $query ) ) );
		$this->form_environment();
		$this->english_site();
	}

	/** Only the library's document request starts with editable search text. */
	public function test_library_query_becomes_the_editable_question_and_not_a_second_hidden_copy(): void {
		$source = 'http://site/faq-download/';
		$this->selection_environment( $source );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Save the PHPUnit query fixture for restoration.
		$old = $_GET;
		try {
			$_GET = array(
				'intent' => 'document',
				'source' => $source,
				'search' => 'GW100K-ET-G10 VDE-AR-N 4110',
			);
			$html = ( new Form() )->render();
			$this->assertStringContainsString( 'required>GW100K-ET-G10 VDE-AR-N 4110</textarea>', $html );
			$this->assertStringContainsString( '<option value="document" selected', $html );
			$this->assertStringContainsString( 'href="http://site/faq-download/"', $html );
			$this->assertSame( 1, substr_count( $html, 'GW100K-ET-G10' ) );
			$this->assertStringNotContainsString( 'name="consent" value="1" checked', $html );
			$_GET['intent'] = 'project';
			$this->assertStringNotContainsString( 'required>GW100K-ET-G10', ( new Form() )->render() );
			$_GET['intent'] = 'document';
			$_GET['source'] = 'https://outside.invalid/faq-download/';
			$this->assertStringNotContainsString( 'GW100K-ET-G10', ( new Form() )->render() );
		} finally {
			$_GET = $old;
		}
	}

	/** Read-only selection arrives visibly, and a failed native POST retains the removal choice and message. */
	public function test_selection_is_visible_and_native_recovery_preserves_the_original_message_and_exclusion(): void {
		$this->selection_environment( 'http://site/products/%c3%a4/' );
		$raw                    = json_encode(
			array(
				'source'    => 'http://site/products/%c3%a4/',
				'selection' => array(
					'q'    => 'SAJ with no match',
					'sort' => 'name',
				),
			)
		);
		$previous_uri           = $_SERVER['REQUEST_URI'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- test restores the process request path.
		$_SERVER['REQUEST_URI'] = '/contact/?intent=product&' . \Linker\Commerce\Contact\SelectionContext::FIELD . '=' . rawurlencode( (string) $raw ) . '&search=SAJ+with+no+match&source=' . rawurlencode( 'http://site/products/?q=SAJ%20with%20no%20match' );
		try {
			$_GET = array( \Linker\Commerce\Contact\SelectionContext::FIELD => $raw );
			$html = ( new Form() )->render();
			$this->assertSame( 1, preg_match( '/data-linker-contact-draft-context="([a-f0-9]+)"/', $html, $context_attribute ) );
			$navigation_context = $context_attribute[1] ?? '';
			$this->assertStringContainsString( 'Include these details with my message', $html );
			$this->assertStringContainsString( 'SAJ with no match', $html );
			$this->assertStringContainsString( ' checked /><span>', $html );
			$this->assertStringContainsString( 'required></textarea>', $html, 'Context never pre-fills the message.' );
			$this->assertGreaterThan( 0, preg_match_all( '/<input type="hidden"[^>]*>/', $html, $hidden ) );
			foreach ( $hidden[0] as $field ) {
				$this->assertSame( 1, preg_match( '/\bvalue="([^"]*)"/', $field, $value ), $field );
				$decoded = html_entity_decode( $value[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$this->assertStringNotContainsString( 'SAJ with no match', $decoded, $field );
			}
			$this->assertStringContainsString( 'name="_wp_http_referer" value="/contact/?intent=product"', $html );

			$store   = array();
			$session = \Mockery::mock( \WC_Session_Handler::class );
			$session->shouldReceive( 'has_session' )->andReturn( true );
			$session->shouldReceive( 'get_customer_id' )->andReturn( 'guest-fixture' );
			$session->shouldReceive( 'set' )->andReturnUsing(
				static function ( string $key, $value ) use ( &$store ): void {
					$store[ $key ] = $value;
				}
			);
			$session->shouldReceive( 'get' )->andReturnUsing(
				static function ( string $key ) use ( &$store ) {
					return $store[ $key ] ?? null;
				}
			);
			$session->shouldReceive( 'set_customer_session_cookie' )->twice()->with( true );
			WP_Mock::userFunction( 'WC', array( 'return' => (object) array( 'session' => $session ) ) );
			WP_Mock::userFunction( 'wc_load_cart' );
			$old_cookies                               = $_COOKIE;
			$_COOKIE['wp_woocommerce_session_fixture'] = 'native-presence';
			try {
				$post = array(
					'message'           => 'My unchanged question.',
					'email'             => 'custom@solar.example',
					'company'           => '',
					'intent'            => 'product',
					'linker_request_id' => 'original-logical-request',
					\Linker\Commerce\Contact\SelectionContext::FIELD => $raw,
					\Linker\Commerce\Contact\SelectionContext::INCLUDE_FIELD => '0',
					'linker_proof'      => 'not-recovered',
				);
				\Linker\Commerce\Protection\FormRecovery::save( 'contact', $post );
				$this->assertSame( 'original-logical-request', $store['linker_form_recovery_contact']['fields']['linker_request_id'] );
				$this->assertArrayNotHasKey( 'linker_proof', $store['linker_form_recovery_contact']['fields'] );
				$html = ( new Form() )->render();
				$this->assertStringContainsString( 'required>My unchanged question.</textarea>', $html );
				$this->assertStringContainsString( 'value="custom@solar.example"', $html );
				$this->assertStringNotContainsString( 'value="Solar GmbH"', $html );
				$this->assertStringContainsString( 'http://site/products/%c3%a4/', $html, 'Native percent-encoded canonical paths survive recovery.' );
				$this->assertStringContainsString( ' checked /><span>', $html );
				unset( $post[ \Linker\Commerce\Contact\SelectionContext::FIELD ] );
				\Linker\Commerce\Protection\FormRecovery::save( 'contact', $post );
				$html = ( new Form() )->render();
				$this->assertStringContainsString( 'required>My unchanged question.</textarea>', $html );
				$this->assertStringContainsString( 'value="custom@solar.example"', $html );
				$this->assertStringNotContainsString( 'value="Solar GmbH"', $html );
				$this->assertStringContainsString( 'These details will not be sent.', $html );
				$this->assertStringContainsString( 'data-linker-contact-draft-context="' . $navigation_context . '"', $html, 'The native language URL keeps the public source identity after explicit exclusion.' );
				$this->assertStringContainsString( 'data-linker-contact-recovered="1"', $html );
				$this->assertStringNotContainsString( 'SAJ with no match', $html );
				$this->assertStringNotContainsString( 'name="' . \Linker\Commerce\Contact\SelectionContext::FIELD . '"', $html );
				$this->assertNull( $store['linker_form_recovery_contact'] );

			} finally {
				$_COOKIE = $old_cookies;
				$_GET    = array();
			}
		} finally {
			if ( null === $previous_uri ) {
				unset( $_SERVER['REQUEST_URI'] );
			} else {
				$_SERVER['REQUEST_URI'] = $previous_uri;
			}
		}
	}

	/**
	 * The WordPress reads every render makes. The locale is registered first:
	 * WP_Mock answers with the first matching registration.
	 *
	 * @param string $locale The locale the page is rendered in.
	 * @param bool   $signed_in Whether the form belongs to an account.
	 */
	private function form_environment( string $locale = 'en_US', bool $signed_in = true ): void {
		WP_Mock::userFunction( 'wp_is_uuid' )->andReturnUsing( static fn ( string $id ): bool => '' !== $id );
		WP_Mock::userFunction( 'wp_generate_uuid4' )->andReturn( '01234567-0123-4123-8123-0123456789ab' );
		WP_Mock::passthruFunction( 'esc_textarea' );
		WP_Mock::userFunction( 'get_user_meta' )->andReturnUsing(
			static fn ( int $id, string $key ): string => 5 === $id ? array(
				'billing_first_name' => 'Maria',
				'billing_last_name'  => 'Beispiel',
				'billing_email'      => 'billing@solar.example',
				'billing_company'    => 'Solar GmbH',
			)[ $key ] ?? '' : ''
		)->byDefault();
		WP_Mock::userFunction( 'is_user_logged_in' )->andReturn( $signed_in );
		WP_Mock::userFunction( 'get_current_user_id', array( 'return' => $signed_in ? 5 : 0 ) );
		WP_Mock::userFunction( 'wp_json_encode', array( 'return' => static fn ( mixed $value ): string => (string) json_encode( $value ) ) );
		WP_Mock::userFunction( 'wp_get_session_token', array( 'return' => 'test-session' ) );
		WP_Mock::userFunction( 'wp_hash', array( 'return' => static fn ( string $value ): string => hash( 'sha256', $value ) ) );
		WP_Mock::userFunction( 'wp_enqueue_script', array( 'return' => null ) );
		WP_Mock::userFunction( 'plugins_url', array( 'return' => 'http://site/wp-content/plugins/linker-commerce/build/contact-language.js' ) );
		WP_Mock::userFunction( 'wp_create_nonce', array( 'return' => 'signed-time' ) );
		WP_Mock::userFunction( 'determine_locale', array( 'return' => $locale ) );
		WP_Mock::userFunction(
			'get_queried_object',
			array(
				'return' => new \WP_Post(
					(object) array(
						'ID'         => 28,
						'post_type'  => 'page',
						'post_title' => 'Contact',
					)
				),
			)
		);
		WP_Mock::userFunction(
			'get_permalink',
			array(
				'return' => static function ( $post = null ): string {
					$id = $post instanceof \WP_Post ? (int) $post->ID : (int) $post;
					if ( 41 === $id ) {
						return 'http://site/de/genie/';
					}
					return 60 === $id ? 'http://site/genie/' : 'http://site/contact/';
				},
			)
		);
		WP_Mock::userFunction( 'sanitize_key', array( 'return' => static fn ( string $key ): string => strtolower( preg_replace( '/[^a-z0-9_-]/i', '', $key ) ?? '' ) ) );
		WP_Mock::userFunction( 'wp_unslash', array( 'return' => static fn ( $value ) => $value ) );
			WP_Mock::userFunction( 'wp_parse_url', array( 'return' => static fn ( string $url, int $component = -1 ) => parse_url( $url, $component ) ) );
	}

	/**
	 * The English site: no language layer answers, the Genie page is /genie/.
	 */
	private function english_site(): void {
		WP_Mock::userFunction( 'pll_current_language', array( 'return' => false ) );
		WP_Mock::userFunction( 'home_url', array( 'return' => static fn ( string $path = '/' ): string => 'http://site' . $path ) );
		WP_Mock::userFunction(
			'get_page_by_path',
			array(
				'args'   => array( 'genie' ),
				'return' => new \WP_Post( (object) array( 'ID' => 60 ) ),
			)
		);
		$this->settings_environment();
	}

	/**
	 * The reads the side cards add: the team mailbox of the settings.
	 */
	private function settings_environment(): void {
		WP_Mock::userFunction( 'get_option', array( 'return' => '' ) );
		WP_Mock::userFunction( 'sanitize_email', array( 'return' => static fn ( string $email ): string => $email ) );
		WP_Mock::userFunction( 'admin_url', array( 'return' => 'http://site/wp-admin/admin-post.php' ) );
		WP_Mock::userFunction(
			'wp_nonce_field',
			array(
				'args'   => array( Form::NONCE_ACTION, Form::NONCE_FIELD, false, false ),
				'return' => '<input type="hidden" name="linker_contact_nonce" value="nonce" />',
			)
		);
		WP_Mock::userFunction( 'get_privacy_policy_url', array( 'return' => 'http://site/privacy-policy/' ) );
	}
}

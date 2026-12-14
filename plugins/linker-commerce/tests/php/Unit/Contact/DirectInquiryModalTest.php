<?php
/**
 * The cacheable project desk shell.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Contact;

use Linker\Commerce\Contact\DirectInquiryModal;
use Linker\Commerce\Presentation\ContactChannels;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;

/**
 * Static guest shell and private account bootstrap.
 *
 * @covers \Linker\Commerce\Contact\DirectInquiryModal
 */
final class DirectInquiryModalTest extends TestCase {
	/** No owner or provider is initialized by rendering the dialog. */
	public function test_anonymous_fields_are_inert_until_opened(): void {
		$html = $this->shell();
		$this->assertMatchesRegularExpression( '/<dialog id="lk-direct-inquiry-dialog"[^>]+>\s*<template id="lk-direct-inquiry-template">/s', $html );
		$this->assertStringContainsString( 'data-linker-turnstile="contact"', $html );
		foreach ( array( 'linker_request_id', 'linker_contact_nonce', 'data-rest-nonce', 'data-account-session=', 'challenges.cloudflare.com', '<iframe' ) as $private ) {
			$this->assertStringNotContainsString( $private, $html );
		}
		foreach ( array( 'data-inq-tab="quote"', 'data-inq-tab="wa"', ContactChannels::WHATSAPP_BASE, ContactChannels::GERMANY_PHONE, ContactChannels::DIRECT_PHONE, 'sales@de-linker.com', ContactChannels::DIRECT_EMAIL ) as $item ) {
			$this->assertStringContainsString( $item, $html );
		}
		$this->assertStringContainsString( 'linker-project-desk-colleague.webp', $html );
		$this->assertStringContainsString( '<p id="lk-inq-title">', $html );
		$this->assertStringNotContainsString( '<h2', $html );
	}

	/** A private account page supplies the core session bootstrap and skips the guest challenge. */
	public function test_account_fields_load_through_the_session(): void {
		WP_Mock::userFunction( 'is_user_logged_in' )->andReturn( true );
		WP_Mock::userFunction( 'admin_url' )->with( 'admin-ajax.php?action=rest-nonce' )->andReturn( '/wp-admin/admin-ajax.php?action=rest-nonce' );
		$html = $this->shell();
		$this->assertStringContainsString( 'data-account-session=', $html );
		$this->assertStringNotContainsString( 'data-linker-turnstile=', $html );
		$this->assertStringNotContainsString( 'linker_request_id', $html );
	}

	/** The same static footer view used by WordPress. */
	private function shell(): string {
		$this->plain_text();
		WP_Mock::userFunction( 'plugins_url' )->andReturnUsing( static fn( string $path ): string => '/wp-content/plugins/linker-commerce/' . $path );
		WP_Mock::userFunction( 'rest_url' )->andReturnUsing( static fn( string $path ): string => '/wp-json/' . $path );
		WP_Mock::userFunction( 'get_privacy_policy_url' )->andReturn( '/privacy/' );
		ob_start();
		DirectInquiryModal::render();
		return (string) ob_get_clean();
	}
}

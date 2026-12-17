<?php
/**
 * Tests for pending and restricted account status notices.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Account;

use Linker\Commerce\Account\AccountStatusNotice;
use Linker\Commerce\Registration\Approval;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;

/**
 * The state notice is local to the account content; approval never takes over a page.
 *
 * @covers \Linker\Commerce\Account\AccountStatusNotice
 */
final class AccountStatusNoticeTest extends TestCase {

	/**
	 * Translation and escaping return their input.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->plain_text();
		WP_Mock::userFunction( 'plugin_dir_path', array( 'return' => '/plugin/' ) );
	}

	/**
	 * The status card names the review and retains the live card design.
	 */
	public function test_render_is_the_review_card(): void {
		$this->approval_meta( array( Approval::STATUS_META => Approval::PENDING ) );
		$this->signed_in( 5 );
		WP_Mock::userFunction( 'wc_get_page_id', array( 'return' => 12 ) );
		WP_Mock::userFunction( 'get_permalink', array( 'return' => 'https://example.test/products/' ) );

		ob_start();
		( new AccountStatusNotice( new Approval() ) )->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'Your account is under review', $html );
		$this->assertStringContainsString( '<h2>', $html, 'The status belongs within the usable account page.' );
		$this->assertStringNotContainsString( '<h1>', $html );
		$this->assertStringContainsString( 'Under review', $html );
		$this->assertStringContainsString( 'linker-gate-badge is-pending', $html );
		$this->assertStringContainsString( 'https://example.test/products/', $html );
		$this->assertStringNotContainsString( 'Inquiry received', $html );
		$this->assertStringNotContainsString( 'style=', $html );
		$css = (string) file_get_contents( dirname( __DIR__, 4 ) . '/content/windpress/auth.css' );
		$this->assertStringContainsString( '.linker-gate {', $css );
		$this->assertStringContainsString( '.linker-gate-badge.is-pending', $css );
	}

	/**
	 * The notice leads the overview without pushing a selected order down.
	 *
	 * @dataProvider placements
	 * @param bool $endpoint Whether the buyer opened a specific endpoint.
	 * @param bool $claim    Whether a guest receipt is being claimed.
	 */
	public function test_notice_appears_once_on_the_correct_side_of_content( bool $endpoint, bool $claim ): void {
		$this->approval_meta( array( Approval::STATUS_META => Approval::PENDING ) );
		$this->signed_in( 5 );
		WP_Mock::userFunction( 'wc_get_page_id', array( 'return' => 12 ) );
		WP_Mock::userFunction( 'get_permalink', array( 'return' => 'https://example.test/products/' ) );
		WP_Mock::userFunction( 'is_wc_endpoint_url', array( 'return' => $endpoint ) );
		$input = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Save the test request for restoration.
		if ( $claim ) {
			$_GET['linker_inquiry'] = '193';
			$_GET['linker_key']     = 'claim';
			WP_Mock::userFunction( 'absint', array( 'return' => 193 ) );
			WP_Mock::passthruFunction( 'wp_unslash' );
			WP_Mock::passthruFunction( 'sanitize_text_field' );
		}
		$notice = new AccountStatusNotice();
		ob_start();
		try {
			$notice->before_content();
			echo 'ORDER_CONTENT';
			$notice->after_content();
		} finally {
			$html = (string) ob_get_clean();
			$_GET = $input;
		}
		$this->assertSame( 1, substr_count( $html, 'Your account is under review' ) );
		$this->assertSame( $endpoint || $claim, str_starts_with( $html, 'ORDER_CONTENT' ) );
	}

	/**
	 * Account views with different first actions.
	 *
	 * @return array<string, array{bool, bool}>
	 */
	public static function placements(): array {
		return array(
			'overview' => array( false, false ),
			'detail'   => array( true, false ),
			'claim'    => array( false, true ),
		);
	}

	/** Restricted customers read their status and the team's reason in the same card. */
	public function test_restricted_account_reads_its_reason(): void {
		$this->approval_meta(
			array(
				Approval::STATUS_META => Approval::RESTRICTED,
				Approval::REASON_META => 'Missing VAT ID.',
			)
		);
		$this->signed_in( 5 );
		WP_Mock::userFunction( 'wc_get_page_id', array( 'return' => 12 ) );
		WP_Mock::userFunction( 'get_permalink', array( 'return' => 'https://example.test/products/' ) );
		WP_Mock::userFunction( 'is_wc_endpoint_url', array( 'return' => false ) );
		WP_Mock::userFunction( 'wc_get_page_permalink', array( 'return' => 'https://example.test/my-account/' ) );
		WP_Mock::userFunction(
			'wc_get_endpoint_url',
			array(
				'args'   => array( 'edit-address', 'billing', 'https://example.test/my-account/' ),
				'return' => 'https://example.test/my-account/company/billing/',
			)
		);
		ob_start();
		( new AccountStatusNotice() )->render();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'Access currently limited', $html );
		$this->assertStringContainsString( 'Missing VAT ID.', $html );
		$this->assertStringContainsString( 'href="https://example.test/my-account/company/billing/"', $html );
		$this->assertStringContainsString( 'Browse products', $html );
		$this->assertStringContainsString( 'linker-account-status', $html );
	}

	/**
	 * Other states have no pending status notice.
	 *
	 * @dataProvider other_states
	 * @param int    $id     User id.
	 * @param string $status Account state.
	 */
	public function test_other_accounts_have_no_pending_notice( int $id, string $status ): void {
		$this->approval_meta( array( Approval::STATUS_META => $status ) );
		$this->signed_in( $id );

		ob_start();
		( new AccountStatusNotice( new Approval() ) )->render();
		$this->assertSame( '', (string) ob_get_clean() );
	}

	/**
	 * Accounts that must not see the pending notice.
	 *
	 * @return array<string, array{int, string}>
	 */
	public static function other_states(): array {
		return array(
			'guest'    => array( 0, Approval::PENDING ),
			'approved' => array( 5, Approval::APPROVED ),
			'rejected' => array( 5, Approval::REJECTED ),
		);
	}

	/** A staff user without approval meta is not subject to customer review. */
	public function test_staff_without_approval_meta_has_no_notice(): void {
		$staff        = new \WP_User();
		$staff->ID    = 6;
		$staff->roles = array( 'shop_manager' );
		WP_Mock::userFunction( 'get_current_user_id', array( 'return' => 6 ) );
		WP_Mock::userFunction( 'get_user_meta', array( 'return' => '' ) );
		WP_Mock::userFunction(
			'get_userdata',
			array(
				'args'   => array( 6 ),
				'return' => $staff,
			)
		);
		ob_start();
		( new AccountStatusNotice() )->render();
		$this->assertSame( '', (string) ob_get_clean() );
	}
}

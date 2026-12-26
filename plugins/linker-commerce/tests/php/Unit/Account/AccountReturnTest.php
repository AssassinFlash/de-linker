<?php
/**
 * Return destinations shared by sign-in, registration and password recovery.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Account;

use Linker\Commerce\Account\AccountReturn;
use Linker\Commerce\Account\AuthTemplates;
use Linker\Commerce\Account\PasswordReturn;
use Linker\Commerce\Protection\FormRecovery;
use Linker\Commerce\Tests\TestCase;
use WP_Mock;

/**
 * Sign-in, registration and password recovery share the same destination checks.
 *
 * @covers \Linker\Commerce\Account\AccountReturn
 */
final class AccountReturnTest extends TestCase {

	/** Only the published workspace pair can resume Genie, and a receipt still takes precedence. */
	public function test_workspace_return_through_account_forms(): void {
		$this->check_workspace_return( 'genie', 'genie' );
	}

	/** The draft resumes in the shopper's language without replaying any cart actions. */
	public function test_draft_return_through_account_forms(): void {
		$this->check_workspace_return( 'cart', 'loesungsentwurf' );
	}

	/** A guest opening a saved list can switch to registration without losing the list. */
	public function test_saved_list_return_through_account_forms(): void {
		$this->check_workspace_return( 'my-account', 'mein-konto' );
	}

	/** The editable checkout, without any receipt, retry or customer fields. */
	public function test_inquiry_return_through_account_forms(): void {
		$this->check_workspace_return( 'proforma-request', 'proforma-anfrage' );
	}

	/**
	 * The local reset and sign-in must belong to the original account.
	 *
	 * @param AuthTemplates $auth Native sign-in handler.
	 * @param string        $account Normal account landing page.
	 * @param string        $target Current selection.
	 * @param bool          $checkout Include a pending inquiry note.
	 */
	private function check_recovery_return( AuthTemplates $auth, string $account, string $target, bool $checkout = false ): void {
		$store   = array();
		$session = \Mockery::mock( \WC_Session_Handler::class );
		$session->allows( 'set_customer_session_cookie' )->with( true );
		$session->allows( 'set' )->andReturnUsing(
			static function ( string $key, $value ) use ( &$store ): void {
				$store[ $key ] = $value;
			}
		);
		$session->allows( 'get' )->andReturnUsing(
			static function ( string $key ) use ( &$store ) {
				return $store[ $key ] ?? null;
			}
		);
		WP_Mock::userFunction( 'WC' )->andReturn( (object) array( 'session' => $session ) );
		$user     = new \WP_User();
		$user->ID = 13;
		$get      = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Synthetic native forms, restored below.
		$post     = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Synthetic native forms, restored below.
		try {
			$other     = new \WP_User();
			$other->ID = 14;
			$checkout  = str_ends_with( $target, '/proforma-anfrage/' );
			if ( $checkout ) {
				WP_Mock::userFunction( 'wc_get_checkout_url' )->andReturn( $target );
				WP_Mock::passthruFunction( 'sanitize_text_field' );
			}
			foreach ( array( 'same', 'abandoned', 'other reset', 'other login', 'expired', 'ordinary login', 'linker_quotation', 'linker_inquiry' ) as $case ) {
				$store = array();
				$_POST = array( 'wc_reset_password' => 'true' );
				if ( $checkout ) {
					$ticket                         = 'abc12345-1234-4678-b900-123456789abc';
					$store['linker_inquiry_resume'] = array(
						'ticket'  => $ticket,
						'project' => '',
						'message' => 'Three units for project A',
						'until'   => time() + 900,
					);
					$_POST['linker_inquiry_resume'] = $ticket;
				}
				$_GET = $get;
				if ( $checkout ) {
					ob_start();
					\Linker\Commerce\Inquiry\AccountResume::password_field();
					$this->assertStringContainsString( $ticket, (string) ob_get_clean() );
				}
				PasswordReturn::remember( new \WP_Error(), $user );
				$_POST = array();
				$_GET  = array();
				if ( 'abandoned' !== $case ) {
					PasswordReturn::confirmed( 'other reset' === $case ? $other : $user );
				}
				if ( 'expired' === $case ) {
					foreach ( $store as $key => $data ) {
						$store[ $key ]['until'] = time() - 1;
					}
				}
				if ( 'ordinary login' !== $case ) {
					$_GET['password-reset'] = 'true';
				}
				if ( str_starts_with( $case, 'linker_' ) ) {
					$_GET[ $case ] = '81';
				}
				$this->assertSame( 'same' === $case ? $target : $account, $auth->login_destination( $account, 'other login' === $case ? $other : $user ), $case );
				if ( $checkout ) {
					$expected = 'same' === $case ? array(
						'owner'   => '13',
						'message' => 'Three units for project A',
					) : array();
					$this->assertSame( $expected, FormRecovery::consume( 'linker_inquiry_resume', true ), $case );
				}
				$_GET = array( 'password-reset' => 'true' );
				$this->assertSame( $account, $auth->login_destination( $account, $user ), $case );
			}
		} finally {
			$_GET  = $get;
			$_POST = $post;
		}
	}

	/**
	 * Check the same public return contract on both native account forms.
	 *
	 * @param string $slug English slug.
	 * @param string $translated German slug.
	 */
	private function check_workspace_return( string $slug, string $translated ): void {
		$en      = 'https://site.test/' . $slug . '/';
		$de      = 'https://site.test/de/' . $translated . '/';
		$account = 'https://site.test/my-account/';
		$auth    = new AuthTemplates();
		$this->plain_text();
		WP_Mock::passthruFunction( 'wp_unslash' );
		WP_Mock::userFunction( 'is_account_page' )->andReturn( true );
		WP_Mock::userFunction( 'is_wc_endpoint_url' )->with( 'view-order' )->andReturn( false );
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing( 'parse_url' );
		WP_Mock::userFunction( 'home_url' )->andReturn( 'https://site.test/' );
		WP_Mock::userFunction( 'wc_get_page_permalink' )->with( 'myaccount' )->andReturn( $account );
		WP_Mock::userFunction( 'add_query_arg' )->andReturnUsing( static fn( array $query, string $url ): string => $url . '?redirect_to=' . $query['redirect_to'] );
		WP_Mock::userFunction( 'get_option' )->with( 'show_on_front' )->andReturn( 'posts' );
		WP_Mock::userFunction( 'url_to_postid' )->andReturn( 0 );
		WP_Mock::userFunction( 'wc_get_page_id' )->andReturnUsing( static fn( string $page ): int => ( 'cart' === $page && 'cart' === $slug ) || ( 'checkout' === $page && 'proforma-request' === $slug ) || ( 'myaccount' === $page && 'my-account' === $slug ) ? 1 : 0 );
		WP_Mock::userFunction( 'get_object_taxonomies' )->andReturn( array() );
		$english    = new \WP_Post(
			(object) array(
				'ID'            => 1,
				'post_type'     => 'page',
				'post_status'   => 'publish',
				'post_password' => '',
			)
		);
		$german     = clone $english;
		$german->ID = 2;
		WP_Mock::userFunction( 'get_page_by_path' )->andReturnUsing( static fn( string $page ) => $slug === $page ? $english : null );
		WP_Mock::userFunction( 'get_post' )->andReturnUsing( static fn( int $id ) => 1 === $id ? $english : $german );
		WP_Mock::userFunction( 'get_permalink' )->andReturnUsing( static fn( int $id ): string => 1 === $id ? $en : $de );
		WP_Mock::userFunction( 'get_the_title' )->andReturn( $slug );
		WP_Mock::userFunction( 'pll_get_post' )->andReturnUsing( static fn( int $id, string $lang ): int => 'de' === $lang ? 2 : 1 );
		$before = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Restore the fixture.
		try {
			if ( 'my-account' === $slug ) {
				WP_Mock::userFunction( 'wc_get_endpoint_url' )->andReturnUsing(
					static fn( string $key, string $value, string $base ): string => $base . ( $de === $base ? 'gespeicherte-loesungen' : $key ) . '/'
				);
				$en .= 'saved-solutions/';
				$de .= 'gespeicherte-loesungen/';
				WP_Mock::userFunction( 'is_wc_endpoint_url' )->with( 'saved-solutions' )->andReturn( true );
				WP_Mock::userFunction( 'wc_get_account_endpoint_url' )->with( 'saved-solutions' )->andReturn( $de );
				$_GET = array();
				$this->assertSame( $account . 'register/?redirect_to=' . rawurlencode( $de ), AuthTemplates::form_url( $account . 'register/' ) );
				$this->assertSame( '', AccountReturn::validated( $account ) );
				$this->assertSame( '', AccountReturn::validated( $account . 'edit-account/' ) );
			}
			$_GET = array( 'redirect_to' => $de );
			$this->assertSame( $de, $auth->login_destination( $account ) );
			$this->check_recovery_return( $auth, $account, $de, 'proforma-request' === $slug );
			$this->assertSame( $account . 'register/?redirect_to=' . rawurlencode( $de ), AuthTemplates::form_url( $account . 'register/' ) );
			$this->assertSame( array( 'redirect_to' => rawurlencode( $en ) ), AccountReturn::query( 'en' ) );
			$_GET['redirect_to'] = $en;
			$this->assertSame( array( 'redirect_to' => rawurlencode( $de ) ), AccountReturn::query( 'de' ) );
			foreach ( array( 'linker_inquiry', 'linker_quotation' ) as $receipt ) {
				$_GET[ $receipt ] = '81';
				$this->assertSame( array(), AccountReturn::query() );
				$this->assertSame( $account, $auth->login_destination( $account ) );
				unset( $_GET[ $receipt ] );
			}
			$german->post_status = 'draft';
			$this->assertSame( array(), AccountReturn::query( 'de' ) );
			$this->assertSame( '', AccountReturn::validated( $de, 'en' ) );
			foreach ( array( $de, 'https://other.test/' . $slug . '/', $en . '?conversation_id=81', $en . '?add-to-cart=12', $en . '#private', $en . 'extra/', 'https://site.test/contact/' ) as $invalid ) {
				$_GET['redirect_to'] = $invalid;
				$this->assertSame( $account, $auth->login_destination( $account ), $invalid );
			}
		} finally {
			$_GET = $before;
		}
	}

	/** Only a published planner destination and one opaque project ID can follow the account form. */
	public function test_project_return_keeps_the_project_in_the_selected_language(): void {
		$en       = 'https://site.test/solution-configurator/';
		$de       = 'https://site.test/de/loesungskonfigurator/';
		$project  = '?project=' . str_repeat( 'b', 32 );
		$page     = new \WP_Post(
			(object) array(
				'ID'            => 11,
				'post_type'     => 'page',
				'post_status'   => 'publish',
				'post_password' => '',
			)
		);
		$twin     = clone $page;
		$twin->ID = 12;
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing( 'parse_url' );
		WP_Mock::userFunction( 'home_url' )->andReturn( 'https://site.test/' );
		WP_Mock::userFunction( 'get_page_by_path' )->with( 'solution-configurator' )->andReturn( $page );
		WP_Mock::userFunction( 'get_post' )->andReturnUsing( static fn( int $id ) => 11 === $id ? $page : $twin );
		WP_Mock::userFunction( 'get_permalink' )->andReturnUsing( static fn( int $id ): string => 11 === $id ? $en : $de );
		WP_Mock::userFunction( 'get_the_title' )->andReturn( 'Configurator' );
		WP_Mock::userFunction( 'pll_get_post' )->andReturnUsing( static fn( int $id, string $lang ): int => 'de' === $lang ? 12 : 11 );
		$this->assertSame( $en . $project, AccountReturn::validated( $en . $project ) );
		$this->assertSame( $de . $project, AccountReturn::validated( $en . $project, 'de' ) );
		$this->assertSame( $en . $project, AccountReturn::validated( $de . $project, 'en' ) );
		foreach ( array( $en . '?project=invalid', $en . $project . '&run=1', $en . $project . '#sc-review', 'https://other.test/solution-configurator/' . $project, 'https://site.test/genie/' . $project ) as $invalid ) {
			$this->assertSame( '', AccountReturn::validated( $invalid ) );
		}
		$twin->post_status = 'draft';
		$this->assertSame( '', AccountReturn::validated( $en . $project, 'de' ) );
	}

	/** The two localized comparison pages can resume the same ordered selection, never arbitrary links. */
	public function test_comparison_return_through_account_forms(): void {
		$en      = 'https://site.test/compare-products/';
		$de      = 'https://site.test/de/produkte-vergleichen/';
		$account = 'https://site.test/my-account/';
		$auth    = new AuthTemplates();
		$this->plain_text();
		WP_Mock::passthruFunction( 'wp_unslash' );
		WP_Mock::userFunction( 'is_account_page' )->andReturn( true );
		WP_Mock::userFunction( 'is_wc_endpoint_url' )->with( 'view-order' )->andReturn( false );
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing( 'parse_url' );
		WP_Mock::userFunction( 'home_url' )->andReturn( 'https://site.test/' );
		WP_Mock::userFunction( 'wc_get_page_permalink' )->with( 'myaccount' )->andReturn( $account );
		WP_Mock::userFunction( 'add_query_arg' )->andReturnUsing( static fn( array $query, string $url ): string => $url . '?redirect_to=' . $query['redirect_to'] );
		$page = static fn( int $id ): \WP_Post => new \WP_Post(
			(object) array(
				'ID'            => $id,
				'post_type'     => 'page',
				'post_status'   => 'publish',
				'post_password' => '',
			)
		);
		WP_Mock::userFunction( 'get_page_by_path' )->with( 'compare-products' )->andReturn( $page( 1 ) );
		WP_Mock::userFunction( 'get_post' )->andReturnUsing( $page );
		WP_Mock::userFunction( 'get_permalink' )->andReturnUsing( static fn( int $id ): string => 1 === $id ? $en : $de );
		WP_Mock::userFunction( 'get_the_title' )->andReturn( 'Compare' );
		WP_Mock::userFunction( 'pll_get_post' )->andReturnUsing( static fn( int $id, string $lang ): int => 'de' === $lang ? $id + 1 : $id );
		WP_Mock::userFunction( 'wp_cache_supports' )->andReturn( true );
		WP_Mock::userFunction( 'wp_cache_flush_runtime' )->andReturn( true );
		WP_Mock::userFunction( 'get_post_type' )->andReturn( 'product' );
		WP_Mock::userFunction( 'get_post_status' )->andReturn( 'publish' );
		WP_Mock::userFunction( 'has_filter' )->andReturn( true );
		$this->english_products(
			array(
				10 => 10,
				11 => 10,
				20 => 20,
				21 => 20,
				30 => 30,
			)
		);
		$product = \Mockery::mock( \WC_Product::class );
		$product->allows( 'is_visible' )->andReturn( true );
		$hidden = \Mockery::mock( \WC_Product::class );
		$hidden->allows( 'is_visible' )->andReturn( false );
		WP_Mock::userFunction( 'wc_get_product' )->andReturnUsing( static fn( int $id ) => 30 === $id ? $hidden : $product );
		$selection = '?ids=20,10&capped=1';
		$before    = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Restore the fixture.
		try {
			$_GET = array( 'redirect_to' => $en . $selection );
			$this->assertSame( $en . $selection, $auth->login_destination( $account ) );
			$this->check_recovery_return( $auth, $account, $en . $selection );
			$this->assertSame( $account . 'register/?redirect_to=' . rawurlencode( $en . $selection ), AuthTemplates::form_url( $account . 'register/' ) );
			$this->assertSame( array( 'redirect_to' => rawurlencode( $de . $selection ) ), AccountReturn::query( 'de' ) );
			$_GET['redirect_to'] = $de . $selection;
			$this->assertSame( array( 'redirect_to' => rawurlencode( $en . $selection ) ), AccountReturn::query( 'en' ) );
			$_GET['linker_inquiry'] = '5';
			$this->assertSame( array(), AccountReturn::query() );
			unset( $_GET['linker_inquiry'] );
			foreach ( array( 'https://else.test/compare-products/?ids=10', $account . '?ids=10', $en . '?ids=10,11', $en . '?ids=10,10', $en . '?ids=10,30', $en . '?ids=10,20,30,40,50', $en . '?ids=10&next=foo' ) as $invalid ) {
				$_GET['redirect_to'] = $invalid;
				$this->assertSame( $account, $auth->login_destination( $account ), $invalid );
			}
		} finally {
			$_GET = $before;
		}
	}
}

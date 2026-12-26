<?php
/**
 * Tests for the company address form.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Registration;

use Linker\Commerce\Registration\AddressForm;
use Linker\Commerce\Registration\Website;
use Linker\Commerce\Tests\TestCase;
use Mockery;
use WC_Customer;
use WP_Error;
use WP_Mock;

/**
 * Tests for AddressForm.
 *
 * @covers \Linker\Commerce\Registration\AddressForm
 */
final class AddressFormTest extends TestCase {

	/** Release the synthetic form value after each request. */
	public function tearDown(): void {
		unset( $_POST[ Website::META ] );
		parent::tearDown();
	}
	/** The account editor uses the registration website and never adds it to shipping. */
	public function test_company_website_is_available_in_the_billing_editor(): void {
		$this->plain_text();
		WP_Mock::userFunction( 'get_current_user_id', array( 'return' => 42 ) );
		WP_Mock::userFunction( 'get_user_meta', array( 'return' => 'https://old.example.com' ) );
		$form = new AddressForm();
		$this->assertSame( array(), $form->company_fields( array(), 'shipping' ) );
		$fields = $form->company_fields( array(), 'billing' );
		$this->assertSame( 'https://old.example.com', $fields[ Website::META ]['value'] );
		$this->assertSame( 'Company website', $fields[ Website::META ]['label'] );
	}

	/** Only an explicitly edited website goes into Woo's existing billing save. */
	public function test_company_website_is_saved_on_the_same_customer(): void {
		$this->plain_text();
		WP_Mock::userFunction( 'wp_parse_url', array( 'return' => static fn ( string $url ) => parse_url( $url ) ) );
		$_POST[ Website::META ] = 'new.example.com';
		WP_Mock::userFunction( 'wc_get_post_data_by_key', array( 'return' => 'new.example.com' ) );
		$customer = Mockery::mock( WC_Customer::class );
		$customer->expects( 'update_meta_data' )->once()->with( Website::META, 'https://new.example.com' );
		$form = new AddressForm();
		$form->validate_company( 42, 'shipping', array(), $customer );
		$form->validate_company( 42, 'billing', array(), $customer );
		$this->assertConditionsMet();
	}

	/** A form opened before the field existed cannot erase a stored address. */
	public function test_omitted_website_does_not_change_the_profile(): void {
		WP_Mock::userFunction( 'wc_get_post_data_by_key', array( 'times' => 0 ) );
		$customer = Mockery::mock( WC_Customer::class );
		$customer->shouldNotReceive( 'update_meta_data' );
		( new AddressForm() )->validate_company( 42, 'billing', array(), $customer );
		$this->assertConditionsMet();
	}

	/** Clearing the only verification value requires the customer to supply an alternative. */
	public function test_cannot_clear_the_only_verification_value(): void {
		$this->plain_text();
		$_POST[ Website::META ] = '';
		WP_Mock::userFunction( 'wc_get_post_data_by_key', array( 'return' => '' ) );
		WP_Mock::userFunction(
			'wc_add_notice',
			array(
				'times' => 1,
				'args'  => array( 'Enter your company website or VAT ID, so we can verify your company.', 'error' ),
			)
		);
		$customer = Mockery::mock( WC_Customer::class );
		$customer->allows( 'get_meta' )->with( Website::META )->andReturn( 'https://old.example.com' );
		$customer->allows( 'get_meta' )->with( \Linker\Commerce\Registration\VatVerdict::VAT_META )->andReturn( '' );
		$customer->shouldNotReceive( 'update_meta_data' );
		( new AddressForm() )->validate_company( 42, 'billing', array(), $customer );
		$this->assertConditionsMet();
	}

	/** A malformed URL blocks the whole native save without mutating the existing website. */
	public function test_invalid_profile_url_requires_correction(): void {
		$this->plain_text();
		WP_Mock::userFunction( 'wp_parse_url', array( 'return' => static fn ( string $url ) => parse_url( $url ) ) );
		$_POST[ Website::META ] = 'bad';
		WP_Mock::userFunction( 'wc_get_post_data_by_key', array( 'return' => 'bad' ) );
		WP_Mock::userFunction(
			'wc_add_notice',
			array(
				'times' => 1,
				'args'  => array( 'Enter a web address such as example.com.', 'error' ),
			)
		);
		$customer = Mockery::mock( WC_Customer::class );
		$customer->shouldNotReceive( 'update_meta_data' );
		( new AddressForm() )->validate_company( 42, 'billing', array(), $customer );
		$this->assertConditionsMet();
	}


	/**
	 * The shop's German location counts without its state; other locations and an unset option stay.
	 */
	public function test_base_location(): void {
		$form = new AddressForm();

		$this->assertSame( 'DE', $form->base_location( 'DE:DE-ST' ) );
		$this->assertSame( 'DE', $form->base_location( 'DE' ) );
		$this->assertSame( 'US:CA', $form->base_location( 'US:CA' ) );
		$this->assertFalse( $form->base_location( false ) );
	}

	/**
	 * A German address asks no state; WooCommerce's other rules for Germany and other countries stay.
	 */
	public function test_country_locale(): void {
		$locale = ( new AddressForm() )->country_locale(
			array(
				'DE' => array(
					'postcode' => array( 'priority' => 65 ),
					'state'    => array( 'required' => false ),
				),
				'IT' => array( 'state' => array( 'required' => true ) ),
			)
		);

		$this->assertSame(
			array(
				'postcode' => array( 'priority' => 65 ),
				'state'    => array(
					'required' => false,
					'hidden'   => true,
				),
			),
			$locale['DE']
		);
		$this->assertSame( array( 'state' => array( 'required' => true ) ), $locale['IT'] );
	}

	/** Editing a login must not replace the purchasing contact on the next inquiry. */
	public function test_distinct_contact_survives_only_the_owners_profile_save(): void {
		$form  = $this->editing_profile();
		$other = Mockery::mock( WC_Customer::class );
		$other->shouldReceive( 'get_id' )->andReturn( 57 );
		$form->preserve_company_contact( $other );
		$customer = $this->changed_customer( 'team@example.test', 'Mara', 'Winter' );
		$customer->shouldReceive( 'set_billing_email' )->once()->with( 'team@example.test' );
		$customer->shouldReceive( 'set_billing_first_name' )->once()->with( 'Mara' );
		$customer->shouldReceive( 'set_billing_last_name' )->once()->with( 'Winter' );
		$form->preserve_company_contact( $customer );
		$form->preserve_company_contact( $customer );
		$this->assertConditionsMet();
	}

	/** The initial registration contact still follows the same buyer. */
	public function test_matching_profile_keeps_native_sync(): void {
		$form     = $this->editing_profile();
		$customer = $this->changed_customer( 'BUYER@example.test', 'Lin', 'Meier' );
		$form->preserve_company_contact( $customer );
		$this->assertConditionsMet();
	}

	/** Keep both parts of a separate name, even when only the surname differs. */
	public function test_separate_name_and_shared_mailbox(): void {
		$form     = $this->editing_profile();
		$customer = $this->changed_customer( 'buyer@example.test', 'Lin', 'Winter' );
		$customer->shouldReceive( 'set_billing_first_name' )->once()->with( 'Lin' );
		$customer->shouldReceive( 'set_billing_last_name' )->once()->with( 'Winter' );
		$form->preserve_company_contact( $customer );
		$this->assertConditionsMet();
	}

	/** Prepare the native validated account update. */
	private function editing_profile(): AddressForm {
		$owner  = (object) array(
			'ID'         => 42,
			'user_email' => 'buyer@example.test',
			'first_name' => 'Lin',
			'last_name'  => 'Meier',
		);
		$update = (object) array(
			'ID'         => 42,
			'user_email' => 'new@example.test',
			'first_name' => 'Sam',
			'last_name'  => 'Sommer',
		);
		WP_Mock::userFunction( 'wp_get_current_user' )->andReturn( $owner );
		WP_Mock::userFunction( 'wc_notice_count' )->with( 'error' )->andReturn( 0 );
		$form = new AddressForm();
		$form->remember_profile( new WP_Error(), $update );
		return $form;
	}

	/**
	 * Woo's dirty values are separate from the stored billing address.
	 *
	 * @param string $email Company email.
	 * @param string $first First name.
	 * @param string $last  Last name.
	 * @return WC_Customer&\Mockery\MockInterface
	 */
	private function changed_customer( string $email, string $first, string $last ): WC_Customer {
		$customer = Mockery::mock( WC_Customer::class );
		$customer->shouldReceive( 'get_id' )->andReturn( 42 );
		$customer->shouldReceive( 'get_data' )->andReturn(
			array(
				'billing' => array(
					'email'      => $email,
					'first_name' => $first,
					'last_name'  => $last,
				),
			)
		);
		$customer->shouldReceive( 'get_changes' )->andReturn(
			array(
				'billing' => array(
					'email'      => 'new@example.test',
					'first_name' => 'Sam',
					'last_name'  => 'Sommer',
				),
			)
		);
		return $customer;
	}
}

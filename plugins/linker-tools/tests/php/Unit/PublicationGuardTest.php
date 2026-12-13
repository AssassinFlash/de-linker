<?php
/**
 * Revocation is a changed source; inability to read source is an outage.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );
namespace Linker\Tools\Tests\Unit;

use Linker\Tools\Genie\PublicationGuard;
use WP_Error;
use WP_Mock;
use WP_Mock\Tools\TestCase;

require_once dirname( __DIR__, 4 ) . '/linker-commerce/vendor/autoload.php';

/**
 * Source runtime errors remain visible as unavailable current authority.
 *
 * @covers \Linker\Tools\Genie\PublicationGuard
 */
final class PublicationGuardTest extends TestCase {
	/** Test wording remains the plugin's actual translated source. */
	public function setUp(): void {
		parent::setUp();
		WP_Mock::userFunction( '__', array( 'return_arg' => 0 ) );
	}

	/** Cache/runtime failure before the call is a 503, never a hidden 500. */
	public function test_unreadable_manifest_is_a_typed_outage(): void {
		$guard = new PublicationGuard(
			static function (): array {
				throw new \RuntimeException( 'fixture authority unreadable' );
			}
		);
		$error = $guard->dependencies();
		$this->assertInstanceOf( WP_Error::class, $error );
		$this->assertSame( 503, $error->get_error_data()['status'] );
		$this->assertSame( 'linker_genie_publication_unavailable', $error->get_error_code() );
	}

	/** Shared final gate for a live legacy reply and an idempotent replay. */
	public function test_release_does_not_replay_a_price_after_approval_is_withdrawn(): void {
		WP_Mock::userFunction( 'wp_json_encode', array( 'return' => static fn( mixed $value ): string|false => json_encode( $value ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Exercise native serialization in the WP fixture.
		$rule = WP_Mock::onFilter( 'linker_commerce_visitor_sees_prices' )->with( false );
		self::assertInstanceOf( WP_Mock\Filter_Responder::class, $rule );
		$rule->reply( false );
		$guard  = new PublicationGuard(
			static fn(): array => array(
				'products'        => array(),
				'documents'       => array(),
				'source_revision' => 'same',
			)
		);
		$stream = "event: block\ndata: " . '{"type":"cards","product_ids":[11,12],"prices":[{"product_id":11,"text":"€497.00","reason":null},{"product_id":12,"text":"Project request","reason":"project"}]}' . "\n\nevent: done\ndata: {}\n\n";
		$value  = $guard->release(
			$stream,
			array(
				'products'  => array(),
				'documents' => array(),
			),
			'en'
		);
		self::assertIsString( $value );
		self::assertStringNotContainsString( '497.00', $value );
		self::assertStringContainsString( 'Project request', $value );
	}

	/** An authoritative rejection is different from loss of the validation source. */
	public function test_revoked_dependencies_are_409_and_validation_outage_is_503(): void {
		$changed = ( new PublicationGuard( check: static fn(): array => array( 'valid' => false ) ) )->validate( array() );
		$this->assertInstanceOf( WP_Error::class, $changed );
		$this->assertSame( 409, $changed->get_error_data()['status'] );
		$this->assertSame( 'linker_genie_publication_changed', $changed->get_error_code() );
		$unavailable = ( new PublicationGuard(
			check: static function (): array {
				throw new \RuntimeException( 'fixture validation unreadable' );
			}
		) )->validate( array() );
		$this->assertInstanceOf( WP_Error::class, $unavailable );
		$this->assertSame( 503, $unavailable->get_error_data()['status'] );
		$this->assertSame( 'linker_genie_publication_unavailable', $unavailable->get_error_code() );
	}
}

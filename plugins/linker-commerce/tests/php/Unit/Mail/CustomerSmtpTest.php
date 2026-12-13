<?php
/**
 * Dedicated customer sender configuration with synthetic server files.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Mail;

use Linker\Commerce\Mail\CustomerSmtp;
use Linker\Commerce\Mail\Message;
use Linker\Commerce\Registration\RegistrationMessage;
use Linker\Commerce\Tests\TestCase;

/**
 * Existing external mail stays on its native route unless an acknowledgement qualifies.
 *
 * @covers \Linker\Commerce\Mail\CustomerSmtp
 */
final class CustomerSmtpTest extends TestCase {
	private const CONFIG = "LINKER_SMTP_HOST=smtp.exmail.qq.com\nLINKER_SMTP_PORT=465\nLINKER_SMTP_USER=chester@de-linker.com\nLINKER_SMTP_PASS='test;#=value'\n";

	/** Absence leaves the old customer path intact. Invalid configuration can never downgrade. */
	public function test_customer_readiness_rejects_invalid_or_unprotected_senders(): void {
		$this->options( array( 'woocommerce_email_from_address' => 'sales@de-linker.com' ) );
		$file = tempnam( sys_get_temp_dir(), 'linker-customer-mail-' );
		self::assertIsString( $file );
		$smtp = new CustomerSmtp( $file );
		try {
			self::assertSame( 'invalid', $smtp->readiness() );
			file_put_contents( $file, self::CONFIG );
			self::assertSame( 'ready', $smtp->readiness() );
			foreach ( array(
				str_replace( '465', '25', self::CONFIG ),
				str_replace( 'smtp.exmail.qq.com', 'smtp.other.test', self::CONFIG ),
				str_replace( 'test;#=value', '', self::CONFIG ),
				self::CONFIG . "LINKER_SMTP_SECURE=\n",
				self::CONFIG . "LINKER_SMTP_SECURE=tls\n",
				self::CONFIG . "LINKER_SMTP_USER=chester@de-linker.com\n",
			) as $invalid ) {
				file_put_contents( $file, $invalid );
				self::assertSame( 'invalid', $smtp->readiness() );
			}
			file_put_contents( $file, str_replace( 'chester@de-linker.com', 'someone@example.test', self::CONFIG ) );
			self::assertSame( 'identity_mismatch', $smtp->readiness() );
			file_put_contents( $file, str_replace( 'chester@de-linker.com', 'sales@de-linker.com', self::CONFIG ) );
			self::assertSame( 'identity_mismatch', $smtp->readiness() );
		} finally {
			unlink( $file );
		}
		self::assertSame( 'php', $smtp->readiness() );
	}

	/** Only previously authorized acknowledgements can use the customer channel. */
	public function test_receipts_only(): void {
		$registration = array(
			'kind'     => 'transaction',
			'policy'   => RegistrationMessage::POLICY,
			'producer' => 'linker_registration_received',
			'purpose'  => 'received',
		);
		$message      = static fn ( array $origin, array $headers = array() ) => new Message( array( 'fixture@example.test' ), 'Fixture', 'Body', $headers, array(), false, Message::STANDARD, $origin );
		self::assertTrue( CustomerSmtp::receipt( $message( $registration ) ) );
		self::assertTrue(
			CustomerSmtp::receipt(
				$message(
					array(
						'kind'    => 'inquiry',
						'purpose' => 'receipt',
					)
				)
			)
		);
		self::assertFalse( CustomerSmtp::receipt( $message( $registration, array( Message::INTERNAL_HEADER ) ) ) );
		self::assertFalse(
			CustomerSmtp::receipt(
				$message(
					array(
						'kind'    => 'inquiry',
						'purpose' => 'team',
					)
				)
			)
		);
		self::assertFalse(
			CustomerSmtp::receipt(
				$message(
					array(
						'kind'     => 'security',
						'producer' => 'password_reset',
					)
				)
			)
		);
		self::assertFalse( CustomerSmtp::receipt( $message( array(), array( 'From: Linker <sales@de-linker.com>' ) ) ) );
	}
}

<?php
/**
 * Private mail transport settings shared by the two message routes.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Mail;

use PHPMailer\PHPMailer\PHPMailer;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native PHPMailer properties.

/** Credentials stay with the current delivery and never enter the durable message. */
final class SmtpProfile {
	/**
	 * A single server and its authenticated identity.
	 *
	 * @param string $host One relay.
	 * @param int    $port Destination port.
	 * @param string $user Authenticated sender.
	 * @param string $password Private application credential.
	 * @param string $secure PHPMailer transport encryption.
	 */
	private function __construct(
		public readonly string $host,
		public readonly int $port,
		public readonly string $user,
		#[\SensitiveParameter] private readonly string $password,
		public readonly string $secure
	) {}

	/**
	 * Reads literal KEY=VALUE lines without interpolation or INI comment rules.
	 *
	 * @param string $path Owner's private configuration file.
	 * @param bool   $strict Require unambiguous customer transport settings.
	 */
	public static function read( string $path, bool $strict = false ): ?self {
		if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
			return null;
		}
		$bytes = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- private config file outside the website.
		if ( false === $bytes ) {
			return null;
		}
		$env = array();
		foreach ( explode( "\n", $bytes ) as $line ) {
			$line = trim( $line );
			if ( '' === $line || str_starts_with( $line, '#' ) ) {
				continue;
			}
			if ( ! str_contains( $line, '=' ) ) {
				if ( $strict ) {
					return null;
				}
				continue;
			}
			list( $key, $value ) = explode( '=', $line, 2 );
			$key                 = trim( $key );
			$value               = trim( $value );
			if ( ( str_starts_with( $value, "'" ) && str_ends_with( $value, "'" ) ) || ( str_starts_with( $value, '"' ) && str_ends_with( $value, '"' ) ) ) {
				$value = substr( $value, 1, -1 );
			}
			if ( $strict && ( isset( $env[ $key ] ) || ! in_array( $key, array( 'LINKER_SMTP_HOST', 'LINKER_SMTP_PORT', 'LINKER_SMTP_USER', 'LINKER_SMTP_PASS', 'LINKER_SMTP_SECURE' ), true ) ) ) {
				return null;
			}
			$env[ $key ] = $value;
		}
		foreach ( array( 'LINKER_SMTP_HOST', 'LINKER_SMTP_PORT', 'LINKER_SMTP_USER', 'LINKER_SMTP_PASS' ) as $key ) {
			if ( ! isset( $env[ $key ] ) || '' === trim( $env[ $key ] ) ) {
				return null;
			}
		}
		$port = filter_var( $env['LINKER_SMTP_PORT'], FILTER_VALIDATE_INT );
		// TCP port bounds (IANA); SMTP encryption follows PHPMailer's 465/587 conventions.
		if ( false === $port || $port < 1 || $port > 65535 ) {
			return null;
		}
		// PHPMailer accepts host lists and URI prefixes; this file names one host (#297).
		if ( 1 !== preg_match( '/^[a-zA-Z0-9.-]+$/D', $env['LINKER_SMTP_HOST'] ) ) {
			return null;
		}
		// PHPMailer's encryption names: implicit TLS on 465, STARTTLS otherwise.
		$secure = $env['LINKER_SMTP_SECURE'] ?? ( 465 === $port ? 'ssl' : 'tls' );
		if ( ! in_array( $secure, array( '', 'ssl', 'tls' ), true ) ) {
			return null;
		}
		return new self( $env['LINKER_SMTP_HOST'], $port, $env['LINKER_SMTP_USER'], $env['LINKER_SMTP_PASS'], $secure );
	}

	/**
	 * Apply the authorized profile to this attempt.
	 *
	 * @param PHPMailer $mailer WordPress's reusable mailer.
	 */
	public function apply( PHPMailer $mailer ): void {
		$mailer->isSMTP();
		$mailer->Host        = $this->host;
		$mailer->Port        = $this->port;
		$mailer->SMTPAuth    = true;
		$mailer->Username    = $this->user;
		$mailer->Password    = $this->password;
		$mailer->Sender      = $this->user;
		$mailer->SMTPSecure  = $this->secure;
		$mailer->SMTPAutoTLS = '' !== $this->secure;
	}
}

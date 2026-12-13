<?php
/**
 * Private, opt-in authenticated delivery for native customer acknowledgements.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Mail;

use Linker\Commerce\Registration\RegistrationMessage;
use Linker\Commerce\Settings\PrivateConfigDirectory;
use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native PHPMailer properties.

/** The internal sender and unrelated WordPress mail never use this credential. */
final class CustomerSmtp {
	public const FAILURE_MESSAGE = 'Customer receipt delivery failed.';
	private const STORE_FROM     = 'sales@de-linker.com';
	private const SENDER         = 'chester@de-linker.com';

	/**
	 * Fixed result category, never transport text.
	 *
	 * @var string
	 */
	private string $failure_reason = SmtpOutcome::SMTP_FAILURE;

	/**
	 * Test fixtures provide their own temporary file.
	 *
	 * @param string $path Explicit fixture path or the site's private location.
	 */
	public function __construct( private readonly string $path = '' ) {}

	/**
	 * Called only after the Outbox checks the original producer and delivery grant.
	 *
	 * @param Message $message Original message before test redirection.
	 */
	public static function receipt( Message $message ): bool {
		if ( $message->is_internal() ) {
			return false;
		}
		$source = $message->origin;
		return match ( $source['kind'] ?? '' ) {
			'inquiry' => 'receipt' === ( $source['purpose'] ?? '' ),
			// The persisted producer ID is available before cron boots Woo's WC_Email classes.
			'transaction' => RegistrationMessage::POLICY === ( $source['policy'] ?? '' )
				&& 'linker_registration_received' === ( $source['producer'] ?? '' )
				&& 'received' === ( $source['purpose'] ?? '' ),
			default => false,
		};
	}

	/** A missing file keeps PHP delivery. A broken link or unreadable file is a failed opt-in. */
	public function present(): bool {
		$path = $this->file();
		return '' !== $path && ( is_link( $path ) || file_exists( $path ) );
	}

	/** Local state only. No settings or secrets are returned. */
	public function readiness(): string {
		return $this->present() ? self::status( $this->profile() ) : 'php';
	}

	/** Return only a fixed category after customer SMTP was selected. */
	public function failure_reason(): string {
		return $this->failure_reason;
	}

	/**
	 * This attempt already selected authenticated delivery. A missing or changed file cannot downgrade it.
	 *
	 * @param PHPMailer $mailer Mailer already reset for an external message.
	 * @throws Exception On any configuration or sender mismatch.
	 */
	public function configure( PHPMailer $mailer ): void {
		$profile = $this->profile();
		$status  = self::status( $profile );
		if ( null === $profile || 'ready' !== $status || self::STORE_FROM !== $mailer->From ) {
			$this->failure_reason = 'invalid' === $status ? SmtpOutcome::CONFIGURATION_INVALID : SmtpOutcome::IDENTITY_MISMATCH;
			throw new Exception( esc_html( self::FAILURE_MESSAGE ) );
		}
		$this->failure_reason = SmtpOutcome::SMTP_FAILURE;
		$mailer->SMTPOptions  = array(
			'ssl' => array(
				'verify_peer'       => true,
				'verify_peer_name'  => true,
				'allow_self_signed' => false,
			),
		);
		// Change the transport envelope only after validating the original store message.
		$mailer->setFrom( self::SENDER, $mailer->FromName, false );
		$mailer->clearReplyTos();
		$mailer->addReplyTo( self::SENDER );
		$profile->apply( $mailer );
	}

	/** Resolve through the same private boundary as the internal sender. */
	private function file(): string {
		return '' !== $this->path ? $this->path : PrivateConfigDirectory::path( 'customer-smtp.env' );
	}

	/** The sender file must be private, readable and regular. */
	private function profile(): ?SmtpProfile {
		$file = $this->file();
		if ( '' === $file || is_link( $file ) || ! is_file( $file ) || ! is_readable( $file ) ) {
			return null;
		}
		$mode = fileperms( $file );
		return false !== $mode && 0 === ( $mode & 0077 ) ? SmtpProfile::read( $file, true ) : null;
	}

	/**
	 * Require the same native store identity, fixed relay and implicit TLS.
	 *
	 * @param SmtpProfile|null $profile Parsed private file.
	 */
	private static function status( ?SmtpProfile $profile ): string {
		if ( null === $profile || 'smtp.exmail.qq.com' !== $profile->host || 465 !== $profile->port || 'ssl' !== $profile->secure ) {
			return 'invalid';
		}
		return self::SENDER === $profile->user && self::STORE_FROM === get_option( 'woocommerce_email_from_address' ) ? 'ready' : 'identity_mismatch';
	}
}

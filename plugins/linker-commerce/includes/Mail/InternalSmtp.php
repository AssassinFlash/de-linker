<?php
/**
 * Authenticated transport for explicitly internal Outbox messages (#297).
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Mail;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer defines these public property names.

use Linker\Commerce\Settings\Options;
use Linker\Commerce\Settings\PrivateConfigDirectory;
use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Reads the owner's server-side file only. Secrets never enter options,
 * queue data or logs. Tests inject a temporary path containing fake values.
 */
final class InternalSmtp {


	/**
	 * Fixed public diagnostic; server responses must never enter logs or jobs.
	 */
	public const FAILURE_MESSAGE = 'Internal notification delivery failed.';

	/**
	 * Reason of the active attempt, reset before each configuration.
	 *
	 * @var string
	 */
	private string $failure_reason = SmtpOutcome::SMTP_FAILURE;

	/**
	 * Sets up the file boundary; empty means #297's path outside the web root.
	 *
	 * @param string  $path    Fake env file in tests, otherwise the default path.
	 * @param Options $options Internal sender settings.
	 */
	public function __construct( private readonly string $path = '', private readonly Options $options = new Options() ) {
	}

	/**
	 * Whether internal mail has complete configuration matching its sender.
	 * This checks configuration, not remote connectivity or inbox delivery.
	 */
	public function authenticated(): bool {
		$config = $this->configuration();
		return null !== $config && $this->options->notify_sender()->email === $config->user;
	}

	/**
	 * Configuration exists; identity is still enforced in configure() before sending.
	 */
	public function available(): bool {
		return null !== $this->configuration();
	}

	/**
	 * Fixed category of an unsuccessful SMTP attempt.
	 */
	public function failure_reason(): string {
		return $this->failure_reason;
	}

	/**
	 * Configure WordPress's native mailer for this Outbox attempt alone.
	 *
	 * @param  PHPMailer $mailer   WordPress's reusable mailer.
	 * @param  bool      $internal The queued message's explicit internal marker.
	 * @throws Exception When a queued sender no longer matches the auth identity.
	 */
	public function configure( PHPMailer $mailer, bool $internal ): bool {
		$this->reset( $mailer );
		$this->failure_reason = SmtpOutcome::SMTP_FAILURE;
		$mailer->clearCustomHeader( explode( ':', Message::INTERNAL_HEADER, 2 )[0] );
		$config = $internal ? $this->configuration() : null;
		if ( null === $config ) {
			return false;
		}
		if ( $mailer->From !== $config->user || $this->options->notify_sender()->email !== $config->user ) {
			$this->failure_reason = SmtpOutcome::IDENTITY_MISMATCH;
			throw new Exception( esc_html( self::FAILURE_MESSAGE ) );
		}
		$config->apply( $mailer );
		return true;
	}

	/**
	 * Remove authentication state before customer mail and after every attempt.
	 *
	 * @param PHPMailer $mailer WordPress's reusable mailer.
	 */
	public function reset( PHPMailer $mailer ): void {
		$mailer->smtpClose();
		$mailer->isMail();
		// PHPMailer declares Port=25 and SMTPAutoTLS=true as its native defaults.
		$mailer->Port          = 25;
		$mailer->SMTPAutoTLS   = true;
		$mailer->Host          = '';
		$mailer->Username      = '';
		$mailer->Password      = '';
		$mailer->Sender        = '';
		$mailer->SMTPAuth      = false;
		$mailer->SMTPSecure    = '';
		$mailer->SMTPKeepAlive = false;
		$mailer->SMTPDebug     = 0; // #297: protocol diagnostics must never expose credentials.
		$mailer->ErrorInfo     = '';
	}

	/** Read the internal sender settings only. */
	private function configuration(): ?SmtpProfile {
		return SmtpProfile::read( '' !== $this->path ? $this->path : PrivateConfigDirectory::path( 'sunriver-smtp.env' ) );
	}
}

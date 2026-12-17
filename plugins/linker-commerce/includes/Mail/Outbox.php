<?php
/**
 * Every outgoing email: sent at once when the quota allows, otherwise queued.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Mail;

use WP_Error;
use Linker\Commerce\Quotation\Notice;
use Linker\Commerce\Inquiry\Assessment\Lock;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use Linker\Commerce\Inquiry\Assessment\ReceiptPolicy;

/**
 * Takes every wp_mail() call of the site (WooCommerce's emails included) on
 * pre_wp_mail. A message goes out at once when the Throttle allows; otherwise,
 * and after a failed attempt, it waits in the JobStore for an Action Scheduler
 * action. Retries follow RETRY_DELAYS, then the message is marked failed and
 * logged. Each attempt sends the message once, recipients and blind copies
 * together, so a retry never repeats a mailbox that already received it.
 *
 * The queue is written from the arguments this filter is handed, before
 * TestMode::redirect() changes who the attempt is sent to. WordPress runs
 * the wp_mail filter before pre_wp_mail (wp-includes/pluggable.php), so a
 * rewrite registered on wp_mail would already have replaced those arguments
 * by the time this filter runs, and the queue would no longer be the routing
 * data an assertion reads (AGENTS.md §5).
 */
final class Outbox {


	/**
	 * Action Scheduler hook and group of the attempts.
	 */
	public const HOOK  = DeliverySchedule::HOOK;
	public const GROUP = DeliverySchedule::GROUP;

	/**
	 * Seconds to wait after the first, second, … failed attempt: 1, 5 and 30
	 * minutes, then 2, 6, 12 and 24 hours (docs/specs/11-commerce.md, Mail).
	 * Together they span more than the rolling 24-hour window of the host's
	 * quota, so a message refused because the quota was used up is tried again
	 * after the window has moved on (mail-root-cause.md §5 M3, §9).
	 */
	public const RETRY_DELAYS = DeliverySchedule::RETRY_DELAYS;

	/**
	 * Logger source of the mail log (WooCommerce → Status → Logs).
	 */
	public const LOG_SOURCE = DeliverySchedule::LOG_SOURCE;

	/**
	 * Whether this object is calling wp_mail() itself right now.
	 *
	 * @var bool
	 */
	private bool $delivering = false;

	/**
	 * Error message of the attempt in progress.
	 *
	 * @var string
	 */
	private string $error = '';

	/**
	 * Explicit marker of the message being delivered, kept across test redirection.
	 *
	 * @var bool
	 */
	private bool $internal = false;

	/**
	 * Whether the active delivery selected SMTP, including identity rejection.
	 *
	 * @var bool
	 */
	private bool $smtp_attempt = false;

	/**
	 * A separately authorized customer receipt using the private sender.
	 *
	 * @var bool
	 */
	private bool $customer_attempt = false;

	/**
	 * Preserve the reusable mailer's transport settings for unrelated mail.
	 *
	 * @var array{options:array<mixed>,from:string,replies:array<string,array{string,string}>}|null
	 */
	private ?array $previous_customer_mailer = null;

	/**
	 * Message-ID of the transport that just returned success, empty otherwise.
	 *
	 * @var string
	 */
	private string $transport_message_id = '';

	/**
	 * Sets up the outbox.
	 *
	 * @param JobStore     $jobs      The queue.
	 * @param Throttle     $throttle  The sending rate.
	 * @param TestMode     $test_mode The test-mode switch of outgoing mail.
	 * @param InternalSmtp $smtp      Internal authenticated transport (#297).
	 * @param SmtpOutcome  $outcome   The last SMTP result for health reporting.
	 * @param CustomerSmtp $customer Optional customer acknowledgement transport.
	 */
	public function __construct(
		private readonly JobStore $jobs,
		private readonly Throttle $throttle,
		private readonly TestMode $test_mode = new TestMode(),
		private readonly InternalSmtp $smtp = new InternalSmtp(),
		private readonly SmtpOutcome $outcome = new SmtpOutcome(),
		private readonly CustomerSmtp $customer = new CustomerSmtp()
	) {
	}

	/**
	 * Takes over a wp_mail() call; runs on pre_wp_mail.
	 *
	 * @param  null|bool            $pre  Value from an earlier filter, null to send.
	 * @param  array<string, mixed> $atts The call's arguments.
	 * @return null|bool Null to let wp_mail() send (our own attempt), true once the message is sent or queued.
	 */
	public function intercept( $pre, array $atts ) {
		if ( null !== $pre || $this->delivering ) {
			return $pre;
		}
		try {
			$joined = $this->jobs->transaction_active();
		} catch ( \Throwable $error ) {
			CapacityHealth::failed();
			return false;
		}
		$message     = Prepared::current() ?? Message::from_wp_mail( $atts );
		$reset       = ResetNotice::take( $atts );
		$reset_scope = '' !== $reset ? $reset : Producer::current();
		$job         = '' !== $reset ? Producer::within( $reset, fn (): int => $this->jobs->create( $message ) ) : $this->jobs->create( $message );
		if ( $job < 1 ) {
			ResetNotice::finish( $reset_scope, false );
			// A second ordinary digest consumer is not a full queue. Critical
			// reservations and genuine capacity refusals still record a failure.
			if ( ! Capacity::ordinary_delivery_duplicate() ) {
				CapacityHealth::failed();
			}
			return false;
		}
		if ( $joined ) {
			NativeTransaction::after_commit(
				function () use ( $job ): void {
					$this->retry( $job );
				}
			);
			// Job and action join the caller's transaction. No external mail can
			// escape before commit; rollback removes both native pending rows.
			$this->schedule( $job, time() + 1 );
			return ResetNotice::finish( $reset_scope, true );
		}
		Lock::run(
			'mail-job-' . $job,
			function () use ( $message, $job ): void {
				$this->attempt( $message, 0, $job );
			}
		);
		// A durable job owns the notification even when transport is deferred.
		return true;
	}

	/**
	 * Attempts a queued message again; runs on the Action Scheduler hook.
	 *
	 * @param int $job_id Job id.
	 * @throws PreTransportFailure Native preparation failed before any quota reservation or transport.
	 */
	public function retry( int $job_id ): void {
		// An outer transaction cannot arm an already held original notification.
		try {
			if ( $this->jobs->held( $job_id ) ) {
				return;
			}
			$joined = $this->jobs->transaction_active();
		} catch ( \Throwable $error ) {
			// This witness ends before any attempt. It must never cover SMTP,
			// a delivered ACK, or deletion whose external outcome is unknown.
			throw new PreTransportFailure( $error ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Typed cause only; the public diagnostic is fixed and never outputs native errors.
		}
		if ( $joined ) {
			NativeTransaction::after_commit(
				function () use ( $job_id ): void {
					$this->retry( $job_id );
				}
			);
			$this->schedule( $job_id, time() + 1 );
			return;
		}
		$inquiry = HoldState::inquiry( $job_id );
		$work    = function () use ( $job_id ): void {
			if ( $this->jobs->held( $job_id ) ) {
				return;
			}
			$locked = Lock::run(
				'mail-job-' . $job_id,
				function () use ( $job_id ): void {
					clean_post_cache( $job_id );
					if ( JobStore::FAILED_STATUS === get_post_status( $job_id ) ) {
						$this->jobs->terminate_failed( $job_id );
						return;
					}
					$job = $this->jobs->load( $job_id );
					if ( null !== $job ) {
						$this->attempt( $job['message'], $job['attempts'], $job_id );
					}
				}
			);
			if ( ! $locked ) {
				as_schedule_single_action( time() + 1, self::HOOK, array( $job_id ), self::GROUP, true );
			}
		};
		if ( $inquiry > 0 ) {
			if ( ! Lock::run( 'release-' . $inquiry, $work ) && ! ReceiptPolicy::job_held( $job_id ) ) {
				as_schedule_single_action( time() + 1, self::HOOK, array( $job_id ), self::GROUP, true );
			}
			return;
		}
		$work();
	}

	/**
	 * Keeps the error of a failed send; runs on wp_mail_failed.
	 *
	 * @param WP_Error $error The failure.
	 */
	public function remember_error( WP_Error $error ): void {
		if ( $this->delivering ) {
			// SMTP server replies may echo authentication data. Only this fixed
			// diagnostic enters the retry queue, logger and digest (#297).
			$this->error = $this->failure_message( $error->get_error_message() );
		}
	}

	/**
	 * Never copy SMTP server text into the retry ledger or digest.
	 *
	 * @param string $detail Original PHP mail diagnostic.
	 */
	private function failure_message( string $detail ): string {
		return match ( true ) {
			$this->internal => InternalSmtp::FAILURE_MESSAGE,
			$this->customer_attempt => CustomerSmtp::FAILURE_MESSAGE,
			default => $detail,
		};
	}

	/**
	 * Keeps the native Message-ID seen on wp_mail_succeeded.
	 *
	 * WordPress fires that action after PHPMailer::send() returns, including
	 * a false return that did not throw. The hook itself is not delivery.
	 * Only deliver()'s true result is passed on as a witness.
	 *
	 * @param mixed $mail_data Native payload. It has no Message-ID.
	 */
	public function remember_message_id( $mail_data ): void {
		unset( $mail_data );
		if ( ! $this->delivering ) {
			return;
		}
		$mailer = $GLOBALS['phpmailer'] ?? null;
		if ( ! $mailer instanceof PHPMailer ) {
			return;
		}
		$this->transport_message_id = $mailer->getLastMessageID();
	}

	/**
	 * Native phpmailer_init hook, scoped to an active Outbox attempt.
	 *
	 * @param PHPMailer $mailer WordPress's reusable mailer.
	 * @throws Exception When selected SMTP configuration disappears before setup.
	 */
	public function configure_mailer( PHPMailer $mailer ): void {
		if ( $this->delivering ) {
			$this->smtp_attempt = $this->internal;
			if ( ! $this->smtp->configure( $mailer, $this->smtp_attempt ) && $this->smtp_attempt ) {
				throw new Exception( esc_html( InternalSmtp::FAILURE_MESSAGE ) );
			}
			if ( $this->customer_attempt ) {
				$this->previous_customer_mailer = array(
					'options' => $mailer->SMTPOptions, // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer public API.
					'from'    => $mailer->From, // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer public API.
					'replies' => $mailer->getReplyToAddresses(),
				);
				$this->customer->configure( $mailer );
			}
		}
	}

	/**
	 * Sends a message now, or queues it for its next slot or retry.
	 *
	 * @param  Message $message  Message.
	 * @param  int     $attempts Failed attempts so far.
	 * @param  int     $job_id   Job id, 0 while the message is not queued.
	 * @return bool Whether the message was sent in this attempt.
	 * @throws PreTransportFailure The native witness failed before any quota or IO.
	 */
	private function attempt( Message $message, int $attempts, int $job_id ): bool {
		// Owner stop policy applies before any transport selection or quota reservation.
		if ( Message::REVIEW_REMINDER === $message->category ) {
			$this->hold_review_reminder( $job_id );
			return false;
		}
		if ( $job_id > 0 && JobStore::FAILED_STATUS === get_post_status( $job_id ) ) {
			$this->jobs->terminate_failed( $job_id );
			return false;
		}
		if ( $job_id > 0 && $attempts > count( self::RETRY_DELAYS ) ) {
			$reason = '' !== $this->error ? $this->error : $this->jobs->error( $job_id );
			$reason = '' !== $reason ? $reason : 'Maximum delivery attempts exceeded.';
			$this->jobs->fail( $job_id, $attempts, $reason );
			wc_get_logger()->error(
				sprintf( 'Email "%s" to %s not sent after %d attempts: %s', $message->subject, implode( ', ', $message->to ), $attempts, $reason ),
				array( 'source' => self::LOG_SOURCE )
			);
			return false;
		}
		if ( ! \Linker\Commerce\Inquiry\Assessment\DeliveryPermit::allows( $message, $job_id ) ) {
			if ( $job_id < 1 ) {
				$this->jobs->create( $message );
			} elseif ( NativeAttempt::expired( $job_id ) ) {
				$this->fail_orphan( $message, $attempts, $job_id );
				CapacityHealth::failed();
			}
			return false;
		}
		if ( Notice::ID === ( $message->origin['producer'] ?? '' ) && ! Notice::deliverable( $message, $job_id ) ) {
			$this->jobs->fail( $job_id, $attempts, 'Quotation is no longer available to this recipient.' );
			return false;
		}
		try {
			$attempt_token = $job_id > 0 ? $this->jobs->begin_attempt( $job_id, $message ) : '';
		} catch ( \Throwable $error ) {
			throw new PreTransportFailure( $error ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Fixed phase diagnostic; the native cause is never output.
		}
		if ( $job_id > 0 && '' === $attempt_token ) {
			if ( NativeAttempt::expired( $job_id ) ) {
				$this->fail_orphan( $message, $attempts, $job_id );
			}
			CapacityHealth::failed();
			return false;
		}
		$now       = time();
		$critical  = $message->critical || ( $job_id > 0 && $this->jobs->critical( $job_id ) );
		$transport = $this->throttle->transport( $message );
		$slot      = $this->throttle->reserve( $now, $transport, $critical, $message->category );
		if ( $slot > $now ) {
			if ( $job_id > 0 ) {
				$this->jobs->resolve_attempt( $job_id, $attempt_token );
			}
			$this->schedule( $job_id > 0 ? $job_id : $this->jobs->create( $message ), $slot );
			return false;
		}

		$receipt = \Linker\Commerce\Inquiry\Assessment\DeliveryPermit::charge_receipt( $message, $job_id );
		if ( '' !== $receipt ) {
			$this->throttle->release( $now, $transport, $message->category );
			$this->jobs->resolve_attempt( $job_id, $attempt_token );
			if ( 'unavailable' === $receipt ) {
				$this->record_failure( $message, $attempts + 1, $job_id, $now, $critical, 'Receipt authorization temporarily unavailable.' );
			} else {
				$this->jobs->delete( $job_id );
			}
			return false;
		}

		// Keep the existing customer allowance independent of the staff SMTP reserve.
		$this->customer_attempt = CustomerSmtp::receipt( $message ) && $this->customer->present();
		$this->delivering       = true;
		$this->internal         = $message->is_internal();
		$this->error            = $this->failure_message( '' );
		// Test mode rewrites the recipients on the way out alone. $message is
		// what was queued, and it keeps the recipients the routing data names
		// (Mail\TestMode); only this attempt's copy is redirected.
		$delivery = $this->test_mode->redirect( $message );
		try {
			$sent = $this->deliver( $delivery );
			if ( $this->smtp_attempt ) {
				$this->outcome->record( $sent, $this->smtp->failure_reason() );
			} elseif ( $this->customer_attempt ) {
				$this->outcome->record( $sent, $this->customer->failure_reason(), true );
			}
		} finally {
			$this->delivering       = false;
			$this->internal         = false;
			$this->smtp_attempt     = false;
			$this->customer_attempt = false;
		}

		if ( $sent ) {
			try {
				$recorded = \Linker\Commerce\Inquiry\Assessment\DeliveryRecord::delivered( $message, $job_id, $this->transport_message_id );
			} catch ( \Throwable $error ) {
				// A thrown write has the same recovery boundary as a failed readback.
				$recorded = false;
			}
			if ( ! $recorded && $job_id > 0 ) {
				try {
					NativeAttempt::unconfirmed_receipt( $job_id, $attempt_token );
				} catch ( \Throwable $error ) {
					// A second storage failure leaves the original open token in place.
					wc_get_logger()->error(
						'Delivery receipt state unavailable. Inspect the original attempt.',
						array(
							'source' => self::LOG_SOURCE,
							'job_id' => $job_id,
						)
					);
				}
			}
			// The one record of a delivery that every PHP the site runs on
			// writes. The host's mail.log is written by the web PHP alone: the
			// cron runner (`wp cron event run --due-now`, docs/specs/17-cutover.md)
			// runs the CLI PHP, whose mail.log is unset (read on the host
			// 2026-10-17), so the digest, the health alert and every retry left
			// no trace there.
			wc_get_logger()->info(
				sprintf( 'Email "%s" sent to %s%s.', $message->subject, implode( ', ', $delivery->to ), self::blind_copies( $delivery->headers ) ),
				array( 'source' => self::LOG_SOURCE )
			);
			if ( ! $recorded ) {
				CapacityHealth::failed();
				wc_get_logger()->error(
					'Mail transport succeeded but its delivery record is unconfirmed.',
					array(
						'source' => self::LOG_SOURCE,
						'job_id' => $job_id,
					)
				);
				return true;
			}
			if ( $job_id > 0 ) {
				$this->jobs->delete( $job_id );
			}
			if ( Notice::ID === ( $message->origin['producer'] ?? '' ) ) {
				try {
					Notice::record_handoff( $message, $job_id, $delivery !== $message );
				} catch ( \Throwable $error ) {
					// A missing staff receipt must never cause a second customer email.
					wc_get_logger()->error( 'Quotation handoff receipt unavailable.', array( 'source' => self::LOG_SOURCE ) );
				}
			}
			if ( $message->is_internal() && 'inquiry' === ( $message->origin['kind'] ?? '' ) && 'team' === ( $message->origin['purpose'] ?? '' ) ) {
				/**
				 * Recover an unclaimed post-response notification for the same native record.
				 *
				 * @since 0.1.0
				 */
				do_action( 'linker_commerce_internal_inquiry_mail_delivered', (int) ( $message->origin['record'] ?? 0 ), $this->test_mode->enabled() );
			}
			return true;
		}

		$this->throttle->release( $now, $transport, $message->category );
		if ( $job_id > 0 ) {
			$this->jobs->resolve_attempt( $job_id, $attempt_token );
		}
		$job_id = $job_id > 0 ? $job_id : $this->jobs->create( $message );
		$this->record_failure( $message, $attempts + 1, $job_id, $now, $critical, $this->error );
		return false;
	}

	/**
	 * Record a definite failure and retry the original job on its own transport.
	 *
	 * @param Message $message  Original message.
	 * @param int     $attempts Failed attempts including this one.
	 * @param int     $job_id   Durable job.
	 * @param int     $now      Attempt time.
	 * @param bool    $critical Staff delivery priority.
	 * @param string  $reason   Diagnostic.
	 */
	private function record_failure( Message $message, int $attempts, int $job_id, int $now, bool $critical, string $reason ): void {
		if ( $attempts > count( self::RETRY_DELAYS ) ) {
			$this->jobs->fail( $job_id, $attempts, $reason );
			wc_get_logger()->error(
				sprintf( 'Email "%s" to %s not sent after %d attempts: %s', $message->subject, implode( ', ', $message->to ), $attempts, $reason ),
				array( 'source' => self::LOG_SOURCE )
			);
			return;
		}
		$this->jobs->record_failure( $job_id, $attempts, $reason );
		$delay = self::RETRY_DELAYS[ $attempts - 1 ];
		$this->schedule( $job_id, $this->throttle->next_message_slot( $now + $delay, $message, $critical ) );
		wc_get_logger()->warning(
			sprintf( 'Email "%s" to %s failed (attempt %d: %s); next attempt in %d s.', $message->subject, implode( ', ', $message->to ), $attempts, $reason, $delay ),
			array( 'source' => self::LOG_SOURCE )
		);
	}

	/**
	 * Terminate a job whose open native attempt witness timed out.
	 *
	 * @param Message $message  Message.
	 * @param int     $attempts Attempts recorded before the orphaned attempt.
	 * @param int     $job_id   Job id.
	 */
	private function fail_orphan( Message $message, int $attempts, int $job_id ): void {
		$reason = 'Orphaned delivery attempt timed out.';
		$this->jobs->fail( $job_id, $attempts + 1, $reason );
		wc_get_logger()->error(
			sprintf( 'Email "%s" to %s not sent after %d attempts: %s', $message->subject, implode( ', ', $message->to ), $attempts + 1, $reason ),
			array( 'source' => self::LOG_SOURCE )
		);
	}

	/**
	 * Retain a typed reminder and its history, never falling through after a failed hold.
	 *
	 * @param int $job_id Original persisted job, or zero for a nonqueued call.
	 * @throws \RuntimeException Caught locally on unconfirmed hold or cancellation.
	 */
	private function hold_review_reminder( int $job_id ): void {
		if ( $job_id < 1 ) {
			return;
		}
		$phase = 'hold';
		try {
			wp_cache_delete( $job_id, 'post_meta' );
			$hold = get_post_meta( $job_id, HoldState::META, true );
			if ( ! $hold ) {
				$hold = array(
					'reason' => 'review_reminders_disabled',
					'at'     => time(),
				);
				update_post_meta( $job_id, HoldState::META, $hold );
			}
			wp_cache_delete( $job_id, 'post_meta' );
			if ( get_post_meta( $job_id, HoldState::META, true ) !== $hold ) {
				throw new \RuntimeException( 'reminder_hold_unconfirmed' );
			}
			$phase = 'pending_snapshot';
			// A finite snapshot avoids AS's cancel-until-empty loop on a failed write.
			$actions = $this->pending_reminder_actions( $job_id, -1 );
			foreach ( $actions as $action ) {
				\ActionScheduler::store()->cancel_action( (int) $action );
			}
			$phase = 'pending_readback';
			if ( array() !== $this->pending_reminder_actions( $job_id, 1 ) ) {
				throw new \RuntimeException( 'reminder_pending_action_unconfirmed' );
			}
		} catch ( \Throwable $error ) {
			// Fixed bounded diagnostic only. Never copy DB/provider errors or the body.
			wc_get_logger()->warning( 'Automatic review reminder retained; ' . $phase . ' confirmation failed.', array( 'source' => self::LOG_SOURCE ) );
		}
	}

	/**
	 * Read native AS IDs without treating a failed SELECT as confirmed absence.
	 *
	 * @param int $job_id Original reminder job.
	 * @param int $limit Native AS page size, -1 for the finite snapshot.
	 * @return array<mixed> Native action IDs.
	 * @throws \RuntimeException When the native read did not complete.
	 */
	private function pending_reminder_actions( int $job_id, int $limit ): array {
		global $wpdb;
		$wpdb->flush();
		$actions = as_get_scheduled_actions(
			array(
				'hook'     => self::HOOK,
				'args'     => array( $job_id ),
				'group'    => self::GROUP,
				'status'   => 'pending',
				'per_page' => $limit,
			),
			'ids'
		);
		if ( '' !== $wpdb->last_error ) {
			throw new \RuntimeException( 'reminder_pending_read_unconfirmed' );
		}
		return $actions;
	}

	/**
	 * One native delivery, clearing the reusable mailer's authentication on exit.
	 *
	 * @param Message $message Send-side copy, already redirected for tests.
	 */
	private function deliver( Message $message ): bool {
		$this->smtp_attempt         = false;
		$this->transport_message_id = '';
		try {
			return wp_mail( $message->to, $message->subject, $message->body, $message->headers, $message->attachments );
		} catch ( Exception $error ) {
			// phpmailer_init runs outside WordPress's send() catch. Both this
			// path and wp_mail_failed use one secret-free diagnostic (#297).
			$this->error = $this->failure_message( $error->getMessage() );
			return false;
		} finally {
			if ( isset( $GLOBALS['phpmailer'] ) && $GLOBALS['phpmailer'] instanceof PHPMailer ) {
				$this->smtp->reset( $GLOBALS['phpmailer'] );
				if ( null !== $this->previous_customer_mailer ) {
					$mailer              = $GLOBALS['phpmailer'];
					$mailer->SMTPOptions = $this->previous_customer_mailer['options']; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer public API.
					$mailer->From        = $this->previous_customer_mailer['from']; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer public API.
					$mailer->clearReplyTos();
					foreach ( $this->previous_customer_mailer['replies'] as $reply ) {
						$mailer->addReplyTo( $reply[0], $reply[1] );
					}
				}
			}
			$this->previous_customer_mailer = null;
		}
	}

	/**
	 * Schedules an attempt of a queued message.
	 *
	 * @param int $job_id Job id.
	 * @param int $time   Unix time of the attempt.
	 */
	private function schedule( int $job_id, int $time ): void {
		if ( $job_id > 0 ) {
			$this->jobs->reschedule( $job_id, $time );
		}
	}

	/**
	 * ", bcc …" for the log line of a delivery, '' without blind copies.
	 *
	 * @param string[] $headers Header lines, "Name: value".
	 */
	private static function blind_copies( array $headers ): string {
		foreach ( $headers as $line ) {
			if ( 0 === stripos( $line, 'Bcc:' ) ) {
				return ', bcc ' . trim( substr( $line, 4 ) );
			}
		}
		return '';
	}
}

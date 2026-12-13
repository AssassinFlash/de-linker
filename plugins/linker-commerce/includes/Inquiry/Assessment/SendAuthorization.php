<?php
/** Durable content decisions and exact-message grants before either mail budget.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );
namespace Linker\Commerce\Inquiry\Assessment;

use Linker\Commerce\Inquiry\ReceiptLimit;
use Linker\Commerce\Inquiry\Statuses;
use Linker\Commerce\Mail\DeliverySchedule;
use Linker\Commerce\Mail\HoldState;
use Linker\Commerce\Mail\JobStore;
use Linker\Commerce\Mail\Message;
use Linker\Commerce\Mail\NativeAttempt;
use WC_Order;

/** No model string, public flag or mail priority is a sending permission. */
final class SendAuthorization {

	public const MARKER = AssessmentRecord::MARKER;
	/** Native source.
	 *
	 * @param int $id Native source.
	 */
	public static function managed( int $id ): bool {
		$state = AuthorizationStore::read( $id );
		return is_array( $state ) && array() !== $state;
	}

	/** Persisted native source.
	 *
	 * @param WC_Order $order Persisted native source.
	 */
	public static function defer( WC_Order $order ): bool {
		return AssessmentIntake::defer( $order );
	}

	/** Source. Only schedules native durable work.
	 *
	 * @param int $id Source. Only schedules native durable work.
	 */
	public static function recover( int $id ): void {
		$order = CurrentSource::order( $id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$order->read_meta_data( true );
		if ( $order->get_meta( ReviewState::ERASED ) ) {
			return;
		}
		if ( 'complete' === $order->get_meta( AssessmentRecord::PENDING ) ) {
			VerificationSettlement::settle_intake( $order );
			return;
		}
		$state = AuthorizationStore::read( $id );
		if ( ! is_array( $state ) || 'invalidated' === ( $state['status'] ?? '' ) ) {
			return;
		}
		if ( array() === $state ) {
			self::defer( $order );
			return;
		}
		AuthorizedJobs::recover_receipt( $order, $state );
		if ( HoldState::held( $order ) && ! AssessmentIntake::owns_hold( $order ) ) {
			return;
		}
		if ( 'processing' === ( $state['status'] ?? '' ) && (float) ( $state['deadline'] ?? PHP_INT_MAX ) <= microtime( true ) ) {
			AuthorizationStore::edit(
				$id,
				static function ( array &$current ) use ( $order ): void {
					if ( 'processing' === ( $current['status'] ?? '' ) && (float) ( $current['deadline'] ?? PHP_INT_MAX ) <= microtime( true ) ) {
						self::route( $current, $order, SendVerdict::unknown( 'deadline' ) );
					}}
			);
			$state = AuthorizationStore::read( $id );
			if ( ! is_array( $state ) ) {
				return;
			}
		}
		if ( 'approved' === ( $state['status'] ?? '' ) && (int) ( $state['next_at'] ?? 0 ) <= time() ) {
			self::handoff( $id );
			$state = AuthorizationStore::read( $id );
			if ( ! is_array( $state ) ) {
				return;
			}
		}
		if ( 'normal' === ( $state['status'] ?? '' ) ) {
			AuthorizationStore::edit(
				$id,
				static function ( array &$current ) use ( $order ): void {
					if ( 'normal' !== ( $current['status'] ?? '' ) ) {
						return;
					}
					$pending = ReceiptPolicy::awaiting_receipt( $order, $current );
					$store   = new JobStore();
					foreach ( $current['jobs'] ?? array() as $purpose => $entry ) {
						if ( ! empty( $entry['delivered_at'] ) || ( 'receipt' === $purpose && ! empty( $current['team_only'] ) ) ) {
							continue;
						}
						$job    = (int) ( $entry['id'] ?? 0 );
						$loaded = $job > 0 ? $store->load( $job ) : null;
						if ( null !== $loaded && 'private' === get_post_status( $job ) ) {
							if ( 'receipt' === $purpose && empty( $entry['fixed'] ) && ! NativeAttempt::unresolved( $job ) ) {
								$store->fail( $job, $loaded['attempts'], 'Customer receipt requires the fixed acknowledgement.' );
							} elseif ( NativeAttempt::expired( $job ) ) {
								$store->fail( $job, $loaded['attempts'] + 1, 'Orphaned delivery attempt timed out.' );
								\Linker\Commerce\Mail\CapacityHealth::failed();
							} elseif ( $loaded['attempts'] > count( DeliverySchedule::RETRY_DELAYS ) ) {
								$error = $store->error( $job );
								$store->fail( $job, $loaded['attempts'], '' !== $error ? $error : 'Maximum delivery attempts exceeded.' );
							}
						}
						if ( $job < 1 || null === $loaded || JobStore::FAILED_STATUS === get_post_status( $job ) ) {
							if ( 'receipt' === $purpose ) {
								$current['team_only'] = true;
								$order->update_meta_data( ReceiptLimit::SKIPPED_META, 'delivery_unconfirmed' );
								$order->save_meta_data();
								continue;
							}
							$current['status'] = 'manual';
							self::hold( $order, 'authorization_job_unavailable', 'team' );
							$order->save_meta_data();
							return;
						}
						$pending = true;
					}
					if ( ! $pending ) {
						$order->update_meta_data( AssessmentRecord::PENDING, 'complete' );
						$order->save_meta_data();
					}
				},
				true
			);
			$state = AuthorizationStore::read( $id );
			if ( ! is_array( $state ) || 'normal' !== ( $state['status'] ?? '' ) ) {
				return;
			}
			VerificationSettlement::settle_intake( $order );
			foreach ( $state['jobs'] ?? array() as $purpose => $entry ) {
				$job = (int) ( $entry['id'] ?? 0 );
				if ( $job > 0 && empty( $entry['delivered_at'] ) && ( 'receipt' !== $purpose || empty( $state['team_only'] ) ) && 'private' === get_post_status( $job ) && ! \Linker\Commerce\Mail\NativeAttempt::unresolved( $job ) ) {
					as_enqueue_async_action( DeliverySchedule::HOOK, array( $job ), DeliverySchedule::GROUP, true );
				}
			}
			return;
		}
		if ( 'pending' !== ( $state['status'] ?? '' ) ) {
			return;
		}
		AssessmentIntake::schedule( $id, (int) ( $state['next_at'] ?? 0 ) );
	}

	/** Only one native background worker spends on a source at once.
	 *
	 * @param int $id Only one native background worker spends on a source at once.
	 */
	public static function process( int $id ): void {
		if ( ! \Linker\Commerce\Mail\BudgetTransaction::begin() ) {
			return;
		}
		global $wpdb;
		$wpdb->query( 'ROLLBACK' );
		$input   = null;
		$claimed = AuthorizationStore::edit(
			$id,
			static function ( array &$state ) use ( $id, &$input ): void {
				$order = CurrentSource::order( $id );
				if ( ! $order instanceof WC_Order ) {
						return;
				}
				$order->read_meta_data( true );
				if ( ( HoldState::held( $order ) && ! AssessmentIntake::owns_hold( $order ) ) || $order->get_meta( ReviewState::ERASED ) || 'pending' !== ( $state['status'] ?? '' ) || (int) ( $state['next_at'] ?? 0 ) > time() ) {
					return;
				}
				if ( ! self::validate_pending( $order, $state ) ) {
					return;
				}
				$snapshot           = AssessmentRecord::data( $order )['snapshot'];
				$attempt            = (int) ( $state['attempts'] ?? 0 );
				$deadline           = microtime( true ) + AssessmentRecord::WAIT_SECONDS;
				$state['attempts']  = $attempt + 1;
				$state['status']    = 'processing';
				$state['deadline']  = $deadline;
				$state['operation'] = wp_generate_uuid4();
				$input              = array(
					'snapshot'  => $snapshot,
					'deadline'  => $deadline,
					'operation' => $state['operation'],
					'binding'   => array(
						'protocol'        => SendVerdict::POLICY,
						'policy'          => SendVerdict::POLICY,
						'record_id'       => $id,
						'snapshot_sha256' => $state['snapshot_sha256'],
						'purpose'         => 'inquiry_mail',
					),
				);
			}
		);
		if ( ! $claimed || ! is_array( $input ) ) {
			return;
		}
		// The durable attempt is claimed before I/O; a killed worker cannot reset its retry count.
		as_schedule_single_action( (int) ceil( $input['deadline'] ), AssessmentRecord::EXPIRE, array( $id ), DeliverySchedule::GROUP, true );
		$result = ( new Client() )->assess( $input['snapshot'], $input['deadline'], $input['binding'] );
		$saved  = AuthorizationStore::edit(
			$id,
			static function ( array &$state ) use ( $id, $input, $result ): void {
				if ( 'processing' !== ( $state['status'] ?? '' ) || ( $state['operation'] ?? '' ) !== $input['operation'] ) {
					return;
				}
				$order = CurrentSource::order( $id );
				if ( ! $order instanceof WC_Order ) {
					self::invalidate( $state, 'order_unavailable' );
					return;
				}
				$order->read_meta_data( true );
				if ( ! self::validate_pending( $order, $state ) ) {
					return;
				}
				$result = microtime( true ) >= $input['deadline'] ? SendVerdict::unknown( 'deadline' ) : $result;
				self::route( $state, $order, $result );
			},
			true
		);
		if ( ! $saved ) {
			wc_get_logger()->warning( 'Inquiry sending authorization is unavailable; native content remains pending.', array( 'source' => 'linker-inquiry-assessment' ) );
		} else {
			as_unschedule_all_actions( AssessmentRecord::EXPIRE, array( $id ), DeliverySchedule::GROUP );
		}
		self::recover( $id );
	}

	/** Native job records and their permission become visible in the same owned transaction.
	 *
	 * @param int $id Classified native source.
	 */
	private static function handoff( int $id ): void {
		$granted = false;
		$written = AuthorizationStore::edit(
			$id,
			static function ( array &$state ) use ( $id, &$granted ): void {
				if ( 'approved' !== ( $state['status'] ?? '' ) ) {
					return;
				}
				$order = CurrentSource::order( $id );
				if ( ! $order instanceof WC_Order ) {
					self::invalidate( $state, 'order_unavailable' );
					return;
				}
				$order->read_meta_data( true );
				if ( ! self::validate_pending( $order, $state ) ) {
					return;
				}
				if ( ! isset( $state['jobs']['team'] ) && 'disabled' === AuthorizedJobs::capture_job( $order, $state, 'team' ) ) {
					self::invalidate( $state, 'team_notification_disabled' );
					return;
				}
				$state['status'] = 'normal';
				$granted         = ! empty( $state['jobs']['team']['id'] );
			},
			true
		);
		if ( $written && $granted ) {
			/**
			 * The notification consumer must recheck the actual native team grant.
			 *
			 * @since 0.1.0
			 */
			do_action( 'linker_commerce_inquiry_team_authorized', $id );
		}
		if ( ! $written ) {
			// No caller transaction is committed or rolled back; native recovery retains approval.
			AuthorizationStore::edit(
				$id,
				static function ( array &$state ) use ( $id ): void {
					// Discard cached Woo writes from the rolled-back handoff.
					$order = CurrentSource::order( $id );
					if ( 'approved' !== ( $state['status'] ?? '' ) ) {
						return;
					}
					$attempt                   = (int) ( $state['handoff_attempts'] ?? 0 );
					$state['handoff_attempts'] = $attempt + 1;
					$delay                     = DeliverySchedule::RETRY_DELAYS[ $attempt ] ?? null;
					$state['status']           = null === $delay ? 'manual' : 'approved';
					$state['next_at']          = null === $delay ? 0 : time() + $delay;
					if ( null === $delay && $order instanceof WC_Order && ! HoldState::held( $order ) && ! $order->get_meta( ReviewState::ERASED ) ) {
						self::hold( $order, 'authorization_job_unavailable', 'team' );
						$order->save_meta_data();
					}
				},
				true
			);
		}
	}

	/**
	 * Route the stored inquiry after a verdict or an expired assessment.
	 *
	 * @param array<string,mixed> $state Locked delivery state.
	 * @param WC_Order            $order Accepted inquiry.
	 * @param array<string,mixed> $result Classifier response.
	 */
	private static function route( array &$state, WC_Order $order, array $result ): void {
		$decision         = $result['decision'];
		$state['verdict'] = $result;
		self::observation( $order, $result );
		if ( 'malicious' === $decision ) {
			$state['status'] = 'quarantined';
			self::hold( $order, 'content_quarantined' );
		} else {
			if ( AssessmentIntake::owns_hold( $order ) ) {
				$order->delete_meta_data( HoldState::META );
				$order->update_meta_data( AssessmentRecord::PENDING, 'yes' );
			}
			if ( 'unknown' === $decision ) {
				$state['team_only'] = true;
				$order->update_meta_data( ReceiptLimit::SKIPPED_META, 'jev_review' );
			}
			$state['status']   = 'approved';
			$state['producer'] = 'classifier';
			$state['next_at']  = time();
		}
		$order->save_meta_data();
	}

	/**
	 * Preserve the failed decision for staff without creating a new grant or overwriting an existing hold.
	 *
	 * @param array<string,mixed> $state Locked authorization.
	 * @param string              $reason Fixed diagnostic code, no submitted content.
	 */
	private static function invalidate( array &$state, string $reason ): void {
		$state['status']              = 'invalidated';
		$state['invalidation_reason'] = $reason;
		$state['invalidated_at']      = time();
	}

	/**
	 * A classifier response cannot authorize a different source, snapshot or destination.
	 *
	 * @param WC_Order            $order Fresh native inquiry.
	 * @param array<string,mixed> $state Locked authorization.
	 */
	private static function validate_pending( WC_Order $order, array &$state ): bool {
		$snapshot = AssessmentRecord::data( $order )['snapshot'] ?? null;
		$reason   = match ( true ) {
			(bool) $order->get_meta( ReviewState::ERASED ) => 'erased',
			HoldState::held( $order ) && ! AssessmentIntake::owns_hold( $order ) => 'notification_held',
			! is_array( $snapshot ) || AuthorizationBinding::hash( $snapshot ) !== ( $state['snapshot_sha256'] ?? null ) => 'snapshot_changed',
			default => AuthorizationBinding::mismatch( $order, $state ),
		};
		if ( '' === $reason ) {
			return true;
		}
		self::invalidate( $state, $reason );
		return false;
	}

	/** Native canonical structure.
	 *
	 * @param mixed $value Native canonical structure.
	 */
	public static function hash( mixed $value ): string {
		return AuthorizationBinding::hash( $value );
	}

	/** Full arguments and actual attachment contents.
	 *
	 * @param Message $message Full arguments and actual attachment contents.
	 */
	public static function message_hash( Message $message ): string {
		return AuthorizationBinding::message_hash( $message );
	}

	/** Native source.
	 *
	 * @param WC_Order            $order Native source.
	 * @param array<string,mixed> $result Validated response.
	 */
	private static function observation( WC_Order $order, array $result ): void {
		$data  = AssessmentRecord::data( $order );
		$label = match ( $result['decision'] ?? 'unknown' ) {
			'normal'=>'normal', 'malicious'=>'suspected_spam', default=>'uncertain'};
		$data['result']           = array_merge( $result, array( 'label' => $label ) );
		$data['initial_result'] ??= $data['result'];
		$data['completed_at']     = microtime( true );
		$data['elapsed']          = max( 0.0, $data['completed_at'] - (float) ( $data['accepted_at'] ?? $data['completed_at'] ) );
		StructuredMeta::update( $order, AssessmentRecord::META, $data );
		$order->save_meta_data();
	}

	/** Always called before transport selection and every SMTP/PHP budget debit.
	 *
	 * @phpstan-impure
	 * @param Message $message Frozen send arguments.
	 * @param int     $job Native job.
	 */
	public static function allows( Message $message, int $job ): bool {
		return DeliveryPermit::allows( $message, $job );
	}

	/**
	 * A supplemental team notification follows the same live source, review,
	 * routing and hold checks as the approved internal email.
	 *
	 * @param WC_Order $order Fresh native record.
	 */
	public static function team_notice_allowed( WC_Order $order ): bool {
		return DeliveryPermit::team_notice_allowed( $order );
	}

	/** Persist physical success separately from a missing native job.
	 *
	 * @param Message $message Actual sent frozen arguments.
	 * @param int     $job Original durable job.
	 * @param string  $message_id Native Message-ID of this successful transport, or empty.
	 */
	public static function delivered( Message $message, int $job, string $message_id = '' ): bool {
		return DeliveryRecord::delivered( $message, $job, $message_id );
	}

	/** Current native content is part of the staff form's optimistic version.
	 *
	 * @param WC_Order $order Displayed native source.
	 */
	public static function reference( WC_Order $order ): string {
		return AuthorizationBinding::source( $order );
	}

	/** The existing capability/nonce/version checked staff event is not a browser permit.
	 *
	 * @param int    $id Native inquiry.
	 * @param string $operation Saved native audit action.
	 * @param string $label Saved staff decision.
	 */
	public static function reviewed( int $id, string $operation, string $label ): void {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! self::managed( $id ) ) {
			return;
		}
		AuthorizationStore::edit(
			$id,
			static function ( array &$state ) use ( $id, $operation, $label ): void {
				$order = CurrentSource::order( $id );
				if ( ! $order instanceof WC_Order ) {
					return;
				}
				$order->read_meta_data( true );
				$expected = $state['source_sha256'] ?? null;
				if ( 'invalidated' === ( $state['status'] ?? '' ) || $order->get_meta( ReviewState::ERASED ) || ( HoldState::held( $order ) && ! self::policy_hold( $order ) ) || ! is_string( $expected ) || '' === $expected || AuthorizationBinding::source( $order, $expected ) !== $expected ) {
					return;
				}
				$state['review'] = AuthorizationBinding::review( $order );
				if ( 'evidence' === $operation || ( 'normal' === $label && 'jev_review' === $order->get_meta( ReceiptLimit::SKIPPED_META ) && ! HoldState::held( $order ) ) ) {
					return;
				}
				if ( 'withdraw' === $operation ) {
					$state['status']   = 'pending';
					$state['attempts'] = 0;
					$state['next_at']  = time();
				} elseif ( 'normal' === $label ) {
								$state['status'] = 'manual';
				} else {
						$state['status'] = 'suspected_spam' === $label ? 'quarantined' : 'manual';
				}
				if ( in_array( $state['status'], array( 'manual', 'quarantined' ), true ) ) {
					self::hold( $order, 'staff_content_review' );
				} else {
					$order->update_meta_data( AssessmentRecord::PENDING, 'yes' );
				}
				$order->save_meta_data();
			}
		);
		self::recover( $id );
	}

	/** Erasure revokes before deleting queued copies; a late worker cannot resurrect them.
	 *
	 * @param WC_Order $order Native privacy-authorized order.
	 * @throws \RuntimeException On an unconfirmed revocation or content removal.
	 */
	public static function erase( WC_Order $order ): void {
		$id    = $order->get_id();
		$state = AuthorizationStore::read( $id );
		if ( ! is_array( $state ) ) {
			throw new \RuntimeException( 'authorization_erasure_unavailable' );
		}
		$order->read_meta_data( true );
		if ( array() === $state && SendVerdict::POLICY !== $order->get_meta( self::MARKER ) ) {
			return;
		}
		$jobs    = array();
		$revoked = AuthorizationStore::edit(
			$id,
			static function ( array &$state ) use ( &$jobs ): void {
				$jobs = $state['jobs'] ?? array();
				if ( is_array( $state['jobs'] ?? null ) ) {
					foreach ( $state['jobs'] as $purpose => $entry ) {
						if ( is_array( $entry ) ) {
							unset( $entry['witness'] );
							$state['jobs'][ $purpose ] = $entry;
						}
					}
				}
				$state['status']  = 'erased';
				$state['verdict'] = SendVerdict::unknown( 'erased' );
			}
		);
		if ( ! $revoked ) {
			throw new \RuntimeException( 'authorization_erasure_unavailable' );
		}
		foreach ( $jobs as $entry ) {
			$job = (int) ( $entry['id'] ?? 0 );
			if ( $job > 0 ) {
				( new JobStore() )->erase_message( $job ); }
		}
		$order->read_meta_data( true );
		$data = AssessmentRecord::data( $order );
		unset( $data['snapshot'] );
		$data['result']         = Result::unknown( 'erased' );
		$data['initial_result'] = $data['result'];
		StructuredMeta::update( $order, AssessmentRecord::META, $data );
		$order->update_meta_data( AssessmentRecord::PENDING, 'erased' );
		$order->save_meta_data();
	}

	/** Newly managed record.
	 *
	 * @param WC_Order $order Newly managed record.
	 * @param string   $reason Fixed server reason.
	 * @param string   $purpose Notification affected by this hold, or empty for the entire source.
	 */
	private static function hold( WC_Order $order, string $reason, string $purpose = '' ): void {
		$order->update_meta_data(
			HoldState::META,
			array(
				'reason'  => $reason,
				'policy'  => SendVerdict::POLICY,
				'purpose' => $purpose,
				'at'      => time(),
			)
		);
		$order->update_meta_data( AssessmentRecord::PENDING, 'team' === $purpose ? 'yes' : 'held' );
	}

	/** Exact new-pipeline hold, never a historical incident marker.
	 *
	 * @param WC_Order $order Exact new-pipeline hold, never a historical incident marker.
	 */
	private static function policy_hold( WC_Order $order ): bool {
		$hold = $order->get_meta( HoldState::META );
		return AssessmentIntake::owns_hold( $order ) || ( is_array( $hold ) && SendVerdict::POLICY === ( $hold['policy'] ?? '' ) && SendVerdict::POLICY === $order->get_meta( self::MARKER ) );
	}

	/** Release the held team notification or the customer receipt selected in the Woo editor.
	 *
	 * @param WC_Order $order Native source selected by the capability/nonce checked controller.
	 * @param string   $reference Version displayed in the release control.
	 * @return array<string,mixed>|\WP_Error Durable native audit or refusal.
	 */
	public static function release( WC_Order $order, string $reference ): array|\WP_Error {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return new \WP_Error( 'forbidden', __( 'You cannot release this notification.', 'linker-commerce' ) );
		}
		$id      = $order->get_id();
		$result  = new \WP_Error( 'notification_changed', __( 'This notification has changed. Reload the inquiry before trying again.', 'linker-commerce' ) );
		$written = AuthorizationStore::edit(
			$id,
			static function ( array &$state ) use ( $order, $reference, &$result ): void {
				$order->read_meta_data( true );
				if ( ! hash_equals( AuthorizationBinding::hold_reference( $order ), $reference ) || $order->get_meta( ReviewState::ERASED ) ) {
					return;
				}
				$hold          = $order->get_meta( HoldState::META );
				$legacy_review = 'manual' === ( $state['status'] ?? '' ) && is_array( $hold ) && 'assessment_unresolved' === ( $hold['reason'] ?? '' );
				if ( $legacy_review || 'jev_review' === $order->get_meta( ReceiptLimit::SKIPPED_META ) ) {
					if ( 'unknown' !== ( $state['verdict']['decision'] ?? '' ) || SendVerdict::POLICY !== ( $state['policy'] ?? '' ) ) {
						return;
					}
					if ( $legacy_review ) {
						if ( ! $order->has_status( array( Statuses::RECEIVED, Statuses::QUOTATION, 'completed' ) ) || ! empty( $state['jobs']['team'] ) || ! empty( AssessmentRecord::data( $order )['notification_job'] ) || $order->get_meta( HoldState::RELEASED ) || $order->get_meta( ReviewState::OVERRIDE ) ) {
							return;
						}
						// Staff releases the current Woo record to the current team mailbox.
						$state['source_sha256'] = AuthorizationBinding::source( $order );
						$state['routing']       = AuthorizationBinding::routing();
						$state['review']        = AuthorizationBinding::review( $order );
						$state['status']        = 'approved';
						$state['producer']      = 'human_override';
						$state['next_at']       = time();
						$state['team_only']     = true;
						$order->delete_meta_data( HoldState::META );
						if ( empty( $state['jobs']['receipt']['delivered_at'] ) ) {
							$order->update_meta_data( ReceiptLimit::SKIPPED_META, 'jev_review' );
						}
					} else {
						if ( ! ReceiptPolicy::awaiting_staff_receipt( $order ) || ! AuthorizationBinding::current( $order, $state ) || ! in_array( $state['status'] ?? '', array( 'approved', 'normal' ), true ) ) {
							return;
						}
						unset( $state['team_only'] );
						$order->update_meta_data( ReceiptLimit::SKIPPED_META, 'assessment_pending' );
					}
					$result                 = array(
						'at'        => time(),
						'user'      => get_current_user_id(),
						'reference' => $reference,
						'purpose'   => $legacy_review ? 'team' : 'receipt',
					);
					$state['staff_release'] = $result;
					StructuredMeta::update( $order, HoldState::RELEASED, $result );
					$order->update_meta_data( AssessmentRecord::PENDING, 'yes' );
					$order->add_order_note( $legacy_review ? __( 'Notification released for delivery.', 'linker-commerce' ) : __( 'Customer receipt approved for delivery.', 'linker-commerce' ), 0, true );
					$order->save_meta_data();
					return;
				}
				$review     = ReviewState::state( $order );
				$override   = $order->get_meta( ReviewState::OVERRIDE );
				$correction = (int) ( $review['event'] ?? 0 );
				if ( ! is_array( $override ) || 'correct' !== ( $override['operation'] ?? '' ) || 'normal' !== ( $override['label'] ?? '' ) || (int) ( $override['user'] ?? 0 ) < 1 || $correction < 1 || get_comment_meta( $correction, ReviewState::EVENT, true ) !== $override ) {
					return;
				}
				if ( ! in_array( $state['status'] ?? '', array( 'manual', 'quarantined' ), true ) || ! AuthorizationBinding::current( $order, $state ) || ! HoldState::held( $order ) ) {
					return;
				}
				$event = array(
					'at'               => time(),
					'user'             => get_current_user_id(),
					'reference'        => $reference,
					'policy'           => SendVerdict::POLICY,
					'source_sha256'    => $state['source_sha256'],
					'purpose'          => 'team',
					'producer'         => 'human_override',
					'correction_event' => $correction,
				);
				$note  = $order->add_order_note( __( 'Notification released for delivery.', 'linker-commerce' ), 0, true );
				if ( $note < 1 || ! add_comment_meta( $note, HoldState::EVENT, wp_slash( $event ), true ) ) {
					throw new \RuntimeException( 'authorization_release_audit_failed' );
				}
				StructuredMeta::update( $order, HoldState::RELEASED, $event );
				$order->delete_meta_data( HoldState::META );
				$order->update_meta_data( AssessmentRecord::PENDING, 'yes' );
				if ( empty( $state['jobs']['receipt']['delivered_at'] ) ) {
					$order->update_meta_data( ReceiptLimit::SKIPPED_META, 'staff_release_team_only' );
				}
				$order->save_meta_data();
				$order->read_meta_data( true );
				if ( $order->get_meta( HoldState::META ) || $order->get_meta( HoldState::RELEASED ) !== $event ) {
					throw new \RuntimeException( 'authorization_release_unconfirmed' );
				}
				if ( $order->get_meta( \Linker\Commerce\Protection\IntakeStore::META ) ) {
					$released = \Linker\Commerce\Protection\IntakeStore::edit(
						static function ( array &$registry ) use ( $order ): array {
							$request = $order->get_meta( \Linker\Commerce\Protection\BusinessRecord::REQUEST );
							foreach ( $registry['entries'] as $key => $entry ) {
								if ( $order->get_id() === (int) ( $entry['order'] ?? 0 ) || ( $key === $request && in_array( (int) ( $entry['order'] ?? 0 ), array( 0, $order->get_id() ), true ) ) ) {
									unset( $registry['entries'][ $key ] );
								}
							}
							\Linker\Commerce\Protection\IntakeStore::save( $registry );
							return array();
						}
					);
					if ( is_wp_error( $released ) ) {
						throw new \RuntimeException( 'authorization_intake_release_unconfirmed' ); }
				}
				$state['staff_release'] = $event;
				$state['producer']      = 'human_override';
				$state['team_only']     = true;
				$state['status']        = isset( $state['jobs']['team'] ) ? 'normal' : 'approved';
				$state['next_at']       = time();
				$result                 = $event;
			},
			true
		);
		if ( ! $written ) {
			return new \WP_Error( 'notification_busy', __( 'This notification is being processed. Reload the inquiry before trying again.', 'linker-commerce' ) );
		}
		if ( is_array( $result ) ) {
			self::recover( $id );
		}
		return $result;
	}
}

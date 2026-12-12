<?php
/** Durable content decisions and exact-message grants before either mail budget.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );
namespace Linker\Commerce\Inquiry\Assessment;

use Linker\Commerce\Inquiry\Emails\NewInquiryEmail;
use Linker\Commerce\Inquiry\Emails\InquiryReceivedEmail;
use Linker\Commerce\Inquiry\ReceiptLimit;
use Linker\Commerce\Inquiry\Statuses;
use Linker\Commerce\Inquiry\InquiryGateway;
use Linker\Commerce\Mail\NativeAttempt;
use Linker\Commerce\Mail\Message;
use Linker\Commerce\Mail\JobStore;
use Linker\Commerce\Mail\Outbox;
use Linker\Commerce\Mail\NotificationHold;
use Linker\Commerce\Protection\BusinessRecord;
use Linker\Commerce\Protection\IntakeStore;
use WC_Order;
/** No model string, public flag or mail priority is a sending permission. */
final class SendAuthorization {
	public const MARKER = '_linker_inquiry_send_policy';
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
		$order->read_meta_data( true );
		if ( ( NotificationHold::held( $order ) && ! self::owns_hold( $order ) ) || $order->get_meta( Reviews::ERASED ) ) {
			return true;
		}
		Queue::prepare( $order );
		$order->save_meta_data();
		$order->read_meta_data( true );
		$data = Queue::data( $order );
		if ( ! is_array( $data['snapshot'] ?? null ) ) {
			return true;
		}
		$ready = AuthorizationStore::edit(
			$order->get_id(),
			static function ( array &$state ) use ( $order, $data ): void {
				if ( array() !== $state ) {
					return;
				}
				$state = array(
					'policy'          => SendVerdict::POLICY,
					'status'          => 'pending',
					'snapshot_sha256' => self::hash( $data['snapshot'] ),
					'source_sha256'   => self::snapshot_source( $data['snapshot'] ),
					'review'          => self::review( $order ),
					'routing'         => self::routing(),
					'attempts'        => 0,
					'next_at'         => time(),
					'jobs'            => array(),
				);
			}
		);
		if ( $ready ) {
			$id      = $order->get_id();
			$recover = static function () use ( $id ): void {
				self::recover( $id );
			};
			if ( ! \Linker\Commerce\Mail\NativeTransaction::after_commit( $recover ) ) {
				$recover();
			}
			if ( Client::configured() && class_exists( \WP_Async_Request::class ) ) {
				AsyncRunner::enqueue( $id );
			}
		}
		return true;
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
		if ( $order->get_meta( Reviews::ERASED ) ) {
			return;
		}
		if ( 'complete' === $order->get_meta( Queue::PENDING ) ) {
			self::settle_intake( $order );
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
		self::recover_receipt( $order, $state );
		if ( NotificationHold::held( $order ) && ! self::owns_hold( $order ) ) {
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
					$pending = self::awaiting_receipt( $order, $current );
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
							} elseif ( $loaded['attempts'] > count( Outbox::RETRY_DELAYS ) ) {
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
						$order->update_meta_data( Queue::PENDING, 'complete' );
						$order->save_meta_data();
					}
				},
				true
			);
			$state = AuthorizationStore::read( $id );
			if ( ! is_array( $state ) || 'normal' !== ( $state['status'] ?? '' ) ) {
				return;
			}
			self::settle_intake( $order );
			foreach ( $state['jobs'] ?? array() as $purpose => $entry ) {
				$job = (int) ( $entry['id'] ?? 0 );
				if ( $job > 0 && empty( $entry['delivered_at'] ) && ( 'receipt' !== $purpose || empty( $state['team_only'] ) ) && 'private' === get_post_status( $job ) && ! \Linker\Commerce\Mail\NativeAttempt::unresolved( $job ) ) {
					as_enqueue_async_action( Outbox::HOOK, array( $job ), Outbox::GROUP, true );
				}
			}
			return;
		}
		if ( 'pending' !== ( $state['status'] ?? '' ) ) {
			return;
		}
		as_schedule_single_action( max( time(), (int) ( $state['next_at'] ?? 0 ) ), Queue::PROCESS, array( $id ), Outbox::GROUP, true );
	}

	/** Revisit historical or interrupted handoffs, including delivered sources outside the pending queue. */
	public static function recover_intake(): void {
		foreach ( IntakeStore::verification_entries() as $request => $entry ) {
			$order = BusinessRecord::recover( $request, $entry['fingerprint'], $entry['binding'], array( 'outcome' => $entry['order'] ) );
			if ( $order instanceof WC_Order ) {
				self::settle_intake( $order );
			}
		}
	}

	/** Release an exact verification slot only after durable normal authorization.
	 *
	 * @param WC_Order $order Native candidate.
	 */
	private static function settle_intake( WC_Order $order ): void {
		if ( 'verification' !== $order->get_meta( IntakeStore::LANE_META ) || NotificationHold::held( $order ) ) {
			return;
		}
		$id = $order->get_id();
		// The staff release path already takes these locks in this order.
		Lock::run(
			'release-' . $id,
			static function () use ( $id ): void {
				AuthorizationStore::edit(
					$id,
					static function ( array &$state ) use ( $id ): void {
						if ( 'normal' !== ( $state['status'] ?? '' ) || ! isset( $state['jobs']['team'] ) ) {
							return;
						}
						$order = CurrentSource::order( $id );
						if ( ! $order instanceof WC_Order || 'verification' !== $order->get_meta( IntakeStore::LANE_META ) || NotificationHold::held( $order ) || $order->get_meta( Reviews::ERASED ) ) {
							return;
						}
						$queued = false;
						$store  = new JobStore();
						foreach ( $state['jobs'] as $purpose => $entry ) {
							if ( ! empty( $entry['delivered_at'] ) || ( 'receipt' === $purpose && ! empty( $state['team_only'] ) ) ) {
								continue;
							}
							$job = (int) ( $entry['id'] ?? 0 );
							clean_post_cache( $job );
							$loaded = $store->load( $job );
							if ( null === $loaded || 'private' !== get_post_status( $job ) || NotificationHold::inquiry( $job ) !== $id || self::message_hash( $loaded['message'] ) !== ( $entry['hash'] ?? '' ) ) {
								return;
							}
							$queued = true;
						}
						if ( $queued && ! self::current( $order, $state ) ) {
							return;
						}
						if ( is_wp_error( IntakeStore::settle_verification( $order ) ) ) {
							throw new \RuntimeException( 'authorization_intake_settlement_unconfirmed' );
						}
					},
					true
				);
			},
			0,
			true
		);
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
				if ( ( NotificationHold::held( $order ) && ! self::owns_hold( $order ) ) || $order->get_meta( Reviews::ERASED ) || 'pending' !== ( $state['status'] ?? '' ) || (int) ( $state['next_at'] ?? 0 ) > time() ) {
					return;
				}
				if ( ! self::validate_pending( $order, $state ) ) {
					return;
				}
				$snapshot           = Queue::data( $order )['snapshot'];
				$attempt            = (int) ( $state['attempts'] ?? 0 );
				$deadline           = microtime( true ) + Queue::WAIT_SECONDS;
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
		as_schedule_single_action( (int) ceil( $input['deadline'] ), Queue::EXPIRE, array( $id ), Outbox::GROUP, true );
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
			as_unschedule_all_actions( Queue::EXPIRE, array( $id ), Outbox::GROUP );
		}
		self::recover( $id );
	}
	/** Native job records and their permission become visible in the same owned transaction.
	 *
	 * @param int $id Classified native source.
	 */
	private static function handoff( int $id ): void {
		$written = AuthorizationStore::edit(
			$id,
			static function ( array &$state ) use ( $id ): void {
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
				if ( ! isset( $state['jobs']['team'] ) && 'disabled' === self::capture_job( $order, $state, 'team' ) ) {
					self::invalidate( $state, 'team_notification_disabled' );
					return;
				}
				$state['status'] = 'normal';
			},
			true
		);
		if ( $written ) {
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
					$delay                     = Outbox::RETRY_DELAYS[ $attempt ] ?? null;
					$state['status']           = null === $delay ? 'manual' : 'approved';
					$state['next_at']          = null === $delay ? 0 : time() + $delay;
					if ( null === $delay && $order instanceof WC_Order && ! NotificationHold::held( $order ) && ! $order->get_meta( Reviews::ERASED ) ) {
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
			if ( self::owns_hold( $order ) ) {
				$order->delete_meta_data( NotificationHold::META );
				$order->update_meta_data( Queue::PENDING, 'yes' );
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

	/** Only newly prepared native verification holds belong to this pipeline.
	 *
	 * @param WC_Order $order Native inquiry, never an existing incident record.
	 */
	private static function owns_hold( WC_Order $order ): bool {
		$hold = $order->get_meta( NotificationHold::META );
		return SendVerdict::POLICY === $order->get_meta( self::MARKER ) && 'verification' === $order->get_meta( IntakeStore::LANE_META ) && 'verification' === ( $order->get_meta( IntakeStore::META )['lane'] ?? '' ) && is_array( $hold ) && 'verification_review' === ( $hold['reason'] ?? '' ) && empty( Queue::data( $order )['notification_job'] );
	}
	/** Source.
	 *
	 * @param WC_Order            $order Source.
	 * @param array<string,mixed> $state Server decision.
	 */
	private static function current( WC_Order $order, array $state ): bool {
		return '' === self::mismatch( $order, $state );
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
		$snapshot = Queue::data( $order )['snapshot'] ?? null;
		$reason   = match ( true ) {
			(bool) $order->get_meta( Reviews::ERASED ) => 'erased',
			NotificationHold::held( $order ) && ! self::owns_hold( $order ) => 'notification_held',
			! is_array( $snapshot ) || self::hash( $snapshot ) !== ( $state['snapshot_sha256'] ?? null ) => 'snapshot_changed',
			default => self::mismatch( $order, $state ),
		};
		if ( '' === $reason ) {
			return true;
		}
		self::invalidate( $state, $reason );
		return false;
	}

	/**
	 * Return the first failed binding, keeping the same checks at dispatch and classification.
	 *
	 * @param WC_Order            $order Native inquiry.
	 * @param array<string,mixed> $state Stored authorization.
	 */
	private static function mismatch( WC_Order $order, array $state ): string {
		$expected = $state['source_sha256'] ?? null;
		return match ( true ) {
			SendVerdict::POLICY !== ( $state['policy'] ?? '' ) => 'policy_changed',
			! is_string( $expected ) || '' === $expected || self::source( $order, $expected ) !== $expected => 'source_changed',
			self::review( $order ) !== ( $state['review'] ?? '' ) => 'review_changed',
			self::routing() !== ( $state['routing'] ?? '' ) => 'routing_changed',
			default => '',
		};
	}

	/** The old shape can only pass with its original exact digest, never by rebinding changed data.
	 *
	 * @param WC_Order $order Native business facts without unrelated browser history.
	 * @param string   $expected Frozen digest for an existing permission.
	 */
	private static function source( WC_Order $order, string $expected = '' ): string {
		$current = CurrentSource::order( $order->get_id() );
		if ( ! $current instanceof WC_Order ) {
			return '';
		}
		$registration = Queue::data( $current )['snapshot']['account']['registration'] ?? null;
		$legacy       = is_array( $registration ) && array() !== $registration && array_is_list( $registration );
		$hash         = self::snapshot_source( Snapshot::make( $current, array(), false, $legacy ) );
		if ( ! $legacy || '' === $expected || $hash === $expected || ! switch_to_locale( \Linker\Commerce\Inquiry\OrderLocale::of( $current ) ) ) {
			return $hash;
		}
		try {
			return self::snapshot_source( Snapshot::make( $current, array(), false, true ) );
		} finally {
			restore_previous_locale();
		}
	}

	/** Compare exactly the classified business source; unrelated live browser context is excluded.
	 *
	 * @param array<string,mixed> $snapshot Frozen or freshly read native facts.
	 */
	private static function snapshot_source( array $snapshot ): string {
		unset( $snapshot['context'] );
		return self::hash( $snapshot );
	}
	/** Current staff and erasure revision.
	 *
	 * @param WC_Order $order Current staff and erasure revision.
	 */
	private static function review( WC_Order $order ): string {
		return self::hash( array( Reviews::state( $order ), $order->get_meta( Admin::OVERRIDE ), $order->get_meta( Reviews::ERASED ) ) );
	}
	/** Current configuration affects native sender, real recipient and blind-copy route. */
	private static function routing(): string {
		// A long-running provider or SMTP request must observe another process's route edit.
		foreach ( array( \Linker\Commerce\Settings\Options::NOTIFY_TO, \Linker\Commerce\Settings\Options::NOTIFY_BCC, \Linker\Commerce\Settings\Options::NOTIFY_FROM, 'woocommerce_email_from_name', 'woocommerce_email_from_address' ) as $name ) {
			wp_cache_delete( $name, 'options' );
		}
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$options = new \Linker\Commerce\Settings\Options();
		return self::hash( array( $options->notify_to(), $options->notify_bcc(), $options->notify_sender(), get_option( 'woocommerce_email_from_name' ), get_option( 'woocommerce_email_from_address' ) ) );
	}
	/** Native canonical structure.
	 *
	 * @param mixed $value Native canonical structure.
	 */
	public static function hash( mixed $value ): string {
		$json = wp_json_encode( $value );
		return is_string( $json ) ? hash( 'sha256', $json ) : '';
	}
	/** Full arguments and actual attachment contents.
	 *
	 * @param Message $message Full arguments and actual attachment contents.
	 */
	public static function message_hash( Message $message ): string {
		$files = array();
		foreach ( $message->attachments as $path ) {
			if ( ! is_file( $path ) || ! is_readable( $path ) ) {
				return '';
			}
			$digest = hash_file( 'sha256', $path );
			if ( ! is_string( $digest ) ) {
				return '';
			}
			$files[] = array(
				'path'   => $path,
				'sha256' => $digest,
			);
		}
		return self::hash( array( $message->to_array(), $files ) );
	}
	/** Native source.
	 *
	 * @param WC_Order            $order Native source.
	 * @param array<string,mixed> $result Validated response.
	 */
	private static function observation( WC_Order $order, array $result ): void {
		$data  = Queue::data( $order );
		$label = match ( $result['decision'] ?? 'unknown' ) {
			'normal'=>'normal', 'malicious'=>'suspected_spam', default=>'uncertain'};
		$data['result']           = array_merge( $result, array( 'label' => $label ) );
		$data['initial_result'] ??= $data['result'];
		$data['completed_at']     = microtime( true );
		$data['elapsed']          = max( 0.0, $data['completed_at'] - (float) ( $data['accepted_at'] ?? $data['completed_at'] ) );
		StructuredMeta::update( $order, Queue::META, $data );
		$order->save_meta_data();
	}
	/**
	 * Queue one customer acknowledgement after classification or staff approval.
	 *
	 * @param WC_Order            $order Current persisted inquiry.
	 * @param array<string,mixed> $state Existing authorization.
	 */
	private static function recover_receipt( WC_Order $order, array $state ): void {
		$entry = $state['jobs']['receipt'] ?? array();
		if ( ! empty( $entry['delivered_at'] ) || ! self::receipt_source( $order, $state ) ) {
			return;
		}
		$id = $order->get_id();
		if ( ! $entry ) {
			AuthorizationStore::edit(
				$id,
				static function ( array &$current ) use ( $id ): void {
					$order = CurrentSource::order( $id );
					if ( ! $order instanceof WC_Order || isset( $current['jobs']['receipt'] ) || ! self::receipt_source( $order, $current ) ) {
						return;
					}
					$reason = $order->get_meta( ReceiptLimit::SKIPPED_META );
					if ( ! in_array( $reason, array( '', 'assessment_pending', 'review_hold' ), true ) ) {
						return;
					}
					$reason = self::capture_job( $order, $current, 'receipt' );
					$order->update_meta_data( ReceiptLimit::SKIPPED_META, $reason );
					$order->save_meta_data();
				},
				true
			);
			$current = AuthorizationStore::read( $id );
			$entry   = is_array( $current ) ? ( $current['jobs']['receipt'] ?? array() ) : array();
		}
		$job = (int) ( $entry['id'] ?? 0 );
		if ( $job > 0 && ! empty( $entry['fixed'] ) && empty( $entry['delivered_at'] ) && 'private' === get_post_status( $job ) && ! NativeAttempt::unresolved( $job ) && ! as_has_scheduled_action( Outbox::HOOK, array( $job ), Outbox::GROUP ) ) {
			as_enqueue_async_action( Outbox::HOOK, array( $job ), Outbox::GROUP, true );
		}
	}

	/**
	 * Whether a missing receipt handoff still needs the pending-order recovery tick.
	 *
	 * @param WC_Order            $order Saved inquiry.
	 * @param array<string,mixed> $state Current permissions.
	 */
	private static function awaiting_receipt( WC_Order $order, array $state ): bool {
		return empty( $state['jobs']['receipt'] ) && in_array( $order->get_meta( ReceiptLimit::SKIPPED_META ), array( '', 'assessment_pending', 'review_hold' ), true ) && self::receipt_source( $order, $state );
	}

	/** Native intake recorded an acknowledgement that has not reached Outbox.
	 *
	 * @param WC_Order $order Native inquiry.
	 */
	private static function intake_awaits_receipt( WC_Order $order ): bool {
		return SendVerdict::POLICY === $order->get_meta( self::MARKER ) && in_array( $order->get_meta( ReceiptLimit::SKIPPED_META ), array( 'assessment_pending', 'review_hold' ), true );
	}

	/**
	 * Check the accepted native destination and the receipt decision.
	 *
	 * @param WC_Order            $order Fresh native source.
	 * @param array<string,mixed> $state Stored permissions.
	 */
	public static function receipt_source( WC_Order $order, array $state ): bool {
		if ( SendVerdict::POLICY !== ( $state['policy'] ?? '' ) || 'invalidated' === ( $state['status'] ?? '' ) || ! $order->has_status( array( Statuses::RECEIVED, Statuses::QUOTATION, 'completed' ) ) || ! empty( $state['team_only'] ) || $order->get_meta( Reviews::ERASED ) ) {
			return false;
		}
		$receipt_due = ! empty( $state['jobs']['receipt']['fixed'] ) || self::intake_awaits_receipt( $order );
		if ( ! $order->has_status( Statuses::RECEIVED ) && ! $receipt_due ) {
			return false;
		}
		$snapshot = Queue::data( $order )['snapshot'] ?? array();
		if ( ! in_array( $snapshot['submission']['source'] ?? '', array( 'contact', 'inquiry' ), true ) && InquiryGateway::ID !== $order->get_payment_method() ) {
			return false;
		}
		if ( ! is_email( $order->get_billing_email() ) || ( $snapshot['submission']['billing']['email'] ?? '' ) !== $order->get_billing_email() ) {
			return false;
		}
		$original_owner = $snapshot['account']['id'] ?? null;
		if ( $original_owner !== $order->get_customer_id() && ( 0 !== $original_owner || ! \Linker\Commerce\Inquiry\AccountLink::claimed_by_customer( $order ) ) ) {
			return false;
		}
		$hold     = $order->get_meta( NotificationHold::META );
		$approved = 'normal' === ( $state['verdict']['decision'] ?? '' ) || 'receipt' === ( $state['staff_release']['purpose'] ?? '' );
		return $approved && ( ! NotificationHold::held( $order ) || ( is_array( $hold ) && 'team' === ( $hold['purpose'] ?? '' ) && SendVerdict::POLICY === ( $hold['policy'] ?? '' ) ) );
	}

	/** Is the customer acknowledgement waiting for staff on an active business record?
	 *
	 * @param WC_Order $order Current inquiry.
	 */
	public static function awaiting_staff_receipt( WC_Order $order ): bool {
		return 'jev_review' === $order->get_meta( ReceiptLimit::SKIPPED_META )
			&& $order->has_status( array( Statuses::RECEIVED, Statuses::QUOTATION, 'completed' ) )
			&& ! $order->get_meta( Reviews::ERASED )
			&& ! NotificationHold::held( $order );
	}

	/**
	 * Only the independently granted acknowledgement may pass a content-only hold.
	 *
	 * @param WC_Order $order Fresh native source with a hold.
	 * @param int      $job Original job.
	 */
	public static function held_receipt_allowed( WC_Order $order, int $job ): bool {
		$state = AuthorizationStore::read( $order->get_id() );
		if ( ! is_array( $state ) ) {
			return false;
		}
		$entry = $state['jobs']['receipt'] ?? array();
		return ! empty( $entry['fixed'] ) && ( $entry['id'] ?? 0 ) === $job && empty( $entry['delivered_at'] ) && self::receipt_source( $order, $state );
	}

	/**
	 * Freeze one native Woo email and register its original Outbox job.
	 *
	 * @param WC_Order            $order Received inquiry.
	 * @param array<string,mixed> $state Locked authorizations.
	 * @param string              $purpose Team or receipt.
	 * @return string Empty for a queued message, otherwise the omission reason.
	 * @throws \RuntimeException When the immutable handoff cannot be confirmed.
	 */
	private static function capture_job( WC_Order $order, array &$state, string $purpose ): string {
		$class = 'team' === $purpose ? NewInquiryEmail::class : InquiryReceivedEmail::class;
		$email = WC()->mailer()->get_emails()[ $class ] ?? null;
		if ( ! $email instanceof NewInquiryEmail && ! $email instanceof InquiryReceivedEmail ) {
			throw new \RuntimeException( 'authorization_email_unavailable' );
		}
		$captured = $email->capture( $order );
		if ( null === $captured ) {
			return 'disabled';
		}
		$is_receipt = 'receipt' === $purpose;
		if ( $is_receipt ) {
			$reason = ReceiptLimit::reason( $order, false );
			if ( 'unavailable' === $reason ) {
				throw new \RuntimeException( 'receipt_allowance_unavailable' );
			}
			if ( '' !== $reason ) {
				return $reason;
			}
		}
		// The personal order link goes only to the destination whose allowance we reserved.
		$headers = $is_receipt ? array_values( array_filter( $captured->headers, static fn ( string $header ): bool => 1 === preg_match( '/^(From|Content-Type|Reply-To):/i', $header ) ) ) : $captured->headers;
		$message = new Message(
			$is_receipt ? array( $order->get_billing_email() ) : $captured->to,
			$captured->subject,
			$captured->body,
			$headers,
			$is_receipt ? array() : $captured->attachments,
			false,
			Message::STANDARD,
			array(
				'kind'    => 'inquiry',
				'record'  => $order->get_id(),
				'purpose' => $purpose,
			)
		);
		$hash    = self::message_hash( $message );
		if ( '' === $hash ) {
			throw new \RuntimeException( 'authorization_message_unavailable' );
		}
		$job    = ( new JobStore() )->create( $message, $order->get_id() );
		$stored = $job > 0 ? ( new JobStore() )->load( $job ) : null;
		if ( null === $stored || $stored['message']->to_array() !== $message->to_array() ) {
			throw new \RuntimeException( 'authorization_job_unconfirmed' );
		}
		$state['jobs'][ $purpose ] = array(
			'id'   => $job,
			'hash' => $hash,
		);
		if ( $is_receipt ) {
			$state['jobs'][ $purpose ]['fixed']      = true;
			$state['jobs'][ $purpose ]['budget_due'] = true;
		}
		return '';
	}
	/** Always called before transport selection and every SMTP/PHP budget debit.
	 *
	 * @phpstan-impure
	 * @param Message $message Frozen send arguments.
	 * @param int     $job Native job.
	 */
	public static function allows( Message $message, int $job ): bool {
		if ( $job > 0 ) {
			clean_post_cache( $job );
			$stored = ( new JobStore() )->load( $job );
			if ( null === $stored || $stored['message']->to_array() !== $message->to_array() ) {
				return false;
			}
		}
		$origin = $message->origin;
		// A bound content job cannot turn itself into a security transaction by editing JSON.
		if ( $job > 0 && NotificationHold::inquiry( $job ) > 0 && 'inquiry' !== ( $origin['kind'] ?? '' ) ) {
			return false;
		}
		if ( $job > 0 && get_post_meta( $job, ConversationAuthorization::SOURCE, true ) && 'conversation' !== ( $origin['kind'] ?? '' ) ) {
			return false;
		}
		if ( 'conversation' === ( $origin['kind'] ?? '' ) ) {
			return ConversationAuthorization::allows( $message, $job );
		}
		if ( 'transaction' === ( $origin['kind'] ?? '' ) || 'security' === ( $origin['kind'] ?? '' ) ) {
			return \Linker\Commerce\Mail\NativeOrigin::valid( $message );
		}
		if ( 'inquiry' !== ( $origin['kind'] ?? '' ) || $job < 1 ) {
			return false;
		}
		$id      = $origin['record'] ?? 0;
		$purpose = $origin['purpose'] ?? '';
		if ( ! is_int( $id ) || $id < 1 || ! in_array( $purpose, array( 'team', 'receipt' ), true ) || NotificationHold::inquiry( $job ) !== $id ) {
			return false;
		}
		$order = CurrentSource::order( $id );
		if ( ! $order instanceof WC_Order ) {
			return false;
		}
		$order->read_meta_data( true );
		$state = AuthorizationStore::read( $id );
		$entry = is_array( $state ) ? ( $state['jobs'][ $purpose ] ?? array() ) : array();
		$hash  = self::message_hash( $message );
		if ( ! is_array( $state ) || ( $entry['id'] ?? 0 ) !== $job || ! empty( $entry['delivered_at'] ) || '' === $hash || ( $entry['hash'] ?? '' ) !== $hash ) {
			return false;
		}
		if ( 'receipt' === $purpose ) {
			return ! empty( $entry['fixed'] ) && self::receipt_source( $order, $state ) && array( $order->get_billing_email() ) === $message->to;
		}
		return ! NotificationHold::held( $order ) && ! $order->get_meta( Reviews::ERASED ) && 'normal' === ( $state['status'] ?? '' ) && self::current( $order, $state );
	}
	/**
	 * A supplemental team notification follows the same live source, review,
	 * routing and hold checks as the approved internal email.
	 *
	 * @param WC_Order $order Fresh native record.
	 */
	public static function team_notice_allowed( WC_Order $order ): bool {
		$state = AuthorizationStore::read( $order->get_id() );
		return is_array( $state ) && 'normal' === ( $state['status'] ?? '' ) && ! empty( $state['jobs']['team']['id'] )
			&& ! NotificationHold::held( $order ) && ! $order->get_meta( Reviews::ERASED ) && self::current( $order, $state );
	}

	/**
	 * Commit the original receipt's public allowance only when Outbox has a transport slot.
	 *
	 * @param Message $message Original frozen message.
	 * @param int     $job Original job.
	 * @return string Empty to send, 'unavailable' to retry, or a final refusal.
	 */
	public static function charge_receipt( Message $message, int $job ): string {
		if ( 'inquiry' !== ( $message->origin['kind'] ?? '' ) || 'receipt' !== ( $message->origin['purpose'] ?? '' ) ) {
			return '';
		}
		$id     = (int) $message->origin['record'];
		$reason = 'revoked';
		$saved  = AuthorizationStore::edit(
			$id,
			static function ( array &$state ) use ( $id, $message, $job, &$reason ): void {
				if ( ! self::allows( $message, $job ) ) {
					return;
				}
				if ( empty( $state['jobs']['receipt']['budget_due'] ) ) {
					$reason = '';
					return;
				}
				$order  = CurrentSource::order( $id );
				$reason = $order instanceof WC_Order ? ReceiptLimit::reason( $order, true ) : 'unavailable';
				if ( 'unavailable' === $reason ) {
					throw new \RuntimeException( 'receipt_allowance_unavailable' );
				}
				if ( '' === $reason ) {
					unset( $state['jobs']['receipt']['budget_due'] );
				} elseif ( $order instanceof WC_Order && in_array( $reason, array( 'target_cap', 'daily_cap' ), true ) ) {
					$state['team_only'] = true;
					$order->update_meta_data( ReceiptLimit::SKIPPED_META, $reason );
					$order->save_meta_data();
				}
			},
			true
		);
		return $saved ? $reason : 'unavailable';
	}

	/** Persist physical success separately from a missing native job.
	 *
	 * @param Message $message Actual sent frozen arguments.
	 * @param int     $job Original durable job.
	 * @param string  $message_id Native Message-ID of this successful transport, or empty.
	 */
	public static function delivered( Message $message, int $job, string $message_id = '' ): void {
		if ( 'conversation' === ( $message->origin['kind'] ?? '' ) ) {
			AuthorizationStore::edit(
				'conversation-' . $job,
				static function ( array &$state ) use ( $message ): void {
					if ( 'normal' === ( $state['status'] ?? '' ) && ( $state['message_sha256'] ?? '' ) === self::message_hash( $message ) ) {
						$state['status']       = 'delivered';
						$state['delivered_at'] = time();
					} }
			);
			return;
		}
		if ( 'inquiry' !== ( $message->origin['kind'] ?? '' ) ) {
			return;
		}
		$id      = (int) ( $message->origin['record'] ?? 0 );
		$purpose = $message->origin['purpose'] ?? '';
		$done    = false;
		AuthorizationStore::edit(
			$id,
			static function ( array &$state ) use ( $message, $purpose, $job, $id, $message_id, &$done ): void {
				self::record_transport( $state, $message, $purpose, $job, $id, $message_id );
				if ( 'normal' !== ( $state['status'] ?? '' ) || empty( $state['jobs'] ) ) {
					return;
				}
				foreach ( $state['jobs'] as $key => $entry ) {
					if ( 'receipt' === $key && ! empty( $state['team_only'] ) ) {
						continue;
					}
					if ( empty( $entry['delivered_at'] ) ) {
						return;
					}
				}
				$order = CurrentSource::order( $id );
				$done  = $order instanceof WC_Order && ! self::awaiting_receipt( $order, $state );
			}
		);
		if ( $done ) {
			$order = CurrentSource::order( $id );
			if ( $order instanceof WC_Order && 'complete' !== $order->get_meta( Queue::PENDING ) ) {
				$order->update_meta_data( Queue::PENDING, 'complete' );
				$order->save_meta_data();
			}
		}
	}

	/**
	 * The Message-ID header PHPMailer actually wrote, or empty when it is not one.
	 *
	 * @param string $id Candidate from PHPMailer::getLastMessageID().
	 */
	public static function native_message_id( string $id ): string {
		$id = trim( $id );
		return 1 === preg_match( '/^<[^<>\s]{1,200}@[^<>\s]{1,200}>$/', $id ) ? $id : '';
	}

	/**
	 * Record one successful transport without replacing an earlier witness.
	 *
	 * @param array<string,mixed> $state Authorization row.
	 * @param Message             $message Frozen authorized arguments.
	 * @param string              $purpose Team or receipt purpose.
	 * @param int                 $job Original job.
	 * @param int                 $inquiry Inquiry that owns the job.
	 * @param string              $message_id Native transport ID, possibly empty.
	 */
	private static function record_transport( array &$state, Message $message, string $purpose, int $job, int $inquiry, string $message_id ): void {
		if ( 'erased' === ( $state['status'] ?? '' ) ) {
			return;
		}
		if ( ! in_array( $purpose, array( 'team', 'receipt' ), true ) || $inquiry < 1 || $job < 1 ) {
			return;
		}
		$hash = self::message_hash( $message );
		if ( ( $state['jobs'][ $purpose ]['id'] ?? 0 ) !== $job || '' === $hash || ( $state['jobs'][ $purpose ]['hash'] ?? '' ) !== $hash ) {
			return;
		}
		if ( \Linker\Commerce\Mail\NotificationHold::inquiry( $job ) !== $inquiry ) {
			return;
		}
		// Delivery is already physical. A reused Message-ID must not hide that.
		$state['jobs'][ $purpose ]['delivered_at'] = time();
		$message_id                                = self::native_message_id( $message_id );
		if ( '' === $message_id || is_array( $state['jobs'][ $purpose ]['witness'] ?? null ) ) {
			return;
		}
		foreach ( $state['jobs'] as $other => $entry ) {
			if ( $other !== $purpose && is_array( $entry ) && ( $entry['witness']['message_id'] ?? '' ) === $message_id ) {
				return;
			}
		}
		$state['jobs'][ $purpose ]['witness'] = array(
			'inquiry_id'     => $inquiry,
			'purpose'        => $purpose,
			'at'             => time(),
			'message_sha256' => $hash,
			'message_id'     => $message_id,
		);
	}

	/** Current native content is part of the staff form's optimistic version.
	 *
	 * @param WC_Order $order Displayed native source.
	 */
	public static function reference( WC_Order $order ): string {
		return self::source( $order );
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
				if ( 'invalidated' === ( $state['status'] ?? '' ) || $order->get_meta( Reviews::ERASED ) || ( NotificationHold::held( $order ) && ! self::policy_hold( $order ) ) || ! is_string( $expected ) || '' === $expected || self::source( $order, $expected ) !== $expected ) {
					return;
				}
				$state['review'] = self::review( $order );
				if ( 'evidence' === $operation || ( 'normal' === $label && 'jev_review' === $order->get_meta( ReceiptLimit::SKIPPED_META ) && ! NotificationHold::held( $order ) ) ) {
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
					$order->update_meta_data( Queue::PENDING, 'yes' );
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
		$data = Queue::data( $order );
		unset( $data['snapshot'] );
		$data['result']         = Result::unknown( 'erased' );
		$data['initial_result'] = $data['result'];
		StructuredMeta::update( $order, Queue::META, $data );
		$order->update_meta_data( Queue::PENDING, 'erased' );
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
			NotificationHold::META,
			array(
				'reason'  => $reason,
				'policy'  => SendVerdict::POLICY,
				'purpose' => $purpose,
				'at'      => time(),
			)
		);
		$order->update_meta_data( Queue::PENDING, 'team' === $purpose ? 'yes' : 'held' );
	}

	/** Exact new-pipeline hold, never a historical incident marker.
	 *
	 * @param WC_Order $order Exact new-pipeline hold, never a historical incident marker.
	 */
	private static function policy_hold( WC_Order $order ): bool {
		$hold = $order->get_meta( NotificationHold::META );
		return self::owns_hold( $order ) || ( is_array( $hold ) && SendVerdict::POLICY === ( $hold['policy'] ?? '' ) && SendVerdict::POLICY === $order->get_meta( self::MARKER ) );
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
				if ( ! hash_equals( NotificationHold::reference( $order ), $reference ) || $order->get_meta( Reviews::ERASED ) ) {
					return;
				}
				$hold          = $order->get_meta( NotificationHold::META );
				$legacy_review = 'manual' === ( $state['status'] ?? '' ) && is_array( $hold ) && 'assessment_unresolved' === ( $hold['reason'] ?? '' );
				if ( $legacy_review || 'jev_review' === $order->get_meta( ReceiptLimit::SKIPPED_META ) ) {
					if ( 'unknown' !== ( $state['verdict']['decision'] ?? '' ) || SendVerdict::POLICY !== ( $state['policy'] ?? '' ) ) {
						return;
					}
					if ( $legacy_review ) {
						if ( ! $order->has_status( array( Statuses::RECEIVED, Statuses::QUOTATION, 'completed' ) ) || ! empty( $state['jobs']['team'] ) || ! empty( Queue::data( $order )['notification_job'] ) || $order->get_meta( NotificationHold::RELEASED ) || $order->get_meta( Admin::OVERRIDE ) ) {
							return;
						}
						// Staff releases the current Woo record to the current team mailbox.
						$state['source_sha256'] = self::source( $order );
						$state['routing']       = self::routing();
						$state['review']        = self::review( $order );
						$state['status']        = 'approved';
						$state['producer']      = 'human_override';
						$state['next_at']       = time();
						$state['team_only']     = true;
						$order->delete_meta_data( NotificationHold::META );
						if ( empty( $state['jobs']['receipt']['delivered_at'] ) ) {
							$order->update_meta_data( ReceiptLimit::SKIPPED_META, 'jev_review' );
						}
					} else {
						if ( ! self::awaiting_staff_receipt( $order ) || ! self::current( $order, $state ) || ! in_array( $state['status'] ?? '', array( 'approved', 'normal' ), true ) ) {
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
					StructuredMeta::update( $order, NotificationHold::RELEASED, $result );
					$order->update_meta_data( Queue::PENDING, 'yes' );
					$order->add_order_note( $legacy_review ? __( 'Notification released for delivery.', 'linker-commerce' ) : __( 'Customer receipt approved for delivery.', 'linker-commerce' ), 0, true );
					$order->save_meta_data();
					return;
				}
				$review     = Reviews::state( $order );
				$override   = $order->get_meta( Admin::OVERRIDE );
				$correction = (int) ( $review['event'] ?? 0 );
				if ( ! is_array( $override ) || 'correct' !== ( $override['operation'] ?? '' ) || 'normal' !== ( $override['label'] ?? '' ) || (int) ( $override['user'] ?? 0 ) < 1 || $correction < 1 || get_comment_meta( $correction, Reviews::EVENT, true ) !== $override ) {
					return;
				}
				if ( ! in_array( $state['status'] ?? '', array( 'manual', 'quarantined' ), true ) || ! self::current( $order, $state ) || ! NotificationHold::held( $order ) ) {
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
				if ( $note < 1 || ! add_comment_meta( $note, NotificationHold::EVENT, wp_slash( $event ), true ) ) {
					throw new \RuntimeException( 'authorization_release_audit_failed' );
				}
				StructuredMeta::update( $order, NotificationHold::RELEASED, $event );
				$order->delete_meta_data( NotificationHold::META );
				$order->update_meta_data( Queue::PENDING, 'yes' );
				if ( empty( $state['jobs']['receipt']['delivered_at'] ) ) {
					$order->update_meta_data( ReceiptLimit::SKIPPED_META, 'staff_release_team_only' );
				}
				$order->save_meta_data();
				$order->read_meta_data( true );
				if ( $order->get_meta( NotificationHold::META ) || $order->get_meta( NotificationHold::RELEASED ) !== $event ) {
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

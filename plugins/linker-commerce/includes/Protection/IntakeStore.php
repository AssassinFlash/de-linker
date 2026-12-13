<?php
/**
 * Persistent global review capacity, independent of normal verified admission.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Protection;

use Automattic\WooCommerce\Utilities\OrderUtil;
use Linker\Commerce\Inquiry\Assessment\Lock;
use Linker\Commerce\Inquiry\Assessment\Reviews;
use Linker\Commerce\Inquiry\Statuses;
use Linker\Commerce\Mail\NativeTransaction;
use Linker\Commerce\Mail\NotificationHold;
use WC_Order;
use WP_Error;

/** Native options store only bounded HMAC references; Woo owns all content. */
final class IntakeStore {
	public const META           = '_linker_review_intake';
	public const LANE_META      = '_linker_review_lane';
	public const OPTION         = 'linker_public_review_capacity';
	private const CLOSED_SLOT   = '_linker_closed_review_slot';
	private const MUTEX         = 'intake-capacity';
	private const ROW_LOCK_BUSY = 3572;
	/**
	 * Exact native serialized snapshot for compare-and-write within this edit.
	 *
	 * @var string|null
	 */
	private static ?string $snapshot = null;
	/**
	 * A missing option is a valid initial snapshot only inside a held edit.
	 *
	 * @var bool
	 */
	private static bool $editing = false;
	/**
	 * A nested native consumer joins the same locked snapshot, never a stale copy.
	 *
	 * @var array<string,mixed>|null
	 */
	private static ?array $active = null;
	/** Statuses that conclude review, including the native quotation status. */
	public const INACTIVE_STATUSES = array( 'trash', 'cancelled', 'completed', 'quotation', Statuses::QUOTATION, 'failed' );

	// Initial operating allocation and separate lanes: docs/specs/542-safe-intake.md.
	public const CAPACITY = array(
		'verification' => 128,
		'campaign'     => 3,
		'individual'   => 16,
	);

	/**
	 * Serialize capacity decisions and first native save across DB connections.
	 *
	 * @param callable(array<string,mixed>&):(WC_Order|WP_Error|array<string,mixed>) $work Native work.
	 * @param int                                                                    $wait_seconds Optional bounded native business/mail wait; review stays zero.
	 * @param bool                                                                   $retry_row_lock Retry row contention inside a business first-save budget.
	 * @return WC_Order|WP_Error|array<string,mixed>
	 */
	public static function edit( callable $work, int $wait_seconds = 0, bool $retry_row_lock = false ): WC_Order|WP_Error|array {
		try {
			return \Linker\Commerce\Mail\ConnectionFence::run( static fn (): WC_Order|WP_Error|array => self::edit_native( $work, $wait_seconds, $retry_row_lock ) );
		} catch ( \Throwable $error ) {
			return new WP_Error( 'linker_intake_pending', __( 'The request status could not be confirmed. Your entries are still here. Please check before sending a new request.', 'linker-commerce' ) );
		}
	}

	/**
	 * Hold the same connection policy through lock, native writes and unlock.
	 *
	 * @param callable(array<string,mixed>&):(WC_Order|WP_Error|array<string,mixed>) $work Native work.
	 * @param int                                                                    $wait_seconds Bounded native mutex wait.
	 * @param bool                                                                   $retry_row_lock Retry row contention inside a business first-save budget.
	 * @return WC_Order|WP_Error|array<string,mixed>
	 */
	private static function edit_native( callable $work, int $wait_seconds, bool $retry_row_lock ): WC_Order|WP_Error|array {
		if ( self::$editing && null !== self::$active ) {
			return $work( self::$active );
		}
		$deadline = microtime( true ) + $wait_seconds;
		$attempt  = 0;
		do {
			$result = new WP_Error( 'linker_intake_busy', __( 'The request status could not be confirmed. Your entries are still here. Please check before sending a new request.', 'linker-commerce' ) );
			$retry  = false;
			$wait   = 0 === $attempt ? $wait_seconds : (int) floor( $deadline - microtime( true ) );
			$locked = Lock::run(
				self::MUTEX,
				static function () use ( $work, &$result, &$retry ): void {
					$previous = self::$snapshot;
					$editing  = self::$editing;
					try {
						try {
							$raw = self::read();
						} catch ( \RuntimeException $error ) {
							if ( self::ROW_LOCK_BUSY === $error->getCode() ) {
								$retry = true;
								return;
							}
							throw $error;
						}
						$state = null === $raw ? array(
							'entries'        => array(),
							'campaign_count' => 0,
						) : maybe_unserialize( $raw );
						if ( ! is_array( $state ) || ! is_array( $state['entries'] ?? null ) || count( $state['entries'] ) > array_sum( self::CAPACITY ) ) {
							return;
						}
						self::$snapshot = $raw;
						self::$editing  = true;
						self::$active   =& $state;
						$result         = $work( $state );
					} catch ( \Throwable $error ) {
						// This mutex wrapper owns no transaction. Native consumers roll
						// back only their own transaction/savepoint before propagating.
						$result = self::pending();
					} finally {
						self::$snapshot = $previous;
						self::$editing  = $editing;
						self::$active   = null;
						self::clear_cache();
					}
				},
				max( 0, min( 1, $wait ) )
			);
			// Another waiting writer may acquire the mutex between a row conflict and our next attempt.
			if ( ! $locked && $attempt > 0 ) {
				$retry = true;
			}
			if ( ! $retry || ! $retry_row_lock ) {
				return $result;
			}
			if ( microtime( true ) >= $deadline ) {
				return self::pending();
			}
			// Release the named mutex while the transaction owner reaches its
			// final bind. Holding it here would invert the two lock owners.
			usleep( 10000 );
			++$attempt;
		} while ( true );
	}

	/**
	 * Verify the durable native option before allowing side effects.
	 *
	 * @param array<string,mixed> $state Bounded private registry.
	 * @throws \RuntimeException Storage/readback failure.
	 */
	public static function save( array $state ): void {
		global $wpdb;
		$encoded = maybe_serialize( $state );
		if ( ! self::$editing ) {
			throw new \RuntimeException( 'intake_capacity_unlocked_write' );
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The native serialized option needs a cache-free CAS under the connection-owned capacity mutex.
		if ( null === self::$snapshot ) {
			$written = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) SELECT %s, %s, 'off' WHERE IS_USED_LOCK(%s) = CONNECTION_ID()", self::OPTION, $encoded, self::lock_name() ) );
		} else {
			$written = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s, autoload = 'off' WHERE option_name = %s AND BINARY option_value = BINARY %s AND IS_USED_LOCK(%s) = CONNECTION_ID()", $encoded, self::OPTION, self::$snapshot, self::lock_name() ) );
		}
		// phpcs:enable
		if ( false === $written || ( self::$snapshot !== $encoded && 1 !== $written ) || self::read() !== $encoded ) {
			throw new \RuntimeException( 'intake_capacity_readback_failed' );
		}
		self::$snapshot = $encoded;
		self::clear_cache();
	}

	/**
	 * Read the authoritative option and connection ownership in one DB statement.
	 * Neither a stale positive cache nor WordPress's notoptions cache is consulted.
	 *
	 * @throws \RuntimeException Missing lock or database failure.
	 */
	private static function read(): ?string {
		global $wpdb;
		// NOWAIT also handles a prior owner whose outer transaction has not yet
		// committed after its connection mutex was released. CAS alone is safe
		// against excess, but would otherwise wait for the DB's long row timeout.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Native option snapshot and mutex ownership must come from the same DB connection, without an object cache.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT (SELECT option_value FROM {$wpdb->options} WHERE option_name = %s FOR UPDATE NOWAIT) AS value, IS_USED_LOCK(%s) = CONNECTION_ID() AS owned", self::OPTION, self::lock_name() ), ARRAY_A );
		if ( ! is_array( $row ) || '1' !== (string) ( $row['owned'] ?? '' ) || '' !== $wpdb->last_error || ( null !== $row['value'] && ! is_string( $row['value'] ) ) ) {
			$handle = $wpdb->__get( 'dbh' );
			$errno  = $handle instanceof \mysqli ? (int) $handle->errno : 0;
			$error  = strtolower( $wpdb->last_error );
			if ( self::ROW_LOCK_BUSY === $errno || str_contains( $error, 'lock wait timeout' ) || str_contains( $error, 'could not be acquired immediately' ) ) {
				throw new \RuntimeException( 'intake_capacity_row_busy', self::ROW_LOCK_BUSY ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal control-flow code, never printed.
			}
			throw new \RuntimeException( 'intake_capacity_read_failed' );
		}
		return $row['value'];
	}

	/** One customer-visible generic failure; diagnostics stay in native logs. */
	private static function pending(): WP_Error {
		return new WP_Error( 'linker_intake_pending', __( 'The request status could not be confirmed. Your entries are still here. Please check before sending a new request.', 'linker-commerce' ) );
	}

	/** The existing Lock namespace is database/prefix/key scoped. */
	private static function lock_name(): string {
		global $wpdb;
		$database = isset( $wpdb->dbname ) && is_string( $wpdb->dbname ) ? $wpdb->dbname : ( defined( 'DB_NAME' ) ? (string) constant( 'DB_NAME' ) : '' );
		return 'linker-assessment-' . md5( $database . '/' . $wpdb->prefix . '/' . self::MUTEX );
	}

	/** Native option consumers must not retain a pre-initialization negative cache. */
	private static function clear_cache(): void {
		wp_cache_delete( self::OPTION, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
	}

	/**
	 * Reconcile the bound slots of an order after a native change.
	 *
	 * @param int $order_id Native order ID.
	 */
	public static function release_order( int $order_id ): void {
		self::prune_inactive_entries( $order_id );
	}

	/**
	 * Release closed slots and restore the original registration when a held inquiry is reopened.
	 *
	 * @param int|null $order_id Limit an order hook to its own entries. Hourly maintenance checks them all.
	 * @return int|WP_Error Number of released slots, or a storage failure.
	 */
	public static function prune_inactive_entries( ?int $order_id = null ): int|WP_Error {
		$result = self::edit(
			static function ( array &$state ) use ( $order_id ): array {
				$bound  = array_filter( $state['entries'], static fn ( array $entry ): bool => (int) $entry['order'] > 0 && ( null === $order_id || $order_id === (int) $entry['order'] ) );
				$closed = self::closed_slots( $order_id );
				$ids    = array_unique( array_merge( array_column( $bound, 'order' ), array_keys( $closed ) ) );
				if ( ! $ids ) {
					return array( 'released' => 0 );
				}
				$statuses = self::order_statuses( $ids );
				$next     = $state;
				$updates  = array();
				$released = 0;
				foreach ( $bound as $request => $entry ) {
					$id = (int) $entry['order'];
					if ( isset( $statuses[ $id ] ) ) {
						if ( ! in_array( $statuses[ $id ], self::INACTIVE_STATUSES, true ) ) {
							continue;
						}
						$order = new WC_Order( $id );
						$order->read_meta_data( true );
						if ( empty( $entry['erased'] ) && $order->get_meta( self::META ) && NotificationHold::held( $order ) ) {
							$updates[] = array(
								$order,
								array(
									'request' => $request,
									'entry'   => $entry,
								),
							);
						}
					}
					unset( $next['entries'][ $request ] );
					++$released;
				}
				foreach ( $closed as $id => $slot ) {
					$order = new WC_Order( $id );
					$order->read_meta_data( true );
					if ( isset( $statuses[ $id ] ) && $order->get_meta( self::META ) && NotificationHold::held( $order ) ) {
						if ( in_array( $statuses[ $id ], self::INACTIVE_STATUSES, true ) ) {
							continue;
						}
						if ( isset( $next['entries'][ $slot['request'] ] ) ) {
							throw new \RuntimeException( 'intake_closed_slot_already_bound' );
						}
						$next['entries'][ $slot['request'] ] = $slot['entry'];
					}
					$updates[] = array( $order, null );
				}
				if ( $released || $updates ) {
					$transaction = new NativeTransaction();
					try {
						foreach ( $updates as list( $order, $slot ) ) {
							self::set_closed_slot( $order, $slot );
						}
						self::save( $next );
						$transaction->commit();
						$state = $next;
					} catch ( \Throwable $error ) {
						$transaction->rollback();
						throw $error;
					}
				}
				return array( 'released' => $released );
			}
		);
		return is_array( $result ) ? $result['released'] : ( $result instanceof WP_Error ? $result : self::pending() );
	}

	/**
	 * The original bound registrations kept only on closed, held orders.
	 *
	 * @param int|null $order_id Limit a native order hook to one registration.
	 * @return array<int,array{request:string,entry:array<string,mixed>}>
	 * @throws \RuntimeException Failed private registry read.
	 */
	private static function closed_slots( ?int $order_id = null ): array {
		global $wpdb;
		$hpos   = OrderUtil::custom_orders_table_usage_is_enabled();
		$id_key = $hpos ? 'order_id' : 'post_id';
		$table  = $hpos ? $wpdb->prefix . 'wc_orders_meta' : $wpdb->postmeta;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Locate this private order meta in the active Woo store while holding the capacity mutex.
		$sql = $wpdb->prepare( 'SELECT %i AS id, meta_value FROM %i WHERE meta_key = %s', $id_key, $table, self::CLOSED_SLOT );
		if ( null !== $order_id ) {
			$sql .= $wpdb->prepare( ' AND %i = %d', $id_key, $order_id );
		}
		$rows = $wpdb->get_results( $sql, ARRAY_A );
		// phpcs:enable
		if ( ! is_array( $rows ) || '' !== $wpdb->last_error ) {
			throw new \RuntimeException( 'intake_closed_slots_unreadable' );
		}
		return array_map( 'maybe_unserialize', array_column( $rows, 'meta_value', 'id' ) );
	}

	/**
	 * Move the private registration with the native order and confirm the write.
	 *
	 * @param WC_Order                 $order Native review order.
	 * @param array<string,mixed>|null $slot Original registration, or null once reopened or erased.
	 * @throws \RuntimeException Woo did not persist the registration.
	 */
	private static function set_closed_slot( WC_Order $order, ?array $slot ): void {
		if ( null === $slot ) {
			$order->delete_meta_data( self::CLOSED_SLOT );
		} else {
			$order->update_meta_data( self::CLOSED_SLOT, $slot );
		}
		$order->save_meta_data();
		$order->read_meta_data( true );
		if ( $order->get_meta( self::CLOSED_SLOT ) !== ( $slot ?? '' ) ) {
			throw new \RuntimeException( 'intake_closed_slot_readback_failed' );
		}
	}

	/**
	 * Read status and erasure in one native query while holding the admission mutex.
	 *
	 * @param array<int,int> $ids Bound or closed order IDs.
	 * @return array<int,string> Native statuses, excluding missing and erased orders.
	 * @throws \RuntimeException A failed read cannot establish that an order was deleted.
	 */
	private static function order_statuses( array $ids ): array {
		global $wpdb;
		$hpos   = OrderUtil::custom_orders_table_usage_is_enabled();
		$id_key = $hpos ? 'id' : 'ID';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- One authoritative read for the bounded registry. Only the number of integer placeholders varies.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT o.%i AS id, o.%i AS status,
				 EXISTS (SELECT 1 FROM %i m WHERE m.%i = o.%i AND m.meta_key IN (%s, %s) AND m.meta_value <> '') AS erased
				 FROM %i o WHERE o.%i IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')',
				array_merge(
					array( $id_key, $hpos ? 'status' : 'post_status', $hpos ? $wpdb->prefix . 'wc_orders_meta' : $wpdb->postmeta, $hpos ? 'order_id' : 'post_id', $id_key, BusinessRecord::ERASED, Reviews::ERASED, $hpos ? $wpdb->prefix . 'wc_orders' : $wpdb->posts, $id_key ),
					array_values( $ids )
				)
			),
			ARRAY_A
		);
		// phpcs:enable
		if ( ! is_array( $rows ) || '' !== $wpdb->last_error ) {
			throw new \RuntimeException( 'intake_order_status_unreadable' );
		}
		$statuses = array();
		foreach ( $rows as $row ) {
			if ( ! $row['erased'] ) {
				$statuses[ (int) $row['id'] ] = str_starts_with( $row['status'], 'wc-' ) ? substr( $row['status'], 3 ) : $row['status'];
			}
		}
		return $statuses;
	}

	/** A bounded snapshot for reconciliation outside the capacity mutex.
	 *
	 * @return array<string,array{lane:string,action:string,order:int,fingerprint:string,binding:string,at:int}>
	 */
	public static function verification_entries(): array {
		$entries = self::edit(
			static fn ( array &$state ): array => array_filter( $state['entries'], static fn ( array $entry ): bool => 'verification' === $entry['lane'] && empty( $entry['erased'] ) )
		);
		return is_array( $entries ) ? $entries : array();
	}

	/** Remove only the exact resolved verification slot; keep the native order and request receipt.
	 *
	 * @param WC_Order $order Native source whose current notification handoff has been verified under its record lock.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function settle_verification( WC_Order $order ): array|WP_Error {
		$id     = $order->get_id();
		$result = self::edit(
			static function ( array &$state ) use ( $order, $id ): array|WP_Error {
				global $wpdb;
				$request = (string) $order->get_meta( BusinessRecord::REQUEST );
				$entry   = $state['entries'][ $request ] ?? null;
				if ( ! is_array( $entry ) || 'verification' !== $entry['lane'] || ! empty( $entry['erased'] ) || ! in_array( (int) $entry['order'], array( 0, $id ), true ) || ! BusinessRecord::recover( $request, $entry['fingerprint'], $entry['binding'], array( 'outcome' => $id ) ) instanceof WC_Order ) {
					return array();
				}
				// A fast authorization worker can finish before the original submission binds its slot.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The existing native writer mutex must be checked on this connection under intake capacity.
				if ( 0 === (int) $entry['order'] && '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT IS_FREE_LOCK(%s)', Lock::name( 'intake-write-' . $request ) ) ) ) {
					return array();
				}
				$receipt = ( new Ledger() )->complete( $request, $entry['fingerprint'], $id );
				if ( $receipt instanceof WP_Error ) {
					// Historical completed sources may outlive the existing UUID receipt window.
					if ( 'linker_admission_unknown_receipt' !== $receipt->get_error_code() || $entry['at'] + Ledger::RECEIPT_SECONDS > time() ) {
						return $receipt;
					}
				} elseif ( $id !== $receipt['outcome'] || $entry['action'] !== $receipt['purpose'] || $entry['binding'] !== $receipt['binding'] ) {
					return self::pending();
				}
				unset( $state['entries'][ $request ] );
				self::save( $state );
				return array();
			}
		);
		return is_array( $result ) || $result instanceof WP_Error ? $result : self::pending();
	}

	/**
	 * Native erasure removes active and closed review registrations.
	 *
	 * @throws \RuntimeException Busy storage makes erasure retryable.
	 *
	 * @param WC_Order $order Anonymized native order.
	 */
	public static function forget( WC_Order $order ): void {
		$done = Lock::run(
			'release-' . $order->get_id(),
			static function () use ( $order ): void {
				// Same order as staff release: record mutex, then capacity mutex.
				$result = self::edit(
					static function ( array &$state ) use ( $order ): array {
						$order->read_meta_data( true );
						$request = $order->get_meta( BusinessRecord::REQUEST );
						if ( \Linker\Commerce\Mail\ConnectionFence::transaction_active() ) {
							throw new \RuntimeException( 'intake_erasure_transaction_unavailable' );
						}
						$transaction = new \Linker\Commerce\Mail\NativeTransaction();
						try {
							$order->update_meta_data( \Linker\Commerce\Inquiry\Assessment\Reviews::ERASED, 'yes' );
							$order->delete_meta_data( IntakeStore::META );
							$order->delete_meta_data( IntakeStore::LANE_META );
							$order->delete_meta_data( self::CLOSED_SLOT );
							$order->save_meta_data();
							$order->read_meta_data( true );
							if ( 'yes' !== $order->get_meta( \Linker\Commerce\Inquiry\Assessment\Reviews::ERASED ) || $order->get_meta( IntakeStore::META ) || $order->get_meta( IntakeStore::LANE_META ) || $order->get_meta( self::CLOSED_SLOT ) ) {
								throw new \RuntimeException( 'intake_erasure_readback_failed' );
							}
							foreach ( $state['entries'] as $id => $entry ) {
								if ( $order->get_id() === (int) ( $entry['order'] ?? 0 ) || $id === $request ) {
									unset( $state['entries'][ $id ] );
								}
							}
							self::save( $state );
							// Native erasure continues outside these locks. Its durable
							// tombstone already prevents any later notification capture.
							$transaction->commit();
							return array();
						} catch ( \Throwable $error ) {
							$transaction->rollback();
							throw $error;
						}
					}
				);
				if ( is_wp_error( $result ) ) {
					throw new \RuntimeException( 'intake_erasure_busy' );
				}
			},
			0,
			true
		);
		if ( ! $done ) {
			throw new \RuntimeException( 'intake_erasure_busy' );
		}
	}
	/**
	 * Verified-email privacy includes interrupted reservations with no native ID.
	 * Erasure strips links without refunding unresolved capacity.
	 *
	 * @param string[] $owners Trusted requester HMAC associations.
	 * @param bool     $erase Whether to strip requester associations.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function privacy( array $owners, bool $erase ): array|WP_Error {
		$result = self::edit(
			static function ( array &$state ) use ( $owners, $erase ): array {
				$data = array();
				foreach ( $state['entries'] as $id => $entry ) {
					if ( array() === array_intersect( $owners, $entry['owners'] ?? array() ) ) {
						continue;
					}
					$data[] = array(
						'id'    => $id,
						'lane'  => $entry['lane'],
						'order' => $entry['order'],
						'at'    => $entry['at'],
					);
					if ( $erase ) {
						$state['entries'][ $id ]['owners']      = array();
						$state['entries'][ $id ]['fingerprint'] = '';
						$state['entries'][ $id ]['binding']     = '';
						$state['entries'][ $id ]['erased']      = true;
					}
				}
				if ( $erase && array() !== $data ) {
					self::save( $state );
				}
				foreach ( self::closed_slots() as $order_id => $slot ) {
					$entry = $slot['entry'];
					if ( ! array_intersect( $owners, $entry['owners'] ?? array() ) ) {
						continue;
					}
					$data[] = array(
						'id'    => $slot['request'],
						'lane'  => $entry['lane'],
						'order' => $order_id,
						'at'    => $entry['at'],
					);
					if ( $erase ) {
						self::set_closed_slot( new WC_Order( $order_id ), null );
					}
				}
				return array(
					'data'    => $data,
					'removed' => $erase ? count( $data ) : 0,
				);
			}
		);
		return $result instanceof WP_Error || is_array( $result ) ? $result : new WP_Error( 'intake_privacy_unavailable' );
	}

	/**
	 * No PII or model labels: only actual native inquiries awaiting staff review.
	 * Confirmed campaign samples and unsaved reservations do not create alerts.
	 *
	 * @phpstan-impure
	 *
	 * @return array{count:int,oldest:int,url:string}|WP_Error
	 */
	public static function pending_summary(): array|WP_Error {
		$result = self::edit(
			static function ( array &$state ): array {
				$orders = array();
				$oldest = 0;
				foreach ( $state['entries'] as $id => $entry ) {
					if ( ! in_array( $entry['lane'], array( 'verification', 'individual' ), true ) || ! empty( $entry['erased'] ) ) {
						continue;
					}
					$order_id = (int) $entry['order'];
					$order    = $order_id > 0 ? wc_get_order( $order_id ) : ( ! empty( $entry['fingerprint'] ) && ! empty( $entry['binding'] ) ? BusinessRecord::recover( $id, $entry['fingerprint'], $entry['binding'], array( 'outcome' => 0 ) ) : null );
					if ( ! $order instanceof WC_Order || isset( $orders[ $order->get_id() ] ) ) {
						continue;
					}
					$order->read_meta_data( true );
					if ( ! $order->get_meta( self::META ) || ! \Linker\Commerce\Mail\NotificationHold::held( $order ) || $order->get_meta( \Linker\Commerce\Inquiry\Assessment\Reviews::ERASED ) ) {
						continue;
					}
					$orders[ $order->get_id() ] = true;
					$at                         = (int) $entry['at'];
					$oldest                     = 0 === $oldest ? $at : min( $oldest, $at );
				}
				return array(
					'count'  => count( $orders ),
					'oldest' => $oldest,
					'url'    => admin_url( \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ? 'admin.php?page=wc-orders&linker_intake_review=1' : 'edit.php?post_type=shop_order&linker_intake_review=1' ),
				);
			}
		);
		if ( $result instanceof WP_Error ) {
			return $result;
		}
		if ( ! is_array( $result ) || ! is_int( $result['count'] ?? null ) || ! is_int( $result['oldest'] ?? null ) || ! is_string( $result['url'] ?? null ) ) {
			return new WP_Error( 'intake_summary_unavailable' );
		}
		return array(
			'count'  => $result['count'],
			'oldest' => $result['oldest'],
			'url'    => $result['url'],
		);
	}
}

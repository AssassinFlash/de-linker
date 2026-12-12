<?php
/**
 * Operational selection events. Store no project, session, identity or free text.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Planner;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/** The last observation for each fixed stage and outcome, independent of page analytics. */
final class BuyerOutcome {
	private const STAGES   = array( 'candidate', 'products', 'inputs', 'selection', 'revision', 'run' );
	private const OUTCOMES = array( 'failed', 'retry', 'recovered', 'ok' );
	private const REASONS  = array( 'timeout', 'network', 'gateway', 'changed', 'unknown', 'invalid', 'unavailable', 'ok' );

	/**
	 * Reject a whole batch containing unknown keys or values.
	 *
	 * @param mixed $batch Parsed body.
	 * @return list<array{stage:string,outcome:string,reason:string,trace:string}>
	 */
	public static function events( mixed $batch ): array {
		if ( ! is_array( $batch ) || array( 'events' ) !== array_keys( $batch ) || ! is_array( $batch['events'] ) || ! array_is_list( $batch['events'] ) || count( $batch['events'] ) > 12 ) {
			return array();
		}
		$accepted = array();
		foreach ( $batch['events'] as $event ) {
			if ( ! is_array( $event ) || 4 !== count( $event )
				|| ! in_array( $event['stage'] ?? null, self::STAGES, true )
				|| ! in_array( $event['outcome'] ?? null, self::OUTCOMES, true )
				|| ! in_array( $event['reason'] ?? null, self::REASONS, true )
				|| ! is_string( $event['trace'] ?? null ) || 1 !== preg_match( '/^[a-f0-9]{16,32}$/D', $event['trace'] )
			) {
				return array();
			}
			$accepted[] = $event;
		}
		return $accepted;
	}

	/**
	 * Called only via native planner session admission. Diagnostics have no effect on project writes.
	 *
	 * @param WP_REST_Request $request Same-origin planner submission.
	 */
	public static function record( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$raw = (string) $request->get_body();
		if ( strlen( $raw ) > 4096 ) {
			return Failure::make( 'body', 413 );
		}
		$events = self::events( json_decode( $raw, true, 5 ) );
		if ( ! $events ) {
			return Failure::make( 'input', 400 );
		}
		global $wpdb;
		foreach ( $events as $event ) {
			$key = 'linker_planner_event_' . $event['stage'] . '_' . $event['outcome'];
			// A cache purge between submission and collection must not hide a stopped step.
			$row  = array(
				'at'     => (int) ( microtime( true ) * 1000000 ),
				'reason' => $event['reason'],
			);
			$json = wp_json_encode( $row );
			if ( false === $json ) {
				return Failure::make( 'unavailable', 503 );
			}
			// An older HTTP worker may resume after a newer observation for this same slot.
			// phpcs:disable WordPress.DB.DirectDatabaseQuery -- update_option cannot condition the write on the stored timestamp.
			$written = $wpdb->query(
				$wpdb->prepare(
					"INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')
					ON DUPLICATE KEY UPDATE option_value = IF(CAST(JSON_EXTRACT(option_value, '$.at') AS UNSIGNED) < %d, %s, option_value)",
					$key,
					$json,
					$row['at'],
					$json
				)
			);
			// phpcs:enable
			if ( false === $written ) {
				return Failure::make( 'unavailable', 503 );
			}
			if ( 0 === $written ) {
				continue;
			}
			wp_cache_delete( $key, 'options' );
			if ( 1 === $written ) {
				wp_cache_delete( 'notoptions', 'options' );
			}
			$row['trace'] = substr( hash( 'sha256', $event['trace'] ), 0, 16 );
			set_transient( $key, $row, DAY_IN_SECONDS );
		}
		return new WP_REST_Response( array( 'ok' => true ) );
	}

	/**
	 * Private operational read. Keys never depend on a customer identifier.
	 *
	 * @return array<string,array<string,array<string,mixed>>>
	 */
	public static function recent(): array {
		$signals = array();
		$cutoff  = (int) ( ( microtime( true ) - DAY_IN_SECONDS ) * 1000000 );
		foreach ( self::STAGES as $stage ) {
			foreach ( self::OUTCOMES as $outcome ) {
				$key    = 'linker_planner_event_' . $stage . '_' . $outcome;
				$cached = get_transient( $key );
				$stored = get_option( $key );
				$row    = is_string( $stored ) ? json_decode( $stored, true ) : null;
				// Keep pre-upgrade observations and correlate only the matching attempt.
				if ( is_array( $cached ) && ( $cached['at'] ?? 0 ) >= ( $row['at'] ?? 0 ) ) {
					$row = $cached;
				}
				if ( is_array( $row ) && ( $row['at'] ?? 0 ) > $cutoff ) {
					$signals[ $stage ][ $outcome ] = $row;
				}
			}
		}
		return $signals;
	}
}

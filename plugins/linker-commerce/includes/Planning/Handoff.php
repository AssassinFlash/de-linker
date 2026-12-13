<?php
/**
 * Planning report identities verified at the native draft boundary.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Planning;

use Linker\Commerce\Account\DesignProof;
use Linker\Commerce\Products\Publication;
use WP_Error;

/** A report envelope binds immutable engine facts to one handoff and a specific project revision. */
final class Handoff {
	/**
	 * Bind all three draft operations to the same owned project revision and report.
	 *
	 * @param array<string,mixed> $command Validated customer intent.
	 * @param array<string,mixed> $handoff Engine reply.
	 */
	public static function matches_intent( array $command, array $handoff ): bool {
		return is_string( $command['project_id'] ?? null )
			&& is_string( $command['report_run_id'] ?? null )
			&& is_int( $command['expected_revision'] ?? null )
			&& self::envelope_valid( $handoff, $command['project_id'], $command['report_run_id'], $command['expected_revision'] );
	}

	/**
	 * Validate the engine-owned handoff envelope and its requested binding.
	 *
	 * The engine computes snapshot_sha256 with its Python canonical encoder.
	 * Recomputing it with wp_json_encode would treat a different serialization
	 * as altered content. The authenticated transport is the ownership proof;
	 * these checks bind that trusted reply to this project and report.
	 * Schema 1 and the 32/64-character identifier/SHA-256 forms come from
	 * `services/engine/src/linker_engine/planning/handoffs.py`; the positive
	 * revision floor mirrors the workspace project schema.
	 *
	 * @param mixed       $handoff Engine handoff.
	 * @param string|null $project_id Expected project.
	 * @param string|null $report_run_id Expected report run.
	 * @param int|null    $revision Expected project revision.
	 */
	public static function envelope_valid( mixed $handoff, ?string $project_id = null, ?string $report_run_id = null, ?int $revision = null ): bool {
		if ( ! is_array( $handoff ) ) {
			return false;
		}
		$snapshot = $handoff['snapshot'] ?? null;
		if ( ! is_array( $snapshot ) ) {
			return false;
		}
		if ( 1 !== ( $handoff['schema_version'] ?? null ) || 1 !== ( $snapshot['schema_version'] ?? null ) || ! in_array( $snapshot['kind'] ?? null, array( 'planning_products_v1', 'planning_report_only_v1' ), true ) ) {
			return false;
		}
		if ( ! is_string( $handoff['id'] ?? null ) || 1 !== preg_match( '/\A[a-f0-9]{32}\z/', $handoff['id'] ) ) {
			return false;
		}
		if ( ! is_string( $handoff['snapshot_sha256'] ?? null ) || 1 !== preg_match( '/\A[a-f0-9]{64}\z/', $handoff['snapshot_sha256'] ) ) {
			return false;
		}
		foreach ( array( 'project_id', 'report_run_id' ) as $field ) {
			if ( ! is_string( $snapshot[ $field ] ?? null ) || 1 !== preg_match( '/\A[a-f0-9]{32}\z/', $snapshot[ $field ] ) ) {
				return false;
			}
		}
		if ( ! is_int( $snapshot['revision'] ?? null ) || $snapshot['revision'] < 1 ) {
			return false;
		}
		if ( ! self::items_valid( $snapshot['items'] ?? null, self::report_only( $snapshot ) ) ) {
			return false;
		}
		return ( null === $project_id || $snapshot['project_id'] === $project_id )
			&& ( null === $report_run_id || $snapshot['report_run_id'] === $report_run_id )
			&& ( null === $revision || $snapshot['revision'] === $revision );
	}

	/**
	 * The same purchase lines must survive preview, transfer and order storage.
	 *
	 * @param mixed $items Frozen product quantities and labels.
	 * @param bool  $report_only Whether the customer has a report without products.
	 */
	public static function items_valid( mixed $items, bool $report_only ): bool {
		if ( ! is_array( $items ) || ! array_is_list( $items ) || ( array() === $items ) !== $report_only ) {
			return false;
		}
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || ! is_int( $item['product_id'] ?? null ) || $item['product_id'] < 1
				|| ! is_int( $item['quantity'] ?? null ) || $item['quantity'] < 1
				|| ! is_string( $item['label'] ?? null ) || '' === $item['label'] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether the frozen report contains no procurement lines.
	 *
	 * @param array<string,mixed> $snapshot Frozen report snapshot.
	 */
	public static function report_only( array $snapshot ): bool {
		return 'planning_report_only_v1' === ( $snapshot['kind'] ?? null );
	}

	/**
	 * Revalidate any actual publication dependencies retained by the report.
	 *
	 * @param array<string,mixed> $snapshot Frozen report snapshot.
	 * @phpstan-impure Reads current publication on each invocation.
	 */
	public static function publication_error( array $snapshot ): ?WP_Error {
		if ( self::report_only( $snapshot ) && array_key_exists( 'publication', $snapshot ) && null === $snapshot['publication'] ) {
			return null;
		}
		return ( new DesignProof() )->current_error( $snapshot );
	}

	/**
	 * Add a PHP-owned fingerprint before retaining the trusted engine envelope.
	 *
	 * @param array<string,mixed> $handoff Engine handoff.
	 * @return array<string,mixed>
	 */
	public static function native_context( array $handoff ): array {
		$handoff['native_sha256'] = Publication::revision( $handoff );
		return $handoff;
	}

	/**
	 * Validate a retained native context without reimplementing the engine hash.
	 *
	 * Contexts written before native_sha256 existed can only be accepted when
	 * the engine hash is the exact value PHP's historical encoder produced.
	 *
	 * @param mixed  $value Retained context.
	 * @param string $id Native line reference.
	 */
	public static function native_context_valid( mixed $value, string $id ): bool {
		if ( ! self::envelope_valid( $value ) || ( $value['id'] ?? null ) !== $id ) {
			return false;
		}
		$native = $value['native_sha256'] ?? null;
		if ( null === $native ) {
			return hash_equals( $value['snapshot_sha256'], Publication::revision( $value['snapshot'] ) );
		}
		if ( ! is_string( $native ) || 1 !== preg_match( '/\A[a-f0-9]{64}\z/', $native ) ) {
			return false;
		}
		$content = $value;
		unset( $content['native_sha256'] );
		return hash_equals( $native, Publication::revision( $content ) );
	}
}

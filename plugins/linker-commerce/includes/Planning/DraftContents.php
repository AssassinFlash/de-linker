<?php
/**
 * One inspection of the native draft for review or commit.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Planning;

use Linker\Commerce\Products\Publication;

/** Scope the cart view to one operation. The writer re-reads it inside the native session lock. */
final class DraftContents {
	public const LINE_META = '_linker_planning_handoff';
	public const CONTEXTS  = '_linker_planning_contexts';

	/**
	 * Native lines may refer to unavailable handoffs. Only verified references supply facts.
	 *
	 * @param array<string,array<string,mixed>> $lines All native cart lines.
	 * @param array<string,array<string,mixed>> $active Verified handoffs on these lines.
	 * @param array<string,array<string,mixed>> $reports Verified report-only attachments.
	 */
	private function __construct(
		public readonly array $lines,
		public readonly array $active,
		public readonly array $reports
	) {}

	/** Verify a shared handoff once, retaining the native order of first appearance. */
	public static function read(): self {
		$stored = (array) WC()->session->get( self::CONTEXTS, array() );
		$lines  = WC()->cart->get_cart();
		$active = array();
		$seen   = array();
		foreach ( $lines as $line ) {
			$id = $line[ self::LINE_META ] ?? null;
			if ( ! is_string( $id ) || isset( $seen[ $id ] ) ) {
				continue;
			}
			$seen[ $id ] = true;
			if ( Handoff::native_context_valid( $stored[ $id ] ?? null, $id ) ) {
				$active[ $id ] = $stored[ $id ];
			}
		}
		return new self( $lines, $active, self::reports( $stored ) );
	}

	/**
	 * Standalone reports can be retained even when no cart lines remain.
	 *
	 * @param array<string,mixed>|null $stored Contexts from the same inspection.
	 * @return array<string,array<string,mixed>>
	 */
	public static function reports( ?array $stored = null ): array {
		$stored ??= (array) WC()->session->get( self::CONTEXTS, array() );
		$reports = array();
		foreach ( $stored as $id => $handoff ) {
			if ( is_string( $id ) && is_array( $handoff ) && is_array( $handoff['snapshot'] ?? null )
				&& Handoff::report_only( $handoff['snapshot'] ) && Handoff::native_context_valid( $handoff, $id ) ) {
				$reports[ $id ] = $handoff;
			}
		}
		return $reports;
	}

	/**
	 * Include independent reports only with the corresponding reviewed consent.
	 *
	 * @param array<string,array<string,mixed>> $notes Customer-approved notes or attachments.
	 * @return array<string,array<string,mixed>>
	 */
	public function submitted( array $notes ): array {
		return $this->active + array_intersect_key( $this->reports, $notes );
	}

	/**
	 * A verified handoff may restore its own missing link. Other lines require a project match.
	 *
	 * @param string $project_id Frozen project identity.
	 * @param string $handoff_id Owned handoff being transferred.
	 * @return string[]
	 */
	public function replacement_keys( string $project_id, string $handoff_id ): array {
		$keys = array();
		foreach ( $this->lines as $key => $line ) {
			$id = $line[ self::LINE_META ] ?? null;
			if ( is_string( $id ) && ( $id === $handoff_id || ( $this->active[ $id ]['snapshot']['project_id'] ?? null ) === $project_id ) ) {
				$keys[] = $key;
			}
		}
		return $keys;
	}

	/**
	 * Preserve the original fingerprint format, including Woo's own cart serialization.
	 *
	 * @param string|null $inquiry_handoff Handoff for a project-scoped review.
	 */
	public function fingerprint( ?string $inquiry_handoff = null ): string {
		$native   = new \WC_Cart_Session( WC()->cart );
		$contexts = array();
		foreach ( $this->active + $this->reports as $id => $context ) {
			$contexts[ $id ] = $context['snapshot_sha256'];
		}
		return Publication::revision(
			array(
				'cart'     => $native->get_cart_for_session(),
				'contexts' => $contexts,
				...( null === $inquiry_handoff ? array() : array( 'inquiry_handoff' => $inquiry_handoff ) ),
			)
		);
	}
}

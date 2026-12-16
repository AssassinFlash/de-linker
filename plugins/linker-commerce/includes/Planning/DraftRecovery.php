<?php
/**
 * Restore report links on the native inquiry form after Woo merges carts.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Planning;

use WP_Error;

/** Woo migrates the guest session and its receipts; its persistent cart stores only lines. */
final class DraftRecovery {
	public const FIELD = 'linker_detach_planning_links';

	/**
	 * Only the customer-visible reference survives this ownership check.
	 *
	 * @param string[]                               $missing Cart keys with inaccessible reports.
	 * @param list<array{title:string,revision:int}> $reports Verified references in cart order.
	 */
	private function __construct(
		public readonly array $missing,
		public readonly array $reports
	) {}

	/**
	 * Resolve each linked report against the current owner before showing its details.
	 *
	 * @return self|WP_Error Verified report references and missing links, or an inconclusive lookup.
	 */
	public static function review(): self|WP_Error {
		$stored   = (array) WC()->session->get( DraftTransfer::CONTEXTS, array() );
		$reviewed = array();
		$reports  = array();
		$missing  = array();
		foreach ( WC()->cart->get_cart() as $key => $line ) {
			$id = $line[ DraftTransfer::LINE_META ] ?? null;
			if ( null === $id ) {
				continue;
			}
			if ( ! is_string( $id ) || ! preg_match( '/\A[a-f0-9]{32}\z/', $id ) ) {
				$missing[] = $key;
				continue;
			}
			if ( ! array_key_exists( $id, $reviewed ) ) {
				/** This private Tools reader authorizes the current account or signed guest.
				 *
				 * @since 0.3.0
				 */
				$owned = apply_filters( 'linker_tools_planning_inquiry_handoff', null, $id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Private linker-tools seam.
				if ( $owned instanceof WP_Error && 'linker_planner_handoff_not_found' === $owned->get_error_code() && 404 === ( $owned->get_error_data()['status'] ?? null ) ) {
					$reviewed[ $id ] = false;
					unset( $stored[ $id ] );
				} elseif ( Handoff::envelope_valid( $owned ) && $owned['id'] === $id && ! Handoff::report_only( $owned['snapshot'] ) ) {
					$reviewed[ $id ] = true;
					$stored[ $id ]   = Handoff::native_context( $owned );
					$snapshot        = $owned['snapshot'];
					if ( is_string( $snapshot['title'] ?? null ) && '' !== trim( $snapshot['title'] ) ) {
						$reports[] = array(
							'title'    => $snapshot['title'],
							'revision' => $snapshot['revision'],
						);
					}
				} else {
					return ProjectAdmission::unavailable();
				}
			}
			if ( ! $reviewed[ $id ] ) {
				$missing[] = $key;
			}
		}
		if ( array() !== $reviewed ) {
			WC()->session->set( DraftTransfer::CONTEXTS, $stored );
		}
		return new self( $missing, $reports );
	}

	/**
	 * Bind the choice to the Woo lines shown in this customer's draft.
	 *
	 * @param string[] $missing Unavailable cart line keys.
	 */
	public static function nonce_action( array $missing ): string {
		return self::FIELD . ':' . implode( ',', $missing );
	}

	/** Confirm exactly the links to omit from this inquiry while retaining the complete cart until it is sent.
	 *
	 * @param mixed $nonce Confirmation submitted with the customer’s original inquiry.
	 * @return string[]|WP_Error Confirmed inaccessible cart line keys.
	 */
	public static function confirmed_keys( mixed $nonce ): array|WP_Error {
		$review = self::review();
		if ( $review instanceof WP_Error ) {
			return $review;
		}
		$missing = $review->missing;
		if ( array() === $missing || ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, self::nonce_action( $missing ) ) ) {
			return new WP_Error( 'planning_context_unavailable', __( 'Your solution draft changed. Please review it and send your inquiry again.', 'linker-commerce' ), array( 'status' => 409 ) );
		}
		return $missing;
	}
}

<?php
/**
 * Account decisions shared by price, quotation and review readers.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Registration;

use WP_User;

/** The approval rules and read-only view of the last recorded decision. */
class ApprovalState {

	/**
	 * States.
	 */
	public const PENDING    = 'pending';
	public const APPROVED   = 'approved';
	public const RESTRICTED = 'restricted';
	public const REJECTED   = 'rejected';

	/**
	 * User meta: the state, the reason the team gave for a restriction or a
	 * rejection, and the audit stamps of the last change (who, when).
	 */
	public const STATUS_META     = 'linker_approval_status';
	public const REASON_META     = 'linker_approval_reason';
	public const CHANGED_AT_META = 'linker_approval_changed_at';
	public const CHANGED_BY_META = 'linker_approval_changed_by';

	/**
	 * Fired when the state changes; the customer emails listen on its
	 * "_notification" form (the way WooCommerce queues transactional emails,
	 * NewCustomerEmail::register()).
	 */
	public const CHANGED_ACTION = 'linker_commerce_approval_changed';

	/**
	 * The states in their canonical order, for validation and the admin UI.
	 *
	 * @return list<string>
	 */
	public static function states(): array {
		return array( self::PENDING, self::APPROVED, self::RESTRICTED, self::REJECTED );
	}

	/**
	 * The reversible decisions an employee can submit (pending is the initial state).
	 *
	 * @return list<string>
	 */
	public static function decisions(): array {
		return array( self::APPROVED, self::RESTRICTED, self::REJECTED );
	}

	/**
	 * A saved decision takes precedence. Without one, only an existing
	 * non-customer role receives the staff default. Missing users and customers
	 * created outside the registration form have no approval.
	 *
	 * @param int $user_id User.
	 */
	public function status( int $user_id ): string {
		$status = get_user_meta( $user_id, self::STATUS_META, true );
		if ( is_string( $status ) && in_array( $status, self::states(), true ) ) {
			return $status;
		}
		$user = get_userdata( $user_id );
		return $user instanceof WP_User && ! empty( $user->roles ) && ! self::customer( $user ) ? self::APPROVED : self::PENDING;
	}

	/**
	 * Whether this account's prices are open: only approved customers see net
	 * prices. The one question every price surface asks (CommerceState).
	 *
	 * @param int $user_id User, 0 for a guest.
	 */
	public function sees_prices( int $user_id ): bool {
		return $user_id > 0 && self::APPROVED === $this->status( $user_id );
	}

	/**
	 * Whether the account is subject to approval: a plain customer. Staff and
	 * other roles read WordPress's own caps instead.
	 *
	 * @param int $user_id User.
	 */
	public function is_subject( int $user_id ): bool {
		$user = get_userdata( $user_id );
		return $user instanceof WP_User && self::customer( $user );
	}

	/**
	 * Individual capabilities do not count as additional roles.
	 *
	 * @param WP_User $user Existing account.
	 */
	public static function customer( WP_User $user ): bool {
		return array( 'customer' ) === array_values( $user->roles );
	}

	/**
	 * The reason the team gave, '' when there is none.
	 *
	 * @param int $user_id Customer.
	 */
	public function reason( int $user_id ): string {
		$reason = get_user_meta( $user_id, self::REASON_META, true );
		return is_string( $reason ) ? $reason : '';
	}

	/**
	 * The audit stamps of the last change: who (user id, 0 for the system) and
	 * when (Unix time, 0 before the first change).
	 *
	 * @param int $user_id Customer.
	 * @return array{by: int, at: int}
	 */
	public function changed_by( int $user_id ): array {
		$by = get_user_meta( $user_id, self::CHANGED_BY_META, true );
		$at = get_user_meta( $user_id, self::CHANGED_AT_META, true );
		return array(
			'by' => is_numeric( $by ) ? (int) $by : 0,
			'at' => is_numeric( $at ) ? (int) $at : 0,
		);
	}

	/**
	 * The state's name, for staff.
	 *
	 * @param string $status State.
	 */
	public static function label( string $status ): string {
		$labels = array(
			self::PENDING    => __( 'Pending review', 'linker-commerce' ),
			self::APPROVED   => __( 'Approved', 'linker-commerce' ),
			self::RESTRICTED => __( 'Restricted', 'linker-commerce' ),
			self::REJECTED   => __( 'Rejected', 'linker-commerce' ),
		);
		return $labels[ $status ] ?? __( 'No decision yet', 'linker-commerce' );
	}
}

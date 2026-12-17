<?php
/**
 * Customer inquiry filters, shared by the account overview and inquiry list.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Account;

use Linker\Commerce\Inquiry\Statuses;
use Linker\Commerce\Quotation\Issuer;

/** Keep the lookup on Woo's paginated query for the signed-in buyer. */
final class InquirySearch {

	/** Display order for the account status list. */
	public const STATUSES = array( Statuses::RECEIVED, Statuses::QUOTATION, 'completed', 'cancelled' );

	/**
	 * The quotation group contains both drafts and issued documents.
	 * Individual rows retain their more specific label.
	 *
	 * @param string $status Account filter.
	 */
	public static function label( string $status ): string {
		return Statuses::QUOTATION === $status ? __( 'Quotations', 'linker-commerce' ) : wc_get_order_status_name( $status );
	}

	/** Retain the customer's text in the search field. */
	public static function number(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search.
		return isset( $_GET['inquiry_number'] ) && is_string( $_GET['inquiry_number'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['inquiry_number'] ) ) ) : '';
	}

	/** Validated selection used by the heading, tabs and query. */
	public static function status(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter.
		$status = isset( $_GET['inquiry-status'] ) && is_string( $_GET['inquiry-status'] ) ? sanitize_key( wp_unslash( $_GET['inquiry-status'] ) ) : '';
		return 'open' === $status || in_array( $status, self::STATUSES, true ) ? $status : '';
	}

	/**
	 * Preserve Woo's owner, sort order and page. Match the current quotation
	 * number only. Prior revisions and draft numbers are never searched.
	 *
	 * @param array<string, mixed> $query Woo account orders query.
	 * @return array<string, mixed>
	 */
	public static function filter( array $query ): array {
		$status = self::status();
		if ( '' !== $status ) {
			$query['status'] = 'open' === $status ? array( Statuses::RECEIVED, Statuses::QUOTATION ) : array( $status );
		}

		$input = self::number();
		if ( '' === $input ) {
			return $query;
		}
		$number = ltrim( $input, '#' );
		if ( ctype_digit( $number ) ) {
			$query['post__in'] = array( (int) $number );
			return $query;
		}

		// The prefix is configurable. A buyer may paste the entire PDF filename.
		$owner = $query['customer'] ?? $query['customer_id'] ?? 0;
		if ( preg_match( '/^(.+-[0-9]{4}-[0-9]{4,}(?:-R[0-9]+)?)(?:\.pdf)?$/iD', $number, $match )
			&& is_int( $owner ) && $owner > 0 && get_current_user_id() === $owner ) {
			$query['meta_key']   = Issuer::NUMBER_META; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- exact reference for one customer on the paginated query.
			$query['meta_value'] = $match[1]; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- exact reference for one customer on the paginated query.
		} else {
			// An incomplete reference must not return the buyer's unfiltered list.
			$query['post__in'] = array( 0 );
		}
		return $query;
	}
}

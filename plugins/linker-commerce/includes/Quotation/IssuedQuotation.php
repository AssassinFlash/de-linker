<?php
/**
 * Persisted quotation and its current account entitlement.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Quotation;

use Linker\Commerce\Registration\ApprovalState;
use WP_User;

/** Issuing, preparing a notice and retrying it all read the same revision. */
final class IssuedQuotation {
	/** Private PDFs and their revision history on the inquiry. */
	public const DIRECTORY    = 'quotation';
	public const NUMBER_META  = Sequence::NUMBER_META;
	public const ISSUED_META  = '_linker_quotation_issued';
	public const FILE_META    = '_linker_quotation_file';
	public const HISTORY_META = '_linker_quotation_history';

	/** The pending bit precedes mail admission. The number and job identify its receipt. */
	public const NOTICE_ID           = 'linker_quotation_issued';
	public const NOTICE_PENDING_META = '_linker_quotation_notice_pending';
	public const ACCEPTED            = '_linker_quotation_notice_number';
	public const JOB                 = '_linker_quotation_notice_job';

	/**
	 * Check the current owner each time, even when a previous notice was accepted.
	 *
	 * @param int $id Inquiry owner's WordPress account ID.
	 */
	public static function approved_owner( int $id ): ?WP_User {
		if ( ! ( new ApprovalState() )->sees_prices( $id ) ) {
			return null;
		}
		$owner = get_userdata( $id );
		return $owner instanceof WP_User ? $owner : null;
	}
}

<?php
/**
 * Stable URLs shared by the accounts menu, review table and notification templates.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Registration;

/** Reading a link never needs to construct the screen that renders it. */
final class AccountReviewLink {
	public const PAGE = 'linker-accounts';

	/**
	 * Link to the account list or a single card.
	 *
	 * @param int $user_id Account ID, zero for the historical list.
	 */
	public static function url( int $user_id = 0 ): string {
		$url = admin_url( 'admin.php?page=' . self::PAGE );
		return $user_id > 0 ? add_query_arg( 'focus', $user_id, $url ) : $url;
	}
}

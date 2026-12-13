<?php
/**
 * Share the dashboard address and the digest window independently of storage.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Genie;

/** Share the dashboard address and the digest window independently of storage. */
final class QualitySummary {

	public const SLUG = 'linker-genie-quality';

	public const SUMMARY_WINDOW = DAY_IN_SECONDS;
	public const SUMMARY_FILTER = 'linker_tools_genie_quality_summary';

	/**
	 * Link a quality report to one stored conversation or the full list.
	 *
	 * @param int $conversation Optional stored conversation.
	 */
	public static function url( int $conversation = 0 ): string {
		$page = admin_url( 'admin.php?page=' . self::SLUG );
		return $conversation > 0 ? add_query_arg( 'conversation', $conversation, $page ) : $page;
	}
}

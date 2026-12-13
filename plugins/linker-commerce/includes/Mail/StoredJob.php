<?php
/**
 * Read the original queued message and attempt count without admitting or scheduling work.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Mail;

/** Read the original queued message and attempt count without admitting or scheduling work. */
final class StoredJob {

	public const POST_TYPE     = 'linker_mail_job';
	public const INQUIRY_META  = '_linker_mail_inquiry';
	public const MESSAGE_META  = '_linker_mail_message';
	public const ATTEMPTS_META = '_linker_mail_attempts';
	public const ERROR_META    = '_linker_mail_error';
	public const FAILED_STATUS = 'draft';
	public const PRIORITY_META = '_linker_mail_critical_release';
	public const RECOVERY_META = '_linker_mail_pre_transport_recovery';

	/**
	 * A stored message and its attempts so far.
	 *
	 * @param  int $id Job id.
	 * @return array{message: Message, attempts: int}|null Null when there is no such job.
	 */
	public static function load( int $id ): ?array {
		if ( self::POST_TYPE !== get_post_type( $id ) ) {
			return null;
		}
		$data = json_decode( (string) get_post_meta( $id, self::MESSAGE_META, true ), true );
		if ( ! is_array( $data ) ) {
			return null;
		}
		return array(
			'message'  => Message::from_array( $data ),
			'attempts' => (int) get_post_meta( $id, self::ATTEMPTS_META, true ),
		);
	}

	/**
	 * Read a private staff-release priority.
	 *
	 * @param int $id Original job.
	 */
	public static function critical( int $id ): bool {
		wp_cache_delete( $id, 'post_meta' );
		return 'yes' === get_post_meta( $id, self::PRIORITY_META, true );
	}
}

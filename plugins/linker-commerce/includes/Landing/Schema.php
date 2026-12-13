<?php
/**
 * Storage for independent project inquiries and anonymous Berlin-day counters.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Landing;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

/** Only the inquiry table contains visitor-provided fields. */
final class Schema {
	public const SURFACES = array( 'de', 'en' );
	public const KINDS    = array( 'gclid', 'gbraid', 'wbraid', 'utm_only', 'direct' );
	public const TAGS     = array( 'gclid', 'gbraid', 'wbraid', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id' );

	/** Install on deployment or activation, before accepting traffic.
	 *
	 * @throws RuntimeException If either table is missing or cannot roll back.
	 */
	public static function ensure_tables(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$collation = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$wpdb->prefix}linker_lp_daily_stats (
				stat_date date NOT NULL,
				surface varchar(8) NOT NULL,
				click_kind varchar(16) NOT NULL,
				traffic_class varchar(12) NOT NULL,
				php_arrivals int unsigned NOT NULL DEFAULT 0,
				js_arrivals int unsigned NOT NULL DEFAULT 0,
				inquiries int unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (stat_date,surface,click_kind,traffic_class)
			) ENGINE=InnoDB $collation;"
		);
		dbDelta(
			"CREATE TABLE {$wpdb->prefix}linker_lp_inquiries (
				id bigint unsigned NOT NULL AUTO_INCREMENT,
				reference_code varchar(32) NOT NULL,
				request_key char(64) DEFAULT NULL,
				request_binding char(64) DEFAULT NULL,
				created_at_gmt datetime NOT NULL,
				surface varchar(8) NOT NULL,
				source_slot varchar(32) NOT NULL,
				scale varchar(32) NOT NULL,
				country varchar(12) NOT NULL,
				name_company varchar(190) NOT NULL,
				work_email varchar(190) NOT NULL,
				notes text NOT NULL,
				attached_blueprint varchar(500) NOT NULL,
				attachment_meta text NOT NULL,
				gclid varchar(128) NOT NULL DEFAULT '',
				gbraid varchar(128) NOT NULL DEFAULT '',
				wbraid varchar(128) NOT NULL DEFAULT '',
				utm_source varchar(128) NOT NULL DEFAULT '',
				utm_medium varchar(128) NOT NULL DEFAULT '',
				utm_campaign varchar(190) NOT NULL DEFAULT '',
				utm_term varchar(190) NOT NULL DEFAULT '',
				utm_content varchar(190) NOT NULL DEFAULT '',
				utm_id varchar(128) NOT NULL DEFAULT '',
				landing_path varchar(255) NOT NULL DEFAULT '',
				analytics_consented tinyint(1) NOT NULL DEFAULT 0,
				ads_consented tinyint(1) NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				UNIQUE KEY reference_code (reference_code),
				UNIQUE KEY request_key (request_key)
			) ENGINE=InnoDB $collation;"
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Both native tables must support rollback before the intake can go live.
		$tables = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND ENGINE = 'InnoDB' AND TABLE_NAME IN (%s, %s)", $wpdb->prefix . 'linker_lp_daily_stats', $wpdb->prefix . 'linker_lp_inquiries' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- An upgrade must protect the full key, not a prefix or a compound index.
		$key = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND INDEX_NAME = 'request_key' GROUP BY INDEX_NAME HAVING COUNT(*) = 1 AND MAX(NON_UNIQUE) = 0 AND MAX(COLUMN_NAME) = 'request_key' AND MAX(SUB_PART) IS NULL", $wpdb->prefix . 'linker_lp_inquiries' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Both full-length digests must be available and optional for historical inquiries.
		$columns = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME IN ('request_key', 'request_binding') AND IS_NULLABLE = 'YES' AND CHARACTER_MAXIMUM_LENGTH = 64", $wpdb->prefix . 'linker_lp_inquiries' ) );
		if ( '2' !== (string) $tables || '1' !== (string) $key || '2' !== (string) $columns ) {
			throw new RuntimeException( 'Landing inquiry tables unavailable.' );
		}
	}

	/** Normalize only the campaign fields used by the business, with no truncation.
	 *
	 * @param array<string,mixed> $fields Form or query fields.
	 * @return array<string,string> Campaign values keyed by their original names.
	 */
	public static function attribution( array $fields ): array {
		$tags = array();
		foreach ( self::TAGS as $name ) {
			$value = $fields[ $name ] ?? '';
			if ( str_starts_with( $name, 'utm_' ) ) {
				$limit = in_array( $name, array( 'utm_campaign', 'utm_term', 'utm_content' ), true ) ? 190 : 128;
				$valid = is_string( $value ) && 1 === preg_match( '/\A[^\p{Cc}]{1,' . $limit . '}\z/u', $value );
			} else {
				$valid = is_string( $value ) && 1 === preg_match( '/\A[A-Za-z0-9._~-]{1,128}\z/', $value );
			}
			$tags[ $name ] = $valid ? $value : '';
		}
		return $tags;
	}

	/** Pick one classification; never copy identifiers into the aggregate table.
	 *
	 * @param array<string,mixed> $fields Query parameters or inquiry fields.
	 */
	public static function click_kind( array $fields ): string {
		foreach ( self::attribution( $fields ) as $name => $value ) {
			if ( '' !== $value ) {
				return str_starts_with( $name, 'utm_' ) ? 'utm_only' : $name;
			}
		}
		return 'direct';
	}

	/** Classify a request without storing its user agent.
	 *
	 * @param string $agent HTTP User-Agent.
	 */
	public static function is_bot( string $agent ): bool {
		return 1 === preg_match( '/AdsBot-Google|Googlebot|bingbot|AhrefsBot|SemrushBot|HeadlessChrome|Playwright|curl|python-requests/i', $agent );
	}

	/** The reporting day in Berlin including summer time.
	 *
	 * @param DateTimeImmutable|null $instant Time of the event; defaults to now.
	 */
	public static function day( ?DateTimeImmutable $instant = null ): string {
		return ( $instant ?? new DateTimeImmutable() )->setTimezone( new DateTimeZone( 'Europe/Berlin' ) )->format( 'Y-m-d' );
	}

	/** Increment the origin counter on a successful uncached landing-page request.
	 *
	 * @param string $surface Language.
	 * @param string $kind    Click classification.
	 * @param bool   $is_bot  Known crawler or probe UA.
	 */
	public static function record_php_arrival( string $surface, string $kind, bool $is_bot ): bool {
		return self::increment( 'php_arrivals', $surface, $kind, $is_bot );
	}

	/** Atomic increment on the native compound primary key.
	 *
	 * @param string $metric  Counter column.
	 * @param string $surface Language.
	 * @param string $kind    Click classification.
	 * @param bool   $is_bot  Known automated traffic.
	 */
	public static function increment( string $metric, string $surface, string $kind, bool $is_bot ): bool {
		global $wpdb;
		if ( ! in_array( $metric, array( 'php_arrivals', 'js_arrivals', 'inquiries' ), true ) || ! in_array( $surface, self::SURFACES, true ) || ! in_array( $kind, self::KINDS, true ) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Aggregate exactly once per origin render, navigation report or committed inquiry.
		return false !== $wpdb->query( $wpdb->prepare( 'INSERT INTO %i (stat_date, surface, click_kind, traffic_class, %i) VALUES (%s, %s, %s, %s, 1) ON DUPLICATE KEY UPDATE %i = %i + 1', $wpdb->prefix . 'linker_lp_daily_stats', $metric, self::day(), $surface, $kind, $is_bot ? 'bot' : 'human', $metric, $metric ) );
	}
}

<?php
/**
 * Inspect anonymous daily counters and independently stored project inquiries.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Cli;

use DateTimeImmutable;
use DateTimeZone;
use Linker\Commerce\Landing\InquiryEndpoint;
use Linker\Commerce\Landing\Schema;
use Linker\Commerce\Mail\Message;
use Linker\Commerce\Mail\NativeOrigin;
use Linker\Commerce\Mail\NativeTransaction;
use RuntimeException;
use WP_CLI;

/** Operations for the standalone inquiry surface. */
final class LandingCommand {
	/**
	 * Read Berlin-day counts. Each percentage uses its own arrival denominator.
	 *
	 * ## OPTIONS
	 *
	 * [--days=<days>]
	 * : Number of calendar dates including today. Defaults to 14.
	 *
	 * [--format=<format>]
	 * : table or json.
	 *
	 * @param array<int,string>    $args       Positional arguments.
	 * @param array<string,string> $assoc_args Options.
	 */
	public function stats( array $args, array $assoc_args ): void {
		global $wpdb;
		$days = (int) ( $assoc_args['days'] ?? 14 );
		if ( $days < 1 ) {
			WP_CLI::error( '--days must be positive.' );
		}
		$since = ( new DateTimeImmutable( 'today', new DateTimeZone( 'Europe/Berlin' ) ) )->modify( '-' . ( $days - 1 ) . ' days' )->format( 'Y-m-d' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Read-only CLI reporting from the independent daily ledger.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT stat_date, surface, click_kind, traffic_class, php_arrivals, js_arrivals, inquiries, ROUND(100.0 * inquiries / NULLIF(js_arrivals, 0), 2) AS js_conversion_pct, ROUND(100.0 * inquiries / NULLIF(php_arrivals, 0), 2) AS php_conversion_pct FROM %i WHERE stat_date >= %s ORDER BY stat_date DESC, surface, click_kind, traffic_class', $wpdb->prefix . 'linker_lp_daily_stats', $since ), ARRAY_A );
		self::output( $assoc_args, $rows, array( 'stat_date', 'surface', 'click_kind', 'traffic_class', 'php_arrivals', 'js_arrivals', 'inquiries', 'js_conversion_pct', 'php_conversion_pct' ) );
	}

	/**
	 * Read recent inquiry summaries, including first-party attribution.
	 *
	 * ## OPTIONS
	 *
	 * [--limit=<limit>]
	 * : Number of inquiries to show. Defaults to 20.
	 *
	 * [--format=<format>]
	 * : table or json.
	 *
	 * @param array<int,string>    $args       Positional arguments.
	 * @param array<string,string> $assoc_args Options.
	 */
	public function inquiries( array $args, array $assoc_args ): void {
		global $wpdb;
		$limit = (int) ( $assoc_args['limit'] ?? 20 );
		if ( $limit < 1 ) {
			WP_CLI::error( '--limit must be positive.' );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Explicit server-side operator query; no public reader exists.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT reference_code, created_at_gmt, surface, source_slot, scale, country, name_company, work_email, gclid, gbraid, wbraid, utm_campaign, analytics_consented, ads_consented FROM %i ORDER BY id DESC LIMIT %d', $wpdb->prefix . 'linker_lp_inquiries', $limit ), ARRAY_A );
		self::output( $assoc_args, $rows, array( 'reference_code', 'created_at_gmt', 'surface', 'source_slot', 'scale', 'country', 'name_company', 'work_email', 'gclid', 'gbraid', 'wbraid', 'utm_campaign', 'analytics_consented', 'ads_consented' ) );
	}

	/** Output table headers even when the ledger is empty.
	 *
	 * @param array<string,string>           $options CLI options.
	 * @param array<int,array<string,mixed>> $rows    Native query result.
	 * @param array<int,string>              $fields  Ordered columns.
	 */
	private static function output( array $options, array $rows, array $fields ): void {
		global $wpdb;
		if ( '' !== $wpdb->last_error ) {
			WP_CLI::error( 'Landing table read failed.' );
		}
		$format = $options['format'] ?? 'table';
		if ( ! in_array( $format, array( 'table', 'json' ), true ) ) {
			WP_CLI::error( '--format must be table or json.' );
		}
		WP_CLI\Utils\format_items( $format, $rows, $fields );
	}

	/**
	 * Validate a synthetic inquiry, read it back and roll it back. No notification is sent.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Mandatory rollback-only check.
	 *
	 * @subcommand verify-intake
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Options.
	 * @throws RuntimeException If storage or verification fails.
	 */
	public function verify_intake( array $args, array $assoc_args ): void {
		global $wpdb;
		if ( empty( $assoc_args['dry-run'] ) ) {
			WP_CLI::error( 'Use --dry-run to verify the landing inquiry.' );
		}
		// CLI injects a mail inspector directly. No global wp_mail filters or test-mode settings change.
		$source    = array(
			'surface'      => 'de',
			'source_slot'  => 'desk_form',
			'name_company' => 'Track A intake check',
			'work_email'   => 'lp-check@example.invalid',
			'gdpr'         => true,
			'gclid'        => 'EAIaIQobChMI_DRYRUN_VERIFY',
			'utm_campaign' => 'track_a_dry_run',
			'scale'        => '30-135kw',
			'country'      => 'DE',
		);
		$inquiries = $wpdb->prefix . 'linker_lp_inquiries';
		$stats     = $wpdb->prefix . 'linker_lp_daily_stats';
		$date      = Schema::day();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Native transaction reads the durable row, its aggregate and the post-rollback absence.
		$outer = new NativeTransaction();
		try {
			// Reserve this aggregate row until rollback so concurrent real submissions cannot alter the delta.
			if ( false === $wpdb->query( $wpdb->prepare( "INSERT INTO %i (stat_date,surface,click_kind,traffic_class) VALUES (%s,'de','gclid','human') ON DUPLICATE KEY UPDATE inquiries = inquiries", $stats, $date ) ) ) {
				throw new RuntimeException( 'Cannot read aggregate row.' );
			}
			$counter = static fn (): ?string => $wpdb->get_var( $wpdb->prepare( "SELECT inquiries FROM %i WHERE stat_date = %s AND surface = 'de' AND click_kind = 'gclid' AND traffic_class = 'human'", $stats, $date ) );
			$before  = $counter();
			$checked = false;
			$stored  = ( new InquiryEndpoint() )->persist(
				InquiryEndpoint::fields( $source ),
				null,
				static function ( Message $mail ) use ( &$checked, $source ): void {
					$checked = NativeOrigin::valid( $mail ) && $mail->is_internal() && in_array( 'Reply-To: ' . $source['work_email'], $mail->headers, true )
						&& array() !== $mail->to && 'linker_lp_team_notice' === $mail->origin['producer'] && $mail->origin['record'] > 0
						&& str_contains( $mail->subject, 'DLK-LP-' ) && str_contains( $mail->body, $source['gclid'] ) && str_contains( $mail->body, $source['utm_campaign'] );
				}
			);
			$row     = $wpdb->get_row( $wpdb->prepare( 'SELECT reference_code, gclid, utm_campaign FROM %i WHERE id = %d', $inquiries, $stored['id'] ), ARRAY_A );
			if ( ! $checked || null === $before || (int) $counter() !== (int) $before + 1 || ! is_array( $row ) || $row['reference_code'] !== $stored['reference'] || $row['gclid'] !== $source['gclid'] || $row['utm_campaign'] !== $source['utm_campaign'] ) {
				throw new RuntimeException( 'Landing intake readback failed.' );
			}
		} finally {
			$outer->rollback();
		}
		$remaining = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE reference_code = %s', $inquiries, $stored['reference'] ) );
		if ( '0' !== (string) $remaining ) {
			WP_CLI::error( 'Landing inquiry rollback was not confirmed.' );
		}
		// phpcs:enable
		WP_CLI::log( '{"ok":true,"rolled_back":true,"mail_sent":false}' );
	}
}

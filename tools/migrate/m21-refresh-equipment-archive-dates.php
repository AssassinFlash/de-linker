<?php
/**
 * Refresh the two assigned equipment archive pages at the actual release time.
 *
 * Run with WP-CLI.
 *
 * wp eval-file m21-refresh-equipment-archive-dates.php 2026-12-11T08:15:00+00:00
 * Repeat with the same release timestamp if the command needs to be retried.
 *
 * @package Linker\Migrate
 */

namespace Linker\Commerce\Migrate\M21ArchiveDates;

use DateTimeImmutable;
use Linker\Commerce\Mail\NativeTransaction;
use RuntimeException;
use WP_CLI;

/**
 * Refresh the two published archive pages and expire their sitemap dates.
 *
 * @param string[] $args Actual release time, including its offset.
 * @throws RuntimeException When either the release, the assignments or the readback is invalid.
 */
function run( array $args ): void {
	$release = DateTimeImmutable::createFromFormat( DATE_ATOM, $args[0] ?? '' );
	if ( ! $release || 1 !== count( $args ) || $release->format( DATE_ATOM ) !== $args[0] || $release->getTimestamp() > time() ) {
		throw new RuntimeException( 'Supply the actual release timestamp in ISO 8601 format with its UTC offset.' );
	}
	$gmt   = gmdate( 'Y-m-d H:i:s', $release->getTimestamp() );
	$local = get_date_from_gmt( $gmt );
	$pair  = pll_get_post_translations( (int) get_option( 'woocommerce_shop_page_id' ) );
	$en    = (int) ( $pair['en'] ?? 0 );
	$de    = (int) ( $pair['de'] ?? 0 );
	if ( ! $en || ! $de || $en === $de ) {
		throw new RuntimeException( 'Expected two distinct equipment archive pages.' );
	}
	$receipt = NativeTransaction::run(
		static function () use ( $en, $de, $gmt, $local ): array {
			global $wpdb;
			$before = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT ID, post_modified, post_modified_gmt FROM %i WHERE ID IN (%d,%d) AND post_type = 'page' AND post_status = 'publish' FOR UPDATE",
					$wpdb->posts,
					$en,
					$de
				),
				ARRAY_A
			);
			if ( 2 !== count( $before ) ) {
				throw new RuntimeException( 'Both assigned archive pages must be published.' );
			}
			$changed = $wpdb->query(
				$wpdb->prepare(
					'UPDATE %i SET post_modified = %s, post_modified_gmt = %s WHERE ID IN (%d,%d) AND post_modified_gmt < %s',
					$wpdb->posts,
					$local,
					$gmt,
					$en,
					$de,
					$gmt
				)
			);
			if ( false === $changed ) {
				throw new RuntimeException( 'Could not update the equipment archive timestamps.' );
			}
			return array(
				'before'      => $before,
				'release_gmt' => $gmt,
				'changed'     => $changed,
			);
		}
	);
	foreach ( array( $en, $de ) as $id ) {
		clean_post_cache( $id );
		$page = get_post( $id );
		if ( ! $page || $page->post_modified_gmt < $gmt ) {
			throw new RuntimeException( 'Equipment archive timestamp readback failed.' );
		}
		$receipt['after'][ $id ] = $page->post_modified_gmt;
	}
	$size = (int) apply_filters( 'seopress_sitemaps_max_posts_per_sitemap', 1000 ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- Read the existing SEOPress page size used in its transient names.
	foreach ( array_unique( array( 1000, $size ) ) as $limit ) {
		foreach ( array( 'product', 'page' ) as $type ) {
			delete_transient( "seopress_sitemap_lastmod_all_{$type}_{$limit}" );
		}
	}
	echo wp_json_encode( $receipt ) . "\n";
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	try {
		run( $args ?? array() );
	} catch ( \Throwable $error ) {
		WP_CLI::error( $error->getMessage() );
	}
}

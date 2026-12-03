<?php
/**
 * M3 origin data. Run with wp eval-file m3-search-routes.php snapshot,
 * apply <private-snapshot.json>, or restore <private-snapshot.json>.
 *
 * @package Linker\Migrate
 */

namespace Linker\Commerce\Migrate\MonitoringM3;

use Linker\Commerce\Mail\NativeTransaction;
use Linker\Commerce\Products\EngineeringReference;
use Linker\I18n\Translation\{Fields, HtmlTokenizer, Segmenter, State};
use RuntimeException;
use WP_CLI;

const RULES = array(
	1016 => array( 'products/battery-storage', '/product-category/residential-storage/res-batteries/', '/product-category/home-storage/' ),
	1017 => array( 'products/monitoring-accessories', '/product-category/ci-storage/ci-ems/', '/product-category/ems-monitoring/' ),
	1018 => array( 'applications', '/application/', '/solution/' ),
	1019 => array( 'applications/commercial-industrial', '/application/commercial-storage/', '/solution/commercial-storage/' ),
	1021 => array( 'products/hybrid-inverters', '/product-category/residential-storage/res-inverters/', '/product-category/inverters/' ),
	1022 => array( 'products/all-in-one-ess', '/product-category/residential-storage/res-batteries/', '/product-category/home-storage/' ),
	4716 => array( 'product/saj-ek90-hs5-10k-s3-x-10-kw-single-phase-all-in-one', '/product/saj-ek90-hs5-10k-s4-x-10-kw-single-phase-all-in-one/', '/product-category/inverters/' ),
	4717 => array( 'de/produkt/saj-ek90-hs5-10k-s3-x-10-kw-single-phase-all-in-one', '/de/produkt/saj-ek90-hs5-10k-s4-x-10-kw-single-phase-all-in-one/', '/de/produkt-kategorie/wechselrichter/' ),
);

const REDIRECT  = '_seopress_redirections_value';
const SEO_TITLE = '_seopress_titles_title';
const OLD_TITLE = 'Sungrow SH10RT & SH15T vs. GoodWe ETA-G20 & SAJ H2/HS3 %%sep%% %%sitetitle%%';
const NEW_TITLE = 'Sungrow SH10RT & SH15T, GoodWe ETA-G20 und SAJ H2/HS3 im Vergleich %%sep%% %%sitetitle%%';
const ACTION    = 13041;
const LOG_IDS   = array( 35774, 35775, 35779 );

/**
 * The records retained by the snapshot, with their primary keys and predicates.
 *
 * @return array<string,array{string,string,string}>
 */
function tables(): array {
	global $wpdb;
	return array(
		'issues'  => array( $wpdb->prefix . 'seopress_seo_issues', 'id', 'post_id = 8467 AND id BETWEEN 1 AND 12' ),
		'actions' => array( $wpdb->prefix . 'actionscheduler_actions', 'action_id', 'action_id = 13041' ),
		'logs'    => array( $wpdb->prefix . 'actionscheduler_logs', 'log_id', 'action_id = 13041 AND log_id IN (35774,35775,35779)' ),
	);
}

/**
 * Read the selected database rows with native column names.
 *
 * @param string $sql SQL assembled from this migration's fixed selectors.
 * @return list<array<string,string|null>>
 * @throws RuntimeException When the database cannot return the rows.
 */
function rows( string $sql ): array {
	global $wpdb;
	$result = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB -- Scoped operator query; identifiers and predicates are supplied by this migration.
	if ( '' !== $wpdb->last_error || ! is_array( $result ) ) {
		throw new RuntimeException( 'M3 could not read the expected database rows.' );
	}
	return array_values( $result );
}

/**
 * Identify the live rule and translation owners before touching their data.
 *
 * @throws RuntimeException When a rule, article, reference cable or job differs.
 */
function check_owners(): void {
	global $wpdb;
	$draft = get_post( 1015 );
	if ( ! $draft || 'seopress_404' !== $draft->post_type || 'products' !== $draft->post_title || 'draft' !== $draft->post_status ) {
		throw new RuntimeException( 'Rule 1015 is not the reviewed draft.' );
	}
	foreach ( RULES as $id => $rule ) {
		$post = get_post( $id );
		if ( ! $post || 'seopress_404' !== $post->post_type || 'publish' !== $post->post_status || $rule[0] !== $post->post_title ||
			'301' !== get_post_meta( $id, '_seopress_redirections_type', true ) || 'yes' !== get_post_meta( $id, '_seopress_redirections_enabled', true ) ) {
			throw new RuntimeException( esc_html( "Redirect rule $id has changed." ) );
		}
	}
	if ( EngineeringReference::CABLE !== EngineeringReference::role( 8467 ) ||
		9729 !== (int) pll_get_post( 9728, 'de' ) || 9439 !== (int) pll_get_post( 9365, 'de' ) ||
		'publish' !== get_post_status( 9729 ) || 'publish' !== get_post_status( 9439 ) ||
		'' === trim( (string) get_post_field( 'post_content', 9439 ) ) || State::SYNCED !== get_post_meta( 9365, State::STATUS, true ) ||
		'sungrow-sh10rt-sh15t-vs-goodwe-saj-vergleich' !== get_post_field( 'post_name', 9729 ) || OLD_TITLE !== get_post_meta( 9728, SEO_TITLE, true ) ) {
		throw new RuntimeException( 'Reference cable or translated article identity has changed.' );
	}
	$success = rows( "SELECT status, hook, args FROM {$wpdb->prefix}actionscheduler_actions WHERE action_id = 13040" );
	if ( 'complete' !== ( $success[0]['status'] ?? '' ) || 'linker_i18n_translate' !== $success[0]['hook'] || '["post",9365,false,1]' !== $success[0]['args'] ) {
		throw new RuntimeException( 'The matching translation job 13040 is not complete.' );
	}
}

/**
 * Capture the redirect targets, translated SEO title and its unit, and retired database rows.
 *
 * @return array<string,mixed>
 */
function current(): array {
	check_owners();
	$state = array( 'redirects' => array() );
	foreach ( RULES as $id => $rule ) {
		$state['redirects'][ $id ] = get_post_meta( $id, REDIRECT, true );
	}
	$state['title'] = get_post_meta( 9729, SEO_TITLE, true );
	$units          = ( new State() )->units( State::POST, 9729 );
	$state['unit']  = $units[ Fields::META . SEO_TITLE ] ?? null;
	foreach ( tables() as $key => list( $table, $pk, $selector ) ) {
		$state[ $key ] = rows( "SELECT * FROM $table WHERE $selector ORDER BY $pk" );
	}
	return $state;
}

/**
 * Derive the desired values from the private pre-deployment snapshot.
 *
 * @param array<string,mixed> $before Scoped origin preimage.
 * @return array<string,mixed>
 * @throws RuntimeException When the preimage does not contain the reviewed records.
 */
function target( array $before ): array {
	$after = $before;
	foreach ( RULES as $id => $rule ) {
		if ( $before['redirects'][ $id ] !== $rule[1] ) {
			throw new RuntimeException( esc_html( "Rule $id target differs from the reviewed source." ) );
		}
		$after['redirects'][ $id ] = $rule[2];
	}
	$segmenter = new Segmenter( new HtmlTokenizer() );
	$hashes    = $segmenter->text( OLD_TITLE )->hashes();
	if ( OLD_TITLE !== $before['title'] || $hashes !== $before['unit']['src'] || $hashes !== $before['unit']['out'] || $before['unit']['conflict'] ) {
		throw new RuntimeException( 'German title or its current translation baseline differs.' );
	}
	$action = $before['actions'][0] ?? array();
	if ( array_map( 'intval', array_column( $before['issues'], 'id' ) ) !== range( 1, 12 ) ||
		array_map( 'intval', array_column( $before['logs'], 'log_id' ) ) !== LOG_IDS ||
		(int) ( $action['action_id'] ?? 0 ) !== ACTION || 'failed' !== $action['status'] ||
		'linker_i18n_translate' !== $action['hook'] || '["post",9365,false,1]' !== $action['args'] ) {
		throw new RuntimeException( 'Reviewed SEO issue rows or failed translation job no longer match.' );
	}
	$after['title']       = NEW_TITLE;
	$after['unit']['out'] = $segmenter->text( NEW_TITLE )->hashes();
	$after['issues']      = array();
	$after['actions']     = array();
	$after['logs']        = array();
	return $after;
}

/** Serialize concurrent changes to the owned rows, then read their committed values. */
function lock_rows(): void {
	global $wpdb;
	$ids = implode( ',', array_merge( array_keys( RULES ), array( 9729 ) ) );
	rows( "SELECT meta_id FROM $wpdb->postmeta WHERE post_id IN ($ids) AND meta_key IN ('_seopress_redirections_value','_seopress_titles_title','_linker_i18n_units') FOR UPDATE" );
	foreach ( tables() as list( $table, $pk, $selector ) ) {
		rows( "SELECT $pk FROM $table WHERE $selector FOR UPDATE" );
	}
	foreach ( array_merge( array_keys( RULES ), array( 9728, 9729 ) ) as $id ) {
		wp_cache_delete( $id, 'post_meta' );
	}
}

/**
 * Apply or restore the selected database rows and the translated title's unit.
 *
 * @param array<string,mixed> $desired Scoped destination values.
 * @param bool                $restore Restore database rows from the preimage.
 * @throws RuntimeException When the database cannot restore or remove a record.
 */
function write_state( array $desired, bool $restore ): void {
	global $wpdb;
	foreach ( $desired['redirects'] as $id => $url ) {
		update_post_meta( $id, REDIRECT, $url );
	}
	update_post_meta( 9729, SEO_TITLE, wp_slash( $desired['title'] ) );
	$units                             = json_decode( get_post_meta( 9729, State::UNITS, true ), true, 512, JSON_THROW_ON_ERROR );
	$units[ Fields::META . SEO_TITLE ] = $desired['unit'];
	update_post_meta( 9729, State::UNITS, wp_slash( wp_json_encode( $units ) ) );
	$tables = tables();
	foreach ( $restore ? array( 'issues', 'actions', 'logs' ) : array( 'issues', 'logs', 'actions' ) as $key ) {
		list( $table, , $selector ) = $tables[ $key ];
		if ( $restore ) {
			foreach ( $desired[ $key ] as $row ) {
				if ( false === $wpdb->insert( $table, $row ) ) {
					throw new RuntimeException( esc_html( "Cannot restore $key." ) );
				}
			}
		} elseif ( false === $wpdb->query( "DELETE FROM $table WHERE $selector" ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Both identifiers and predicates come from the fixed table list.
			throw new RuntimeException( esc_html( "Cannot retire $key." ) );
		}
	}
}

/**
 * Print an origin snapshot or apply or restore its reviewed rows.
 *
 * @param string[] $args WP-CLI mode and optional private preimage path.
 * @throws RuntimeException When the arguments, preimage or stored data differ.
 */
function run( array $args ): void {
	$mode = $args[0] ?? '';
	if ( 'snapshot' === $mode && 1 === count( $args ) ) {
		$before = current();
		target( $before );
		$snapshot = array(
			'site'   => get_option( 'home' ),
			'before' => $before,
		);
		echo wp_json_encode( $snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WP-CLI writes the private JSON preimage to stdout.
		return;
	}
	if ( ! in_array( $mode, array( 'apply', 'restore' ), true ) || 2 !== count( $args ) || ! is_readable( $args[1] ) ) {
		throw new RuntimeException( 'Use snapshot, apply <snapshot.json> or restore <snapshot.json>.' );
	}
	$bytes = file_get_contents( $args[1] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local private recovery file.
	if ( false === $bytes ) {
		throw new RuntimeException( 'Cannot read the private snapshot.' );
	}
	$image = json_decode( $bytes, true, 512, JSON_THROW_ON_ERROR );
	if ( get_option( 'home' ) !== $image['site'] ) {
		throw new RuntimeException( 'Snapshot belongs to another site.' );
	}
	$before = $image['before'];
	$after  = target( $before );
	$result = NativeTransaction::run(
		static function () use ( $mode, $before, $after ): string {
			lock_rows();
			$now     = current();
			$restore = 'restore' === $mode;
			$desired = $restore ? $before : $after;
			if ( $now === $desired ) {
				return 'already current';
			}
			if ( ( $restore ? $after : $before ) !== $now ) {
				throw new RuntimeException( 'Scoped rows have changed since the snapshot.' );
			}
			write_state( $desired, $restore );
			if ( current() !== $desired ) {
				throw new RuntimeException( 'Scoped migration readback differs.' );
			}
			return 'applied';
		}
	);
	WP_CLI::success( $mode . ': ' . $result );
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	run( $args ?? array() );
}

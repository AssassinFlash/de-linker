<?php
/**
 * Serialize cookie-free tab claims and retire them once a cookie is available.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Genie;

/** Serialize cookie-free tab claims and retire them once a cookie is available. */
final class TabClaimStore {

	public const BROWSER_CLAIM_PREFIX        = 'linker_genie_browser_claim_';
	public const BROWSER_CLAIM_SECONDS       = 20;
	private const BROWSER_CLAIM_LOCK_SECONDS = 3;

	/**
	 * Use the same key factory as the conversation owner.
	 *
	 * @param \Closure $mint Generate a browser key on a cold claim.
	 * @phpstan-param \Closure(): string $mint
	 */
	public function __construct( private readonly \Closure $mint ) {}

	/**
	 * Drops this tab's cold claim once a request presents a browser cookie.
	 *
	 * The claim only joins cookieless first requests that have not stored
	 * Set-Cookie yet. A presented cookie means that epoch is established.
	 * A later cookieless request on the same tab is a new guest, not a
	 * sibling of the mint. Without an option store there is no row to close.
	 *
	 * Existence, not expiry, decides: `read_browser_claim()` returns '' for
	 * an expired row, and the previous expiry short-circuit kept expired
	 * rows out of the only deletion path a returning tab has — the human
	 * rhythm (a second request seconds later) leaked every row (#906).
	 * Rows whose tab never returns are reclaimed hourly (BrowserClaim).
	 *
	 * @param string $tab Client tab identity.
	 */
	public function close_browser_claim( string $tab ): void {
		if ( ! $this->claim_store_available() ) {
			return;
		}
		global $wpdb;
		$names = $this->browser_claim_options( $tab );
		// A sibling may have inserted its claim after this request cached an option miss.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One indexed existence read; ordinary cookie-bearing requests do not evict shared option caches.
		$exists = $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->options} WHERE option_name IN (%s, %s, %s) LIMIT 1", $names[0], $names[1], $names[2] ) );
		if ( null === $exists ) {
			return;
		}
		if ( ! $this->lock_browser_claim( $tab ) ) {
			$this->delete_browser_claim( $tab );
			return;
		}
		try {
			$this->delete_browser_claim( $tab );
		} finally {
			$this->unlock_browser_claim( $tab );
		}
	}

	/**
	 * Whether this process can close a claim row.
	 */
	private function claim_store_available(): bool {
		global $wpdb;
		return function_exists( 'delete_option' ) && is_object( $wpdb );
	}

	/**
	 * Removes this tab's claim so the next cookieless read mints again.
	 *
	 * @param string $tab Client tab identity.
	 */
	private function delete_browser_claim( string $tab ): void {
		$this->forget_browser_claim_cache( $tab );
		foreach ( $this->browser_claim_options( $tab ) as $name ) {
			delete_option( $name );
		}
		$this->forget_browser_claim_cache( $tab );
	}

	/**
	 * One browser key for every cookieless first request of this tab.
	 *
	 * The browser has not stored Set-Cookie yet, so the sibling request
	 * cannot present the key. The claim is the shared read. An existing
	 * cookie is never passed here.
	 *
	 * @param string $tab Client tab shared by the two requests.
	 */
	public function claimed_browser_key( string $tab ): string {
		$existing = $this->read_browser_claim( $tab );
		if ( '' !== $existing ) {
			return $existing;
		}
		if ( ! $this->lock_browser_claim( $tab ) ) {
			$this->forget_browser_claim_cache( $tab );
			$existing = $this->read_browser_claim( $tab );
			return '' !== $existing ? $existing : $this->publish_browser_claim( $tab );
		}
		try {
			$this->forget_browser_claim_cache( $tab );
			$existing = $this->read_browser_claim( $tab );
			if ( '' !== $existing ) {
				return $existing;
			}
			return $this->publish_browser_claim( $tab );
		} finally {
			$this->unlock_browser_claim( $tab );
		}
	}

	/**
	 * The unexpired key claimed for this tab, or '' when there is none.
	 *
	 * @param string $tab Client tab identity.
	 */
	private function read_browser_claim( string $tab ): string {
		foreach ( $this->browser_claim_options( $tab ) as $name ) {
			$stored = get_option( $name, false );
			if ( is_array( $stored ) && is_string( $stored['key'] ?? null ) && 1 === preg_match( '/^[0-9a-f]{32}$/', $stored['key'] ) && ( $stored['until'] ?? 0 ) >= time() ) {
				return $stored['key'];
			}
		}
		return '';
	}

	/**
	 * Publishes one key for this tab. The first writer wins.
	 *
	 * `add_option()` is INSERT … ON DUPLICATE KEY UPDATE: in the narrow
	 * window where a losing mint's existence check has not seen the
	 * winner's insert commit, its "add" would overwrite the winner's key,
	 * leaving two responses with different keys (#906 §4.4). INSERT IGNORE
	 * makes the loser fail instead, and the read-back below adopts the key
	 * that won. The update_option() fallback only rewrites a row the
	 * read-back cannot serve — one already expired or damaged, never a
	 * live winner.
	 *
	 * @param string $tab Client tab identity.
	 */
	private function publish_browser_claim( string $tab ): string {
		global $wpdb;
		$key   = ( $this->mint )();
		$names = $this->browser_claim_options( $tab );
		$name  = $names[0];
		$value = array(
			'key'   => $key,
			'until' => time() + self::BROWSER_CLAIM_SECONDS,
		);
		// Replace one retired sibling claim for each new one. Both boundaries use
		// the option_name index; activity in the two live periods stays untouched.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Indexed private expiry; expired period names cannot be read by an active request.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name >= %s AND option_name < %s ORDER BY option_name LIMIT 1", self::BROWSER_CLAIM_PREFIX . 't', substr( $names[1], 0, -32 ) ) );
		$this->forget_browser_claim_cache( $tab );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- first-writer-wins insert; the object cache is deliberately not consulted (see RateLimit).
		$inserted = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')",
				$name,
				maybe_serialize( $value )
			)
		);
		if ( 1 === $inserted ) {
			return $key;
		}
		$this->forget_browser_claim_cache( $tab );
		$existing = $this->read_browser_claim( $tab );
		if ( '' !== $existing ) {
			return $existing;
		}
		return update_option( $name, $value, false ) ? $key : $this->read_browser_claim( $tab );
	}

	/**
	 * Drops a miss recorded before the sibling's insert committed.
	 *
	 * @param string $tab Client tab identity.
	 */
	private function forget_browser_claim_cache( string $tab ): void {
		foreach ( $this->browser_claim_options( $tab ) as $name ) {
			wp_cache_delete( $name, 'options' );
		}
		wp_cache_delete( 'notoptions', 'options' );
	}

	/**
	 * The current or preceding period can contain a live claim. The unprefixed
	 * tab key reads an existing cold claim across a release.
	 *
	 * @param string $tab Client tab identity.
	 * @return list<string> Current, preceding and previous-format option names.
	 */
	private function browser_claim_options( string $tab ): array {
		$suffix = substr( hash( 'sha256', $tab ), 0, 32 );
		$period = intdiv( time(), self::BROWSER_CLAIM_SECONDS );
		return array(
			self::BROWSER_CLAIM_PREFIX . sprintf( 't%010d_', $period ) . $suffix,
			self::BROWSER_CLAIM_PREFIX . sprintf( 't%010d_', $period - 1 ) . $suffix,
			self::BROWSER_CLAIM_PREFIX . $suffix,
		);
	}

	/**
	 * Serialises the cold mint. GET_LOCK is server-wide, so the name includes
	 * the database. Names are at most 64 characters (MySQL 8.0 reference
	 * manual, GET_LOCK); the sha256 is 64 hex characters.
	 *
	 * @param string $tab Client tab identity.
	 */
	private function lock_browser_claim( string $tab ): bool {
		global $wpdb;
		$name = $this->browser_claim_lock_name( $tab );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- named lock, not table data.
		$got = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, self::BROWSER_CLAIM_LOCK_SECONDS ) );
		return '1' === (string) $got;
	}

	/**
	 * Releases the cold-mint lock acquired by this connection.
	 *
	 * @param string $tab Client tab identity.
	 */
	private function unlock_browser_claim( string $tab ): void {
		global $wpdb;
		$name = $this->browser_claim_lock_name( $tab );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- releases the named lock lock_browser_claim() acquired.
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
	}

	/**
	 * The MySQL name of this tab's cold-mint lock.
	 *
	 * @param string $tab Client tab identity.
	 */
	private function browser_claim_lock_name( string $tab ): string {
		global $wpdb;
		$database = '';
		if ( isset( $wpdb->dbname ) && is_string( $wpdb->dbname ) && '' !== $wpdb->dbname ) {
			$database = $wpdb->dbname;
		} elseif ( defined( 'DB_NAME' ) ) {
			$database = (string) constant( 'DB_NAME' );
		}
		$prefix = isset( $wpdb->prefix ) && is_string( $wpdb->prefix ) ? $wpdb->prefix : '';
		return hash( 'sha256', $database . '/' . $prefix . self::BROWSER_CLAIM_PREFIX . $tab );
	}
}

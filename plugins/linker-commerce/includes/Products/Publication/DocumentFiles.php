<?php
/**
 * Managed technical-document paths. Content identity never grants access.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Products\Publication;

/** Resolve only real PDF files inside this site's uploads directory. */
final class DocumentFiles {
	/** Derived hashes for stable files in the most recent full manifest. */
	private const HASH_CACHE_OPTION = 'linker_publication_document_hashes_v1';

	/**
	 * Byte hashes live only within one authority assembly, never across reads.
	 *
	 * @var array<string,string>
	 */
	private static array $hashes = array();

	/** The same hosted URL may be cited by many models in one authority read.
	 *
	 * @var array<string,array{path:string,url:string,relative:string,blob_sha256:string}|null>
	 */
	private static array $resolved = array();

	/**
	 * Whether the current authority assembly owns the bounded hash cache.
	 *
	 * @var bool
	 */
	private static bool $reading = false;

	/**
	 * Hashes of stable files already read in this request.
	 *
	 * One request can assemble the authority more than once; the documents are
	 * often unchanged. Keep the latest reusable identity per path.
	 *
	 * @var array<string,array{identity:string,sha:string}>
	 */
	private static array $verified = array();

	/** Exact attachment URLs for one full read. Ambiguous paths use WordPress's native resolver.
	 *
	 * @var array<string,int|null>|null
	 */
	private static ?array $attachment_ids = null;

	/**
	 * Stable hashes loaded for this manifest.
	 *
	 * @var array<array-key,mixed>
	 */
	private static array $cached = array();

	/**
	 * Stable hashes actually encountered in this manifest.
	 *
	 * @var array<string,array{identity:string,sha:string}>
	 */
	private static array $seen = array();

	/**
	 * Whether this authority assembly may reuse cross-request byte hashes.
	 *
	 * @var bool
	 */
	private static bool $cache_manifest = false;

	/**
	 * Whether this read is a partial projection (merge, never shrink, the cache).
	 *
	 * @var bool
	 */
	private static bool $partial = false;

	/**
	 * Whether to batch exact attachment matches independently of hash retention.
	 *
	 * @var bool
	 */
	private static bool $batch_attachments = false;

	/**
	 * Begin a fresh authority assembly.
	 *
	 * @param bool $cache_manifest Reuse byte hashes across requests.
	 * @param bool $partial        A partial projection (library/FAQ read), not
	 *                             the full manifest: its write-back merges into
	 *                             the shared cache instead of replacing it, so
	 *                             the files it did not touch stay cached.
	 * @param bool $batch_attachments Also batch exact attachment matches on a scoped catalogue read.
	 */
	public static function begin_read( bool $cache_manifest = false, bool $partial = false, bool $batch_attachments = false ): void {
		self::$hashes            = array();
		self::$resolved          = array();
		self::$reading           = true;
		self::$cache_manifest    = $cache_manifest;
		self::$partial           = $partial;
		self::$batch_attachments = ! $partial || $batch_attachments;
		self::$attachment_ids    = null;
		self::$seen              = array();
		$cached                  = $cache_manifest ? get_option( self::HASH_CACHE_OPTION, array() ) : array();
		self::$cached            = is_array( $cached ) ? $cached : array();
	}

	/**
	 * Release this read without publishing a partial inventory after an error.
	 *
	 * @param bool $complete Whether the requested projection finished successfully.
	 */
	public static function end_read( bool $complete = true ): void {
		if ( $complete && self::$cache_manifest ) {
			// A full manifest forgets removed files; a partial projection merges
			// into the shared cache so its own subset cannot shrink it.
			ksort( self::$seen );
			ksort( self::$cached );
			$store = self::$partial ? array_replace( self::$cached, self::$seen ) : self::$seen;
			if ( $store !== self::$cached ) {
				update_option( self::HASH_CACHE_OPTION, $store, false );
			}
		}
		self::$hashes            = array();
		self::$resolved          = array();
		self::$cached            = array();
		self::$seen              = array();
		self::$attachment_ids    = null;
		self::$cache_manifest    = false;
		self::$partial           = false;
		self::$batch_attachments = false;
		self::$reading           = false;
	}

	/**
	 * Resolve a managed local PDF, never an arbitrary local file.
	 *
	 * @param string $url Hosted URL.
	 * @return array{path:string,url:string,relative:string,blob_sha256:string}|null
	 */
	public static function resolve( string $url ): ?array {
		if ( self::$reading && array_key_exists( $url, self::$resolved ) ) {
			return self::$resolved[ $url ];
		}
		$file   = self::locate( $url );
		$sha    = null === $file ? false : self::checksum( $file['path'] );
		$result = null !== $file && false !== $sha ? $file + array( 'blob_sha256' => $sha ) : null;
		if ( self::$reading ) {
			self::$resolved[ $url ] = $result;
		}
		return $result;
	}

	/**
	 * Byte checksum for a path, read once per unchanged file in this request.
	 *
	 * @param string $path Resolved local path.
	 * @return string|false
	 */
	private static function checksum( string $path ): string|false {
		if ( self::$reading && isset( self::$hashes[ $path ] ) ) {
			return self::$hashes[ $path ];
		}
		// PHP stat timestamps have whole-second precision. Reuse across authority
		// reads only after that change interval has closed, using a fresh stat.
		clearstatcache( false, $path );
		$now  = time();
		$stat = stat( $path );
		if ( false === $stat ) {
			return false;
		}
		$identity  = implode( ':', array( $stat['dev'], $stat['ino'], $stat['size'], $stat['mtime'], $stat['ctime'] ) );
		$key       = $stat['ctime'] < $now && $stat['mtime'] < $now ? $identity : null;
		$cache_key = hash( 'sha256', $path );
		$known     = self::$verified[ $path ] ?? ( self::$cache_manifest ? self::$cached[ $cache_key ] ?? null : null );
		$stable    = false;
		if ( null !== $key && is_array( $known ) && ( $known['identity'] ?? null ) === $key && is_string( $known['sha'] ?? null ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $known['sha'] ) ) {
			$sha    = $known['sha'];
			$stable = true;
		} else {
			$sha = hash_file( 'sha256', $path );
			if ( false !== $sha ) {
				// A changed file has no usable digest for this read or a later one.
				clearstatcache( false, $path );
				$after = stat( $path );
				if ( false === $after || implode( ':', array( $after['dev'], $after['ino'], $after['size'], $after['mtime'], $after['ctime'] ) ) !== $identity ) {
					return false;
				}
				if ( null !== $key ) {
					self::$verified[ $path ] = array(
						'identity' => $key,
						'sha'      => $sha,
					);
					$stable                  = true;
				}
			}
		}
		if ( self::$cache_manifest && $stable ) {
			self::$seen[ $cache_key ] = array(
				'identity' => $key,
				'sha'      => $sha,
			);
		}
		if ( self::$reading && false !== $sha ) {
			self::$hashes[ $path ] = $sha;
		}
		return $sha;
	}

	/**
	 * Batch WordPress's exact _wp_attached_file matches when reading all catalog PDFs.
	 * Non-exact paths and custom lookup filters retain WordPress resolution.
	 *
	 * @param mixed  $existing Earlier attachment resolution.
	 * @param string $url Public file URL.
	 * @return mixed Attachment ID or the existing filter result.
	 * @throws \RuntimeException When native attachment permissions cannot be read.
	 */
	public static function manifest_attachment_id( mixed $existing, string $url ): mixed {
		if ( null !== $existing || ! self::$reading || ! self::$cache_manifest || ! self::$batch_attachments || has_filter( 'attachment_url_to_postid' ) ) {
			return $existing;
		}
		if ( null === self::$attachment_ids ) {
			global $wpdb;
			$base                 = rtrim( wp_get_upload_dir()['baseurl'], '/' ) . '/';
			self::$attachment_ids = array();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Same rows as the native attachment resolver, bulk-read once for the current authority assembly.
			$rows = $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value LIKE '%.pdf'" );
			if ( '' !== $wpdb->last_error ) {
				throw new \RuntimeException( 'Current document attachments could not be read.' );
			}
			foreach ( $rows as $row ) {
				$key                          = $base . $row->meta_value;
				self::$attachment_ids[ $key ] = array_key_exists( $key, self::$attachment_ids ) ? null : (int) $row->post_id;
			}
			_prime_post_caches( array_values( array_filter( self::$attachment_ids ) ), false, true );
		}
		return self::$attachment_ids[ $url ] ?? $existing;
	}

	/**
	 * Validate a current hosted path without claiming its content version.
	 *
	 * Listing metadata needs a readable managed PDF; cited facts and downloads
	 * still call resolve() to inspect the actual bytes.
	 *
	 * @param string $url Hosted URL.
	 * @return array{path:string,url:string,relative:string}|null
	 */
	public static function locate( string $url ): ?array {
		return self::locate_file( $url, false );
	}

	/**
	 * Find a unique filename spelling in the requested uploads directory.
	 *
	 * @param string $url Hosted URL.
	 * @return array{path:string,url:string,relative:string}|null
	 */
	public static function locate_case_insensitive( string $url ): ?array {
		return self::locate_file( $url, true );
	}

	/**
	 * Locate a PDF inside the public uploads boundary.
	 *
	 * @param string $url Hosted URL.
	 * @param bool   $match_case_variant Look up the on-disk spelling of the filename.
	 * @return array{path:string,url:string,relative:string}|null
	 */
	private static function locate_file( string $url, bool $match_case_variant ): ?array {
		$uploads = wp_upload_dir();
		$parts   = wp_parse_url( $url );
		if ( ! is_array( $parts ) || isset( $parts['query'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return null;
		}
		$hosts = array_filter( array( wp_parse_url( home_url(), PHP_URL_HOST ), wp_parse_url( $uploads['baseurl'], PHP_URL_HOST ), 'de-linker.com', 'www.de-linker.com' ) );
		if ( isset( $parts['host'] ) && ! in_array( strtolower( $parts['host'] ), $hosts, true ) ) {
			return null;
		}
		$path = rawurldecode( $parts['path'] ?? '' );
		$base = rawurldecode( (string) wp_parse_url( $uploads['baseurl'], PHP_URL_PATH ) );
		if ( '' === $base || ! str_starts_with( $path, rtrim( $base, '/' ) . '/' ) || str_contains( $path, "\0" ) || str_contains( $path, '\\' ) ) {
			return null;
		}
		$relative = substr( $path, strlen( rtrim( $base, '/' ) ) + 1 );
		if ( in_array( '..', explode( '/', $relative ), true ) || in_array( '.', explode( '/', $relative ), true ) || 'pdf' !== strtolower( pathinfo( $relative, PATHINFO_EXTENSION ) ) ) {
			return null;
		}
		// Private inquiries, reports and uploads have their own owner gate.
		if ( preg_match( '#(?:^|/)(?:linker-private|linker-proformas|linker-reports|linker-genie|proforma|solution-reports|genie-uploads)(?:/|$)#i', $relative ) ) {
			return null;
		}
		$root = realpath( $uploads['basedir'] );
		if ( false === $root ) {
			return null;
		}
		if ( $match_case_variant ) {
			$folder = dirname( $relative );
			$dir    = realpath( $root . '/' . $folder );
			if ( false === $dir || ( $dir !== $root && ! str_starts_with( $dir, $root . DIRECTORY_SEPARATOR ) ) || ! is_dir( $dir ) || ! is_readable( $dir ) ) {
				return null;
			}
			$name    = basename( $relative );
			$entries = scandir( $dir, SCANDIR_SORT_NONE );
			$matches = array_filter( false !== $entries ? $entries : array(), static fn( string $entry ): bool => 0 === strcasecmp( $entry, $name ) );
			if ( 1 !== count( $matches ) ) {
				return null;
			}
			$relative = ( '.' === $folder ? '' : $folder . '/' ) . reset( $matches );
		}
		$file = realpath( $root . '/' . $relative );
		if ( false === $file || ! str_starts_with( $file, $root . DIRECTORY_SEPARATOR ) || ! is_file( $file ) || ! is_readable( $file ) ) {
			return null;
		}
		return array(
			'path'     => $file,
			'relative' => $relative,
			'url'      => rtrim( $uploads['baseurl'], '/' ) . '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $relative ) ) ),
		);
	}

	/**
	 * A URL's stable identity, independent of content bytes.
	 *
	 * @param string $url Hosted URL.
	 */
	public static function id( string $url ): string {
		$path = wp_parse_url( $url, PHP_URL_PATH );
		return 'doc-' . hash( 'sha256', rawurldecode( is_string( $path ) ? $path : '' ) );
	}
}

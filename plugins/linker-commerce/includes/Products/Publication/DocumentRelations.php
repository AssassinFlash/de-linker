<?php
/**
 * Woo document associations and permissions for an original hosted PDF.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Products\Publication;

use Linker\Commerce\Products\SelectionFacts;

/** Resolve managed and legacy links in their authored order, retaining the first valid alias set. */
final class DocumentRelations {
	public const LIBRARY_PAGE_OPTION = 'linker_document_library_page_id';
	public const DOCUMENTS_META_KEY  = '_linker_documents';

	/**
	 * Identify the current sales products behind this authorized public file.
	 *
	 * @phpstan-impure
	 * @param array<string,string> $file Resolved hosted PDF.
	 * @return array{allowed:true,owner_ids:list<int>,cache_tags:list<string>,language:string}|null
	 */
	public static function authorize_document( array $file ): ?array {
		NativeProducts::refresh_runtime();
		DocumentFiles::begin_read();
		try {
			return self::document_authorization_in_current_read( $file );
		} finally {
			DocumentFiles::end_read();
		}
	}

	/**
	 * Preserve manifest association order and alias permission for this PDF.
	 *
	 * @param array<string,string> $file The caller's resolved hosted PDF.
	 * @return array{allowed:true,owner_ids:list<int>,cache_tags:list<string>,language:string}|null
	 */
	private static function document_authorization_in_current_read( array $file ): ?array {
		$target     = DocumentFiles::id( $file['url'] );
		$rows       = array();
		$candidates = array();
		$sources    = array();
		$ids        = NativeProducts::candidate_ids();
		// Woo's shop base and the document library are read by the native permalink filters.
		$route_pages = array_filter( array( (int) get_option( 'woocommerce_shop_page_id' ), (int) get_option( self::LIBRARY_PAGE_OPTION ) ) );
		_prime_post_caches( array_merge( $ids, $route_pages ), true, true );
		$canonical_ids = array_map( NativeProducts::canonical_id( ... ), $ids );
		$other_sources = array_values( array_unique( array_diff( $canonical_ids, $ids ) ) );
		if ( $other_sources ) {
			_prime_post_caches( $other_sources, true, true );
		}
		$attachment_ids = array();
		foreach ( $ids as $index => $locale_id ) {
			$id = $canonical_ids[ $index ];
			if ( array_key_exists( $id, $sources ) || ! NativeProducts::published_in_current_read( $locale_id ) ) {
				continue;
			}
			$downloads      = self::legacy_downloads( $id );
			$sources[ $id ] = $downloads;
			foreach ( $downloads ?? array() as $download ) {
				$attachment_id = (int) ( $download['download_file'] ?? 0 );
				if ( $attachment_id > 0 ) {
					$attachment_ids[ $attachment_id ] = true;
				}
			}
		}
		if ( $attachment_ids ) {
			_prime_post_caches( array_keys( $attachment_ids ), false, true );
		}
		foreach ( $sources as $id => $downloads ) {
			foreach ( self::source_document_rows( $id, $downloads ) as $row ) {
				if ( false === ( $row['active'] ?? true ) || '0' === (string) ( $row['active'] ?? '1' ) ) {
					continue;
				}
				$identity = DocumentFiles::id( (string) ( $row['url'] ?? '' ) );
				$rows[]   = array( $id, $identity, $row );
				if ( $identity === $target ) {
					$candidates[ $identity ] = true;
				}
				foreach ( (array) ( $row['aliases'] ?? array() ) as $url ) {
					if ( is_string( $url ) && DocumentFiles::id( $url ) === $target ) {
						$candidates[ $identity ] = true;
					}
				}
			}
		}
		$allowed     = array();
		$owners      = array();
		$permissions = array();
		$products    = array();
		$files       = array( $file['url'] => $file['relative'] );
		$language    = '';
		foreach ( $rows as [ $id, $identity, $row ] ) {
			if ( ! isset( $candidates[ $identity ] ) || false === ( $allowed[ $identity ] ?? null ) ) {
				continue;
			}
			$primary = DocumentFiles::resolve( (string) ( $row['url'] ?? '' ) );
			if ( null === $primary || ! self::attachment_allows( $primary['url'], $permissions ) ) {
				continue;
			}
			// Only the first public record for a primary URL determines its aliases.
			$allowed[ $identity ] ??= self::document_matches( $file, $primary, $row, $target, $permissions );
			if ( $allowed[ $identity ] ) {
				$files[ $primary['url'] ] = $primary['relative'];
				$products[ $id ]          = true;
				if ( '' === $language ) {
					$language = (string) ( $row['lang'] ?? '' );
				}
				if ( '' === NativeProducts::role( $id ) ) {
					$owners[ $id ] = true;
				}
			}
		}
		if ( ! in_array( true, $allowed, true ) ) {
			return null;
		}
		$tags = array( 'LK.pdf' );
		foreach ( $files as $url => $relative ) {
			$tags[]     = DocumentCache::path_tag( $relative );
			$attachment = $permissions[ $url ]['id'];
			if ( $attachment > 0 ) {
				$tags[] = 'LK.att.' . $attachment;
			}
		}
		// The native candidates include both translations. A shared primary or alias
		// must be evicted by any authorizing product, including engineering references.
		foreach ( $ids as $index => $locale_id ) {
			$source = $canonical_ids[ $index ];
			if ( isset( $products[ $source ] ) ) {
				$tags[] = 'LK.prod.' . $locale_id;
				$tags[] = 'LK.prod.' . $source;
			}
		}
		$ids = array_keys( $owners );
		sort( $ids, SORT_NUMERIC );
		return array(
			'allowed'    => true,
			'owner_ids'  => $ids,
			'cache_tags' => array_values( array_unique( $tags ) ),
			'language'   => $language,
		);
	}

	/**
	 * Match the requested bytes against the primary file or one of its published aliases.
	 *
	 * @param array<string,string>                     $file Requested file.
	 * @param array<string,string>                     $primary Primary document.
	 * @param array<string,mixed>                      $row First authorized primary record.
	 * @param string                                   $target Requested document identity.
	 * @param array<string,array{id:int,allowed:bool}> $permissions Attachment permissions within this read.
	 */
	private static function document_matches( array $file, array $primary, array $row, string $target, array &$permissions ): bool {
		if ( $primary['url'] === $file['url'] && $primary['blob_sha256'] === $file['blob_sha256'] ) {
			return true;
		}
		foreach ( (array) ( $row['aliases'] ?? array() ) as $url ) {
			if ( ! is_string( $url ) || DocumentFiles::id( $url ) !== $target ) {
				continue;
			}
			$alias = DocumentFiles::resolve( $url );
			if ( null !== $alias && $alias['url'] === $file['url'] && $alias['blob_sha256'] === $primary['blob_sha256'] && $alias['blob_sha256'] === $file['blob_sha256'] && self::attachment_allows( $alias['url'], $permissions ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Canonical Woo-maintained associations.
	 *
	 * @param int $id Product ID.
	 * @return list<array<string,mixed>>
	 */
	public static function document_rows( int $id ): array {
		$id = NativeProducts::canonical_id( $id );
		return self::source_document_rows( $id, self::legacy_downloads( $id ) );
	}

	/**
	 * Legacy attachment rows in their authored order, or null when Woo directly manages the relations.
	 *
	 * @param int $id Canonical product ID.
	 * @return list<array<string,mixed>>|null
	 */
	private static function legacy_downloads( int $id ): ?array {
		if ( '1' === get_post_meta( $id, '_linker_documents_managed', true ) ) {
			return null;
		}
		$downloads = array();
		foreach ( array( '_tv_legacy_acf_json', '_linker_de_acf_json' ) as $key ) {
			$raw = get_post_meta( $id, $key, true );
			$acf = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
			foreach ( is_array( $acf ) && is_array( $acf['downloads'] ?? null ) ? $acf['downloads'] : array() as $download ) {
				if ( is_array( $download ) ) {
					$downloads[] = $download;
				}
			}
		}
		return $downloads;
	}

	/**
	 * Resolve the current product relations and any legacy attachment URLs.
	 *
	 * @param int                            $id Canonical product ID.
	 * @param list<array<string,mixed>>|null $downloads Legacy rows, or null for managed relations.
	 * @return list<array<string,mixed>>
	 */
	private static function source_document_rows( int $id, ?array $downloads ): array {
		$rows = get_post_meta( $id, self::DOCUMENTS_META_KEY, true );
		if ( is_string( $rows ) ) {
			$rows = json_decode( $rows, true );
		}
		$rows = is_array( $rows ) ? array_values( array_filter( $rows, 'is_array' ) ) : array();
		if ( null === $downloads ) {
			return $rows;
		}
		$urls      = array_column( $rows, 'url' );
		$figures   = get_post_meta( $id, SelectionFacts::FIGURES_META_KEY, true );
		$figures   = is_string( $figures ) ? json_decode( $figures, true ) : $figures;
		$citations = array();
		foreach ( is_array( $figures ) ? $figures : array() as $figure ) {
			if ( is_array( $figure ) && is_string( $figure['citation']['url'] ?? null ) ) {
				$citations[] = $figure['citation']['url'];
			}
		}
		foreach ( array( '_delinker_datasheet_url', '_delinker_manual_url' ) as $key ) {
			$legacy = get_post_meta( $id, $key, true );
			if ( is_string( $legacy ) && '' !== $legacy ) {
				$citations[] = $legacy;
			}
		}
		foreach ( $downloads as $download ) {
			$url = wp_get_attachment_url( (int) ( $download['download_file'] ?? 0 ) );
			if ( is_string( $url ) && ! in_array( $url, $urls, true ) ) {
				$rows[] = array(
					'url'   => $url,
					'title' => (string) ( $download['download_title'] ?? '' ),
					'type'  => (string) ( $download['download_type'] ?? 'document' ),
					'lang'  => (string) ( $download['download_language'] ?? '' ),
					'role'  => (string) ( $download['download_role'] ?? '' ),
				);
				$urls[] = $url;
			}
		}
		foreach ( array_unique( $citations ) as $url ) {
			if ( ! in_array( $url, $urls, true ) ) {
				$rows[] = array(
					'url'   => $url,
					'title' => '',
					'type'  => 'document',
					'lang'  => '',
				);
			}
		}
		return $rows;
	}

	/**
	 * A media-level withdrawal applies to every relation of that attachment.
	 *
	 * @param string                                   $url Hosted document URL.
	 * @param array<string,array{id:int,allowed:bool}> $permissions Decisions for this assembly only.
	 */
	public static function attachment_allows( string $url, array &$permissions ): bool {
		if ( ! array_key_exists( $url, $permissions ) ) {
			$id                  = attachment_url_to_postid( $url );
			$permissions[ $url ] = array(
				'id'      => $id,
				'allowed' => 0 === $id || ! in_array( get_post_meta( $id, '_linker_document_public', true ), array( '0', 0, false ), true ),
			);
		}
		return $permissions[ $url ]['allowed'];
	}
}

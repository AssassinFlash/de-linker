<?php
/**
 * Product download labels, permissions and language ordering.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Products;

use Linker\Commerce\Products\Publication\DocumentFiles;

/** Build a product-to-file index only for a register that reads many products. */
final class PublishedDownloads implements DownloadReader {
	/**
	 * Current register assembly.
	 *
	 * @var array<string,mixed>|null
	 */
	private ?array $manifest = null;

	/**
	 * Product locales allowed in the current assembly.
	 *
	 * @var array<int,true>
	 */
	private array $published = array();

	/**
	 * Shared labels by canonical product.
	 *
	 * @var array<int,list<array{title:string,url:string,type:string,role:string,language:string}>>
	 */
	private array $rows = array();

	/**
	 * Build the reverse index once per assembly. No index survives a library call.
	 *
	 * @param int                 $product_id Product ID.
	 * @param array<string,mixed> $manifest Current authority assembly.
	 * @return list<array{title:string,url:string,type:string,role:string,language:string}>
	 */
	public function downloads( int $product_id, array $manifest ): array {
		if ( $manifest !== $this->manifest ) {
			$this->published = array();
			$this->rows      = array();
			foreach ( $manifest['products'] as $product ) {
				foreach ( $product['published_locale_ids'] as $id ) {
					if ( is_int( $id ) ) {
						$this->published[ $id ] = true;
					}
				}
			}
			foreach ( $manifest['documents'] as $document ) {
				$row = self::label( $document );
				foreach ( $document['product_ids'] as $id ) {
					if ( is_int( $id ) ) {
						$this->rows[ $id ][] = $row;
					}
				}
			}
			$this->manifest = $manifest;
		}
		if ( ! isset( $this->published[ $product_id ] ) ) {
			return array();
		}
		return self::by_language( $this->rows[ Publication::canonical_id( $product_id ) ] ?? array() );
	}

	/**
	 * Single product consumers only need the labels for their own model.
	 *
	 * @param int                 $product_id Localized product ID.
	 * @param array<string,mixed> $manifest Current authority assembly.
	 * @return list<array{title:string,url:string,type:string,role:string,language:string}>
	 */
	public static function for_product( int $product_id, array $manifest ): array {
		if ( ! Publication::published_in_manifest( $product_id, $manifest ) ) {
			return array();
		}
		$id        = Publication::canonical_id( $product_id );
		$documents = array();
		foreach ( $manifest['documents'] as $document ) {
			if ( in_array( $id, $document['product_ids'], true ) ) {
				$documents[] = self::label( $document );
			}
		}
		return self::by_language( $documents );
	}

	/**
	 * Project only the fields shared by register entries and product links.
	 *
	 * @param array<string,mixed> $document Authorized document relation.
	 * @return array{title:string,url:string,type:string,role:string,language:string}
	 */
	private static function label( array $document ): array {
		return array(
			'title'    => $document['title'],
			'url'      => $document['url'],
			'type'     => $document['type'],
			'role'     => $document['role'] ?? '',
			'language' => $document['lang'],
		);
	}

	/**
	 * Use this product's own labels when the template has no supplied assembly.
	 *
	 * @param int $product_id Localized product ID.
	 * @return list<array{title:string,url:string,type:string,role:string,language:string}>
	 */
	public static function native( int $product_id ): array {
		if ( ! Publication::is_published( $product_id ) ) {
			return array();
		}
		// Download links consume current listing metadata, not product revisions
		// or preparation state. The original PDF gate still authorizes its bytes.
		$id        = Publication::canonical_id( $product_id );
		$documents = array();
		$manifest  = Publication::product_library_read( $id );
		// Shared identities grant permission; the product's own maintained
		// rows supply its display fields and within-type ordering.
		$allowed = array();
		foreach ( $manifest['documents'] as $document ) {
			if ( in_array( $id, $document['product_ids'], true ) ) {
				$allowed[ $document['document_id'] ] = $document;
			}
		}
		foreach ( Publication::document_rows( $id ) as $row ) {
			if ( false === ( $row['active'] ?? true ) || '0' === (string) ( $row['active'] ?? '1' ) ) {
				continue;
			}
			$file = DocumentFiles::locate( (string) ( $row['url'] ?? '' ) );
			$key  = null === $file ? '' : DocumentFiles::id( $file['url'] );
			if ( ! isset( $allowed[ $key ] ) ) {
				continue;
			}
			$documents[] = array(
				'title'    => (string) ( $row['title'] ?? '' ),
				'url'      => $allowed[ $key ]['url'],
				'type'     => (string) ( $row['type'] ?? 'document' ),
				'role'     => (string) ( $row['role'] ?? '' ),
				'language' => (string) ( $row['lang'] ?? '' ),
			);
			unset( $allowed[ $key ] );
		}
		return self::by_language( $documents );
	}

	/**
	 * Preserve the publisher's sequence within each language group.
	 *
	 * @param list<array{title:string,url:string,type:string,role:string,language:string}> $documents Authorized documents.
	 * @return list<array{title:string,url:string,type:string,role:string,language:string}>
	 */
	public static function by_language( array $documents ): array {
		if ( ! ProductLanguage::is_de() || count( $documents ) < 2 ) {
			return $documents;
		}
		$groups = array();
		foreach ( $documents as $document ) {
			$groups[ self::locale_rank( $document['language'], 'de' ) ][] = $document;
		}
		ksort( $groups );
		return array_merge( ...$groups );
	}

	/**
	 * Within a document type and edition, prefer the visitor's language.
	 *
	 * @param string $language Published language or regional edition.
	 * @param string $page     Requested visitor language.
	 */
	public static function locale_rank( string $language, string $page ): int {
		$language = self::language( $language );
		$en       = in_array( $language, array( 'EN', 'EN-EU', 'EN-GB', 'EU' ), true );
		$de       = in_array( $language, array( 'DE', 'DE-DE' ), true );
		if ( 'de' === $page ? $de : $en ) {
			return 0;
		}
		if ( in_array( $language, array( 'MUL', 'DE/EN', 'EN/DE' ), true ) ) {
			return 1;
		}
		if ( $en || $de ) {
			return 2;
		}
		return 'EN-AU' === $language ? 4 : 3;
	}

	/**
	 * A document language as stored: `DE`, `EN`, `MUL` (multilingual) or the
	 * combined `DE/EN` / `EN/DE`; a product that states none reads `EN`.
	 *
	 * @param string $stored Stored language.
	 */
	public static function language( string $stored ): string {
		$value = strtoupper( trim( $stored ) );
		return match ( $value ) {
			'MULTI', 'MULTILINGUAL' => 'MUL',
			''                      => 'EN',
			default                 => $value,
		};
	}
}

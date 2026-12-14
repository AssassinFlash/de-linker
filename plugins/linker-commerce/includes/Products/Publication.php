<?php
/**
 * WooCommerce is the sole authority for current product/document permission.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Products;

use Linker\Commerce\Products\Publication\CatalogRead;
use Linker\Commerce\Products\Publication\ContentRevision;
use Linker\Commerce\Products\Publication\DocumentRelations;
use Linker\Commerce\Products\Publication\NativeProducts;
use Linker\Commerce\Products\Publication\LoadedProducts;
use Linker\Commerce\Products\Publication\EvidenceBindings;

/** A current read; no TTL, index or preparation acknowledgement grants access. */
final class Publication {
	/** English page assigned the document library template during presentation sync. */
	public const LIBRARY_PAGE_OPTION = DocumentRelations::LIBRARY_PAGE_OPTION;

	/** Exact whitespace-normalized Unicode-boundary matching contract. */
	public const IDENTITY_PROTOCOL = 'native-model-identification-v1';

	/**
	 * Opaque identity of all native model permissions, including unavailable labels.
	 *
	 * @param array<string,array{status:'published',product_id:int}|array{status:'unavailable'}> $known Fresh native model map.
	 */
	public static function model_identity_revision( array $known ): string {
		return self::revision(
			array(
				'protocol' => self::IDENTITY_PROTOCOL,
				'models'   => $known,
			)
		);
	}

	/**
	 * Stable canonical JSON hash; generated times and readiness stay outside it.
	 *
	 * @param mixed $value Content to version.
	 */
	public static function revision( mixed $value ): string {
		return ContentRevision::revision( $value );
	}

	/**
	 * A figure entry's identity, independent of which site host its citation names.
	 *
	 * A local instance's database rewrite replaces the citation URL's host
	 * (de-linker.com -> 127.0.0.1:port); the fact and the cited bytes are the
	 * same, so the binding fingerprint must not change with the host.
	 *
	 * @param array<string,mixed> $entry Figure entry with a citation.
	 * @return string Host-insensitive revision of the entry.
	 */
	public static function figure_revision( array $entry ): string {
		return ContentRevision::figure_revision( $entry );
	}

	/**
	 * Canonical identity uses the existing language layer.
	 *
	 * @param int $id Product ID.
	 */
	public static function canonical_id( int $id ): int {
		return NativeProducts::canonical_id( $id );
	}

	/**
	 * Both locale and source must currently be published.
	 *
	 * @param int $id Locale product ID.
	 */
	public static function is_published( int $id ): bool {
		return NativeProducts::is_published( $id );
	}

	/**
	 * A locale ID already authorized in a manifest being projected for this response.
	 *
	 * @param int                 $id Product or translated product ID.
	 * @param array<string,mixed> $manifest Current authority assembly.
	 */
	public static function published_in_manifest( int $id, array $manifest ): bool {
		foreach ( $manifest['products'] as $product ) {
			if ( in_array( $id, $product['published_locale_ids'], true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * One fresh native permission read for a batch, without document bytes.
	 *
	 * A candidate reader executes after refresh, so native category/visibility
	 * queries and options belong to the same fresh read as product permission.
	 *
	 * @param int[]|callable():int[] $ids Locale IDs or their native candidate reader.
	 * @param bool                   $sales_only Only models available for supply.
	 * @return list<int>
	 */
	public static function published_ids( array|callable $ids, bool $sales_only = false ): array {
		NativeProducts::refresh_runtime();
		$ids = is_callable( $ids ) ? $ids() : $ids;
		return array_values( array_filter( $ids, static fn( int $id ): bool => NativeProducts::published_in_current_read( $id, $sales_only ) ) );
	}

	/**
	 * Current model-label statuses, without document bytes or technical facts.
	 *
	 * This is an internal projection of the same native Woo source. Callers must
	 * return only labels already supplied by their client, never this whole map.
	 *
	 * @return array<string,array{status:'published',product_id:int}|array{status:'unavailable'}>
	 * @throws \RuntimeException When fresh native permissions cannot be read.
	 * @phpstan-impure
	 */
	public static function model_statuses(): array {
		NativeProducts::refresh_runtime();
		return NativeProducts::model_statuses_in_current_read();
	}

	/**
	 * Current public manifest, including an empty set.
	 *
	 * @return array<string,mixed>
	 */
	public static function manifest(): array {
		$manifest = self::catalog();
		// Knowledge has an additional identity dependency. Draft-only identity
		// changes must not alter the published source or engineering generation.
		$manifest['model_identity_revision'] = self::catalog_model_identity( $manifest );
		$loaded                              = new LoadedProducts();
		foreach ( $manifest['products'] as &$product ) {
			$product['ready'] = $loaded->readiness( $product['product_id'], $product['product_revision'], $manifest['model_identity_revision'] );
		}
		unset( $product );
		return $manifest;
	}

	/**
	 * Catalogue and Genie depend on published goods, files and pairings.
	 * Only the knowledge/preparation manifest needs the separate draft-model inventory.
	 *
	 * @param int|null $product_id Optional single-model scope without pairing or requirement claims.
	 * @return array<string,mixed>
	 */
	public static function catalog( ?int $product_id = null ): array {
		return CatalogRead::read( false, $product_id );
	}

	/**
	 * Read the current public revision and the private model membership revision.
	 * Readiness rows are worker progress and do not grant permission.
	 *
	 * @return array{source_revision:string,model_identity_revision:string}
	 */
	public static function current_revisions(): array {
		$catalog = self::catalog();
		return array(
			'source_revision'         => $catalog['source_revision'],
			'model_identity_revision' => self::catalog_model_identity( $catalog ),
		);
	}

	/**
	 * Reuse only the current catalogue's metadata warmup. Read all model grants again.
	 *
	 * @param array<string,mixed> $catalog Fresh full catalogue.
	 */
	private static function catalog_model_identity( array $catalog ): string {
		$primed = array_merge( ...array_column( $catalog['products'], 'published_locale_ids' ) );
		return self::model_identity_revision( NativeProducts::model_statuses_in_current_read( $primed ) );
	}

	/**
	 * Project engineering data within one current read and verify it before release.
	 *
	 * The figure reader is valid only during the callback and uses this read's
	 * product and document permissions. A second fresh source read catches a
	 * withdrawal or edit while the projection was being assembled.
	 *
	 * @param callable $project Engineering projection.
	 * @phpstan-param callable(array<string,mixed>,callable(int):array<string,array<string,mixed>>):mixed $project
	 * @return mixed The projection, only when its source is still current.
	 * @throws \RuntimeException When the source changes or cannot be read.
	 */
	public static function engineering_read( callable $project ): mixed {
		$manifest = self::manifest();
		$products = array_column( $manifest['products'], null, 'product_id' );
		$scope    = new \stdClass();
		$active   = \WeakReference::create( $scope );
		$figures  = static function ( int $id ) use ( $active, $manifest, $products ): array {
			if ( null === $active->get() ) {
				throw new \RuntimeException( 'Engineering source read is closed.' );
			}
			if ( ! NativeProducts::published_in_current_read( $id ) ) {
				return array();
			}
			$id = NativeProducts::canonical_id( $id );
			if ( ! isset( $products[ $id ] ) ) {
				return array();
			}
			return self::figures_in_current_read( $id, $manifest );
		};
		try {
			$result = $project( $manifest, $figures );
		} finally {
			unset( $scope );
		}
		$current = self::manifest();
		if ( ! hash_equals( $manifest['source_revision'], $current['source_revision'] ) ) {
			throw new \RuntimeException( 'Engineering source changed during projection.' );
		}
		return $result;
	}

	/**
	 * Fresh library rows, with byte identity only for potential FAQ sources.
	 *
	 * This projection has no manifest/product/document revisions or readiness.
	 * Uncited rows expose listing metadata, never a claimed content hash; the
	 * original download gate independently resolves and authorizes actual bytes.
	 *
	 * @return array<string,mixed>
	 */
	public static function library_read(): array {
		return CatalogRead::read( true );
	}

	/**
	 * Current product documents, retaining the shared register's first-row rules.
	 *
	 * Other products still determine shared metadata and declared aliases, but
	 * their unrelated files and FAQ citations do not need to be inspected.
	 *
	 * @param int    $id Locale product ID.
	 * @param string $legacy_url Legacy selection URL needing declared-alias byte identity.
	 * @return array<string,mixed>
	 */
	public static function product_library_read( int $id, string $legacy_url = '' ): array {
		return CatalogRead::read( true, $id, $legacy_url );
	}

	/**
	 * Authorize one original PDF without hashing unrelated technical documents.
	 *
	 * @param array<string,string> $file The caller's resolved hosted PDF.
	 */
	public static function allows_document( array $file ): bool {
		return null !== self::authorize_document( $file );
	}

	/**
	 * Identify the current sales products behind this authorized public file.
	 *
	 * @phpstan-impure
	 * @param array<string,string> $file Resolved hosted PDF.
	 * @return array{allowed:true,owner_ids:list<int>,cache_tags:list<string>,language:string}|null
	 */
	public static function authorize_document( array $file ): ?array {
		return DocumentRelations::authorize_document( $file );
	}

	/**
	 * Canonical Woo-maintained associations.
	 *
	 * @param int $id Product ID.
	 * @return list<array<string,mixed>>
	 */
	public static function document_rows( int $id ): array {
		return DocumentRelations::document_rows( $id );
	}

	/**
	 * Current cited FAQ answers; raw editorial metadata remains available to its editor.
	 *
	 * @param int                      $id Product ID.
	 * @param array<string,mixed>|null $manifest Current assembly, otherwise a fresh read.
	 * @return list<array{question:string,answer:string,question_de:string,answer_de:string,citation:array{url:string,page:int,title?:string}}>
	 * @phpstan-impure
	 */
	public static function faqs_for( int $id, ?array $manifest = null ): array {
		if ( ! self::is_published( $id ) ) {
			return array();
		}
		$id      = NativeProducts::canonical_id( $id );
		$entries = Faqs::of( $id );
		if ( array() === $entries ) {
			return array();
		}
		// FAQ release needs current cited bytes, not product revision or readiness.
		$manifest ??= self::product_library_read( $id );
		if ( ! in_array( $id, array_column( $manifest['products'], 'product_id' ), true ) ) {
			return array();
		}
		return Publication\LibraryAnswers::verified( $id, $entries, $manifest['documents'] );
	}

	/**
	 * Current public product, never draft facts.
	 *
	 * @param int $id Product ID.
	 * @return array<string,mixed>|null
	 */
	public static function product( int $id ): ?array {
		if ( ! self::is_published( $id ) ) {
			return null;
		}
		$canonical = NativeProducts::canonical_id( $id );
		foreach ( self::manifest()['products'] as $product ) {
			if ( $canonical === $product['product_id'] ) {
				return $product;
			}
		}
		return null;
	}

	/**
	 * Current cited figures for a product, without private or removed evidence.
	 *
	 * @param int                      $id Product ID.
	 * @param array<string,mixed>|null $manifest Optional current caller snapshot.
	 * @return array<string,array<string,mixed>>
	 */
	public static function figures_for( int $id, ?array $manifest = null ): array {
		if ( ! self::is_published( $id ) ) {
			return array();
		}
		$id         = NativeProducts::canonical_id( $id );
		$manifest ??= self::manifest();
		return self::figures_in_current_read( $id, $manifest );
	}

	/**
	 * Read only figures belonging to a product in the caller's checked manifest.
	 *
	 * @param int                 $id Product or translated ID.
	 * @param array<string,mixed> $manifest Authority revalidated by the ability before release.
	 * @return array<string,array<string,mixed>>
	 */
	public static function figures_in_manifest( int $id, array $manifest ): array {
		return self::published_in_manifest( $id, $manifest ) ? self::figures_in_current_read( NativeProducts::canonical_id( $id ), $manifest ) : array();
	}

	/**
	 * Project figures against this assembly's document and binding permissions.
	 *
	 * @param int                 $id Canonical product ID.
	 * @param array<string,mixed> $manifest Source for the enclosing read.
	 * @return array<string,array<string,mixed>>
	 */
	private static function figures_in_current_read( int $id, array $manifest ): array {
		$allowed = array();
		$names   = array();
		foreach ( $manifest['documents'] as $document ) {
			if ( ! in_array( $id, $document['product_ids'], true ) ) {
				continue;
			}
			foreach ( $document['aliases'] as $url ) {
				$path             = rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) );
				$allowed[ $path ] = $document;
				$names[ strtolower( basename( $path ) ) ][ $document['document_id'] ] = $document;
			}
			foreach ( $document['citation_aliases'] ?? array() as $name ) {
				$names[ strtolower( $name ) ][ $document['document_id'] ] = $document;
			}
		}
		$raw    = get_post_meta( $id, SelectionFacts::FIGURES_META_KEY, true );
		$raw    = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		$result = array();
		foreach ( is_array( $raw ) ? $raw : array() as $key => $entry ) {
			if ( ! is_array( $entry ) || ! is_array( $entry['citation'] ?? null ) ) {
				continue;
			}
			$document = null;
			$url      = $entry['citation']['url'] ?? null;
			if ( is_string( $url ) ) {
				$host  = wp_parse_url( $url, PHP_URL_HOST );
				$hosts = array( wp_parse_url( home_url(), PHP_URL_HOST ), 'de-linker.com', 'www.de-linker.com' );
				if ( is_string( $host ) && in_array( strtolower( $host ), $hosts, true ) ) {
					$document = $allowed[ rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) ) ] ?? null;
				}
			} elseif ( is_string( $entry['citation']['doc'] ?? null ) ) {
				$matches = $names[ strtolower( $entry['citation']['doc'] ) ] ?? array();
				if ( 1 === count( $matches ) ) {
					$document = reset( $matches );
				}
			}
			if ( is_array( $document ) && EvidenceBindings::matches( $id, (string) $key, $entry, $document ) ) {
				$entry['citation']['url'] = $document['url'];
				$result[ (string) $key ]  = $entry;
			}
		}

		return $result;
	}

	/**
	 * Validate the complete caller-supplied scope against a fresh authority read.
	 *
	 * @param array<string,mixed> $dependencies Product/document revisions.
	 * @return array<string,mixed>
	 */
	public static function validate( array $dependencies ): array {
		return self::validate_manifest( $dependencies, array_key_exists( 'model_identity_revision', $dependencies ) ? self::manifest() : self::catalog() );
	}

	/**
	 * Validate dependency semantics against an explicitly supplied source snapshot.
	 *
	 * Current operations call validate(); this pure seam supports contract fixtures.
	 *
	 * @param array<string,mixed> $dependencies Product/document revisions.
	 * @param array<string,mixed> $manifest Trusted current source snapshot.
	 * @return array<string,mixed>
	 */
	public static function validate_manifest( array $dependencies, array $manifest ): array {
		$products  = array_column( $manifest['products'], null, 'product_id' );
		$documents = array_column( $manifest['documents'], null, 'document_id' );
		$invalid   = array();
		foreach ( array( 'products', 'documents' ) as $kind ) {
			if ( ! isset( $dependencies[ $kind ] ) || ! is_array( $dependencies[ $kind ] ) || ! array_is_list( $dependencies[ $kind ] ) ) {
				$invalid[] = array(
					'kind'   => $kind,
					'id'     => '',
					'reason' => 'invalid_dependencies',
				);
				continue;
			}
			foreach ( $dependencies[ $kind ] as $dependency ) {
				if ( ! is_array( $dependency ) ) {
					$invalid[] = array(
						'kind'   => $kind,
						'id'     => '',
						'reason' => 'invalid_dependency',
					);
					continue;
				}
				$key      = 'products' === $kind ? 'product_id' : 'document_id';
				$revision = 'products' === $kind ? 'product_revision' : 'document_revision';
				$id       = $dependency[ $key ] ?? '';
				if ( ( 'products' === $kind && ( ! is_int( $id ) || $id < 1 ) ) || ( 'documents' === $kind && ( ! is_string( $id ) || '' === $id || ! is_int( $dependency['product_id'] ?? null ) ) ) ) {
					$invalid[] = array(
						'kind'   => $kind,
						'id'     => '',
						'reason' => 'invalid_dependency',
					);
					continue;
				}
				$current = 'products' === $kind ? ( $products[ $id ] ?? null ) : ( $documents[ $id ] ?? null );
				$reason  = null === $current ? 'unavailable' : ( ! is_string( $dependency[ $revision ] ?? null ) || ! hash_equals( $current[ $revision ], $dependency[ $revision ] ) ? 'revision_mismatch' : '' );
				if ( 'documents' === $kind && null !== $current && ! in_array( $dependency['product_id'] ?? null, $current['product_ids'], true ) ) {
					$reason = 'association_unavailable';
				}
				if ( '' !== $reason ) {
					$invalid[] = array(
						'kind'   => $kind,
						'id'     => $id,
						'reason' => $reason,
					);
				}
			}
		}
		if ( isset( $dependencies['compatibility_revision'] ) && $dependencies['compatibility_revision'] !== $manifest['compatibility_revision'] ) {
			$invalid[] = array(
				'kind'   => 'compatibility',
				'id'     => '',
				'reason' => 'revision_mismatch',
			);
		}
		if ( array_key_exists( 'model_identity_revision', $dependencies ) && ( ! is_string( $dependencies['model_identity_revision'] ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $dependencies['model_identity_revision'] ) || ( $manifest['model_identity_revision'] ?? null ) !== $dependencies['model_identity_revision'] ) ) {
			$invalid[] = array(
				'kind'   => 'model_identity',
				'id'     => '',
				'reason' => 'revision_mismatch',
			);
		}
		return array(
			'valid'           => array() === $invalid,
			'source_revision' => $manifest['source_revision'],
			'invalid'         => $invalid,
		);
	}
}

<?php
/**
 * WooCommerce is the sole authority for current product/document permission.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Products;

use Linker\Commerce\Products\Publication\DocumentFiles;
use Linker\Commerce\Products\Publication\ContentRevision;
use Linker\Commerce\Products\Publication\DocumentRelations;
use Linker\Commerce\Products\Publication\NativeProducts;
use Linker\Commerce\Products\Publication\LoadedProducts;
use Linker\Commerce\Products\Publication\EvidenceBindings;

/** A current read; no TTL, index or preparation acknowledgement grants access. */
final class Publication {
	/** Files whose reviewed edition title supplies the model scope across Woo associations. */
	private const MODEL_SCOPE_EDITIONS = array(
		'GW_BAT-C_Certificate-IEC62477.pdf',
		'GW_Lynx-D-G2_Certificate_IEC-62619-CB.pdf',
		'OPTIMUSL260-OMNI_20240926105739A032.pdf',
	);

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
		return self::read_manifest( false );
	}

	/**
	 * Catalogue and Genie depend on published goods, files and pairings.
	 * Only the knowledge/preparation manifest needs the separate draft-model inventory.
	 *
	 * @return array<string,mixed>
	 */
	public static function catalog(): array {
		return self::read_manifest( true );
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
			'model_identity_revision' => self::model_identity_revision( NativeProducts::model_statuses_in_current_read() ),
		);
	}

	/**
	 * Read fresh native product/term permissions and physical files at each boundary.
	 *
	 * @param bool $catalog_only Omit the private model inventory and preparation state.
	 * @return array<string,mixed>
	 */
	private static function read_manifest( bool $catalog_only ): array {
		NativeProducts::refresh_runtime();
		DocumentFiles::begin_read( true );
		try {
			return self::assemble( catalog_only: $catalog_only );
		} finally {
			DocumentFiles::end_read();
		}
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
		NativeProducts::refresh_runtime();
		DocumentFiles::begin_read( true, true );
		try {
			return self::assemble( true );
		} finally {
			DocumentFiles::end_read();
		}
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
		NativeProducts::refresh_runtime();
		DocumentFiles::begin_read( true, true );
		try {
			if ( ! NativeProducts::published_in_current_read( $id ) ) {
				return array(
					'products'  => array(),
					'documents' => array(),
				);
			}
			return self::assemble( true, NativeProducts::canonical_id( $id ), $legacy_url );
		} finally {
			DocumentFiles::end_read();
		}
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
	 * Assemble this authority read, hashing each real file at most once.
	 *
	 * @param bool     $library Only library metadata and current cited FAQ bytes.
	 * @param int|null $product_id Restrict document IO to this current source.
	 * @param string   $legacy_url Inspect aliases needed to select a legacy document URL.
	 * @param bool     $catalog_only Build only current customer-facing publication data.
	 * @return array<string,mixed>
	 */
	private static function assemble( bool $library = false, ?int $product_id = null, string $legacy_url = '', bool $catalog_only = false ): array {
		$ids = NativeProducts::candidate_ids();
		// WordPress batches the same native posts, metadata and terms after this read's runtime refresh.
		_prime_post_caches( $ids, true, true );
		$citation_ids           = $library ? self::faq_document_ids( null === $product_id ? $ids : array( $product_id ) ) : array();
		$document_ids           = null === $product_id ? null : self::product_document_ids( $product_id );
		$products               = array();
		$documents              = array();
		$attachment_permissions = array();
		if ( $library && '' !== $legacy_url ) {
			$citation_ids[ DocumentFiles::id( $legacy_url ) ] = true;
		}
		foreach ( $ids as $locale_id ) {
			$locale_id = (int) $locale_id;
			if ( ! NativeProducts::published_in_current_read( $locale_id ) ) {
				continue;
			}
			$id = NativeProducts::canonical_id( $locale_id );
			if ( ! isset( $products[ $id ] ) ) {
				$record = $library ? array(
					'product_id'           => $id,
					'locale_product_ids'   => array(),
					'published_locale_ids' => array(),
					'documents'            => array(),
				) : self::product_record( $id );
				if ( null === $record ) {
					continue;
				}
				$products[ $id ] = $record;
				foreach ( DocumentRelations::document_rows( $id ) as $row ) {
					if ( false === ( $row['active'] ?? true ) || '0' === (string) ( $row['active'] ?? '1' ) ) {
						continue;
					}
					if ( null !== $document_ids && ! isset( $document_ids[ DocumentFiles::id( (string) ( $row['url'] ?? '' ) ) ] ) ) {
						continue;
					}
					$needs_bytes = ! $library || self::row_is_cited( $row, $citation_ids );
					$file        = $needs_bytes ? DocumentFiles::resolve( (string) ( $row['url'] ?? '' ) ) : DocumentFiles::locate( (string) ( $row['url'] ?? '' ) );
					if ( null === $file || ! DocumentRelations::attachment_allows( $file['url'], $attachment_permissions ) ) {
						continue;
					}
					$document_id = DocumentFiles::id( $file['url'] );
					if ( ! isset( $documents[ $document_id ] ) ) {
						$aliases = array( $file['url'] );
						foreach ( isset( $file['blob_sha256'] ) ? (array) ( $row['aliases'] ?? array() ) : array() as $alias ) {
							$resolved = is_string( $alias ) ? DocumentFiles::resolve( $alias ) : null;
							if ( null !== $resolved && ( $file['blob_sha256'] ?? null ) === $resolved['blob_sha256'] && DocumentRelations::attachment_allows( $resolved['url'], $attachment_permissions ) ) {
								$aliases[] = $resolved['url'];
							}
						}
						$documents[ $document_id ] = array(
							'document_id'      => $document_id,
							'blob_sha256'      => $file['blob_sha256'] ?? null,
							'url'              => $file['url'],
							'aliases'          => array_values( array_unique( $aliases ) ),
							'product_ids'      => array(),
							'title'            => (string) ( $row['title'] ?? '' ),
							'type'             => (string) ( $row['type'] ?? 'document' ),
							'lang'             => (string) ( $row['lang'] ?? '' ),
							'role'             => (string) ( $row['role'] ?? '' ),
							'citation_aliases' => array_values( array_filter( (array) ( $row['citation_aliases'] ?? array() ), 'is_string' ) ),
						);
					}
					$documents[ $document_id ]['product_ids'][] = $id;
					$products[ $id ]['documents'][]             = $document_id;
				}
			}
			$lang = function_exists( 'pll_get_post_language' ) ? pll_get_post_language( $locale_id, 'slug' ) : 'en';
			$products[ $id ]['locale_product_ids'][ is_string( $lang ) ? $lang : 'en' ] = $locale_id;
			$products[ $id ]['published_locale_ids'][]                                  = $locale_id;
		}
		ksort( $documents );
		foreach ( $documents as &$document ) {
			$document['product_ids'] = array_values( array_unique( $document['product_ids'] ) );
			sort( $document['product_ids'] );
			sort( $document['aliases'] );
		}
		unset( $document );
		ksort( $products );
		foreach ( $products as &$product ) {
			$product['documents'] = array_values( array_unique( $product['documents'] ) );
			sort( $product['documents'] );
			sort( $product['published_locale_ids'] );
		}
		unset( $product );
		if ( $library ) {
			return array(
				'products'  => array_values( $products ),
				'documents' => array_values( $documents ),
			);
		}
		$stored_titles = get_option( Materials::DE_DOCUMENT_TITLES, array() );
		$stored_titles = is_array( $stored_titles ) ? $stored_titles : array();
		// Catalogue, knowledge and compact revision reads share the public projection.
		// Each checked boundary still reads current posts, terms, associations and file bytes.
		static $last_inputs = null;
		static $last_result = array();
		$inputs             = array( $products, $documents, $stored_titles );
		if ( $inputs !== $last_inputs ) {
			$last_result = self::catalog_revisions( $products, $documents, $stored_titles );
			$last_inputs = $inputs;
		}
		if ( $catalog_only ) {
			return $last_result;
		}
		$manifest = $last_result;
		// Knowledge has an additional identity dependency. Draft-only identity
		// changes must not alter the published source or engineering generation.
		$manifest['model_identity_revision'] = self::model_identity_revision( NativeProducts::model_statuses_in_current_read() );
		$loaded                              = new LoadedProducts();
		foreach ( $manifest['products'] as &$product ) {
			$product['ready'] = $loaded->readiness( $product['product_id'], $product['product_revision'], $manifest['model_identity_revision'] );
		}
		unset( $product );
		return $manifest;
	}

	/**
	 * Derive public revisions from an observed native generation.
	 *
	 * @param array<int,array<string,mixed>>    $products Current Woo product records.
	 * @param array<string,array<string,mixed>> $documents Current managed document records.
	 * @param array<array-key,mixed>            $stored_titles Native reviewed document titles.
	 * @return array<string,mixed>
	 */
	private static function catalog_revisions( array $products, array $documents, array $stored_titles ): array {
		foreach ( $documents as &$document ) {
			$content = $document;
			unset( $content['product_ids'] );
			$document['document_revision'] = self::revision( $content );
			if ( in_array( basename( $document['url'] ), self::MODEL_SCOPE_EDITIONS, true ) ) {
				$edition = Materials::document_edition( $document['url'] );
				if ( is_string( $edition['en'] ?? null ) && is_string( $edition['de'] ?? null ) ) {
					$document['title']               = $edition['en'];
					$stored_titles[ $edition['en'] ] = $edition['de'];
				}
			}
		}
		unset( $document );
		foreach ( $products as &$product ) {
			$versions = array();
			foreach ( $product['documents'] as $document_id ) {
				$versions[ $document_id ] = $documents[ $document_id ]['document_revision'];
			}
			$product['product_revision'] = self::revision( array( $product, $versions ) );
			unset( $product['_facts'] );
		}
		unset( $product );
		$manifest                    = array(
			'schema_version'         => 1,
			'compatibility_revision' => self::revision( Publication\CompatibilityClaims::projection( array_values( $products ), array_values( $documents ) ) ),
			'products'               => array_values( $products ),
			'documents'              => array_values( $documents ),
		);
		$manifest['source_revision'] = self::revision( $manifest );
		// Display titles are current WordPress metadata, not PDF evidence. A
		// wording change must not revoke the underlying document's bound facts.
		foreach ( $manifest['documents'] as &$document ) {
			$reviewed             = $stored_titles[ $document['title'] ] ?? '';
			$document['title_de'] = is_string( $reviewed ) ? trim( $reviewed ) : '';
		}
		unset( $document );
		return $manifest;
	}

	/**
	 * Select maintained primary identities; aliases remain owned by the first row.
	 *
	 * @param int $id Current canonical source.
	 * @return array<string,true>
	 */
	private static function product_document_ids( int $id ): array {
		$documents = array();
		foreach ( DocumentRelations::document_rows( $id ) as $row ) {
			if ( false !== ( $row['active'] ?? true ) && '0' !== (string) ( $row['active'] ?? '1' ) ) {
				$documents[ DocumentFiles::id( (string) ( $row['url'] ?? '' ) ) ] = true;
			}
		}
		return $documents;
	}

	/**
	 * A primary or declared alias may be an FAQ source anywhere in this read.
	 *
	 * @param array<string,mixed> $row Current maintained association.
	 * @param array<string,true>  $citation_ids Potential citation paths.
	 */
	private static function row_is_cited( array $row, array $citation_ids ): bool {
		foreach ( array_merge( array( $row['url'] ?? '' ), (array) ( $row['aliases'] ?? array() ) ) as $url ) {
			if ( is_string( $url ) && isset( $citation_ids[ DocumentFiles::id( $url ) ] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Conservative byte-read scope; stored FAQ bindings still decide release.
	 *
	 * The source candidates in this read are considered before the first shared
	 * document row. A selected product's citation may depend on an earlier row.
	 * Path identity can over-select a file, but cannot authorize an answer.
	 *
	 * @param int[] $ids Native locale candidates.
	 * @return array<string,true>
	 */
	private static function faq_document_ids( array $ids ): array {
		$sources   = array();
		$documents = array();
		foreach ( $ids as $id ) {
			if ( ! NativeProducts::published_in_current_read( $id ) ) {
				continue;
			}
			$source = NativeProducts::canonical_id( $id );
			if ( isset( $sources[ $source ] ) ) {
				continue;
			}
			$sources[ $source ] = true;
			foreach ( Faqs::of( $source ) as $entry ) {
				$documents[ DocumentFiles::id( $entry['citation']['url'] ) ] = true;
			}
		}
		return $documents;
	}

	/**
	 * Product facts are versioned without exposing private Woo metadata.
	 *
	 * @param int $id Canonical published product ID.
	 * @return array<string,mixed>|null
	 */
	private static function product_record( int $id ): ?array {
		$post = get_post( $id );
		if ( null === $post ) {
			return null;
		}
		$meta = get_post_meta( $id );
		// Migration receipts are operational recovery, not product facts. Only
		// products with actual maintained claims acquire this fact identity.
		unset( $meta[ Publication\CompatibilityClaims::MIGRATION_META_KEY ] );
		$claims = get_post_meta( $id, Publication\CompatibilityClaims::META_KEY, true );
		if ( '' === $claims || array() === $claims ) {
			unset( $meta[ Publication\CompatibilityClaims::META_KEY ] );
		} elseif ( Publication\CompatibilityClaims::shape( $claims ) ) {
			if ( array() === $claims['pairs'] && array() === $claims['requirements'] ) {
				unset( $meta[ Publication\CompatibilityClaims::META_KEY ] );
			} else {
				$meta[ Publication\CompatibilityClaims::META_KEY ] = array( ContentRevision::ordered( $claims ) );
			}
		}
		// Translation queue status and retry diagnostics are operational metadata.
		foreach ( array_keys( $meta ) as $key ) {
			if ( ( str_starts_with( (string) $key, '_linker_publication_' ) && ! in_array( $key, array( EvidenceBindings::META_KEY, EvidenceBindings::FAQ_META_KEY ), true ) ) || in_array( $key, array( '_edit_lock', '_edit_last', '_linker_i18n_status', '_linker_i18n_note' ), true ) ) {
				unset( $meta[ $key ] );
			}
		}
		$terms = array();
		foreach ( get_object_taxonomies( 'product' ) as $taxonomy ) {
			// This authority assembly already primed native relationships after its
			// fresh runtime read. Reuse those terms without another term query.
			$cached = get_object_term_cache( $id, $taxonomy );
			if ( is_array( $cached ) ) {
				$names = array_column( $cached, 'name' );
			} elseif ( is_wp_error( $cached ) ) {
				$names = $cached;
			} else {
				$names = wp_get_object_terms( $id, $taxonomy, array( 'fields' => 'names' ) );
			}
			if ( ! is_wp_error( $names ) ) {
				sort( $names );
				$terms[ $taxonomy ] = $names;
			}
		}
		return array(
			'product_id'           => $id,
			'title'                => $post->post_title,
			'model'                => implode( ', ', $terms['pa_model'] ?? array() ),
			'brand'                => implode( ', ', $terms['pa_brand'] ?? array() ),
			'engineering_role'     => NativeProducts::role( $id ),
			'engineering_id'       => is_string( get_post_meta( $id, NativeProducts::ID_META_KEY, true ) ) ? get_post_meta( $id, NativeProducts::ID_META_KEY, true ) : '',
			'locale_product_ids'   => array(),
			'published_locale_ids' => array(),
			'documents'            => array(),
			'_facts'               => array(
				'post'  => array( $post->post_title, $post->post_content, $post->post_excerpt, $post->post_name ),
				'meta'  => $meta,
				'terms' => $terms,
			),
		);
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
		$answers = array();
		foreach ( $entries as $entry ) {
			foreach ( $manifest['documents'] as $document ) {
				if ( in_array( $id, $document['product_ids'], true ) && in_array( strtok( $entry['citation']['url'], '#' ), $document['aliases'], true ) && EvidenceBindings::matches_faq( $id, $entry, $document ) ) {
					$answers[] = $entry;
					break;
				}
			}
		}
		return $answers;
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

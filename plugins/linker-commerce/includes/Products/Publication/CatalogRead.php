<?php
/**
 * Read one current Woo publication, including first-owner document metadata.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Products\Publication;

use Linker\Commerce\Products\DocumentLabels;
use Linker\Commerce\Products\Faqs;

/** Assemble one authority generation. Only full reads can replace the shared file hash cache. */
final class CatalogRead {
	/** Files whose reviewed edition title supplies the model scope across Woo associations. */
	private const MODEL_SCOPE_EDITIONS = array(
		'GW_BAT-C_Certificate-IEC62477.pdf',
		'GW_Lynx-D-G2_Certificate_IEC-62619-CB.pdf',
		'OPTIMUSL260-OMNI_20240926105739A032.pdf',
	);

	/**
	 * Resolve the requested locale before mapping to the shared product.
	 *
	 * @param bool     $library Return the public library projection without product revisions.
	 * @param int|null $id Optional requested locale product ID.
	 * @param string   $legacy_url URL whose alias identity requires current file bytes.
	 * @return array<string,mixed>
	 */
	public static function read( bool $library, ?int $id = null, string $legacy_url = '' ): array {
		NativeProducts::refresh_runtime();
		DocumentFiles::begin_read( true, $library || null !== $id, batch_attachments: ! $library );
		try {
			if ( null !== $id && ! NativeProducts::published_in_current_read( $id ) ) {
				return $library ? array(
					'products'  => array(),
					'documents' => array(),
				) : self::catalog_revisions( array(), array(), array() );
			}
			$canonical = null === $id ? null : NativeProducts::canonical_id( $id );
			return self::assemble( $library, $canonical, $legacy_url );
		} finally {
			DocumentFiles::end_read();
		}
	}

	/**
	 * Assemble this authority read, hashing each real file at most once.
	 *
	 * @param bool     $library Only library metadata and current cited FAQ bytes.
	 * @param int|null $product_id Restrict document IO to this current source.
	 * @param string   $legacy_url Inspect aliases needed to select a legacy document URL.
	 * @return array<string,mixed>
	 */
	private static function assemble( bool $library, ?int $product_id, string $legacy_url ): array {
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
				// Other sources can own a shared file's first title and aliases. They
				// cannot supply candidate specifications for an exact product request.
				$record = $library || ( null !== $product_id && $product_id !== $id ) ? array(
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
		$labels = array();
		if ( null !== $product_id ) {
			// Display purposes drop model qualifiers for all current products.
			// Keep their public names without materializing unrelated records.
			$use_models             = in_array( 'pa_model', get_object_taxonomies( 'product' ), true );
			$labels['label_models'] = array_map(
				static fn( array $p ): string => $p['model'] ?? ( $use_models ? implode( ', ', self::term_names( $p['product_id'], 'pa_model' ) ?? array() ) : '' ),
				array_values( $products )
			);
			$products               = array_intersect_key( $products, array( $product_id => true ) );
			$documents              = array_filter(
				$documents,
				static fn( array $row ): bool => in_array( $product_id, $row['product_ids'], true )
			);
		}
		$stored_titles = get_option( DocumentLabels::DE_DOCUMENT_TITLES, array() );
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
		return $last_result + $labels;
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
			$document['document_revision'] = ContentRevision::revision( $content );
			if ( in_array( basename( $document['url'] ), self::MODEL_SCOPE_EDITIONS, true ) ) {
				$edition = DocumentLabels::edition( $document['url'] );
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
			$product['product_revision'] = ContentRevision::revision( array( $product, $versions ) );
			unset( $product['_facts'] );
		}
		unset( $product );
		$manifest                    = array(
			'schema_version'         => 1,
			'compatibility_revision' => ContentRevision::revision( CompatibilityClaims::projection( array_values( $products ), array_values( $documents ) ) ),
			'products'               => array_values( $products ),
			'documents'              => array_values( $documents ),
		);
		$manifest['source_revision'] = ContentRevision::revision( $manifest );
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
		unset( $meta[ CompatibilityClaims::MIGRATION_META_KEY ] );
		$claims = get_post_meta( $id, CompatibilityClaims::META_KEY, true );
		if ( '' === $claims || array() === $claims ) {
			unset( $meta[ CompatibilityClaims::META_KEY ] );
		} elseif ( CompatibilityClaims::shape( $claims ) ) {
			if ( array() === $claims['pairs'] && array() === $claims['requirements'] ) {
				unset( $meta[ CompatibilityClaims::META_KEY ] );
			} else {
				$meta[ CompatibilityClaims::META_KEY ] = array( ContentRevision::ordered( $claims ) );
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
			$names = self::term_names( $id, $taxonomy );
			if ( null !== $names ) {
				$terms[ $taxonomy ] = $names;
			}
		}
		$engineering_id = get_post_meta( $id, NativeProducts::ID_META_KEY, true );
		return array(
			'product_id'           => $id,
			'title'                => $post->post_title,
			'model'                => implode( ', ', $terms['pa_model'] ?? array() ),
			'brand'                => implode( ', ', $terms['pa_brand'] ?? array() ),
			'engineering_role'     => NativeProducts::role( $id ),
			'engineering_id'       => is_string( $engineering_id ) ? $engineering_id : '',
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
	 * Keep the same canonical spelling in product records and PDF qualifiers.
	 *
	 * @param int    $id Current product ID.
	 * @param string $taxonomy Product taxonomy.
	 * @return list<string>|null
	 */
	private static function term_names( int $id, string $taxonomy ): ?array {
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
		if ( is_wp_error( $names ) ) {
			return null;
		}
		sort( $names );
		return $names;
	}
}

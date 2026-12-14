<?php
/**
 * Read the fresh Woo authority once per stage of a Genie request.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Genie;

use Linker\Commerce\Abilities\PublicationData;
use Linker\Commerce\Abilities\SearchProducts;
use Linker\Commerce\Products\Publication;

/** Authorize brand cards against the live catalogue and the current model identity. */
final class ChatCatalog {
	/**
	 * Recognize a single bare brand using the Woo taxonomy. Never submit free-form
	 * customer text to a taxonomy query. Attachments always take the full path.
	 *
	 * @param mixed $messages Browser messages, used only for the latest user input.
	 */
	public static function brand( mixed $messages ): string {
		$message = is_array( $messages ) && array_is_list( $messages ) ? end( $messages ) : null;
		$parts   = $message['parts'] ?? null;
		if ( 'user' !== ( $message['role'] ?? null ) || ! is_array( $parts ) || count( $parts ) !== 1 ||
			'text' !== ( $parts[0]['type'] ?? null ) || ! is_string( $parts[0]['text'] ?? null ) ) {
			return '';
		}
		$query = mb_convert_case( trim( $parts[0]['text'] ), MB_CASE_FOLD, 'UTF-8' );
		if ( '' === $query || mb_strlen( $query ) > 80 ) {
			return '';
		}
		$names = get_terms(
			array(
				'taxonomy'   => 'pa_brand',
				'fields'     => 'names',
				'hide_empty' => false,
				'lang'       => '',
			)
		);
		foreach ( is_array( $names ) ? $names : array() as $name ) {
			if ( mb_convert_case( $name, MB_CASE_FOLD, 'UTF-8' ) === $query ) {
				return $query;
			}
		}
		return '';
	}

	/**
	 * Keep the complete publication for page, draft, image and document checks.
	 * Brand cards omit worker readiness. They still need both revision hashes
	 * when the private service rechecks permission before releasing its first card.
	 *
	 * @param string $brand Exact brand, empty for retrieval or multimodal turns.
	 * @param string $locale Customer language.
	 * @return array<string,mixed>
	 * @throws \RuntimeException When the fresh permission check is unavailable.
	 */
	public static function context( string $brand, string $locale ): array {
		if ( '' === $brand ) {
			return array( 'publication' => Publication::manifest() + array( 'revision_check' => 1 ) );
		}

		// A previous public catalogue is only a starting point. Never share a
		// cart, price, selection, capability or customer-specific result.
		$key     = 'linker_genie_catalog_1';
		$seed    = get_transient( $key );
		$catalog = is_array( $seed ) && isset( $seed['source_revision'], $seed['products'], $seed['documents'] )
			? $seed
			: Publication::catalog();

		for ( $attempt = 0; $attempt < 2; ++$attempt ) {
			$ids = array();
			foreach ( $catalog['products'] as $product ) {
				if ( mb_convert_case( $product['brand'], MB_CASE_FOLD, 'UTF-8' ) === $brand ) {
					$ids[] = $product['product_id'];
				}
			}
			if ( array() === $ids ) {
				break;
			}

			// SearchProducts always calls unchanged() after selecting. Force
			// that read to use a new native permission and physical file walk.
			$initial = true;
			$fresh   = null;
			$source  = new PublicationData(
				static function () use ( &$initial, $catalog, &$fresh ): array {
					if ( $initial ) {
						$initial = false;
						return $catalog;
					}
					$fresh = Publication::catalog();
					return $fresh;
				}
			);
			$input   = array(
				'brand' => $brand,
				'lang'  => $locale,
				'limit' => 3,
			);
			$result  = ( new SearchProducts( $source ) )->select( $ids, $input, 'de' === $locale ? 'de' : 'en', 3 );
			if ( ! is_array( $fresh ) || empty( $fresh['source_revision'] ) ) {
				throw new \RuntimeException( 'Missing current catalogue permission.' );
			}
			if ( $fresh['source_revision'] !== $catalog['source_revision'] ) {
				// Never release a stale choice, including a freshly withdrawn
				// item or a new higher-ranked item outside the original set.
				$catalog = $fresh;
				continue;
			}
			if ( ! is_array( $seed ) || ( $seed['source_revision'] ?? '' ) !== $fresh['source_revision'] ) {
				set_transient( $key, $fresh, HOUR_IN_SECONDS );
			}
			// Recompute after selection even on a cache hit. Unpublished model
			// membership can change without changing the public catalogue.
			$fresh['model_identity_revision'] = Publication::model_identity_revision( Publication::model_statuses() );
			return array(
				'publication'    => $fresh + array( 'revision_check' => 1 ),
				'brand_query'    => $brand,
				'brand_products' => $result,
			);
		}
		return array( 'publication' => Publication::manifest() + array( 'revision_check' => 1 ) );
	}

	/**
	 * Limit a standalone brand reply to its already checked items. Keep the
	 * complete source revision for the independent commit-time reread.
	 *
	 * @param array<string,mixed> $catalog Current authoritative catalogue.
	 * @param array<string,mixed> $result Verified selection in this session.
	 * @return array<string,mixed>
	 */
	public static function scope( array $catalog, array $result ): array {
		$missing = array_fill_keys( array_column( $result['qualified'] ?? array(), 'product_id' ), true );
		if ( ! $missing ) {
			return $catalog;
		}
		$products = array();
		$ids      = array();
		foreach ( $catalog['products'] as $product ) {
			$matches = array_intersect( array_keys( $missing ), array_merge( array( $product['product_id'] ), $product['published_locale_ids'] ?? array() ) );
			if ( ! $matches ) {
				continue;
			}
			foreach ( $matches as $id ) {
				unset( $missing[ $id ] );
			}
			$products[] = $product;
			$ids[]      = $product['product_id'];
		}
		if ( $missing ) {
			return $catalog;
		}
		$catalog['products']  = $products;
		$catalog['documents'] = array_values(
			array_filter( $catalog['documents'], static fn( array $row ): bool => (bool) array_intersect( $row['product_ids'], $ids ) )
		);
		return $catalog;
	}
}

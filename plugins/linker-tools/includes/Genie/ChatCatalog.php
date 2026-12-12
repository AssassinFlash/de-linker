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

/** The deterministic bare-brand tool needs product and document permission only. */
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
	 * Only the pure catalogue path can omit RAG worker/model inventory. The
	 * existing ability still verifies a second, fresh source before releasing rows.
	 *
	 * @param string $brand Exact brand, empty for retrieval or multimodal turns.
	 * @param string $locale Customer language.
	 * @return array<string,mixed>
	 */
	public static function context( string $brand, string $locale ): array {
		if ( '' !== $brand ) {
			$catalog = Publication::catalog();
			$ids     = array();
			foreach ( $catalog['products'] as $product ) {
				if ( mb_convert_case( $product['brand'], MB_CASE_FOLD, 'UTF-8' ) === $brand ) {
					$ids[] = $product['product_id'];
				}
			}
			if ( array() !== $ids ) {
				$initial = true;
				$source  = new PublicationData(
					static function () use ( &$initial, $catalog ): array {
						if ( $initial ) {
							$initial = false;
							return $catalog;
						}
						return Publication::catalog();
					}
				);
				$input   = array(
					'brand' => $brand,
					'lang'  => $locale,
					'limit' => 3,
				);
				return array(
					'publication'    => $catalog + array( 'revision_check' => 1 ),
					'brand_query'    => $brand,
					'brand_products' => ( new SearchProducts( $source ) )->select( $ids, $input, 'de' === $locale ? 'de' : 'en', 3 ),
				);
			}
		}
		return array( 'publication' => Publication::manifest() + array( 'revision_check' => 1 ) );
	}
}

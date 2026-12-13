<?php
/**
 * The site's document register and its product answers, for the library page.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Products;

use Linker\Commerce\Abilities\ProductText;
use Linker\Commerce\Storefront\CanonicalProductFamilies;

/**
 * The register groups published downloads by file, then pairs the current
 * FAQ answers with their verified sources from the same publication read.
 */
final class DocumentLibrary {

	/**
	 * Document types as the live register names them, in display order. The
	 * stored value is the product data's own word.
	 */
	public const TYPE_ORDER = array( 'datasheet', 'manual', 'certificate', 'compatibility', 'warranty', 'brochure', 'document' );

	/**
	 * Use a new document index for each register unless the caller supplies a reader.
	 *
	 * @param DownloadReader|null                 $view Optional product reader for the register.
	 * @param callable():array<string,mixed>|null $publication Current authority fixture. Production reads Woo.
	 */
	public function __construct( private readonly ?DownloadReader $view = null, private mixed $publication = null ) {}

	/**
	 * Current permission is shared with every customer tool.
	 *
	 * @return array<string,mixed>
	 */
	private function current(): array {
		return is_callable( $this->publication ) ? ( $this->publication )() : Publication::library_read();
	}

	/**
	 * Every published product ID of the page's language, by title (A–Z) —
	 * the brands of the register read in that order.
	 *
	 * @param array<string,mixed> $manifest Current authority for this assembly.
	 * @param string              $lang     Product language.
	 * @return list<int>
	 */
	private function products( array $manifest, string $lang ): array {
		$allowed = array();
		foreach ( $manifest['products'] as $product ) {
			if ( EngineeringReference::is_reference( $product['product_id'] ) ) {
				continue;
			}
			foreach ( $product['published_locale_ids'] as $id ) {
				$allowed[ $id ] = true;
			}
		}
		return array_values(
			array_filter(
				array_map(
					'intval',
					get_posts(
						array(
							'post_type'        => 'product',
							'post_status'      => 'publish',
							'posts_per_page'   => -1,
							'fields'           => 'ids',
							'lang'             => $lang,
							'suppress_filters' => false,
							'orderby'          => 'title',
							'order'            => 'ASC',
							'cache_results'    => false,
						)
					)
				),
				static fn ( int $id ): bool => isset( $allowed[ $id ] )
			)
		);
	}

	/**
	 * Each file lists its covered products. Sort by type, edition, language and title.
	 *
	 * @param 'en'|'de' $lang Page language.
	 * @return list<array{title: string, url: string, type: string, language: string, brand: string, covers: list<string>, product_links:list<array{title:string,url:string}>, skus: array<string,string>}>
	 */
	public function documents( string $lang = 'en' ): array {
		$manifest = $this->current();
		return $this->documents_in( $manifest, $this->products( $manifest, $lang ), $lang );
	}

	/**
	 * Both panels share one fresh authority assembly and product list.
	 *
	 * Nothing is retained on this object: another call reads Woo and document
	 * cited bytes again. Independent answers()/documents() callers stay fresh too.
	 *
	 * @param 'en'|'de' $lang Language of the answer rows.
	 * @return array{answers: list<array{question: string, answer: string, product: string, brand: string, url: string, source: string, source_url: string}>, documents: list<array{title: string, url: string, type: string, language: string, brand: string, covers: list<string>, product_links:list<array{title:string,url:string}>, skus: array<string,string>}>}
	 */
	public function entries( string $lang = 'en' ): array {
		$manifest = $this->current();
		$products = $this->products( $manifest, $lang );

		return array(
			'answers'   => $this->answers_in( $lang, $manifest, $products ),
			'documents' => $this->documents_in( $manifest, $products, $lang ),
		);
	}

	/**
	 * Assemble file rows within the caller's current read.
	 *
	 * @param array<string,mixed> $manifest Current authority for this assembly.
	 * @param int[]               $products Native locale product IDs.
	 * @param string              $lang     Page language.
	 * @return list<array{title: string, url: string, type: string, language: string, brand: string, covers: list<string>, product_links:list<array{title:string,url:string}>, skus: array<string,string>}>
	 */
	private function documents_in( array $manifest, array $products, string $lang ): array {
		$files     = array();
		$sort_keys = array();
		$preferred = array();
		$reader    = $this->view ?? new PublishedDownloads();
		foreach ( $products as $id ) {
			$source = Publication::canonical_id( $id );
			$title  = wp_specialchars_decode( get_the_title( $id ), ENT_QUOTES );
			$brand  = self::brand( $source );
			$link   = (string) get_permalink( $id );
			$sku    = (string) get_post_meta( $source, '_sku', true );
			$lead   = null;
			foreach ( $reader->downloads( $source, $manifest ) as $document ) {
				if ( '' === $document['url'] ) {
					continue;
				}
				$key = (string) $document['url'];
				if ( ! isset( $files[ $key ] ) ) {
					$edition           = Materials::document_edition( $key );
					$type              = self::type( (string) $document['type'], (string) $document['role'] );
					$language          = self::language( (string) ( $edition['locale'] ?? $document['language'] ) );
					$sort_keys[ $key ] = array( self::rank( $type ), true === ( $edition['previous'] ?? false ), self::locale_rank( $language, $lang ) );
					$files[ $key ]     = array(
						'title'         => Materials::localized_document_title( '' !== trim( $document['title'] ) ? $document['title'] : __( 'Document', 'linker-commerce' ), null, $document['url'] ),
						'url'           => (string) $document['url'],
						'type'          => $type,
						'language'      => $language,
						'brand'         => $brand,
						'covers'        => array(),
						'product_links' => array(),
						'skus'          => array(),
					);
				}
				if ( '' !== $link ) {
					// Keep the first family and only promote its lead if this file actually covers it.
					$preferred[ $key ] ??= $lead ??= CanonicalProductFamilies::lead_id_for( $id );
					$item                = array(
						'title' => $title,
						'url'   => $link,
					);
					if ( $preferred[ $key ] === $id ) {
						$files[ $key ]['product_links'] = array( $link => $item ) + $files[ $key ]['product_links'];
					} else {
						$files[ $key ]['product_links'][ $link ] = $item;
					}
				}
				if ( '' !== $sku ) {
					$files[ $key ]['skus'][ $sku ] = $title;
				}
				$files[ $key ]['covers'][ $title ] = $title;
			}
		}
		foreach ( $files as &$document ) {
			$document['covers']        = array_values( $document['covers'] );
			$document['product_links'] = array_values( $document['product_links'] );
		}
		unset( $document );
		usort(
			$files,
			static function ( array $a, array $b ) use ( $sort_keys ): int {
				$order = $sort_keys[ $a['url'] ] <=> $sort_keys[ $b['url'] ];

				return 0 !== $order ? $order : strcasecmp( $a['title'], $b['title'] );
			}
		);

		return $files;
	}

	/**
	 * Within a document type and edition, prefer the visitor's language.
	 *
	 * @param string $language Published language or regional edition.
	 * @param string $page     Requested library language.
	 */
	private static function locale_rank( string $language, string $page ): int {
		$en = in_array( $language, array( 'EN', 'EN-EU', 'EN-GB', 'EU' ), true );
		$de = in_array( $language, array( 'DE', 'DE-DE' ), true );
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
	 * A type's position in the register's display order.
	 *
	 * @param string $type A type from self::TYPE_ORDER.
	 */
	private static function rank( string $type ): int {
		$at = array_search( $type, self::TYPE_ORDER, true );

		return is_int( $at ) ? $at : count( self::TYPE_ORDER );
	}

	/**
	 * The product answers of every published product, in product order: the
	 * #15 FAQ field where it is filled, the legacy product FAQ until then.
	 *
	 * Each row names its product's brand (the pa_brand term, the first word of
	 * the name without one), so the register can file an answer under the
	 * brand its product states — the same reading documents() files by.
	 *
	 * @param 'en'|'de' $lang Language of question and answer.
	 * @return list<array{question: string, answer: string, product: string, brand: string, url: string, source: string, source_url: string}>
	 */
	public function answers( string $lang = 'en' ): array {
		$manifest = $this->current();
		return $this->answers_in( $lang, $manifest, $this->products( $manifest, $lang ) );
	}

	/**
	 * Assemble cited answers within the caller's current read.
	 *
	 * @param 'en'|'de'           $lang Answer language.
	 * @param array<string,mixed> $manifest Current authority for this assembly.
	 * @param int[]               $products Native locale product IDs.
	 * @return list<array{question: string, answer: string, product: string, brand: string, url: string, source: string, source_url: string}>
	 */
	private function answers_in( string $lang, array $manifest, array $products ): array {
		$german  = 'de' === ProductText::lang( $lang );
		$answers = array();
		foreach ( $products as $id ) {
			$product = wp_specialchars_decode( get_the_title( $id ), ENT_QUOTES );
			$url     = (string) get_permalink( $id );
			$source  = Publication::canonical_id( $id );
			$brand   = self::brand( $source );
			foreach ( $this->faq_items( $source, $german, $manifest ) as $item ) {
				$answers[] = array(
					'question'   => $item['question'],
					'answer'     => $item['answer'],
					'product'    => $product,
					'brand'      => $brand,
					'url'        => $url,
					'source'     => $item['source'],
					'source_url' => $item['source_url'],
				);
			}
		}

		return $answers;
	}

	/**
	 * Current cited FAQ items in the page's language. Unbound editorial records
	 * remain stored but cannot supply a current technical answer.
	 *
	 * @param int                 $id     Product ID.
	 * @param bool                $german German page.
	 * @param array<string,mixed> $manifest Current authority for this assembly.
	 * @return list<array{question: string, answer: string, source: string, source_url: string}>
	 */
	private function faq_items( int $id, bool $german, array $manifest ): array {
		$items = array();
		foreach ( Publication::faqs_for( $id, $manifest ) as $faq ) {
			$question = $german && '' !== $faq['question_de'] ? $faq['question_de'] : $faq['question'];
			$answer   = $german && '' !== $faq['answer_de'] ? $faq['answer_de'] : $faq['answer'];
			if ( '' === trim( $question ) ) {
				continue;
			}
			$page    = (int) $faq['citation']['page'];
			$title   = Materials::localized_document_title( (string) ( $faq['citation']['title'] ?? '' ), $german, $faq['citation']['url'] );
			$items[] = array(
				'question'   => $question,
				'answer'     => $answer,
				'source'     => '' !== $title
					? sprintf(
						/* translators: 1: document title, 2: page number. */
						__( '%1$s, p. %2$d', 'linker-commerce' ),
						$title,
						$page
					)
					: sprintf(
						/* translators: %d: page number. */
						__( 'p. %d', 'linker-commerce' ),
						$page
					),
				'source_url' => $faq['citation']['url'] . '#page=' . $page,
			);
		}
		return $items;
	}

	/**
	 * A document type as the register names it.
	 *
	 * A known maintained type is authoritative. The retained role only fills
	 * a missing, generic or unknown type; German aliases share the same mapping.
	 *
	 * @param string $stored Stored type.
	 * @param string $role   Stored role, '' when the row states none.
	 */
	public static function type( string $stored, string $role = '' ): string {
		$kind = Materials::document_kind( '', $stored );
		if ( 'document' === $kind || ! in_array( $kind, self::TYPE_ORDER, true ) ) {
			$kind = Materials::document_kind( $role, $stored );
		}

		return in_array( $kind, self::TYPE_ORDER, true ) ? $kind : 'document';
	}

	/**
	 * A document language as stored: `DE`, `EN`, `MUL` (multilingual) or the
	 * combined `DE/EN` / `EN/DE`; a product that states none reads `EN`.
	 *
	 * @param string $stored Stored language.
	 */
	public static function language( string $stored ): string {
		return PublishedDownloads::language( $stored );
	}

	/**
	 * The brand of a product: the pa_brand term where it has one, otherwise
	 * the first word of its name (the live register's own fallback).
	 *
	 * @param int $id Product ID.
	 */
	private static function brand( int $id ): string {
		$brand = ProductText::term_name( $id, 'pa_brand' );
		if ( null !== $brand ) {
			return $brand;
		}
		$name = wp_specialchars_decode( get_the_title( $id ), ENT_QUOTES );

		return (string) strtok( $name, ' ' );
	}
}

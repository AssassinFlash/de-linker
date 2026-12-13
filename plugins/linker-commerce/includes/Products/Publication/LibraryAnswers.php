<?php
/**
 * Cited product answers from one current library assembly.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Products\Publication;

use Linker\Commerce\Products\Faqs;

/**
 * Index only the public documents belonging to these products. Recheck both
 * editions against fresh native state before publishing the formatted rows.
 *
 * @phpstan-type Answer array{question:string,answer:string,question_de:string,answer_de:string,citation:array{url:string,page:int,title?:string}}
 */
final class LibraryAnswers {
	/**
	 * Selected display IDs mapped to the authoritative product.
	 *
	 * @var array<int,int>
	 */
	private array $sources = array();

	/**
	 * Current document associations by source.
	 *
	 * @var array<int,list<array<string,mixed>>>
	 */
	private array $documents = array();

	/**
	 * Exact native facts used by the approved rows, kept only for this assembly.
	 *
	 * @var array<int,array<int,mixed>>
	 */
	private array $evidence = array();

	/**
	 * Scope the current document relations to the visible products.
	 *
	 * @param array<string,mixed> $manifest Current public library.
	 * @param array<int,bool>     $products Display IDs and translation requirements.
	 */
	public function __construct( array $manifest, private readonly array $products ) {
		foreach ( $manifest['products'] as $record ) {
			$source = $record['product_id'];
			if ( ! in_array( $source, $record['published_locale_ids'], true ) ) {
				continue;
			}
			foreach ( $record['published_locale_ids'] as $id ) {
				if ( isset( $products[ $id ] ) ) {
					$this->sources[ $id ]       = $source;
					$this->documents[ $source ] = array();
				}
			}
		}
		foreach ( $manifest['documents'] as $document ) {
			foreach ( $document['product_ids'] as $id ) {
				if ( is_int( $id ) && isset( $this->documents[ $id ] ) ) {
					$this->documents[ $id ][] = $document;
				}
			}
		}
		$this->refresh();
	}

	/** Refresh once per permission boundary and prefetch all requested products. */
	private function refresh(): void {
		if ( $this->sources ) {
			NativeProducts::refresh_runtime();
			_prime_post_caches( array_keys( $this->sources + $this->documents ), true, true );
		}
	}

	/**
	 * A publication or language change must never substitute another source.
	 *
	 * @param int $id Display ID.
	 */
	private function allowed( int $id ): bool {
		return isset( $this->sources[ $id ] )
			&& NativeProducts::published_in_current_read( $id, true )
			&& NativeProducts::canonical_id( $id ) === $this->sources[ $id ]
			&& ( ! $this->products[ $id ] || ( function_exists( 'pll_get_post' ) && ! pll_get_post( $id, 'de' ) ) );
	}

	/**
	 * Apply the same file, alias and evidence checks as a standalone product read.
	 *
	 * @param int $id Display ID.
	 * @return list<Answer>
	 */
	public function for_display( int $id ): array {
		if ( ! $this->allowed( $id ) ) {
			return array();
		}
		$source  = $this->sources[ $id ];
		$entries = Faqs::of( $source );
		if ( ! $entries ) {
			return array();
		}
		$this->evidence[ $id ] = self::evidence( $source, $entries );
		return self::verified( $source, $entries, $this->documents[ $source ] );
	}

	/**
	 * Detect changes to the answer, its byte binding or its maintained document relation.
	 *
	 * @param int              $source Original product.
	 * @param array<int,mixed> $entries Normalized FAQ text and citations.
	 * @return array<int,mixed>
	 */
	private static function evidence( int $source, array $entries ): array {
		return array(
			$entries,
			get_post_meta( $source, EvidenceBindings::FAQ_META_KEY, true ),
			get_post_meta( $source, DocumentRelations::DOCUMENTS_META_KEY, true ),
		);
	}

	/**
	 * Only return rows still authorized after product titles and links were rendered.
	 *
	 * @template Row
	 * @param array<int,list<Row>> $groups Formatted answers in display order.
	 * @return list<Row>
	 */
	public function release( array $groups ): array {
		if ( ! $groups ) {
			return array();
		}
		$this->refresh();
		$rows = array();
		foreach ( $groups as $id => $answers ) {
			if ( ! $this->allowed( $id ) || ! isset( $this->evidence[ $id ] ) ) {
				continue;
			}
			$source = $this->sources[ $id ];
			if ( self::evidence( $source, Faqs::of( $source ) ) === $this->evidence[ $id ] ) {
				array_push( $rows, ...$answers );
			}
		}
		return $rows;
	}

	/**
	 * An association must match the product, exact URL and bound document bytes.
	 *
	 * @param int                            $id Source product.
	 * @param array<int,Answer>              $entries Normalized editorial rows.
	 * @param array<int,array<string,mixed>> $documents Current validated document records.
	 * @return list<Answer>
	 */
	public static function verified( int $id, array $entries, array $documents ): array {
		$answers = array();
		foreach ( $entries as $entry ) {
			foreach ( $documents as $document ) {
				if ( in_array( $id, $document['product_ids'], true ) && in_array( strtok( $entry['citation']['url'], '#' ), $document['aliases'], true ) && EvidenceBindings::matches_faq( $id, $entry, $document ) ) {
					$answers[] = $entry;
					break;
				}
			}
		}
		return $answers;
	}
}

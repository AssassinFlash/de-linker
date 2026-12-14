<?php
/**
 * The abilities' narrow view of the shared Woo publication authority.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );
namespace Linker\Commerce\Abilities;

use Linker\Commerce\Products\Compatibility;
use Linker\Commerce\Products\DocumentLabels;
use Linker\Commerce\Products\Publication;
use Linker\Commerce\Products\PublishedDownloads;
use Linker\Commerce\Products\Publication\CompatibilityClaims;
use Linker\Commerce\Products\SelectionFacts;
use Linker\Commerce\Products\SelectionFactSet;

/** A request snapshot, followed by a fresh source read before release. */
final class PublicationData {
	/**
	 * Fresh Woo authority reader.
	 *
	 * @var (callable():array<string,mixed>)|null
	 */
	private $read;

	/**
	 * Authority behind the current manufacturer pairings.
	 *
	 * @var array<string,mixed>|null
	 */
	private ?array $pair_manifest = null;

	/**
	 * Manufacturer declarations joined to this snapshot.
	 *
	 * @var list<array<string,mixed>>
	 */
	private array $pairs = array();

	/**
	 * Use the native authority or an explicit fixture transport.
	 *
	 * @param callable():array<string,mixed>|null $read Current authority reader, injected by fixtures.
	 */
	public function __construct( ?callable $read = null ) {
		$this->read = $read;
	}

	/**
	 * Read the current source.
	 *
	 * @param int|null $product_id Optional single-model search without partners.
	 * @return array<string,mixed>
	 */
	public function manifest( ?int $product_id = null ): array {
		$this->pair_manifest = null;
		return null === $this->read ? Publication::catalog( $product_id ) : ( $this->read )();
	}

	/**
	 * Restrict all candidates to current source permission.
	 *
	 * @param int[]               $ids Requested candidates.
	 * @param array<string,mixed> $manifest Current snapshot.
	 * @param 'en'|'de'|null      $lang Requested product locale, when present.
	 * @return list<int>
	 */
	public function published( array $ids, array $manifest, ?string $lang = null ): array {
		$out = array();
		foreach ( $ids as $id ) {
			if ( null !== $lang && 0 === ProductText::translated_id( $id, $lang, $manifest ) ) {
				continue;
			}
			foreach ( $manifest['products'] as $product ) {
				if ( $id === $product['product_id'] || in_array( $id, $product['published_locale_ids'], true ) ) {
					if ( '' === ( $product['engineering_role'] ?? '' ) ) {
						$out[] = $id;
					}
					break;
				}
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Read cited figures through the same source authority.
	 *
	 * @param int                 $id Product ID.
	 * @param array<string,mixed> $manifest Current snapshot.
	 * @return array<string,array<string,mixed>>
	 */
	public function figures( int $id, array $manifest ): array {
		return Publication::figures_in_manifest( $id, $manifest );
	}

	/**
	 * Derive facts only from authorized evidence.
	 *
	 * @param int                 $id Product ID.
	 * @param array<string,mixed> $manifest Current snapshot.
	 */
	public function facts( int $id, array $manifest ): SelectionFactSet {
		return SelectionFacts::from_figures( Publication::canonical_id( $id ), $this->figures( $id, $manifest ) );
	}

	/**
	 * Keep evidence in publication order. On a customer read, order only
	 * datasheet slots by language. Leave manuals and other references in place.
	 *
	 * @param int                 $id Product ID.
	 * @param array<string,mixed> $manifest Current snapshot.
	 * @param 'en'|'de'|null      $lang Customer language, or null for evidence.
	 * @return list<array<string,mixed>>
	 */
	public function documents( int $id, array $manifest, ?string $lang = null ): array {
		$canonical = Publication::canonical_id( $id );
		$documents = array_values( array_filter( $manifest['documents'], static fn( array $document ): bool => in_array( $canonical, $document['product_ids'], true ) ) );
		if ( null === $lang ) {
			return $documents;
		}

		$slots  = array();
		$groups = array();
		foreach ( $documents as $slot => $document ) {
			if ( 'datasheet' !== DocumentLabels::kind( '', (string) ( $document['type'] ?? '' ) ) ) {
				continue;
			}
			// Only normalize explicit sheet labels in the customer projection.
			// A role alone must never turn another file into a datasheet.
			$document['type']      = 'datasheet';
			$edition               = DocumentLabels::edition( (string) ( $document['url'] ?? '' ) );
			$language              = (string) ( $edition['locale'] ?? $document['lang'] ?? '' );
			$priority              = PublishedDownloads::locale_rank( $language, $lang );
			$slots[]               = $slot;
			$groups[ $priority ][] = $document;
		}
		if ( empty( $slots ) ) {
			return $documents;
		}
		ksort( $groups );
		foreach ( array_merge( ...$groups ) as $index => $sheet ) {
			$documents[ $slots[ $index ] ] = $sheet;
		}
		return array_values( $documents );
	}

	/**
	 * Use the same first sheet as a Genie product button.
	 *
	 * @param list<array<string,mixed>> $documents Authorized documents in display order.
	 * @return array<string,mixed>|null
	 */
	public static function first_datasheet( array $documents ): ?array {
		foreach ( $documents as $document ) {
			if ( 'datasheet' === ( $document['type'] ?? null ) ) {
				return $document;
			}
		}
		return null;
	}

	/**
	 * Capture the entire candidate and evidence dependency set.
	 *
	 * @param int[]               $ids Complete candidate set.
	 * @param array<string,mixed> $manifest Current snapshot.
	 * @return array<string,mixed>
	 */
	public function dependencies( array $ids, array $manifest ): array {
		$canonical = array_map( array( Publication::class, 'canonical_id' ), $ids );
		$products  = array();
		$documents = array();
		foreach ( $manifest['products'] as $product ) {
			if ( in_array( $product['product_id'], $canonical, true ) ) {
				$products[] = array(
					'product_id'       => $product['product_id'],
					'product_revision' => $product['product_revision'],
				);
			}
		}
		foreach ( $manifest['documents'] as $document ) {
			foreach ( array_intersect( $document['product_ids'], $canonical ) as $id ) {
				$documents[] = array(
					'document_id'       => $document['document_id'],
					'document_revision' => $document['document_revision'],
					'product_id'        => $id,
				);
			}
		}
		return array(
			'products'               => $products,
			'documents'              => $documents,
			'compatibility_revision' => $manifest['compatibility_revision'],
		);
	}

	/**
	 * Revalidate before releasing any current result.
	 *
	 * @param array<string,mixed> $dependencies Original complete dependencies.
	 * @param int|null            $product_id Optional exact-product scope of the original read.
	 */
	public function unchanged( array $dependencies, ?int $product_id = null ): bool {
		return true === Publication::validate_manifest( $dependencies, $this->manifest( $product_id ) )['valid'];
	}

	/**
	 * Assemble supported manufacturer declarations once for a projection.
	 *
	 * @param array<string,mixed> $manifest Current checked publication.
	 * @return list<array<string,mixed>>
	 */
	public function pairs( array $manifest ): array {
		if ( $this->pair_manifest !== $manifest ) {
			$this->pairs         = Compatibility::pairs( $manifest );
			$this->pair_manifest = $manifest;
		}
		return $this->pairs;
	}

	/**
	 * The requested inverter's documented equipment conditions, with their original scope.
	 *
	 * @param int                 $id Published product ID.
	 * @param string              $kind Requested requirement kind.
	 * @param array<string,mixed> $manifest Current snapshot.
	 * @return list<array<string,mixed>>
	 */
	public function requirements( int $id, string $kind, array $manifest ): array {
		$owner       = Publication::canonical_id( $id );
		$declaration = CompatibilityClaims::projection( $manifest['products'], $manifest['documents'], include_evidence: true );
		$titles      = array_column( $manifest['documents'], 'title', 'document_id' );
		$models      = array_column( $manifest['products'], 'model', 'product_id' );
		$rows        = array();
		foreach ( $declaration['requirements'] ?? array() as $row ) {
			if ( $row['inverter_product_id'] !== $owner || $row['kind'] !== $kind ) {
				continue;
			}
			foreach ( $row['documents'] as &$document ) {
				$document['title'] = $titles[ $document['document_id'] ];
				unset( $document['blob_sha256'] );
			}
			unset( $document );
			foreach ( $row['accessories'] as &$part ) {
				$part['model'] = $models[ $part['product_id'] ];
			}
			unset( $part, $row['inverter'] );
			$rows[] = $row;
		}
		return $rows;
	}

	/**
	 * A release is usable only while its products and every cited file are current.
	 *
	 * @param int                 $inverter Inverter ID.
	 * @param int                 $battery Battery ID.
	 * @param array<string,mixed> $manifest Current snapshot.
	 * @return array{verdict:string,conditions:list<array{en:string,de:string}>,documents:list<array{document_id:string,document_revision:string,product_id:int,url:string,page?:int}>,accessories:list<array{model:string,quantity:int,per:string,product_id:int}>}|null
	 */
	public function pairing( int $inverter, int $battery, array $manifest ): ?array {
		if ( count( $this->published( array( $inverter, $battery ), $manifest ) ) !== 2 ) {
			return null;
		}
		$answer = Compatibility::in_pairs( Publication::canonical_id( $inverter ), Publication::canonical_id( $battery ), $this->pairs( $manifest ) );
		if ( null === $answer || array() === $answer['documents'] ) {
			return null;
		}
		foreach ( $answer['accessories'] as $accessory ) {
			$known = false;
			foreach ( $manifest['products'] as $product ) {
				$product_id = (int) ( $product['product_id'] ?? 0 );
				if ( $accessory['product_id'] === $product_id ) {
					$known = true;
					break;
				}
			}
			if ( ! $known ) {
				return null;
			}
		}
		$allowed = array();
		foreach ( array_merge( $this->documents( $inverter, $manifest ), $this->documents( $battery, $manifest ) ) as $document ) {
			foreach ( array_merge( array( $document['url'] ), $document['aliases'] ) as $url ) {
				$allowed[ $url ] = true;
			}
		}
		foreach ( $answer['documents'] as $document ) {
			if ( ! isset( $allowed[ $document['url'] ] ) ) {
				return null;
			}
		}
		return $answer;
	}
}

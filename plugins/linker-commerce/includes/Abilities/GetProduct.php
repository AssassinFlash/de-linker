<?php
/**
 * Ability linker/get-product.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Abilities;

use Linker\Commerce\Products\Publication;
use Linker\Commerce\Products\DocumentLabels;
use WC_Product;

/**
 * One published product: selection facts, cited figures, attributes, documents
 * and commerce state. Cited FAQ answers use the same current source gate as
 * the product page and document library.
 */
final class GetProduct {
	/**
	 * Use the shared current authority.
	 *
	 * @param PublicationData $publication Current source reader.
	 */
	public function __construct( private readonly PublicationData $publication = new PublicationData() ) {}


	/**
	 * Ability name.
	 */
	public const NAME = 'linker/get-product';

	/**
	 * Arguments for wp_register_ability(), apart from the category.
	 *
	 * @return array<string, mixed>
	 */
	public function args(): array {
		return array(
			'label'               => __( 'Get a product', 'linker-commerce' ),
			'description'         => __( 'Returns one published product: facts, figures, attributes, documents and FAQ.', 'linker-commerce' ),
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'product_id'       => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => __( 'Product ID.', 'linker-commerce' ),
					),
					'requirement_kind' => array(
						'type' => 'string',
						'enum' => array( 'backup', 'meter', 'parallel_controller' ),
					),
					'lang'             => array(
						'type' => 'string',
						'enum' => array( 'en', 'de' ),
					),
				),
				'required'             => array( 'product_id' ),
				'additionalProperties' => false,
			),
			'output_schema'       => array(
				'type'                 => 'object',
				'properties'           => array(
					'product_id'   => array( 'type' => 'integer' ),
					'title'        => array( 'type' => 'string' ),
					'url'          => array( 'type' => 'string' ),
					'sku'          => array( 'type' => 'string' ),
					'model'        => array( 'type' => array( 'string', 'null' ) ),
					'brand'        => array( 'type' => array( 'string', 'null' ) ),
					'series'       => array( 'type' => array( 'string', 'null' ) ),
					'facts'        => array(
						'description' => __( 'Selection facts of the product.', 'linker-commerce' ),
						'type'        => 'object',
					),
					'figures'      => array(
						'description' => __( 'Cited figure entries as stored.', 'linker-commerce' ),
						'type'        => 'object',
					),
					'attributes'   => array(
						'type'                 => 'object',
						'additionalProperties' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
					),
					'documents'    => array(
						'type'  => 'array',
						'items' => array( 'type' => 'object' ),
					),
					'faq'          => array(
						'type'  => 'array',
						'items' => array(
							'type'                 => 'object',
							'properties'           => array(
								'question' => array( 'type' => 'string' ),
								'answer'   => array( 'type' => 'string' ),
							),
							'required'             => array( 'question', 'answer' ),
							'additionalProperties' => false,
						),
					),
					'requirements' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'object' ),
					),
					'commerce'     => ProductCommerce::schema(),
				),
				'required'             => array( 'product_id', 'title', 'url', 'sku', 'model', 'brand', 'series', 'facts', 'figures', 'attributes', 'documents', 'faq', 'commerce' ),
				'additionalProperties' => false,
			),
			'execute_callback'    => array( $this, 'execute' ),
			'permission_callback' => array( $this, 'can_execute' ),
			'meta'                => RestMeta::readonly(),
		);
	}

	/**
	 * Anyone may read a published product.
	 */
	public function can_execute(): bool {
		return true;
	}

	/**
	 * One published product, or an empty record when it is not published.
	 *
	 * @param array<string, mixed>|object $input product_id and optional lang.
	 * @return array<string, mixed>
	 */
	public function execute( $input = array() ): array {
		$input    = (array) $input;
		$id       = (int) ( $input['product_id'] ?? 0 );
		$lang     = ProductText::lang( $input['lang'] ?? null );
		$only     = isset( $input['requirement_kind'] ) ? null : $id;
		$manifest = $this->publication->manifest( $only );
		if ( array() === $this->publication->published( array( $id ), $manifest, $lang ) ) {
			return $this->empty( $id, $lang );
		}
		$viewer       = ProductCommerce::viewer();
		$product      = wc_get_product( $id );
		$facts        = $this->publication->facts( $id, $manifest );
		$ids          = array( $id );
		$requirements = array();
		if ( isset( $input['requirement_kind'] ) ) {
			$requirements = $this->publication->requirements( $id, $input['requirement_kind'], $manifest );
			foreach ( $requirements as $row ) {
				$ids = array_merge( $ids, array_column( $row['accessories'], 'product_id' ), array_column( $row['documents'], 'product_id' ) );
				if ( isset( $row['applicability']['controller_product_id'] ) ) {
					$ids[] = $row['applicability']['controller_product_id'];
				}
			}
		}
		$dependencies = $this->publication->dependencies( $ids, $manifest );

		$result = array(
			'product_id'   => $id,
			'title'        => ProductText::title( $id, $lang, $manifest ),
			'url'          => ProductText::url( $id, $lang, $manifest ),
			'sku'          => $product instanceof WC_Product ? (string) $product->get_sku() : '',
			'facts'        => $facts->to_array(),
			'figures'      => (object) $this->publication->figures( $id, $manifest ),
			'attributes'   => (object) $this->attributes( $id ),
			'requirements' => $requirements,
			'faq'          => $this->faq( $id, $lang, $manifest ),
			...$this->customer_fields( $id, $lang, $manifest, $product instanceof WC_Product ? $product : null ),
		);
		if ( ! $this->publication->unchanged( $dependencies, $only ) ) {
			return $this->empty( $id, $lang );
		}
		if ( ! empty( $result['commerce']['price_visible'] ) && ! ProductCommerce::may_release_price( $viewer ) ) {
			unset( $result['commerce']['price'], $result['commerce']['price_line'] );
			$result['commerce']['price_visible'] = false;
		}
		return $result;
	}

	/**
	 * Public product details shared by get-product and the interactive comparison.
	 *
	 * @param int                 $id Source product ID.
	 * @param 'en'|'de'           $lang Customer language.
	 * @param array<string,mixed> $manifest Validated publication snapshot.
	 * @param WC_Product|null     $product Already loaded source product.
	 * @return array{model:?string,brand:?string,series:?string,documents:list<array<string,mixed>>,commerce:array<string,mixed>}
	 */
	public function customer_fields( int $id, string $lang, array $manifest, ?WC_Product $product = null ): array {
		$documents = $this->publication->documents( $id, $manifest, $lang );
		$models    = $manifest['label_models'] ?? array_column( $manifest['products'], 'model' );
		foreach ( $documents as &$document ) {
			$purpose = DocumentLabels::purpose( $document['url'], $lang, $models );
			if ( '' !== $purpose ) {
				$document['display_purpose'] = $purpose;
			}
		}
		unset( $document );
		return array(
			'model'     => ProductText::term_name( $id, 'pa_model' ),
			'brand'     => ProductText::term_name( $id, 'pa_brand' ),
			'series'    => ProductText::term_name( $id, 'pa_series' ),
			'documents' => $documents,
			'commerce'  => ProductCommerce::of( $id, $product, $lang ),
		);
	}

	/**
	 * Visible product attributes as slug lists, keyed by taxonomy.
	 *
	 * @param int $product_id Product ID.
	 * @return array<string, list<string>>
	 */
	private function attributes( int $product_id ): array {
		$out = array();
		foreach ( array( 'pa_application', 'pa_phase', 'pa_brand', 'pa_model', 'pa_series' ) as $taxonomy ) {
			$slugs = ProductText::term_slugs( $product_id, $taxonomy );
			if ( array() !== $slugs ) {
				$out[ $taxonomy ] = $slugs;
			}
		}

		return $out;
	}

	/**
	 * FAQ entries in the requested language.
	 *
	 * @param int                 $product_id Product ID.
	 * @param 'en'|'de'           $lang    Language.
	 * @param array<string,mixed> $manifest Current source snapshot.
	 * @return list<array{question: string, answer: string}>
	 */
	private function faq( int $product_id, string $lang, array $manifest ): array {
		$out = array();
		foreach ( Publication::faqs_for( $product_id, $manifest ) as $entry ) {
			$question = $entry[ 'de' === $lang ? 'question_de' : 'question' ];
			$answer   = $entry[ 'de' === $lang ? 'answer_de' : 'answer' ];
			if ( '' !== $question && '' !== $answer ) {
				$out[] = array(
					'question' => $question,
					'answer'   => $answer,
				);
			}
		}

		return $out;
	}

	/**
	 * An empty record for a missing product: the schema still holds.
	 *
	 * @param int       $id   Requested ID.
	 * @param 'en'|'de' $lang Language.
	 * @return array<string, mixed>
	 */
	private function empty( int $id, string $lang ): array {
		unset( $lang );

		return array(
			'product_id'   => $id,
			'title'        => '',
			'url'          => '',
			'sku'          => '',
			'model'        => null,
			'brand'        => null,
			'series'       => null,
			'facts'        => (object) array(),
			'figures'      => (object) array(),
			'attributes'   => (object) array(),
			'documents'    => array(),
			'faq'          => array(),
			'requirements' => array(),
			'commerce'     => ProductCommerce::hidden(),
		);
	}
}

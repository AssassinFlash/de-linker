<?php
/**
 * Product reads for the storefront and its equipment cards.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Products;

use WC_Product;

/** Bind registry material to Woo products and invalidate derived views together. */
final class Materials {

	/**
	 * Source IDs of translated models.
	 *
	 * @var array<int,int>
	 */
	private static array $sources = array();

	/**
	 * Localized legacy fields by model.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private static array $acf = array();

	/**
	 * Localized product identities.
	 *
	 * @var array<string,array{brand:string,model:string,kind:string,material_id:string}>
	 */
	private static array $identities = array();

	/**
	 * Localized specifications by model.
	 *
	 * @var array<string,SpecificationRows>
	 */
	private static array $specifications = array();

	/**
	 * Displayed card rows by model, language and limit.
	 *
	 * @var array<string,list<array{key:string,label:string,value:string}>>
	 */
	private static array $card_rows = array();

	/**
	 * Version of the product data read during this request.
	 *
	 * @var int
	 */
	private static int $revision = 0;

	/** Product writes invalidate both source and translated display fields. */
	public static function reset_cache(): void {
		self::$sources        = array();
		self::$acf            = array();
		self::$identities     = array();
		self::$specifications = array();
		self::$card_rows      = array();
		++self::$revision;
	}

	/** Identifies the current read for assembled cards and archives. */
	public static function cache_revision(): int {
		return self::$revision;
	}

	/**
	 * The registry, decoded once per request.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $registry = null;

	/**
	 * Product ID to its bound material IDs, built once per request.
	 *
	 * @var array<int, list<string>>|null
	 */
	private static ?array $product_index = null;

	/**
	 * The material registry.
	 *
	 * @return array<string, mixed>
	 */
	public static function registry(): array {
		if ( null === self::$registry ) {
			self::$registry = ProductFiles::registry();
		}
		return self::$registry;
	}

	/**
	 * The registry material bound to the product. Where several materials
	 * share a binding, only the one matching the Woo product's model can speak
	 * for it; an internal component cannot stand in for the complete product.
	 *
	 * @param int $product_id The product.
	 * @return array<string, mixed>|null
	 */
	public static function material_for_product( int $product_id ): ?array {
		if ( null === self::$product_index ) {
			self::$product_index = array();
			foreach ( self::registry()['materials'] ?? array() as $id => $material ) {
				if ( ! \is_array( $material ) ) {
					continue;
				}
				foreach ( $material['bindings']['woo_product_ids'] ?? array() as $bound ) {
					$bound = (int) $bound;
					if ( $bound > 0 && ! \in_array( (string) $id, self::$product_index[ $bound ] ?? array(), true ) ) {
						self::$product_index[ $bound ][] = (string) $id;
					}
				}
			}
		}
		$source = $product_id;
		$bound  = self::$product_index[ $source ] ?? array();
		if ( array() === $bound ) {
			// A German twin carries no registry binding of its own: the
			// English source row is the bound one.
			$source = self::source_product_id( $product_id );
			$bound  = self::$product_index[ $source ] ?? array();
		}
		if ( array() === $bound ) {
			return null;
		}
		if ( \count( $bound ) > 1 ) {
			$model   = \trim( (string) \get_post_meta( $source, '_delinker_model', true ) );
			$matches = array();
			foreach ( $bound as $material_id ) {
				$identity = self::registry()['materials'][ $material_id ]['identity'] ?? array();
				foreach ( array( 'model', 'manufacturer_part_number' ) as $field ) {
					$candidate = \is_array( $identity ) ? \trim( (string) ( $identity[ $field ] ?? '' ) ) : '';
					if ( '' !== $model && '' !== $candidate && 0 === \strcasecmp( $model, $candidate ) ) {
						$matches[] = $material_id;
						break;
					}
				}
			}
			if ( 1 !== \count( $matches ) ) {
				return null;
			}
			$bound = $matches;
		}
		$material = self::registry()['materials'][ $bound[0] ] ?? null;
		return \is_array( $material ) ? $material : null;
	}

	/**
	 * The product's identity as the live page reads it: the registry's, with
	 * the product's own model designation where it holds its own figures.
	 *
	 * @param WC_Product $product The product.
	 * @return array{brand: string, model: string, kind: string, material_id: string}
	 */
	public static function identity( WC_Product $product ): array {
		$id  = (int) $product->get_id();
		$key = ProductLanguage::locale() . ':' . $id;
		if ( isset( self::$identities[ $key ] ) ) {
			return self::$identities[ $key ];
		}
		$material = self::material_for_product( $id );
		$identity = \is_array( $material ) && \is_array( $material['identity'] ?? null ) ? $material['identity'] : array();
		$brand    = (string) ( $identity['manufacturer'] ?? '' );
		$model    = (string) ( $identity['model'] ?? '' );
		$kind     = (string) ( $identity['kind'] ?? '' );
		if ( '' === $kind ) {
			// A product with no registry material (or one whose binding still
			// names a pre-migration product id) carries the old system's own
			// type: _delinker_type, the vocabulary behind the delivered
			// product sets (inverter / battery / system / meter / ems / ct —
			// 265 products on the 2026-10-15 production read). The card's
			// order table is read by this value, so without the fallback
			// every such card fell to 'other' and swapped its fourth row
			// (measured: the ESA cabinet's card showed Max. efficiency where
			// the live card shows Ingress protection IP54).
			$kind = (string) \get_post_meta( $id, '_delinker_type', true );
		}
		if ( '' === $kind ) {
			$kind = 'other';
		}
		if ( null !== SelectionFacts::native_figures( $id ) ) {
			$own_model = \trim( (string) \get_post_meta( $id, '_delinker_model', true ) );
			if ( '' !== $own_model && 'bundle' !== (string) \get_post_meta( $id, '_delinker_sku_kind', true ) ) {
				$model = $own_model;
			}
		}
		if ( '' === $brand ) {
			$terms = \get_the_terms( $id, 'product_brand' );
			$term  = ( \is_array( $terms ) && 1 === \count( $terms ) ) ? \reset( $terms ) : null;
			if ( $term instanceof \WP_Term ) {
				$brand = (string) $term->name;
			}
		}
		self::$identities[ $key ] = array(
			'brand'       => $brand,
			'model'       => $model,
			'kind'        => $kind,
			'material_id' => \is_array( $material ) ? (string) ( $material['material_id'] ?? '' ) : '',
		);
		return self::$identities[ $key ];
	}

	/**
	 * The page's contract type for a product kind (tv_woo_b2b_type's map).
	 *
	 * @param string $kind The kind.
	 */
	public static function contract_type( string $kind ): string {
		$types = array(
			'hybrid_inverter'     => 'inverter',
			'string_inverter'     => 'inverter',
			'inverter'            => 'inverter',
			'battery_system'      => 'battery',
			'battery_module'      => 'battery',
			'storage_system'      => 'system',
			'hybrid_system'       => 'system',
			'all_in_one_system'   => 'system',
			'energy_meter'        => 'meter',
			'current_transformer' => 'ct',
			'ems'                 => 'ems',
			'ev_charger'          => 'accessory',
			'accessory'           => 'accessory',
		);
		return $types[ $kind ] ?? 'other';
	}

	/**
	 * The contract facts of a product, keyed by the shop's own spec
	 * vocabulary: the registry's maintained specifications when present,
	 * otherwise the Woo product's own figures. A registry value explicitly marked as a
	 * merged upper limit is not a product capacity; the native product's range
	 * is used when present, and the misleading scalar is otherwise omitted.
	 *
	 * @param WC_Product $product The product.
	 * @return array<string, array<string, mixed>>
	 */
	public static function facts( WC_Product $product ): array {
		$id       = (int) $product->get_id();
		$material = self::material_for_product( $id );
		$specs    = $material['technical']['specifications'] ?? array();
		if ( \is_array( $specs ) && array() !== $specs ) {
			$energy = $specs['battery_rated_energy'] ?? array();
			if ( \is_array( $energy ) && \str_contains( \strtolower( (string) ( $energy['unit'] ?? '' ) ), 'merged value' ) ) {
				$own   = SelectionFacts::native_figures( self::source_product_id( $id ) );
				$range = $own['battery_rated_energy'] ?? null;
				if ( \is_array( $range ) && 0 === \strcasecmp( \trim( (string) ( $range['unit'] ?? '' ) ), 'kWh' )
					&& 1 === \preg_match( '/^\s*\d+(?:[.,]\d+)?\s*[-–~]\s*\d+(?:[.,]\d+)?\s*$/u', (string) ( $range['value'] ?? '' ) ) ) {
					$specs['battery_rated_energy'] = $range;
				} else {
					unset( $specs['battery_rated_energy'] );
				}
			}
			return $specs;
		}
		$own = SelectionFacts::native_figures( $id );
		if ( null === $own ) {
			$source = self::source_product_id( $id );
			$own    = $source === $id ? null : SelectionFacts::native_figures( $source );
		}
		return $own ?? array();
	}

	/**
	 * One set of localized rows per product and language until a product write.
	 *
	 * @param WC_Product $product Product supplying the facts.
	 * @param bool       $de German display requested.
	 */
	private static function specifications( WC_Product $product, bool $de ): SpecificationRows {
		$key = ( $de ? 'de:' : 'en:' ) . $product->get_id();

		return self::$specifications[ $key ] ??= new SpecificationRows( self::facts( $product ), $de );
	}

	/**
	 * The displayed specification rows of this product.
	 *
	 * @param WC_Product $product Product supplying the facts.
	 * @return array<string,array{label:string,value:string,card:string,localised:bool}>
	 */
	public static function specs( WC_Product $product ): array {
		return self::specifications( $product, ProductLanguage::is_de() )->rows();
	}

	/**
	 * One spec row's text: the German twin when the page is German, the unit
	 * joined to the value, the power class, the qualifier note.
	 *
	 * @param WC_Product           $product The product.
	 * @param string               $key     The vocabulary key.
	 * @param string               $field   The registry field.
	 * @param array<string, mixed> $fact    The fact row.
	 * @param bool                 $de      Whether the page is German.
	 * @return array{value: string, german: bool, label_key: string, unit: string}
	 */
	public static function spec_text( WC_Product $product, string $key, string $field, array $fact, bool $de ): array {
		return self::specifications( $product, $de )->text( $key, $field, $fact );
	}

	/**
	 * The product row a translation belongs to: the English source product of
	 * a German twin (the registry bindings and the German content overlays
	 * hang off the English row).
	 *
	 * @param int $product_id The product ID.
	 */
	public static function source_product_id( int $product_id ): int {
		if ( isset( self::$sources[ $product_id ] ) ) {
			return self::$sources[ $product_id ];
		}
		if ( \function_exists( 'pll_get_post' ) && \function_exists( 'pll_get_post_language' ) ) {
			$language = pll_get_post_language( $product_id );
			if ( 'en' !== $language ) {
				$source = pll_get_post( $product_id, 'en' );
				if ( $source > 0 ) {
					self::$sources[ $product_id ] = $source;
					return self::$sources[ $product_id ];
				}
			}
		}
		self::$sources[ $product_id ] = $product_id;
		return self::$sources[ $product_id ];
	}

	/**
	 * The product's legacy ACF JSON in the page's language: the German overlay
	 * (`_linker_de_acf_json`, stored on the English source row) on a German
	 * page, the English JSON otherwise.
	 *
	 * @param int $product_id The product.
	 * @return array<string, mixed>
	 */
	public static function acf( int $product_id ): array {
		if ( ! ProductLanguage::is_de() ) {
			return self::english_acf( $product_id );
		}
		$key = 'de:' . $product_id;
		if ( ! isset( self::$acf[ $key ] ) ) {
			$data = self::decode( \get_post_meta( $product_id, '_linker_de_acf_json', true ) );
			if ( array() === $data ) {
				$source = self::source_product_id( $product_id );
				if ( $source !== $product_id ) {
					self::$acf[ $key ] = self::acf( $source );
					return self::$acf[ $key ];
				}
			}
			self::$acf[ $key ] = self::terms_in( $data );
		}
		return self::$acf[ $key ];
	}

	/**
	 * Source model lists stay English in every storefront language.
	 *
	 * @param int $id Product that holds the English legacy fields.
	 * @return array<string,mixed>
	 */
	public static function english_acf( int $id ): array {
		return self::$acf[ 'en:' . $id ] ??= self::decode( \get_post_meta( $id, '_tv_legacy_acf_json', true ) );
	}

	/**
	 * The reviewed terms through every string of a decoded ACF value.
	 *
	 * @param array<string, mixed> $value Decoded ACF value.
	 * @return array<string, mixed>
	 */
	private static function terms_in( array $value ): array {
		foreach ( $value as $key => $entry ) {
			if ( \is_array( $entry ) ) {
				$value[ $key ] = self::terms_in( $entry );
			} elseif ( \is_string( $entry ) ) {
				$value[ $key ] = ProductLanguage::apply_terms( $entry, true );
			}
		}
		return $value;
	}

	/**
	 * One JSON meta value as an array, array() when it holds none.
	 *
	 * @param mixed $value The raw meta value.
	 * @return array<string, mixed>
	 */
	private static function decode( $value ): array {
		$decoded = \is_string( $value ) ? \json_decode( $value, true ) : ( \is_array( $value ) ? $value : null );
		return \is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * The registry's compatibility relationships of a product's material.
	 *
	 * @param int $product_id The product.
	 * @return list<array<string, mixed>>
	 */
	public static function relationships( int $product_id ): array {
		$material = self::material_for_product( $product_id );
		if ( ! \is_array( $material ) ) {
			return array();
		}
		$rels = $material['technical']['relationships'] ?? array();
		return \is_array( $rels ) ? \array_values( \array_filter( $rels, 'is_array' ) ) : array();
	}

	/**
	 * The gallery image ids in the live order: the featured image, the
	 * gallery rows, feature cards, scenarios (tv_product_v5_gallery_ids).
	 *
	 * @return list<int>
	 * @param WC_Product           $product The product.
	 * @param array<string, mixed> $acf The decoded ACF JSON.
	 */
	public static function gallery_ids( WC_Product $product, array $acf ): array {
		$ids         = array();
		$featured_id = (int) $product->get_image_id();
		if ( $featured_id && \wp_attachment_is_image( $featured_id ) ) {
			$ids[] = $featured_id;
		}
		$sources = array(
			array( 'product_gallery', 'gallery_image' ),
			array( 'feature_cards', 'feature_image' ),
			array( 'application_scenarios', 'scenario_image' ),
		);
		foreach ( $sources as $source ) {
			$rows = isset( $acf[ $source[0] ] ) && \is_array( $acf[ $source[0] ] ) ? $acf[ $source[0] ] : array();
			foreach ( $rows as $row ) {
				$image_id = isset( $row[ $source[1] ] ) ? (int) $row[ $source[1] ] : 0;
				if ( $image_id && \wp_attachment_is_image( $image_id ) && ! \in_array( $image_id, $ids, true ) ) {
					$ids[] = $image_id;
				}
			}
		}
		// WooCommerce's own gallery field is one comma-separated list
		// (`WC_Meta_Box_Product_Images::save`; the products carry
		// "6504,6505"). Casting that string to an array yields its one
		// element, which is what this read did until 2026-10-13: every
		// product showed one image fewer than its editor holds, and the
		// product page lost its second picture and its whole thumbnail strip
		// (linker_pdp_gallery_pair/thumbs render nothing below two ids). An
		// array is still accepted — the field has held serialized arrays, and
		// both shapes name ids.
		$gallery = \get_post_meta( (int) $product->get_id(), '_product_image_gallery', true );
		$editor  = \array_filter( \array_map( 'intval', \is_array( $gallery ) ? $gallery : \explode( ',', (string) $gallery ) ) );
		foreach ( $editor as $image_id ) {
			if ( \wp_attachment_is_image( $image_id ) && ! \in_array( $image_id, $ids, true ) ) {
				$ids[] = $image_id;
			}
		}
		return $ids;
	}

	/**
	 * The key figures of a product's purchase panel: the product type's first
	 * spec keys in the type's own order.
	 *
	 * @param WC_Product $product The product.
	 * @param int        $limit   How many rows the panel holds.
	 * @return list<array{key: string, label: string, value: string}>
	 */
	public static function key_stats( WC_Product $product, int $limit = 4 ): array {
		$order = array(
			'inverter'  => array( 'ac_power', 'phase', 'mppt', 'efficiency', 'batt_voltage', 'ip', 'weight', 'dimensions' ),
			'system'    => array( 'ac_power', 'nominal_kwh', 'phase', 'chemistry', 'ip', 'temp', 'weight', 'dimensions' ),
			'battery'   => array( 'usable_kwh', 'nominal_kwh', 'nom_voltage', 'chemistry', 'charge_a', 'discharge_a', 'max_fault_current_a', 'ip', 'weight' ),
			'meter'     => array( 'accuracy', 'ratio', 'interface', 'ip', 'temp', 'weight', 'dimensions' ),
			'ct'        => array( 'ratio', 'accuracy', 'burden', 'temp', 'weight', 'dimensions' ),
			'ems'       => array( 'devices', 'interface', 'ip', 'temp', 'weight', 'dimensions' ),
			'accessory' => array( 'phase', 'max_current_a', 'switching_time', 'ac_power', 'interface', 'ip', 'temp', 'weight', 'dimensions' ),
			'other'     => array( 'nom_voltage', 'interface', 'ip', 'temp', 'weight', 'dimensions' ),
		);
		$kind  = self::contract_type( (string) self::identity( $product )['kind'] );
		$specs = self::specifications( $product, ProductLanguage::is_de() )->panel_rows();
		if ( 'accessory' === $kind && isset( $specs['phase'] ) ) {
			$specs['phase']['label'] = __( 'Phases', 'linker-commerce' );
		}
		return self::highlights( $specs, $order[ $kind ] ?? $order['other'], $limit );
	}

	/**
	 * The catalogue card's fact rows: the registry's figures in the card's own
	 * order, per the material type the live catalogue renders it with. The
	 * order table is read from the live card DOM (89 cards measured
	 * 2026-10-12 across the shop's three pages and the inverter archive):
	 * power modules read rated AC power / phase / MPPT / max. efficiency,
	 * the single-phase ones add their nominal AC voltage, the ESA battery
	 * modules usable energy / cell chemistry / ingress protection / system
	 * energy range, the transfer switches communication / ingress protection /
	 * weight / dimensions, the EcoFlow hybrid families phase / MPPT /
	 * efficiency / AC output. A missing row is skipped, never swapped, so the
	 * card's height follows its own data.
	 *
	 * @param WC_Product $product The product.
	 * @param int        $limit   How many rows the card holds.
	 * @return list<array{key: string, label: string, value: string}>
	 */
	public static function card_facts( WC_Product $product, int $limit = 4 ): array {
		$cache_key = ProductLanguage::locale() . ':' . $product->get_id() . ':' . $limit;
		if ( isset( self::$card_rows[ $cache_key ] ) ) {
			return self::$card_rows[ $cache_key ];
		}
		// The figures live on the English record (#9): a German product's card
		// states the same values as its English twin because it reads them
		// through the same swap the selection facts use (i18n's
		// facts_product_id listener); without a language layer the asked-for
		// product answers itself.
		if ( \function_exists( 'has_filter' ) && \has_filter( 'linker_commerce_facts_product_id' ) ) {
			/**
			 * Filters the product the selection facts answer for; documented
			 * where it is registered (Linker\I18n\Woo\Storefront).
			 *
			 * @since 0.1.0
			 *
			 * @param int $product_id The product ID asked for.
			 */
			$source = (int) \apply_filters( 'linker_commerce_facts_product_id', (int) $product->get_id() );
			if ( $source > 0 && $source !== (int) $product->get_id() ) {
				$swapped = \wc_get_product( $source );
				if ( $swapped instanceof WC_Product ) {
					$product = $swapped;
				}
			}
		}
		$order = array(
			// The live's own material types first.
			'fixed_system'    => array( 'ac_power', 'phase', 'mppt', 'efficiency', 'ac_nom_voltage', 'system_range' ),
			'transfer_switch' => array( 'interface', 'ip', 'weight', 'dimensions', 'cooling_method' ),
			'battery_module'  => array( 'usable_kwh', 'nom_voltage', 'chemistry', 'ip', 'nominal_kwh' ),
			'ev_charger'      => array( 'ac_power', 'phase', 'rated_current_a', 'rated_voltage', 'ip', 'weight', 'nom_voltage', 'temp' ),
			// Contract types (contract_type()) for the rest.
			'inverter'        => array( 'ac_power', 'phase', 'mppt', 'efficiency', 'ac_output_kw_max', 'nom_voltage' ),
			'system'          => array( 'ac_power', 'nominal_kwh', 'phase', 'ip', 'ingress_protection', 'altitude', 'altitude_m', 'interface', 'ac_pf', 'usable_kwh', 'nom_voltage', 'chemistry', 'dimensions' ),
			'battery'         => array( 'usable_kwh', 'nom_voltage', 'chemistry', 'ip', 'system_range', 'nominal_kwh' ),
			'meter'           => array( 'accuracy', 'interface', 'ip', 'accuracy_class_reactive', 'communication_address_range', 'ratio', 'weight', 'dimensions' ),
			'ct'              => array( 'ratio', 'accuracy', 'burden', 'temp', 'interface', 'ip', 'weight' ),
			'ems'             => array( 'current_measurement', 'measurement_accuracy', 'measuring_cycle', 'ev_chargers', 'ip', 'ingress_protection', 'temp', 'operating_temp_range', 'operating_temperature_range', 'datalogger', 'box_material', 'dimensions', 'dimensions_hwd', 'power_consumption', 'interface', 'weight' ),
			'accessory'       => array( 'ac_power', 'phase', 'rated_current_a', 'rated_voltage', 'ip', 'ingress_protection', 'weight', 'accessory_option', 'altitude', 'interface', 'nom_voltage', 'temp' ),
			'other'           => array( 'ac_power', 'nominal_kwh', 'phase', 'mppt', 'efficiency', 'ac_output_w_nominal', 'backup_power_kw', 'max_pv_input_power_w', 'max_input_current_per_mppt_a', 'ip', 'interface', 'weight', 'temp' ),
		);
		$type  = (string) self::identity( $product )['kind'];
		$keys  = $order[ $type ] ?? $order[ self::contract_type( $type ) ] ?? $order['other'];
		$specs = self::specs( $product );
		if ( in_array( 'phase', $keys, true ) && ! isset( $specs['phase'] ) ) {
			$phase = SelectionFacts::for_product( $product->get_id() )->phase;
			if ( is_int( $phase ) ) {
				$specs['phase'] = array(
					'label' => __( 'Phase', 'linker-commerce' ),
					'value' => 1 === $phase ? __( 'Single-phase', 'linker-commerce' ) : __( 'Three-phase', 'linker-commerce' ),
				);
			}
		}
		self::$card_rows[ $cache_key ] = self::highlights( $specs, $keys, $limit );
		return self::$card_rows[ $cache_key ];
	}

	/**
	 * Both panels and cards use the first available values in their own order.
	 *
	 * @param array<string,array{label:string,value:string}> $specs Displayed figures.
	 * @param string[]                                       $keys Ordered keys.
	 * @param int                                            $limit Number of rows.
	 * @return list<array{key:string,label:string,value:string}>
	 */
	private static function highlights( array $specs, array $keys, int $limit ): array {
		$out = array();
		foreach ( $keys as $key ) {
			if ( ! isset( $specs[ $key ] ) ) {
				continue;
			}
			$out[] = array(
				'key'   => $key,
				'label' => $specs[ $key ]['label'],
				'value' => ProductLanguage::de_number( $specs[ $key ]['value'] ),
			);
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}

	/** The document migration scripts and publication use the same option. */
	public const DE_DOCUMENT_TITLES = DocumentLabels::DE_DOCUMENT_TITLES;

	/**
	 * Retained for the compatibility migration and linker-tools discovery feed.
	 *
	 * @param string    $text Customer copy.
	 * @param bool|null $german Explicit language, or the current page.
	 */
	public static function apply_terms( string $text, ?bool $german = null ): string {
		return ProductLanguage::apply_terms( $text, $german );
	}

	/**
	 * The HS3 and CB2 migration checks resolve this public method by name.
	 *
	 * @param string    $title Stored title.
	 * @param bool|null $german Explicit language, or the current page.
	 * @param string    $url Published file.
	 */
	public static function localized_document_title( string $title, ?bool $german = null, string $url = '' ): string {
		return DocumentLabels::title( $title, $german, $url );
	}

	/**
	 * Linker Tools uses the current document label for live Genie citations.
	 *
	 * @param string $kind Published kind.
	 */
	public static function document_kind_label( string $kind ): string {
		return DocumentLabels::kind_label( $kind );
	}

	/**
	 * Linker Tools uses the purpose beside the model in Genie citations.
	 *
	 * @param string   $url Published file.
	 * @param string   $locale Requested language.
	 * @param string[] $models Models already named in the citation.
	 */
	public static function document_purpose( string $url, string $locale, array $models ): string {
		return DocumentLabels::purpose( $url, $locale, $models );
	}
}

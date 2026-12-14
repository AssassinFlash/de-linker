<?php
/**
 * Published product families and their representative models.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Storefront;

use Linker\Commerce\Products\Materials;
use Linker\Commerce\Products\Publication;

/**
 * Family membership is authored against the English Woo item number.
 *
 * @phpstan-type Definition array{key:string,en?:string,de?:string,lead_sku:string,member_skus:list<string>}
 * @phpstan-type Family array{key:string,name:string,lead:int,ids:list<int>,leads:array<string,int>}
 */
final class CanonicalProductFamilies {
	public const FAMILIES = array(
		'goodwe-esa-eta-g20' => array(
			'en'          => 'GoodWe ESA ETA-G20 Series',
			'de'          => 'GoodWe ESA ETA-G20-Serie',
			'lead_sku'    => 'DLK-GOODWE-GW29999KETAG20',
			'member_skus' => array( 'DLK-GOODWE-GW5KETAG20', 'DLK-GOODWE-GW6KETAG20', 'DLK-GOODWE-GW8KETAG20', 'DLK-GOODWE-GW9999KETAG20', 'DLK-GOODWE-GW10KETAG20', 'DLK-GOODWE-GW12KETAG20', 'DLK-GOODWE-GW15KETAG20', 'DLK-GOODWE-GW20KETAG20', 'DLK-GOODWE-GW25KETAG20', 'DLK-GOODWE-GW29999KETAG20', 'DLK-GOODWE-GW30KETAG20' ),
		),
		'goodwe-esa-eha-g20' => array(
			'en'          => 'GoodWe ESA EHA-G20 Series',
			'de'          => 'GoodWe ESA EHA-G20-Serie',
			'lead_sku'    => 'DLK-GOODWE-GW5KEHAG20',
			'member_skus' => array( 'DLK-GOODWE-GW3KEHAG20', 'DLK-GOODWE-GW36KEHAG20', 'DLK-GOODWE-GW5KEHAG20', 'DLK-GOODWE-GW6KEHAG20', 'DLK-GOODWE-GW8KEHAG20', 'DLK-GOODWE-GW10KEHAG20' ),
		),
		'goodwe-esa-bat-d'   => array(
			'en'          => 'GoodWe ESA BAT-D Series',
			'de'          => 'GoodWe ESA BAT-D-Serie',
			'lead_sku'    => 'DLK-GOODWE-GW83BATDG21',
			'member_skus' => array( 'DLK-GOODWE-GW51BATDG20', 'DLK-GOODWE-GW51BATDG21', 'DLK-GOODWE-GW60BATDG20', 'DLK-GOODWE-GW83BATDG20', 'DLK-GOODWE-GW83BATDG21', 'DLK-GOODWE-GW90BATDG20' ),
		),
		'goodwe-et-g10'      => array(
			'en'          => 'GoodWe ET-G10 Series',
			'de'          => 'GoodWe ET-G10-Serie',
			'lead_sku'    => 'DLK-GOODWE-GW100KETG10',
			'member_skus' => array( 'DLK-GOODWE-GW75KETG10', 'DLK-GOODWE-GW80KETG10', 'DLK-GOODWE-GW9999KETG10', 'DLK-GOODWE-GW100KETG10' ),
		),
		'goodwe-etr-g10'     => array(
			'en'          => 'GoodWe ETR-G10 Series',
			'de'          => 'GoodWe ETR-G10-Serie',
			'lead_sku'    => 'DLK-GOODWE-GW100KETRG10',
			'member_skus' => array( 'DLK-GOODWE-GW80KETRG10', 'DLK-GOODWE-GW9999KETRG10', 'DLK-GOODWE-GW100KETRG10', 'DLK-GOODWE-GW110KETRG10', 'DLK-GOODWE-GW12499KETRG10', 'DLK-GOODWE-ETR125' ),
		),
		'goodwe-ht'          => array(
			'en'          => 'GoodWe HT Series',
			'de'          => 'GoodWe HT-Serie',
			'lead_sku'    => 'DLK-GOODWE-GW120KHT',
			'member_skus' => array( 'DLK-GOODWE-GW100KHT', 'DLK-GOODWE-GW120KHT' ),
		),
		'goodwe-lynx-c'      => array(
			'en'          => 'GoodWe Lynx C Series',
			'de'          => 'GoodWe Lynx-C-Serie',
			'lead_sku'    => 'DLK-GOODWE-LXC15610',
			'member_skus' => array( 'DLK-GOODWE-LXC10110', 'DLK-GOODWE-LXC13810', 'DLK-GOODWE-LXC15610' ),
		),
		'goodwe-bat-ac-g10'  => array(
			'en'          => 'GoodWe BAT-AC-G10 Series',
			'de'          => 'GoodWe BAT-AC-G10-Serie',
			'lead_sku'    => 'DLK-GOODWE-GW1126BATACG10',
			'member_skus' => array( 'DLK-GOODWE-GW614BATACG10', 'DLK-GOODWE-GW1126BATACG10' ),
		),
		'goodwe-bat-lc-g10'  => array(
			'en'          => 'GoodWe BAT-LC/LCD-G10 Series',
			'de'          => 'GoodWe BAT-LC/LCD-G10-Serie',
			'lead_sku'    => 'DLK-GOODWE-GW2612BATLCDG10',
			'member_skus' => array( 'DLK-GOODWE-GW2089BATLCG10', 'DLK-GOODWE-GW2089BATLCDG10', 'DLK-GOODWE-GW2612BATLCDG10' ),
		),
		'goodwe-hca'         => array(
			'en'          => 'GoodWe HCA EV Charger Series',
			'de'          => 'GoodWe HCA-Wallbox-Serie',
			'lead_sku'    => 'DLK-GOODWE-GW22KHCA20',
			'member_skus' => array( 'DLK-GOODWE-GW7KHCA20', 'DLK-GOODWE-GW11KHCA20', 'DLK-GOODWE-GW22KHCA20' ),
		),
		'saj-h2-t3'          => array(
			'en'          => 'SAJ H2-T3 Series',
			'de'          => 'SAJ H2-T3-Serie',
			'lead_sku'    => 'DLK-SAJ-H225KT3',
			'member_skus' => array( 'DLK-SAJ-H210KT3', 'DLK-SAJ-H212KT3', 'DLK-SAJ-H215KT3', 'DLK-SAJ-H220KT3', 'DLK-SAJ-H225KT3', 'DLK-SAJ-H230KT3DE' ),
		),
		'saj-hs2-t2'         => array(
			'en'          => 'SAJ HS2-T2 Series',
			'de'          => 'SAJ HS2-T2-Serie',
			'lead_sku'    => 'DLK-SAJ-HS210KT2X',
			'member_skus' => array( 'DLK-SAJ-HS25KT2X', 'DLK-SAJ-HS26KT2X', 'DLK-SAJ-HS28KT2X', 'DLK-SAJ-HS210KT2X' ),
		),
		'saj-hs3-t2'         => array(
			'en'          => 'SAJ HS3 Series',
			'de'          => 'SAJ HS3-Serie',
			'lead_sku'    => 'DLK-SAJ-HS38KT2WP',
			'member_skus' => array( 'DLK-SAJ-HS35KT2WP', 'DLK-SAJ-HS36KT2WP', 'DLK-SAJ-HS38KT2WP', 'DLK-SAJ-HS310KT2WP', 'DLK-SAJ-HS312KT2WP' ),
		),
		'saj-chs2'           => array(
			'en'          => 'SAJ CHS2 Series',
			'de'          => 'SAJ CHS2-Serie',
			'lead_sku'    => 'DLK-SAJ-CHS250KT6X',
			'member_skus' => array( 'DLK-SAJ-CHS2299KT4X', 'DLK-SAJ-CHS230KT4X', 'DLK-SAJ-CHS250KT6X' ),
		),
		'saj-cb2-hv5'        => array(
			'en'          => 'SAJ CB2-HV5 Series',
			'de'          => 'SAJ CB2-HV5-Serie',
			'lead_sku'    => 'DLK-SAJ-CB21003HV5',
			'member_skus' => array( 'DLK-SAJ-CB2573HV5', 'DLK-SAJ-CB2716HV5', 'DLK-SAJ-CB2859HV5', 'DLK-SAJ-CB21003HV5' ),
		),
		'saj-b2-hv1'         => array(
			'en'          => 'SAJ B2-HV1 Series',
			'de'          => 'SAJ B2-HV1-Serie',
			'lead_sku'    => 'DLK-SAJ-B2250HV1',
			'member_skus' => array( 'DLK-SAJ-B250HV1', 'DLK-SAJ-B2100HV1', 'DLK-SAJ-B2150HV1', 'DLK-SAJ-B2200HV1', 'DLK-SAJ-B2250HV1' ),
		),
	);

	public const STANDALONE_SKUS = array(
		'DLK-PYLONTECH-OPTIMUSL260OMNI',
		'DLK-GOODWE-GW125261ESALCNG10',
		'DLK-GOODWE-GW50KET10',
		'DLK-GOODWE-GW30KSTSG10',
		'DLK-GOODWE-GW60KSTSG10',
		'DLK-GOODWE-GW125KSTSG10',
		'DLK-SAJ-ATS1T63A',
		'DLK-GOODWE-SEC3000C',
		'DLK-GOODWE-EZMANAGER3000',
		'DLK-SAJ-EMANAGER',
		'DLK-SAJ-EMANAGERC1PRO',
		'DLK-SAJ-ESOLAR-AIO3',
		'DLK-GOODWE-GM330',
		'DLK-GOODWE-GMK330',
		'DLK-CHINT-DTSU666',
		'DLK-SAJ-BC2HV1',
		'DLK-SAJ-BU250HV1',
		'DLK-SAJ-BU350TV2PRO',
	);

	/**
	 * The series rule for an English Woo item number.
	 *
	 * @param string $sku English item number.
	 * @return Definition|null
	 */
	public static function definition( string $sku ): ?array {
		foreach ( self::FAMILIES as $key => $family ) {
			if ( in_array( $sku, $family['member_skus'], true ) ) {
				return array( 'key' => $key ) + $family;
			}
		}
		if ( in_array( $sku, self::STANDALONE_SKUS, true ) ) {
			return array(
				'key'         => strtolower( $sku ),
				'lead_sku'    => $sku,
				'member_skus' => array( $sku ),
			);
		}
		return null;
	}

	/**
	 * Published members and representative in the language of this product.
	 *
	 * @param int $id Localized product ID.
	 * @return Family|null Null leaves unregistered products to their existing series data.
	 */
	public static function for_product( int $id ): ?array {
		$raw_sku = function_exists( 'get_post_meta' ) ? get_post_meta( Publication::canonical_id( $id ), '_sku', true ) : '';
		$sku     = is_string( $raw_sku ) ? $raw_sku : '';
		$family  = self::definition( $sku );
		if ( null === $family ) {
			return null;
		}
		$language = self::language( $id );
		$ids      = array();
		$leads    = array();
		foreach ( self::published_models() as $lang => $models ) {
			$members = array();
			foreach ( $family['member_skus'] as $member ) {
				if ( isset( $models[ $member ] ) ) {
					$members[] = $models[ $member ];
				}
			}
			if ( $members ) {
				$leads[ $lang ] = $models[ $family['lead_sku'] ] ?? $members[0];
			}
			if ( $lang === $language ) {
				$ids = $members;
			}
		}
		return array(
			'key'   => $family['key'],
			'name'  => $family[ 'de' === $language ? 'de' : 'en' ] ?? get_the_title( $id ),
			'lead'  => $leads[ $language ] ?? 0,
			'ids'   => $ids,
			'leads' => $leads,
		);
	}

	/**
	 * Published representatives by series key, including standalone equipment.
	 *
	 * @param string $lang Requested language.
	 * @return array<string,int>
	 */
	public static function representatives( string $lang ): array {
		$models = self::published_models()[ $lang ] ?? array();
		$leads  = array();
		foreach ( self::FAMILIES as $key => $family ) {
			foreach ( array_merge( array( $family['lead_sku'] ), $family['member_skus'] ) as $sku ) {
				if ( isset( $models[ $sku ] ) ) {
					$leads[ $key ] = $models[ $sku ];
					break;
				}
			}
		}
		foreach ( self::STANDALONE_SKUS as $sku ) {
			if ( isset( $models[ $sku ] ) ) {
				$leads[ strtolower( $sku ) ] = $models[ $sku ];
			}
		}
		return $leads;
	}

	/**
	 * A model card can also lead to its published series in the same language.
	 *
	 * @param int $id Localized model.
	 * @return array{name:string,url:string}|null
	 */
	public static function series_link( int $id ): ?array {
		$family = self::for_product( $id );
		$lead   = $family['lead'] ?? 0;
		if ( ! $family || ! $lead || $lead === $id ) {
			return null;
		}
		$post = get_post( $lead );
		$url  = $post ? PublicLinks::equipment( $post ) : '';
		return '' !== $url ? array(
			'name' => $family['name'],
			'url'  => $url,
		) : null;
	}

	/**
	 * Published representative URL owner for a localized product.
	 *
	 * @param int $id Localized product ID.
	 */
	public static function lead_id_for( int $id ): int {
		$raw_sku = function_exists( 'get_post_meta' ) ? get_post_meta( Publication::canonical_id( $id ), '_sku', true ) : '';
		$sku     = is_string( $raw_sku ) ? $raw_sku : '';
		$family  = self::definition( $sku );
		if ( null === $family || $sku === $family['lead_sku'] ) {
			return $id;
		}
		$lead = self::for_product( $id )['lead'] ?? 0;
		return $lead > 0 ? $lead : $id;
	}

	/**
	 * Whether this product owns its search canonical.
	 *
	 * @param int $id Localized product ID.
	 */
	public static function is_canonical_product( int $id ): bool {
		return self::lead_id_for( $id ) === $id;
	}

	/**
	 * Canonical representative URL for a localized product.
	 *
	 * @param int    $id       Localized product ID.
	 * @param string $fallback Optional precomputed permalink for $id.
	 */
	public static function canonical_url( int $id, string $fallback = '' ): string {
		$lead = self::lead_id_for( $id );
		$url  = $lead > 0 && $lead !== $id ? (string) get_permalink( $lead ) : '';
		if ( '' !== $url ) {
			return $url;
		}
		return '' !== $fallback ? $fallback : (string) get_permalink( $id );
	}

	/**
	 * Product language, including mixed-language sitemap requests.
	 *
	 * @param int $id Localized product ID.
	 */
	private static function language( int $id ): string {
		$language = function_exists( 'pll_get_post_language' ) ? pll_get_post_language( $id, 'slug' ) : false;
		return is_string( $language ) ? $language : 'en';
	}

	/**
	 * Index the published twins by source SKU once per product revision.
	 *
	 * @return array<string,array<string,int>>
	 */
	private static function published_models(): array {
		static $revision = -1;
		static $models   = array();
		if ( Materials::cache_revision() === $revision ) {
			return $models;
		}

		$ids = Publication::published_ids(
			static function (): array {
				$ids = get_posts(
					array(
						'post_type'                   => 'product',
						'post_status'                 => 'publish',
						'posts_per_page'              => -1,
						'fields'                      => 'ids',
						'lang'                        => '',
						'linker_publication_internal' => true,
					)
				);
				_prime_post_caches( $ids, true, true );
				return $ids;
			},
			true
		);

		$models = array();
		foreach ( $ids as $id ) {
			$sku = (string) get_post_meta( Publication::canonical_id( $id ), '_sku', true );
			if ( '' !== $sku ) {
				$models[ self::language( $id ) ][ $sku ] = $id;
			}
		}
		$revision = Materials::cache_revision();
		return $models;
	}
}

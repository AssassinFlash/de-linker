<?php
/**
 * EU Combined Nomenclature and road transport references for the reviewed catalogue.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Storefront;

use Linker\Commerce\Presentation\PageUrls;
use Linker\Commerce\Products\Materials;
use Linker\Commerce\Products\ProductLanguage;
use Linker\Commerce\Products\SelectionFacts;
use WC_Product;

/** Customs references follow the product as presented for declaration. */
final class CustomsLogistics {
	/** Reviewed model configurations, independent of translated Woo category names. */
	private const MODELS = array(
		'cabinet'    => array(
			'DLK-GOODWE-GW125261ESALCNG10',
			'DLK-PYLONTECH-OPTIMUSL260OMNI',
			'DLK-SAJ-CHS2299KT4X',
			'DLK-SAJ-CHS230KT4X',
			'DLK-SAJ-CHS250KT6X',
		),
		'battery'    => array(
			'DLK-GOODWE-GW1126BATACG10',
			'DLK-GOODWE-GW2089BATLCDG10',
			'DLK-GOODWE-GW2089BATLCG10',
			'DLK-GOODWE-GW2612BATLCDG10',
			'DLK-GOODWE-GW51BATDG20',
			'DLK-GOODWE-GW51BATDG21',
			'DLK-GOODWE-GW60BATDG20',
			'DLK-GOODWE-GW614BATACG10',
			'DLK-GOODWE-GW83BATDG20',
			'DLK-GOODWE-GW83BATDG21',
			'DLK-GOODWE-GW90BATDG20',
			'DLK-GOODWE-LXC10110',
			'DLK-GOODWE-LXC13810',
			'DLK-GOODWE-LXC15610',
			'DLK-SAJ-B2100HV1',
			'DLK-SAJ-B2150HV1',
			'DLK-SAJ-B2200HV1',
			'DLK-SAJ-B2250HV1',
			'DLK-SAJ-B250HV1',
			'DLK-SAJ-BU250HV1',
			'DLK-SAJ-BU350TV2PRO',
			'DLK-SAJ-CB21003HV5',
			'DLK-SAJ-CB2573HV5',
			'DLK-SAJ-CB2716HV5',
			'DLK-SAJ-CB2859HV5',
		),
		'bms'        => array(
			'DLK-SAJ-BC2HV1',
		),
		'mppt'       => array(
			'DLK-GOODWE-ETR125',
			'DLK-GOODWE-GW100KETG10',
			'DLK-GOODWE-GW100KETRG10',
			'DLK-GOODWE-GW100KHT',
			'DLK-GOODWE-GW10KEHAG20',
			'DLK-GOODWE-GW10KETAG20',
			'DLK-GOODWE-GW110KETRG10',
			'DLK-GOODWE-GW120KHT',
			'DLK-GOODWE-GW12499KETRG10',
			'DLK-GOODWE-GW12KETAG20',
			'DLK-GOODWE-GW15KETAG20',
			'DLK-GOODWE-GW20KETAG20',
			'DLK-GOODWE-GW25KETAG20',
			'DLK-GOODWE-GW29999KETAG20',
			'DLK-GOODWE-GW30KETAG20',
			'DLK-GOODWE-GW36KEHAG20',
			'DLK-GOODWE-GW3KEHAG20',
			'DLK-GOODWE-GW50KET10',
			'DLK-GOODWE-GW5KEHAG20',
			'DLK-GOODWE-GW5KETAG20',
			'DLK-GOODWE-GW6KEHAG20',
			'DLK-GOODWE-GW6KETAG20',
			'DLK-GOODWE-GW75KETG10',
			'DLK-GOODWE-GW80KETG10',
			'DLK-GOODWE-GW80KETRG10',
			'DLK-GOODWE-GW8KEHAG20',
			'DLK-GOODWE-GW8KETAG20',
			'DLK-GOODWE-GW9999KETAG20',
			'DLK-GOODWE-GW9999KETG10',
			'DLK-GOODWE-GW9999KETRG10',
			'DLK-SAJ-H210KT3',
			'DLK-SAJ-H212KT3',
			'DLK-SAJ-H215KT3',
			'DLK-SAJ-H220KT3',
			'DLK-SAJ-H225KT3',
			'DLK-SAJ-H230KT3DE',
			'DLK-SAJ-HS210KT2X',
			'DLK-SAJ-HS25KT2X',
			'DLK-SAJ-HS26KT2X',
			'DLK-SAJ-HS28KT2X',
			'DLK-SAJ-HS310KT2WP',
			'DLK-SAJ-HS312KT2WP',
			'DLK-SAJ-HS35KT2WP',
			'DLK-SAJ-HS36KT2WP',
			'DLK-SAJ-HS38KT2WP',
		),
		'switchgear' => array(
			'DLK-GOODWE-GW11KHCA20',
			'DLK-GOODWE-GW125KSTSG10',
			'DLK-GOODWE-GW22KHCA20',
			'DLK-GOODWE-GW30KSTSG10',
			'DLK-GOODWE-GW60KSTSG10',
			'DLK-GOODWE-GW7KHCA20',
			'DLK-SAJ-ATS1T63A',
		),
		'gateway'    => array(
			'DLK-GOODWE-EZMANAGER3000',
			'DLK-SAJ-ESOLAR-AIO3',
		),
		'controller' => array(
			'DLK-GOODWE-SEC3000C',
			'DLK-SAJ-EMANAGER',
			'DLK-SAJ-EMANAGERC1PRO',
		),
		'meter'      => array(
			'DLK-CHINT-DTSU666',
			'DLK-GOODWE-GM330',
			'DLK-GOODWE-GMK330',
		),
	);

	/**
	 * Tariff candidates and ADR designation for the reviewed supplier model.
	 *
	 * @param string $sku Canonical Woo item number.
	 * @return array{group:string,cn:string,adr:string}|null
	 */
	public static function reference( string $sku ): ?array {
		foreach ( self::MODELS as $group => $models ) {
			if ( ! in_array( $sku, $models, true ) ) {
				continue;
			}
			$cn = match ( $group ) {
				'bms'              => '8507 90 80 / 8537 10 98',
				'cabinet', 'battery' => '8507 60 00',
				'mppt'             => '8504 40 84',
				'switchgear'       => '8537 10 98',
				'meter'            => '9028 30 19',
				'gateway'          => '8517 62 00',
				'controller'       => '8537 10 91 / 8537 10 98',
			};
			$adr = match ( $group ) {
				'cabinet' => 'UN 3481 (contained in or packed with equipment) / UN 3480 (batteries alone) · Class 9, M4',
				'battery' => 'UN 3480 · Class 9, M4',
				default   => 'Non-hazardous',
			};
			return array(
				'group' => $group,
				'cn'    => $cn,
				'adr'   => $adr,
			);
		}
		return null;
	}

	/**
	 * Engineering specifications and declarant-facing conditions for a PDP.
	 *
	 * @param WC_Product $product Canonical Woo product.
	 */
	public static function card( WC_Product $product ): string {
		$sku = $product->get_sku();
		$row = self::reference( $sku );
		if ( null === $row ) {
			return '';
		}
		$group   = $row['group'];
		$battery = in_array( $group, array( 'battery', 'cabinet' ), true );
		$adr     = match ( $group ) {
			'cabinet' => __( 'UN 3481 (contained in or packed with equipment) / UN 3480 (batteries alone) · Class 9, M4', 'linker-commerce' ),
			'battery' => __( 'UN 3480 · Class 9, M4', 'linker-commerce' ),
			default   => __( 'Non-hazardous', 'linker-commerce' ),
		};
		$note   = self::basis( $sku, $group );
		$specs  = Materials::specs( $product );
		$weight = $specs['weight']['value'] ?? $specs['weight_g']['value'] ?? '';
		$size   = $specs['dimensions']['value'] ?? $specs['dimensions_wxhxd']['value'] ?? $specs['dimensions_hwd']['value'] ?? '';
		if ( str_starts_with( $sku, 'DLK-SAJ-B2' ) ) {
			$system = SelectionFacts::native_figures( $product->get_id() );
			foreach ( array( 'weight_kg', 'dimensions_mm' ) as $key ) {
				$fact = $system[ $key ] ?? array();
				if ( ! isset( $fact['value'], $fact['unit'] ) ) {
					continue;
				}
				$value = __( 'Modules', 'linker-commerce' ) . ' ' . ( 'weight_kg' === $key ? $weight : $size )
					. ' / ' . __( 'with BC2-HV1', 'linker-commerce' ) . ' ' . Materials::spec_text( $product, $key, $key, $fact, ProductLanguage::is_de() )['value'];
				if ( 'weight_kg' === $key ) {
					$weight = $value;
				} else {
					$size = $value;
				}
			}
		}
		$html  = '<section class="pdp-customs-card"><h3>' . esc_html__( 'EU customs & transport reference', 'linker-commerce' ) . '</h3><dl>';
		$html .= '<div><dt>' . esc_html__( 'EU CN 2026', 'linker-commerce' ) . '</dt><dd>' . esc_html( $row['cn'] ) . '</dd></div>';
		$html .= '<div><dt>' . esc_html__( 'ADR by road', 'linker-commerce' ) . '</dt><dd><span class="pdp-adr' . ( $battery ? ' pdp-adr-hazard' : '' ) . '">' . esc_html( $adr ) . '</span></dd></div>';
		foreach ( array(
			__( 'Equipment weight', 'linker-commerce' ) => $weight,
			__( 'Equipment dimensions', 'linker-commerce' ) => $size,
		) as $label => $value ) {
			if ( '' !== $value ) {
				$html .= '<div><dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd></div>';
			}
		}
		$html .= '</dl>';
		if ( '' !== $note ) {
			$html .= '<p>' . esc_html( $note ) . '</p>';
		}
		$html .= '<p>' . esc_html__( 'Outer packaging dimensions, gross freight weight, and pallet configuration are confirmed per delivery batch packing list and formal written project quotation.', 'linker-commerce' ) . '</p>';
		$url   = PageUrls::translated( 'eu-grid-compliance/de-at-ch-dk-boundaries' );
		if ( '' !== $url ) {
			$html .= '<a href="' . esc_url( $url ) . '">' . esc_html__( 'EU and Swiss customs references', 'linker-commerce' ) . '</a>';
		}
		return $html . '</section>';
	}

	/**
	 * Classification conditions for the catalogue and engineering feed.
	 *
	 * @param string $sku Canonical Woo item number.
	 * @param string $group Reviewed equipment class.
	 */
	public static function basis( string $sku, string $group ): string {
		$note = match ( $group ) {
			'bms'        => __( 'Cell-free BMS control unit. The project bill of materials determines whether the unit is an accumulator part or a control panel.', 'linker-commerce' ),
			'cabinet'    => __( 'Code 8507 60 00 applies where storage gives the system its essential character. For cabinets with an MPPT inverter, 8504 40 84 is an alternative subject to tariff assessment or binding tariff information. UN 3481 applies when the battery powers the equipment it accompanies.', 'linker-commerce' ),
			'mppt'       => __( 'Inverter with maximum power point tracking (MPPT).', 'linker-commerce' ),
			'controller' => __( 'The control function determines the applicable panel code. Communications gateways may fall under 8517 62 00.', 'linker-commerce' ),
			default      => '',
		};
		if ( 'DLK-PYLONTECH-OPTIMUSL260OMNI' === $sku ) {
			$note .= ' ' . __( 'A separately declared 125 kW PCS requires its own classification. Code 8504 40 84 requires MPPT functionality. The cabinet dimensions exclude the external PCS.', 'linker-commerce' );
		} elseif ( 'DLK-GOODWE-GMK330' === $sku ) {
			$note = __( 'The three current transformers follow the meter where the meter gives the set its essential character (GRI 3(b)).', 'linker-commerce' );
		} elseif ( 'DLK-GOODWE-EZMANAGER3000' === $sku ) {
			$note = __( 'The gateway reference applies to data communications. A control-panel configuration requires assessment under 8537 10.', 'linker-commerce' );
		}
		return $note;
	}
}

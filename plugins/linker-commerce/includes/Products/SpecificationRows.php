<?php
/**
 * Product specification rows, labels and precedence.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Products;

/** Derive the panel and card values from a single set of product facts. */
final class SpecificationRows {

	/**
	 * One localized projection, reused for cards and the purchase panel.
	 *
	 * @var array<string,array{label:string,value:string,card:string,localised:bool}>|null
	 */
	private ?array $rows = null;

	/**
	 * German text found on this product only.
	 *
	 * @var array<string,string>
	 */
	private array $translations = array();

	/**
	 * Collect translations from these figures once for every German display row.
	 *
	 * @param array<string,array<string,mixed>> $facts Figures for this product.
	 * @param bool                              $german Whether to render German values.
	 */
	public function __construct( private readonly array $facts, private readonly bool $german ) {
		if ( $german ) {
			foreach ( $facts as $fact ) {
				$english = trim( (string) ( $fact['value'] ?? '' ) );
				$twin    = trim( (string) ( $fact['value_de'] ?? '' ) );
				if ( '' !== $english && '' !== $twin && preg_match( '/\p{L}/u', $english ) ) {
					$this->translations[ $english ] = $twin;
				}
			}
		}
	}

	/**
	 * Render an additional figure against the same product's translations.
	 *
	 * @param string              $key Display row.
	 * @param string              $field Original field.
	 * @param array<string,mixed> $fact Native figure.
	 * @return array{value:string,german:bool,label_key:string,unit:string}
	 */
	public function text( string $key, string $field, array $fact ): array {
		return SpecificationValue::format( $key, $field, $fact, $this->german, $this->translations );
	}

	/**
	 * The registry field to spec-key map (tv_woo_b2b_fact_keys).
	 *
	 * @return array<string, string>
	 */
	private static function fact_keys(): array {
		return array(
			'rated_ac_power_kw'                => 'ac_power',
			'rated_output_power_kw'            => 'ac_power',
			'nominal_ac_power_kw'              => 'ac_power',
			'phase'                            => 'phase',
			'phases'                           => 'phase',
			'grid_connection'                  => 'phase',
			'grid_input_current'               => 'max_current_a',
			'switching_time_ms'                => 'switching_time',
			'ingress_protection'               => 'ip',
			'operating_temperature_range'      => 'temp',
			'dimensions_wxhxd'                 => 'dimensions',
			'mppt_count'                       => 'mppt',
			'ac_nominal_voltage_v'             => 'ac_nom_voltage',
			'system_energy_kwh_range'          => 'system_range',
			'max_efficiency_pct'               => 'efficiency',
			'battery_voltage_range_v'          => 'batt_voltage',
			'system_operating_voltage_range_v' => 'batt_voltage',
			'module_energy_kwh_usable'         => 'usable_kwh',
			'system_usable_energy_kwh'         => 'usable_kwh',
			'usable_energy_kwh'                => 'usable_kwh',
			'module_energy_kwh_nominal'        => 'nominal_kwh',
			'system_capacity_kwh_nominal'      => 'nominal_kwh',
			'system_nominal_energy_kwh'        => 'nominal_kwh',
			'system_energy_kwh_nominal'        => 'nominal_kwh',
			'module_voltage_v_nominal'         => 'nom_voltage',
			'system_voltage_v_nominal'         => 'nom_voltage',
			// The system-level nominal voltages are the same "Nominal voltage"
			// row: the GW61.4-BAT-AC-G10 and GW112.6-BAT-AC-G10 registry rows
			// carry system_nominal_voltage_v (307.2 V / 563.2 V) and the live
			// battery cards read exactly those values (measured 2026-10-12;
			// recheck 2026-10-14 found the deployed cards without the row,
			// because this key mapped to itself where no card order reads it).
			// The system_* fields sort ahead of a module's own value in
			// rows().
			'system_nominal_voltage_v'         => 'nom_voltage',
			// The product-level nominal voltage IS the product's "Nominal
			// voltage" row: the GW261.2-BAT-LCD-G10 registry row carries it
			// (832.0 V, our hosted datasheet GW_BAT-C-208-261
			// _Datasheet_EMEA-EN_V1.1.pdf p.2, alongside the pack's 166.4 V)
			// and the live battery cards read it — the card's model line
			// showed "832.0 V · GW261.2-BAT-LCD-G10" (measured 2026-10-12;
			// recheck 2026-10-14 found the deployed card at the pack's
			// 166.4 V because this key had no mapping). The module-suppression
			// rule in rows() keeps the pack value only where no product value
			// exists.
			'nominal_voltage_v'                => 'nom_voltage',
			'chemistry'                        => 'chemistry',
			'max_charge_current_a'             => 'charge_a',
			'max_discharge_current_a'          => 'discharge_a',
			'cycle_life'                       => 'cycles',
			'ratio'                            => 'ratio',
			'accuracy_class'                   => 'accuracy',
			'accuracy_class_active'            => 'accuracy',
			'accuracy_class_voltage_current'   => 'accuracy',
			'rated_burden_va'                  => 'burden',
			'bms_comms'                        => 'interface',
			'communication'                    => 'interface',
			'protocol'                         => 'interface',
			'ip_rating'                        => 'ip',
			'operating_temp_c'                 => 'temp',
			'weight_kg'                        => 'weight',
			'dimensions_mm'                    => 'dimensions',
			'ac_output_kw_nominal'             => 'ac_power',
			'rated_ac_power'                   => 'ac_power',
			'nominal_output_power'             => 'ac_power',
			'rated_power_kw'                   => 'ac_power',
			'power_kw'                         => 'ac_power',
			'n_mppt'                           => 'mppt',
			'max_efficiency'                   => 'efficiency',
			'usable_energy'                    => 'usable_kwh',
			'rated_energy_kwh'                 => 'nominal_kwh',
			'rated_energy'                     => 'nominal_kwh',
			'energy_kwh'                       => 'nominal_kwh',
			'battery_rated_energy'             => 'nominal_kwh',
			'max_ac_output_kw'                 => 'ac_output_kw_max',
			'backup_power_kw'                  => 'backup_power_kw',
			'ac_output_kw_max'                 => 'ac_output_kw_max',
			'modules_per_stack_max'            => 'modules_per_stack_max',
			'system_voltage_vdc'               => 'system_voltage_vdc',
			'battery_type'                     => 'battery_type',
		);
	}

	/**
	 * System figures take precedence over their constituent modules.
	 *
	 * @return array<string,array{label:string,value:string,card:string,localised:bool}>
	 */
	public function rows(): array {
		if ( null !== $this->rows ) {
			return $this->rows;
		}
		$keys = self::fact_keys();

		$system_facts = array();
		$other_facts  = array();
		foreach ( $this->facts as $field => $fact ) {
			if ( \str_starts_with( (string) $field, 'system_' ) ) {
				$system_facts[ $field ] = $fact;
			} else {
				$other_facts[ $field ] = $fact;
			}
		}
		$facts = $system_facts + $other_facts;

		$quantity         = array(
			'nominal_kwh' => 'energy',
			'usable_kwh'  => 'energy',
			'nom_voltage' => 'voltage',
		);
		$product_quantity = array();
		foreach ( $facts as $field => $fact ) {
			$key = $keys[ $field ] ?? (string) $field;
			if ( isset( $quantity[ $key ] ) && ! \str_starts_with( (string) $field, 'module_' )
				&& \trim( (string) ( $fact['value'] ?? '' ) ) !== '' ) {
				$product_quantity[ $quantity[ $key ] ] = true;
			}
		}

		$out = array();
		foreach ( $facts as $field => $fact ) {
			if ( ! \array_key_exists( 'value', $fact ) ) {
				continue;
			}
			$key = $keys[ $field ] ?? (string) $field;
			if ( isset( $out[ $key ] ) ) {
				continue;
			}
			if ( isset( $quantity[ $key ], $product_quantity[ $quantity[ $key ] ] ) && \str_starts_with( (string) $field, 'module_' ) ) {
				continue;
			}
			$text        = $this->text( $key, (string) $field, $fact );
			$label       = self::key_label( $text['label_key'] );
			$out[ $key ] = array(
				'label'     => $label,
				'value'     => $text['value'],
				'card'      => $text['value'],
				'localised' => $text['german'],
			);
		}
		$this->rows = $out;
		return $out;
	}

	/**
	 * Carry a voltage unit into the panel only when both figures agree.
	 *
	 * @return array<string,array{label:string,value:string,card:string,localised:bool}>
	 */
	public function panel_rows(): array {
		$rows = $this->rows();
		if ( isset( $rows['phase'] ) ) {
			$rows['phase']['value'] = $this->phase_voltage_unit( $rows['phase']['value'] );
		}
		return $rows;
	}

	/**
	 * Carry a voltage unit only when this same product states the identical
	 * combined phase/voltage value as an explicitly measured AC voltage.
	 *
	 * @param string $display Formatted phase value selected for the panel.
	 */
	private function phase_voltage_unit( string $display ): string {
		$voltage = $this->facts['rated_ac_voltage'] ?? null;
		if ( ! \is_array( $voltage ) || 'V' !== ( $voltage['unit'] ?? null ) || ! \is_string( $voltage['value'] ?? null ) || 1 !== \preg_match( '/^\s*[123]\s*\+\s*N\s*\+\s*PE\s*,\s*\d{2,4}\s*\/\s*\d{2,4}\s*$/iD', $voltage['value'] ) ) {
			return $display;
		}
		if ( $display !== $voltage['value'] ) {
			return $display;
		}
		foreach ( array( 'phase', 'phases' ) as $field ) {
			$phase = $this->facts[ $field ] ?? null;
			if ( ! \is_array( $phase ) || '' !== trim( (string) ( $phase['unit'] ?? '' ) ) || ( $phase['value'] ?? null ) !== $voltage['value'] ) {
				continue;
			}
			if ( $this->text( 'phase', $field, $phase )['value'] === $display ) {
				return SpecificationValue::value_with_unit( $display, 'V' );
			}
		}
		return $display;
	}

	/**
	 * A spec row's label (tv_woo_b2b_key_label's map).
	 *
	 * @param string $key The vocabulary key.
	 */
	private static function key_label( string $key ): string {
		$label = match ( $key ) {
			'ac_power'                        => __( 'Rated AC power', 'linker-commerce' ),
			'ac_apparent_power'               => __( 'Nominal apparent power', 'linker-commerce' ),
			'ac_apparent_power_max'           => __( 'Max. apparent power', 'linker-commerce' ),
			'phase'                           => __( 'Phase', 'linker-commerce' ),
			'mppt'                            => __( 'MPPT trackers', 'linker-commerce' ),
			'efficiency'                      => __( 'Max. efficiency', 'linker-commerce' ),
			'batt_voltage'                    => __( 'Battery voltage', 'linker-commerce' ),
			'usable_kwh'                      => __( 'Usable energy', 'linker-commerce' ),
			'nominal_kwh'                     => __( 'Nominal energy', 'linker-commerce' ),
			'nom_voltage'                     => __( 'Nominal voltage', 'linker-commerce' ),
			'ac_nom_voltage'                  => __( 'Nominal AC voltage', 'linker-commerce' ),
			'system_range'                    => __( 'System energy range', 'linker-commerce' ),
			'ac_output_w_nominal'             => __( 'AC output w nominal', 'linker-commerce' ),
			'ac_output_kw_max'                => __( 'Maximum AC output power', 'linker-commerce' ),
			'anti_corrosion_class'            => __( 'Corrosion protection class', 'linker-commerce' ),
			'box_material'                    => __( 'Enclosure material', 'linker-commerce' ),
			'cooling_method'                  => __( 'Cooling method', 'linker-commerce' ),
			'datalogger'                      => __( 'Data logger', 'linker-commerce' ),
			'ev_chargers'                     => __( 'EV chargers', 'linker-commerce' ),
			'power_consumption'               => __( 'Power consumption', 'linker-commerce' ),
			'operating_temp_range'            => __( 'Operating temperature', 'linker-commerce' ),
			'operating_temperature_range'     => __( 'Operating temperature', 'linker-commerce' ),
			'measurement_accuracy'            => __( 'Measurement accuracy', 'linker-commerce' ),
			'measuring_cycle'                 => __( 'Measuring cycle', 'linker-commerce' ),
			'current_measurement'             => __( 'Current measurement', 'linker-commerce' ),
			'ac_pf'                           => __( 'AC power factor', 'linker-commerce' ),
			'rated_current_a'                 => __( 'Nominal current', 'linker-commerce' ),
			'max_current_a'                   => __( 'Max. current', 'linker-commerce' ),
			'switching_time'                  => __( 'Switching time', 'linker-commerce' ),
			'rated_voltage'                   => __( 'Supply', 'linker-commerce' ),
			'dimensions_hwd'                  => __( 'Dimensions (H × W × D)', 'linker-commerce' ),
			'communication_address_range'     => __( 'Communication address range', 'linker-commerce' ),
			'max_pv_input_power_w'            => __( 'Maximum PV input power', 'linker-commerce' ),
			'max_input_current_per_mppt_a'    => __( 'Maximum input current per MPPT', 'linker-commerce' ),
			'chemistry'                       => __( 'Cell chemistry', 'linker-commerce' ),
			'max_fault_current_a'             => __( 'Max. fault current', 'linker-commerce' ),
			'charge_a'                        => __( 'Max. charge current', 'linker-commerce' ),
			'discharge_a'                     => __( 'Max. discharge current', 'linker-commerce' ),
			'cycles'                          => __( 'Cycle life', 'linker-commerce' ),
			'ratio'                           => __( 'Transformer ratio', 'linker-commerce' ),
			'accuracy'                        => __( 'Accuracy class', 'linker-commerce' ),
			'burden'                          => __( 'Rated burden', 'linker-commerce' ),
			'devices'                         => __( 'Devices supported', 'linker-commerce' ),
			'interface'                       => __( 'Communication', 'linker-commerce' ),
			'ip'                              => __( 'Ingress protection', 'linker-commerce' ),
			'ingress_protection'              => __( 'Ingress protection', 'linker-commerce' ),
			'temp'                            => __( 'Operating temperature', 'linker-commerce' ),
			'weight'                          => __( 'Weight', 'linker-commerce' ),
			'dimensions'                      => __( 'Dimensions', 'linker-commerce' ),
			'dod_pct'                         => 'DoD',
			'dod'                             => 'DoD',
			'ac_output_kw_nominal'            => __( 'AC output (nominal)', 'linker-commerce' ),
			'backup_power_kw'                 => __( 'Backup power', 'linker-commerce' ),
			'system_voltage_vdc'              => __( 'System voltage', 'linker-commerce' ),
			'modules_per_stack_max'           => __( 'Modules per stack', 'linker-commerce' ),
			'cycle_life'                      => __( 'Cycle life', 'linker-commerce' ),
			'role'                            => __( 'Role', 'linker-commerce' ),
			'altitude'                        => __( 'Altitude', 'linker-commerce' ),
			'altitude_m'                      => __( 'Altitude', 'linker-commerce' ),
			'ambient_humidity'                => __( 'Ambient humidity', 'linker-commerce' ),
			'applicable_standard'             => __( 'Applicable standards', 'linker-commerce' ),
			'certification'                   => __( 'Certification', 'linker-commerce' ),
			'emc'                             => __( 'EMC', 'linker-commerce' ),
			'cable'                           => __( 'Cable length', 'linker-commerce' ),
			'accessory_option'                => __( 'Accessory option', 'linker-commerce' ),
			'ac_surge_protection'             => __( 'AC surge protection', 'linker-commerce' ),
			'accuracy_class_reactive'         => __( 'Accuracy class, reactive', 'linker-commerce' ),
			'battery_type'                    => __( 'Battery type', 'linker-commerce' ),
			'backup_nominal_apparent_power'   => __( 'Backup apparent power', 'linker-commerce' ),
			'backup_nominal_output_frequency' => __( 'Backup output frequency', 'linker-commerce' ),
			'nominal_apparent_power_output_to_utility_grid' => __( 'Nominal apparent power to grid', 'linker-commerce' ),
			default => null,
		};
		if ( null !== $label ) {
			return $label;
		}
		$pretty = \str_replace( '_', ' ', $key );
		return \mb_strtoupper( \mb_substr( $pretty, 0, 1 ) ) . \mb_substr( $pretty, 1 );
	}
}

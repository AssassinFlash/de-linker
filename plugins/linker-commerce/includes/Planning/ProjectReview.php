<?php
/**
 * Project facts for native forms, sales and the optional chat link.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Planning;

use Linker\Commerce\Presentation\ContactChannels;
use Linker\Commerce\Presentation\PageUrls;
use WC_Order;

/** All consumer-facing figures refer to the same frozen input revision. */
final class ProjectReview {
	/**
	 * Format the saved project reference through the native locale.
	 *
	 * @param array<string,mixed> $snapshot Frozen report context.
	 */
	public static function label( array $snapshot ): string {
		/* translators: 1: project title, 2: saved input revision. */
		return sprintf( __( '%1$s · input revision %2$d', 'linker-commerce' ), $snapshot['title'], $snapshot['revision'] );
	}

	/** Sales and the customer see the same facts from the selected input revision.
	 *
	 * @param array<string,mixed> $project Owned planner project.
	 * @param bool                $include_direction Include the direction unless the planner already displays it.
	 * @throws \UnexpectedValueException The project has no supported preliminary direction.
	 */
	public static function summary( array $project, bool $include_direction = true ): string {
		$lines = $include_direction ? array( self::label( $project ) ) : array();
		foreach ( self::project_facts( $project, $include_direction ) as $label => $value ) {
			$lines[] = $label . ': ' . $value;
		}
		return implode( "\n", $lines );
	}

	/**
	 * Facts attached to the reviewed project revision, in the active language.
	 *
	 * @param array<string,mixed> $project Owned planner project.
	 * @param bool                $include_direction Include the planned system.
	 * @param bool                $for_planner Add panel inputs and use the selection labels from the planner.
	 * @return array<string,string>
	 * @throws \UnexpectedValueException The project has no supported preliminary direction.
	 */
	private static function project_facts( array $project, bool $include_direction, bool $for_planner = false ): array {
		$inputs  = $project['inputs'];
		$brief   = $inputs['brief'] ?? array();
		$site    = $brief['site'] ?? array();
		$number  = static fn ( $value ): string => $for_planner ? wc_format_localized_decimal( (string) $value ) : (string) $value;
		$country = $site['country_code'] ?? '';
		if ( $for_planner && '' !== $country ) {
			$country = WC()->countries->get_countries()[ $country ] ?? $country;
		}
		// phpcs:disable WordPress.WP.I18n.TextDomainMismatch -- Use the configurator's existing EN/DE field labels.
		$scope = match ( $brief['system_scope'] ?? null ) {
			null               => '',
			'new_pv_storage'   => __( 'Solar and storage', 'linker-tools' ),
			'storage_addition' => __( 'Storage for existing PV', 'linker-tools' ),
			'storage_only'     => __( 'Storage', 'linker-tools' ),
			'pv_only'          => __( 'Solar', 'linker-tools' ),
			default            => throw new \UnexpectedValueException( 'unknown_preliminary_direction' ),
		};
		$use = match ( $brief['project_use'] ?? null ) {
			'residential' => __( 'Residential', 'linker-tools' ),
			'commercial'  => __( 'Commercial', 'linker-tools' ),
			'industrial'  => __( 'Industrial', 'linker-tools' ),
			default       => '',
		};
		$scenario = $inputs['energy_scenario'] ?? array();
		$modes    = array_column( $scenario['schedule'] ?? array(), 'mode' );
		$purpose  = match ( true ) {
			isset( $inputs['backup_demand'] ) || in_array( 'outage', $modes, true ) => __( 'Backup supply', 'linker-tools' ),
			'peak_shaving_with_reserve_v1' === ( $scenario['controller'] ?? '' )   => __( 'Reduce peak demand', 'linker-tools' ),
			in_array( 'connected', $modes, true )                                   => __( 'Use more solar on site', 'linker-tools' ),
			default                                                                 => '',
		};
		$equipment = $inputs['equipment_plant_setup']['requirements'] ?? $inputs['equipment_plant']['requirements'] ?? $inputs['equipment_setup'] ?? $inputs['equipment_requirements'] ?? array();
		$reference = $inputs['pvgis_reference_setup'] ?? $inputs['pvgis_reference'] ?? array();
		$pv_kwp    = $equipment['pv_dc_kw'] ?? null;
		$arrays    = 'pvgis_5_3_known_ac_reference_v1' === ( $reference['model'] ?? '' ) ? ( $reference['arrays'] ?? array() ) : array();
		if ( $arrays ) {
			$sizes  = array_column( $arrays, 'peak_power_kwp' );
			$pv_kwp = count( $sizes ) === count( $arrays ) && ! in_array( null, $sizes, true ) ? array_sum( $sizes ) : null;
		}
		$basis = match ( $brief['annual_load']['basis'] ?? null ) {
			'bill_total'     => $for_planner ? __( 'Electricity bill', 'linker-tools' ) : __( 'Electricity bills', 'linker-tools' ),
			'user_estimate'  => $for_planner ? __( 'Estimate', 'linker-tools' ) : __( 'Project estimate', 'linker-tools' ),
			default          => '',
		};
		$limits = array();
		if ( 'peak_shaving_with_reserve_v1' === ( $scenario['controller'] ?? '' ) ) {
			foreach ( $scenario['schedule'] ?? array() as $period ) {
				if ( 'connected' === $period['mode'] && 'limited' === ( $period['import_policy'] ?? '' ) && isset( $period['import_cap_kw'] ) ) {
					$limits[] = $number( $period['import_cap_kw'] ) . ' kW';
				}
			}
		}
		$phase = $equipment['grid_phase'] ?? ( '' === $purpose ? '' : __( 'To confirm', 'linker-tools' ) );
		if ( $for_planner ) {
			$phase = match ( $phase ) {
				1       => __( 'Single phase', 'linker-tools' ),
				3       => __( 'Three phase', 'linker-tools' ),
				default => $phase,
			};
		}
		$inverter = '';
		if ( ! $for_planner && 'storage_addition' === ( $brief['system_scope'] ?? null ) && isset( $inputs['existing_system']['keep_inverter'] ) ) {
			$inverter = $inputs['existing_system']['keep_inverter'] ? __( 'Keep the existing inverter', 'linker-tools' ) : __( 'Consider a replacement inverter', 'linker-tools' );
		}
		$facts = array(
			__( 'Planned system', 'linker-tools' )         => $include_direction ? $scope : '',
			__( 'Location', 'linker-tools' )               => implode( ', ', array_filter( array( $site['location_label'] ?? '', $site['postal_code'] ?? '', $country ), static fn ( $part ): bool => '' !== $part ) ),
			__( 'Latitude', 'linker-tools' )               => isset( $site['latitude'] ) ? $number( $site['latitude'] ) : '',
			__( 'Longitude', 'linker-tools' )              => isset( $site['longitude'] ) ? $number( $site['longitude'] ) : '',
			__( 'Time zone', 'linker-tools' )              => $site['timezone'] ?? '',
			__( 'Project type', 'linker-tools' )           => $use,
			__( 'Annual electricity use', 'linker-tools' ) => isset( $brief['annual_load']['kwh'] ) ? $number( $brief['annual_load']['kwh'] ) . ' kWh' : '',
			__( 'Basis for the annual figure', 'linker-tools' ) => $basis,
			__( 'Source note', 'linker-tools' )            => $brief['annual_load']['source_note'] ?? '',
			__( 'Main purpose', 'linker-tools' )           => $purpose,
			__( 'Target grid import limit', 'linker-tools' ) => implode( ', ', array_unique( $limits ) ),
			__( 'Grid phases', 'linker-tools' )            => $phase,
			__( 'Inverter', 'linker-tools' )               => $inverter,
			__( 'PV array size', 'linker-tools' )          => null !== $pv_kwp ? $number( $pv_kwp ) . ' kWp' : '',
			__( 'Continuous discharge power', 'linker-tools' ) => isset( $equipment['required_discharge_ac_kw'] ) ? $number( $equipment['required_discharge_ac_kw'] ) . ' kW' : '',
			__( 'Usable storage capacity', 'linker-tools' ) => isset( $equipment['required_usable_kwh'] ) ? $number( $equipment['required_usable_kwh'] ) . ' kWh' : '',
			__( 'Backup load', 'linker-tools' )            => isset( $inputs['backup_demand']['load_kw'] ) ? $number( $inputs['backup_demand']['load_kw'] ) . ' kW' : '',
			__( 'Required duration', 'linker-tools' )      => isset( $inputs['backup_demand']['duration_hours'] ) ? $number( $inputs['backup_demand']['duration_hours'] ) . ' h' : '',
			__( 'Solution draft', 'linker-commerce' )      => $inputs['saved_solution_reference']['title'] ?? '',
		);
		if ( $for_planner ) {
			if ( $arrays && isset( $equipment['pv_dc_kw'] ) ) {
				$facts[ __( 'PV input power', 'linker-tools' ) ] = $number( $equipment['pv_dc_kw'] ) . ' kWp';
			}
			$panels = $inputs['known_panel_details'] ?? array();
			if ( isset( $panels['count'] ) ) {
				$facts[ __( 'Number of modules', 'linker-tools' ) ] = $number( $panels['count'] );
			}
			if ( isset( $panels['power_w'] ) ) {
				$facts[ __( 'Power per panel', 'linker-tools' ) ] = $number( $panels['power_w'] ) . ' Wp';
			}
			// The Solar capacity control also populates the first reference array.
			if ( isset( $panels['system_kwp'] ) && ! ( 1 === count( $arrays ) && isset( $arrays[0]['peak_power_kwp'] ) && (float) $arrays[0]['peak_power_kwp'] === (float) $panels['system_kwp'] ) ) {
				$facts[ __( 'Solar capacity', 'linker-tools' ) ] = $number( $panels['system_kwp'] ) . ' kWp';
			}
		}
		// phpcs:enable WordPress.WP.I18n.TextDomainMismatch
		return array_map( 'strval', array_filter( $facts, static fn ( $value ): bool => '' !== $value ) );
	}

	/**
	 * Details displayed alongside the native contact form in the planner.
	 *
	 * @param array<string,mixed> $project Owned planner project.
	 * @return list<array{label:string,value:string}>
	 */
	public static function facts( array $project ): array {
		if ( ! isset( $project['inputs'] ) ) {
			return array();
		}
		$rows = array();
		foreach ( self::project_facts( $project, false, for_planner: true ) as $label => $value ) {
			$rows[] = array(
				'label' => $label,
				'value' => $value,
			);
		}
		return $rows;
	}

	/**
	 * Editable chat message with the reviewed country, PV size and selected models.
	 *
	 * @param array<string,mixed>                    $project  Owned planner project.
	 * @param list<array{label:string,value:string}> $facts    Localized review details.
	 * @param string                                 $language Planner language.
	 */
	public static function chat( array $project, array $facts, string $language ): string {
		$inputs  = $project['inputs'] ?? array();
		$country = $inputs['brief']['site']['country_code'] ?? '';
		$summary = array();
		if ( '' !== $country ) {
			$summary[] = WC()->countries->get_countries()[ $country ] ?? $country;
		}
		// phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- Match the native planner's reviewed PV figure.
		$pv = array_column( $facts, 'value', 'label' )[ __( 'PV array size', 'linker-tools' ) ] ?? '';
		if ( '' !== $pv ) {
			$summary[] = $pv;
		}
		$units = $inputs['equipment_plant_setup']['units'] ?? $inputs['equipment_plant']['units'] ?? array( array( 'inputs' => $inputs ) );
		$ids   = array();
		foreach ( $units as $unit ) {
			$selection = $unit['inputs']['equipment_setup'] ?? $unit['inputs']['equipment_selection'] ?? $unit['selection'] ?? array();
			foreach ( array( 'inverter_product_id', 'battery_product_id' ) as $role ) {
				if ( ! empty( $selection[ $role ] ) ) {
					$ids[] = (int) $selection[ $role ];
				}
			}
		}
		foreach ( array_unique( $ids ) as $id ) {
			$translated = PageUrls::twin( $id, $language );
			$product    = wc_get_product( $translated > 0 ? $translated : $id );
			if ( $product && 'publish' === $product->get_status() ) {
				$summary[] = $product->get_name();
			}
		}
		/* translators: %s: selected country, PV capacity and equipment models. */
		$message = $summary ? sprintf( __( 'Hello Linker team, I would like to discuss this storage project: %s.', 'linker-commerce' ), implode( ', ', $summary ) ) : '';
		return ContactChannels::link( message: $message );
	}

	/**
	 * Read hardware phase conflicts from the frozen report, including older reports.
	 *
	 * @param array<string,mixed> $snapshot Frozen handoff snapshot.
	 * @return list<array{unit:string|null,actual:1|3,required:1|3}>
	 */
	public static function phase_conflicts( array $snapshot ): array {
		$report    = $snapshot['report'] ?? array();
		$conflicts = array();
		if ( array_key_exists( 'phase_conflicts', $report ) ) {
			foreach ( $report['phase_conflicts'] as $check ) {
				$unit     = $check['unit'] ?? null;
				$actual   = $check['actual'] ?? null;
				$required = $check['required'] ?? null;
				if ( ( null === $unit || ( is_string( $unit ) && '' !== trim( $unit ) ) )
					&& ( 1 === $actual || 3 === $actual )
					&& ( 1 === $required || 3 === $required )
					&& $actual !== $required ) {
					$conflicts[] = array(
						'unit'     => $unit,
						'actual'   => $actual,
						'required' => $required,
					);
				}
			}
			return $conflicts;
		}

		foreach ( $report['sections'] ?? array() as $section ) {
			if ( ! preg_match( '/\Acheck-[0-9]+\z/', $section['id'] ?? '' ) ) {
				continue;
			}
			$title     = $section['title'] ?? '';
			$separator = strrpos( $title, ' · ' );
			$unit      = false === $separator ? null : substr( $title, 0, $separator );
			$check     = false === $separator ? $title : substr( $title, $separator + strlen( ' · ' ) );
			$labels    = match ( $check ) {
				'Grid phases' => array( 'Assessment status', 'Requirements not met', 'Result', 'Requirement' ),
				'Netzphasen'  => array( 'Prüfstatus', 'Anforderungen nicht erfüllt', 'Ergebnis', 'Anforderung' ),
				default       => null,
			};
			if ( null === $labels || ( null !== $unit && '' === trim( $unit ) ) ) {
				continue;
			}
			$rows     = array_column( $section['rows'] ?? array(), 'value', 'label' );
			$actual   = $rows[ $labels[2] ] ?? null;
			$required = $rows[ $labels[3] ] ?? null;
			if ( ( $rows[ $labels[0] ] ?? null ) === $labels[1]
				&& ( '1' === $actual || '3' === $actual )
				&& ( '1' === $required || '3' === $required )
				&& $actual !== $required ) {
				$conflicts[] = array(
					'unit'     => $unit,
					'actual'   => '1' === $actual ? 1 : 3,
					'required' => '1' === $required ? 1 : 3,
				);
			}
		}
		return $conflicts;
	}

	/**
	 * Render the inquiry form's project-notes review and inclusion section.
	 *
	 * @param array<string,mixed>      $previous Consumed flash fields after a failed POST.
	 * @param array<string,mixed>|null $proposed Handoff included in the projected inquiry.
	 * @param array<string,mixed>|null $note Current owner-verified project note.
	 * @param bool                     $show_project Whether this form contains the project summary.
	 */
	public static function notes_section( array $previous = array(), ?array $proposed = null, ?array $note = null, bool $show_project = true ): string {
		$notes   = DraftNotes::session_notes( $proposed );
		$project = '';
		if ( $show_project && isset( $note['inputs'] ) ) {
			$summary = self::summary( $note, isset( $previous[ DraftNotes::PROJECT_FIELD ] ) );
			$project = '' === $summary ? '' : '<div class="linker-inquiry-project">' . nl2br( esc_html( $summary ) ) . '</div>';
		}
		if ( null !== $note && ( ! isset( $note['inputs'] ) || '' !== trim( $note['text'] ) ) ) {
			$notes[ 'project_' . $note['project_id'] ] = $note;
		}
		if ( array() === $notes ) {
			return $project;
		}
		$included      = ! ( isset( $previous[ DraftNotes::PRESENT_FIELD ] ) && '1' === $previous[ DraftNotes::PRESENT_FIELD ] && '1' !== ( $previous[ DraftNotes::INCLUDE_FIELD ] ?? '' ) );
		$has_report    = array() !== array_filter( $notes, static fn ( array $note ): bool => ! empty( $note['report_only'] ) );
		$html          = '<fieldset class="linker-inquiry-project-notes">';
		$html         .= '<legend>' . ( $has_report ? esc_html__( 'Planning report', 'linker-commerce' ) : esc_html__( 'Your project note', 'linker-commerce' ) ) . '</legend>';
		$html         .= '<input type="hidden" name="' . esc_attr( DraftNotes::PRESENT_FIELD ) . '" value="1" />';
		$html         .= '<label class="linker-form-consent"><input type="checkbox" name="' . esc_attr( DraftNotes::INCLUDE_FIELD ) . '" value="1"' . ( $included ? ' checked' : '' ) . ' /><span>' . ( $has_report ? esc_html__( 'Include planning reports and project notes with this inquiry', 'linker-commerce' ) : esc_html__( 'Include project notes with this inquiry', 'linker-commerce' ) ) . '</span></label>';
		$has_note_text = false;
		foreach ( $notes as $id => $note ) {
			$html .= '<input type="hidden" name="' . esc_attr( DraftNotes::REVISIONS_FIELD . '[' . $id . ']' ) . '" value="' . esc_attr( $note['note_revision'] ) . '" />';
			if ( ! isset( $note['text'] ) ) {
				continue; // Failed lookup on retry: retain the option to exclude, never display stale text.
			}
			$has_note_text = $has_note_text || '' !== $note['text'];
			$html         .= '<div class="linker-inquiry-project-note"><p><strong>' . esc_html( self::label( $note ) ) . '</strong></p><p>' . nl2br( esc_html( $note['text'] ) ) . '</p></div>';
		}
		if ( $has_note_text ) {
			$html .= '<p class="linker-form-note">' . esc_html__( 'This note is not used in the calculation.', 'linker-commerce' ) . '</p>';
		}
		$html .= '</fieldset>';
		return $project . $html;
	}

	/**
	 * Private download follows the native inquiry's own access checks.
	 *
	 * @param WC_Order $order Native inquiry.
	 * @param string   $id Frozen handoff identity.
	 */
	public static function report_url( WC_Order $order, string $id ): string {
		return add_query_arg( 'key', $order->get_order_key(), rest_url( 'linker/v1/inquiries/' . $order->get_id() . '/planning-report/' . $id ) );
	}

	/**
	 * Render only the native data attached to this authorised inquiry.
	 *
	 * @param WC_Order $order Native inquiry.
	 * @param bool     $plain Plain output.
	 */
	public static function output( WC_Order $order, bool $plain ): void {
		foreach ( OrderProjects::stored( $order ) as $id => $entry ) {
			$label   = self::label( $entry['reference'] );
			$url     = self::report_url( $order, $id );
			$changed = ! empty( $entry['quantities_changed'] ) ? __( 'Quantities differ from the planning report.', 'linker-commerce' ) : '';
			if ( $plain ) {
				echo esc_html( __( 'Planning project', 'linker-commerce' ) . ': ' . $label . "\n" . $changed . "\n" . __( 'Planning report', 'linker-commerce' ) . ': ' . $url . "\n" );
			} else {
				echo '<dl class="linker-planning-report"><dt>' . esc_html__( 'Planning project', 'linker-commerce' ) . '</dt><dd>' . esc_html( $label ) . '</dd>';
				if ( '' !== $changed ) {
					echo '<dd>' . esc_html( $changed ) . '</dd>';
				}
				echo '<dt>' . esc_html__( 'Planning report', 'linker-commerce' ) . '</dt><dd><a href="' . esc_url( $url ) . '">' . esc_html__( 'Download PDF', 'linker-commerce' ) . '</a></dd></dl>';
			}
		}
		foreach ( OrderProjects::stored_notes( $order ) as $note ) {
			$label = self::label( $note );
			$scope = __( 'This note is not used in the calculation.', 'linker-commerce' );
			if ( $plain ) {
				echo esc_html( __( 'Project note from the customer', 'linker-commerce' ) . ' (' . $label . '): ' . $note['text'] . "\n" . $scope . "\n" );
			} else {
				echo '<dl class="linker-planning-note"><dt>' . esc_html__( 'Project note from the customer', 'linker-commerce' ) . '</dt><dd>' . esc_html( $label ) . '</dd><dd>' . nl2br( esc_html( $note['text'] ) ) . '</dd><dd>' . esc_html( $scope ) . '</dd></dl>';
			}
		}
	}
}

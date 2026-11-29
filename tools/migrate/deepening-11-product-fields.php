<?php
/**
 * Product postmeta changes for the Deepening 11 reversible batch.
 *
 * @package Linker\Tools
 */

use Linker\Commerce\Products\Publication;
use Linker\Commerce\Products\Publication\EvidenceBindings;

/**
 * Keep the existing native-array or JSON storage representation.
 *
 * @param array<array-key,mixed>|string $original Current meta value.
 * @param array<array-key,mixed>        $updated Edited rows.
 * @return array<array-key,mixed>|string
 * @throws RuntimeException If serialization fails.
 */
function linker_commerce_d11_product_value( $original, array $updated ) {
	if ( ! is_string( $original ) ) {
		return $updated;
	}
	$json = wp_json_encode( $updated, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR );
	if ( false === $json ) {
		throw new RuntimeException( 'Could not encode product metadata.' );
	}
	return $json;
}

/**
 * Compare the edited table with the current meta before serializing any changes.
 *
 * @param array<array-key,mixed>|string $raw Stored product rows.
 * @return array<array-key,mixed>
 */
function linker_commerce_d11_product_rows( $raw ): array {
	return is_string( $raw ) ? json_decode( $raw, true, 512, JSON_THROW_ON_ERROR ) : $raw;
}

/**
 * The one size/weight answer for each European B2 tower.
 *
 * @param int  $canonical Canonical product ID.
 * @param bool $de German copy.
 */
function linker_commerce_d11_b2_answer( int $canonical, bool $de ): string {
	$modules = array(
		1832 => 1,
		2067 => 2,
		2068 => 3,
		2069 => 4,
		2070 => 5,
	)[ $canonical ];
	$kg      = static fn ( float $weight ): string => str_replace( '.', $de ? ',' : '.', (string) $weight );
	return $de
		? sprintf( 'Mit dem Steuermodul BC2-HV1 misst der vollständige Stapel %1$d × 626 × 365 mm (H × B × T) und wiegt %2$s kg. Die Batteriemodule allein sind %3$d mm hoch und wiegen %4$s kg.', 200 + 261 * $modules, $kg( 11 + 50.5 * $modules ), 261 * $modules, $kg( 50.5 * $modules ) )
		: sprintf( 'With the BC2-HV1 control unit, the complete stack measures %1$d × 626 × 365 mm (H × W × D) and weighs %2$s kg. The battery modules alone are %3$d mm high and weigh %4$s kg.', 200 + 261 * $modules, $kg( 11 + 50.5 * $modules ), 261 * $modules, $kg( 50.5 * $modules ) );
}

/**
 * Correct the existing source tab and retain unrelated rows and row metadata.
 *
 * @param list<array<string,mixed>> $groups Current specification tabs.
 * @param int                       $id Canonical product ID.
 * @param bool                      $de German copy.
 * @return list<array<string,mixed>>
 */
function linker_commerce_d11_spec_groups( array $groups, int $id, bool $de ): array {
	if ( 2092 === $id ) {
		$group = $de ? 'Allgemeine Daten' : 'General data';
		$label = $de ? 'Montage' : 'Mounting';
		$row   = array(
			'spec_label' => $label,
			'spec_value' => $de ? 'Auf B2-Batteriestapel, wandbefestigt' : 'Top of B2 stack, wall-fixed',
		);
	} elseif ( in_array( $id, array( 1959, 1960, 1961 ), true ) ) {
		$group = $de ? 'Allgemeine Daten des Systems' : 'General data of the system';
		$label = $de ? 'Systemgewicht' : 'System weight';
		$row   = array(
			'spec_label' => $label,
			'spec_value' => $de ? '1035 (57,3 kWh) / 1145 (71,6 kWh) / 1255 (85,9 kWh) / 1365 (100,3 kWh)' : '1035 (57.3 kWh) / 1145 (71.6 kWh) / 1255 (85.9 kWh) / 1365 (100.3 kWh)',
			'spec_unit'  => 'kg',
			'spec_note'  => $de ? 'Benutzerhandbuch V0.2 S. 12 nennt 1050 / 1150 / 1250 / 1350 kg.' : 'User manual V0.2 p.12 lists 1050 / 1150 / 1250 / 1350 kg.',
		);
	} elseif ( 4106 === $id ) {
		$group = $de ? 'Batteriesystem' : 'Battery system';
		$label = $de ? 'Max. Lade-/Entladestrom' : 'Max. charge/discharge current';
		$row   = array(
			'spec_label' => $label,
			'spec_value' => '150',
			'spec_unit'  => 'A',
			'spec_note'  => $de ? 'CHS2-Systemhandbuch V0.2 S. 12 nennt 140 A.' : 'CHS2 system manual V0.2 p.12 lists 140 A.',
		);
	} elseif ( in_array( $id, array( 4109, 1182, 1183, 1184 ), true ) ) {
		$group = $de ? 'Allgemeine Daten' : 'General data';
		$label = $de ? 'Gewicht' : 'Weight';
		$row   = array(
			'spec_label' => $label,
			'spec_value' => '32',
			'spec_unit'  => 'kg',
			'spec_note'  => $de ? 'Benutzerhandbuch V0.3 nennt 33 kg.' : 'User manual V0.3 states 33 kg.',
		);
	} elseif ( 2003 === $id ) {
		$group = $de ? 'Schrank & Umgebung' : 'Cabinet & Environment';
		$label = $de ? 'Gewicht (Tonnen)' : 'Weight (tons)';
		$row   = array(
			'spec_label' => $de ? 'Gewicht' : 'Weight',
			'spec_value' => '2900',
			'spec_unit'  => 'kg',
			'spec_note'  => $de ? 'Das Datenblatt gibt 2,9 t an.' : 'The data sheet states 2.9 t.',
		);
	} elseif ( 1178 === $id ) {
		$group = $de ? 'Allgemeine Daten' : 'General data';
		$label = $de ? 'Breite × Höhe' : 'Width × height';
		$row   = array(
			'spec_label' => $de ? 'Breite × Höhe × Tiefe' : 'Width × height × depth',
			'spec_value' => '520 × 518 × 142',
			'spec_unit'  => 'mm',
			'spec_note'  => $de ? 'Benutzerhandbuch V3.0 nennt 518 × 520 × 141 mm.' : 'User manual V3.0 lists 518 × 520 × 141 mm.',
		);
	} else {
		return $groups;
	}
	foreach ( $groups as &$tab ) {
		if ( $group !== $tab['spec_group_title'] ) {
			continue;
		}
		foreach ( $tab['spec_rows'] as &$existing ) {
			if ( in_array( $existing['spec_label'], array( $label, $row['spec_label'] ), true ) ) {
				$existing = array_replace( $existing, $row );
				return $groups;
			}
		}
		$tab['spec_rows'][] = $row;
		return $groups;
	}
	return $groups;
}

/**
 * The published document whose second page states the L260 cabinet weight.
 *
 * @throws RuntimeException If the reviewed source is unavailable.
 * @return array<string,mixed>
 */
function linker_commerce_d11_l260_document(): array {
	$catalog = Publication::catalog();
	foreach ( $catalog['documents'] as $doc ) {
		if ( in_array( 2003, $doc['product_ids'], true )
			&& 'OPTIMUSL260-OMNI_20240926105739A032.pdf' === basename( $doc['url'] )
			&& 'bb6712735d77af454a30605abc5b93542f723efe3206d73eee5d73bb086a1699' === $doc['blob_sha256'] ) {
			return $doc;
		}
	}
	throw new RuntimeException( 'The reviewed L260 data sheet is unavailable for this product.' );
}

/**
 * Compute final logical values. The calling batch snapshots raw rows and owns writes.
 *
 * @throws RuntimeException If a product or approved attachment is unavailable.
 * @return array<int,array<string,mixed>>
 */
function linker_d11_product_changes(): array { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Callable shared with the standalone WP-CLI migration.
	$weights        = array(
		9338 => '93.5',
		9340 => '98.5',
		4109 => '32',
		1182 => '32',
		1183 => '32',
		1184 => '32',
	);
	$b2             = array( 1832, 2067, 2068, 2069, 2070 );
	$all            = array_merge( array_keys( $weights ), $b2, array( 2092, 1959, 1960, 1961, 4106, 4103, 4104, 4105, 1973, 1178, 1954, 1955, 6519, 6520, 2003 ) );
	$catalog_titles = file_get_contents( WP_PLUGIN_DIR . '/linker-commerce/data/document-titles.json' );
	if ( false === $catalog_titles ) {
		throw new RuntimeException( 'Document title data is unavailable.' );
	}
	$titles = json_decode( $catalog_titles, true, 512, JSON_THROW_ON_ERROR );
	$files  = array(
		'delinker-saj_emanager-datasheet.pdf',
		'SAJ_CHS2_Certificate_VDE-AR-N-4105.pdf',
		'SAJ_CHS2_30-50K_Datasheet_DE.pdf',
		'SAJ_CHS2_30-50K_Datasheet_EN-BEU.pdf',
		'SAJ_CHS2_29.9-50K_User-Manual_EN_EU_V0.2.pdf',
		'SAJ_CB2_57.3-100.3-HV5_User-Manual_EN_V0.0.pdf',
		'SAJ_CB2_57.3-100.3-HV5_Quick-Installation-Guide_EN.pdf',
		'SAJ_CB2_57.3-100.3-HV5_EU-Declaration-of-Conformity.pdf',
	);
	$names  = array();
	foreach ( $titles as $path => $title ) {
		if ( in_array( basename( $path ), $files, true ) ) {
			$names[ basename( $path ) ] = $title;
		}
	}
	$certs   = array(
		1954 => '2026/11/GW_BAT-C_Certificate-IEC62477.pdf',
		6519 => '2026/10/GW_Lynx-D-G2_Certificate_IEC-62619-CB.pdf',
		6520 => '2026/10/GW_Lynx-D-G2_Certificate_IEC-62619-CB.pdf',
	);
	$changes = array();
	$l260    = null;
	foreach ( $all as $canonical ) {
		$twin = (int) pll_get_post( $canonical, 'de' );
		$en   = (int) pll_get_post( $twin, 'en' );
		if ( ! $twin || 'product' !== get_post_type( $canonical ) || 'publish' !== get_post_status( $canonical ) || $canonical !== $en ) {
			throw new RuntimeException( esc_html( "Missing published product pair for $canonical." ) );
		}
		foreach ( array( $canonical, $twin ) as $id ) {
			if ( isset( $weights[ $canonical ] ) && get_post_meta( $id, '_weight', true ) !== $weights[ $canonical ] ) {
				$changes[ $id ]['_weight'] = $weights[ $canonical ];
			}
			$is_b2 = in_array( $canonical, $b2, true );
			foreach ( array( '_tv_legacy_acf_json', '_linker_de_acf_json', '_linker_de_source_acf_json', 'linker_specs', '_linker_documents', '_linker_faqs', '_tv_b2b_figures' ) as $key ) {
				$raw = get_post_meta( $id, $key, true );
				if ( '' === $raw && ( '_linker_documents' !== $key || ! isset( $certs[ $canonical ] ) ) ) {
					continue;
				}
				$orig = '' === $raw ? array() : linker_commerce_d11_product_rows( $raw );
				$data = $orig;
				$de   = '_linker_de_acf_json' === $key || ( ! str_contains( $key, 'acf' ) && $id === $twin );
				if ( str_contains( $key, 'acf' ) ) {
					if ( isset( $data['spec_groups'] ) ) {
						$data['spec_groups'] = linker_commerce_d11_spec_groups( $data['spec_groups'], $canonical, $de );
					}
					foreach ( $data['downloads'] ?? array() as $idx => $doc ) {
						$file = basename( (string) wp_get_attachment_url( (int) ( $doc['download_file'] ?? 0 ) ) );
						if ( isset( $names[ $file ] ) ) {
							$data['downloads'][ $idx ]['download_title'] = $names[ $file ][ $de ? 'de' : 'en' ];
						} elseif ( $is_b2 && 'B2-5.0-25.0-HV1HV5_datasheet_en_AU.pdf' === $file ) {
							unset( $data['downloads'][ $idx ] );
						}
					}
					if ( isset( $data['downloads'] ) ) {
						$data['downloads'] = array_values( $data['downloads'] );
					}
				} elseif ( '_linker_documents' === $key ) {
					$filenames = array_map( 'basename', array_column( $data, 'url' ) );
					$curated   = isset( $certs[ $canonical ] ) || array_intersect( $filenames, $files )
						|| ( $is_b2 && in_array( 'B2-5.0-25.0-HV1HV5_datasheet_en_AU.pdf', $filenames, true ) );
					if ( $curated && $id === $canonical && '1' !== get_post_meta( $id, '_linker_documents_managed', true ) ) {
						// Managed lists supersede the legacy download merge. Preserve its other documents.
						$data = Publication::document_rows( $canonical );
					}
					$seen = array();
					foreach ( $data as $idx => $doc ) {
						$file   = basename( $doc['url'] );
						$seen[] = $file;
						if ( isset( $names[ $file ] ) ) {
							$data[ $idx ]['title'] = $names[ $file ][ $de ? 'de' : 'en' ];
						} elseif ( $is_b2 && 'B2-5.0-25.0-HV1HV5_datasheet_en_AU.pdf' === $file ) {
							unset( $data[ $idx ] );
						}
					}
					$data = array_values( $data );
					if ( isset( $certs[ $canonical ] ) && ! in_array( basename( $certs[ $canonical ] ), $seen, true ) ) {
						$path   = $certs[ $canonical ];
						$url    = trailingslashit( wp_get_upload_dir()['baseurl'] ) . $path;
						$attach = attachment_url_to_postid( $url );
						$local  = $attach ? get_attached_file( $attach ) : false;
						if ( false === $local || ! is_file( $local ) || '0' === get_post_meta( $attach, '_linker_document_public', true ) ) {
							throw new RuntimeException( esc_html( "Hosted certificate unavailable: $path" ) );
						}
						$title  = $titles[ $path ][ $de ? 'de' : 'en' ] ?? ( 1954 === $canonical ? 'GoodWe BAT-C – IEC 62477-1' : 'GoodWe Lynx D G2 – IEC 62619' );
						$data[] = array(
							'url'   => $url,
							'title' => $title,
							'type'  => 'certificate',
							'lang'  => 'en',
						);
					}
				} elseif ( '_linker_faqs' === $key && $is_b2 ) {
					foreach ( $data as &$faq ) {
						if ( str_starts_with( $faq['question'], 'How tall and how heavy is the assembled B2-' ) ) {
							$faq['answer']    = linker_commerce_d11_b2_answer( $canonical, false );
							$faq['answer_de'] = linker_commerce_d11_b2_answer( $canonical, true );
						}
					}
					unset( $faq );
				} elseif ( in_array( $key, array( '_tv_b2b_figures', 'linker_specs' ), true ) && in_array( $canonical, array( 1954, 1955 ), true ) ) {
					array_walk_recursive(
						$data,
						static function ( &$value ) {
							if ( is_string( $value ) ) {
								$value = strtr(
									$value,
									array(
										'u00d7' => '×',
										'u00b0' => '°',
										'u00b1' => '±',
									)
								);
							}
						}
					);
				} elseif ( '_tv_b2b_figures' === $key && 2003 === $canonical && isset( $data['weight_kg'] ) ) {
					$l260                             ??= linker_commerce_d11_l260_document();
					$file                               = basename( $l260['url'] );
					$data['weight_kg']['citation']      = array(
						'doc'  => $file,
						'url'  => $l260['url'],
						'page' => 2,
					);
					$data['weight_kg']['evidence_refs'] = array( $file . ':p2' );
					$data['weight_kg']['value']         = '2900';
					$data['weight_kg']['unit']          = 'kg';
					if ( isset( $data['weight_kg']['value_de'] ) ) {
						$data['weight_kg']['value_de'] = '2900';
					}
				} elseif ( 'linker_specs' === $key ) {
					$data = linker_commerce_d11_spec_groups( array_values( $data ), $canonical, $de );
				}
				if ( $data === $orig ) {
					continue;
				}
				$changes[ $id ][ $key ] = linker_commerce_d11_product_value( $raw, $data );
				if ( '_linker_documents' === $key && '1' !== get_post_meta( $id, '_linker_documents_managed', true ) ) {
					$changes[ $id ]['_linker_documents_managed'] = '1';
				}
				if ( '_linker_faqs' === $key && '1' !== get_post_meta( $canonical, '_linker_faqs_managed', true ) ) {
					$changes[ $canonical ]['_linker_faqs_managed'] = '1';
				}
				if ( $canonical !== $id || ! in_array( $key, array( '_linker_faqs', '_tv_b2b_figures' ), true ) ) {
					continue;
				}
				$is_faq   = '_linker_faqs' === $key;
				$bind_key = $is_faq ? EvidenceBindings::FAQ_META_KEY : EvidenceBindings::META_KEY;
				$bindings = get_post_meta( $id, $bind_key, true );
				$next     = $bindings;
				foreach ( $data as $idx => $entry ) {
					if ( $orig[ $idx ] === $entry ) {
						continue;
					}
					$from = Publication::figure_revision( $orig[ $idx ] );
					$to   = Publication::figure_revision( $entry );
					$old  = $is_faq ? $from : $idx;
					if ( 2003 === $canonical && 'weight_kg' === $idx && null !== $l260 ) {
						$next[ $idx ] = array(
							'document_id'     => $l260['document_id'],
							'blob_sha256'     => $l260['blob_sha256'],
							'figure_revision' => $to,
						);
						continue;
					}
					if ( ( $bindings[ $old ]['figure_revision'] ?? '' ) !== $from ) {
						continue;
					}
					unset( $next[ $old ] );
					$next[ $is_faq ? $to : $idx ] = array_replace( $bindings[ $old ], array( 'figure_revision' => $to ) );
				}
				if ( $next !== $bindings ) {
					$changes[ $id ][ $bind_key ] = $next;
				}
			}
		}
	}
	return $changes;
}

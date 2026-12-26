<?php
/**
 * Add the GoodWe ESA built-in BACK-UP port and optional STS declarations to Woo.
 *
 * The six reviewed rows in data/compatibility.json bind to the 17 canonical
 * ESA inverters; each product keeps its existing pairs and other requirements.
 *
 * Usage: wp eval-file tools/migrate/62-goodwe-esa-sts-backup.php [preview|apply|verify] [compatibility-json-path]
 *
 * @package Linker\Migrate
 */

defined( 'ABSPATH' ) || exit;

try {
	( static function ( array $args ): void {
		$mode = $args[0] ?? 'preview';
		if ( ! in_array( $mode, array( 'preview', 'apply', 'verify' ), true ) ) {
			throw new RuntimeException( 'Use preview, apply or verify.' );
		}

		$manifest = \Linker\Commerce\Products\Publication::manifest();
		$products = array();
		foreach ( $manifest['products'] as $product ) {
			if ( is_array( $product ) && isset( $product['product_id'], $product['model'] ) ) {
				$products[ (int) $product['product_id'] ] = (string) $product['model'];
			}
		}

		$esa_models = array(
			6523 => 'GW3K-EHA-G20',
			6524 => 'GW3.6K-EHA-G20',
			6525 => 'GW5K-EHA-G20',
			6526 => 'GW6K-EHA-G20',
			6527 => 'GW8K-EHA-G20',
			6528 => 'GW10K-EHA-G20',
			6512 => 'GW5K-ETA-G20',
			6513 => 'GW6K-ETA-G20',
			3583 => 'GW8K-ETA-G20',
			6514 => 'GW9.999K-ETA-G20',
			3556 => 'GW10K-ETA-G20',
			3584 => 'GW12K-ETA-G20',
			3585 => 'GW15K-ETA-G20',
			6515 => 'GW20K-ETA-G20',
			6516 => 'GW25K-ETA-G20',
			6517 => 'GW29.999K-ETA-G20',
			6518 => 'GW30K-ETA-G20',
		);
		$sts_models = array(
			6529 => 'GW30K-STS-G10',
			6530 => 'GW60K-STS-G10',
		);
		foreach ( $esa_models + $sts_models as $owner => $model ) {
			if ( ( $products[ $owner ] ?? null ) !== $model || \Linker\Commerce\Products\Publication::canonical_id( $owner ) !== $owner ) {
				throw new RuntimeException( esc_html( "Expected canonical Woo product {$owner} ({$model})." ) );
			}
		}

		$source_path = $args[1] ?? '';
		if ( is_string( $source_path ) && '' !== $source_path ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local reviewed JSON file passed to CLI migration.
			$raw_json = file_get_contents( $source_path );
			$input    = is_string( $raw_json ) ? json_decode( $raw_json, true ) : null;
		} else {
			$input = \Linker\Commerce\Products\EngineeringData::json( \Linker\Commerce\Products\EngineeringData::COMPATIBILITY_FILE );
		}
		if ( ! is_array( $input ) || ! is_array( $input['requirements'] ?? null ) ) {
			throw new RuntimeException( 'The reviewed compatibility source is unreadable.' );
		}
		$source_rows = array();
		foreach ( $input['requirements'] as $row ) {
			if ( is_array( $row ) && 'backup' === ( $row['kind'] ?? null ) && is_string( $row['inverter'] ?? null ) ) {
				$source_rows[] = $row;
			}
		}

		$slots    = array( 'built-in', 'sts-6529', 'sts-6530' );
		$pending  = array();
		$changed  = array();
		$esa_rows = 0;
		foreach ( $esa_models as $owner => $model ) {
			$matches = array();
			foreach ( $source_rows as $row ) {
				if ( 1 === preg_match( '{' . (string) $row['inverter'] . '}', $model ) ) {
					$matches[] = $row;
				}
			}
			if ( 3 !== count( $matches ) ) {
				throw new RuntimeException( esc_html( "Expected three backup declarations for {$model}." ) );
			}

			$bound = array();
			foreach ( $matches as $row ) {
				if ( true === ( $row['included'] ?? null ) ) {
					$slot = 'built-in';
				} elseif ( is_array( $row['accessories'] ?? null ) && 1 === count( $row['accessories'] ) && is_array( $row['accessories'][0] ?? null ) && is_int( $row['accessories'][0]['product_id'] ?? null ) && isset( $sts_models[ $row['accessories'][0]['product_id'] ] ) ) {
					$slot = 'sts-' . $row['accessories'][0]['product_id'];
				} else {
					throw new RuntimeException( esc_html( "Unsupported backup declaration for {$model}." ) );
				}
				if ( isset( $bound[ $slot ] ) ) {
					throw new RuntimeException( esc_html( "Duplicate {$slot} backup declaration for {$model}." ) );
				}
				$source                = $row;
				$source['id']          = hash( 'sha256', '62-goodwe-esa-sts-backup:v1:' . $owner . ':' . $slot );
				$source['accessories'] = is_array( $source['accessories'] ?? null ) ? $source['accessories'] : array();
				$bound[ $slot ]        = \Linker\Commerce\Products\Publication\CompatibilityClaims::bind_row( $owner, $source, 'requirements', $manifest, true );
			}
			foreach ( $slots as $slot ) {
				if ( ! isset( $bound[ $slot ] ) ) {
					throw new RuntimeException( esc_html( "Missing {$slot} backup declaration for {$model}." ) );
				}
			}

			$current = get_post_meta( $owner, \Linker\Commerce\Products\Publication\CompatibilityClaims::META_KEY, true );
			if ( '' === $current || array() === $current ) {
				$pairs        = array();
				$requirements = array();
			} elseif ( is_array( $current ) && 1 === ( $current['schema_version'] ?? null ) && is_array( $current['pairs'] ?? null ) && is_array( $current['requirements'] ?? null ) ) {
				$pairs        = $current['pairs'];
				$requirements = $current['requirements'];
			} else {
				throw new RuntimeException( esc_html( "Unreadable compatibility claims for {$owner}." ) );
			}
			$claims = array(
				'schema_version' => 1,
				'pairs'          => $pairs,
				'requirements'   => $requirements,
			);
			$next   = $claims;
			foreach ( $slots as $slot ) {
				$row      = $bound[ $slot ];
				$position = null;
				foreach ( $next['requirements'] as $index => $existing ) {
					if ( is_array( $existing ) && ( $existing['id'] ?? null ) === $row['id'] ) {
						$position = $index;
						break;
					}
				}
				if ( null === $position ) {
					$next['requirements'][] = $row;
				} else {
					$next['requirements'][ $position ] = $row;
				}
			}

			if ( $next === $current ) {
				continue;
			}
			if ( 'verify' === $mode ) {
				$pending[] = $owner;
				continue;
			}
			if ( 'preview' === $mode ) {
				$pending[] = $owner;
				continue;
			}
			update_post_meta( $owner, \Linker\Commerce\Products\Publication\CompatibilityClaims::META_KEY, wp_slash( $next ) );
			if ( get_post_meta( $owner, \Linker\Commerce\Products\Publication\CompatibilityClaims::META_KEY, true ) !== $next ) {
				throw new RuntimeException( esc_html( "Readback failed for {$owner}." ) );
			}
			$changed[] = $owner;
		}

		if ( 'verify' === $mode ) {
			if ( array() !== $pending ) {
				throw new RuntimeException( esc_html( 'Pending compatibility claims: ' . implode( ', ', $pending ) ) );
			}
			$feed          = \Linker\Commerce\Products\EngineeringFeed::feed();
			$compatibility = $feed['compatibility'] ?? null;
			if ( ! is_array( $compatibility ) || ! is_array( $compatibility['requirements'] ?? null ) ) {
				throw new RuntimeException( 'The engineering feed has no compatibility requirements.' );
			}
			$projected = array_fill_keys( array_keys( $esa_models ), array() );
			foreach ( $compatibility['requirements'] as $row ) {
				if ( ! is_array( $row ) || 'backup' !== ( $row['kind'] ?? null ) ) {
					continue;
				}
				$owner = $row['inverter_product_id'] ?? null;
				if ( ! is_int( $owner ) || ! isset( $esa_models[ $owner ] ) ) {
					continue;
				}
				$projected[ $owner ][] = $row;
				++$esa_rows;
			}
			if ( 51 !== $esa_rows ) {
				throw new RuntimeException( esc_html( "Expected 51 ESA backup rows in the engineering feed, found {$esa_rows}." ) );
			}
			foreach ( $esa_models as $owner => $model ) {
				$rows = $projected[ $owner ];
				if ( 3 !== count( $rows ) ) {
					throw new RuntimeException( esc_html( "Expected three projected backup rows for {$model}." ) );
				}
				$included = array_values( array_filter( $rows, static fn ( array $row ): bool => true === ( $row['included'] ?? null ) ) );
				$external = array_values( array_filter( $rows, static fn ( array $row ): bool => false === ( $row['included'] ?? null ) ) );
				if ( 1 !== count( $included ) || 2 !== count( $external ) ) {
					throw new RuntimeException( esc_html( "Unexpected projected backup scope for {$model}." ) );
				}
				if ( isset( $included[0]['applicability'] ) || array() !== ( $included[0]['accessories'] ?? null ) ) {
					throw new RuntimeException( esc_html( "Unexpected built-in backup declaration for {$model}." ) );
				}
				$controllers = array();
				foreach ( $external as $row ) {
					$scope = $row['applicability'] ?? null;
					$part  = is_array( $row['accessories'] ?? null ) ? ( $row['accessories'][0] ?? null ) : null;
					if ( ! is_array( $scope ) || 'backup' !== ( $scope['operating_mode'] ?? null ) || 'single_converter' !== ( $scope['topology'] ?? null ) || ! is_int( $scope['controller_product_id'] ?? null ) || ! is_array( $part ) || ( $part['product_id'] ?? null ) !== $scope['controller_product_id'] || isset( $row['max_units'] ) ) {
						throw new RuntimeException( esc_html( "Unexpected optional backup declaration for {$model}." ) );
					}
					$controllers[] = $scope['controller_product_id'];
				}
				sort( $controllers );
				if ( array( 6529, 6530 ) !== $controllers ) {
					throw new RuntimeException( esc_html( "Expected both STS options for {$model}." ) );
				}
			}
		}

		$receipt = array(
			'mode'                => $mode,
			'products'            => count( $esa_models ),
			'pending_product_ids' => 'preview' === $mode ? $pending : array(),
			'changed_product_ids' => 'apply' === $mode ? $changed : array(),
			'esa_backup_rows'     => 'verify' === $mode ? $esa_rows : count( $esa_models ) * count( $slots ),
		);
		$encoded = wp_json_encode( $receipt, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( ! is_string( $encoded ) ) {
			throw new RuntimeException( 'Cannot encode the migration receipt.' );
		}
		WP_CLI::log( $encoded );
	} )( $args ?? array() );
} catch ( \Throwable $error ) {
	WP_CLI::error( $error->getMessage() );
}

<?php
/**
 * Check a knowledge worker's observed index against the current source and its lease.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Products\Publication;

use WP_Error;

/** Validated observations may resume or restore an existing receipt, never issue a lease. */
final class KnowledgeReadback {
	/**
	 * Reconcile the actual process with the receipt, without granting any readiness.
	 *
	 * @param array<string,mixed> $job Last acknowledged generation.
	 * @param array<string,mixed> $loaded Actual serving process response.
	 */
	public static function matches_loaded( array $job, array $loaded ): bool {
		foreach ( array(
			'source_revision'           => 'loaded_revision',
			'recipe_revision'           => 'loaded_recipe_revision',
			'expected_serving_revision' => 'expected_serving_revision',
			'serving_revision'          => 'serving_revision',
			'index_version'             => 'index_version',
			'activation_epoch'          => 'loaded_activation_epoch',
			'model_identity_revision'   => 'loaded_model_identity_revision',
		) as $actual => $stored ) {
			if ( ! array_key_exists( $stored, $job ) || ( $loaded[ $actual ] ?? null ) !== $job[ $stored ] ) {
				return false;
			}
		}
		$products = $loaded['products'] ?? null;
		if ( ! is_array( $products ) || ! array_is_list( $products ) ) {
			return false;
		}
		$actual = array();
		foreach ( $products as $product ) {
			if ( ! is_array( $product ) || ! is_int( $product['product_id'] ?? null ) || ! is_string( $product['product_revision'] ?? null ) || isset( $actual[ $product['product_id'] ] ) ) {
				return false;
			}
			$actual[ $product['product_id'] ] = $product['product_revision'];
		}
		$expected = $job['loaded_products'] ?? array();
		ksort( $actual );
		ksort( $expected );
		return $actual === $expected;
	}

	/**
	 * A complete diagnostic response can describe a legacy generation; an unknown body cannot revoke ready.
	 *
	 * @param array<string,mixed>|null $loaded Actual process observation.
	 */
	public static function valid_loaded_observation( ?array $loaded ): bool {
		if ( null === $loaded ) {
			return false;
		}
		foreach ( array( 'source_revision', 'model_identity_revision', 'recipe_revision', 'expected_serving_revision', 'serving_revision', 'index_version' ) as $key ) {
			if ( ! is_string( $loaded[ $key ] ?? null ) ) {
				return false;
			}
		}
		if ( '' === $loaded['serving_revision'] || 1 !== preg_match( '/^[A-Za-z0-9][A-Za-z0-9._-]{0,199}$/D', $loaded['index_version'] ) || ! is_int( $loaded['activation_epoch'] ?? null ) || $loaded['activation_epoch'] < 0 || ! is_array( $loaded['products'] ?? null ) || ! array_is_list( $loaded['products'] ) ) {
			return false;
		}
		$seen = array();
		foreach ( $loaded['products'] as $product ) {
			if ( ! is_array( $product ) || ! is_int( $product['product_id'] ?? null ) || $product['product_id'] < 1 || ! is_string( $product['product_revision'] ?? null ) || '' === $product['product_revision'] || isset( $seen[ $product['product_id'] ] ) ) {
				return false;
			}
			$seen[ $product['product_id'] ] = true;
		}
		return true;
	}

	/**
	 * A still-owned live lease can acknowledge its actual activated generation.
	 *
	 * @param array<string,mixed> $job       Original current native lease.
	 * @param array<string,mixed> $loaded    Fresh process readback.
	 * @param array<string,mixed> $manifest  Current native source.
	 * @param string              $worker_id Original worker identity.
	 * @param string              $recipe    Current worker recipe.
	 */
	public static function can_resume_ack( array $job, array $loaded, array $manifest, string $worker_id, string $recipe ): bool {
		if ( 'preparing' !== ( $job['status'] ?? '' ) || ( $job['worker_id'] ?? null ) !== $worker_id || ! is_string( $job['lease_token'] ?? null ) || '' === $job['lease_token'] || ! is_int( $job['lease_expires_at'] ?? null ) || $job['lease_expires_at'] <= time() || '' === $recipe || ( $job['recipe_revision'] ?? null ) !== $recipe || ! self::valid_loaded_observation( $loaded ) || ! self::same_epoch( $job, $loaded ) || true !== ( $loaded['materialization_complete'] ?? false ) || ! is_bool( $loaded['preparation_complete'] ?? null ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $loaded['serving_revision'] ) || $loaded['expected_serving_revision'] !== $loaded['serving_revision'] ) {
			return false;
		}
		foreach ( array( 'source_revision', 'model_identity_revision' ) as $key ) {
			if ( ( $job[ $key ] ?? null ) !== $manifest[ $key ] || $loaded[ $key ] !== $manifest[ $key ] ) {
				return false;
			}
		}
		if ( $loaded['recipe_revision'] !== $recipe ) {
			return false;
		}
		$expected = array_column( array_filter( $manifest['products'], static fn ( array $product ): bool => '' === ( $product['engineering_role'] ?? '' ) ), 'product_revision', 'product_id' );
		foreach ( $loaded['products'] as $product ) {
			if ( ! isset( $expected[ $product['product_id'] ] ) || $product['product_revision'] !== $expected[ $product['product_id'] ] ) {
				return false;
			}
		}
		$diagnostics = self::unprepared_documents( $loaded['unprepared_documents'] ?? null, $manifest );
		return is_array( $diagnostics ) && ! in_array( 'document_unparsed', array_column( $diagnostics, 'reason' ), true ) && ( ! $loaded['preparation_complete'] || ( count( $loaded['products'] ) === count( $expected ) && array() === $diagnostics ) );
	}

	/**
	 * A same-input immutable generation can repair queue status, never create new readiness.
	 *
	 * @param array<string,mixed> $job Current native queue state and last ACK.
	 * @param array<string,mixed> $loaded Fresh complete process observation.
	 * @param array<string,mixed> $manifest Current Woo inputs.
	 */
	public static function can_restore_materialization( array $job, array $loaded, array $manifest ): bool {
		if ( ! in_array( $job['status'] ?? '', array( 'pending', 'failed', 'preparing' ), true ) || (int) ( $job['lease_expires_at'] ?? 0 ) > time() || true !== ( $job['loaded_materialization_complete'] ?? false ) || true !== ( $loaded['materialization_complete'] ?? false ) || ! is_bool( $job['loaded_preparation_complete'] ?? null ) || ( $loaded['preparation_complete'] ?? null ) !== $job['loaded_preparation_complete'] || ! is_array( $job['loaded_unprepared_documents'] ?? null ) ) {
			return false;
		}
		foreach ( array(
			'source_revision'         => 'loaded_revision',
			'recipe_revision'         => 'loaded_recipe_revision',
			'model_identity_revision' => 'loaded_model_identity_revision',
		) as $current => $acknowledged ) {
			if ( ! isset( $job[ $current ], $job[ $acknowledged ] ) || $job[ $current ] !== $job[ $acknowledged ] ) {
				return false;
			}
		}
		if ( ! self::matches_loaded( $job, $loaded ) ) {
			return false;
		}
		$diagnostics = self::unprepared_documents( $loaded['unprepared_documents'] ?? null, $manifest );
		return is_array( $diagnostics ) && $diagnostics === $job['loaded_unprepared_documents'];
	}

	/**
	 * Only the exact positive native lease epoch can activate or acknowledge.
	 *
	 * @param array<string,mixed> $job Current queue state.
	 * @param array<string,mixed> $request Leased operation.
	 */
	public static function same_epoch( array $job, array $request ): bool {
		return isset( $request['activation_epoch'], $job['activation_epoch'] ) && is_int( $request['activation_epoch'] ) && 0 < $request['activation_epoch'] && $request['activation_epoch'] === $job['activation_epoch'];
	}

	/**
	 * Retain bounded source identities for missing passages, without source text.
	 *
	 * @param mixed               $rows Worker diagnostics.
	 * @param array<string,mixed> $manifest Current source read.
	 * @return list<array{document_id:string,product_id:int,reason:string}>|WP_Error
	 */
	public static function unprepared_documents( mixed $rows, array $manifest ): array|WP_Error {
		if ( ! is_array( $rows ) || ! array_is_list( $rows ) ) {
			return new WP_Error( 'invalid_job_ack', 'Unprepared documents must be a list of current source associations.', array( 'status' => 400 ) );
		}
		$documents = array_column( $manifest['documents'], null, 'document_id' );
		$result    = array();
		foreach ( $rows as $row ) {
			$id = is_array( $row ) && is_string( $row['document_id'] ?? null ) ? $row['document_id'] : '';
			if ( ! is_array( $row ) || ! is_int( $row['product_id'] ?? null ) || ! isset( $documents[ $id ] ) || ! in_array( $row['product_id'], $documents[ $id ]['product_ids'], true ) || ! in_array( $row['reason'] ?? null, array( 'no_proven_passage', 'document_unparsed', 'table_without_scope' ), true ) ) {
				return new WP_Error( 'invalid_job_ack', 'Unprepared documents must name current document/product associations.', array( 'status' => 400 ) );
			}
			$result[ $id . '/' . $row['product_id'] ] = array(
				'document_id' => $id,
				'product_id'  => $row['product_id'],
				'reason'      => $row['reason'],
			);
		}
		return array_values( $result );
	}
}

<?php
/**
 * Read the installed product versions for one Woo publication manifest.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Products\Publication;

/** A worker receipt describes readiness only. It cannot grant product access. */
final class LoadedProducts {
	public const OPTION    = 'linker_publication_jobs';
	public const CONSUMERS = array( 'knowledge', 'engineering' );

	/**
	 * One coherent observation, discarded with this manifest.
	 *
	 * @var array<string,mixed>
	 */
	private readonly array $state;

	/** Both consumers write to the same native option. */
	public function __construct() {
		$state       = get_option( self::OPTION, array() );
		$this->state = self::verified_state( $state );
	}

	/**
	 * Do not serve or carry forward an inconsistent engineering receipt.
	 *
	 * A fresh pending job deliberately keeps unchanged products from the last
	 * verified generation without claiming that its new source is loaded.
	 * Compare a recorded readback with its own job, never a later Woo source.
	 * Only the locked reconciler may persist the result or issue another lease.
	 *
	 * @param mixed $state Stored preparation option.
	 * @return array<string,mixed>
	 */
	public static function verified_state( mixed $state ): array {
		$state = is_array( $state ) ? $state : array();
		$job   = $state['engineering'] ?? null;
		if ( ! is_array( $job ) ) {
			unset( $state['engineering'] );
			return $state;
		}
		$ready = 'ready' === ( $job['status'] ?? '' );
		if ( ! $ready && ! array_key_exists( 'loaded_revision', $job ) ) {
			return $state;
		}
		$loaded = $job['loaded_revision'] ?? null;
		if ( is_string( $loaded ) && '' !== $loaded && ( $job['source_revision'] ?? null ) === $loaded && is_array( $job['loaded_products'] ?? null ) ) {
			return $state;
		}
		if ( $ready ) {
			// An invalid success owns no lease. Reconciliation constructs a fresh pending job.
			unset( $state['engineering'] );
		} else {
			// Keep an in-flight worker's lease intact while discarding the old evidence.
			$state['engineering']['loaded_products'] = array();
			unset( $state['engineering']['loaded_revision'] );
		}
		return $state;
	}

	/**
	 * Only the knowledge reader also depends on the native model identity.
	 *
	 * @param int    $id Canonical product ID.
	 * @param string $revision Current product revision.
	 * @param string $model_identity_revision Current native knowledge identity.
	 * @return array{knowledge:bool,engineering:bool}
	 */
	public function readiness( int $id, string $revision, string $model_identity_revision ): array {
		$result = array();
		foreach ( self::CONSUMERS as $consumer ) {
			$result[ $consumer ] = ( $this->state[ $consumer ]['loaded_products'][ $id ] ?? '' ) === $revision;
			if ( 'knowledge' === $consumer ) {
				$result[ $consumer ] = $result[ $consumer ] && '' !== $model_identity_revision && ( $this->state[ $consumer ]['loaded_model_identity_revision'] ?? '' ) === $model_identity_revision;
			}
		}
		return $result;
	}

	/**
	 * Read job status and the matching product count from the same receipt.
	 *
	 * @param 'knowledge'|'engineering' $consumer Preparation consumer.
	 * @param array<int,string>         $expected Required revisions by product ID.
	 * @param string                    $identity Native model identity for knowledge.
	 * @return array{acknowledged:int,status:string,lease_expires_at:int,source_revision:string}
	 */
	public function progress( string $consumer, array $expected, string $identity = '' ): array {
		$count = 0;
		foreach ( $expected as $id => $revision ) {
			if ( $this->readiness( $id, $revision, $identity )[ $consumer ] ) {
				++$count;
			}
		}
		$job = $this->state[ $consumer ] ?? array();
		return array(
			'acknowledged'     => $count,
			'status'           => (string) ( $job['status'] ?? 'unknown' ),
			'lease_expires_at' => (int) ( $job['lease_expires_at'] ?? 0 ),
			'source_revision'  => (string) ( $job['source_revision'] ?? '' ),
		);
	}

	/**
	 * A locally built index has no worker lease epoch. Match its actual generation.
	 *
	 * @param array<string,mixed> $manifest Current source.
	 * @param array<string,mixed> $loaded Genie readback.
	 */
	public function matches_knowledge( array $manifest, array $loaded ): bool {
		$job = $this->state['knowledge'] ?? array();
		return 'ready' === ( $job['status'] ?? '' )
			&& ( $job['source_revision'] ?? '' ) === $manifest['source_revision']
			&& ( $job['loaded_revision'] ?? '' ) === $loaded['source_revision']
			&& ( $job['loaded_recipe_revision'] ?? '' ) === $loaded['recipe_revision']
			&& ( $job['index_version'] ?? '' ) === $loaded['index_version']
			&& ( $job['serving_revision'] ?? '' ) === $loaded['serving_revision']
			&& ( $job['loaded_model_identity_revision'] ?? '' ) === $manifest['model_identity_revision'];
	}
}

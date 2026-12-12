<?php
/**
 * Server-signed product-list actions from a freshly checked Genie answer.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );
namespace Linker\Tools\Genie;

use Linker\Commerce\Account\DesignProof;
use Linker\Commerce\Products\Publication;
use Linker\Commerce\Protection\Identity;
use WP_Error;

/** Tokens grant only the exact normalized list and current dependency set. */
class DraftProof {
	/**
	 * Optional current-source, identity and clock seams for fixtures.
	 *
	 * @param callable():array<string,mixed>|null            $manifest Woo manifest reader.
	 * @param callable():(string|WP_Error)|null              $binding Existing private identity.
	 * @param callable():int|null                            $clock Current time.
	 * @param callable():(array<string,mixed>|WP_Error)|null $dependencies Fresh publication dependencies reader.
	 */
	public function __construct( private $manifest = null, private $binding = null, private $clock = null, private $dependencies = null ) {}

	/**
	 * Sign live artifacts only; the unsigned stream remains the stored history.
	 *
	 * @param string                   $stream Server-normalized SSE.
	 * @param array<string,mixed>      $dependencies Complete turn dependencies.
	 * @param array<string,mixed>|null $manifest Final source read supplied by the proxy.
	 * @param string                   $locale Turn language.
	 */
	public function stream( string $stream, array $dependencies, ?array $manifest = null, string $locale = 'en' ): string|WP_Error {
		try {
			$manifest ??= is_callable( $this->manifest ) ? ( $this->manifest )() : Publication::manifest();
		} catch ( \RuntimeException $error ) {
			return self::unavailable();
		}
		if ( true !== Publication::validate_manifest( $dependencies, $manifest )['valid'] ) {
			return PublicationGuard::refused();
		}
		$owner               = null;
		$dependency_revision = null;
		$shown               = array();
		$document_targets    = array();
		$events              = explode( "\n\n", $stream );
		$blocks              = array();
		$quantities          = array();
		// The quantity-bearing action can follow its product card in the stream.
		foreach ( $events as $index => $event ) {
			if ( 1 !== preg_match( '/^event: block$/m', $event ) || 1 !== preg_match( '/^data: (.+)$/m', $event, $data ) ) {
				continue;
			}
			$block = json_decode( $data[1], true );
			if ( ! is_array( $block ) ) {
				continue;
			}
			$blocks[ $index ] = $block;
			if ( in_array( $block['type'] ?? '', array( 'compare', 'cards' ), true ) ) {
				$shown = array_merge( $shown, $block['product_ids'] ?? array() );
			}
			if ( 'document' === ( $block['type'] ?? '' ) && preg_match( '/^p(\d+)\.document\.\d+$/D', $block['ref'] ?? '', $target ) ) {
				$document_targets[] = (int) $target[1];
			}
			if ( 'action' === ( $block['type'] ?? '' ) && 'add_to_draft' === ( $block['name'] ?? '' ) ) {
				$args = $block['args'] ?? array();
				$id   = $args['product_id'] ?? null;
				if ( is_int( $id ) && is_array( $args ) && array_key_exists( 'quantity', $args ) ) {
					$count = $args['quantity'];
					// Conflicting or invalid counts cannot authorize a write.
					$quantities[ $id ] = is_int( $count ) && ( $quantities[ $id ] ?? $count ) === $count ? $count : 0;
				}
			}
		}
		$switched = in_array( 'document', array_column( $blocks, 'type' ), true ) && switch_to_locale( 'de' === $locale ? 'de_DE_formal' : 'en_US' );
		try {
			foreach ( $blocks as $index => $block ) {
				if ( 'document' === ( $block['type'] ?? '' ) ) {
					$block = LiveDocuments::present( $block, $manifest, $shown ? $shown : $document_targets, $locale );
				} elseif ( in_array( $block['type'] ?? '', array( 'cards', 'compare' ), true ) ) {
					$owner ??= $this->owner();
					if ( $owner instanceof WP_Error ) {
						continue;
					}
					$dependency_revision ??= Publication::revision( $dependencies );
					$requested             = (array) ( $block['quantities'] ?? array() );
					$block['draft_proofs'] = array();
					$block['quantities']   = array();
					foreach ( (array) ( $block['product_ids'] ?? array() ) as $id ) {
						if ( is_int( $id ) ) {
							$count = $requested[ $id ] ?? $quantities[ $id ] ?? 1;
							if ( isset( $quantities[ $id ] ) && $count !== $quantities[ $id ] ) {
								continue;
							}
							$token = $this->mint(
								array(
									array(
										'product_id' => $id,
										'quantity'   => $count,
									),
								),
								$dependencies,
								$dependency_revision,
								$manifest,
								$owner
							);
							if ( '' !== $token ) {
								$block['draft_proofs'][ (string) $id ] = $token;
								$block['quantities'][ (string) $id ]   = $count;
							}
						}
					}
				} elseif ( 'parts' === ( $block['type'] ?? '' ) && is_array( $block['add']['items'] ?? null ) ) {
					$owner ??= $this->owner();
					if ( $owner instanceof WP_Error ) {
						continue;
					}
					$dependency_revision ??= Publication::revision( $dependencies );
					$block['add']['proof'] = $this->mint( $block['add']['items'], $dependencies, $dependency_revision, $manifest, $owner );
				} else {
					continue;
				}
				$events[ $index ] = "event: block\ndata: " . (string) wp_json_encode( $block );
			}
		} finally {
			if ( $switched ) {
				restore_previous_locale();
			}
		}
		return implode( "\n\n", $events );
	}

	/**
	 * Mint only a list selected from a service-committed card at the current revision.
	 *
	 * @param list<array{product_id:int,quantity:int}> $items Stored complete offer.
	 * @param array<string,mixed>                      $manifest Current Woo generation.
	 */
	public function offer( array $items, array $manifest ): string|WP_Error {
		$owner = $this->owner();
		if ( $owner instanceof WP_Error ) {
			return $owner;
		}
		$guard        = new PublicationGuard( static fn(): array => $manifest );
		$dependencies = $guard->dependencies();
		if ( $dependencies instanceof WP_Error ) {
			return $dependencies;
		}
		$token = $this->mint( $items, $dependencies, Publication::revision( $dependencies ), $manifest, $owner );
		return '' === $token ? self::changed() : $token;
	}

	/**
	 * Verify HMAC, browser/account binding, lifetime and all current dependencies.
	 *
	 * @phpstan-impure Every call observes current identity and source, even within one request.
	 *
	 * @param string $token Signed artifact proof, never editable lines.
	 * @return array<string,mixed>|WP_Error Exact trusted list snapshot.
	 */
	public function verify( string $token ): array|WP_Error {
		$parts = explode( '.', $token );
		if ( 2 !== count( $parts ) || 1 !== preg_match( '/\A[0-9a-f]{64}\z/', $parts[1] ) || ! hash_equals( hash_hmac( 'sha256', 'genie-draft|' . $parts[0], wp_salt( 'nonce' ) ), $parts[1] ) ) {
			return self::changed();
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Authenticated JSON, never executable data.
		$decoded = base64_decode( strtr( $parts[0], '-_', '+/' ), true );
		$data    = false === $decoded ? null : json_decode( $decoded, true );
		$owner   = $this->owner();
		$now     = $this->now();
		if ( $owner instanceof WP_Error || ! is_array( $data ) || 1 !== ( $data['version'] ?? null ) || ! is_string( $data['binding'] ?? null ) || ! hash_equals( $owner, $data['binding'] ) || ! is_int( $data['issued'] ?? null ) || ! is_int( $data['expires'] ?? null ) || $data['issued'] > $now || $data['expires'] <= $now || DAY_IN_SECONDS !== $data['expires'] - $data['issued'] || ! is_array( $data['result'] ?? null ) || array() === DesignProof::items( $data['result'] ) ) {
			return self::changed();
		}
		$result = $data['result'];
		// v2 tokens carry one manifest revision instead of the complete
		// dependency list (88 products + every hosted document made each
		// token ~170 KB, a megabyte per product answer): the fresh
		// dependencies are rebuilt here and compared by that revision, with
		// exactly the any-change-invalidates semantics the embedded list had.
		if ( 2 === ( $result['publication']['v'] ?? null ) ) {
			$guard = new PublicationGuard( is_callable( $this->manifest ) ? $this->manifest : null );
			$fresh = is_callable( $this->dependencies ) ? ( $this->dependencies )() : $guard->dependencies();
			if ( $fresh instanceof WP_Error || ! hash_equals( (string) ( $result['publication']['manifest_revision'] ?? '' ), Publication::revision( $fresh ) ) ) {
				return self::changed();
			}
			$result['publication'] = $fresh;
			return $result;
		}
		try {
			$manifest = is_callable( $this->manifest ) ? ( $this->manifest )() : Publication::manifest();
		} catch ( \RuntimeException $error ) {
			return self::unavailable();
		}
		if ( true !== Publication::validate_manifest( (array) ( $result['publication'] ?? array() ), $manifest )['valid'] ) {
			return self::changed();
		}
		return $result;
	}

	/**
	 * Sign exactly the normalized server artifact; unknown rows are refused.
	 *
	 * @param array<array-key,mixed> $items Service-normalized list.
	 * @param array<string,mixed>    $dependencies Complete turn dependencies.
	 * @param string                 $dependency_revision Revision shared by all proofs in this turn.
	 * @param array<string,mixed>    $manifest Current Woo source.
	 * @param string                 $owner Private identity binding.
	 */
	private function mint( array $items, array $dependencies, string $dependency_revision, array $manifest, string $owner ): string {
		$lines = array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || ! is_int( $item['product_id'] ?? null ) || ! is_int( $item['quantity'] ?? null ) || $item['quantity'] < 1 ) {
				return '';
			}
			$id      = $item['product_id'];
			$product = null;
			foreach ( $manifest['products'] as $candidate ) {
				if ( '' === ( $candidate['engineering_role'] ?? '' ) && ( $id === $candidate['product_id'] || in_array( $id, $candidate['published_locale_ids'], true ) ) ) {
					$product = $candidate;
					break;
				}
			}
			$scope     = is_array( $dependencies['products'] ?? null ) ? $dependencies['products'] : array();
			$permitted = null !== $product && in_array(
				array(
					'product_id'       => $product['product_id'],
					'product_revision' => $product['product_revision'],
				),
				$scope,
				true
			);
			if ( ! $permitted ) {
				return '';
			}
			$lines[] = array(
				'product'  => array(
					'id'    => $id,
					'brand' => (string) ( $product['brand'] ?? '' ),
					'model' => (string) ( $product['model'] ?? $product['title'] ?? '' ),
				),
				'quantity' => $item['quantity'],
			);
		}
		if ( array() === $lines ) {
			return '';
		}
		$result                          = array(
			'kind'        => 'genie',
			'selected'    => array( 'lines' => $lines ),
			'publication' => array(
				'v'                 => 2,
				'manifest_revision' => $dependency_revision,
			),
		);
		$result['selection_fingerprint'] = Publication::revision( $result );
		$now                             = $this->now();
		$data                            = array(
			'version' => 1,
			'issued'  => $now,
			'expires' => $now + DAY_IN_SECONDS,
			'binding' => $owner,
			'result'  => $result,
		);
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- URL-safe authenticated JSON, never executable data.
		$body = rtrim( strtr( base64_encode( (string) wp_json_encode( $data ) ), '+/', '-_' ), '=' );
		return $body . '.' . hash_hmac( 'sha256', 'genie-draft|' . $body, wp_salt( 'nonce' ) );
	}

	/** Current private identity; native admission owns its cookie. */
	private function owner(): string|WP_Error {
		if ( is_callable( $this->binding ) ) {
			return ( $this->binding )();
		}
		$identity = Identity::current();
		return $identity instanceof WP_Error ? $identity : $identity->binding();
	}

	/** Existing receipt lifetime and identity are evaluated with one clock. */
	private function now(): int {
		return is_callable( $this->clock ) ? ( $this->clock )() : time();
	}

	/** Current authority could not be read; it does not prove withdrawal. */
	private static function unavailable(): WP_Error {
		return new WP_Error( 'linker_publication_unavailable', __( 'The current product data could not be checked. Your entries are still here.', 'linker-tools' ), array( 'status' => 503 ) );
	}

	/** Reuse the configured action's stale state without exposing draft facts. */
	public static function changed(): WP_Error {
		return new WP_Error( 'linker_solution_changed', __( 'Genie needs to check this product list again before it can be saved or added.', 'linker-tools' ), array( 'status' => 409 ) );
	}
}

<?php
/**
 * Authenticated HTTP transport to the Genie service.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Genie;

use Linker\Commerce\Protection\Identity;
use WP_Error;

/**
 * Owns the service URL, token headers and upstream HTTP response mapping.
 *
 * Conversation state, publication checks and SSE recording stay in Proxy.
 * This seam keeps the transport contract independently characterizable while
 * preserving the existing callable test double and native WordPress client.
 */
final class GenieTransport {

	/**
	 * Build the transport with the shared token and optional test client.
	 *
	 * @param string|null                                                                                 $token Shared service token.
	 * @param callable( string, array<string, mixed>, array<string, string> ): (string|int|WP_Error)|null $fetch Test HTTP client.
	 */
	public function __construct( private readonly ?string $token, private $fetch = null ) {}

	/** The token supplied to ChatRoutes for the legacy workspace endpoints. */
	public function token(): string {
		return (string) ( $this->token ?? '' );
	}

	/**
	 * The configured service address, or an empty string when the shared token
	 * is missing. The closed state is logged using the existing source name.
	 */
	public function base(): string {
		$base = rtrim( (string) get_option( ServiceEndpoint::OPTION, '' ), '/' );
		if ( '' !== $base && '' === $this->token() ) {
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->error(
					sprintf( 'Genie: %s is not defined in wp-config.php; Genie is closed.', ServiceEndpoint::TOKEN_CONSTANT ),
					array( 'source' => 'linker-genie' )
				);
			}
			return '';
		}
		return $base;
	}

	/**
	 * POST JSON and return the raw SSE body with the existing refusal mapping.
	 *
	 * @param string               $url     Service URL.
	 * @param array<string, mixed> $body    Request body.
	 * @param float                $timeout Remaining HTTP budget in seconds.
	 * @return string|WP_Error
	 */
	public function post( string $url, array $body, float $timeout = ServiceEndpoint::TURN_BUDGET ) {
		if ( is_callable( $this->fetch ) ) {
			$answer = ( $this->fetch )( $url, $body, $this->headers() );
			if ( is_string( $answer ) ) {
				return $answer;
			}
			return new WP_Error( 'linker_genie_upstream', 'Genie did not answer.', array( 'status' => 502 ) );
		}

		$started  = microtime( true );
		$response = wp_remote_post(
			$url,
			array(
				'headers' => array(
					'Content-Type'                => 'application/json',
					'Accept'                      => 'text/event-stream',
					ServiceEndpoint::TOKEN_HEADER => $this->token(),
					'X-Linker-Resource-Subject'   => $this->resource_subject( $body ),
				),
				'body'    => (string) wp_json_encode( $body ),
				'timeout' => $timeout,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 422 === $code && isset( $body['previous_card_quantities'] ) ) {
			$failure = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			$errors  = $failure['detail'] ?? null;
			$left    = floor( $timeout - ( microtime( true ) - $started ) );
			if ( is_array( $errors ) && 1 === count( $errors ) && 'extra_forbidden' === ( $errors[0]['type'] ?? null ) &&
				array( 'body', 'previous_card_quantities' ) === ( $errors[0]['loc'] ?? null ) && $left >= 1 ) {
				unset( $body['previous_card_quantities'] );
				return $this->post( $url, $body, $left );
			}
		}
		if ( in_array( $code, array( 409, 503 ), true ) ) {
			$failure  = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			$expected = 409 === $code ? 'publication_changed' : 'publication_unavailable';
			if ( is_array( $failure ) && isset( $failure['detail'] ) && $failure['detail'] === $expected ) {
				return PublicationDependencies::refused( $code );
			}
		}
		if ( in_array( $code, array( 429, 503 ), true ) ) {
			$failure = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			if ( is_array( $failure ) && ( str_starts_with( (string) ( $failure['code'] ?? '' ), 'provider_budget_' ) || str_starts_with( (string) ( $failure['code'] ?? '' ), 'genie_resource_' ) ) ) {
				return new WP_Error( 'linker_genie_quota', __( 'Genie is temporarily unavailable. Your message is still here. You can send an inquiry to our team.', 'linker-tools' ), array( 'status' => $code ) );
			}
		}
		if ( $code >= 400 ) {
			return new WP_Error( 'linker_genie_upstream', 'Genie did not answer.', array( 'status' => 502 ) );
		}
		return (string) wp_remote_retrieve_body( $response );
	}

	/**
	 * POST JSON and return only the response status code.
	 *
	 * @param string               $url  Service URL.
	 * @param array<string, mixed> $body Request body.
	 */
	public function post_status( string $url, array $body ): int {
		if ( is_callable( $this->fetch ) ) {
			$answer = ( $this->fetch )( $url, $body, $this->headers() );
			if ( is_wp_error( $answer ) ) {
				return 502;
			}
			return is_int( $answer ) ? $answer : 200;
		}
		$response = wp_remote_post(
			$url,
			array(
				'headers' => array(
					'Content-Type'                => 'application/json',
					ServiceEndpoint::TOKEN_HEADER => $this->token(),
				),
				'body'    => (string) wp_json_encode( $body ),
				'timeout' => 60.0,
			)
		);
		if ( is_wp_error( $response ) ) {
			return 502;
		}
		return (int) wp_remote_retrieve_response_code( $response );
	}

	/** Return the token header shared by test and native requests.
	 *
	 * @return array<string, string>
	 */
	private function headers(): array {
		return array( ServiceEndpoint::TOKEN_HEADER => $this->token() );
	}

	/**
	 * Server-selected stable subject for actual service work.
	 *
	 * @param array<string,mixed> $body Native validated turn.
	 */
	private function resource_subject( array $body ): string {
		if ( class_exists( Identity::class ) ) {
			$identity = Identity::current();
			if ( ! is_wp_error( $identity ) ) {
				return '' !== $identity->account ? $identity->account : $identity->browser;
			}
		}
		return hash( 'sha256', 'native-genie-conversation|' . (string) ( $body['conversation_id'] ?? '' ) );
	}
}

<?php
/**
 * Site-owned WeCom application and group robot transports.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Genie;

/** Credentials stay in the environment. No provider response or URL is logged. */
final class WeComClient {
	private const API = 'https://qyapi.weixin.qq.com/cgi-bin/';

	/** Request-local application token, never stored in a WordPress option.
	 *
	 * @var string
	 */
	private string $token = '';

	/** Request-local cache deadline.
	 *
	 * @var int
	 */
	private int $expires = 0;

	/**
	 * An explicit configuration lets tests isolate every HTTP call.
	 *
	 * @param array<string,string>|null $config Test configuration or deployment settings.
	 */
	public function __construct( private readonly ?array $config = null ) {}

	/**
	 * Configuration is specific to this site and this channel.
	 *
	 * @param string $field Setting suffix.
	 */
	private function read( string $field ): string {
		if ( null !== $this->config ) {
			return $this->config[ $field ] ?? '';
		}
		$key = 'LINKER_WECOM_' . $field;
		return trim( defined( $key ) ? (string) constant( $key ) : (string) getenv( $key ) );
	}

	/** An app must name the intended people. Never broadcast customer addresses. */
	public function configured(): bool {
		if ( in_array( strtolower( $this->read( 'MUTE' ) ), array( '1', 'yes', 'true' ), true ) ) {
			return false;
		}
		$hook = $this->read( 'WEBHOOK_URL' );
		if ( '' !== $hook ) {
			return 1 === preg_match( '#\Ahttps://qyapi\.weixin\.qq\.com/cgi-bin/webhook/send\?key=[A-Za-z0-9_-]+\z#', $hook );
		}
		$agent = $this->read( 'AGENT_ID' );
		return '' !== $this->read( 'CORP_ID' ) && '' !== $this->read( 'SECRET' ) && ctype_digit( $agent ) && (int) $agent > 0
			&& 1 === preg_match( '/\A[A-Za-z0-9_.-]+(?:\|[A-Za-z0-9_.-]+)*\z/', $this->read( 'TO_USER' ) );
	}

	/**
	 * Use the card format supported by the selected transport. Retry only a
	 * definite expired/invalid-token response immediately, once.
	 *
	 * @param string $title Order number, language and source.
	 * @param string $description Customer, page and brief.
	 * @param string $url Admin conversation link.
	 */
	public function send( string $title, string $description, string $url ): bool {
		if ( ! $this->configured() ) {
			return false;
		}
		$title       = mb_strcut( $title, 0, 128, 'UTF-8' );
		$description = mb_strcut( $description, 0, 512, 'UTF-8' );
		$hook        = $this->read( 'WEBHOOK_URL' );
		if ( '' !== $hook ) {
			$response = self::post(
				$hook,
				array(
					'msgtype'       => 'template_card',
					'template_card' => array(
						'card_type'      => 'text_notice',
						'main_title'     => array( 'title' => $title ),
						'sub_title_text' => $description,
						'card_action'    => array(
							'type' => 1,
							'url'  => $url,
						),
					),
				)
			);
			return 0 === ( $response['errcode'] ?? null );
		}
		$card = array(
			'touser'                 => $this->read( 'TO_USER' ),
			'msgtype'                => 'textcard',
			'agentid'                => (int) $this->read( 'AGENT_ID' ),
			'enable_duplicate_check' => 1,
			'textcard'               => array(
				'title'       => $title,
				'description' => $description,
				'url'         => $url,
				'btntxt'      => 'Genie',
			),
		);
		for ( $attempt = 0; $attempt < 2; ++$attempt ) {
			$token = $this->access();
			if ( '' === $token ) {
				return false;
			}
			$response = self::post( self::API . 'message/send?access_token=' . rawurlencode( $token ), $card );
			$code     = $response['errcode'] ?? null;
			if ( ! in_array( $code, array( 40014, 42001 ), true ) ) {
				return 0 === $code && empty( $response['invaliduser'] ) && empty( $response['unlicenseduser'] );
			}
			$this->token = '';
		}
		return false;
	}

	/** No credential travels through a redirect. */
	private function access(): string {
		if ( '' !== $this->token && time() < $this->expires ) {
			return $this->token;
		}
		$response = self::decode(
			wp_safe_remote_get(
				self::API . 'gettoken?corpid=' . rawurlencode( $this->read( 'CORP_ID' ) ) . '&corpsecret=' . rawurlencode( $this->read( 'SECRET' ) ),
				array(
					'timeout'     => 5,
					'redirection' => 0,
				)
			)
		);
		if ( 0 !== ( $response['errcode'] ?? null ) || ! is_string( $response['access_token'] ?? null ) ) {
			return '';
		}
		$this->token   = $response['access_token'];
		$this->expires = time() + max( 0, (int) ( $response['expires_in'] ?? 0 ) - 300 );
		return $this->token;
	}

	/**
	 * Provider POST limited to the fixed application API or verified webhook.
	 *
	 * @param string              $url Provider endpoint.
	 * @param array<string,mixed> $card Escaped notification fields.
	 * @return array<string,mixed>
	 */
	private static function post( string $url, array $card ): array {
		return self::decode(
			wp_safe_remote_post(
				$url,
				array(
					'headers'     => array( 'Content-Type' => 'application/json; charset=utf-8' ),
					'timeout'     => 5,
					'redirection' => 0,
					'body'        => (string) wp_json_encode( $card ),
				)
			)
		);
	}

	/**
	 * A transport failure never becomes a positive acknowledgement.
	 *
	 * @param array<string,mixed>|\WP_Error $response Private HTTP result.
	 * @return array<string,mixed>
	 */
	private static function decode( array|\WP_Error $response ): array {
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return array();
		}
		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
		return is_array( $decoded ) ? $decoded : array();
	}
}

<?php
/**
 * Same-origin stream on the existing private Genie transport.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Genie;

/** Relay only a successful event stream. No incoming or upstream headers are copied. */
final class ChatStream {
	/**
	 * The endpoint creates this response only after all checks have passed.
	 *
	 * @param string                     $base Configured private service address.
	 * @param string                     $origin Site origin.
	 * @param string                     $token Service credential.
	 * @param string                     $cap Signed browser capability.
	 * @param string                     $body Canonical request JSON.
	 * @param list<array<string,string>> $opening Verified public link from this request.
	 */
	public function __construct(
		private readonly string $base,
		private readonly string $origin,
		private readonly string $token,
		private readonly string $cap,
		private readonly string $body,
		private readonly array $opening = array()
	) {}

	/**
	 * Only standalone brand requests have no other product dependencies.
	 *
	 * @param array<string,mixed> $context Trusted snapshot of the current turn.
	 */
	private static function standalone( array $context ): bool {
		return ! empty( $context['brand_products'] ) && ! empty( $context['brand_query'] ) &&
			empty( $context['messages'] ) && empty( $context['readings'] ) && empty( $context['draft'] ) &&
			empty( $context['planning_context'] ) && empty( $context['page_context']['product_id'] ) &&
			empty( $context['page_context']['solution_id'] ) && empty( $context['page_context']['draft_ids'] );
	}

	/**
	 * The bare-brand tool is run here, in Woo, before the private hop. Deliver
	 * its live public product link immediately. Leave specifications, prices,
	 * the rest of the sentence, tool cards and the commit to the service.
	 *
	 * @param array<string,mixed> $body Projected request with native context.
	 * @param int                 $conversation Signed conversation ID.
	 * @param string              $origin Current storefront origin.
	 * @return list<array<string,string>>
	 */
	public static function opening( array $body, int $conversation, string $origin ): array {
		$context = $body['server_context'];
		$rows    = $context['brand_products']['qualified'] ?? array();
		if ( ! self::standalone( $context ) || count( $rows ) < 2 ||
			! preg_match( '/\A[a-zA-Z0-9_.:-]{1,128}\z/', $body['messages'][0]['id'] ) ||
			! preg_match( '/\A[a-z0-9-]+\z/', $context['brand_query'] ) ) {
			return array();
		}
		$row   = $rows[0];
		$model = $row['model'] ?? '';
		$url   = $row['url'] ?? '';
		if ( empty( $row['title'] ) || ! preg_match( '/\A[a-zA-Z0-9][a-zA-Z0-9 ._+\/-]{0,79}\z/', $model ) ||
			! str_starts_with( $url, $origin . '/' ) ||
			! preg_match( '~\A/(?:de/produkt|product)/[a-z0-9-]+/\z~', substr( $url, strlen( $origin ) ) ) ||
			! in_array( $row['product_id'], array_column( $context['publication']['products'], 'product_id' ), true ) ) {
			return array();
		}
		// Same stable message ID as the native adapter. No browser-supplied
		// transcript, URL, title or amount is accepted as an answer.
		$id   = 'genie-' . substr( hash( 'sha256', $conversation . ':' . $body['messages'][0]['id'] ), 0, 32 );
		$lead = 'de' === $body['locale'] ? 'Sehen Sie sich zuerst ' : 'Start with ';
		return array(
			array(
				'type'      => 'start',
				'messageId' => $id,
			),
			array( 'type' => 'start-step' ),
			array(
				'type' => 'text-start',
				'id'   => '0',
			),
			array(
				'type'  => 'text-delta',
				'id'    => '0',
				'delta' => $lead . '[' . $model . '](' . $url . ')',
			),
		);
	}

	/**
	 * Consume only a matching SDK opening, even if split across cURL writes.
	 * Stop on a conflicting identity or product. After the first link the
	 * upstream frames flow through verbatim, including tool and commit IDs.
	 *
	 * @param list<array<string,string>> $opening Product link already delivered.
	 * @param callable(string):bool      $write Stream writer.
	 * @return \Closure(string):bool
	 */
	public static function continuation( array $opening, callable $write ): \Closure {
		$pending = '';
		return static function ( string $bytes ) use ( &$opening, &$pending, $write ): bool {
			if ( ! $opening ) {
				return $write( $bytes );
			}
			$pending .= $bytes;
			while ( $opening ) {
				if ( ! preg_match( '/\r?\n\r?\n/', $pending, $match, PREG_OFFSET_CAPTURE ) ) {
					return strlen( $pending ) < 8192;
				}
				list( $separator, $end ) = $match[0];
				$line                    = substr( $pending, 0, $end );
				$pending                 = substr( $pending, $end + strlen( $separator ) );
				if ( ! str_starts_with( $line, 'data:' ) ) {
					return false;
				}
				$frame    = json_decode( substr( $line, 5 ), true, 8 );
				$expected = array_shift( $opening );
				foreach ( $expected as $key => $value ) {
					if ( 'delta' !== $key && ( $frame[ $key ] ?? null ) !== $value ) {
						return false;
					}
				}
				if ( isset( $expected['delta'] ) ) {
					if ( ! is_string( $frame['delta'] ?? null ) || ! str_starts_with( $frame['delta'], $expected['delta'] ) ) {
						return false;
					}
					$frame['delta'] = substr( $frame['delta'], strlen( $expected['delta'] ) );
					if ( '' !== $frame['delta'] && ! $write( 'data: ' . wp_json_encode( $frame, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n\n" ) ) {
						return false;
					}
				}
			}
			$rest    = $pending;
			$pending = '';
			return '' === $rest || $write( $rest );
		};
	}

	/**
	 * Project the browser input onto the latest question. No user-controlled field
	 * can set the private history, page facts or authorization.
	 *
	 * @param array<string,mixed> $input Browser request.
	 * @param array<string,mixed> $context Trusted server context.
	 * @param string              $locale Ticket language.
	 * @return array<string,mixed>|null
	 */
	public static function payload( array $input, array $context, string $locale ): ?array {
		$messages = $input['messages'] ?? null;
		if ( ! is_array( $messages ) || ! array_is_list( $messages ) || array() === $messages ) {
			return null;
		}
		$question = end( $messages );
		if ( 'user' !== ( $question['role'] ?? null ) || ! is_string( $question['id'] ?? null ) || ! is_array( $question['parts'] ?? null ) ) {
			return null;
		}
		foreach ( $question['parts'] as $part ) {
			if ( ! in_array( $part['type'] ?? '', array( 'text', 'file' ), true ) ) {
				return null;
			}
		}
		// All other requests keep full document and product scope, including
		// follow-ups, product pages, saved projects and Woo drafts.
		if ( self::standalone( $context ) ) {
			$context['publication'] = ChatCatalog::scope( $context['publication'], $context['brand_products'] );
		}
		return array(
			'id'             => is_string( $input['id'] ?? null ) ? $input['id'] : $question['id'],
			'trigger'        => 'submit-message',
			'messages'       => array( array_intersect_key( $question, array_flip( array( 'id', 'role', 'parts' ) ) ) ),
			'locale'         => $locale,
			'page_context'   => $context['page_context'],
			'server_context' => $context,
		);
	}

	/**
	 * Match the site's MU certificate pin for an IP service. Plain HTTP is
	 * restricted to a loopback development server.
	 *
	 * @param string $base Server-owned service option.
	 */
	public static function target( string $base ): bool {
		$parts = wp_parse_url( $base );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) {
			return false;
		}
		$host = trim( $parts['host'], '[]' );
		if ( 'http' === ( $parts['scheme'] ?? '' ) ) {
			return in_array( $host, array( '127.0.0.1', '::1', 'localhost' ), true );
		}
		return 'https' === ( $parts['scheme'] ?? '' ) && ( ! filter_var( $host, FILTER_VALIDATE_IP ) || '' !== self::certificate() );
	}

	/** Resolve the same trust anchor as mu-plugins/linker-engine-pin.php. */
	private static function certificate(): string {
		$pem = defined( 'WPMU_PLUGIN_DIR' ) ? WPMU_PLUGIN_DIR . '/linker-engine-ca.pem' : '';
		return '' !== $pem && is_readable( $pem ) ? $pem : '';
	}

	/** Recheck after cURL may have emitted and flushed a body.
	 *
	 * @phpstan-impure
	 */
	private static function sent(): bool {
		return headers_sent();
	}

	/** Output only the service's SSE body, without the REST JSON envelope. */
	public function output(): void {
		if ( self::sent() ) {
			return;
		}
		// No page cache, host compression or inherited output can delay/corrupt SSE.
		ini_set( 'zlib.output_compression', '0' ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Per-response streaming, no global configuration change.
		while ( ob_get_level() > 0 && ( ob_get_status()['flags'] & PHP_OUTPUT_HANDLER_REMOVABLE ) ) {
			if ( ! ob_end_clean() ) {
				break;
			}
		}
		header_remove( 'Content-Length' );
		header_remove( 'Access-Control-Allow-Origin' );
		header_remove( 'Access-Control-Allow-Credentials' );
		header( 'Content-Type: text/event-stream; charset=utf-8' );
		header( 'Cache-Control: private, no-store, no-transform, max-age=0' );
		header( 'X-LiteSpeed-Cache-Control: no-cache' );
		header( 'X-Accel-Buffering: no' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'x-vercel-ai-ui-message-stream: v1' );
		$write = static function ( string $bytes ): bool {
			if ( connection_aborted() ) {
				return false;
			}
			echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Authenticated SSE framing cannot be HTML-escaped.
			flush();
			return ! connection_aborted();
		};
		if ( $this->opening ) {
			$prefix = '';
			foreach ( $this->opening as $part ) {
				$prefix .= 'data: ' . wp_json_encode( $part, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n\n";
			}
			if ( ! $write( $prefix ) ) {
				return;
			}
		}
		$status = $this->transfer( self::continuation( $this->opening, $write ) );
		if ( 200 !== $status && ! connection_aborted() ) {
			if ( ! self::sent() ) {
				status_header( $status );
			}
			echo "data: {\"type\":\"error\",\"errorText\":\"genie_stream_failed\"}\n\ndata: [DONE]\n\n";
			flush();
		}
	}

	/**
	 * Deliver each cURL chunk immediately. Refuse redirects, wrong content types,
	 * upstream error pages and any untrusted IP certificate.
	 *
	 * @param callable(string):bool $write Returns false as soon as the reader disconnects.
	 */
	public function transfer( callable $write ): int {
		if ( ! self::target( $this->base ) || ! function_exists( 'curl_init' ) ) {
			return 503;
		}
		// phpcs:disable WordPress.WP.AlternativeFunctions -- WP HTTP buffers responses and cannot forward incremental SSE chunks.
		$curl = curl_init( $this->base . '/api/genie/chat' );
		if ( false === $curl ) {
			return 503;
		}
		$seen    = false;
		$options = array(
			CURLOPT_POST             => true,
			CURLOPT_POSTFIELDS       => $this->body,
			CURLOPT_FOLLOWLOCATION   => false,
			CURLOPT_SSL_VERIFYPEER   => true,
			CURLOPT_SSL_VERIFYHOST   => 2,
			CURLOPT_CONNECTTIMEOUT   => 5,
			CURLOPT_TIMEOUT          => ServiceEndpoint::TURN_BUDGET,
			CURLOPT_HTTPHEADER       => array(
				'Expect:',
				'Accept: text/event-stream',
				'Accept-Encoding: identity',
				'Content-Type: application/json',
				'Origin: ' . $this->origin,
				ChatCapability::HEADER . ': ' . $this->cap,
				ServiceEndpoint::TOKEN_HEADER . ': ' . $this->token,
			),
			CURLOPT_NOPROGRESS       => false,
			CURLOPT_XFERINFOFUNCTION => static fn(): int => connection_aborted(),
			CURLOPT_WRITEFUNCTION    => static function ( \CurlHandle $handle, string $bytes ) use ( $write, &$seen ): int {
				if ( 200 !== curl_getinfo( $handle, CURLINFO_RESPONSE_CODE ) || ! preg_match( '#^text/event-stream(?:;|$)#i', (string) curl_getinfo( $handle, CURLINFO_CONTENT_TYPE ) ) ) {
					return 0;
				}
				$seen = true;
				return $write( $bytes ) ? strlen( $bytes ) : 0;
			},
		);
		$host    = trim( (string) wp_parse_url( $this->base, PHP_URL_HOST ), '[]' );
		if ( str_starts_with( $this->base, 'https://' ) && filter_var( $host, FILTER_VALIDATE_IP ) ) {
			$pin = self::certificate();
			if ( '' === $pin ) {
				return 503;
			}
			$options[ CURLOPT_CAINFO ] = $pin;
		}
		$ok   = curl_setopt_array( $curl, $options ) && curl_exec( $curl );
		$code = (int) curl_getinfo( $curl, CURLINFO_RESPONSE_CODE );
		// phpcs:enable
		if ( ! $ok || ! $seen ) {
			return in_array( $code, array( 400, 403, 409, 413, 422, 429, 503 ), true ) ? $code : 502;
		}
		return 200;
	}
}

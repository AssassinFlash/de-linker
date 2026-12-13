<?php
/**
 * Service addresses, request limits and refusals shared by Genie routes.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Genie;

use Linker\Commerce\Contact\SelectionContext;
use WP_Error;

/** Service addresses, request limits and refusals shared by Genie routes. */
final class ServiceEndpoint {

	public const THREAD_ROUTE        = '/genie/conversation';
	public const NAMESPACE           = 'linker-ai/v1';
	public const OPTION              = 'linker_genie_url';
	public const CONVERSATIONS_ROUTE = '/genie/conversations';
	public const TOKEN_HEADER        = 'X-Linker-Service-Token';
	public const TOKEN_CONSTANT      = 'LINKER_GENIE_SERVICE_TOKEN';
	public const TURN_BUDGET         = 90;

	/**
	 * Keep only the canonical site path. Discard credentials, queries and fragments.
	 *
	 * @param mixed $url Customer page.
	 */
	public static function page_url( mixed $url ): string {
		if ( ! is_string( $url ) || strlen( $url ) > 2048 || preg_match( '/[\x00-\x20\\\\]/', $url ) || ! SelectionContext::same_origin( $url ) ) {
			return '';
		}
		return esc_url_raw( (string) preg_replace( '/[?#].*$/', '', $url ) );
	}

	/**
	 * Keep refusal codes independent of the identifier supplied.
	 *
	 * @param int $status HTTP status.
	 */
	public static function error( int $status ): WP_Error {
		return new WP_Error( 'linker_genie_chat_' . $status, 'Genie request unavailable.', array( 'status' => $status ) );
	}
}

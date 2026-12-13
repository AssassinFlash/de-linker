<?php
/**
 * Typed registration mail fields, shared by capacity measurement and handoff.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Registration;

use Linker\Commerce\Mail\LocaleSwitch;
use Linker\Commerce\Mail\Message;

/** Preserve the original rendered body and resolve only its two typed slots. */
final class RegistrationLayout {

	/**
	 * Capture the team's preview with the account link and VAT status still open.
	 *
	 * @param array<string,mixed>  $plan   Original native message.
	 * @param array<string,string> $tokens Single-use markers.
	 * @return array<string,mixed>|null Frozen plan or invalid template.
	 */
	public static function freeze_team( array $plan, array $tokens ): ?array {
		$body = $plan['message']['body'];
		if ( ! self::typed_holes( $body, $tokens ) ) {
			return null;
		}
		$outside = $plan['message'];
		unset( $outside['body'] );
		$positions = array();
		foreach ( $tokens as $field => $token ) {
			if ( 1 !== substr_count( $body, $token ) || str_contains( (string) wp_json_encode( $outside ), $token ) ) {
				return null;
			}
			$position = strpos( $body, $token );
			if ( false === $position || ( 'account_url' === $field && 'href="' !== substr( $body, $position - 6, 6 ) ) || ( 'vat' === $field && ( '>' !== substr( $body, $position - 1, 1 ) || '<' !== substr( $body, $position + strlen( $token ), 1 ) ) ) ) {
				return null;
			}
			$positions[ $position ] = array(
				'field'  => $field,
				'length' => strlen( $token ),
			);
		}
		ksort( $positions );
		$plan['parts'] = array();
		$offset        = 0;
		foreach ( $positions as $position => $hole ) {
			$plan['parts'][] = array( 'text' => substr( $body, $offset, $position - $offset ) );
			$plan['parts'][] = array( 'field' => $hole['field'] );
			$offset          = $position + $hole['length'];
		}
		$plan['parts'][] = array( 'text' => substr( $body, $offset ) );
		// Tokens are discarded now. Only typed structural holes survive in storage.
		$plan['message']['body'] = '';
		$switch                  = new LocaleSwitch();
		$switch->to( LocaleSwitch::site_default() );
		try {
			foreach ( array( '', VatVerdict::VALID, VatVerdict::INVALID, VatVerdict::UNVERIFIED, VatVerdict::NONE ) as $status ) {
				$plan['vat_labels'][ $status ] = esc_html( VatVerdict::label( $status ) );
			}
		} finally {
			$switch->back();
		}
		return $plan;
	}

	/**
	 * The native template must preserve a real anchor href and VAT table text.
	 *
	 * @param string               $body   Native final HTML, after all filters.
	 * @param array<string,string> $tokens Private preview markers.
	 */
	private static function typed_holes( string $body, array $tokens ): bool {
		$previous = libxml_use_internal_errors( true );
		try {
			$document = new \DOMDocument();
			if ( ! $document->loadHTML( '<?xml encoding="utf-8" ?>' . $body, LIBXML_NONET ) ) {
				return false;
			}
			$xpath = new \DOMXPath( $document );
			$url   = $xpath->query( '//a[@href="' . $tokens['account_url'] . '"]' );
			$vat   = $xpath->query( '//td[text()="' . $tokens['vat'] . '"]' );
			return false !== $url && 1 === $url->length && false !== $vat && 1 === $vat->length;
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors( $previous );
		}
	}

	/**
	 * Complete JSON is checked after structural assembly, including headers/routing.
	 *
	 * @param array<string,mixed> $plan Frozen native message.
	 * @param int                 $id   Native ID.
	 * @param string              $vat  Native VAT status.
	 */
	public static function build( array $plan, int $id, string $vat ): ?Message {
		if ( $id < 1 || ! is_array( $plan['message'] ?? null ) || ! is_array( $plan['parts'] ?? null ) ) {
			return null;
		}
		$body = '';
		foreach ( $plan['parts'] as $part ) {
			if ( isset( $part['text'] ) && is_string( $part['text'] ) ) {
				$body .= $part['text'];
			} elseif ( 'account_url' === ( $part['field'] ?? '' ) ) {
				$body .= esc_url( add_query_arg( 'focus', $id, $plan['account_url'] ) );
			} elseif ( 'vat' === ( $part['field'] ?? '' ) ) {
				$body .= $plan['vat_labels'][ $vat ] ?? $plan['vat_labels'][''] ?? '';
			} else {
				return null;
			}
		}
		$data                          = $plan['message'];
		$data['body']                  = $body;
		$data['origin']['account']     = $id;
		$data['origin']['reservation'] = '' !== $plan['reservation'] ? $plan['reservation'] : str_repeat( 'f', 64 );
		return Message::from_array( $data );
	}
}

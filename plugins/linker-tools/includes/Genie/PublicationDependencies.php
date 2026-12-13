<?php
/**
 * Resolve catalogue dependencies independently of the stream and draft writers.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Genie;

use Linker\Commerce\Products\Publication;
use WP_Error;

/** Resolve catalogue dependencies independently of the stream and draft writers. */
final class PublicationDependencies {

	/**
	 * Every current candidate/evidence dependency, never a browser-supplied list.
	 *
	 * @param callable():array<string,mixed>|null $read Optional catalogue reader.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function read( ?callable $read = null ): array|WP_Error {
		if ( ! class_exists( Publication::class ) ) {
			return self::refused( 503 );
		}
		try {
			$manifest = is_callable( $read ) ? ( $read )() : Publication::catalog();
		} catch ( \RuntimeException $error ) {
			return self::refused( 503 );
		}
		$products  = array();
		$documents = array();
		foreach ( $manifest['products'] as $product ) {
			$products[] = array(
				'product_id'       => $product['product_id'],
				'product_revision' => $product['product_revision'],
			);
		}
		foreach ( $manifest['documents'] as $document ) {
			foreach ( $document['product_ids'] as $product_id ) {
				$documents[] = array(
					'document_id'       => $document['document_id'],
					'document_revision' => $document['document_revision'],
					'product_id'        => $product_id,
				);
			}
		}
		return array(
			'products'               => $products,
			'documents'              => $documents,
			'compatibility_revision' => $manifest['compatibility_revision'],
		);
	}

	/** A typed refusal; the shell preserves the message and names the actual reason.
	 *
	 * @param int $status Revocation or unavailable authority.
	 */
	public static function refused( int $status = 409 ): WP_Error {
		return new WP_Error( 503 === $status ? 'linker_genie_publication_unavailable' : 'linker_genie_publication_changed', 503 === $status ? __( 'Genie is temporarily unavailable. Your message is still here. You can send an inquiry to our team.', 'linker-tools' ) : __( 'The product information changed while Genie was answering. Your message is still here.', 'linker-tools' ), array( 'status' => $status ) );
	}
}

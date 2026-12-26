<?php
/**
 * Signed product-card actions for the current Genie conversation.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Genie;

use Linker\Commerce\Contact\SessionEndpoint;
use Linker\Commerce\Presentation\PageUrls;
use Linker\Commerce\Products\Publication;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/** Resolve an offer from its committed card for both draft and account actions. */
final class ChatOffer {
	/**
	 * Share conversation membership, stored cards and the native cart.
	 *
	 * @param Conversations $conversations Browser and account owners.
	 * @param Thread        $thread Committed messages.
	 * @param PageContext   $pages Current draft reader.
	 * @param DraftActions  $actions Existing signed writers.
	 */
	public function __construct(
		private readonly Conversations $conversations,
		private readonly Thread $thread,
		private readonly PageContext $pages,
		private readonly DraftActions $actions = new DraftActions()
	) {}

	/**
	 * Run before the resource ledger can admit or replay a save.
	 *
	 * @param WP_REST_Request $request Committed card reference.
	 */
	public function permission( WP_REST_Request $request ): bool|WP_Error {
		$allowed = $this->actions->permission( $request );
		if ( $allowed instanceof WP_Error ) {
			return $allowed;
		}
		$id      = $request->get_param( 'conversation_id' );
		$tool    = $request->get_param( 'tool_call_id' );
		$product = $request->get_param( 'product_id' ) ?? 0;
		if ( ! SessionEndpoint::same_origin( $request ) || ! is_int( $id ) || $id < 1 || ! is_string( $tool ) || '' === $tool || ! is_int( $product ) || $product < 0
			|| null !== $request->get_param( 'proof' ) || null !== $request->get_param( 'items' ) || ! $this->conversations->may_use( $id ) ) {
			return ServiceEndpoint::error( 403 );
		}
		return true;
	}

	/**
	 * Issue a private proof from the full current offer, without modifying the retry input.
	 *
	 * @param WP_REST_Request $request Authorized card reference.
	 */
	private function signed( WP_REST_Request $request ): WP_REST_Request|WP_Error {
		$id      = $request->get_param( 'conversation_id' );
		$tool    = $request->get_param( 'tool_call_id' );
		$product = $request->get_param( 'product_id' ) ?? 0;
		try {
			$manifest = Publication::catalog();
		} catch ( \RuntimeException $error ) {
			return PublicationDependencies::refused( 503 );
		}
		$items = $this->thread->draft_items( $id, $tool, $product, $manifest['source_revision'] );
		if ( array() === $items ) {
			return DraftProof::changed();
		}
		$proof = ( new DraftProof() )->offer( $items, $manifest );
		if ( $proof instanceof WP_Error ) {
			return $proof;
		}
		$signed = clone $request;
		$signed->set_param( 'proof', $proof );
		return $signed;
	}

	/**
	 * Add all offered quantities and report the actual cart.
	 *
	 * @param WP_REST_Request $request Authorized card reference.
	 */
	public function draft( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$signed = $this->signed( $request );
		if ( $signed instanceof WP_Error ) {
			return $signed;
		}
		$reply = $this->actions->draft( $signed );
		if ( $reply instanceof WP_REST_Response ) {
			$lines = self::names( $this->pages->draft_lines(), 'de' === $request->get_param( 'lang' ) ? 'de' : 'en' );
			$reply->set_data( array( 'items' => array_map( static fn( array $line ): array => array( 'id' => $line['product_id'] ) + $line, $lines ) ) );
		}
		return $reply;
	}

	/**
	 * Save without adding anything to the cart. Keep the buyer's language and card anchor.
	 *
	 * @param WP_REST_Request $request Authorized card reference.
	 */
	public function save( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$signed = $this->signed( $request );
		if ( $signed instanceof WP_Error ) {
			return $signed;
		}
		$reply = $this->actions->save( $signed );
		if ( $reply instanceof WP_REST_Response ) {
			$language = 'de' === $request->get_param( 'lang' ) ? 'de' : 'en';
			$account  = PageUrls::twin( (int) get_option( 'woocommerce_myaccount_page_id' ), $language );
			$url      = $account ? get_permalink( $account ) : false;
			if ( $url ) {
				$data        = $reply->get_data();
				$data['url'] = wc_get_endpoint_url( 'saved-solutions', '', $url ) . ( $data['id'] > 0 ? '#linker-solution-' . $data['id'] : '' );
				$reply->set_data( $data );
			}
		}
		return $reply;
	}

	/**
	 * Resolve a read-only draft summary in Woo, separate from a write proof.
	 *
	 * @param list<array{product_id:int,quantity:int}> $lines Canonical draft.
	 * @param string                                   $locale Language of the active Genie surface.
	 * @return list<array{product_id:int,quantity:int,name:string,sku:string}>
	 */
	public static function names( array $lines, string $locale = 'en' ): array {
		$out = array();
		foreach ( $lines as $line ) {
			$product = wc_get_product( $line['product_id'] );
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}
			// PageContext groups quantities by English ID. Only the visible label changes.
			$name = $product->get_name();
			if ( 'de' === $locale ) {
				$id   = PageUrls::twin( $line['product_id'], $locale );
				$twin = $id > 0 ? wc_get_product( $id ) : false;
				if ( $twin instanceof \WC_Product && 'publish' === $twin->get_status() && '' !== trim( $twin->get_name() ) ) {
					$name = $twin->get_name();
				}
			}
			$out[] = $line + array(
				'name' => (string) $name,
				'sku'  => (string) $product->get_sku(),
			);
		}
		return $out;
	}
}

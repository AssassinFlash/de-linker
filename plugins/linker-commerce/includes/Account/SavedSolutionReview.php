<?php
/**
 * Account guidance for a page of saved solutions.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Account;

use Linker\Commerce\Products\Publication;

/** Retain the buyer's recorded labels. The draft write still checks the complete proof. */
final class SavedSolutionReview {
	/**
	 * Check all restorable lists in one fresh product read. Never look up a
	 * replacement name, link or price for a recorded product.
	 *
	 * @param \WP_Post[]     $solutions Saved records on this account page.
	 * @param SavedSolutions $saved     Historical store.
	 * @return array<int,array{solution:\WP_Post,items:list<array{product_id:int,quantity:int,label:string}>,legacy:bool,can_add:bool}>
	 */
	public static function for_customer( array $solutions, SavedSolutions $saved ): array {
		$rows     = array();
		$proofs   = array();
		$identity = false;
		$owner    = get_current_user_id();
		foreach ( $solutions as $solution ) {
			if ( $owner <= 0 || $owner !== (int) $solution->post_author ) {
				continue;
			}
			$id          = $solution->ID;
			$snapshot    = $saved->snapshot( $id );
			$items       = $saved->historical_items( $id );
			$can_add     = 'genie' === ( $snapshot['kind'] ?? '' ) && array() !== $items && DesignProof::can_revalidate( $snapshot );
			$rows[ $id ] = array(
				'solution' => $solution,
				'items'    => $items,
				'legacy'   => null === $snapshot,
				'can_add'  => $can_add,
			);
			$proof       = $snapshot['publication'] ?? null;
			if ( $can_add && is_array( $proof ) ) {
				$proofs[ $id ] = $proof;
				$identity      = $identity || array_key_exists( 'model_identity_revision', $proof );
			}
		}
		if ( array() === $proofs ) {
			return $rows;
		}
		try {
			$catalog = $identity ? Publication::manifest() : Publication::catalog();
		} catch ( \RuntimeException $error ) {
			// Keep the action available for a fresh check if the catalogue is temporarily offline.
			return $rows;
		}
		foreach ( $rows as $id => $row ) {
			if ( ! isset( $proofs[ $id ] ) ) {
				continue;
			}
			$result = Publication::validate_manifest( $proofs[ $id ], $catalog );
			if ( $result['valid'] ) {
				continue;
			}
			$rows[ $id ]['can_add'] = false;
			$withdrawn              = array();
			foreach ( $result['invalid'] as $issue ) {
				if ( 'products' === $issue['kind'] && 'unavailable' === $issue['reason'] ) {
					$withdrawn[ $issue['id'] ] = true;
				}
			}
			$items = array();
			foreach ( $row['items'] as $item ) {
				if ( isset( $withdrawn[ $item['product_id'] ] ) ) {
					$item['label'] .= ' · ' . __( 'Unavailable product', 'linker-commerce' );
				}
				$items[] = $item;
			}
			$rows[ $id ]['items'] = $items;
		}
		return $rows;
	}
}

<?php
/**
 * Frozen project references and reviewed notes stored on a native Woo inquiry.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Planning;

use Linker\Commerce\Products\Publication;
use WC_Order;
use WC_Order_Item_Product;

/** The same compact references back order displays, downloads and project deletion checks. */
final class OrderProjects {
	public const META         = '_linker_planning_projects';
	public const PROJECT_META = '_linker_preliminary_project';
	public const NOTES_META   = '_linker_planning_notes';

	/** Matches Submission::MAX_MESSAGE. */
	public const MAX_NOTE_LENGTH = 5000;
	/** HPOS orders_meta.meta_value is TEXT. */
	private const MAX_META_BYTES = 65535;

	/**
	 * Freeze only linked lines and explicitly included report-only attachments.
	 *
	 * @param WC_Order                          $order Native order before its first save.
	 * @param array<string,array<string,mixed>> $notes Included project notes.
	 * @throws \RuntimeException A required handoff cannot be resolved.
	 */
	public static function capture( WC_Order $order, array $notes ): void {
		$stored = (array) WC()->session->get( DraftContents::CONTEXTS, array() );
		$groups = array();
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$id = $item->get_meta( DraftContents::LINE_META );
			if ( '' === $id ) {
				continue;
			}
			if ( ! is_string( $id ) || ( ! isset( $groups[ $id ] ) && ! Handoff::native_context_valid( $stored[ $id ] ?? null, $id ) ) ) {
				throw new \RuntimeException( 'planning_inquiry_context_unavailable' );
			}
			$product                   = Publication::canonical_id( $item->get_product_id() );
			$groups[ $id ][ $product ] = ( $groups[ $id ][ $product ] ?? 0 ) + $item->get_quantity();
		}
		$contexts = array();
		foreach ( $groups as $id => $actual ) {
			$handoff = $stored[ $id ];
			$planned = array();
			foreach ( $handoff['snapshot']['items'] as $item ) {
				$planned[ $item['product_id'] ] = ( $planned[ $item['product_id'] ] ?? 0 ) + $item['quantity'];
			}
			$contexts[ $id ] = array(
				'reference'          => self::reference( $handoff ),
				'included_items'     => $actual,
				'quantities_changed' => Publication::revision( $planned ) !== Publication::revision( $actual ),
			);
		}
		foreach ( array_intersect_key( DraftContents::reports( $stored ), $notes ) as $id => $handoff ) {
			$contexts[ $id ] = array(
				'reference'          => self::reference( $handoff ),
				'included_items'     => array(),
				'quantities_changed' => false,
			);
		}
		self::save( $order, self::META, $contexts );
		self::save( $order, self::NOTES_META, array_filter( $notes, static fn ( array $note ): bool => '' !== $note['text'] ) );
	}

	/**
	 * HPOS requires bounded TEXT and classic storage must avoid array slashing.
	 *
	 * @param WC_Order                          $order Inquiry.
	 * @param string                            $key Metadata key.
	 * @param array<string,array<string,mixed>> $entries Compact entries.
	 * @throws \RuntimeException A frozen record cannot be encoded.
	 */
	private static function save( WC_Order $order, string $key, array $entries ): void {
		if ( array() === $entries ) {
			return;
		}
		$encoded = wp_json_encode( $entries, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( ! is_string( $encoded ) || strlen( $encoded ) > self::MAX_META_BYTES ) {
			throw new \RuntimeException( 'planning_inquiry_context_unavailable' );
		}
		$order->update_meta_data( $key, $encoded );
	}

	/**
	 * Native orders retain an immutable pointer and commercial quantities, not
	 * another report/product registry. Private reads resolve and match it again.
	 *
	 * @param array<string,mixed> $handoff Verified full planner handoff.
	 * @return array<string,mixed>
	 */
	public static function reference( array $handoff ): array {
		$snapshot  = $handoff['snapshot'];
		$reference = array(
			'schema_version'  => 1,
			'kind'            => 'planning_inquiry_reference_v1',
			'handoff_id'      => $handoff['id'],
			'snapshot_sha256' => $handoff['snapshot_sha256'],
		);
		foreach ( array( 'project_id', 'title', 'revision', 'input_sha256', 'report_run_id', 'report_source_sha256', 'report_sha256', 'pdf', 'items' ) as $field ) {
			$reference[ $field ] = $snapshot[ $field ];
		}
		if ( Handoff::report_only( $snapshot ) ) {
			$reference['report_only'] = true;
		}
		$reference['reference_sha256'] = Publication::revision( $reference );
		return $reference;
	}

	/**
	 * Historical inquiry context is independent of subsequent publication changes.
	 *
	 * @param WC_Order $order Authorised native inquiry.
	 * @return array<string,array<string,mixed>>
	 */
	public static function stored( WC_Order $order ): array {
		$raw    = $order->get_meta( self::META );
		$raw    = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		$result = array();
		if ( is_array( $raw ) ) {
			foreach ( $raw as $id => $entry ) {
				if ( ! is_string( $id ) || ! is_array( $entry ) ) {
					continue;
				}
				if ( ! array_key_exists( 'reference', $entry ) && Handoff::native_context_valid( $entry['handoff'] ?? null, $id ) ) {
					$snapshot = $entry['handoff']['snapshot'];
					if ( ! isset( $snapshot['title'], $snapshot['input_sha256'], $snapshot['report_source_sha256'], $snapshot['report_sha256'], $snapshot['pdf'], $snapshot['items'] ) ) {
						continue;
					}
					$entry['reference'] = self::reference( $entry['handoff'] );
					unset( $entry['handoff'] );
				}
				if ( self::valid_reference( $entry['reference'] ?? null, $id ) ) {
					$result[ $id ] = $entry;
				}
			}
		}
		return $result;
	}

	/**
	 * Historical project notes included with an authorised native inquiry.
	 *
	 * @param WC_Order $order Authorised native inquiry.
	 * @return array<string,array{handoff_id?:string,project_id:string,title:string,revision:int,note_revision:string,text:string,report_only?:true}>
	 */
	public static function stored_notes( WC_Order $order ): array {
		$raw    = $order->get_meta( self::NOTES_META );
		$raw    = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		$result = array();
		if ( is_array( $raw ) ) {
			foreach ( $raw as $id => $entry ) {
				if (
					is_string( $id )
					&& is_array( $entry )
					&& is_string( $entry['project_id'] ?? null )
					&& 1 === preg_match( '/\A[a-f0-9]{32}\z/', $entry['project_id'] )
					&& is_string( $entry['title'] ?? null )
					&& is_int( $entry['revision'] ?? null )
					&& $entry['revision'] >= 1
					&& is_string( $entry['note_revision'] ?? null )
					&& (
						( 'project_' . $entry['project_id'] === $id && ! isset( $entry['handoff_id'] ) && $entry['note_revision'] === (string) $entry['revision'] )
						|| ( ( $entry['handoff_id'] ?? null ) === $id && 1 === preg_match( '/\A[a-f0-9]{32}\z/', $id ) && 1 === preg_match( '/\A[a-f0-9]{64}\z/', $entry['note_revision'] ) )
					)
					&& is_string( $entry['text'] ?? null )
					&& '' !== trim( $entry['text'] )
					&& mb_strlen( $entry['text'], 'UTF-8' ) <= self::MAX_NOTE_LENGTH
				) {
					$result[ $id ] = array(
						...( isset( $entry['handoff_id'] ) ? array( 'handoff_id' => $id ) : array() ),
						'project_id'    => $entry['project_id'],
						'title'         => $entry['title'],
						'revision'      => $entry['revision'],
						'note_revision' => $entry['note_revision'],
						'text'          => $entry['text'],
					);
				}
			}
		}
		return $result;
	}

	/**
	 * Check the compact native reference before displaying or resolving it.
	 *
	 * @param mixed  $value Native order metadata.
	 * @param string $id Referenced handoff identity.
	 */
	private static function valid_reference( mixed $value, string $id ): bool {
		if ( ! is_array( $value ) || 1 !== ( $value['schema_version'] ?? null ) || 'planning_inquiry_reference_v1' !== ( $value['kind'] ?? null ) || ( $value['handoff_id'] ?? null ) !== $id || ! is_string( $value['title'] ?? null ) || ! is_int( $value['revision'] ?? null ) || $value['revision'] < 1 || ! is_array( $value['items'] ?? null ) || ! is_array( $value['pdf'] ?? null ) ) {
			return false;
		}
		foreach ( array( 'handoff_id', 'project_id', 'report_run_id' ) as $field ) {
			if ( ! is_string( $value[ $field ] ?? null ) || 1 !== preg_match( '/\A[a-f0-9]{32}\z/', $value[ $field ] ) ) {
				return false;
			}
		}
		foreach ( array( 'snapshot_sha256', 'input_sha256', 'report_source_sha256', 'report_sha256', 'reference_sha256' ) as $field ) {
			if ( ! is_string( $value[ $field ] ?? null ) || 1 !== preg_match( '/\A[a-f0-9]{64}\z/', $value[ $field ] ) ) {
				return false;
			}
		}
		$pdf = $value['pdf'];
		if ( ! is_string( $pdf['asset_id'] ?? null ) || 1 !== preg_match( '/\A[a-f0-9]{32}\z/', $pdf['asset_id'] )
			|| ! is_string( $pdf['sha256'] ?? null ) || 1 !== preg_match( '/\A[a-f0-9]{64}\z/', $pdf['sha256'] )
			|| 'application/pdf' !== ( $pdf['media_type'] ?? null ) ) {
			return false;
		}
		$report_only = true === ( $value['report_only'] ?? false );
		if ( ! Handoff::items_valid( $value['items'], $report_only ) ) {
			return false;
		}
		$sha = $value['reference_sha256'];
		unset( $value['reference_sha256'] );
		return hash_equals( $sha, Publication::revision( $value ) );
	}
}

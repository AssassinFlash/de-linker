<?php
/**
 * Native cart change preview for one frozen planning project.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Planning;

use Linker\Commerce\Account\DesignProof;
use Linker\Commerce\Products\Publication;
use WP_Error;

/** A draft fingerprint is a concurrency condition, never product authority. */
final class DraftPreview {
	/**
	 * Show exactly the project group to be replaced, before any Woo product write.
	 *
	 * @param mixed               $previous Earlier integration.
	 * @param array<string,mixed> $command Owned intent.
	 * @param array<string,mixed> $handoff Server-frozen report.
	 * @param bool                $guided Inquiry review scoped to this project.
	 * @return array<string,mixed>|WP_Error
	 */
	public function read( mixed $previous, array $command, array $handoff, bool $guided = false ): array|WP_Error {
		unset( $previous );
		if ( ! Handoff::matches_intent( $command, $handoff ) ) {
			return DesignProof::unavailable();
		}
		wc_load_cart();
		$snapshot    = $handoff['snapshot'];
		$error       = Handoff::publication_error( $snapshot );
		$report_only = Handoff::report_only( $snapshot );
		if ( $error instanceof WP_Error ) {
			return $error;
		}
		$draft       = DraftContents::read();
		$fingerprint = $draft->fingerprint( $guided ? $handoff['id'] : null );
		$before      = array();
		$labels      = array();
		$by_handoff  = array();
		$replace     = $draft->replacement_keys( $snapshot['project_id'], $handoff['id'] );
		$same        = array() !== $replace;
		foreach ( $replace as $key ) {
			$line          = $draft->lines[ $key ];
			$id            = (int) $line['product_id'];
			$before[ $id ] = ( $before[ $id ] ?? 0 ) + $line['quantity'];
			$context_id    = $line[ DraftContents::LINE_META ];
			$context       = $draft->active[ $context_id ] ?? null;
			if ( ( $context['snapshot_sha256'] ?? null ) !== $handoff['snapshot_sha256'] ) {
				$same = false;
			}
			$by_handoff[ $context_id ] ??= array_column( $context['snapshot']['items'] ?? $snapshot['items'], 'label', 'product_id' );
			$labels[ $id ]               = $by_handoff[ $context_id ][ $id ] ?? $line['data']->get_sku();
		}
		$after = array();
		foreach ( $snapshot['items'] as $item ) {
			$id           = $item['product_id'];
			$after[ $id ] = ( $after[ $id ] ?? 0 ) + $item['quantity'];
			$product      = wc_get_product( $id );
			if ( ! $product instanceof \WC_Product || ! Publication::is_published( $id ) ) {
				return DesignProof::unavailable();
			}
			$labels[ $id ] = $item['label'];
		}
		$rows = array();
		$ids  = array_unique( array_merge( array_keys( $after ), array_keys( $before ) ) );
		foreach ( $ids as $id ) {
			$rows[] = array(
				'product_id' => $id,
				'label'      => $labels[ $id ],
				'before'     => $before[ $id ] ?? 0,
				'after'      => $after[ $id ] ?? 0,
			);
		}
		$present = $same && Publication::revision( $before ) === Publication::revision( $after );
		if ( $report_only && array() === $replace ) {
			$present = ( $draft->reports[ $handoff['id'] ]['snapshot_sha256'] ?? null ) === $handoff['snapshot_sha256'];
		}
		$phase_conflicts = ProjectReview::phase_conflicts( $snapshot );
		return array(
			'schema_version'  => 1,
			'project_id'      => $snapshot['project_id'],
			'report_run_id'   => $snapshot['report_run_id'],
			'revision'        => $snapshot['revision'],
			'handoff_id'      => $handoff['id'],
			'snapshot_sha256' => $handoff['snapshot_sha256'],
			'draft_sha256'    => $fingerprint,
			'changes'         => $rows,
			'already_present' => $present,
			...DraftTransfer::destinations( $report_only ),
			...( $report_only ? array( 'report_only' => true ) : array() ),
			...( array() !== $phase_conflicts ? array( 'phase_conflicts' => $phase_conflicts ) : array() ),
		);
	}

	/**
	 * Native cart and context revisions bound to the review the customer saw.
	 *
	 * @param string|null $inquiry_handoff Handoff for a project-scoped review.
	 */
	public static function fingerprint( ?string $inquiry_handoff = null ): string {
		return DraftContents::read()->fingerprint( $inquiry_handoff );
	}
}

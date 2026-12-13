<?php
/**
 * Frozen project context follows native Woo lines into an inquiry.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Planning;

use WC_Order;
use WC_Order_Item_Product;
use WP_Error;

/** A copied cart field is only a reference to server-owned session context. */
final class Context {
	public const META            = OrderProjects::META;
	public const PROJECT_FIELD   = DraftNotes::PROJECT_FIELD;
	public const PROJECT_META    = OrderProjects::PROJECT_META;
	public const NOTES_META      = OrderProjects::NOTES_META;
	public const INCLUDE_FIELD   = DraftNotes::INCLUDE_FIELD;
	public const PRESENT_FIELD   = DraftNotes::PRESENT_FIELD;
	public const REVISIONS_FIELD = DraftNotes::REVISIONS_FIELD;

	/**
	 * Active inquiry form submission fields, scoped to the current request.
	 *
	 * @var array<string,mixed>|null
	 */
	private static ?array $submission_post = null;

	/** Exact preliminary note verified before the native write.
	 *
	 * @var array{project_id:string,title:string,revision:int,note_revision:string,text:string,inputs?:array<string,mixed>}|null
	 */
	private static ?array $reviewed_note = null;

	/**
	 * Exact note revisions consumed by the most recent committed inquiry.
	 *
	 * @var array<string,string>|null
	 */
	private static ?array $consumed_revisions = null;

	/**
	 * Bind posted inquiry form fields around preflight and order creation.
	 *
	 * @template T
	 * @param array<string,mixed> $post     Unslashed POST fields.
	 * @param callable():T        $callback Scoped operation.
	 * @return T
	 */
	public static function with_submission( array $post, callable $callback ): mixed {
		$previous              = self::$submission_post;
		$previous_note         = self::$reviewed_note;
		self::$submission_post = $post;
		self::$reviewed_note   = null;
		try {
			return $callback();
		} finally {
			self::$submission_post = $previous;
			self::$reviewed_note   = $previous_note;
		}
	}

	/**
	 * Normalize posted project-note inclusion state for Business payload hashing.
	 *
	 * @param array<string,mixed> $post Unslashed POST fields.
	 * @return array<string,mixed>
	 */
	public static function submission_fingerprint( array $post ): array {
		$included  = '1' === ( $post[ self::INCLUDE_FIELD ] ?? '' );
		$revisions = array();
		if ( is_array( $post[ self::REVISIONS_FIELD ] ?? null ) ) {
			foreach ( $post[ self::REVISIONS_FIELD ] as $id => $rev ) {
				if ( is_string( $id ) && is_string( $rev ) ) {
					$revisions[ $id ] = $rev;
				}
			}
			ksort( $revisions );
		}
		return array(
			'included'  => $included,
			'revisions' => $revisions,
		);
	}

	/**
	 * Resolve only contexts referenced by live native Woo lines.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function active(): array {
		return DraftContents::read()->active;
	}

	/**
	 * Reports attached to the native draft independently of cart items.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function report_only_contexts(): array {
		return DraftContents::reports();
	}

	/**
	 * Resolve valid project notes in the current Woo session, including notes
	 * whose product lines were subsequently removed from the cart.
	 *
	 * @param array<string,mixed>|null $proposed Optional replacement project shown before a confirmed transfer.
	 * @return array<string,array{handoff_id:string,project_id:string,title:string,revision:int,note_revision:string,text:string,report_only?:true}>
	 */
	public static function session_notes( ?array $proposed = null ): array {
		return DraftNotes::session_notes( $proposed );
	}

	/**
	 * Whether the current inquiry submission includes at least one project note.
	 */
	public static function has_included_notes(): bool {
		return isset( self::$reviewed_note['inputs'] ) || array() !== self::included_notes();
	}

	/**
	 * Recheck the exact reviewed draft and project-note revisions before Woo writes.
	 *
	 * @param array<string,mixed>|null $proposed Reviewed replacement handoff.
	 */
	public static function preflight( ?array $proposed = null ): ?WP_Error {
		if ( null === $proposed ) {
			$omit = isset( self::$submission_post[ DraftRecovery::FIELD ] ) ? DraftRecovery::confirmed_keys( self::$submission_post[ DraftRecovery::FIELD ] ) : array();
			if ( $omit instanceof WP_Error ) {
				return $omit;
			}
			$draft = DraftContents::read();
			foreach ( $draft->lines as $key => $line ) {
				$id = $line[ DraftContents::LINE_META ] ?? null;
				if ( null !== $id && ( ! is_string( $id ) || ! isset( $draft->active[ $id ] ) ) && ! in_array( $key, $omit, true ) ) {
					return new WP_Error( 'planning_context_unavailable', __( 'Your solution draft changed. Please review it and send your inquiry again.', 'linker-commerce' ), array( 'status' => 409 ) );
				}
			}
			$handoffs = $draft->submitted( self::included_notes() );
		} else {
			$handoffs = self::submitted_handoffs( $proposed );
		}
		foreach ( $handoffs as $handoff ) {
			$error = Handoff::publication_error( $handoff['snapshot'] );
			if ( $error instanceof WP_Error ) {
				return $error;
			}
		}
		$reviewed            = DraftNotes::review( self::$submission_post, $proposed );
		self::$reviewed_note = $reviewed instanceof WP_Error ? null : $reviewed;
		return $reviewed instanceof WP_Error ? $reviewed : null;
	}

	/**
	 * Render the inquiry form's project-notes review and inclusion section.
	 *
	 * @param array<string,mixed>      $previous Consumed flash fields after a failed POST.
	 * @param array<string,mixed>|null $proposed Handoff included in the projected inquiry.
	 * @param array<string,mixed>|null $note Current owner-verified project note.
	 * @param bool                     $show_project Whether this form contains the project summary.
	 */
	public static function inquiry_notes_section( array $previous = array(), ?array $proposed = null, ?array $note = null, bool $show_project = true ): string {
		return ProjectReview::notes_section( $previous, $proposed, $note, $show_project );
	}

	/**
	 * Preserve the reference through native cart-to-order line creation.
	 *
	 * @param WC_Order_Item_Product $item Native order line.
	 * @param string                $key Native cart key.
	 * @param array<string,mixed>   $values Native cart line.
	 */
	public function line( WC_Order_Item_Product $item, string $key, array $values ): void {
		unset( $key );
		$id     = $values[ DraftContents::LINE_META ] ?? null;
		$active = is_string( $id ) ? self::session_context( $id ) : null;
		if ( null !== $active ) {
			$item->add_meta_data( DraftContents::LINE_META, $id, true );
		}
	}

	/**
	 * Persist original planning quantities and reviewed project notes alongside the inquiry.
	 *
	 * @param WC_Order $order Native inquiry, before assessment/mail preparation.
	 * @throws \RuntimeException Frozen native context cannot be encoded.
	 */
	public function capture( WC_Order $order ): void {
		$transfer = InquiryTransfer::read( self::$submission_post[ InquiryTransfer::FIELD ] ?? null );
		if ( null !== $transfer ) {
			$order->update_meta_data( InquiryTransfer::ORDER_META, $transfer->handoff );
		}
		$notes = self::included_notes();
		if ( isset( self::$reviewed_note['inputs'] ) ) {
			$project = self::$reviewed_note;
			// Woo's native customer note remains readable by previous releases.
			$message = $order->get_customer_note();
			$summary = ProjectReview::summary( $project );
			if ( isset( $notes[ 'project_' . $project['project_id'] ] ) ) {
				$summary .= "\n\n" . __( 'Project note from the customer', 'linker-commerce' ) . ': ' . $project['text'];
			}
			$order->set_customer_note( $summary . ( '' === $message ? '' : "\n\n" . $message ) );
			$order->update_meta_data( self::PROJECT_META, $project['project_id'] . ':' . $project['revision'] );
			// Preliminary notes have already been frozen in the native order note.
			unset( $notes[ 'project_' . $project['project_id'] ] );
		}
		OrderProjects::capture( $order, $notes );
		if ( null === $transfer ) {
			self::$consumed_revisions = array_map( static fn ( array $note ): string => $note['note_revision'], $notes );
		}
	}

	/** A definite refusal before Woo writes the inquiry. */
	public static function admission_unavailable(): WP_Error {
		return ProjectAdmission::unavailable();
	}

	/** Frozen handoffs the current inquiry will submit, keyed by handoff ID.
	 *
	 * @param array<string,mixed>|null $proposed Reviewed replacement handoff.
	 * @return array<string,array<string,mixed>>
	 */
	public static function submitted_handoffs( ?array $proposed = null ): array {
		if ( null !== $proposed ) {
			if ( Handoff::report_only( $proposed['snapshot'] ) && ! isset( self::included_notes( $proposed )[ $proposed['id'] ] ) ) {
				return array();
			}
			return array( $proposed['id'] => Handoff::native_context( $proposed ) );
		}
		return DraftContents::read()->submitted( self::included_notes() );
	}

	/**
	 * Admit the submitted draft and hold its project locks through Woo's commit.
	 *
	 * @param callable(array<string,array<string,mixed>>,array<int,string>):(WC_Order|WP_Error) $submit Native order writer.
	 * @param array<string,mixed>|null                                                          $proposed Reviewed replacement handoff.
	 */
	public static function submit_inquiry( callable $submit, ?array $proposed = null ): WC_Order|WP_Error {
		$project = isset( self::$reviewed_note['inputs'] ) ? self::$reviewed_note : null;
		return ProjectAdmission::submit( $submit, self::submitted_handoffs( $proposed ), $project );
	}

	/**
	 * Require the saved order to carry exactly the admitted draft's references.
	 *
	 * @param WC_Order                          $order Persisted native order.
	 * @param array<string,array<string,mixed>> $references Admitted handoffs by ID.
	 */
	public static function matches_admission( WC_Order $order, array $references ): bool {
		if ( isset( self::$reviewed_note['inputs'] ) && $order->get_meta( self::PROJECT_META ) !== self::$reviewed_note['project_id'] . ':' . self::$reviewed_note['revision'] ) {
			return false;
		}
		$raw = $order->get_meta( self::META );
		if ( '' === $raw ) {
			return array() === $references;
		}
		$entries  = self::stored( $order );
		$captured = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		return array() !== $entries && $entries === $captured && array_map( static fn ( array $entry ) => $entry['reference'], $entries ) === $references;
	}

	/**
	 * Remove only the exact consumed note revisions after an inquiry commits,
	 * preserving any newer note written by another tab.
	 *
	 * @param WC_Order $order Committed native inquiry.
	 */
	public static function consume_captured_notes( WC_Order $order ): void {
		// WC()->session is null outside a request that loaded the native cart.
		if ( ! function_exists( 'WC' ) || null === WC()->session ) {
			return;
		}
		$consumed = self::$consumed_revisions ?? array();
		foreach ( self::stored_notes( $order ) as $id => $note ) {
			$consumed[ $id ] = $note['note_revision'];
		}
		self::$consumed_revisions = $consumed;
		DraftNotes::retain_unconsumed( $consumed );
	}

	/**
	 * Native orders retain an immutable pointer and commercial quantities, not
	 * another report/product registry. Private reads resolve and match it again.
	 *
	 * @param array<string,mixed> $handoff Verified full planner handoff.
	 * @return array<string,mixed>
	 */
	public static function reference( array $handoff ): array {
		return OrderProjects::reference( $handoff );
	}

	/**
	 * Historical inquiry context is independent of subsequent publication changes.
	 *
	 * @param WC_Order $order Authorised native inquiry.
	 * @return array<string,array<string,mixed>>
	 */
	public static function stored( WC_Order $order ): array {
		return OrderProjects::stored( $order );
	}

	/**
	 * Historical project notes included with an authorised native inquiry.
	 *
	 * @param WC_Order $order Authorised native inquiry.
	 * @return array<string,array{handoff_id?:string,project_id:string,title:string,revision:int,note_revision:string,text:string,report_only?:true}>
	 */
	public static function stored_notes( WC_Order $order ): array {
		return OrderProjects::stored_notes( $order );
	}

	/**
	 * Extract the customer's verbatim project note from an engine handoff snapshot.
	 *
	 * The frozen report is the only authority: its site section carries the note
	 * under the report's own label. Row order is not consulted, because a value
	 * read by position could silently report another row as the customer's words.
	 *
	 * @param array<string,mixed> $snapshot Frozen handoff snapshot.
	 */
	public static function project_note( array $snapshot ): string {
		return DraftNotes::project_note( $snapshot );
	}

	/**
	 * Deterministic revision hash for a handoff's project note.
	 *
	 * @param array<string,mixed> $handoff Verified planner handoff.
	 */
	public static function note_revision( array $handoff ): string {
		return DraftNotes::note_revision( $handoff );
	}

	/** Show each active project's hardware conflicts in the native Woo cart. */
	public function cart_phase_notices(): void {
		foreach ( self::active() as $handoff ) {
			$snapshot = $handoff['snapshot'];
			foreach ( ProjectReview::phase_conflicts( $snapshot ) as $conflict ) {
				$unit = null === $conflict['unit'] ? '' : esc_html( $conflict['unit'] ) . ': ';
				wc_print_notice(
					esc_html( $snapshot['title'] ) . ': ' . $unit . sprintf(
						/* translators: 1: inverter phase count, 2: required grid phase count. */
						esc_html__( 'Grid phase mismatch. Selected inverter: %1$d. Project requirement: %2$d. You can send an inquiry to discuss the configuration.', 'linker-commerce' ),
						$conflict['actual'],
						$conflict['required']
					),
					'notice'
				);
			}
		}
	}

	/**
	 * Show the reference and project note in the native draft item-data surface.
	 *
	 * @param array<array<string,mixed>> $data Native item descriptions.
	 * @param array<string,mixed>        $line Native cart line.
	 * @return array<array<string,mixed>>
	 */
	public function item_data( array $data, array $line ): array {
		$id     = $line[ DraftContents::LINE_META ] ?? null;
		$active = is_string( $id ) ? self::session_context( $id ) : null;
		if ( null !== $active ) {
			$snapshot = $active['snapshot'];
			$data[]   = array(
				'key'   => __( 'Planning project', 'linker-commerce' ),
				'value' => ProjectReview::label( $snapshot ),
			);
			$note     = self::project_note( $snapshot );
			if ( '' !== $note ) {
				$data[] = array(
					'key'   => __( 'Project note', 'linker-commerce' ),
					'value' => $note,
				);
			}
		}
		return $data;
	}

	/**
	 * Semantic data fragments inherit the native Woo/LC surface and tokens.
	 *
	 * @param WC_Order $order Authorised native inquiry.
	 */
	public function render( WC_Order $order ): void {
		ProjectReview::output( $order, false );
	}

	/**
	 * Keep HTML and plain inquiry emails faithful to the same frozen context.
	 *
	 * @param WC_Order $order Native inquiry.
	 * @param bool     $admin Team copy.
	 * @param bool     $plain Plain-text template.
	 */
	public function email( WC_Order $order, bool $admin, bool $plain ): void {
		unset( $admin );
		ProjectReview::output( $order, $plain );
	}

	/** Retain receipts for uncertain retries; release consumed contexts when Woo empties. */
	public function emptied(): void {
		if ( null !== self::$consumed_revisions ) {
			DraftNotes::retain_unconsumed( self::$consumed_revisions );
			self::$consumed_revisions = null;
			return;
		}
		WC()->session->set( DraftContents::CONTEXTS, array() );
	}

	/**
	 * Private download follows the native inquiry's own access checks.
	 *
	 * @param WC_Order $order Native inquiry.
	 * @param string   $id Frozen handoff identity.
	 */
	public static function report_url( WC_Order $order, string $id ): string {
		return ProjectReview::report_url( $order, $id );
	}

	/** Read a project under the native submitter's ownership.
	 *
	 * @param string   $id Selected project ID.
	 * @param int|null $revision Reviewed revision; legacy note-only forms read the current revision.
	 * @return array{project_id:string,title:string,revision:int,note_revision:string,text:string,inputs?:array<string,mixed>}|WP_Error|null
	 */
	public static function read_selected_note( string $id, ?int $revision = null ): array|WP_Error|null {
		return ProjectAdmission::read_selected_note( $id, $revision );
	}

	/** Read a project's immutable inputs using the current submitter's identity.
	 *
	 * @param mixed $reference Reviewed project and revision from the form.
	 * @return array{project_id:string,title:string,revision:int,note_revision:string,text:string,inputs:array<string,mixed>}|WP_Error
	 */
	public static function read_preliminary_project( mixed $reference ): array|WP_Error {
		return ProjectAdmission::read_preliminary_project( $reference );
	}

	/**
	 * Resolve the project notes included by the current submission.
	 *
	 * @param array<string,mixed>|null $proposed Reviewed replacement handoff.
	 * @return array<string,array{handoff_id?:string,project_id:string,title:string,revision:int,note_revision:string,text:string,report_only?:true}>
	 */
	private static function included_notes( ?array $proposed = null ): array {
		return DraftNotes::included( self::$submission_post, self::$reviewed_note, $proposed );
	}

	/**
	 * Details displayed alongside the native contact form in the planner.
	 *
	 * @param array<string,mixed> $project Owned planner project.
	 * @return list<array{label:string,value:string}>
	 */
	public static function review_facts( array $project ): array {
		return ProjectReview::facts( $project );
	}

	/**
	 * Resolve one line without re-scanning every native cart line.
	 *
	 * @param string $id Native handoff reference.
	 * @return array<string,mixed>|null
	 */
	private static function session_context( string $id ): ?array {
		$stored = (array) WC()->session->get( DraftContents::CONTEXTS, array() );
		return isset( $stored[ $id ] ) && self::valid( $stored[ $id ], $id ) ? $stored[ $id ] : null;
	}

	/**
	 * Only the immutable server-created envelope can be copied into native records.
	 *
	 * @param mixed  $value Stored context.
	 * @param string $id Native line reference.
	 */
	private static function valid( mixed $value, string $id ): bool {
		return Handoff::native_context_valid( $value, $id );
	}
}

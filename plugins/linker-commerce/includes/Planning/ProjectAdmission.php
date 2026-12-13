<?php
/**
 * Submit owned revisions while holding their native project locks.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Planning;

use WC_Order;
use WP_Error;

/** Only a confirmed missing revision permits recovery without the project. */
final class ProjectAdmission {
	/** A definite refusal before Woo writes the inquiry. */
	public static function unavailable(): WP_Error {
		return new WP_Error( 'planning_admission_unavailable', __( 'The solution could not be checked. Please try again.', 'linker-commerce' ), array( 'status' => 503 ) );
	}

	/**
	 * Validate submitted project-note revisions against current session notes.
	 */
	public static function notes_changed(): WP_Error {
		return new WP_Error( 'linker_project_notes_changed', __( 'The project notes have changed. Your other entries are still here.', 'linker-commerce' ), array( 'status' => 409 ) );
	}

	/** Only an owned-revision lookup can distinguish a missing project from a missing service route.
	 *
	 * @param WP_Error $error Private planner refusal.
	 */
	private static function preliminary_refusal( WP_Error $error ): WP_Error {
		return 'linker_planner_project_revision_not_found' === $error->get_error_code() && 404 === ( $error->get_error_data()['status'] ?? null )
			? new WP_Error( 'planning_preliminary_unavailable', __( 'This project is unavailable. Your contact details and message are still here.', 'linker-commerce' ), array( 'status' => 409 ) )
			: self::unavailable();
	}

	/** Read a project under the native submitter's ownership.
	 *
	 * @param string   $id Selected project ID.
	 * @param int|null $revision Reviewed revision; legacy note-only forms read the current revision.
	 * @return array{project_id:string,title:string,revision:int,note_revision:string,text:string,inputs?:array<string,mixed>}|WP_Error|null
	 */
	public static function read_selected_note( string $id, ?int $revision = null ): array|WP_Error|null {
		/** Read the selected project with the native submitter’s identity.
		 *
		 * @since 0.3.0
		 */
		$note = apply_filters( 'linker_tools_planning_inquiry_note', null, $id, ...( null === $revision ? array() : array( $revision ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Private linker-tools transport seam.
		if ( $note instanceof WP_Error ) {
			if ( null !== $revision ) {
				return self::preliminary_refusal( $note );
			}
			return in_array( $note->get_error_data()['status'] ?? null, array( 401, 403, 404 ), true ) ? self::notes_changed() : self::unavailable();
		}
		if ( null !== $note && ( $note['project_id'] ?? null ) !== $id ) {
			return self::notes_changed();
		}
		return $note;
	}

	/** Read a project's immutable inputs using the current submitter's identity.
	 *
	 * @param mixed $reference Reviewed project and revision from the form.
	 * @return array{project_id:string,title:string,revision:int,note_revision:string,text:string,inputs:array<string,mixed>}|WP_Error
	 */
	public static function read_preliminary_project( mixed $reference ): array|WP_Error {
		if ( ! is_string( $reference ) || ! preg_match( '/\A([a-f0-9]{32}):([1-9][0-9]*)\z/', $reference, $match ) ) {
			return self::notes_changed();
		}
		$project = self::read_selected_note( $match[1], (int) $match[2] );
		if ( $project instanceof WP_Error ) {
			return $project;
		}
		if ( ! is_array( $project['inputs'] ?? null ) || $project['project_id'] !== $match[1] || (string) $project['revision'] !== $match[2] ) {
			return self::notes_changed();
		}
		return $project;
	}

	/**
	 * Admit the submitted draft and hold its project locks through Woo's commit.
	 *
	 * @param callable(array<string,array<string,mixed>>,array<int,string>):(WC_Order|WP_Error) $submit Native order writer.
	 * @param array<string,array<string,mixed>>                                                 $handoffs Handoffs from the reviewed draft.
	 * @param array<string,mixed>|null                                                          $project Selected project inputs.
	 */
	public static function submit( callable $submit, array $handoffs, ?array $project ): WC_Order|WP_Error {
		if ( array() === $handoffs && null === $project ) {
			return $submit( array(), array() );
		}
		$retry = self::unavailable();
		if ( \Linker\Commerce\Mail\ConnectionFence::transaction_active() ) {
			return $retry;
		}
		$references = array_map( OrderProjects::reference( ... ), $handoffs );
		$admissions = $references;
		if ( null !== $project ) {
			$admissions[] = array(
				'project_id' => $project['project_id'],
				'revision'   => $project['revision'],
			);
		}
		$projects = array_unique( array_column( $admissions, 'project_id' ) );
		sort( $projects, SORT_STRING );
		$result = $retry;
		$work   = static function () use ( $admissions, $projects, $references, $submit, &$result ): void {
			foreach ( $admissions as $reference ) {
				/**
				 * Admit the server-stored handoff before commit.
				 *
				 * @since 0.3.0
				 */
				$admitted = apply_filters( 'linker_tools_planning_admit_inquiry', null, $reference ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Private linker-tools transport seam.
				if ( true === $admitted ) {
					continue;
				}
				if ( ! isset( $reference['handoff_id'] ) ) {
					if ( $admitted instanceof WP_Error ) {
						$result = self::preliminary_refusal( $admitted );
					}
					return;
				}
				if ( $admitted instanceof WP_Error && 'linker_planner_handoff_not_found' === $admitted->get_error_code() && 404 === ( $admitted->get_error_data()['status'] ?? null ) ) {
					$message = ! empty( $reference['report_only'] )
						/* translators: %s: planning project title. */
						? __( 'The planning project “%s” is no longer accessible. Clear the “Include planning reports and project notes with this inquiry” checkbox, then send your inquiry again.', 'linker-commerce' )
						/* translators: %s: planning project title. */
						: __( 'The planning project “%s” is no longer accessible. Remove the unavailable report link on the inquiry form to keep its products.', 'linker-commerce' );
					$result = new WP_Error( 'planning_project_deleted', sprintf( $message, $reference['title'] ), array( 'status' => 409 ) );
				}
				return;
			}
			$result = $submit( $references, $projects );
		};
		foreach ( array_reverse( $projects ) as $project_id ) {
			$work = static function () use ( $project_id, $work ): void {
				ProjectReferences::with_lock( $project_id, $work );
			};
		}
		$work();
		return $result;
	}
}

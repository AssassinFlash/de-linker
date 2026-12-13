<?php
/**
 * Customer notes attached to an inquiry, independently of cart-line removal.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Planning;

use WP_Error;

/** A choice covers exactly the revisions displayed on the submitted form. */
final class DraftNotes {
	public const PROJECT_FIELD   = 'linker_preliminary_project';
	public const INCLUDE_FIELD   = 'linker_include_project_notes';
	public const PRESENT_FIELD   = 'linker_project_notes_present';
	public const REVISIONS_FIELD = 'linker_project_note_revisions';

	/**
	 * Resolve valid project notes in the current Woo session, including notes
	 * whose product lines were subsequently removed from the cart.
	 *
	 * @param array<string,mixed>|null $proposed Optional replacement project shown before a confirmed transfer.
	 * @return array<string,array{handoff_id:string,project_id:string,title:string,revision:int,note_revision:string,text:string,report_only?:true}>
	 */
	public static function session_notes( ?array $proposed = null ): array {
		// WC()->session is null outside a request that loaded the native cart.
		if ( ! function_exists( 'WC' ) || null === WC()->session ) {
			return array();
		}
		$stored     = null === $proposed
			? (array) WC()->session->get( DraftContents::CONTEXTS, array() )
			: array( $proposed['id'] => Handoff::native_context( $proposed ) );
		$by_project = array();
		foreach ( $stored as $id => $handoff ) {
			if ( ! is_string( $id ) || ! Handoff::native_context_valid( $handoff, $id ) ) {
				continue;
			}
			$snapshot    = $handoff['snapshot'];
			$note        = self::project_note( $snapshot );
			$report_only = Handoff::report_only( $snapshot );
			if ( '' === $note && ! $report_only ) {
				continue;
			}
			$project_id                = (string) $snapshot['project_id'];
			$by_project[ $project_id ] = array(
				'handoff_id'    => $id,
				'project_id'    => $project_id,
				'title'         => (string) $snapshot['title'],
				'revision'      => (int) $snapshot['revision'],
				'note_revision' => self::note_revision( $handoff ),
				'text'          => $note,
				...( $report_only ? array( 'report_only' => true ) : array() ),
			);
		}
		$result = array();
		foreach ( $by_project as $entry ) {
			$result[ $entry['handoff_id'] ] = $entry;
		}
		return $result;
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
		$note = '';
		if ( is_array( $snapshot['report']['sections'] ?? null ) ) {
			foreach ( $snapshot['report']['sections'] as $section ) {
				if ( ! is_array( $section ) || 'site' !== ( $section['id'] ?? null ) || ! is_array( $section['rows'] ?? null ) ) {
					continue;
				}
				foreach ( $section['rows'] as $row ) {
					if ( ! is_array( $row ) || ! is_string( $row['value'] ?? null ) ) {
						continue;
					}
					$label = (string) ( $row['label'] ?? '' );
					if ( 'Project note' === $label || 'Projektnotiz' === $label ) {
						$note = $row['value'];
						break 2;
					}
				}
			}
		}
		if ( '—' === $note || '' === trim( $note ) || mb_strlen( $note, 'UTF-8' ) > OrderProjects::MAX_NOTE_LENGTH ) {
			return '';
		}
		return $note;
	}

	/**
	 * Deterministic revision hash for a handoff's project note.
	 *
	 * @param array<string,mixed> $handoff Verified planner handoff.
	 */
	public static function note_revision( array $handoff ): string {
		$snapshot = $handoff['snapshot'];
		if ( Handoff::report_only( $snapshot ) ) {
			return $handoff['snapshot_sha256'];
		}
		return hash(
			'sha256',
			(string) $handoff['id'] . '|' . (string) $snapshot['project_id'] . '|' . (string) $snapshot['revision'] . '|' . self::project_note( $snapshot )
		);
	}

	/**
	 * Check every reviewed revision before the first Woo write.
	 *
	 * @param array<string,mixed>|null $post Fields from the active submission.
	 * @param array<string,mixed>|null $proposed Reviewed replacement handoff.
	 * @return array{project_id:string,title:string,revision:int,note_revision:string,text:string,inputs?:array<string,mixed>}|WP_Error|null
	 */
	public static function review( ?array $post, ?array $proposed ): array|WP_Error|null {
		if ( null === $post ) {
			return null;
		}
		$reviewed = null;
		if ( isset( $post[ self::PROJECT_FIELD ] ) ) {
			$project = ProjectAdmission::read_preliminary_project( $post[ self::PROJECT_FIELD ] );
			if ( $project instanceof WP_Error ) {
				return $project;
			}
			$reviewed = $project;
		}
		$present = '1' === ( $post[ self::PRESENT_FIELD ] ?? '' );
		if ( $present && '1' !== ( $post[ self::INCLUDE_FIELD ] ?? '' ) ) {
			return $reviewed;
		}
		if ( ! $present && ! isset( $post[ self::REVISIONS_FIELD ] ) ) {
			return $reviewed;
		}
		$current = self::session_notes( $proposed );
		$posted  = is_array( $post[ self::REVISIONS_FIELD ] ?? null ) ? $post[ self::REVISIONS_FIELD ] : array();
		foreach ( array_keys( $posted ) as $key ) {
			if ( ! is_string( $key ) || ! preg_match( '/\Aproject_([a-f0-9]{32})\z/', $key, $match ) ) {
				continue;
			}
			if ( ! $present || ( null !== $reviewed && ( ! isset( $reviewed['inputs'] ) || $reviewed['project_id'] !== $match[1] ) ) ) {
				return ProjectAdmission::notes_changed();
			}
			$note = $reviewed ?? ProjectAdmission::read_selected_note( $match[1] );
			if ( $note instanceof WP_Error ) {
				return $note;
			}
			if ( null === $note || $note['note_revision'] !== $posted[ $key ] ) {
				return ProjectAdmission::notes_changed();
			}
			$reviewed        = $note;
			$current[ $key ] = $note;
		}
		if ( isset( $reviewed['inputs'] ) && '' !== trim( $reviewed['text'] ) ) {
			$current[ 'project_' . $reviewed['project_id'] ] = $reviewed;
		}
		if ( count( $posted ) !== count( $current ) ) {
			return ProjectAdmission::notes_changed();
		}
		foreach ( $current as $id => $note ) {
			if ( ! isset( $posted[ $id ] ) || ! is_string( $posted[ $id ] ) || ! hash_equals( $note['note_revision'], $posted[ $id ] ) ) {
				return ProjectAdmission::notes_changed();
			}
		}
		return $reviewed;
	}

	/**
	 * Resolve the project notes included by the current submission.
	 *
	 * @param array<string,mixed>|null $post Submitted fields.
	 * @param array<string,mixed>|null $reviewed Verified project.
	 * @param array<string,mixed>|null $proposed Reviewed replacement handoff.
	 * @phpstan-param array{project_id:string,title:string,revision:int,note_revision:string,text:string,inputs?:array<string,mixed>}|null $reviewed
	 * @return array<string,array{handoff_id?:string,project_id:string,title:string,revision:int,note_revision:string,text:string,report_only?:true}>
	 */
	public static function included( ?array $post, ?array $reviewed, ?array $proposed ): array {
		if ( '1' !== ( $post[ self::PRESENT_FIELD ] ?? '' ) || '1' !== ( $post[ self::INCLUDE_FIELD ] ?? '' ) ) {
			return array();
		}
		$notes = self::session_notes( $proposed );
		if ( null !== $reviewed && '' !== trim( $reviewed['text'] ) ) {
			$note = $reviewed;
			unset( $note['inputs'] );
			$notes[ 'project_' . $note['project_id'] ] = $note;
		}
		// The session can change after preflight. Only the exact reviewed revisions may be sent or consumed.
		$posted = is_array( $post[ self::REVISIONS_FIELD ] ?? null ) ? $post[ self::REVISIONS_FIELD ] : array();
		foreach ( $notes as $id => $note ) {
			if ( ( $posted[ $id ] ?? null ) !== $note['note_revision'] ) {
				unset( $notes[ $id ] );
			}
		}
		return $notes;
	}

	/**
	 * Discard only revisions consumed by the committed order, retaining any newer note.
	 *
	 * @param array<string,string> $consumed Reviewed note revisions keyed by handoff.
	 */
	public static function retain_unconsumed( array $consumed ): void {
		$stored   = (array) WC()->session->get( DraftContents::CONTEXTS, array() );
		$retained = array();
		foreach ( $stored as $id => $handoff ) {
			if ( ! is_string( $id ) || ! Handoff::native_context_valid( $handoff, $id ) ) {
				continue;
			}
			$note = self::project_note( $handoff['snapshot'] );
			if ( '' === $note && ! Handoff::report_only( $handoff['snapshot'] ) ) {
				continue;
			}
			$current_revision = self::note_revision( $handoff );
			if ( isset( $consumed[ $id ] ) && hash_equals( $consumed[ $id ], $current_revision ) ) {
				continue;
			}
			$retained[ $id ] = $handoff;
		}
		WC()->session->set( DraftContents::CONTEXTS, $retained );
	}
}

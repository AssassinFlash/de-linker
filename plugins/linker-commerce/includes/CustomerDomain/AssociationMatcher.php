<?php
/**
 * Explainable customer-entity association decisions.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\CustomerDomain;

/**
 * Matches normalized evidence to existing purchasing entities.
 *
 * @phpstan-type Entity array{id:int,user_ids:list<int>,email_keys:list<string>,vat_key:string,company_key:string,country:string}
 *
 * The matcher never receives raw credentials. Callers provide keyed evidence
 * and keep the returned reasons with the association record.
 */
final class AssociationMatcher {

	/**
	 * Decide whether one existing entity can own the incoming evidence.
	 *
	 * @param array{user_id?:int,email_key?:string,vat_key?:string,company_key?:string,country?:string} $evidence Normalized evidence.
	 * @param array                                                                                     $entities Existing entities.
	 * @phpstan-param list<Entity> $entities
	 * @return array{state:'confirmed'|'needs_review'|'unmatched',entity_id:int|null,confidence:float,reasons:list<string>}
	 */
	public static function decide( array $evidence, array $entities ): array {
		$user_id     = (int) ( $evidence['user_id'] ?? 0 );
		$email_key   = self::string( $evidence['email_key'] ?? '' );
		$vat_key     = self::string( $evidence['vat_key'] ?? '' );
		$company_key = self::string( $evidence['company_key'] ?? '' );
		$country     = strtoupper( self::string( $evidence['country'] ?? '' ) );

		if ( $user_id > 0 ) {
			$matches = self::where( $entities, static fn( array $entity ): bool => in_array( $user_id, $entity['user_ids'], true ) );
			if ( 1 === count( $matches ) ) {
				return self::result( 'confirmed', $matches[0]['id'], 1.0, 'authenticated_user_relation' );
			}
			if ( count( $matches ) > 1 ) {
				return self::review( $matches, 0.75, 'authenticated_user_has_multiple_entities' );
			}
		}

		if ( '' !== $vat_key ) {
			$matches = self::where( $entities, static fn( array $entity ): bool => $entity['vat_key'] === $vat_key && ( '' === $country || $entity['country'] === $country ) );
			if ( 1 === count( $matches ) ) {
				return self::result( 'confirmed', $matches[0]['id'], 0.98, 'exact_vat' );
			}
			if ( count( $matches ) > 1 ) {
				return self::review( $matches, 0.70, 'vat_matches_multiple_entities' );
			}
		}

		if ( '' !== $email_key ) {
			$matches = self::where( $entities, static fn( array $entity ): bool => in_array( $email_key, $entity['email_keys'], true ) );
			if ( 1 === count( $matches ) ) {
				$entity = $matches[0];
				if ( '' !== $company_key && '' !== $entity['company_key'] && $company_key !== $entity['company_key'] ) {
					return self::result( 'needs_review', $entity['id'], 0.65, 'email_match_company_conflict' );
				}
				return self::result( 'confirmed', $entity['id'], 0.95, 'exact_email_and_company' );
			}
			if ( count( $matches ) > 1 ) {
				return self::review( $matches, 0.60, 'email_matches_multiple_entities' );
			}
		}

		if ( '' !== $company_key && '' !== $country ) {
			$matches = self::where( $entities, static fn( array $entity ): bool => $entity['company_key'] === $company_key && $entity['country'] === $country );
			if ( 1 === count( $matches ) ) {
				return self::result( 'needs_review', $matches[0]['id'], 0.55, 'company_and_country_match' );
			}
			if ( count( $matches ) > 1 ) {
				return self::review( $matches, 0.40, 'company_matches_multiple_entities' );
			}
		}

		return self::result( 'unmatched', null, 0.0, 'no_sufficient_evidence' );
	}

	/**
	 * Filter entities by a predicate.
	 *
	 * @param array    $entities Entity candidates.
	 * @phpstan-param list<Entity> $entities
	 * @param callable $predicate Candidate predicate.
	 * @phpstan-param callable(Entity):bool $predicate
	 * @return list<Entity>
	 */
	private static function where( array $entities, callable $predicate ): array {
		$matches = array();
		foreach ( $entities as $entity ) {
			if ( $predicate( $entity ) ) {
				$matches[] = $entity;
			}
		}
		return $matches;
	}

	/**
	 * Return a review state when the evidence leaves one or more candidates.
	 *
	 * @param array  $matches Candidates.
	 * @phpstan-param list<Entity> $matches
	 * @param float  $confidence Confidence assigned to the review.
	 * @param string $reason Explainable reason code.
	 * @return array{state:'confirmed'|'needs_review'|'unmatched',entity_id:int|null,confidence:float,reasons:list<string>} Decision.
	 */
	private static function review( array $matches, float $confidence, string $reason ): array {
		return self::result( 'needs_review', 1 === count( $matches ) ? $matches[0]['id'] : null, $confidence, $reason );
	}

	/**
	 * Build one explainable decision.
	 *
	 * @param 'confirmed'|'needs_review'|'unmatched' $state Decision state.
	 * @param int|null                               $entity_id Selected entity.
	 * @param float                                  $confidence Confidence score.
	 * @param string                                 $reason Reason code.
	 * @return array{state:'confirmed'|'needs_review'|'unmatched',entity_id:int|null,confidence:float,reasons:list<string>} Decision.
	 */
	private static function result( string $state, ?int $entity_id, float $confidence, string $reason ): array {
		/** Reason codes returned with the decision.
		 *
		 * @var list<string> $reasons
		 */
		$reasons = array( $reason );
		return array(
			'state'      => $state,
			'entity_id'  => $entity_id,
			'confidence' => $confidence,
			'reasons'    => $reasons,
		);
	}

	/** Return an empty string for non-scalar evidence.
	 *
	 * @param mixed $value Evidence value.
	 */
	private static function string( mixed $value ): string {
		return is_string( $value ) ? $value : '';
	}
}

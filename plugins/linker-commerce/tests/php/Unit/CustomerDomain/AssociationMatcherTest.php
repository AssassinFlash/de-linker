<?php
/**
 * Customer entity association decisions.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\CustomerDomain;

use Linker\Commerce\CustomerDomain\AssociationMatcher;
use Linker\Commerce\Tests\TestCase;

/**
 * The matcher exposes explainable decisions without exposing raw credentials.
 *
 * @covers \Linker\Commerce\CustomerDomain\AssociationMatcher
 */
final class AssociationMatcherTest extends TestCase {

	/** A user already related to an entity is the strongest association. */
	public function test_authenticated_entity_relation_confirms_without_heuristics(): void {
		$result = AssociationMatcher::decide(
			array(
				'user_id'     => 42,
				'email_key'   => 'email-a',
				'vat_key'     => 'vat-a',
				'company_key' => 'company-a',
				'country'     => 'DE',
			),
			array(
				array(
					'id'          => 7,
					'user_ids'    => array( 42 ),
					'email_keys'  => array( 'different' ),
					'vat_key'     => 'different',
					'company_key' => 'different',
					'country'     => 'DE',
				),
			)
		);

		$this->assertSame( 'confirmed', $result['state'] );
		$this->assertSame( 7, $result['entity_id'] );
		$this->assertSame( 1.0, $result['confidence'] );
		$this->assertContains( 'authenticated_user_relation', $result['reasons'] );
	}

	/** Exact VAT evidence confirms one entity and remains explainable. */
	public function test_unique_vat_confirms_the_entity(): void {
		$result = AssociationMatcher::decide(
			array(
				'vat_key' => 'vat-a',
				'country' => 'DE',
			),
			array(
				array(
					'id'          => 7,
					'user_ids'    => array(),
					'email_keys'  => array(),
					'vat_key'     => 'vat-a',
					'company_key' => 'x',
					'country'     => 'DE',
				),
				array(
					'id'          => 8,
					'user_ids'    => array(),
					'email_keys'  => array(),
					'vat_key'     => 'vat-b',
					'company_key' => 'y',
					'country'     => 'DE',
				),
			)
		);

		$this->assertSame( 'confirmed', $result['state'] );
		$this->assertSame( 7, $result['entity_id'] );
		$this->assertSame( 0.98, $result['confidence'] );
		$this->assertContains( 'exact_vat', $result['reasons'] );
	}

	/** An email collision with different company evidence must wait for a human. */
	public function test_conflicting_email_candidate_requires_review(): void {
		$result = AssociationMatcher::decide(
			array(
				'email_key'   => 'shared',
				'company_key' => 'new-company',
				'country'     => 'DE',
			),
			array(
				array(
					'id'          => 7,
					'user_ids'    => array(),
					'email_keys'  => array( 'shared' ),
					'vat_key'     => '',
					'company_key' => 'old-company',
					'country'     => 'DE',
				),
			)
		);

		$this->assertSame( 'needs_review', $result['state'] );
		$this->assertSame( 7, $result['entity_id'] );
		$this->assertSame( 0.65, $result['confidence'] );
		$this->assertContains( 'email_match_company_conflict', $result['reasons'] );
	}

	/** No existing entity is selected when evidence is absent. */
	public function test_no_evidence_stays_unmatched(): void {
		$result = AssociationMatcher::decide(
			array(
				'email_key'   => 'new',
				'company_key' => 'new',
				'country'     => 'DE',
			),
			array(
				array(
					'id'          => 7,
					'user_ids'    => array(),
					'email_keys'  => array( 'old' ),
					'vat_key'     => '',
					'company_key' => 'old',
					'country'     => 'DE',
				),
			)
		);

		$this->assertSame( 'unmatched', $result['state'] );
		$this->assertNull( $result['entity_id'] );
		$this->assertSame( 0.0, $result['confidence'] );
		$this->assertSame( array( 'no_sufficient_evidence' ), $result['reasons'] );
	}
}

<?php
/**
 * The receipt stays with the card the customer submitted.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Tests\Unit;

use Linker\Tools\Genie\ChatMessages;
use Linker\Tools\Genie\HandoffContext;
use PHPUnit\Framework\TestCase;

/**
 * Bind an explicit confirmation to stored tool output.
 *
 * @covers \Linker\Tools\Genie\ChatMessages
 */
final class ChatReceiptTest extends TestCase {
	/** Only a fully read and fully matched list can create a draft. */
	public function test_incomplete_or_partial_list_never_creates_draft_lines(): void {
		$line = array(
			'product_id' => 42,
			'quantity'   => 4,
		);
		$part = array(
			'type'   => 'tool-match_bom_or_nameplate',
			'output' => array(
				'items'     => array( $line + array( 'draft_action_payload' => $line ) ),
				'unmatched' => array(),
			),
		);
		$this->assertSame( array(), ChatMessages::lines( $part, 0 ) );
		$part['output']['truncated'] = false;
		$this->assertSame( array( $line ), ChatMessages::lines( $part, 0 ) );
		$this->assertSame( array(), ChatMessages::lines( $part, 42 ) );
		$single = array(
			'type'   => 'tool-search_ci_products',
			'output' => $part['output'],
		);
		$this->assertSame( array( $line ), ChatMessages::lines( $single, 42 ) );
		$part['output']['truncated'] = true;
		$this->assertSame( array(), ChatMessages::lines( $part, 0 ) );
		$this->assertSame( array(), ChatMessages::lines( $part, 42 ) );
		$part['output']['truncated'] = false;
		$part['output']['unmatched'] = array( 'unresolved' );
		$this->assertSame( array(), ChatMessages::lines( $part, 0 ) );
		$this->assertSame( array(), ChatMessages::lines( $part, 42 ) );
	}

	/** A later turn or a same-shaped card cannot move an old receipt. */
	public function test_receipt_belongs_to_the_named_card(): void {
		$messages = array();
		foreach ( array( 'first', 'last' ) as $id ) {
			$messages[] = array(
				'role' => 'user',
				'id'   => 'question-' . $id,
			);
			$messages[] = array(
				'role'  => 'assistant',
				'id'    => 'answer-' . $id,
				'parts' => array(
					array(
						'type'       => 'tool-open_b2b_handoff_or_draft_inquiry',
						'toolCallId' => 'tool-' . $id,
						'state'      => 'output-available',
						'output'     => array( 'kind' => 'handoff' ),
					),
				),
			);
		}
		$anchor = ChatMessages::anchor( $messages, 'handoff', 'tool-first' );
		$this->assertSame( 'answer-first', $anchor['assistant_message_id'] );
		$this->assertSame( 'question-first', $anchor['user_message_id'] );
		$this->assertSame( 'tool-first', $anchor['tool_call_id'] );
		$this->assertTrue( ChatMessages::same_card( $anchor + array( 'order' => 1 ), $anchor ) );
		$this->assertTrue( ChatMessages::same_card( array(), array() ) );
		foreach ( array_keys( $anchor ) as $key ) {
			$this->assertFalse( ChatMessages::same_card( $anchor, array( $key => 'another' ) + $anchor ) );
		}
		$this->assertSame( array(), ChatMessages::anchor( $messages, 'handoff', null ) );
		$this->assertSame( array(), ChatMessages::anchor( $messages, 'handoff', array( 'tool-first' ) ) );
		$this->assertSame( array(), ChatMessages::anchor( $messages, 'inquiry', 'tool-first' ) );
		$this->assertSame( array(), ChatMessages::anchor( $messages, 'handoff', 'forged' ) );
		$messages[3]['parts'][0]['toolCallId'] = 'tool-first';
		$this->assertSame( array(), ChatMessages::anchor( $messages, 'handoff', 'tool-first' ) );
		$messages[3]['parts'][0]['toolCallId'] = 'tool-last';
		$messages[3]['parts'][0]['state']      = 'input-available';
		$this->assertSame( array(), ChatMessages::anchor( $messages, 'handoff', 'tool-last' ) );
		$messages[1]['parts'][0]['output']['kind'] = 'inquiry';
		$this->assertSame( array(), ChatMessages::anchor( $messages, 'handoff', 'tool-first' ) );
		$this->assertSame( 'tool-first', ChatMessages::anchor( $messages, 'inquiry', null )['tool_call_id'] );
		$this->assertSame( $anchor, ChatMessages::anchor( $messages, 'inquiry', null, true ) );
		// A pre-upgrade order without a note cannot distinguish these two invitations.
		$messages[3]['parts'][0]['state']          = 'output-available';
		$messages[3]['parts'][0]['output']['kind'] = 'inquiry';
		$this->assertSame( array(), ChatMessages::anchor( $messages, 'inquiry', null, true ) );
		$this->assertSame( 'tool-last', ChatMessages::anchor( $messages, 'inquiry', null )['tool_call_id'] );
		$this->assertSame( $anchor, ChatMessages::anchor( $messages, 'inquiry', 'tool-first' ) );
	}

	/** Only an authorized receipt can replace a withdrawn invitation in browser history. */
	public function test_a_receipt_is_an_inert_browser_notice_bound_to_one_pair(): void {
		$part = array(
			'type'       => 'tool-open_b2b_handoff_or_draft_inquiry',
			'toolCallId' => 'call',
			'state'      => 'output-available',
			'output'     => array(
				'kind'    => 'inquiry',
				'summary' => 'withdrawn facts',
			),
		);
		$note = array(
			'order_number'         => 'A-42',
			'user_message_id'      => 'q',
			'assistant_message_id' => 'a',
			'tool_call_id'         => 'call',
			'email'                => 'private@example.test',
		);
		$rows = array( 'inquiry' => array( $note ) );
		$this->assertSame( 'We received your inquiry #A-42.', ChatMessages::receipt_text( $part, $rows, 'en', 'q', 'a' ) );
		$this->assertNull( ChatMessages::receipt_text( $part, $rows, '', 'q', 'a' ) );
		$this->assertNull( ChatMessages::receipt_text( $part, $rows, 'de', 'other', 'a' ) );
		$this->assertNull( ChatMessages::receipt_text( $part, $rows, 'de', 'q', 'other' ) );
		$this->assertNull( ChatMessages::receipt_text( $part, array(), 'de', 'q', 'a' ) );
		$part['output']['kind'] = 'handoff';
		$this->assertNull( ChatMessages::receipt_text( $part, $rows, 'en', 'q', 'a' ) );
		$this->assertSame( 'Ihre Anfrage Nr. A-42 ist bei uns eingegangen.', ChatMessages::receipt_text( $part, array( 'handoff' => array( $note ) ), 'de', 'q', 'a' ) );
	}

	/** Capture real selection evidence without inviting the customer a second time. */
	public function test_selection_ignores_invitation_and_private_metadata(): void {
		$parts     = array(
			array(
				'type'   => 'tool-compare_ci_products',
				'output' => array(
					'models' => array(
						array( 'model' => 'CHS2' ),
						array( 'model' => 'CHS3' ),
					),
				),
			),
			array(
				'type'   => 'tool-match_bom_or_nameplate',
				'output' => array(
					'items' => array(
						array(
							'sku'      => 'PACK-99',
							'quantity' => 4,
							'price'    => 'private',
						),
					),
				),
			),
			array(
				'type'   => 'tool-open_b2b_handoff_or_draft_inquiry',
				'output' => array(
					'kind'    => 'handoff',
					'summary' => 'May we contact you?',
				),
			),
		);
		$messages  = array(
			array(
				'role'  => 'assistant',
				'parts' => $parts,
			),
		);
		$equipment = HandoffContext::equipment( $messages );
		$this->assertSame( array( 'CHS2', 'CHS3', '4 × PACK-99' ), $equipment['selections'] );
		$this->assertSame( array( 'CHS2', 'CHS3', 'PACK-99' ), $equipment['discussed_models'] );
	}

	/** Display descriptions are not structured model identifiers. */
	public function test_handoff_keeps_free_text_out_of_model_list(): void {
		$messages  = array(
			array(
				'role'  => 'assistant',
				'parts' => array(
					array(
						'type'   => 'tool-build_configurator_prefill',
						'output' => array( 'summary' => 'Roof in Berlin' ),
					),
					array(
						'type'   => 'tool-search_ci_products',
						'output' => array(
							'items' => array(
								array( 'title' => 'A description' ),
								array(
									'model' => '',
									'sku'   => 'PACK-44',
								),
								array(
									'model' => 'Inverter for storage',
									'title' => 'Inverter for storage',
									'sku'   => 'DEV-76',
								),
								array( 'model' => 'GW125/261-ESA-LCN-G10' ),
								array( 'model' => 'GW125/261-ESA-LCN-G10' ),
							),
						),
					),
				),
			),
		);
		$equipment = HandoffContext::equipment( $messages );
		$this->assertSame( array( 'PACK-44', 'DEV-76', 'GW125/261-ESA-LCN-G10' ), $equipment['discussed_models'] );
		$this->assertSame( array( 'Roof in Berlin', 'A description', 'PACK-44', 'DEV-76', 'GW125/261-ESA-LCN-G10' ), $equipment['selections'] );
	}

	/** Real user questions take precedence over the card action which requested handoff. */
	public function test_handoff_uses_the_question_before_a_suggested_action(): void {
		foreach ( array( 'Ask an engineer', 'Technikteam fragen' ) as $action ) {
			$messages = array(
				array( 'role' => 'user' ),
				array(
					'role'  => 'assistant',
					'parts' => array( array( 'output' => array( 'follow_ups' => array( $action ) ) ) ),
				),
				array( 'role' => 'user' ),
				array( 'role' => 'assistant' ),
			);
			$this->assertSame( array( 'goodwe' ), HandoffContext::questions( $messages, array( $action, 'goodwe' ) ) );
			$this->assertSame( array( $action ), HandoffContext::questions( $messages, array( $action ) ) );
			$written = array( 'Please call me about storage', 'goodwe' );
			$this->assertSame( $written, HandoffContext::questions( $messages, $written ) );
		}
	}

	/** Quality review keeps the actual card evidence separate from private prices and runtime fields. */
	public function test_staff_can_read_stored_comparisons_and_documents(): void {
		$parts  = array(
			array(
				'output' => array(
					'items'     => array(
						array(
							'model'     => 'CHS2',
							'quantity'  => 3,
							'price'     => 'private',
							'key_specs' => array(
								array(
									'label' => 'AC',
									'value' => '50 kW',
								),
							),
						),
					),
					'rows'      => array(
						array(
							'parameter' => 'Power',
							'values'    => array(
								'A' => '50 kW',
								'B' => '60 kW',
							),
						),
					),
					'citations' => array(
						array(
							'title'    => 'Manual',
							'page_url' => 'https://shop.example.test/manual.pdf#page=9',
						),
					),
				),
			),
		);
		$review = ChatMessages::review( $parts );
		$this->assertStringContainsString( '3 × CHS2', $review );
		$this->assertStringContainsString( 'AC 50 kW', $review );
		$this->assertStringContainsString( 'Power · A 50 kW · B 60 kW', $review );
		$this->assertStringContainsString( 'Manual · https://shop.example.test/manual.pdf#page=9', $review );
		$this->assertStringNotContainsString( 'private', $review );
	}
}

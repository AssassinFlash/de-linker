<?php
/**
 * The receipt stays with the card the customer submitted.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Tests\Unit;

use Linker\Tools\Genie\ChatMessages;
use PHPUnit\Framework\TestCase;

/**
 * Bind an explicit confirmation to stored tool output.
 *
 * @covers \Linker\Tools\Genie\ChatMessages
 */
final class ChatReceiptTest extends TestCase {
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
						'output'     => array( 'kind' => 'handoff' ),
					),
				),
			);
		}
		$anchor = ChatMessages::anchor( $messages, 'handoff', 'tool-first' );
		$this->assertSame( 'answer-first', $anchor['assistant_message_id'] );
		$this->assertSame( 'question-first', $anchor['user_message_id'] );
		$this->assertSame( 'tool-first', $anchor['tool_call_id'] );
		$this->assertSame( 'tool-last', ChatMessages::anchor( $messages, 'handoff', null )['tool_call_id'] );
		$this->assertSame( array(), ChatMessages::anchor( $messages, 'inquiry', 'tool-first' ) );
		$this->assertSame( array(), ChatMessages::anchor( $messages, 'handoff', 'forged' ) );
	}
}

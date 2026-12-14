<?php
/**
 * Commit retries and the next authorized read of a streamed conversation.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Tests\Unit;

use Linker\Tools\Genie\ChatMessages;
use Linker\Tools\Genie\Thread;
use Linker\Tools\Tests\Fixtures\ConversationCards;
use WP_Mock;
use WP_Mock\Tools\TestCase;

/**
 * @covers \Linker\Tools\Genie\Thread
 * @covers \Linker\Tools\Genie\ChatMessages
 */
final class ChatContinuityTest extends TestCase {
	/**
	 * Simulate WordPress slashing and unslashing nested metadata.
	 *
	 * @param mixed $value Field or list.
	 * @param bool  $slash Which direction.
	 */
	private static function escape( mixed $value, bool $slash ): mixed {
		if ( is_array( $value ) ) {
			return array_map( static fn( $part ) => self::escape( $part, $slash ), $value );
		}
		return is_string( $value ) ? ( $slash ? addslashes( $value ) : stripslashes( $value ) ) : $value;
	}

	/** The same callback can acknowledge the original pair, never new evidence. */
	public function test_locked_commit_checks_owner_readings_and_the_original_turn(): void {
		$meta = array();
		$fail = '';
		WP_Mock::userFunction( 'wp_cache_delete', array( 'return' => true ) );
		WP_Mock::userFunction( 'wp_slash' )->andReturnUsing( static fn( $value ) => self::escape( $value, true ) );
		WP_Mock::userFunction( 'get_post_meta' )->andReturnUsing(
			static function ( int $id, string $key ) use ( &$meta ): mixed {
				return $meta[ $key ] ?? '';
			}
		);
		WP_Mock::userFunction( 'update_post_meta' )->andReturnUsing(
			static function ( int $id, string $key, mixed $value ) use ( &$meta, &$fail ): bool {
				$meta[ $key ] = self::escape( $value, false );
				if ( $fail === $key ) {
					$fail = '';
					throw new \RuntimeException( 'Interrupted after the metadata changed.' );
				}
				return true;
			}
		);
		$database = \Mockery::mock( \stdClass::class );
		$database->shouldReceive( 'prepare' )->andReturnUsing( static fn( string $sql ): string => $sql );
		$database->shouldReceive( 'get_var' )->andReturn( '1' );
		$previous = $GLOBALS['wpdb'] ?? null;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- In-memory lock only.
		$GLOBALS['wpdb'] = $database;
		try {
			$thread                = new Thread();
			[ $question, $answer ] = ConversationCards::turn();
			$reading               = array( array( 'id' => 'att1', 'text' => 'C:\Manuals\system.pdf' ) );
			$revoked               = static fn (): bool => false;
			$this->assertFalse( $thread->append( 51, $question, $answer, 'r', $reading, 42, $revoked ) );
			$this->assertSame( array(), $meta );
			$this->assertTrue( $thread->append( 51, $question, $answer, 'r', $reading, 42 ) );
			$this->assertTrue( $thread->append( 51, $question, $answer, 'r', $reading, 42 ) );
			$this->assertSame( $reading, $thread->readings( 51 ) );
			$this->assertArrayNotHasKey( 'reading_ids', $thread->ui_messages( 51, 'r' )[0] );
			$before = $meta;
			$this->assertFalse( $thread->append( 51, $question, $answer, 'r', $reading, 42, $revoked ) );
			$this->assertFalse( $thread->append( 51, $question, $answer, 'r', $reading, 43 ) );
			$this->assertFalse( $thread->append( 51, $question, $answer, 'r', array(), 42 ) );
			$reading[0]['text'] = 'changed';
			$this->assertFalse( $thread->append( 51, $question, $answer, 'r', $reading, 42 ) );
			$question['id'] = 'next';
			$answer['id']   = 'next-answer';
			$this->assertFalse( $thread->append( 51, $question, $answer, 'r', $reading, 43 ) );
			$reading[0]['id'] = 'att2';
			$this->assertFalse( $thread->append( 51, $question, $answer, 'r', array_merge( $reading, $reading ), 43 ) );
			foreach ( array( Thread::MESSAGES, Thread::READINGS ) as $failure ) {
				$fail = $failure;
				$this->assertFalse( $thread->append( 51, $question, $answer, 'r', $reading, 43 ) );
				$this->assertSame( $before, $meta );
			}
		} finally {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the test process.
			$GLOBALS['wpdb'] = $previous;
		}
	}

	/** Old model cards never return as cached prices or fallback text. */
	public function test_history_rechecks_cards_without_reconstructing_withdrawn_content(): void {
		[ , $answer ]    = ConversationCards::turn();
		$answer['parts'] = array( $answer['parts'][2] );
		$saved           = ChatMessages::stored( $answer, 'assistant', 'r' );
		$this->assertNotNull( $saved );
		$saved['parts'][0]['output']['prices'] = array( 'private' );
		$allowed                               = ChatMessages::view( array( $saved ), 'r' );
		$this->assertArrayNotHasKey( 'prices', $allowed[0]['parts'][0]['output'] );
		$stale = ChatMessages::view( array( $saved ), 'new' );
		$this->assertSame( 'text', $stale[0]['parts'][0]['type'] );
		$this->assertStringNotContainsString( 'Check the rating.', $stale[0]['parts'][0]['text'] );
	}
}

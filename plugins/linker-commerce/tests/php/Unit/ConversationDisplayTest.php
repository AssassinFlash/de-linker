<?php
/**
 * Product details in an emailed conversation.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit;

use Linker\Commerce\Genie\ConversationDisplay;
use PHPUnit\Framework\TestCase;

/**
 * Prove product attribution and preservation of ordinary message text.
 *
 * @covers \Linker\Commerce\Genie\ConversationDisplay
 */
final class ConversationDisplayTest extends TestCase {
	private const CARD = array(
		'title' => 'Solar inverter',
		'model' => 'HX-10',
		'url'   => 'https://shop.example.test/de/produkt/hx-10/',
	);

	/** Keep the answer, but put the exact product link and specs together once. */
	public function test_cards_remain_bound_to_their_own_models(): void {
		$second   = array(
			'title' => 'Battery',
			'model' => 'BAT/5',
			'url'   => 'https://shop.example.test/de/produkt/bat/',
		);
		$question = 'Check [HX-10](' . self::CARD['url'] . ') and [BAT/5](' . $second['url'] . ').';
		$text     = $question . "\nBAT/5 · DLK-BAT5 · Energy 5 kWh\nHX-10 · DLK-HX10 · AC 10 kW\nKeep this note.";
		$turn     = ConversationDisplay::turn( 'assistant', $text, array( self::CARD, $second ) );
		$this->assertSame( "Check HX-10 and BAT/5.\nKeep this note.", $turn['content'] );
		$this->assertSame( 'DLK-HX10 · AC 10 kW', $turn['products'][0]['detail'] ?? null );
		$this->assertSame( 'DLK-BAT5 · Energy 5 kWh', $turn['products'][1]['detail'] ?? null );
		$this->assertSame( $second['url'], $turn['products'][1]['url'] );
	}

	/** No link is ever derived from arbitrary text, and customers' words stay intact. */
	public function test_literal_text_and_unmatched_evidence_stay_in_their_turn(): void {
		$text = "[HX-10](https://other.invalid/) <b>literal</b>\nHX-10 · DLK-HX10 · 3\n[HX-10](" . self::CARD['url'] . ')';
		$this->assertSame( $text, ConversationDisplay::turn( 'user', $text, array() )['content'] );
		$this->assertSame( $text, ConversationDisplay::turn( 'assistant', $text, array() )['content'] );
		$other = "2 × HX-10 · DLK-HX10 · 3\n[HX-10](https://other.invalid/) <b>literal</b>";
		$this->assertSame( $other, ConversationDisplay::turn( 'assistant', $other, array( self::CARD ) )['content'] );
	}

	/** Do not assign ambiguous details on a best guess or drop a repeated line. */
	public function test_ambiguous_models_and_different_skus_keep_their_text(): void {
		$line = "HX-10 · DLK-A · 9 kW\nHX-10 · DLK-B · 10 kW";
		foreach ( array( array( self::CARD, self::CARD ), array( self::CARD ) ) as $cards ) {
			$turn = ConversationDisplay::turn( 'assistant', $line, $cards );
			$this->assertSame( $line, $turn['content'] );
			$this->assertArrayNotHasKey( 'detail', $turn['products'][0] );
		}
	}
}

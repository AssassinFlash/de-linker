<?php
/**
 * Saved cards shared by the conversation copy and native mail tests.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Tests\Fixtures;

/** One completed turn with visible evidence and fields that must stay private. */
final class ConversationCards {
	/**
	 * The input to the same Thread::append used by the verified service callback.
	 *
	 * @return array{0:array<string,mixed>,1:array<string,mixed>}
	 */
	public static function turn(): array {
		$question = array(
			'role'  => 'user',
			'id'    => 'question',
			'parts' => array(
				array(
					'type' => 'text',
					'text' => 'Compare my list.',
				),
			),
		);
		$answer   = array(
			'role'  => 'assistant',
			'id'    => 'answer',
			'parts' => array(
				array(
					'type' => 'text',
					'text' => 'Check the rating.',
				),
				array(
					'type'       => 'tool-compare_ci_products',
					'toolCallId' => 'private-call-1',
					'state'      => 'output-available',
					'output'     => array(
						'rows' => array(
							array(
								'parameter' => 'Power',
								'values'    => array(
									'A' => '50 kW',
									'B' => '60 kW',
								),
							),
						),
					),
				),
				array(
					'type'       => 'tool-check_compatibility_and_docs',
					'toolCallId' => 'private-call-2',
					'state'      => 'output-available',
					'output'     => array(
						'summary'   => 'Check the rating.',
						'citations' => array(
							array(
								'title'    => 'Manual',
								'page_url' => 'https://shop.example.test/manual.pdf#page=9',
								'excerpt'  => 'private-excerpt',
							),
						),
					),
				),
				array(
					'type'       => 'tool-match_bom_or_nameplate',
					'toolCallId' => 'private-call-3',
					'state'      => 'output-available',
					'input'      => array( 'file' => 'private-file' ),
					'output'     => array(
						'items' => array(
							array(
								'product_id' => 37,
								'model'      => 'CHS2',
								'quantity'   => 3,
								'price_line' => 'private-price',
							),
						),
					),
				),
			),
		);
		return array( $question, $answer );
	}
}

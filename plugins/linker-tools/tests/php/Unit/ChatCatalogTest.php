<?php
/**
 * Keep the fast path limited to an unambiguous catalogue-only request.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Tests\Unit;

use Linker\Tools\Genie\ChatCatalog;
use WP_Mock;
use WP_Mock\Tools\TestCase;

/**
 * Current brand permission is server-owned.
 *
 * @covers \Linker\Tools\Genie\ChatCatalog
 */
final class ChatCatalogTest extends TestCase {
	/** A customer file, a multi-part query or a general question still uses the complete RAG manifest. */
	public function test_only_one_bare_published_brand_may_take_the_catalogue_path(): void {
		WP_Mock::userFunction(
			'get_terms',
			array(
				'return' => array( 'SAJ', 'GoodWe' ),
			)
		);
		$text     = array(
			'type' => 'text',
			'text' => ' SAJ ',
		);
		$messages = array(
			array(
				'role'  => 'user',
				'parts' => array( $text ),
			),
		);
		$this->assertSame( 'saj', ChatCatalog::brand( $messages ) );
		$messages[0]['parts'][] = array( 'type' => 'file' );
		$this->assertSame( '', ChatCatalog::brand( $messages ) );
		$messages[0]['parts'] = array( $text, $text );
		$this->assertSame( '', ChatCatalog::brand( $messages ) );
		$messages[0]['parts'] = array(
			array(
				'type' => 'text',
				'text' => 'SAJ backup',
			),
		);
		$this->assertSame( '', ChatCatalog::brand( $messages ) );
		$messages[0]['role'] = 'assistant';
		$this->assertSame( '', ChatCatalog::brand( $messages ) );
	}
}

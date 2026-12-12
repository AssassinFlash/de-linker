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

	/** The selected IDs, aliases and their authorised documents travel together. */
	public function test_scope_does_not_send_unrelated_catalogue_data(): void {
		$products  = array(
			array(
				'product_id'           => 17,
				'published_locale_ids' => array( 117 ),
			),
			array( 'product_id' => 21 ),
			array( 'product_id' => 34 ),
		);
		$documents = array(
			array(
				'document_id' => 'only',
				'product_ids' => array( 17 ),
			),
			array(
				'document_id' => 'both',
				'product_ids' => array( 21, 34 ),
			),
			array(
				'document_id' => 'other',
				'product_ids' => array( 34 ),
			),
		);
		$catalog   = array(
			'source_revision'        => 'complete',
			'compatibility_revision' => 'pairs',
			'products'               => $products,
			'documents'              => $documents,
		);
		$result    = array( 'qualified' => array( array( 'product_id' => 117 ), array( 'product_id' => 21 ) ) );
		$scoped    = ChatCatalog::scope( $catalog, $result );
		$this->assertSame( array( 17, 21 ), array_column( $scoped['products'], 'product_id' ) );
		$this->assertSame( array( 'only', 'both' ), array_column( $scoped['documents'], 'document_id' ) );
		$this->assertSame( 'complete', $scoped['source_revision'] );
		$this->assertSame( 'pairs', $scoped['compatibility_revision'] );
		$this->assertSame( $catalog, ChatCatalog::scope( $catalog, array( 'qualified' => array() ) ) );
		$this->assertSame( $catalog, ChatCatalog::scope( $catalog, array( 'qualified' => array( array( 'product_id' => 999 ) ) ) ) );
	}
}

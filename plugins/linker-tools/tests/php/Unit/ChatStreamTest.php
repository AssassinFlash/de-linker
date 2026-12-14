<?php
/**
 * Same-origin streaming boundaries.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Tests\Unit;

use Linker\Tools\Genie\ChatStream;
use WP_Mock;
use WP_Mock\Tools\TestCase;

/**
 * Verify request projection and transport constraints.
 *
 * @covers \Linker\Tools\Genie\ChatStream
 */
final class ChatStreamTest extends TestCase {

	/** Keep the provider's citation source and the Woo card on the same explicit file type. */
	public function test_forwarded_sheet_labels_preserve_the_source_and_never_promote_a_manual(): void {
		require_once dirname( __DIR__, 4 ) . '/linker-commerce/includes/Products/DocumentLabels.php';
		$question  = array(
			'id'    => 'q1',
			'role'  => 'user',
			'parts' => array(
				array(
					'type' => 'text',
					'text' => 'GW80K-ET-G10',
				),
			),
		);
		$documents = array();
		foreach ( array( 'Datenblatt', ' Datasheet ', 'manual', 'document' ) as $id => $type ) {
			$documents[] = array(
				'document_id'       => 'file-' . $id,
				'document_revision' => 'rev-' . $id,
				'product_ids'       => array( 4107 ),
				'url'               => 'https://example.org/' . $id . '.pdf',
				'blob_sha256'       => hash( 'sha256', (string) $id ),
				'type'              => $type,
				'role'              => 'datasheet',
			);
		}
		$context = array(
			'page_context' => array( 'product_id' => 4107 ),
			'publication'  => array(
				'source_revision' => 'fixed',
				'documents'       => $documents,
			),
		);
		$body    = ChatStream::payload( array( 'messages' => array( $question ) ), $context, 'de' );
		$this->assertNotNull( $body );
		$this->assertSame( $documents, $context['publication']['documents'] );
		$context['publication']['documents'][0]['type'] = 'datasheet';
		$context['publication']['documents'][1]['type'] = 'datasheet';
		$this->assertSame( $context, $body['server_context'] );
	}

	/** Browser-supplied history and model credentials never enter server context. */
	public function test_only_the_latest_question_and_authoritative_context_are_forwarded(): void {
		$question = array(
			'id'    => 'q2',
			'role'  => 'user',
			'parts' => array(
				array(
					'type' => 'text',
					'text' => 'SAJ',
				),
			),
		);
		$context  = array(
			'messages'     => array(),
			'page_context' => array( 'type' => 'product' ),
		);
		$body     = ChatStream::payload(
			array(
				'id'             => 'chat',
				'trigger'        => 'submit-message',
				'server_context' => array( 'user_context' => 'forged' ),
				'locale'         => 'en',
				'page_context'   => array( 'type' => 'draft' ),
				'messages'       => array(
					array(
						'role'  => 'assistant',
						'parts' => array(),
					),
					$question,
				),
			),
			$context,
			'de'
		);
		$this->assertNotNull( $body );
		$this->assertSame( $context, $body['server_context'] );
		$this->assertSame( 'de', $body['locale'] );
		$this->assertSame( array( $question ), $body['messages'] );
		$this->assertSame( 'product', $body['page_context']['type'] );
		$this->assertNull( ChatStream::payload( array( 'messages' => array( array( 'role' => 'assistant' ) ) ), $context, 'en' ) );
	}

	/** A missing IP certificate or a non-local plaintext service must never receive credentials. */
	public function test_insecure_or_ambiguous_targets_fail_closed(): void {
		WP_Mock::userFunction( 'wp_parse_url', array( 'return' => static fn( string $url ) => parse_url( $url ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Native fixture.
		$this->assertFalse( ChatStream::target( 'http://192.0.2.2:8443/genie' ) );
		$this->assertFalse( ChatStream::target( 'https://user:password@shop.example.test' ) );
		$this->assertFalse( ChatStream::target( 'https://192.0.2.2:8443/genie' ) );
		$this->assertTrue( ChatStream::target( 'http://127.0.0.1:8902' ) );
		$this->assertTrue( ChatStream::target( 'https://service.example.test/genie' ) );
	}

	/** Keep the compact brand selection for service-side validation, including translations. */
	public function test_only_a_standalone_brand_turn_narrows_the_catalogue(): void {
		$context  = array(
			'page_context'   => array( 'type' => 'home' ),
			'brand_query'    => 'brand',
			'brand_products' => array( 'qualified' => array( array( 'product_id' => 70 ) ) ),
			'publication'    => array(
				'source_revision' => 'retained',
				'products'        => array(
					array(
						'product_id'           => 7,
						'published_locale_ids' => array( 70 ),
					),
					array( 'product_id' => 8 ),
				),
				'documents'       => array(
					array( 'product_ids' => array( 7 ) ),
					array( 'product_ids' => array( 8 ) ),
				),
			),
		);
		$question = array(
			'id'    => 'q1',
			'role'  => 'user',
			'parts' => array(
				array(
					'type' => 'text',
					'text' => 'brand',
				),
			),
		);
		$input    = array( 'messages' => array( $question ) );
		$body     = ChatStream::payload( $input, $context, 'de' );
		$this->assertIsArray( $body );
		$catalog = $body['server_context']['publication'];
		$this->assertSame( 'retained', $catalog['source_revision'] );
		$this->assertSame( array( 7 ), array_column( $catalog['products'], 'product_id' ) );
		$this->assertSame( array( array( 7 ) ), array_column( $catalog['documents'], 'product_ids' ) );
		$context['messages'] = array( array( 'role' => 'assistant' ) );
		$reply               = ChatStream::payload( $input, $context, 'en' );
		$this->assertIsArray( $reply );
		$this->assertSame( $context, $reply['server_context'] );
	}
}

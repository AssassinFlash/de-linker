<?php
/**
 * Visible questions shared by journal, solution and engineering page graphs.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Storefront;

use WP_Post;

/** A page has one FAQ publisher, with the same visible pairs in document order. */
final class PageFaq {
	/**
	 * Visible question headings followed by their own answer paragraphs.
	 *
	 * @param WP_Post $post Journal entry.
	 * @return array<string,mixed>
	 * @phpstan-impure Reads the current SEOPress manual schema.
	 */
	public static function guide( WP_Post $post ): array {
		if ( ! str_contains( $post->post_content, 'lk-faq-list' ) || self::has_owner( $post ) ) {
			return array();
		}
		$xpath    = self::visible_content( $post );
		$headings = self::elements( $xpath, '//*[contains(concat(" ",normalize-space(@class)," "), " lk-faq-list ")]/h3' );
		$rows     = array();
		foreach ( $headings as $heading ) {
			$rows[] = array(
				'question' => trim( (string) $xpath->evaluate( 'string(.)', $heading ) ),
				'answer'   => trim( (string) $xpath->evaluate( 'string(following-sibling::*[1][self::p])', $heading ) ),
			);
		}
		return self::node( $rows );
	}

	/**
	 * The solution page's FAQ drawers, excluding equipment drawers and disclosure icons.
	 *
	 * @param WP_Post     $post Solution page.
	 * @param string|null $url Resolved canonical URL.
	 * @param string|null $lang Resolved language.
	 * @return array<string,mixed>
	 */
	public static function solution( WP_Post $post, ?string $url, ?string $lang ): array {
		if ( ! preg_match( '/\bid\s*=\s*(["\'])faq\1/i', $post->post_content ) || self::has_owner( $post ) ) {
			return array();
		}
		$xpath       = self::visible_content( $post );
		$decorations = self::elements( $xpath, '//*[@id="faq"]//span[contains(concat(" ",normalize-space(@class)," "), " app-disclosure ") or contains(concat(" ",normalize-space(@class)," "), " lk-faq-toggle ")]' );
		foreach ( $decorations as $element ) {
			$element->nodeValue = ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native DOM property.
		}
		$details = self::elements( $xpath, '//*[@id="faq"]//details' );
		$rows    = array();
		foreach ( $details as $drawer ) {
			$head    = $xpath->query( './summary', $drawer );
			$summary = false !== $head ? $head->item( 0 ) : null;
			if ( ! $summary instanceof \DOMElement ) {
				continue;
			}
			$drawer->removeChild( $summary );
			$rows[] = array(
				'question' => self::text( $summary ),
				'answer'   => self::text( $drawer ),
			);
		}
		if ( ! $rows ) {
			return array();
		}
		return self::node( $rows, ( $url ?? (string) get_permalink( $post ) ) . '#faq', $lang ?? SchemaPublisher::language() );
	}

	/**
	 * The same published records as the matrix, manufacturer or compliance template.
	 *
	 * @param WP_Post                                         $post Public page.
	 * @param string                                          $id   Canonical section URL.
	 * @param string                                          $lang Locale.
	 * @param array<int,array{question:string,answer:string}> $rows Published rows.
	 * @return array<string,mixed>
	 */
	public static function editorial( WP_Post $post, string $id, string $lang, array $rows ): array {
		return self::has_owner( $post ) ? array() : self::node( $rows, $id, $lang );
	}

	/**
	 * Check the current post and its manual, inline or block FAQ each time.
	 *
	 * @param WP_Post $post Page or article.
	 */
	private static function has_owner( WP_Post $post ): bool {
		if ( ! PageEntities::is_public( $post ) ) {
			return true;
		}
		foreach ( (array) get_post_meta( $post->ID, '_seopress_pro_schemas_manual', true ) as $schema ) {
			if ( 'faq' === ( $schema['_seopress_pro_rich_snippets_type'] ?? '' ) ) {
				return true;
			}
		}
		$content = $post->post_content;
		if ( str_contains( $content, 'wpseopress/faq-block' )
			&& ( has_block( 'wpseopress/faq-block', $post ) || has_block( 'wpseopress/faq-block-v2', $post ) ) ) {
			return true;
		}
		return false !== stripos( $content, '<script' ) && self::contains_faq( SchemaGraph::extract( $content )['scripts'] );
	}

	/**
	 * Recognize FAQ types on JSON-LD nodes, including lists, graphs and embedded entities.
	 *
	 * @param array<mixed> $node Decoded script or nested node.
	 */
	private static function contains_faq( array $node ): bool {
		foreach ( (array) ( $node['@type'] ?? array() ) as $type ) {
			if ( in_array( $type, array( 'FAQPage', 'https://schema.org/FAQPage', 'http://schema.org/FAQPage' ), true ) ) {
				return true;
			}
		}
		foreach ( $node as $key => $child ) {
			if ( '@context' !== $key && is_array( $child ) && self::contains_faq( $child ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Empty hidden branches in place so a heading cannot gain a different next sibling.
	 *
	 * @param WP_Post $post Opt-in post.
	 */
	private static function visible_content( WP_Post $post ): \DOMXPath {
		$document = new \DOMDocument();
		$document->loadHTML( '<meta charset="utf-8"><body>' . $post->post_content . '</body>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
		$xpath  = new \DOMXPath( $document );
		$style  = 'translate(normalize-space(@style),"ABCDEFGHIJKLMNOPQRSTUVWXYZ ","abcdefghijklmnopqrstuvwxyz")';
		$hidden = self::elements(
			$xpath,
			'//*[self::script or self::style or self::template or @hidden or @aria-hidden="true"'
			. ' or contains(concat(" ",normalize-space(@class)," "), " d-none ")'
			. ' or contains(' . $style . ',"display:none") or contains(' . $style . ',"visibility:hidden")]'
		);
		foreach ( $hidden as $element ) {
			$element->nodeValue = ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native DOM property.
		}
		return $xpath;
	}

	/**
	 * Only HTML elements can supply visible headings or answers.
	 *
	 * @param \DOMXPath $xpath    Parsed content.
	 * @param string    $selector Element selection.
	 * @return iterable<\DOMElement>
	 */
	private static function elements( \DOMXPath $xpath, string $selector ): iterable {
		$nodes = $xpath->query( $selector );
		foreach ( false !== $nodes ? $nodes : array() as $node ) {
			if ( $node instanceof \DOMElement ) {
				yield $node;
			}
		}
	}

	/**
	 * Normalize whitespace across inline markup.
	 *
	 * @param \DOMNode $element Summary or answer.
	 */
	private static function text( \DOMNode $element ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', $element->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native DOM property.
	}

	/**
	 * Remove duplicate pairs, keeping distinct answers to the same question.
	 *
	 * @param array<int,array{question:string,answer:string}> $rows Visible text.
	 * @param string                                          $id   Canonical section URL, omitted for journal entries.
	 * @param string                                          $lang Page language.
	 * @return array<string,mixed>
	 */
	private static function node( array $rows, string $id = '', string $lang = '' ): array {
		$seen      = array();
		$questions = array();
		foreach ( $rows as $row ) {
			$name = $row['question'];
			$text = $row['answer'];
			if ( '' === $name || '' === $text || isset( $seen[ $name ][ $text ] ) ) {
				continue;
			}
			$seen[ $name ][ $text ] = true;
			$questions[]            = array(
				'@type'          => 'Question',
				'name'           => $name,
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => $text,
				),
			);
		}
		if ( ! $questions ) {
			return array();
		}
		$node = array( '@type' => 'FAQPage' );
		if ( '' !== $id ) {
			$node['@id']        = $id;
			$node['inLanguage'] = $lang;
		}
		$node['mainEntity'] = $questions;
		return $node;
	}
}

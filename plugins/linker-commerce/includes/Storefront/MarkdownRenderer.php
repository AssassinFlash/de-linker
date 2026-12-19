<?php
/**
 * HTML to Markdown conversion for the public agent representation.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Storefront;

use Linker\Commerce\Presentation\PageUrls;

/** Converts rendered public HTML while removing private or interactive routes. */
final class MarkdownRenderer {
	/** Convert an HTML replacement to the cleaned Markdown representation.
	 *
	 * @param string|null $short Existing replacement.
	 * @param string      $html Rendered HTML.
	 */
	public static function convert( ?string $short, string $html ): string {
		if ( null !== $short ) {
			return $short;
		}
		$doc = new \DOMDocument();
		$doc->loadHTML( '<meta charset="utf-8"><body>' . $html . '</body>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
		return self::clean( self::node( $doc ) );
	}

	/** Build one GitHub-Flavored Markdown table row.
	 *
	 * @param string[] $cells Cell content.
	 */
	public static function row( array $cells ): string {
		$cells = array_map( static fn( string $cell ): string => str_replace( '|', '\\|', trim( (string) preg_replace( '/\s+/u', ' ', $cell ) ) ), $cells );
		return '| ' . implode( ' | ', $cells ) . ' |';
	}

	/** Remove unresolved shortcodes and frozen destinations from Markdown.
	 *
	 * @param string $text Markdown.
	 */
	public static function clean( string $text ): string {
		$text = (string) preg_replace( '/\[\/?(?:linker|lc)_[a-z0-9_]+[^\]]*\]/i', '', strip_shortcodes( $text ) );
		$text = (string) preg_replace_callback(
			'/\[[^\]\r\n]*\]\(([^)\s]+)\)/',
			static fn( array $link ): string => self::is_frozen( $link[1] ) ? '' : $link[0],
			$text
		);
		$text = (string) preg_replace( '/^[ \t]*-[ \t]*$/m', '', $text );
		return trim( (string) preg_replace( "/\n[ \t]*\n(?:[ \t]*\n)+/", "\n\n", $text ) );
	}

	/** Whether a link points to a frozen portal, configurator, cart, or Genie route.
	 *
	 * @param string $href Raw HTML href or Markdown link destination.
	 */
	public static function is_frozen( string $href ): bool {
		if ( ! preg_match(
			'~^(?:(?:https?:)?(//[^/?#]+(?:/[^/?#]+)*?))?/(?:(?:de/)?(?:solution-configurator|loesungskonfigurator|genie)|my-account|de/mein-konto|cart|de/loesungsentwurf)(?:/|[?#]|$)~i',
			trim( $href ),
			$parts
		) ) {
			return false;
		}
		if ( empty( $parts[1] ) ) {
			return true;
		}
		$site = (string) preg_replace( '~^https?:~i', '', rtrim( PageUrls::root(), '/' ) );
		return 0 === strcasecmp( $parts[1], $site );
	}

	// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHP DOM uses native camelCase properties.

	/** Render visible content in document order.
	 *
	 * @param \DOMNode $node HTML node.
	 */
	private static function node( \DOMNode $node ): string {
		if ( $node instanceof \DOMText ) {
			return (string) preg_replace( '/\s+/u', ' ', $node->textContent );
		}
		if ( $node instanceof \DOMElement ) {
			if ( $node->hasAttribute( 'hidden' ) || 'true' === $node->getAttribute( 'aria-hidden' ) || in_array( $node->tagName, array( 'script', 'style', 'svg', 'noscript', 'dialog', 'template', 'form', 'button' ), true ) ) {
				return '';
			}
			if ( 'a' === $node->tagName && self::is_frozen( $node->getAttribute( 'href' ) ) ) {
				return '';
			}
			if ( 'table' === $node->tagName ) {
				return self::table( $node );
			}
			if ( 'pre' === $node->tagName ) {
				return "\n\n```\n" . rtrim( $node->textContent ) . "\n```\n\n";
			}
		}
		$body = '';
		foreach ( $node->childNodes as $child ) {
			$piece = self::node( $child );
			if ( str_ends_with( $body, ')' ) && str_starts_with( $piece, '[' ) ) {
				$body .= ' ';
			}
			$body .= $piece;
		}
		$value = trim( $body );
		return match ( $node->nodeName ) {
			'h1', 'h2', 'h3', 'h4', 'h5', 'h6' => '' === $value ? '' : "\n\n" . str_repeat( '#', (int) substr( $node->nodeName, 1 ) ) . ' ' . $value . "\n\n",
			'a' => $node instanceof \DOMElement && '' !== esc_url_raw( $node->getAttribute( 'href' ) ) && '' !== $value ? '[' . $value . '](' . esc_url_raw( $node->getAttribute( 'href' ) ) . ')' : $body,
			'strong', 'b' => '' === $value ? '' : '**' . $value . '**',
			'em', 'i' => '' === $value ? '' : '*' . $value . '*',
			'code' => '`' . $body . '`',
			'dt' => '' === $value ? '' : "\n- **" . $value . '**: ',
			'dd' => '' === $value ? '' : $value . "\n",
			'li' => '' === $value ? '' : "\n- " . $value . "\n",
			'hr' => "\n\n---\n\n",
			'br' => "\n",
			'p', 'section', 'div', 'aside', 'article', 'details', 'summary', 'header', 'footer' => '' === $value ? '' : "\n" . $value . "\n",
			default => $body,
		};
	}

	/** Preserve cell boundaries and links in a GFM table.
	 *
	 * @param \DOMElement $table Rendered table.
	 */
	private static function table( \DOMElement $table ): string {
		$rows = array();
		foreach ( $table->getElementsByTagName( 'tr' ) as $row ) {
			$cells = array();
			foreach ( $row->childNodes as $cell ) {
				if ( in_array( $cell->nodeName, array( 'th', 'td' ), true ) ) {
					$cells[] = self::node( $cell );
				}
			}
			if ( $cells ) {
				$rows[] = self::row( $cells );
				if ( 1 === count( $rows ) ) {
					$rows[] = self::row( array_fill( 0, count( $cells ), '---' ) );
				}
			}
		}
		return "\n\n" . implode( "\n", $rows ) . "\n\n";
	}

	// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
}

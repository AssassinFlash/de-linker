<?php
/**
 * Public page and engineering representations for SEOPress.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Storefront;

use Linker\Commerce\Presentation\ComparePage;
use Linker\Commerce\Presentation\JournalTitles;
use Linker\Commerce\Presentation\PageUrls;
use Linker\Commerce\Presentation\ProductShortcodes;
use Linker\Commerce\Presentation\SeriesMatrix;
use Linker\Commerce\Products\CompatibilityIndex;
use Linker\Commerce\Products\Materials;
use Linker\Commerce\Products\Publication;
use Linker\Tools\Planner\Application;

/** Integrate structured content with the native Markdown negotiation and discovery endpoints. */
final class AgentMarkdown {
	public const B2B_DISCOVERY_DESCRIPTION = 'European B2B commercial and industrial battery energy storage systems (30 kW – 5 MWh), inverter-battery compatibility, and VDE-AR-N 4105 / 4110 grid compliance reference — Linker Technology GmbH';
	public const PUBLIC_MCP_ENDPOINT       = 'https://eu-bess-grid-mcp.srchesterjohn.workers.dev/mcp';

	/**
	 * Register SEOPress PRO representations and their discovery headers.
	 *
	 * @param ProductShortcodes $products Current catalogue presentation.
	 */
	public function register( ProductShortcodes $products ): void {
		add_filter( 'seopress_agent_ready_link_headers', array( $this, 'archive_links' ) );
		add_action( 'template_redirect', fn() => $this->serve_archive( $products ), 11 );
		add_filter( 'seopress_agent_ready_markdown_post_types', array( $this, 'markdown_post_types' ) );
		add_filter( 'seopress_agent_ready_html_to_markdown', array( $this, 'html_to_markdown' ), 10, 2 );
		add_filter( 'seopress_agent_ready_markdown_body', array( $this, 'markdown_body' ), 20, 2 );
		add_filter( 'seopress_agent_ready_home_markdown_body', array( $this, 'home_markdown_body' ), 20 );
		add_filter( 'seopress_agent_ready_a2a_agent_card', array( $this, 'a2a_card' ), 20 );
		add_filter( 'seopress_agent_ready_mcp_card', array( $this, 'mcp_card' ), 20 );
		add_filter( 'seopress_agent_ready_agent_skills', array( $this, 'clean_well_known_card' ), 20 );
	}

	/** Public HTML archives after WordPress resolves the main query. */
	private static function is_public_archive(): bool {
		return ! is_404() && ! is_feed() && (
			is_post_type_archive( 'product' ) || is_tax( array( 'product_cat', 'product_brand' ) )
			|| ( is_category() && array() !== ( new ArchiveSchema() )->blog_category_collection() )
		);
	}

	/** HTML address of this slice, including its active public filters. */
	private static function archive_url(): string {
		return remove_query_arg( 'format', get_pagenum_link( max( 1, (int) get_query_var( 'paged' ) ), false ) );
	}

	/**
	 * Advertise the alternate on catalogue and indexable journal archives.
	 *
	 * @param string[] $links SEOPress discovery headers.
	 * @return string[]
	 */
	public function archive_links( array $links ): array {
		if ( self::is_public_archive() ) {
			$links[] = '<' . esc_url_raw( add_query_arg( 'format', 'md', self::archive_url() ) ) . '>; rel="alternate"; type="text/markdown"';
		}
		return $links;
	}

	/**
	 * Serve the archive alternate after native pagination and canonical redirects.
	 *
	 * @param ProductShortcodes $products Current catalogue presentation.
	 */
	private function serve_archive( ProductShortcodes $products ): void {
		$method = $_SERVER['REQUEST_METHOD'] ?? 'GET'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Compare the HTTP verb.
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) || ! function_exists( 'seopress_agent_ready_prevent_page_caching' ) || ! self::is_public_archive() ) {
			return;
		}
		header( 'Vary: Accept', false );
		$accept = sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT'] ?? '' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only public representation selector.
		$format = isset( $_GET['format'] ) && is_string( $_GET['format'] ) ? sanitize_key( wp_unslash( $_GET['format'] ) ) : '';
		if ( false === stripos( $accept, 'text/markdown' ) && ! in_array( $format, array( 'md', 'markdown' ), true ) ) {
			return;
		}
		$url = self::archive_url();
		seopress_agent_ready_prevent_page_caching();
		nocache_headers();
		self::headers( $url );
		header( 'Content-Type: text/markdown; charset=utf-8' );
		if ( 'HEAD' !== $method ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Negotiated Markdown, never HTML.
			echo is_category() ? $this->journal_category_body( $url ) : $this->archive_body( $products, $url );
		}
		exit;
	}

	/**
	 * The journal's queried topic and published article cards, in native reading order.
	 *
	 * @param string $url HTML address of the current page.
	 */
	private function journal_category_body( string $url ): string {
		global $wp_query;
		$term = get_queried_object();
		$out  = array( '# ' . html_entity_decode( (string) single_cat_title( '', false ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), '> URL: ' . $url );
		if ( $term instanceof \WP_Term && '' !== $term->description ) {
			$out[] = $this->html_to_markdown( null, $term->description );
		}
		foreach ( $wp_query->posts as $post ) {
			if ( $post instanceof \WP_Post && 'publish' === $post->post_status && 'post' === $post->post_type ) {
				$out[] = '- [' . JournalTitles::label( $post ) . '](' . get_permalink( $post ) . ') · ' . get_the_date( '', $post );
			}
		}
		if ( $wp_query->max_num_pages > 1 ) {
			$out[] = $this->html_to_markdown( null, (string) paginate_links() );
		}
		return implode( "\n\n", $out ) . "\n";
	}

	/**
	 * Use the public catalogue roster and the same first-page editorial sections as the HTML archive.
	 *
	 * @param ProductShortcodes $products Current catalogue presentation.
	 * @param string            $url      HTML address.
	 */
	private function archive_body( ProductShortcodes $products, string $url ): string {
		$term = get_queried_object();
		$term = $term instanceof \WP_Term ? $term : null;
		$hub  = ArchiveHubs::for_term( $term );
		$full = null !== $hub && ArchiveHubs::is_first_page();
		$name = $full ? $hub['h1'] : ( $term->name ?? __( 'Products', 'linker-commerce' ) );
		$out  = array( '# ' . html_entity_decode( $name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), '> URL: ' . $url );
		if ( $full ) {
			foreach ( ArchiveHubs::hero_paragraphs( $hub['hero_lead'] ) as $paragraph ) {
				$out[] = $paragraph;
			}
			foreach ( $hub['kpi_pills'] as $kpi ) {
				$out[] = '- **' . $kpi['label'] . '**: ' . $kpi['value'];
			}
		} else {
			$out[] = $hub ? ArchiveHubs::meta_description( $hub ) : __( 'Search products or filter by category and project requirements.', 'linker-commerce' );
		}
		$items = array();
		foreach ( $products->visible_family_links() as $link ) {
			$items[] = '- [' . $link['name'] . '](' . $link['url'] . ')';
		}
		$out[] = $this->html_to_markdown( null, $products->products_family_count() );
		$out[] = implode( "\n", $items );
		$out[] = $this->html_to_markdown( null, SeriesMatrix::archive() . $products->products_family_pagination() . $products->archive_guides() . $products->archive_faqs() );
		return trim( implode( "\n\n", $out ) ) . "\n";
	}

	/**
	 * Enable the representation for publicly supplied products.
	 *
	 * @param string[] $types Existing SEOPress post types.
	 * @return string[]
	 */
	public function markdown_post_types( array $types ): array {
		if ( is_singular( 'page' ) && ( new PageIndexing() )->transaction() ) {
			return array_values( array_diff( $types, array( 'page' ) ) );
		}
		if ( is_singular( 'product' ) && ! Publication::published_ids( array( (int) get_queried_object_id() ), true ) ) {
			return array_values( array_diff( $types, array( 'product' ) ) );
		}
		return array_values( array_unique( array_merge( $types, array( 'product' ) ) ) );
	}

	/**
	 * Convert the rendered page body, including server-rendered engineering tables.
	 *
	 * @param string|null $short Existing replacement.
	 * @param string      $html Rendered HTML.
	 */
	public function html_to_markdown( ?string $short, string $html ): string {
		if ( null !== $short ) {
			return $short;
		}
		$doc = new \DOMDocument();
		$doc->loadHTML( '<meta charset="utf-8"><body>' . $html . '</body>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
		return self::clean( self::node( $doc ) );
	}

	// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHP DOM uses native camelCase properties.

	/**
	 * Render visible content in document order.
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
			'h1', 'h2', 'h3', 'h4', 'h5', 'h6' => "\n\n" . str_repeat( '#', (int) substr( $node->nodeName, 1 ) ) . ' ' . $value . "\n\n",
			'a' => $node instanceof \DOMElement && '' !== esc_url_raw( $node->getAttribute( 'href' ) ) && '' !== $value ? '[' . $value . '](' . esc_url_raw( $node->getAttribute( 'href' ) ) . ')' : $body,
			'strong', 'b' => '**' . $value . '**',
			'em', 'i' => '*' . $value . '*',
			'code' => '`' . $body . '`',
			'dt' => "\n- **" . $value . '**: ',
			'dd' => $value . "\n",
			'li' => "\n- " . $value . "\n",
			'hr' => "\n\n---\n\n",
			'br' => "\n",
			'p', 'section', 'div', 'aside', 'article', 'details', 'summary', 'header', 'footer' => '' === $value ? '' : "\n" . $value . "\n",
			default => $body,
		};
	}

	/**
	 * Preserve cell boundaries and links in a GFM table.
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

	/**
	 * A single GFM row from visible text or formatted links.
	 *
	 * @param string[] $cells Cell content.
	 */
	public static function row( array $cells ): string {
		$cells = array_map( static fn( string $cell ): string => str_replace( '|', '\\|', trim( (string) preg_replace( '/\s+/u', ' ', $cell ) ) ), $cells );
		return '| ' . implode( ' | ', $cells ) . ' |';
	}

	/**
	 * Remove unresolved LiveCanvas shortcodes from SEOPress excerpts and bodies.
	 *
	 * @param string $text Markdown.
	 */
	private static function clean( string $text ): string {
		$text = (string) preg_replace( '/\[\/?(?:linker|lc)_[a-z0-9_]+[^\]]*\]/i', '', strip_shortcodes( $text ) );
		return trim( (string) preg_replace( "/\n[ \t]*\n(?:[ \t]*\n)+/", "\n\n", $text ) );
	}

	/**
	 * Headers for the alternate representation.
	 *
	 * @param string $url Canonical HTML permalink.
	 */
	private static function headers( string $url ): void {
		if ( ! headers_sent() ) {
			header( 'X-Robots-Tag: noindex, follow' );
			if ( '' !== $url ) {
				header( 'Link: <' . esc_url_raw( $url ) . '>; rel="canonical"', false );
			}
		}
	}

	/**
	 * Clean the posts index when SEOPress handles a non-static homepage.
	 *
	 * @param string $markdown Native representation.
	 */
	public function home_markdown_body( string $markdown ): string {
		self::headers( PageUrls::home() );
		return self::clean( $markdown ) . "\n";
	}

	/**
	 * Supply the reviewed description or the published product data.
	 *
	 * @param string   $markdown Native page representation.
	 * @param \WP_Post $post Current public post.
	 */
	public function markdown_body( string $markdown, \WP_Post $post ): string {
		$url = (string) get_permalink( $post );
		self::headers( $url );
		if ( 'product' === $post->post_type ) {
			if ( ! Publication::published_ids( array( $post->ID ), true ) ) {
				return '';
			}
			$product = wc_get_product( $post->ID );
			return $product instanceof \WC_Product ? $this->product_markdown( $product ) : '';
		}
		if ( 'page' === $post->post_type && in_array( $post->post_name, array( 'solution-configurator', 'loesungskonfigurator' ), true ) ) {
			$title = html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$guide = $this->html_to_markdown( null, Application::static_guide() );
			return '# ' . $title . "\n\n> URL: " . $url . "\n> Last modified: " . get_post_modified_time( 'c', true, $post ) . "\n\n" . $guide . "\n";
		}
		$copy        = PageIndexing::guide_copy( $post );
		$description = $copy['description'] ?? (string) get_post_meta( $post->ID, '_seopress_titles_desc', true );
		if ( '' === trim( $description ) ) {
			$description = has_excerpt( $post ) ? get_the_excerpt( $post ) : wp_trim_words( wp_strip_all_tags( self::clean( $post->post_content ) ), 40 );
		}
		$description = self::clean( html_entity_decode( wp_strip_all_tags( $description, true ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		$markdown    = (string) preg_replace_callback( '/^> .*?\n(?=> URL:)/ms', static fn(): string => '> ' . $description . "\n", $markdown, 1 );
		if ( 'page' === $post->post_type ) {
			$table = match ( $post->post_name ) {
				'faq-download', 'faq-dokumente' => do_shortcode( '[linker_library_toolkit][linker_library_documents][linker_library_faq answers="all"]' ),
				'compare-products', 'produkte-vergleichen' => ( new ComparePage() )->public_table(),
				default => '',
			};
			if ( '' !== $table ) {
				$markdown .= "\n\n" . $this->html_to_markdown( null, $table );
			}
		}
		return self::clean( $markdown ) . "\n";
	}

	/**
	 * Human-readable specifications, release conditions and authorized document links.
	 *
	 * @param \WC_Product $product Public product.
	 */
	private function product_markdown( \WC_Product $product ): string {
		$id   = $product->get_id();
		$data = ( new ProductSchema() )->facts( $product );
		$view = new ProductView();
		$out  = array( '# ' . $data['name'], '', '> ' . $data['description'], '> URL: ' . $data['url'], '> Last modified: ' . get_post_modified_time( 'c', true, $id ), '' );
		$meta = array(
			__( 'Brand', 'linker-commerce' )    => $data['brand']['name'] ?? '',
			__( 'Model', 'linker-commerce' )    => $data['model'] ?? '',
			'SKU'                               => $data['sku'] ?? '',
			'MPN'                               => $data['mpn'] ?? '',
			__( 'Category', 'linker-commerce' ) => $data['category'] ?? '',
		);
		foreach ( $meta as $label => $value ) {
			if ( '' !== $value ) {
				$out[] = '- **' . $label . '**: ' . $value;
			}
		}
		$out[]  = "\n## " . __( 'Technical specifications', 'linker-commerce' );
		$groups = $view->spec_groups( $id );
		foreach ( $groups as $group ) {
			$out[] = "\n### " . $group['title'] . "\n";
			$out[] = self::row( array( __( 'Specification', 'linker-commerce' ), __( 'Value', 'linker-commerce' ) ) );
			$out[] = '| --- | --- |';
			foreach ( $group['rows'] as $row ) {
				$out[] = self::row( array( $row['label'], $row['value'] . ' ' . $row['unit'] . ' ' . $row['note'] ) );
			}
		}
		if ( ! empty( $data['additionalProperty'] ) ) {
			$out[] = '';
			$out[] = self::row( array( __( 'Engineering data', 'linker-commerce' ), __( 'Value', 'linker-commerce' ) ) );
			$out[] = '| --- | --- |';
			foreach ( $data['additionalProperty'] as $fact ) {
				$out[] = self::row( array( $fact['name'], (string) $fact['value'] . ' ' . ( $fact['unitText'] ?? '' ) ) );
			}
		}
		$pairs = CompatibilityIndex::for_product( $id )['compatible'];
		if ( $pairs ) {
			$out[] = "\n## " . __( 'Verified compatibility', 'linker-commerce' ) . "\n";
			$out[] = self::row( array( __( 'Model', 'linker-commerce' ), __( 'Release status', 'linker-commerce' ), __( 'Required accessory', 'linker-commerce' ), __( 'Conditions', 'linker-commerce' ) ) );
			$out[] = '| --- | --- | --- | --- |';
			foreach ( $pairs as $pair ) {
				$accessories = array_map( self::product_link( ... ), $pair['accessories'] );
				$out[]       = self::row( array( self::product_link( $pair ), 'released_with_accessory' === $pair['verdict'] ? __( 'Released with accessory', 'linker-commerce' ) : __( 'Released', 'linker-commerce' ), implode( ', ', $accessories ), implode( ' ', $pair['conditions'] ) ) );
			}
		}
		$documents = $view->downloads( $id );
		if ( $documents ) {
			$out[] = "\n## " . __( 'Manufacturer documentation', 'linker-commerce' ) . "\n";
			foreach ( $documents as $doc ) {
				$out[] = '- [' . Materials::localized_document_title( $doc['title'], null, $doc['url'] ) . '](' . $doc['url'] . ') · ' . trim( Materials::document_kind_label( Materials::document_kind( $doc['role'], $doc['type'] ) ) . ' ' . strtoupper( $doc['language'] ) );
			}
		}
		$out[] = "\n## " . __( 'Support & quotation', 'linker-commerce' ) . "\n";
		foreach ( array_merge( array( 'contact', 'solution-configurator', 'inverter-battery-compatibility' ), ComplianceHubs::paths() ) as $slug ) {
			$url = PageUrls::translated( $slug );
			if ( '' !== $url ) {
				$out[] = '- [' . get_the_title( url_to_postid( $url ) ) . '](' . $url . ')';
			}
		}
		return implode( "\n", $out ) . "\n";
	}

	/**
	 * Link to a published localized product.
	 *
	 * @param array<string,mixed> $item Release row.
	 */
	private static function product_link( array $item ): string {
		return '[' . $item['name'] . '](' . $item['url'] . ')';
	}

	/**
	 * Decode HTML transport entities and set the pure-B2B discovery description.
	 *
	 * @param array<string,mixed> $card Native discovery card.
	 * @return array<string,mixed>
	 */
	public function clean_well_known_card( array $card ): array {
		if ( isset( $card['name'] ) ) {
			$card['name'] = html_entity_decode( $card['name'], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}
		$card['description'] = self::B2B_DISCOVERY_DESCRIPTION;
		if ( isset( $card['serverInfo']['name'] ) ) {
			$card['serverInfo']['name'] = html_entity_decode( $card['serverInfo']['name'], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}
		return $card;
	}

	/**
	 * Focus the A2A Agent Card on European B2B commercial storage and grid compliance.
	 *
	 * @param array<string,mixed> $card Native A2A Agent Card.
	 * @return array<string,mixed>
	 */
	public function a2a_card( array $card ): array {
		$card           = $this->clean_well_known_card( $card );
		$root           = PageUrls::root();
		$card['skills'] = array(
			array(
				'id'          => 'search',
				'name'        => 'Search European B2B BESS equipment and grid compliance',
				'description' => 'Full-text search across commercial & industrial battery energy storage systems (30 kW – 5 MWh), hybrid inverters, compatibility declarations, and VDE-AR-N 4105 / 4110 compliance guides.',
				'tags'        => array( 'b2b-storage', 'c-and-i-bess', 'inverters', 'vde-ar-n-4105', 'vde-ar-n-4110', 'search' ),
				'examples'    => array( '?s=VDE-AR-N+4110', '?s=125+kW', '?s=GoodWe+compatibility' ),
			),
			array(
				'id'          => 'fetch-markdown',
				'name'        => 'Fetch technical specifications and compliance hubs as Markdown',
				'description' => 'Return any public product specification page, compatibility matrix, or VDE-AR-N 4105 / 4110 / ZEREZ / EnWG § 14a compliance hub as structured Markdown.',
				'tags'        => array( 'markdown', 'compatibility-matrix', 'vde-ar-n-4105', 'vde-ar-n-4110', 'zerez' ),
				'examples'    => array(
					$root . 'eu-grid-compliance/vde-ar-n-4105-vs-4110/?format=md',
					$root . 'inverter-battery-compatibility/?format=md',
				),
			),
			array(
				'id'          => 'engineering-feed',
				'name'        => 'Read machine-readable EU BESS engineering data',
				'description' => 'Retrieve published C&I inverter and battery specifications, released pairing verdicts, and grid-standard references from the live engineering feed and /llms-full.txt.',
				'tags'        => array( 'engineering-feed', 'llms-full', 'c-and-i-bess', 'vde-ar-n-4105', 'vde-ar-n-4110' ),
				'examples'    => array(
					rest_url( 'linker/v1/engineering-feed' ),
					$root . 'llms-full.txt',
				),
			),
		);
		return $card;
	}

	/**
	 * Register the site's two public engineering resources and public MCP server endpoint.
	 *
	 * @param array<string,mixed> $card Native MCP card.
	 * @return array<string,mixed>
	 */
	public function mcp_card( array $card ): array {
		$card = $this->clean_well_known_card( $card );
		$seen = array_column( $card['resources'], 'uri' );
		foreach ( array( array( 'llms-full', PageUrls::root() . 'llms-full.txt', 'text/plain' ), array( 'engineering-feed', rest_url( 'linker/v1/engineering-feed' ), 'application/json' ) ) as list( $name, $uri, $mime ) ) {
			if ( ! in_array( $uri, $seen, true ) ) {
				$card['resources'][] = array(
					'name'     => $name,
					'uri'      => $uri,
					'mimeType' => $mime,
				);
			}
		}
		$servers = isset( $card['servers'] ) && is_array( $card['servers'] ) ? $card['servers'] : array();
		$urls    = array_column( $servers, 'url' );
		if ( ! in_array( self::PUBLIC_MCP_ENDPOINT, $urls, true ) ) {
			$servers[] = array(
				'name'        => 'io.github.Linker-Technology-GmbH/eu-bess-grid-mcp',
				'title'       => 'EU C&I BESS Grid Compliance & Datasheet Reference',
				'transport'   => 'streamable-http',
				'url'         => self::PUBLIC_MCP_ENDPOINT,
				'repository'  => 'https://github.com/Linker-Technology-GmbH/eu-bess-grid-mcp',
				'description' => 'Read-only EU C&I BESS (30 kW – 5 MWh) grid compliance (VDE-AR-N 4105 / 4110), CN 2026 / ADR rules, and OEM compatibility reference.',
			);
		}
		$card['servers'] = $servers;
		return $card;
	}
}

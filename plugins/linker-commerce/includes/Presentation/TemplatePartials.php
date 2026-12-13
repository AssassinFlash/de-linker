<?php
/**
 * Native header and footer partials and their localized exports.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use WP_Post;

/** Only update an installed pair. The theme owns the partial assignments. */
final readonly class TemplatePartials {
	/**
	 * Bind the two native slugs for one partial.
	 *
	 * @param string $name English partial slug.
	 * @param string $fallback German slug used only without Polylang.
	 */
	private function __construct( private string $name, private string $fallback ) {}

	/** Header shared by all storefront pages. */
	public static function header(): self {
		return new self( 'header', 'kopfzeile' );
	}

	/** Footer shared by all storefront pages. */
	public static function footer(): self {
		return new self( 'footer', 'fuszeile' );
	}

	/**
	 * Resolve both localized exports.
	 *
	 * @return list<string> English export followed by its German edition.
	 */
	public function files(): array {
		return array(
			TemplateExports::path( 'partials/' . $this->name ),
			TemplateExports::path( 'partials/de/' . $this->name ),
		);
	}

	/**
	 * Refuse a missing or empty export before it can blank an installed partial.
	 *
	 * @param list<string>|null $files Explicit sources for header preflight.
	 * @return list<string>
	 * @throws \RuntimeException On a missing or empty source.
	 */
	public function require_files( ?array $files = null ): array {
		$files ??= $this->files();
		$this->read_pair( $files );
		return $files;
	}

	/**
	 * Validate both translations before updating either post. Sync writes the
	 * exact bytes checked here even when an update hook changes a source file.
	 *
	 * @param array<int,string> $files English and German sources in order.
	 * @return list<string> Validated partial contents.
	 * @throws \RuntimeException On a missing or empty source.
	 */
	private function read_pair( array $files ): array {
		if ( 2 !== count( $files ) || ! isset( $files[0], $files[1] ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Operator diagnostic.
			throw new \RuntimeException( ucfirst( $this->name ) . ' partial requires English and German sources.' );
		}
		$contents = array();
		foreach ( $files as $file ) {
			$html = Tokens::read( $file );
			if ( '' === trim( $html ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Operator diagnostic.
				throw new \RuntimeException( sprintf( '%s partial source is missing or empty: %s', ucfirst( $this->name ), $file ) );
			}
			$contents[] = $html;
		}
		return $contents;
	}

	/**
	 * The English post anchors the pair. A missing translation in a loaded
	 * Polylang group is an error even when an unrelated German slug exists.
	 *
	 * @return array{en?:int,de?:int}
	 * @throws \RuntimeException On an unresolved German twin.
	 */
	public function ids(): array {
		$english = $this->published_id( $this->name );
		if ( 0 === $english ) {
			return array();
		}
		$german = function_exists( 'pll_get_post' )
			? TemplatePosts::german_twin( $english )
			: $this->published_id( $this->fallback );
		if ( $german <= 0 ) {
			throw new \RuntimeException(
				sprintf(
					'German %1$s partial could not be resolved from English partial %2$d (pll_get_post de, fallback slug %3$s): refusing to report a %1$s sync that skipped a language.',
					$this->name, // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Operator diagnostic.
					$english, // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Operator diagnostic.
					$this->fallback // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Operator diagnostic.
				)
			);
		}
		return array(
			'en' => $english,
			'de' => $german,
		);
	}

	/**
	 * Find the first matching published partial.
	 *
	 * @param string $slug Published LiveCanvas partial.
	 */
	private function published_id( string $slug ): int {
		$query = array(
			'post_type'      => 'lc_partial',
			'post_status'    => 'publish',
			'name'           => $slug,
			'posts_per_page' => 1,
			'orderby'        => 'ID',
			'order'          => 'ASC',
		);
		if ( $this->name === $slug ) {
			$query['lang'] = '';
		}
		$posts = get_posts( $query );
		return isset( $posts[0] ) ? (int) $posts[0]->ID : 0;
	}

	/**
	 * Write only changed members of the installed pair.
	 *
	 * @param list<string>|null $files Header sources supplied by the caller.
	 * @return int Number of changed partials.
	 * @throws \RuntimeException When WordPress refuses a partial update.
	 */
	public function sync( ?array $files = null ): int {
		$ids = $this->ids();
		if ( array() === $ids ) {
			return 0;
		}
		$contents = $this->read_pair( $files ?? $this->files() );
		$updated  = 0;
		foreach ( $ids as $lang => $id ) {
			$html = $contents[ 'de' === $lang ? 1 : 0 ];
			$post = get_post( $id );
			if ( $post instanceof WP_Post && $post->post_content === $html ) {
				continue;
			}
			$result = wp_update_post(
				array(
					'ID'           => $id,
					'post_content' => wp_slash( $html ),
				),
				true
			);
			TemplatePosts::written_id( $result, ucfirst( $this->name ) . ' partial update failed' );
			++$updated;
		}
		return $updated;
	}
}

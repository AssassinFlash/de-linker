<?php
/**
 * Keeps a blog post's inline `<style>` rules as post meta and prints them.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use WP_Post;

/**
 * Moves inline `<style>` blocks out of post content into post meta, allows the
 * SVG and editorial markup blog posts use under kses, and prints the stored CSS
 * on single posts after WindPress's own styles.
 */
final class BlogPostStyles {

	/** Post meta key holding the post's sanitized CSS. */
	public const META_KEY = '_linker_post_css';

	/**
	 * Inline style properties kses permits in post content.
	 */
	private const INLINE_STYLE_PROPERTIES = array( 'list-style', 'overflow-wrap', 'overflow-x', 'table-layout', 'text-decoration-thickness', 'text-underline-offset', 'word-break' );

	/**
	 * Extra attributes allowed on editorial and SVG tags in post content.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private const POST_TAG_ATTRIBUTES = array(
		'svg'      => array(
			'xmlns'           => true,
			'viewbox'         => true,
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'width'           => true,
			'height'          => true,
			'class'           => true,
			'id'              => true,
			'style'           => true,
			'role'            => true,
			'aria-hidden'     => true,
			'aria-label'      => true,
			'focusable'       => true,
			'data-*'          => true,
		),
		'path'     => array(
			'd'               => true,
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'fill-rule'       => true,
			'clip-rule'       => true,
			'transform'       => true,
			'class'           => true,
			'style'           => true,
		),
		'circle'   => array(
			'cx'           => true,
			'cy'           => true,
			'r'            => true,
			'fill'         => true,
			'stroke'       => true,
			'stroke-width' => true,
			'class'        => true,
			'style'        => true,
		),
		'rect'     => array(
			'x'            => true,
			'y'            => true,
			'width'        => true,
			'height'       => true,
			'rx'           => true,
			'ry'           => true,
			'fill'         => true,
			'stroke'       => true,
			'stroke-width' => true,
			'transform'    => true,
			'class'        => true,
			'style'        => true,
		),
		'line'     => array(
			'x1'             => true,
			'y1'             => true,
			'x2'             => true,
			'y2'             => true,
			'stroke'         => true,
			'stroke-width'   => true,
			'stroke-linecap' => true,
			'class'          => true,
			'style'          => true,
		),
		'polyline' => array(
			'points'          => true,
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'class'           => true,
			'style'           => true,
		),
		'polygon'  => array(
			'points'          => true,
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'class'           => true,
			'style'           => true,
		),
		'g'        => array(
			'fill'         => true,
			'stroke'       => true,
			'stroke-width' => true,
			'transform'    => true,
			'class'        => true,
			'id'           => true,
			'style'        => true,
		),
		'input'    => array(
			'type'          => array(
				'required' => true,
				'values'   => array( 'radio', 'checkbox' ),
			),
			'name'          => true,
			'id'            => true,
			'class'         => true,
			'checked'       => true,
			'value'         => true,
			'disabled'      => true,
			'aria-label'    => true,
			'aria-controls' => true,
			'role'          => true,
			'data-*'        => true,
		),
		'img'      => array(
			'decoding'      => true,
			'fetchpriority' => true,
		),
		'details'  => array(
			'open' => true,
		),
		'label'    => array(
			'for' => true,
		),
	);

	/**
	 * Image dimensions read from local uploads files, keyed by absolute path.
	 *
	 * @var array<string, array{int, int}|false>
	 */
	private static array $upload_dimensions = array();

	/**
	 * Whether the single post's CSS was already printed on this request.
	 *
	 * @var bool
	 */
	private bool $printed = false;

	/**
	 * Extracted CSS waiting for the saved post ID, keyed by post ID (`0` for new inserts).
	 *
	 * @var array<int, array{css: string, explicit_meta: bool}>
	 */
	private array $pending_css = array();

	/** Adds the module's hooks. */
	public function register(): void {
		add_action( 'init', array( $this, 'register_meta' ) );
		add_filter( 'wp_insert_post_data', array( $this, 'extract_inline_styles' ), 5, 3 );
		add_action( 'wp_after_insert_post', array( $this, 'persist_extracted_styles' ), 5, 2 );
		add_filter( 'pre_kses', array( $this, 'filter_pre_kses_inputs' ), 10, 2 );
		add_filter( 'wp_kses_allowed_html', array( $this, 'allowed_post_html' ), 10, 2 );
		add_filter( 'safe_style_css', array( $this, 'allowed_inline_css' ) );
		add_action( 'a!windpress/core/runtime:enqueue_css_cache.after', array( $this, 'print_post_css' ), 20 );
		add_action( 'a!windpress/core/runtime:enqueue_play_cdn.after', array( $this, 'print_post_css' ), 20 );
		add_action( 'wp_head', array( $this, 'print_post_css' ), 1000010 );
		add_filter( 'the_content', array( $this, 'stamp_local_image_dimensions' ), 12 );
	}

	/**
	 * Adds width and height attributes to uploaded images that lack them.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function stamp_local_image_dimensions( string $content ): string {
		if ( false === stripos( $content, '<img' ) ) {
			return $content;
		}
		$uploads = wp_upload_dir();
		$basedir = rtrim( $uploads['basedir'], '/\\' );
		if ( '' === $basedir ) {
			return $content;
		}
		$tags = new \WP_HTML_Tag_Processor( $content );
		while ( $tags->next_tag( array( 'tag_name' => 'IMG' ) ) ) {
			$width  = $tags->get_attribute( 'width' );
			$height = $tags->get_attribute( 'height' );
			if ( is_string( $width ) && '' !== trim( $width ) && is_string( $height ) && '' !== trim( $height ) ) {
				continue;
			}
			$src = $tags->get_attribute( 'src' );
			if ( ! is_string( $src ) || '' === $src ) {
				continue;
			}
			$url_host  = wp_parse_url( $src, PHP_URL_HOST );
			$base_host = wp_parse_url( $uploads['baseurl'], PHP_URL_HOST );
			if ( is_string( $url_host ) && '' !== $url_host && ( ! is_string( $base_host ) || strtolower( $url_host ) !== strtolower( $base_host ) ) ) {
				continue;
			}
			$path = wp_parse_url( $src, PHP_URL_PATH );
			if ( ! is_string( $path ) ) {
				continue;
			}
			$marker = '/wp-content/uploads/';
			$offset = strpos( $path, $marker );
			if ( false === $offset ) {
				continue;
			}
			$relative = ltrim( rawurldecode( substr( $path, $offset + strlen( $marker ) ) ), '/' );
			if ( '' === $relative || str_contains( $relative, '..' ) || str_contains( $relative, "\0" ) || 1 !== preg_match( '~^\d{4}/\d{2}/[A-Za-z0-9._ -]+$~', $relative ) ) {
				continue;
			}
			$full = $basedir . '/' . $relative;
			if ( ! array_key_exists( $full, self::$upload_dimensions ) ) {
				$dimensions = false;
				$real_base  = realpath( $basedir );
				$real_file  = realpath( $full );
				if ( false !== $real_base && false !== $real_file
					&& str_starts_with( $real_file, rtrim( $real_base, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR )
					&& is_file( $real_file ) && is_readable( $real_file ) ) {
					$image = wp_getimagesize( $real_file );
					if ( is_array( $image ) && $image[0] > 0 && $image[1] > 0 ) {
						$dimensions = array( (int) $image[0], (int) $image[1] );
					}
				}
				self::$upload_dimensions[ $full ] = $dimensions;
			}
			$dimensions = self::$upload_dimensions[ $full ];
			if ( false === $dimensions ) {
				continue;
			}
			if ( ! is_string( $width ) || '' === trim( $width ) ) {
				$tags->set_attribute( 'width', (string) $dimensions[0] );
			}
			if ( ! is_string( $height ) || '' === trim( $height ) ) {
				$tags->set_attribute( 'height', (string) $dimensions[1] );
			}
		}
		return $tags->get_updated_html();
	}

	/** Clears the cached upload image dimensions. */
	public static function reset_dimension_cache(): void {
		self::$upload_dimensions = array();
	}

	/** Registers the post CSS meta field. */
	public function register_meta(): void {
		register_post_meta(
			'post',
			self::META_KEY,
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => array( self::class, 'sanitize_css' ),
				'auth_callback'     => static fn(): bool => current_user_can( 'edit_posts' ),
			)
		);
	}

	/**
	 * Strips disallowed `<input>` controls before `'post'`-context kses runs anywhere.
	 *
	 * @param string              $content      Content to filter through kses.
	 * @param array<mixed>|string $allowed_html Allowed HTML map or context name.
	 * @return string
	 */
	public function filter_pre_kses_inputs( string $content, mixed $allowed_html ): string {
		if ( 'post' !== $allowed_html || false === stripos( $content, '<input' ) ) {
			return $content;
		}
		return self::strip_disallowed_inputs( $content );
	}

	/**
	 * Sanitizes stored CSS while keeping combinators, at-rules and quoted content.
	 *
	 * @param mixed $value Value to sanitize.
	 * @return string
	 */
	public static function sanitize_css( mixed $value ): string {
		if ( ! is_string( $value ) && ! is_int( $value ) && ! is_float( $value ) ) {
			return '';
		}
		$css = (string) $value;
		$css = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $css );
		$css = (string) preg_replace( '~</?style\b[^>]*>~i', '', $css );
		do {
			$previous = $css;
			$css      = (string) preg_replace( '~(?:expression\s*\(|javascript\s*:|-moz-binding\s*:|@import\b[^;]*;?|<!--|-->)~i', '', $css );
			$css      = (string) preg_replace( '~</\s*(?:style|script)\b[^>]*>?~i', '', $css );
			$css      = (string) preg_replace( '~</\s*(?:style|script)~i', '', $css );
		} while ( $css !== $previous );
		return trim( $css );
	}

	/**
	 * Extracts inline `<style>` blocks before kses filters the post content.
	 *
	 * @param array<string, mixed> $data                Slashed post data.
	 * @param array<string, mixed> $postarr             Sanitized post array.
	 * @param array<string, mixed> $unsanitized_postarr Unsanitized post array.
	 * @return array<string, mixed>
	 */
	public function extract_inline_styles( array $data, array $postarr, array $unsanitized_postarr = array() ): array {
		if ( 'post' !== ( $data['post_type'] ?? '' ) ) {
			return $data;
		}
		if ( ( defined( 'WP_CLI' ) && WP_CLI ) || current_user_can( 'edit_posts' ) ) {
			$raw_source = $unsanitized_postarr['post_content'] ?? ( $postarr['post_content'] ?? null );
			$raw        = is_string( $raw_source ) ? wp_unslash( $raw_source ) : '';
			preg_match_all( '~<style\b[^>]*>(.*?)</style\s*>~is', $raw, $matches );
			if ( ! empty( $matches[1] ) ) {
				$extracted = self::sanitize_css( implode( "\n", $matches[1] ) );
				$explicit  = isset( $postarr['meta_input'] ) && is_array( $postarr['meta_input'] ) && array_key_exists( self::META_KEY, $postarr['meta_input'] );
				$post_id   = isset( $postarr['ID'] ) && is_numeric( $postarr['ID'] ) ? (int) $postarr['ID'] : 0;
				if ( '' !== $extracted ) {
					$this->pending_css[ $post_id ] = array(
						'css'           => $extracted,
						'explicit_meta' => $explicit,
					);
				}
				$clean                = (string) preg_replace( '~<style\b[^>]*>.*?</style\s*>\s*~is', '', $raw );
				$sanitized            = sanitize_post_field( 'post_content', wp_slash( $clean ), $post_id, 'db' );
				$data['post_content'] = is_string( $sanitized ) ? $sanitized : wp_slash( $clean );
			}
		}
		if ( false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' )
			&& isset( $data['post_content'] ) && is_string( $data['post_content'] )
			&& false !== stripos( $data['post_content'], '<input' ) ) {
			$data['post_content'] = wp_slash( self::strip_disallowed_inputs( wp_unslash( $data['post_content'] ) ) );
		}
		return $data;
	}

	/**
	 * Removes `<input>` tags other than radio and checkbox controls.
	 *
	 * @param string $html Post content.
	 * @return string
	 */
	public static function strip_disallowed_inputs( string $html ): string {
		do {
			$previous = $html;
			$html     = (string) preg_replace_callback(
				'~<input(?=[\s/>])[^>]*>?~is',
				static function ( array $matches ): string {
					$tag = $matches[0];
					if ( ! str_ends_with( $tag, '>' ) ) {
						return '';
					}
					$inner  = substr( $tag, 6, -1 );
					$length = strlen( $inner );
					$offset = 0;
					$types  = array();
					while ( $offset < $length ) {
						if ( 1 === preg_match( '/\G\s*\/?\s*$/s', $inner, $tail, 0, $offset ) ) {
							$offset = $length;
							break;
						}
						if ( 1 !== preg_match( '/\G\s+([a-zA-Z][a-zA-Z0-9_:-]*)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([a-zA-Z0-9_.:-]+)))?/s', $inner, $attr, 0, $offset ) ) {
							return '';
						}
						$offset += strlen( $attr[0] );
						if ( 'type' === strtolower( $attr[1] ) ) {
							$val     = $attr[2] ?? '';
							$val     = '' !== $val ? $val : ( $attr[3] ?? '' );
							$val     = '' !== $val ? $val : ( $attr[4] ?? '' );
							$types[] = strtolower( $val );
						}
					}
					if ( $offset !== $length || array() === $types ) {
						return '';
					}
					foreach ( $types as $type ) {
						if ( 'radio' !== $type && 'checkbox' !== $type ) {
							return '';
						}
					}
					return $tag;
				},
				$html
			);
		} while ( $html !== $previous );
		return $html;
	}

	/**
	 * Saves the CSS extracted during the post save.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Saved post.
	 */
	public function persist_extracted_styles( int $post_id, WP_Post $post ): void {
		if ( 'post' !== $post->post_type || false !== wp_is_post_revision( $post_id ) || false !== wp_is_post_autosave( $post_id ) || array() === $this->pending_css ) {
			return;
		}
		$matched_key = array_key_exists( $post_id, $this->pending_css ) ? $post_id : 0;
		$entry       = $this->pending_css[ $matched_key ] ?? null;
		if ( null === $entry ) {
			return;
		}
		unset( $this->pending_css[ $matched_key ] );
		if ( true === $entry['explicit_meta'] ) {
			return;
		}
		$existing = self::sanitize_css( get_post_meta( $post_id, self::META_KEY, true ) );
		if ( '' === $existing || str_contains( $entry['css'], $existing ) ) {
			$merged = $entry['css'];
		} elseif ( str_contains( $existing, $entry['css'] ) ) {
			$merged = $existing;
		} else {
			$merged = $existing . "\n" . $entry['css'];
		}
		update_post_meta( $post_id, self::META_KEY, wp_slash( $merged ) );
	}

	/**
	 * Adds the SVG and editorial attributes blog posts use to allowed post HTML.
	 *
	 * @param array<string, mixed> $tags    Allowed tags and attributes.
	 * @param string               $context kses context.
	 * @return array<string, mixed>
	 */
	public function allowed_post_html( array $tags, string $context ): array {
		if ( 'post' !== $context ) {
			return $tags;
		}
		foreach ( self::POST_TAG_ATTRIBUTES as $tag => $attributes ) {
			$existing     = $tags[ $tag ] ?? array();
			$tags[ $tag ] = array_merge( is_array( $existing ) ? $existing : array(), $attributes );
		}
		return $tags;
	}

	/**
	 * Adds the CSS properties blog posts use to kses's safe style list.
	 *
	 * @param string[] $styles Safe CSS property names.
	 * @phpstan-param list<string> $styles
	 * @return string[]
	 * @phpstan-return list<string>
	 */
	public function allowed_inline_css( array $styles ): array {
		return array_values( array_unique( array_merge( $styles, self::INLINE_STYLE_PROPERTIES ) ) );
	}

	/** Prints the single post's stored CSS once per request. */
	public function print_post_css(): void {
		if ( $this->printed || ! is_singular( 'post' ) ) {
			return;
		}
		$post_id = get_queried_object_id();
		if ( $post_id <= 0 ) {
			return;
		}
		$this->printed = true;
		$css           = self::sanitize_css( get_post_meta( $post_id, self::META_KEY, true ) );
		if ( '' === $css ) {
			return;
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized CSS rules; esc_html() would corrupt child combinators (>) and quoted pseudo-element content.
		echo '<style id="linker-post-css">' . $css . "</style>\n";
	}
}

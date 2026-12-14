<?php
/**
 * Language-aware destinations for navigation created by saved legal documents.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

/** Supplies native page URLs; the browser handles the generated links. */
final class LegalNavigation {

	/**
	 * Whether wpautop was removed for the current legal document.
	 *
	 * @var bool
	 */
	private static bool $restoring_wpautop = false;

	/** Registers the document's interaction asset and content guard. */
	public static function register(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_filter( 'the_content', array( self::class, 'protect_markup' ), 0 );
		add_filter( 'the_content', array( self::class, 'restore_wpautop' ), 11 );
	}

	/**
	 * Keep saved legal markup from receiving wpautop's stray paragraph tags.
	 *
	 * @param string $content Post content.
	 */
	public static function protect_markup( string $content ): string {
		if ( str_contains( $content, 'id="tv-legal"' ) && false !== has_filter( 'the_content', 'wpautop' ) ) {
			remove_filter( 'the_content', 'wpautop' );
			self::$restoring_wpautop = true;
		}
		return $content;
	}

	/**
	 * Restore wpautop after the saved legal document has rendered.
	 *
	 * @param string $content Post content.
	 */
	public static function restore_wpautop( string $content ): string {
		if ( self::$restoring_wpautop ) {
			self::$restoring_wpautop = false;
			add_filter( 'the_content', 'wpautop' );
		}
		return $content;
	}

	/** Legal scripts create their links after server-side localization has run. */
	public static function enqueue(): void {
		$post = get_post();
		if ( ! is_page() || ! $post instanceof \WP_Post || ! str_contains( $post->post_content, 'id="tv-legal"' ) ) {
			return;
		}
		$routes = array();
		foreach ( array( 'imprint', 'privacy-policy', 'terms-of-sale', 'refund-returns' ) as $slug ) {
			$url = PageUrls::translated( $slug );
			if ( '' !== $url ) {
				$routes[ '/' . $slug . '/' ] = $url;
			}
		}
		$file = dirname( __DIR__, 2 ) . '/assets/legal-navigation.js';
		wp_enqueue_script( 'linker-legal-navigation', plugins_url( 'assets/legal-navigation.js', dirname( __DIR__, 2 ) . '/linker-commerce.php' ), array(), AssetVersion::of( $file ), true );
		wp_add_inline_script( 'linker-legal-navigation', 'window.LinkerLegalRoutes = ' . wp_json_encode( $routes ) . ';', 'before' );
	}
}

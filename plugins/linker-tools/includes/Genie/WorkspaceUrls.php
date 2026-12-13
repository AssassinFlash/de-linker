<?php
/**
 * Resolve localized workspace and account pages for links and mail.
 *
 * @package Linker\Tools
 */

declare( strict_types = 1 );

namespace Linker\Tools\Genie;

/** Resolve localized workspace and account pages for links and mail. */
final class WorkspaceUrls {

	/**
	 * Genie's full page in one language: the English page at /genie/, its
	 * Polylang twin for German (/de/genie/ when the twin is missing).
	 *
	 * @param string $lang `en` or `de`.
	 */
	public static function workspace_url_for( string $lang ): string {
		return self::page_url_for( 'genie', $lang );
	}

	/**
	 * One of the site's own pages in a language: its Polylang twin when it
	 * has one, the language's own path otherwise. A plugin that runs without
	 * the language layer still answers its interface language's address.
	 *
	 * @param string $slug Page path.
	 * @param string $lang `en` or `de`.
	 */
	public static function page_url_for( string $slug, string $lang ): string {
		if ( function_exists( 'get_page_by_path' ) && function_exists( 'pll_get_post' ) ) {
			$page = get_page_by_path( $slug );
			if ( $page instanceof \WP_Post ) {
				$id   = 'en' === $lang ? (int) $page->ID : (int) pll_get_post( (int) $page->ID, $lang );
				$link = $id > 0 ? get_permalink( $id ) : false;
				if ( is_string( $link ) && '' !== $link ) {
					return $link;
				}
			}
		}
		$path = ( 'en' === $lang ? '/' : '/' . $lang . '/' ) . $slug . '/';
		return (string) home_url( $path );
	}
}

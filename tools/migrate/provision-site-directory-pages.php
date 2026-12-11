<?php
/**
 * Create or synchronize the published English and German site directory.
 * Run with wp eval-file tools/migrate/provision-site-directory-pages.php.
 *
 * @package Linker\Commerce
 */

use Linker\Commerce\Mail\NativeTransaction;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

// Polylang stores translation pairs as terms. Keep this CLI run's cache refresh URL-specific.
foreach ( array( 'create_term', 'edit_terms', 'delete_term' ) as $linker_commerce_term_hook ) {
	remove_action( $linker_commerce_term_hook, 'LiteSpeed\Purge::purge_all' );
}

$linker_commerce_directory_editions = array(
	'en' => array( 'sitemap', 'Site Directory', 'Complete directory of European solar-plus-storage solutions, EU grid connection guides, compatibility matrices, all 34 equipment series and technical guides.' ),
	'de' => array( 'seitenverzeichnis', 'Seitenverzeichnis', 'Vollständiges Seitenverzeichnis aller Systemlösungen, EU-Netzanschluss-Leitfäden, Kompatibilitätslisten, 34 Referenz-Geräteserien und Praxisleitfäden.' ),
);

$linker_commerce_directory_receipt = NativeTransaction::run(
	static function () use ( $linker_commerce_directory_editions ): array {
		$ids     = array(
			'en' => 0,
			'de' => 0,
		);
		$changed = array();
		foreach ( $linker_commerce_directory_editions as $lang => list( $slug, $title, $description ) ) {
			$page = get_page_by_path( $slug, OBJECT, array( 'page' ) );
			if ( $page && pll_get_post_language( $page->ID ) !== $lang ) {
				throw new RuntimeException( 'Directory slug belongs to another language: ' . esc_html( $slug ) );
			}
			$fields = array(
				'post_type'     => 'page',
				'post_name'     => $slug,
				'post_title'    => $title,
				'post_content'  => '[linker_site_directory]',
				'post_status'   => 'publish',
				'post_password' => '',
			);
			$id     = $page ? (int) $page->ID : 0;
			if ( ! $page || array_diff_assoc( $fields, $page->to_array() ) ) {
				// Both reviewed editions are supplied here; skip queuing an automatic translation.
				$id = $page ? wp_update_post( wp_slash( $fields + array( 'ID' => $id ) ), true, false ) : wp_insert_post( wp_slash( $fields ), true, false );
				if ( is_wp_error( $id ) ) {
					throw new RuntimeException( esc_html( $id->get_error_message() ) );
				}
				$changed[ $lang ] = true;
			}
			if ( pll_get_post_language( $id ) !== $lang ) {
				pll_set_post_language( $id, $lang );
				$changed[ $lang ] = true;
			}
			foreach ( array(
				'_wp_page_template'      => 'page-templates/empty.php',
				'_seopress_titles_title' => $title . ' | Linker',
				'_seopress_titles_desc'  => $description,
			) as $key => $value ) {
				if ( get_post_meta( $id, $key, true ) !== $value ) {
					update_post_meta( $id, $key, wp_slash( $value ) );
					$changed[ $lang ] = true;
				}
			}
			foreach ( array( '_seopress_robots_index', '_seopress_robots_follow', '_seopress_robots_canonical', '_seopress_redirections_enabled' ) as $key ) {
				if ( delete_post_meta( $id, $key ) ) {
					$changed[ $lang ] = true;
				}
			}
			if ( get_post_field( 'post_name', $id ) !== $slug || pll_get_post_language( $id ) !== $lang ) {
				throw new RuntimeException( 'WordPress did not resolve the requested directory: ' . esc_html( $slug ) );
			}
			$ids[ $lang ] = $id;
		}
		if ( (int) pll_get_post( $ids['en'], 'de' ) !== $ids['de'] || (int) pll_get_post( $ids['de'], 'en' ) !== $ids['en'] ) {
			pll_save_post_translations( $ids );
			$changed['translations'] = true;
		}
		if ( (int) pll_get_post( $ids['en'], 'de' ) !== $ids['de'] || (int) pll_get_post( $ids['de'], 'en' ) !== $ids['en'] ) {
			throw new RuntimeException( 'Could not pair the two site directories.' );
		}
		return array(
			'ids'     => $ids,
			'changed' => array_keys( $changed ),
		);
	}
);
echo wp_json_encode( $linker_commerce_directory_receipt, JSON_THROW_ON_ERROR ) . "\n";

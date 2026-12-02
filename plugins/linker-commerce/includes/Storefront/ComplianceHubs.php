<?php
/**
 * European grid-connection guides, their localized pages and published equipment.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Storefront;

use Linker\Commerce\Presentation\DirectInquiryLink;
use Linker\Commerce\Presentation\PageUrls;
use Linker\Commerce\Products\Materials;
use Linker\Commerce\Products\Publication;
use Linker\Commerce\Products\SelectionFacts;

/** One edition of the checked register, filing guidance and product references. */
final class ComplianceHubs {
	/**
	 * Read a bundled edition once per request.
	 *
	 * @param string $name Pack basename.
	 * @return array<string,mixed>
	 */
	private static function data( string $name ): array {
		static $files = array();
		if ( ! isset( $files[ $name ] ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local immutable publication data.
			$files[ $name ] = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/data/' . $name . '.json' ), true, 512, JSON_THROW_ON_ERROR );
		}
		return $files[ $name ];
	}

	/** The native page definitions used by the Polylang migration.
	 *
	 * @return array<string,array<string,array<string,string>>>
	 */
	public static function definitions(): array {
		return self::data( 'compliance-page-content' )['pages'];
	}

	/**
	 * Reviewed heading for the guide at the native page's localized path.
	 *
	 * @param \WP_Post $post Public page used by the inquiry link.
	 */
	public static function title_for_page( \WP_Post $post ): string {
		$pages = self::definitions();
		foreach ( $pages as $topic => $editions ) {
			foreach ( $editions as $lang => $edition ) {
				if ( $post->post_name !== $edition['slug'] ) {
					continue;
				}
				$path = 'overview' === $topic ? $edition['slug'] : $pages['overview'][ $lang ]['slug'] . '/' . $edition['slug'];
				if ( get_page_uri( $post ) === $path ) {
					return $edition['title'];
				}
			}
		}
		return '';
	}

	/** English page paths used by the site's bilingual machine-readable directories.
	 *
	 * @return list<string>
	 */
	public static function paths(): array {
		$parent = self::definitions()['overview']['en']['slug'];
		$paths  = array( $parent );
		foreach ( self::data( 'eu-grid-compliance-hubs-4-en-de' )['hubs'] as $topic ) {
			$paths[] = $topic['slug_en'];
		}
		return $paths;
	}

	/**
	 * WordPress resolves the hierarchical English source path before selecting its twin.
	 *
	 * @param string $topic Topic ID or overview.
	 * @param string $lang  Page language.
	 */
	public static function url( string $topic, string $lang ): string {
		$pages = self::definitions();
		$path  = $pages['overview']['en']['slug'];
		if ( 'overview' !== $topic ) {
			$path .= '/' . $pages[ $topic ]['en']['slug'];
		}
		return PageUrls::translated( $path, $lang );
	}

	/**
	 * Localized links to the selected grid-connection guides.
	 *
	 * @param string[] $topics Topic IDs from the compliance pack.
	 * @param string   $lang Page language.
	 * @return list<array{name:string,url:string}>
	 */
	public static function links( array $topics, string $lang ): array {
		$cards = self::data( 'compliance-page-content' )['cards'][ $lang ];
		$links = array();
		foreach ( $topics as $topic ) {
			$url = self::url( $topic, $lang );
			if ( '' !== $url ) {
				$links[] = array(
					'name' => $cards[ $topic ]['short'],
					'url'  => $url,
				);
			}
		}
		return $links;
	}

	/**
	 * Cards for the four topic guides, without reading the product manifest.
	 *
	 * @param string $lang Page language.
	 * @return array<string,array<string,mixed>>
	 */
	public static function all( string $lang ): array {
		$cards = array();
		foreach ( self::data( 'eu-grid-compliance-hubs-4-en-de' )['hubs'] as $topic ) {
			$id           = $topic['id'];
			$cards[ $id ] = self::data( 'compliance-page-content' )['cards'][ $lang ][ $id ] + array(
				'id'    => $id,
				'title' => $topic[ $lang ]['title'],
				'url'   => self::url( $id, $lang ),
			);
		}
		return $cards;
	}

	/**
	 * Localized technical copy shared by the visible guide and its head graph.
	 *
	 * @param string $topic Topic ID.
	 * @param string $lang  Page language.
	 * @return array<string,mixed>|null
	 */
	public static function copy( string $topic, string $lang ): ?array {
		$editorial = self::data( 'compliance-page-content' );
		if ( 'overview' === $topic ) {
			$hub               = $editorial['overview'][ $lang ];
			$zerez             = array_column( self::data( 'eu-grid-compliance-hubs-4-en-de' )['hubs'], null, 'id' )['zerez-id-nelev-4'][ $lang ];
			$hub['tables']     = $zerez['tables'];
			$hub['disclaimer'] = $zerez['disclaimer'];
			return $hub;
		}
		foreach ( self::data( 'eu-grid-compliance-hubs-4-en-de' )['hubs'] as $row ) {
			if ( $topic === $row['id'] ) {
				$hub = array_replace_recursive( $row[ $lang ], $editorial['revisions'][ $topic ][ $lang ] ?? array() );
				return $hub + array(
					'lead_paragraphs'   => ArchiveHubs::hero_paragraphs( $hub['lead'] ),
					'checklist'         => $editorial['checklists'][ $topic ][ $lang ],
					'referenced_models' => $row['referenced_models'],
					'hosted_pdf_urls'   => $row['hosted_pdf_urls'],
				);
			}
		}
		return null;
	}

	/**
	 * Assemble the guide using the products and PDFs released in one publication read.
	 *
	 * @param string                   $topic Topic ID.
	 * @param string                   $lang  Page language.
	 * @param array<string,mixed>|null $manifest Current product publication.
	 * @return array<string,mixed>|null
	 */
	public static function find( string $topic, string $lang, ?array $manifest = null ): ?array {
		$hub = self::copy( $topic, $lang );
		if ( null === $hub ) {
			return null;
		}
		$manifest    ??= Publication::manifest();
		$hub['models'] = self::resolve_models( $hub['referenced_models'], $lang, $manifest );
		$hub['pdfs']   = self::resolve_pdfs( $hub['hosted_pdf_urls'], $lang, $manifest );
		return $hub;
	}

	/**
	 * Parent reference, with its twelve-series grid evidence table.
	 *
	 * @param string $lang Page language.
	 * @return array<string,mixed>
	 */
	public static function overview( string $lang ): array {
		return (array) self::copy( 'overview', $lang );
	}

	/**
	 * Resolve the exact active nameplate in its published language.
	 *
	 * @param string[]            $codes Model codes in editorial order.
	 * @param string              $lang Page language.
	 * @param array<string,mixed> $manifest Current publication.
	 * @return list<array<string,mixed>>
	 */
	public static function resolve_models( array $codes, string $lang, array $manifest ): array {
		$index = array();
		foreach ( $manifest['products'] as $product ) {
			$key           = strtoupper( (string) preg_replace( '/\s+/', '', $product['model'] ) );
			$index[ $key ] = $product;
		}
		$models = array();
		foreach ( $codes as $code ) {
			$record = $index[ strtoupper( (string) preg_replace( '/\s+/', '', $code ) ) ] ?? null;
			$id     = (int) ( $record['locale_product_ids'][ $lang ] ?? 0 );
			$item   = $id ? wc_get_product( $id ) : false;
			if ( ! $item instanceof \WC_Product ) {
				continue;
			}
			$facts  = SelectionFacts::for_product( $id );
			$rating = is_float( $facts->ac_power_kw ) ? $facts->ac_power_kw . ' kW' : '';
			if ( is_float( $facts->nominal_kwh ) ) {
				$rating .= ( '' !== $rating ? ' / ' : '' ) . $facts->nominal_kwh . ' kWh';
			}
			$context  = DirectInquiryLink::context( 'compliance-model', $item );
			$models[] = array(
				'context'   => $context,
				'model'     => $code,
				'title'     => $context['title'],
				'brand'     => $record['brand'],
				'sku'       => $context['sku'],
				'url'       => $context['url'],
				'thumb_url' => $context['thumb_url'],
				'rating'    => 'de' === $lang ? str_replace( '.', ',', $rating ) : $rating,
				'status'    => self::model_status( $code ),
			);
		}
		return $models;
	}

	/** Document evidence available for a named model family.
	 *
	 * @param string $model Nameplate model.
	 */
	public static function model_status( string $model ): string {
		return match ( true ) {
			in_array( $model, array( 'L260-OMNI', 'GW5K-EHA-G20' ), true ) => 'blocked_de',
			str_contains( $model, 'ETR-G10' ) => 'ptcer',
			(bool) preg_match( '/^(?:H2-|HS2-|HS3-)/', $model ) => 'zerez_pdf_inquiry',
			str_ends_with( $model, '-HT' ) => 'ht',
			str_starts_with( $model, 'CHS2-' ) => 'chs2',
			(bool) preg_match( '/ETA-G20|ET-10|ET-G10|ESA-LCN/', $model ) => 'hosted_vde',
			default => '',
		};
	}

	/**
	 * Only release a capsule if the current manifest contains its upload.
	 *
	 * @param string[]            $urls Referenced OEM URLs.
	 * @param string              $lang Page language.
	 * @param array<string,mixed> $manifest Current publication.
	 * @return list<array{url:string,title:string}>
	 */
	public static function resolve_pdfs( array $urls, string $lang, array $manifest ): array {
		$docs = array();
		foreach ( $manifest['documents'] as $doc ) {
			$docs[ (string) wp_parse_url( $doc['url'], PHP_URL_PATH ) ] = $doc;
		}
		$out = array();
		foreach ( $urls as $url ) {
			$doc = $docs[ (string) wp_parse_url( $url, PHP_URL_PATH ) ] ?? null;
			if ( $doc ) {
				$out[] = array(
					'url'   => $doc['url'],
					'title' => Materials::localized_document_title( $doc['title'], 'de' === $lang, $doc['url'] ),
				);
			}
		}
		return $out;
	}

	/**
	 * Status words as printed in the engineering tables.
	 *
	 * @param string $text Table cell.
	 */
	public static function classify_status( string $text ): ?string {
		return match ( true ) {
			(bool) preg_match( '/blocked for de|nicht für de|do not specify|not listed in zerez|kein aktiver (?:deutscher )?zerez-eintrag|outside (?:german )?zerez scope|außerhalb des deutschen zerez|project-specific (?:austrian|swiss|danish)|projektbezogene (?:österreichische|schweizer|dänische)/iu', $text ) => 'blocked',
			(bool) preg_match( '/^(?:aligned|deckungsgleich):/iu', $text ) => 'verified',
			(bool) preg_match( '/active in zerez|im zerez aktiv|on inquiry|auf Projektanfrage|ptcer|pending|offen|UN 348[01]|boundary|Grenze/iu', $text ) => 'caution',
			(bool) preg_match( '/full 4105|komplett|non-dangerous|kein gefahrgut/iu', $text ) => 'verified',
			default => null,
		};
	}
}

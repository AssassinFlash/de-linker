<?php
/**
 * Manufacturer document editions, names and descriptions.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Products;

/** File labels are immutable per request. Reviewed option values follow the current Woo read. */
final class DocumentLabels {

	/**
	 * Reviewed display labels, keyed by the manufacturer's file in uploads.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $document_titles = null;

	/**
	 * Option written by tools/migrate/de-document-descriptions.php. Values are
	 * existing reviewed German titles, keyed by the exact English string.
	 */
	public const DE_DOCUMENT_TITLES = 'linker_de_document_titles';

	/**
	 * A download row's kind (tv_woo_b2b_document_kind).
	 *
	 * The role is read first, the type second, so a German row
	 * (`download_type` "Datenblatt") and its English twin answer the same
	 * kind. A word the table does not know comes back lowercased as it is;
	 * readers close that on their own vocabulary (DocumentLibrary::type)
	 * where the list must stay finite.
	 *
	 * @param string $role The document role.
	 * @param string $type The document type.
	 */
	public static function kind( string $role, string $type = '' ): string {
		$kinds = array(
			'datasheet'            => 'datasheet',
			'datenblatt'           => 'datasheet',
			'manual'               => 'manual',
			'user_manual'          => 'manual',
			'handbuch'             => 'manual',
			'anleitung'            => 'manual',
			'warranty'             => 'warranty',
			'garantie'             => 'warranty',
			'certificate'          => 'certificate',
			'zertifikat'           => 'certificate',
			'compatibility'        => 'compatibility',
			'compatibility_list'   => 'compatibility',
			'kompatibilität'       => 'compatibility',
			'kompatibilitätsliste' => 'compatibility',
			'brochure'             => 'brochure',
			'broschüre'            => 'brochure',
			'document'             => 'document',
			'dokument'             => 'document',
		);
		$lower = static fn( $value ): string => \mb_strtolower( \trim( (string) $value ), 'UTF-8' );
		foreach ( array( $role, $type ) as $value ) {
			if ( isset( $kinds[ $lower( $value ) ] ) ) {
				return $kinds[ $lower( $value ) ];
			}
		}
		return '' !== $lower( $type ) ? $lower( $type ) : 'document';
	}

	/**
	 * A document kind's label as the document card prints it.
	 *
	 * @param string $kind The kind.
	 */
	public static function kind_label( string $kind ): string {
		$labels = array(
			'datasheet'     => __( 'Datasheet', 'linker-commerce' ),
			'manual'        => __( 'Manual', 'linker-commerce' ),
			'warranty'      => __( 'Warranty', 'linker-commerce' ),
			'certificate'   => __( 'Certificate', 'linker-commerce' ),
			'compatibility' => __( 'Compatibility list', 'linker-commerce' ),
			'brochure'      => __( 'Brochure', 'linker-commerce' ),
			'document'      => __( 'Document', 'linker-commerce' ),
		);
		return $labels[ $kind ] ?? ( '' !== $kind ? ucfirst( $kind ) : '' );
	}

	/**
	 * The editorial record for this specific published file.
	 *
	 * @param string $url Published original.
	 * @return array<string,mixed>
	 */
	public static function edition( string $url ): array {
		if ( ! str_contains( $url, '/wp-content/uploads/' ) ) {
			return array();
		}
		self::$document_titles ??= ProductFiles::document_titles();
		$path                    = (string) wp_parse_url( $url, PHP_URL_PATH );
		$key                     = explode( '/wp-content/uploads/', rawurldecode( $path ), 2 )[1] ?? '';
		$edition                 = self::$document_titles[ $key ] ?? array();
		return is_array( $edition ) ? $edition : array();
	}

	/**
	 * Document purpose and edition for links already labelled with a model.
	 *
	 * @param string   $url    Published original.
	 * @param string   $locale English or German.
	 * @param string[] $models Published model names represented in the file title.
	 */
	public static function purpose( string $url, string $locale, array $models ): string {
		$edition = self::edition( $url );
		$parts   = explode( ' – ', (string) ( $edition[ $locale ] ?? '' ), 2 );
		if ( ! isset( $parts[1] ) ) {
			return '';
		}
		return (string) preg_replace_callback(
			'/ \(([^()]*)\)$/u',
			static function ( array $note ) use ( $models ): string {
				$qualifiers = array_diff( explode( ', ', $note[1] ), $models );
				return $qualifiers ? ' (' . implode( ', ', $qualifiers ) . ')' : '';
			},
			$parts[1]
		);
	}

	/**
	 * Use the file’s reviewed display title in the current language. Other files
	 * keep their published title or its existing German editorial translation.
	 *
	 * @param string    $title  Stored title shown to the customer.
	 * @param bool|null $german Whether the page is German; null reads the request.
	 * @param string    $url Published file whose label is shown.
	 */
	public static function title( string $title, ?bool $german = null, string $url = '' ): string {
		$german = $german ?? ProductLanguage::is_de();
		$label  = self::edition( $url )[ $german ? 'de' : 'en' ] ?? '';
		if ( is_string( $label ) && '' !== $label ) {
			return $label;
		}
		if ( ! $german ) {
			return $title;
		}
		$stored   = function_exists( 'get_option' ) ? get_option( self::DE_DOCUMENT_TITLES, array() ) : array();
		$reviewed = is_array( $stored ) && is_string( $stored[ $title ] ?? null ) ? $stored[ $title ] : '';

		return ProductLanguage::apply_terms( '' !== $reviewed ? $reviewed : $title, true );
	}
}

<?php
/**
 * Bilingual product text and decimal separators.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Products;

/** Resolve the language on every read so a locale switch takes effect immediately. */
final class ProductLanguage {

	/**
	 * Whether the page is German.
	 */
	public static function is_de(): bool {
		if ( function_exists( 'linker_i18n_is_de' ) ) {
			return (bool) linker_i18n_is_de();
		}
		return function_exists( 'get_locale' ) && str_starts_with( (string) get_locale(), 'de' );
	}

	/**
	 * The page's locale for localized registry text ('de' or 'en').
	 */
	public static function locale(): string {
		return self::is_de() ? 'de' : 'en';
	}

	/**
	 * A stat value in the page's language: German prints decimals with a comma
	 * (the live German pages' own values read 5,0 kWh / 12,0 A).
	 *
	 * @param string $value The value.
	 */
	public static function de_number( string $value ): string {
		if ( ! self::is_de() ) {
			return $value;
		}
		return (string) \preg_replace( '/(?<=\d)\.(?=\d)/', ',', $value );
	}

	/**
	 * Localized registry text: the German twin when it exists, the English
	 * authority text otherwise.
	 *
	 * @param array<string, mixed> $row The row.
	 * @param string               $key The vocabulary key.
	 * @param string               $locale The locale ('de' or 'en').
	 */
	public static function localized_text( array $row, string $key, string $locale ): string {
		$en = \trim( (string) ( $row[ $key ] ?? '' ) );
		if ( 'de' === $locale ) {
			$de = \trim( (string) ( $row[ $key . '_de' ] ?? '' ) );
			if ( '' !== $de ) {
				return $de;
			}
		}
		return $en;
	}

	/**
	 * The site's German words for the old data's item and catalogue terms
	 * (AGENTS.md §3: Produkt, nie Artikel or Katalog; ticket #264 M3). Longest
	 * phrases first, so "Artikelnummer" becomes "Produktnummer" and the legal
	 * citation "Artikel 10, 12 und 14" stays untouched (banned-de.json's
	 * documented exception).
	 *
	 * @var array<string,string>
	 */
	private const GERMAN_TERMS = array(
		'einen Batterie-Basissockel als eigenen Artikel, den der Batterie-Artikel selbst nicht enthält' => 'einen separaten Batterie-Basissockel, der nicht zum Lieferumfang der Batterie gehört',
		'Batteriespeicher-Katalog'          => 'Batteriespeicher-Produktübersicht',
		'Katalog der Hybrid-Wechselrichter' => 'Produktübersicht der Hybrid-Wechselrichter',
		'Katalog Hybrid-Wechselrichter'     => 'Produktübersicht Hybrid-Wechselrichter',
		'Multi-Marken-PV-Katalog'           => 'Multi-Marken-PV-Sortiment',
		'de-linker PV-Katalog'              => 'de-linker PV-Sortiment',
		'de-linker-Katalog'                 => 'de-linker-Sortiment',
		'Katalogprodukte'                   => 'Sortimentsprodukte',
		'Katalognummer'                     => 'Produktnummer',
		'Katalog'                           => 'Produktübersicht',
		'Artikelnummer (Serie)'             => 'Produktnummer (Serie)',
		'Artikelnummer'                     => 'Produktnummer',
		'Artikelnr.'                        => 'Produktnr.',
		'Artikel 1023601'                   => 'Produkt 1023601',
		'Artikel 1023621'                   => 'Produkt 1023621',
		'Entspricht Artikel '               => 'Entspricht Produkt ',
		'ein eigener Artikel'               => 'ein eigenes Produkt',
		'ein separater Artikel'             => 'ein separates Produkt',
		'diesen Artikel'                    => 'dieses Produkt',
		'Dieser Artikel ist'                => 'Dieses Produkt ist',
		'Dieser Artikel umfasst'            => 'Dieses Produkt umfasst',
		'dieses Artikels'                   => 'dieses Produkts',
		'diesem Artikel'                    => 'diesem Produkt',
		'P3-S2-Artikeln'                    => 'P3-S2-Produkten',
		'dieser Artikelnummer'              => 'dieser Produktnummer',
		'Diese Artikelnummer'               => 'Diese Produktnummer',
	);

	/**
	 * Customer product wording for retained English and German descriptions.
	 *
	 * @param string    $text   Text.
	 * @param bool|null $german Whether the page is German; null reads the request.
	 */
	public static function apply_terms( string $text, ?bool $german = null ): string {
		if ( $german ?? self::is_de() ) {
			return \strtr( $text, self::GERMAN_TERMS );
		}
		return \strtr(
			$text,
			array(
				'ships with'            => 'includes',
				'an article of its own' => 'a separate product',
				'one battery base article, which the battery article itself does not include' => 'one battery base, supplied separately from the battery',
			)
		);
	}
}

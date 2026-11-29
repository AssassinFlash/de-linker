<?php
/**
 * Apply or restore reviewed solution pages and legacy roof-planning terminology.
 *
 * Usage: wp eval-file batch-deepening-10-solutions-and-cleanup.php apply|restore /private/backup.json
 *
 * @package Linker\Migrate
 */

namespace Linker\Commerce\Migrate\Deepening10;

// phpcs:disable WordPress.WP.AlternativeFunctions -- The CLI backup is local, contains exact row bytes and is published by same-filesystem rename.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The migration reports database IDs and known seed names to WP-CLI.


use Linker\Commerce\Mail\NativeTransaction;
use Linker\I18n\Languages;
use Linker\I18n\LinkLocalizer;
use Linker\I18n\Twins;
use Linker\I18n\Translation\{Aligner, DeepSeekClient, Fields, HtmlTokenizer, Planner, Rules, Segmenter, State, Translator, Validator};
use Linker\I18n\Woo\Projection;
use RuntimeException;
use WP_CLI;
use WP_HTML_Tag_Processor;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

const PAGES = array(
	746  => array( 'hub', 'en_solution' ),
	6871 => array( 'hub', 'de_loesung' ),
	749  => array( 'residential', 'en_residential' ),
	6923 => array( 'residential', 'de_heimspeicher' ),
	792  => array( 'commercial', 'en_commercial' ),
	6921 => array( 'commercial', 'de_gewerbespeicher' ),
	1755 => array( 'utility', 'en_utility' ),
	6917 => array( 'utility', 'de_grossspeicher' ),
);
const PAIRS = array(
	746  => 6871,
	749  => 6923,
	792  => 6921,
	1755 => 6917,
);
const TERMS = 'Design Canvas|Zeichenfläche|Entwurfsfläche';
const SEO   = array( '_seopress_titles_title', '_seopress_titles_desc' );

/**
 * Exact English and German utility FAQ markup for the page and its unified graph.
 *
 * @param bool $de German page.
 */
function utility_faq( bool $de ): string {
	$rows = $de ? array(
		'Wie skalieren mehrteilige Gewerbespeicher-Schränke auf 1,5 bis 2,1 MWh Blockgröße?' => 'Acht flüssigkeitsgekühlte GoodWe ESA 261 (125 kW / 261,25 kWh je Einheit) ergeben 2,09 MWh. Das Herstellerdatenblatt nennt bis zu 20 parallele Einheiten. Beim Pylontech L260-OMNI ergeben sechs Einheiten 1,56 MWh. Projekte im Multi-Megawatt-Bereich setzen auf Container-BESS-Architekturen entsprechend Lastgang und Übergabestation.',
		'Ab wann gelten in Deutschland VDE-AR-N 4110 und ein zertifizierter EZA-Regler für Großspeicher?' => 'Spannungsebene, installierte Wirkleistung und vereinbarte Einspeiseleistung am Netzanschlusspunkt bestimmen die Nachweise nach VDE-AR-N 4110. Stimmen Sie mit dem Netzbetreiber ab, ob ein zertifizierter EZA-Regler und ein Anlagenzertifikat nach E.15 erforderlich sind. Unter den Voraussetzungen der NELEV kommt bis 500 kW installierter Leistung und höchstens 270 kW Einspeiseleistung ein vereinfachtes Verfahren infrage. Linker stellt die vorliegenden Herstellerzertifikate und ZEREZ-Referenzen projektbezogen bereit. Anmeldung und Nachweisführung beim VNB verbleiben beim beauftragten EPC oder Elektrofachbetrieb.',
		'Wie werden Verfügbarkeit, Logistik und Inbetriebnahmeunterstützung bei Großprojekten geregelt?' => 'Verfügbarkeit, Projektlogistik einschließlich ADR-Gefahrguttransport der Batterien sowie technische Planungs- und Inbetriebnahmeunterstützung werden auf Basis Ihrer Projektdaten im individuellen schriftlichen Projektangebot ausgewiesen. Elektroinstallation und Netzbetreiberabnahme verbleiben beim qualifizierten EPC oder Fachbetrieb.',
	) : array(
		'How do multi-cabinet C&I systems scale toward 1.5–2.1 MWh utility blocks?' => 'Eight liquid-cooled GoodWe ESA 261 units (125 kW / 261.25 kWh each) provide 2.09 MWh. The manufacturer lists up to 20 units in parallel. Six Pylontech L260-OMNI cabinets provide 1.56 MWh. Multi-megawatt sites transition to containerized BESS architectures scoped to the project load profile and substation boundary.',
		'When do VDE-AR-N 4110 and a certified EZA-Regler apply to large storage projects in Germany?' => 'Connection voltage, installed active power and the agreed export limit determine the VDE-AR-N 4110 evidence needed at the grid connection point. Confirm with the grid operator whether the project needs a certified power plant controller (EZA-Regler) and an E.15 plant certificate. Qualifying installations up to 500 kW installed capacity and 270 kW export can use the simplified NELEV procedure. Linker provides available manufacturer unit certificates and ZEREZ references per quotation while the qualified EPC handles DSO (VNB) filings.',
		'How are availability, logistics, and commissioning support structured for multi-megawatt projects?' => 'Equipment availability, site logistics (including ADR battery transport), and technical commissioning support are confirmed in a formal written project quotation based on your site layout and grid requirements. Electrical installation and statutory grid sign-off remain with the qualified EPC or installer.',
	);
	$html = '<section class="lk-sec lk-sec-slate lk-sol-utility-faq" id="faq"><h2>' . ( $de ? 'Fragen zur Großspeicherplanung' : 'Utility storage planning questions' ) . '</h2>';
	foreach ( $rows as $q => $a ) {
		$html .= '<details name="utility-faq"><summary>' . esc_html( $q ) . '</summary><p>' . esc_html( $a ) . '</p></details>';
	}
	return $html . '</section>';
}

/**
 * Update the image descriptions in order, leaving every other byte to WordPress's token processor.
 *
 * @param string              $html Stored post content.
 * @param string              $scope Solution scope.
 * @param array<string,mixed> $pack Ordered image observations.
 * @throws RuntimeException When the page differs from the reviewed structure.
 */
function solution_body( string $html, string $scope, array $pack ): string {
	$slots = $pack['images'];
	$de    = 'de' === $pack['lang'];
	$tags  = new WP_HTML_Tag_Processor( $html );
	$i     = 0;
	$empty = 0;
	$alts  = array_column( $slots, 'alt' );
	while ( $tags->next_tag( array( 'tag_name' => 'IMG' ) ) ) {
		$alt = $tags->get_attribute( 'alt' );
		if ( '' !== $alt && ! in_array( $alt, $alts, true ) ) {
			continue;
		}
		$slot = $slots[ $i ] ?? null;
		$src  = (string) $tags->get_attribute( 'src' );
		if ( ! is_array( $slot ) || ( 'INLINE_SVG_CLIPBOARD' === $slot['filename']
			? ! ( str_starts_with( $src, 'data:image/svg+xml' ) && $tags->has_class( 'us-engineering-illustration' ) )
			: basename( (string) wp_parse_url( $src, PHP_URL_PATH ) ) !== $slot['filename'] ) || ( '' !== $alt && $slot['alt'] !== $alt ) ) {
			throw new RuntimeException( 'Unexpected solution image in ' . $pack['page_key'] . ', slot ' . ( $i + 1 ) );
		}
		if ( '' === $alt ) {
			++$empty;
			$tags->set_attribute( 'alt', $slot['alt'] );
		}
		++$i;
	}
	if ( count( $slots ) !== $i || ( $empty > 0 && $empty !== $i ) ) {
		throw new RuntimeException( 'Unexpected or partially applied alt slots on ' . $pack['page_key'] );
	}
	$html      = $tags->get_updated_html();
	$code      = '[linker_solution_matrices scope="' . $scope . '"]';
	$products  = '[linker_solution_products scope="' . $scope . '"]';
	$insertion = $code . "\n" . ( 'utility' === $scope ? utility_faq( $de ) . "\n" : '' );
	if ( 'utility' === $scope ) {
		$anchor = $products;
	} else {
		preg_match_all( '/<section\b[^>]*\bid="faq"[^>]*>/', $html, $matches );
		$anchor = 1 === count( $matches[0] ) ? $matches[0][0] : '';
	}
	if ( '' === $anchor || 1 !== substr_count( $html, $anchor ) ) {
		throw new RuntimeException( 'Solution section anchor changed on ' . $pack['page_key'] );
	}
	if ( str_contains( $html, '[linker_solution_matrices' ) ) {
		if ( 1 !== substr_count( $html, '[linker_solution_matrices' ) || ! str_contains( $html, $insertion . $anchor ) ) {
			throw new RuntimeException( 'Unexpected solution matrix position.' );
		}
		return $html;
	}
	if ( 'utility' === $scope && str_contains( $html, 'id="faq"' ) ) {
		throw new RuntimeException( 'The utility page already has a different FAQ.' );
	}
	return str_replace( $anchor, $insertion . $anchor, $html );
}

/**
 * Write a private backup on the same filesystem, retaining the previous complete copy until rename.
 *
 * @param string              $path Local backup destination.
 * @param array<string,mixed> $data Before and published page states.
 * @throws RuntimeException When the complete backup cannot be saved.
 */
function save_backup( string $path, array $data ): void {
	$bytes = json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR );
	$tmp   = tempnam( dirname( $path ), '.d10-' );
	if ( false === $tmp ) {
		throw new RuntimeException( 'Cannot stage the solution backup.' );
	}
	try {
		if ( ! chmod( $tmp, 0600 ) || strlen( $bytes ) !== file_put_contents( $tmp, $bytes ) || ! rename( $tmp, $path ) ) {
			throw new RuntimeException( 'Cannot save the solution backup.' );
		}
	} finally {
		if ( is_file( $tmp ) ) {
			wp_delete_file( $tmp );
		}
	}
}

/**
 * Locate published entries whose public text or SEOPress fields contain an old term.
 *
 * @return int[]
 * @throws RuntimeException When the published content scan fails.
 */
function cleanup_ids(): array {
	global $wpdb;
	$sql  = "SELECT p.ID FROM {$wpdb->posts} p WHERE p.post_status='publish' AND p.post_type IN ('page','post') AND (LOWER(p.post_title) REGEXP %s OR LOWER(p.post_content) REGEXP %s OR LOWER(p.post_excerpt) REGEXP %s OR EXISTS(SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id=p.ID AND m.meta_key IN ('_seopress_titles_title','_seopress_titles_desc') AND LOWER(m.meta_value) REGEXP %s)) ORDER BY p.ID";
	$term = mb_strtolower( TERMS );
	$ids  = $wpdb->get_col( $wpdb->prepare( $sql, $term, $term, $term, $term ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The preceding query has four bound patterns and native table names.
	if ( '' !== $wpdb->last_error ) {
		throw new RuntimeException( 'Legacy page scan failed.' );
	}
	return array_map( 'intval', $ids );
}

/**
 * Raw text, public SEO metadata and translation state for the affected records.
 *
 * @param int[] $ids Captured post IDs.
 * @return array<int,array{post_content:string,post_title:string,post_excerpt:string,meta:array<string,array<mixed>>}>
 * @throws RuntimeException When a published entry is missing.
 */
function state( array $ids ): array {
	$result = array();
	foreach ( $ids as $id ) {
		clean_post_cache( $id );
		$post = get_post( $id );
		if ( ! $post instanceof \WP_Post || ! in_array( $post->post_type, array( 'page', 'post' ), true ) || 'publish' !== $post->post_status ) {
			throw new RuntimeException( "Expected published page or post $id." );
		}
		$meta = array();
		foreach ( array_keys( get_post_meta( $id ) ) as $key ) {
			if ( is_string( $key ) && ( str_starts_with( $key, '_linker_i18n_' ) || in_array( $key, SEO, true ) ) ) {
				$meta[ $key ] = get_post_meta( $id, $key, false );
			}
		}
		ksort( $meta );
		$result[ $id ] = array(
			'post_content' => $post->post_content,
			'post_title'   => $post->post_title,
			'post_excerpt' => $post->post_excerpt,
			'meta'         => $meta,
		);
	}
	return $result;
}

/**
 * Find the pages whose public fields or linked translation metadata can change.
 *
 * @return array<string,mixed>
 * @throws RuntimeException When the native language pair differs from the expected IDs.
 */
function snapshot(): array {
	$ids   = array_unique( array_merge( array_keys( PAGES ), cleanup_ids() ) );
	$pairs = PAIRS;
	foreach ( $ids as $id ) {
		$en = (int) pll_get_post( $id, 'en' );
		$de = (int) pll_get_post( $id, 'de' );
		if ( isset( PAGES[ $id ] ) && ( ! isset( PAIRS[ $en ] ) || PAIRS[ $en ] !== $de ) ) {
			throw new RuntimeException( "Solution translation pair changed for $id." );
		}
		if ( $en && $de && 'publish' === get_post_status( $en ) && 'publish' === get_post_status( $de ) ) {
			$pairs[ $en ] = $de;
		}
	}
	$ids = array_unique( array_merge( $ids, array_keys( $pairs ), array_values( $pairs ) ) );
	return array(
		'site'   => get_option( 'home' ),
		'pairs'  => $pairs,
		'before' => state( $ids ),
	);
}

/**
 * Build the published page fields and SEO tags from this backup.
 *
 * @param array<int,array{post_content:string,post_title:string,post_excerpt:string,meta:array<string,array<mixed>>}> $rows Original page states.
 * @throws RuntimeException When the stored text cannot be read.
 * @return array<int,array{post_content:string,post_title:string,post_excerpt:string,meta:array<string,array<mixed>>}>
 */
function targets( array $rows ): array {
	$pack = json_decode( (string) file_get_contents( WP_PLUGIN_DIR . '/linker-commerce/data/solutions-100-alts-and-matrices.json' ), true, 512, JSON_THROW_ON_ERROR );
	foreach ( $rows as $id => &$row ) {
		if ( isset( PAGES[ $id ] ) ) {
			list( $scope, $key ) = PAGES[ $id ];
			$row['post_content'] = solution_body( $row['post_content'], $scope, $pack['solution_image_alts'][ $key ] );
		}
		$term = 'de' === pll_get_post_language( $id ) ? 'Dachplanung' : 'Roof Layout';
		foreach ( array( 'post_content', 'post_excerpt', 'post_title' ) as $field ) {
			$row[ $field ] = preg_replace( '/' . TERMS . '/iu', $term, $row[ $field ] ) ?? throw new RuntimeException( 'Invalid UTF-8 in a published page.' );
		}
		foreach ( SEO as $key ) {
			foreach ( $row['meta'][ $key ] ?? array() as $i => $value ) {
				$row['meta'][ $key ][ $i ] = preg_replace( '/' . TERMS . '/iu', $term, $value ) ?? throw new RuntimeException( 'Invalid UTF-8 in an SEO field.' );
			}
		}
	}
	return $rows;
}

/**
 * Apply exact field changes without scheduling automatic edits to the reviewed twin.
 *
 * @param array<int,array{post_content:string,post_title:string,post_excerpt:string,meta:array<string,array<mixed>>}> $old Current page states.
 * @param array<int,array{post_content:string,post_title:string,post_excerpt:string,meta:array<string,array<mixed>>}> $target Requested page states.
 * @throws RuntimeException When a post update fails.
 */
function write_rows( array $old, array $target ): void {
	global $wpdb;
	foreach ( $target as $id => $row ) {
		$meta = $row['meta'];
		unset( $row['meta'] );
		$fields = array_diff_assoc( $row, array_intersect_key( $old[ $id ], $row ) );
		if ( $fields && false === $wpdb->update( $wpdb->posts, $fields, array( 'ID' => $id ) ) ) {
			throw new RuntimeException( "Cannot update post $id." );
		}
		foreach ( array_unique( array_merge( array_keys( $old[ $id ]['meta'] ), array_keys( $meta ) ) ) as $key ) {
			if ( ( $old[ $id ]['meta'][ $key ] ?? null ) !== ( $meta[ $key ] ?? null ) ) {
				delete_post_meta( $id, $key );
				foreach ( $meta[ $key ] ?? array() as $value ) {
					add_post_meta( $id, $key, wp_slash( $value ) );
				}
			}
		}
		clean_post_cache( $id );
	}
}

/** Build the native translation service to adopt already-synchronized pairs. */
function translator(): Translator {
	$languages = new Languages();
	$tokenizer = new HtmlTokenizer();
	$links     = new LinkLocalizer( $languages, $tokenizer );
	$rules     = Rules::load( WP_PLUGIN_DIR . '/linker-i18n/data' );
	return new Translator( $languages, new Planner( new Segmenter( $tokenizer ), new Aligner() ), new Fields(), new State(), DeepSeekClient::from_environment( $rules ), new Validator( $rules ), new Twins( $languages, $links, new Projection( $languages ) ), $links );
}

( static function ( array $args ): void {
	if ( '--' === ( $args[0] ?? '' ) ) {
		array_shift( $args );
	}
	if ( count( $args ) !== 2 || ! in_array( $args[0], array( 'apply', 'restore' ), true ) ) {
		WP_CLI::error( 'Use apply|restore /private/backup.json.' );
	}
	list( $mode, $file ) = $args;
	$apply               = 'apply' === $mode;
	if ( ! is_file( $file ) ) {
		if ( ! $apply ) {
			WP_CLI::error( 'The original backup is required.' );
		}
		$backup = snapshot();
		save_backup( $file, $backup );
	} else {
		$backup = json_decode( (string) file_get_contents( $file ), true, 512, JSON_THROW_ON_ERROR );
	}
	if ( get_option( 'home' ) !== $backup['site'] || PAIRS !== array_intersect_key( $backup['pairs'], PAIRS ) ) {
		WP_CLI::error( 'The backup belongs to a different site or language mapping.' );
	}
	$before = $backup['before'];
	$ids    = array_map( 'intval', array_keys( $before ) );
	try {
		$changed = NativeTransaction::run(
			static function () use ( $ids, $before, $apply, $backup, $file ): int {
				$current = state( $ids );
				$after   = $backup['after'] ?? null;
				if ( ( $apply && null !== $after && $current === $after ) || ( ! $apply && $current === $before ) ) {
					return 0;
				}
				if ( ( $apply ? $before : $after ) !== $current ) {
					throw new RuntimeException( 'The page content or translation metadata has changed since this backup.' );
				}
				foreach ( $backup['pairs'] as $en => $de ) {
					if ( (int) pll_get_post( $en, 'de' ) !== $de ) {
						throw new RuntimeException( "Language mapping changed for $en." );
					}
				}
				$new = $apply ? ( $after ?? targets( $before ) ) : $before;
				write_rows( $current, $new );
				if ( state( $ids ) !== $new ) {
					throw new RuntimeException( 'Exact content and metadata readback failed.' );
				}
				if ( $apply && null === $after ) {
					$service = translator();
					foreach ( $backup['pairs'] as $en => $de ) {
						if ( array( State::SYNCED ) === ( $before[ $en ]['meta'][ State::STATUS ] ?? array() ) && ( $before[ $en ] !== $new[ $en ] || $before[ $de ] !== $new[ $de ] ) ) {
							if ( State::SYNCED !== $service->adopt_current( State::POST, $en ) || ! $service->current( State::POST, $en ) ) {
								throw new RuntimeException( "Cannot synchronize the reviewed translation for $en." );
							}
						}
					}
					$backup['after'] = state( $ids );
					save_backup( $file, $backup );
				}
				if ( $apply && cleanup_ids() ) {
					throw new RuntimeException( 'Published content still contains a legacy roof term.' );
				}
				return count( array_filter( $ids, static fn ( int $id ): bool => $current[ $id ] !== $new[ $id ] ) );
			}
		);
	} finally {
		foreach ( $ids as $id ) {
			clean_post_cache( $id );
		}
	}
	WP_CLI::log( "$mode: $changed changed posts." );
} )( $args ?? array() );

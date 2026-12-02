<?php
/**
 * Keep the native page bodies and their reviewed German translation baselines together.
 *
 * Run wp eval-file batch-c1-portal-cta-cleanup.php snapshot|apply|restore /private/path/c1-pages.json
 *
 * @package Linker\Migrate
 */

namespace Linker\Commerce\Migrate\DirectInquiry;

use Linker\Commerce\Mail\NativeTransaction;
use Linker\I18n\{Languages, LinkLocalizer, Twins};
use Linker\I18n\Translation\{Aligner, DeepSeekClient, Fields, HtmlTokenizer, Planner, Rules, Segmenter, State, Translator, Validator};
use Linker\I18n\Woo\Projection;
use RuntimeException;
use WP_CLI;

const PAIRS = array(
	'home'       => array( 13, 6913 ),
	'capability' => array( 874, 6919 ),
	'installer'  => array( 826, 6869 ),
);

/**
 * Put the localised native quote and WhatsApp actions in the existing action rows.
 *
 * @param string $body Raw LiveCanvas page body.
 * @param string $page Page family.
 * @param bool   $german German twin.
 * @throws RuntimeException When a reviewed native control is missing.
 */
function revised( string $body, string $page, bool $german ): string {
	$quote = '[linker_contact_link placement="' . $page . '" class="lk-quote-pill" label="Request project quote" label_de="Projektangebot anfragen"]';
	$pair  = '<span class="lk-inquiry-actions">' . $quote . ' [linker_whatsapp style="pill"]</span>';
	if ( 'home' === $page ) {
		$label = $german ? 'Handelsportal' : 'Trade Portal';
		$rules = array(
			'~(<div class="hero-ops-links">\s*)<a\b[^>]*>' . $label . '</a>~' => '$1' . $pair,
			'~<a\b[^>]*class="hero-ops-portal"[^>]*><span>' . $label . '</span>.*?</a>~s' => $pair,
		);
	} elseif ( 'capability' === $page ) {
		$label = $german ? 'Partnerportal öffnen' : 'Open Partner Portal';
		$rules = array( '~<a\b[^>]*class="lk-btn-teal"[^>]*>\s*' . $label . '\s*(?:→|&rarr;|&#8594;)\s*</a>~' => $pair );
	} else {
		$rules = array(
			'~(<div class="lk-cta-actions">\s*)<a class="lk-btn-teal"~' => '$1' . $pair . ' <a class="lk-btn-outline"',
			'~\[linker_whatsapp style="outline"\]~' => '',
		);
	}
	foreach ( $rules as $pattern => $replacement ) {
		$body = preg_replace( $pattern, $replacement, $body, -1, $count );
		if ( null === $body || 1 !== $count ) {
			throw new RuntimeException( esc_html( "Expected one reviewed $page action for this language." ) );
		}
	}
	return $body;
}

/**
 * Native page content and the four translation metadata fields updated by adoption.
 *
 * @return array<int,array{body:string,meta:array<string,mixed>}>
 * @throws RuntimeException When a translation pair is no longer current.
 */
function pages(): array {
	$rows = array();
	foreach ( PAIRS as list( $en, $de ) ) {
		if ( (int) pll_get_post( $en, 'de' ) !== $de ) {
			throw new RuntimeException( esc_html( "Missing German translation for page $en." ) );
		}
		foreach ( array( $en, $de ) as $id ) {
			$meta = array();
			foreach ( $id === $en ? array( State::STATUS, State::NOTE ) : array( State::SOURCE_HASH, State::UNITS ) as $key ) {
				$meta[ $key ] = metadata_exists( 'post', $id, $key ) ? get_post_meta( $id, $key, true ) : null;
			}
			$rows[ $id ] = array(
				'body' => (string) get_post_field( 'post_content', $id, 'raw' ),
				'meta' => $meta,
			);
		}
	}
	return $rows;
}

/**
 * Install only the scoped page bytes and translation metadata.
 *
 * @param array<int,array<string,mixed>> $from Expected preimage.
 * @param array<int,array<string,mixed>> $to Requested result.
 * @throws RuntimeException When page content changed or readback differs.
 */
function install( array $from, array $to ): void {
	global $wpdb;
	foreach ( $to as $id => $row ) {
		if ( $row['body'] !== $from[ $id ]['body'] ) {
			$ok = $wpdb->update(
				$wpdb->posts,
				array( 'post_content' => $row['body'] ),
				array(
					'ID'           => $id,
					'post_content' => $from[ $id ]['body'],
				)
			);
			if ( 1 !== $ok ) {
				throw new RuntimeException( esc_html( "Could not update page $id." ) );
			}
			clean_post_cache( $id );
		}
		foreach ( $row['meta'] as $key => $value ) {
			if ( $from[ $id ]['meta'][ $key ] !== $value ) {
				if ( null === $value ) {
					delete_post_meta( $id, $key );
				} else {
					update_post_meta( $id, $key, wp_slash( $value ) );
				}
			}
		}
	}
	if ( pages() !== $to ) {
		throw new RuntimeException( 'Page content or translation baseline differs on readback.' );
	}
}

/**
 * Record the manually reviewed German through the same adoption path as the editor.
 *
 * @throws RuntimeException When a reviewed translation cannot be adopted.
 */
function adopt(): void {
	$languages = new Languages();
	$tokenizer = new HtmlTokenizer();
	$links     = new LinkLocalizer( $languages, $tokenizer );
	$rules     = Rules::load( WP_PLUGIN_DIR . '/linker-i18n/data' );
	$service   = new Translator( $languages, new Planner( new Segmenter( $tokenizer ), new Aligner() ), new Fields(), new State(), DeepSeekClient::from_environment( $rules ), new Validator( $rules ), new Twins( $languages, $links, new Projection( $languages ) ), $links );
	foreach ( PAIRS as list( $en ) ) {
		if ( State::SYNCED !== $service->adopt_current( State::POST, $en ) || ! $service->current( State::POST, $en ) ) {
			throw new RuntimeException( esc_html( "Could not record the reviewed translation for page $en." ) );
		}
	}
}

/**
 * Save the preimage and committed state together in a private local file.
 *
 * @param string              $path Snapshot filename.
 * @param array<string,mixed> $data Recovery image.
 * @throws RuntimeException When the private file cannot be published.
 */
function save( string $path, array $data ): void {
	$json = wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	$tmp  = tempnam( dirname( $path ), '.c1-' );
	if ( false === $tmp || false === $json ) {
		throw new RuntimeException( 'Cannot prepare the page snapshot.' );
	}
	try {
		// phpcs:ignore WordPress.WP.AlternativeFunctions -- A private local file replaced by same-directory rename.
		if ( strlen( $json ) !== file_put_contents( $tmp, $json ) || ! rename( $tmp, $path ) ) {
			throw new RuntimeException( 'Cannot publish the page snapshot.' );
		}
	} finally {
		if ( is_file( $tmp ) ) {
			wp_delete_file( $tmp );
		}
	}
}

/**
 * Run snapshot, apply, or restore against the same private recovery file.
 *
 * @param string[] $args WP-CLI arguments.
 * @throws RuntimeException When the selected site or page state differs.
 */
function run( array $args ): void {
	$mode = array_shift( $args );
	if ( 'snapshot' === $mode && '--out' === ( $args[0] ?? '' ) ) {
		array_shift( $args );
	}
	if ( ! in_array( $mode, array( 'snapshot', 'apply', 'restore' ), true ) || 1 !== count( $args ) ) {
		throw new RuntimeException( 'Use snapshot|apply|restore <file>.' );
	}
	$path = $args[0];
	$site = get_option( 'home' );
	try {
		$result = NativeTransaction::run(
			static function () use ( $mode, $path, $site ): string {
				$now = pages();
				if ( 'snapshot' === $mode && ! file_exists( $path ) ) {
					$target = $now;
					foreach ( PAIRS as $page => list( $en, $de ) ) {
						foreach ( array( $en, $de ) as $id ) {
							$target[ $id ]['body'] = revised( $now[ $id ]['body'], $page, $id === $de );
						}
					}
					save(
						$path,
						array(
							'site'   => $site,
							'before' => $now,
							'target' => $target,
						)
					);
					return 'saved';
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read the local recovery image.
				$image = json_decode( (string) file_get_contents( $path ), true, 512, JSON_THROW_ON_ERROR );
				if ( $site !== $image['site'] || ( $now !== $image['before'] && ( $image['after'] ?? null ) !== $now ) ) {
					throw new RuntimeException( 'The site or its reviewed page content changed since the snapshot.' );
				}
				if ( 'snapshot' === $mode ) {
					return 'saved';
				}
				$target = 'restore' === $mode ? $image['before'] : ( $image['after'] ?? $image['target'] );
				if ( $now === $target ) {
					return 'unchanged';
				}
				install( $now, $target );
				if ( 'apply' === $mode && ! isset( $image['after'] ) ) {
					adopt();
					$image['after'] = pages();
					save( $path, $image );
				}
				return 'changed';
			}
		);
	} finally {
		foreach ( PAIRS as list( $en, $de ) ) {
			clean_post_cache( $en );
			clean_post_cache( $de );
		}
	}
	WP_CLI::success( $mode . ': ' . $result . '.' );
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	run( $args ?? array() );
}

<?php
/**
 * Publish or restore the bilingual commercial-storage project journey.
 *
 * Usage: wp eval-file batch-visual-v3-solutions.php snapshot|apply|restore <receipt.json>
 *
 * @package Linker\Migrate
 */

namespace Linker\Commerce\Migrate\VisualV3;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Linker\Commerce\Mail\NativeTransaction;
use Linker\I18n\{Languages, LinkLocalizer, Twins};
use Linker\I18n\Translation\{Aligner, DeepSeekClient, Fields, HtmlTokenizer, Planner, Rules, Segmenter, State, Translator, Validator};
use Linker\I18n\Woo\Projection;
use RuntimeException;
use WP_CLI;

const EN = 792;
const DE = 6921;

/**
 * Render the journey using the published stages and contact action.
 *
 * @param string $page Published page content.
 * @param bool   $german Whether to render the German heading.
 * @throws RuntimeException If the published stages or their controller differ from the expected structure.
 */
function journey( string $page, bool $german ): string {
	if ( 1 !== preg_match( '~<section class="lk-sec" id="services">.*?</section>~s', $page, $match ) ) {
		throw new RuntimeException( 'Commercial services section missing.' );
	}
	$section = $match[0];
	$dom     = new DOMDocument();
	$dom->loadHTML( '<?xml encoding="UTF-8">' . $section, LIBXML_NOERROR | LIBXML_NOWARNING );
	$xpath = new DOMXPath( $dom );
	$text  = static function ( string $query, ?DOMElement $node = null ) use ( $xpath ): string {
		$result = trim( $xpath->evaluate( 'string(' . $query . ')', $node ) );
		if ( '' === $result ) {
			throw new RuntimeException( 'Missing commercial stage text: ' . esc_html( $query ) );
		}
		return esc_html( $result );
	};
	$tag   = $text( '//span[@class="lk-pill-tag"]' );
	$title = $text( '//h2' );
	$end   = $german ? 'mit Linker.' : 'with Linker.';
	$lead  = $german ? 'Vom Lastgang bis zur Übergabe.' : 'From site load to handover.';
	if ( ! str_ends_with( $title, ' ' . $end ) || 1 !== preg_match( '~<div class="cs-workflow-action">(<a\b[^>]+>.*?</a>)</div>~s', $section, $cta ) ) {
		throw new RuntimeException( 'Commercial title or contact action changed.' );
	}
	$title = substr( $title, 0, -strlen( $end ) ) . '<span>' . $end . '</span>';
	$tabs  = $xpath->query( '//button[@data-step]' );
	if ( false === $tabs || 5 !== $tabs->length ) {
		throw new RuntimeException( 'Expected five commercial project stages.' );
	}
	$cards = '';
	foreach ( $tabs as $index => $tab ) {
		$panel = $dom->getElementById( 'sp-' . $index );
		if ( ! $panel instanceof DOMElement || ! $tab instanceof DOMElement || (string) $index !== $tab->getAttribute( 'data-step' ) ) {
			throw new RuntimeException( 'Commercial stage numbering changed.' );
		}
		$heading = $text( './h3', $panel );
		$prefix  = sprintf( '%02d · ', $index + 1 );
		if ( ! str_starts_with( $heading, $prefix ) ) {
			throw new RuntimeException( 'Commercial stage title numbering changed.' );
		}
		$heading = substr( $heading, strlen( $prefix ) );
		$meta    = array();
		foreach ( array( 't-num', 't-title', 't-desc' ) as $class ) {
			$meta[] = $text( './/span[@class="' . $class . '"]', $tab );
		}
		$cards .= sprintf( '<li id="sp-%1$d"><span class="lk-journey-ring" aria-hidden="true">%2$d</span><div><h3>%3$s</h3><p class="lk-journey-meta">%4$s</p><p>%5$s</p></div></li>', $index, $index + 1, $heading, implode( ' · ', $meta ), $text( './p', $panel ) ) . "\n";
	}
	$journey = '<section class="lk-sec" id="services"><div class="lk-container lk-project-journey"><header class="lk-journey-heading"><span class="lk-pill-tag"><span class="lk-pill-dot"></span> ' . $tag . '</span><h2 class="lk-h2">' . $title . '</h2><p>' . $lead . '</p>' . $cta[1] . '</header><ol class="lk-journey-steps">' . $cards . '</ol></div></section>';
	$start   = strpos( $page, "  var stageButtons = Array.from(root.querySelectorAll('.lk-serve-tab'));" );
	$next    = strpos( $page, '  // Desktop text choices and image expansion share the same native details state.' );
	if ( false === $start || false === $next || $next < $start ) {
		throw new RuntimeException( 'Commercial stage controller changed.' );
	}
	return str_replace( $section, $journey, substr_replace( $page, '', $start, $next - $start ) );
}

/**
 * Read the commercial page pair and its translation metadata.
 *
 * @return array<int,array{content:string,meta:array<string,mixed>}>
 * @throws RuntimeException If Polylang no longer pairs the two pages.
 */
function db_state(): array {
	if ( DE !== (int) pll_get_post( EN, 'de' ) ) {
		throw new RuntimeException( 'Commercial pages are not the registered language pair.' );
	}
	$state = array();
	foreach ( array( EN, DE ) as $id ) {
		$state[ $id ] = array(
			'content' => get_post_field( 'post_content', $id, 'raw' ),
			'meta'    => array(),
		);
		foreach ( EN === $id ? array( State::STATUS, State::NOTE ) : array( State::SOURCE_HASH, State::UNITS ) as $key ) {
			$state[ $id ]['meta'][ $key ] = metadata_exists( 'post', $id, $key ) ? get_post_meta( $id, $key, true ) : null;
		}
	}
	return $state;
}

/**
 * Adopt the reviewed page pair as its current translation baseline.
 *
 * @throws RuntimeException If the translation baseline cannot be recorded.
 */
function record_pair(): void {
	$languages  = new Languages();
	$tokenizer  = new HtmlTokenizer();
	$links      = new LinkLocalizer( $languages, $tokenizer );
	$rules      = Rules::load( WP_PLUGIN_DIR . '/linker-i18n/data' );
	$translator = new Translator( $languages, new Planner( new Segmenter( $tokenizer ), new Aligner() ), new Fields(), new State(), DeepSeekClient::from_environment( $rules ), new Validator( $rules ), new Twins( $languages, $links, new Projection( $languages ) ), $links );
	if ( State::SYNCED !== $translator->adopt_current( State::POST, EN ) || ! $translator->current( State::POST, EN ) ) {
		throw new RuntimeException( 'Commercial translation baseline could not be recorded.' );
	}
}

/**
 * Publish the recovery image before committing its database state.
 *
 * @param string              $file Private recovery file.
 * @param array<string,mixed> $receipt Site, page content and translation state.
 * @throws RuntimeException If the private file cannot be staged or installed.
 */
function save_receipt( string $file, array $receipt ): void {
	$json = wp_json_encode( $receipt, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR );
	if ( false === $json ) {
		throw new RuntimeException( 'Could not encode commercial recovery image.' );
	}
	$temp = tempnam( dirname( $file ), '.commercial-' );
	if ( false === $temp ) {
		throw new RuntimeException( 'Could not stage commercial recovery image.' );
	}
	try {
		// phpcs:ignore WordPress.WP.AlternativeFunctions -- Publish the private file by same-directory rename.
		if ( strlen( $json ) !== file_put_contents( $temp, $json ) || ! rename( $temp, $file ) ) {
			throw new RuntimeException( 'Could not save commercial recovery image.' );
		}
	} finally {
		if ( is_file( $temp ) ) {
			wp_delete_file( $temp );
		}
	}
}

/**
 * Snapshot, apply or restore the published page pair.
 *
 * @param string[] $args Operation and path of the private recovery file.
 * @throws RuntimeException If the receipt or current page state disagrees with the requested operation.
 */
function run( array $args ): void {
	global $wpdb;
	$mode = $args[0] ?? '';
	$file = $args[1] ?? ( getenv( 'HOME' ) . '/de-linker-data/acceptance/visual-batch-v3/commercial-journey.json' );
	if ( ! in_array( $mode, array( 'snapshot', 'apply', 'restore' ), true ) || count( $args ) > 2 ) {
		throw new RuntimeException( 'Use snapshot|apply|restore <receipt.json>.' );
	}
	if ( 'snapshot' === $mode && ! file_exists( $file ) ) {
		save_receipt(
			$file,
			array(
				'site'   => get_option( 'home' ),
				'before' => db_state(),
			)
		);
	}
	$json = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read the operator's local recovery file.
	if ( false === $json ) {
		throw new RuntimeException( 'Could not read commercial recovery image.' );
	}
	$receipt = json_decode( $json, true, 512, JSON_THROW_ON_ERROR );
	if ( get_option( 'home' ) !== $receipt['site'] ) {
		throw new RuntimeException( 'Recovery image belongs to another installation.' );
	}
	if ( 'snapshot' === $mode ) {
		WP_CLI::success( 'Commercial recovery image: ' . $file );
		return;
	}
	try {
		$changed = NativeTransaction::run(
			static function () use ( $wpdb, $mode, $receipt, $file ): bool {
				$before = $receipt['before'];
				$after  = $receipt['after'] ?? null;
				$apply  = 'apply' === $mode;
				$target = $apply ? $after : $before;
				$now    = db_state();
				if ( $now === $target ) {
					return false;
				}
				if ( ( $apply ? $before : $after ) !== $now ) {
					throw new RuntimeException( 'Commercial content or translation metadata changed since the snapshot.' );
				}
				foreach ( array( EN, DE ) as $id ) {
					$content = $apply ? journey( $before[ $id ]['content'], DE === $id ) : $before[ $id ]['content'];
					if ( 1 !== $wpdb->update(
						$wpdb->posts,
						array( 'post_content' => $content ),
						array(
							'ID'           => $id,
							'post_content' => $now[ $id ]['content'],
						)
					) ) {
						throw new RuntimeException( 'Commercial post content changed during update.' );
					}
					clean_post_cache( $id );
					if ( ! $apply ) {
						foreach ( $before[ $id ]['meta'] as $key => $value ) {
							if ( null === $value ) {
								delete_post_meta( $id, $key );
							} else {
								update_post_meta( $id, $key, wp_slash( $value ) );
							}
						}
					}
				}
				if ( $apply ) {
					record_pair();
				}
				$written = db_state();
				if ( null === $target ) {
					$receipt['after'] = $written;
					save_receipt( $file, $receipt );
				} elseif ( $target !== $written ) {
					throw new RuntimeException( 'Commercial data readback differs from the recovery image.' );
				}
				return true;
			}
		);
	} finally {
		clean_post_cache( EN );
		clean_post_cache( DE );
	}
	WP_CLI::success( $mode . ( $changed ? ': changed.' : ': unchanged.' ) );
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	run( $args ?? array() );
} elseif ( 'cli' === PHP_SAPI ) {
	( static function ( array $params ): void {
		$cmd = array( 'wp' );
		if ( getenv( 'WP_PATH' ) ) {
			$cmd[] = '--path=' . getenv( 'WP_PATH' );
		}
		$cmd = array_merge( $cmd, array( 'eval-file', __FILE__ ), $params );
		passthru( implode( ' ', array_map( 'escapeshellarg', $cmd ) ), $status ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_passthru -- Run WP-CLI with separately quoted arguments.
		exit( (int) $status );
	} )( array_slice( $argv, 1 ) );
}

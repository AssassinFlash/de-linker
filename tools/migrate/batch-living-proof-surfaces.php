<?php
/**
 * Replace the bilingual testimonial sections and extend the static video cache.
 *
 * Use wp eval-file with snapshot <file>, apply <file>, or restore <file>.
 * The PHP CLI entry also accepts snapshot --out <file> with WP_PATH set.
 *
 * @package Linker\Migrate
 */

namespace Linker\Commerce\Migrate\LivingProof;

use Linker\Commerce\Mail\NativeTransaction;
use Linker\I18n\{Languages, LinkLocalizer, Twins};
use Linker\I18n\Translation\{Aligner, DeepSeekClient, Fields, HtmlTokenizer, Planner, Rules, Segmenter, State, Translator, Validator};
use Linker\I18n\Woo\Projection;
use RuntimeException;
use WP_CLI;

const SCENES = array(
	'home'       => array( 13, 6913, 'home-a', '[linker_living_shorts scene="home" bg="#f3f5f7"]', '[linker_tool_walkthrough scene="home" default_step="0" bg="#ffffff"]', '[linker_journal_spotlight scene="home" bg="#f3f5f7"]' ),
	'about'      => array( 862, 6865, 'about-journal', '[linker_living_shorts scene="about" bg="#ffffff"]', '[linker_journal_spotlight scene="about" bg="#f3f5f7"]', '[linker_tool_walkthrough scene="about" default_step="3" bg="#ffffff"]' ),
	'capability' => array( 874, 6919, 'tv-cp-page-v1', '[linker_living_shorts scene="capability" bg="#f3f5f7"]', '[linker_journal_spotlight scene="capability" bg="#ffffff"]' ),
	'solution'   => array( 746, 6871, 'tv-solution-v1', '[linker_tool_walkthrough scene="solution" default_step="0" bg="#ffffff"]', '[linker_journal_spotlight scene="solution" bg="#f3f5f7"]' ),
	'services'   => array( 2748, 6700, 'service-redesign', '[linker_tool_walkthrough scene="services" default_step="2" bg="#f6f8f5"]', '[linker_journal_spotlight scene="services" bg="#ffffff"]' ),
	'epc'        => array( 842, 6867, 'tv-solutions-developers-v1', '[linker_living_shorts scene="epc" bg="#ffffff"]', '[linker_journal_spotlight scene="epc" bg="#eaf0e8"]' ),
);

/**
 * Replace the one reviewed range, leaving surrounding page bytes intact.
 *
 * @param string $pattern Reviewed expression.
 * @param string $replacement New markup.
 * @param string $body Raw page or rule block.
 * @param string $label Name of the reviewed range.
 * @throws RuntimeException When the range is missing or ambiguous.
 */
function replace_one( string $pattern, string $replacement, string $body, string $label ): string {
	$new = preg_replace_callback( $pattern, static fn () => $replacement, $body, -1, $count );
	if ( null === $new || 1 !== $count ) {
		throw new RuntimeException( esc_html( "Expected one $label." ) );
	}
	return $new;
}

/**
 * Calculate one page's published content from its original raw body.
 *
 * @param string $body Original raw page.
 * @param string $scene Page sequence in SCENES.
 * @throws RuntimeException When the reviewed markup differs.
 */
function published_page( string $body, string $scene ): string {
	$spec = SCENES[ $scene ];
	if ( ! str_contains( $body, 'id="' . $spec[2] . '"' ) ) {
		throw new RuntimeException( esc_html( "Missing $scene page wrapper." ) );
	}
	$body = replace_one(
		'~<section\b[^>]*\sid="testimonials"[^>]*>(?:(?!</?section\b).)*</section>~s',
		implode( "\n", array_slice( $spec, 3 ) ),
		$body,
		"$scene testimonials section"
	);

	switch ( $scene ) {
		case 'home':
			$body = replace_one( '~<script>\s*\(function \(\) \{\s*var section = document\.getElementById\("testimonials"\);(?:(?!</script>).)*?</script>~s', '', $body, 'home carousel script' );
			break;
		case 'capability':
			$body = replace_one( "~<script>\\s*\\(function\\(\\) \\{\\s*var root=document\\.getElementById\\('tv-cp-page-v1'\\);if\\(!root\\)\\{return;\\}\\s*// Testimonials Carousel(?:(?!</script>).)*?</script>~s", '', $body, 'capability carousel script' );
			break;
		case 'solution':
			$body = replace_one( '~[ \t]*// Automatic horizontal carousel; arrows and touch gestures also change the slide\.\s+var storyStage = (?:(?!</script>).)*?\n[ \t]*showStory\(0\);[ \t]*\r?\n~s', '', $body, 'solution carousel controller' );
			break;
		case 'epc':
			// The German gallery source switch sits between the two old carousel controllers.
			$body = replace_one( '~[ \t]*// 4\. Testimonials Interactive Slide Carousel Controller\s+var testiCards = (?:(?!</script>).)*?(?=^[ \t]*if\(/\^de/i\.test\(document\.documentElement)~ms', '', $body, 'EPC slide controller' );
			$body = replace_one( "~[ \\t]*var lkTestiTrack=document\\.getElementById\\('testi-track'\\);(?:(?!</script>).)*?\\n[ \\t]*lkTestiFollow\\(\\);\\s*\\}\\r?\\n~s", '', $body, 'EPC slide follower' );
			$body = preg_replace( '~#tv-solutions-developers-v1 \.lk-testi-trustpilot-badge(?: \.star)?\{[^{}]*\}~', '', $body ) ?? throw new RuntimeException( 'Invalid EPC style range.' );
			break;
	}
	return $body;
}

/**
 * Extend only the managed Apache block, preserving its line endings.
 *
 * @param string $original Original rewrite file.
 * @throws RuntimeException When the managed block is missing or ambiguous.
 */
function published_edge( string $original ): string {
	$published = preg_replace_callback(
		'~^# BEGIN Linker static asset cache\r?\n.*?^# END Linker static asset cache(?=\r?$)~ms',
		static function ( array $block_match ): string {
			$rewrite = 'RewriteRule \.(?:woff2?|ttf|otf|webp|avif|png|jpe?g|gif|svg|ico)$ - [E=LINKER_IMMUTABLE_ASSET:1,NC]';
			$expires = 'ExpiresByType image/x-icon "access plus 1 year"';
			$nl      = str_contains( $block_match[0], "\r\n" ) ? "\r\n" : "\n";
			$block   = replace_one( '~^' . preg_quote( $rewrite, '~' ) . '(?=\r?$)~m', str_replace( '|ico)', '|ico|webm|mp4)', $rewrite ), $block_match[0], 'immutable media rewrite' );
			return replace_one( '~^' . preg_quote( $expires, '~' ) . '(?=\r?$)~m', $expires . $nl . 'ExpiresByType video/webm "access plus 1 year"' . $nl . 'ExpiresByType video/mp4 "access plus 1 year"', $block, 'media expiry directives' );
		},
		$original,
		-1,
		$count
	);
	if ( null === $published || 1 !== $count ) {
		throw new RuntimeException( 'Expected one Linker static asset cache block.' );
	}
	return $published;
}

/**
 * Render only the owned substitutions from the captured page bytes.
 *
 * @param array<int,array{body:string,meta:array<string,string|null>}> $before Original page state.
 * @return array<int,array{body:string,meta:array<string,string|null>}> Published page state.
 */
function targets( array $before ): array {
	foreach ( SCENES as $scene => list( $en, $de ) ) {
		foreach ( array( $en, $de ) as $id ) {
			$row           = $before[ $id ];
			$row['body']   = published_page( $row['body'], $scene );
			$before[ $id ] = $row;
		}
	}
	return $before;
}

/**
 * Snapshot the page bytes and precisely the four metadata fields written by Translator.
 *
 * @return array<int,array{body:string,meta:array<string,string|null>}> Original page bytes and translation state.
 * @throws RuntimeException When the translation mapping changed.
 */
function page_state(): array {
	$state = array();
	foreach ( SCENES as list( $en, $de ) ) {
		if ( (int) pll_get_post( $en, 'de' ) !== $de ) {
			throw new RuntimeException( esc_html( "Unexpected German translation for page $en." ) );
		}
		foreach ( array( $en, $de ) as $id ) {
			$keys = $id === $en ? array( State::STATUS, State::NOTE ) : array( State::SOURCE_HASH, State::UNITS );
			$meta = array();
			foreach ( $keys as $key ) {
				$meta[ $key ] = metadata_exists( 'post', $id, $key ) ? get_post_meta( $id, $key, true ) : null;
			}
			$state[ $id ] = array(
				'body' => get_post_field( 'post_content', $id, 'raw' ),
				'meta' => $meta,
			);
		}
	}
	return $state;
}

/**
 * Install reviewed bytes without firing the automatic translation queue or creating revisions.
 *
 * @param array<int,array{body:string,meta:array<string,string|null>}> $old Current rows.
 * @param array<int,array{body:string,meta:array<string,string|null>}> $desired Requested rows.
 * @throws RuntimeException When page writes or readback fail.
 */
function write_pages( array $old, array $desired ): void {
	global $wpdb;
	foreach ( $desired as $id => $row ) {
		if ( $old[ $id ]['body'] !== $row['body'] ) {
			$changed = $wpdb->update(
				$wpdb->posts,
				array( 'post_content' => $row['body'] ),
				array(
					'ID'           => $id,
					'post_content' => $old[ $id ]['body'],
				)
			);
			if ( 1 !== $changed ) {
				throw new RuntimeException( esc_html( "Could not update page $id." ) );
			}
			clean_post_cache( $id );
		}
		foreach ( $row['meta'] as $key => $value ) {
			if ( $old[ $id ]['meta'][ $key ] !== $value ) {
				if ( null === $value ) {
					delete_post_meta( $id, $key );
				} else {
					update_post_meta( $id, $key, wp_slash( $value ) );
				}
			}
		}
	}
	if ( page_state() !== $desired ) {
		throw new RuntimeException( 'Page content or translation metadata failed readback.' );
	}
}

/**
 * Adopt the published pair as the translation baseline while retaining existing structure warnings.
 *
 * @param array<int,array{body:string,meta:array<string,string|null>}> $old Original pair metadata.
 * @throws RuntimeException When a reviewed pair cannot be adopted.
 */
function record_pairs( array $old ): void {
	$languages = new Languages();
	$tokenizer = new HtmlTokenizer();
	$links     = new LinkLocalizer( $languages, $tokenizer );
	$rules     = Rules::load( WP_PLUGIN_DIR . '/linker-i18n/data' );
	$state     = new State();
	$service   = new Translator( $languages, new Planner( new Segmenter( $tokenizer ), new Aligner() ), new Fields(), $state, DeepSeekClient::from_environment( $rules ), new Validator( $rules ), new Twins( $languages, $links, new Projection( $languages ) ), $links );
	foreach ( SCENES as list( $en, $de ) ) {
		$prior_units = $state->units( State::POST, $de );
		$status      = $service->adopt_current( State::POST, $en );
		if ( State::STRUCTURE_MISMATCH === $old[ $en ]['meta'][ State::STATUS ] ) {
			// These manually maintained pairs have unrelated outstanding translation fields.
			// Adopt the reviewed body without marking those existing differences as resolved.
			$unit = $state->units( State::POST, $de )['post_content'] ?? null;
			if ( null === $unit || ! $unit['src'] || ! $unit['out'] ) {
				throw new RuntimeException( esc_html( "Cannot record the reviewed page body for $en." ) );
			}
			$prior_units['post_content'] = $unit;
			$state->save( State::POST, $de, (string) $old[ $de ]['meta'][ State::SOURCE_HASH ], $prior_units );
			$state->set_status( State::POST, $en, State::STRUCTURE_MISMATCH, (string) $old[ $en ]['meta'][ State::NOTE ] );
		} elseif ( State::SYNCED !== $status || ! $service->current( State::POST, $en ) ) {
			throw new RuntimeException( esc_html( "Cannot record the reviewed translation of page $en." ) );
		}
	}
}

/**
 * Read a private recovery file or the site's original rewrite rules.
 *
 * @param string $path Local filename.
 * @throws RuntimeException When the file cannot be read.
 */
function read_bytes( string $path ): string {
	$bytes = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file bytes.
	if ( false === $bytes ) {
		throw new RuntimeException( esc_html( "Cannot read $path." ) );
	}
	return $bytes;
}

/**
 * Stage the complete file before replacing its destination.
 *
 * @param string $path Destination filename.
 * @param string $body Complete file bytes.
 * @param int    $mode Permissions for the published file.
 * @throws RuntimeException When staging or publication fails.
 */
function publish( string $path, string $body, int $mode ): void {
	$tmp = tempnam( dirname( $path ), '.living-proof-' );
	if ( false === $tmp ) {
		throw new RuntimeException( esc_html( "Cannot stage $path." ) );
	}
	try {
		// phpcs:ignore WordPress.WP.AlternativeFunctions -- Preserve permissions and replace by same-directory rename.
		if ( strlen( $body ) !== file_put_contents( $tmp, $body ) || ! chmod( $tmp, $mode ) || ! rename( $tmp, $path ) ) {
			throw new RuntimeException( esc_html( "Cannot publish $path." ) );
		}
	} finally {
		if ( is_file( $tmp ) ) {
			wp_delete_file( $tmp );
		}
	}
}

/**
 * Snapshot, apply, or restore the current installation.
 *
 * @param string[] $args Mode and recovery filename.
 * @throws RuntimeException When current state differs from the snapshot.
 * @throws \Throwable When the transaction fails.
 */
function run( array $args ): void {
	$mode = array_shift( $args );
	if ( 'snapshot' === $mode && '--out' === ( $args[0] ?? null ) ) {
		array_shift( $args );
	}
	if ( 1 !== count( $args ) || ! in_array( $mode, array( 'snapshot', 'apply', 'restore' ), true ) ) {
		throw new RuntimeException( 'Use snapshot [--out] <file>, apply <file>, or restore <file>.' );
	}
	$file = $args[0];
	$edge = ABSPATH . '.htaccess';
	$body = read_bytes( $edge );
	$perm = fileperms( $edge ) & 0777;
	$site = get_option( 'home' );
	$json = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
	if ( 'snapshot' === $mode && ! file_exists( $file ) ) {
		$before = page_state();
		targets( $before );
		$receipt = array(
			'site'        => $site,
			'permissions' => $perm,
			'htaccess'    => $body,
			'before'      => $before,
		);
		published_edge( $body );
		publish( $file, json_encode( $receipt, $json ), 0600 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Preserve exact JSON or throw.
	}
	$receipt = json_decode( read_bytes( $file ), true, 512, JSON_THROW_ON_ERROR );
	if ( $site !== $receipt['site'] || $perm !== $receipt['permissions'] ) {
		throw new RuntimeException( 'Recovery image site or rewrite file permissions differ.' );
	}
	if ( 'snapshot' === $mode ) {
		WP_CLI::success( "Recovery image: $file" );
		return;
	}
	$apply  = 'apply' === $mode;
	$before = $receipt['before'];
	$after  = $receipt['after'] ?? null;
	$rules  = published_edge( $receipt['htaccess'] );
	$target = $apply ? $rules : $receipt['htaccess'];
	if ( ! in_array( $body, array( $rules, $receipt['htaccess'] ), true ) ) {
		throw new RuntimeException( 'The rewrite file changed since the recovery snapshot.' );
	}
	try {
		$changed = NativeTransaction::run(
			static function () use ( $apply, $before, $after, $edge, $body, $target, $perm, $file, $receipt, $json ): bool {
				$now = page_state();
				$new = $apply ? $after : $before;
				if ( $now !== $new ) {
					if ( ( $apply ? $before : $after ) !== $now ) {
						throw new RuntimeException( 'The affected page content or translation state changed since the recovery snapshot.' );
					}
					if ( null === $new ) {
						$new = targets( $before );
						write_pages( $now, $new );
						record_pairs( $before );
						$receipt['after'] = page_state();
						publish( $file, json_encode( $receipt, $json ), 0600 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Preserve exact JSON or throw.
					} else {
						write_pages( $now, $new );
					}
				}
				if ( $target !== $body ) {
					publish( $edge, $target, $perm );
				}
				return ( $apply ? $after : $before ) !== $now || $target !== $body;
			}
		);
	} catch ( \Throwable $error ) {
		if ( $target !== $body && read_bytes( $edge ) === $target ) {
			publish( $edge, $body, $perm );
		}
		throw $error;
	} finally {
		foreach ( SCENES as list( $en, $de ) ) {
			clean_post_cache( $en );
			clean_post_cache( $de );
		}
	}
	WP_CLI::success( $mode . ( $changed ? ': changed.' : ': unchanged.' ) );
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	run( $args ?? array() );
} elseif ( 'cli' === PHP_SAPI && __FILE__ === realpath( $argv[0] ) ) {
	( static function ( array $params ): void {
		if ( 'snapshot' === ( $params[0] ?? '' ) && '--out' === ( $params[1] ?? '' ) ) {
			array_splice( $params, 1, 1 );
		}
		$cmd = array( 'wp' );
		if ( getenv( 'WP_PATH' ) ) {
			$cmd[] = '--path=' . getenv( 'WP_PATH' );
		}
		passthru( implode( ' ', array_map( 'escapeshellarg', array_merge( $cmd, array( 'eval-file', __FILE__ ), $params ) ) ), $status ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_passthru -- Delegate to WP-CLI with separate quoted arguments.
		exit( (int) $status );
	} )( array_slice( $argv, 1 ) );
}

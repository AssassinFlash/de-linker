<?php
/**
 * Repair the reviewed external references in four translated journal pairs.
 *
 * Run with WP-CLI.
 *
 * wp eval-file m21-clean-blocked-external-links.php preview
 * wp eval-file m21-clean-blocked-external-links.php snapshot > private-snapshot.json
 * wp eval-file m21-clean-blocked-external-links.php apply|restore /private/path/to/snapshot.json
 *
 * @package Linker\Migrate
 */

namespace Linker\Commerce\Migrate\M21References;

use Linker\Commerce\Mail\NativeTransaction;
use Linker\I18n\Translation\Fields;
use Linker\I18n\Translation\HtmlTokenizer;
use Linker\I18n\Translation\Segmenter;
use Linker\I18n\Translation\State;
use RuntimeException;
use WP_CLI;

const PAIRS = array(
	554  => array( 6889, 'energylibrary.tesla.com', 'GUID-1EEEC905-EB2C-4EB6-B1DC-B2F16C2D4D74.html' ),
	559  => array( 6899, 'support.energiemanager.gasag.de', '39382934616850-Grid-serving-control-14a-EnWG' ),
	9780 => array( 9781, 'enphase.com', '25624' ),
	9876 => array( 9877, 'energylibrary.tesla.com', 'Powerwall-Warranty-EN.pdf' ),
);

/**
 * Replace only the anchor tags, retaining every byte of the cited text and inline formatting.
 *
 * @param string $html     Original post body.
 * @param string $host     Reviewed reference hostname.
 * @param string $filename Last path segment of the reviewed reference.
 * @param int    $count    Number of converted references.
 * @throws RuntimeException When a matched anchor is malformed.
 */
function citations( string $html, string $host, string $filename, int &$count ): string {
	$parts = wp_html_split( $html );
	$open  = false;
	$count = 0;
	foreach ( $parts as &$part ) {
		if ( $open && preg_match( '~^</a\s*>$~i', $part ) ) {
			$part = '</cite>';
			$open = false;
		} elseif ( preg_match( '~^<a[\s>]~i', $part ) ) {
			if ( $open ) {
				throw new RuntimeException( 'Unexpected nested reference.' );
			}
			$tag = new \WP_HTML_Tag_Processor( $part );
			$tag->next_tag( array( 'tag_name' => 'A' ) );
			$url = (string) $tag->get_attribute( 'href' );
			if ( wp_parse_url( $url, PHP_URL_HOST ) === $host && basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) === $filename ) {
				$part = '<cite>';
				$open = true;
				++$count;
			}
		}
	}
	if ( $open ) {
		throw new RuntimeException( 'Unclosed reference.' );
	}
	return implode( '', $parts );
}

/**
 * Read a reviewed journal post before comparing the pair.
 *
 * @param int $id Published journal ID.
 * @throws RuntimeException When the requested journal record is missing or unpublished.
 */
function published_post( int $id ): \WP_Post {
	$post = get_post( $id );
	if ( ! $post instanceof \WP_Post || 'post' !== $post->post_type || 'publish' !== $post->post_status ) {
		throw new RuntimeException( esc_html( "Expected published journal post {$id}." ) );
	}
	return $post;
}

/**
 * The source fingerprint used by the journal translator and reviewed-page-pair.php.
 *
 * @param \WP_Post $source  English post.
 * @param string   $content Body to include in the fingerprint.
 */
function source_hash( \WP_Post $source, string $content ): string {
	$fields                    = ( new Fields() )->of_post( $source );
	$fields['post_content'][0] = $content;
	$parts                     = array();
	foreach ( $fields as $field => list( $value ) ) {
		$parts[] = $field . "\0" . $value;
	}
	return sha1( implode( "\1", $parts ) );
}

/**
 * Read exactly the columns and translation records used by this change.
 *
 * @return array<int,array<string,string>> Journal fields by published post ID.
 * @throws RuntimeException When the published translations differ from the reviewed pair.
 */
function read_state(): array {
	$rows = array();
	foreach ( PAIRS as $en => list( $de ) ) {
		if ( (int) pll_get_post( $en, 'de' ) !== $de ) {
			throw new RuntimeException( esc_html( "Unexpected translation for post {$en}." ) );
		}
		$source      = published_post( $en );
		$rows[ $en ] = array(
			'body'   => $source->post_content,
			'source' => source_hash( $source, $source->post_content ),
			'status' => get_post_meta( $en, State::STATUS, true ),
		);
		$rows[ $de ] = array(
			'body'  => published_post( $de )->post_content,
			'hash'  => get_post_meta( $de, State::SOURCE_HASH, true ),
			'units' => get_post_meta( $de, State::UNITS, true ),
		);
	}
	return $rows;
}

/**
 * Plan the citation edits and update the three current translation records.
 *
 * @param array<int,array<string,string>> $before Saved journal fields.
 * @param array<int,int>                  $counts Number of matching references by post ID.
 * @return array<int,array<string,string>> Expected journal fields.
 * @throws RuntimeException If the updated translation data cannot be encoded.
 */
function plan( array $before, array &$counts ): array {
	$after     = $before;
	$segmenter = new Segmenter( new HtmlTokenizer() );
	foreach ( PAIRS as $en => list( $de, $host, $filename ) ) {
		foreach ( array( $en, $de ) as $id ) {
			$count                = 0;
			$after[ $id ]['body'] = citations( $before[ $id ]['body'], $host, $filename, $count );
			$counts[ $id ]        = $count;
		}
		$after[ $en ]['source'] = source_hash( published_post( $en ), $after[ $en ]['body'] );
		if ( State::SYNCED !== $before[ $en ]['status'] || $before[ $en ]['source'] !== $before[ $de ]['hash'] || $after[ $en ]['source'] === $before[ $en ]['source'] ) {
			continue;
		}
		$units                        = json_decode( $before[ $de ]['units'], true, 512, JSON_THROW_ON_ERROR );
		$units['post_content']['src'] = $segmenter->html( $after[ $en ]['body'] )->hashes();
		$units['post_content']['out'] = $segmenter->html( $after[ $de ]['body'] )->hashes();
		$encoded                      = wp_json_encode( $units, JSON_THROW_ON_ERROR );
		if ( false === $encoded ) {
			throw new RuntimeException( 'Could not encode the updated translation record.' );
		}
		$after[ $de ]['units'] = $encoded;
		$after[ $de ]['hash']  = $after[ $en ]['source'];
	}
	return $after;
}

/**
 * Lock all eight native records before checking the original or restored state.
 *
 * @param array<int,array<string,string>> $original Expected current journal fields.
 * @param array<int,array<string,string>> $target   Desired journal fields.
 * @throws RuntimeException When locking, comparison, persistence or readback fails.
 */
function write_snapshot( array $original, array $target ): bool {
	global $wpdb;
	foreach ( PAIRS as $en => list( $de ) ) {
		foreach ( array(
			$wpdb->posts    => 'ID',
			$wpdb->postmeta => 'post_id',
		) as $table => $field ) {
			if ( false === $wpdb->query( $wpdb->prepare( 'SELECT %i FROM %i WHERE %i IN (%d,%d) FOR UPDATE', $field, $table, $field, $en, $de ) ) ) {
				throw new RuntimeException( 'Could not lock the reviewed journal records.' );
			}
		}
		foreach ( array( $en, $de ) as $id ) {
			wp_cache_delete( $id, 'posts' );
			wp_cache_delete( $id, 'post_meta' );
		}
	}
	$live = read_state();
	if ( $live === $target ) {
		return false;
	}
	if ( $live !== $original || array_keys( $live ) !== array_keys( $target ) ) {
		throw new RuntimeException( 'Journal data differs from the private snapshot.' );
	}
	foreach ( $target as $id => $row ) {
		if ( $live[ $id ]['body'] !== $row['body'] && 1 !== $wpdb->update( $wpdb->posts, array( 'post_content' => $row['body'] ), array( 'ID' => $id ) ) ) {
			throw new RuntimeException( esc_html( "Could not update the citation on post {$id}." ) );
		}
		foreach ( array(
			'hash'  => State::SOURCE_HASH,
			'units' => State::UNITS,
		) as $key => $meta ) {
			if ( isset( $row[ $key ] ) && $live[ $id ][ $key ] !== $row[ $key ] ) {
				update_post_meta( $id, $meta, wp_slash( $row[ $key ] ) );
			}
		}
		wp_cache_delete( $id, 'posts' );
	}
	if ( read_state() !== $target ) {
		throw new RuntimeException( 'Journal citation readback differed from the snapshot.' );
	}
	return true;
}

/**
 * Preview, stream a private snapshot, or transact against that snapshot.
 *
 * @param string[] $args WP-CLI mode and private snapshot path.
 * @throws RuntimeException When the request or recovery image does not match this site.
 */
function run( array $args ): void {
	$mode = $args[0] ?? 'preview';
	$site = get_option( 'home' );
	if ( in_array( $mode, array( 'preview', 'snapshot' ), true ) ) {
		$before = read_state();
		$counts = array();
		$after  = plan( $before, $counts );
		if ( 'snapshot' === $mode && ( count( PAIRS ) * 2 !== count( $counts ) || array_diff( $counts, array( 1 ) ) ) ) {
			throw new RuntimeException( 'A fresh snapshot requires one reviewed citation per post; use the saved snapshot to repeat or restore.' );
		}
		$report = 'snapshot' === $mode ? compact( 'site', 'before', 'after' ) : $counts;
		echo wp_json_encode( $report, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "\n";
		return;
	}
	if ( ! in_array( $mode, array( 'apply', 'restore' ), true ) || 2 !== count( $args ) ) {
		throw new RuntimeException( 'Expected preview, snapshot or apply|restore followed by the private snapshot path.' );
	}
	$bytes = file_get_contents( $args[1] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read exact bytes from the operator's local recovery file.
	if ( false === $bytes ) {
		throw new RuntimeException( 'Could not read the private journal snapshot.' );
	}
	$snapshot = json_decode( $bytes, true, 512, JSON_THROW_ON_ERROR );
	if ( $site !== $snapshot['site'] ) {
		throw new RuntimeException( 'Site identity differs from the snapshot.' );
	}
	$apply = 'apply' === $mode;
	try {
		$changed = NativeTransaction::run(
			static fn() => write_snapshot( $snapshot[ $apply ? 'before' : 'after' ], $snapshot[ $apply ? 'after' : 'before' ] )
		);
	} finally {
		foreach ( PAIRS as $en => list( $de ) ) {
			clean_post_cache( $en );
			clean_post_cache( $de );
		}
	}
	WP_CLI::success( $mode . ( $changed ? ' changed 8 posts.' : ' already complete.' ) );
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	try {
		run( $args ?? array() );
	} catch ( \Throwable $error ) {
		WP_CLI::error( $error->getMessage() );
	}
}

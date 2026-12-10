<?php
/**
 * Repair the reviewed external references in four translated journal pairs.
 *
 * wp eval-file m21-clean-blocked-external-links.php preview
 * wp eval-file m21-clean-blocked-external-links.php snapshot > private-snapshot.json
 * wp eval-file m21-clean-blocked-external-links.php apply|restore /private/path/to/snapshot.json
 *
 * @package Linker\Migrate
 */

namespace Linker\Migrate\M21References;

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

/** Replace only the anchor tags, retaining every byte of the cited text and inline formatting. */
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
			$tag->next_tag( 'A' );
			$url = (string) $tag->get_attribute( 'href' );
			if ( $host === wp_parse_url( $url, PHP_URL_HOST ) && $filename === basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) ) {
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

/** The source fingerprint used by the journal translator and reviewed-page-pair.php. */
function source_hash( int $en, string $content ): string {
	$fields                    = ( new Fields() )->of_post( get_post( $en ) );
	$fields['post_content'][0] = $content;
	$parts                     = array();
	foreach ( $fields as $field => list( $value ) ) {
		$parts[] = $field . "\0" . $value;
	}
	return sha1( implode( "\1", $parts ) );
}

/** Read exactly the columns and translation records used by this change. */
function read_state(): array {
	$rows = array();
	foreach ( PAIRS as $en => list( $de ) ) {
		if ( (int) pll_get_post( $en, 'de' ) !== $de ) {
			throw new RuntimeException( "Unexpected translation for post {$en}." );
		}
		foreach ( array( $en, $de ) as $id ) {
			$post = get_post( $id );
			if ( ! $post instanceof \WP_Post || 'post' !== $post->post_type || 'publish' !== $post->post_status ) {
				throw new RuntimeException( "Expected published journal post {$id}." );
			}
			$rows[ $id ] = array( 'body' => $post->post_content );
		}
		$rows[ $en ]['source'] = source_hash( $en, $rows[ $en ]['body'] );
		$rows[ $en ]['status'] = get_post_meta( $en, State::STATUS, true );
		$rows[ $de ]['hash']   = get_post_meta( $de, State::SOURCE_HASH, true );
		$rows[ $de ]['units']  = get_post_meta( $de, State::UNITS, true );
	}
	return $rows;
}

/** Plan the exact result without disturbing unrelated or already-stale translations. */
function plan( array $before, array &$counts ): array {
	$after     = $before;
	$segmenter = new Segmenter( new HtmlTokenizer() );
	foreach ( PAIRS as $en => list( $de, $host, $filename ) ) {
		foreach ( array( $en, $de ) as $id ) {
			$count                = 0;
			$after[ $id ]['body'] = citations( $before[ $id ]['body'], $host, $filename, $count );
			$counts[ $id ]        = $count;
		}
		$after[ $en ]['source'] = source_hash( $en, $after[ $en ]['body'] );
		if ( State::SYNCED !== $before[ $en ]['status'] || $before[ $en ]['source'] !== $before[ $de ]['hash'] || $after[ $en ]['source'] === $before[ $en ]['source'] ) {
			continue;
		}
		$units                        = json_decode( $before[ $de ]['units'], true, 512, JSON_THROW_ON_ERROR );
		$units['post_content']['src'] = $segmenter->html( $after[ $en ]['body'] )->hashes();
		$units['post_content']['out'] = $segmenter->html( $after[ $de ]['body'] )->hashes();
		$after[ $de ]['units']        = wp_json_encode( $units );
		$after[ $de ]['hash']         = $after[ $en ]['source'];
	}
	return $after;
}

/** Lock all eight native records before checking the original or restored state. */
function write_snapshot( array $original, array $target ): bool {
	global $wpdb;
	$ids = array_merge( array_keys( PAIRS ), array_column( PAIRS, 0 ) );
	$sql = implode( ',', array_map( 'intval', $ids ) );
	foreach ( array( $wpdb->posts => 'ID', $wpdb->postmeta => 'post_id' ) as $table => $field ) {
		if ( false === $wpdb->query( $wpdb->prepare( "SELECT %i FROM %i WHERE %i IN ($sql) FOR UPDATE", $field, $table, $field ) ) ) {
			throw new RuntimeException( 'Could not lock the reviewed journal records.' );
		}
	}
	foreach ( $ids as $id ) {
		wp_cache_delete( $id, 'posts' );
		wp_cache_delete( $id, 'post_meta' );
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
			throw new RuntimeException( "Could not update the citation on post {$id}." );
		}
		foreach ( array( 'hash' => State::SOURCE_HASH, 'units' => State::UNITS ) as $key => $meta ) {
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

/** Preview, stream a private snapshot to the operator, or transact against that snapshot. */
function run( array $args ): void {
	$mode = $args[0] ?? 'preview';
	$site = get_option( 'home' );
	if ( in_array( $mode, array( 'preview', 'snapshot' ), true ) ) {
		$before = read_state();
		$counts = array();
		$after  = plan( $before, $counts );
		if ( 'snapshot' === $mode && ( 1 !== min( $counts ) || 1 !== max( $counts ) ) ) {
			throw new RuntimeException( 'A fresh snapshot requires one reviewed citation per post; use the saved snapshot to repeat or restore.' );
		}
		$report = 'snapshot' === $mode ? compact( 'site', 'before', 'after' ) : $counts;
		WP_CLI::line( json_encode( $report, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
		return;
	}
	if ( ! in_array( $mode, array( 'apply', 'restore' ), true ) || 2 !== count( $args ) ) {
		throw new RuntimeException( 'Expected preview, snapshot or apply|restore followed by the private snapshot path.' );
	}
	$snapshot = json_decode( file_get_contents( $args[1] ), true, 512, JSON_THROW_ON_ERROR );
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

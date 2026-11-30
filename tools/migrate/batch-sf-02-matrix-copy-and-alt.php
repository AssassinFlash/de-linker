<?php
/**
 * Publish or restore cited product facts, reviewed bilingual copy and image descriptions.
 *
 * Run with wp eval-file (or php with WP_PATH set). Use snapshot --out <file>,
 * then apply or restore with the same private recovery file.
 *
 * @package Linker\Migrate
 */

namespace Linker\Commerce\Migrate\Sf02;

use Linker\Commerce\Mail\NativeTransaction;
use Linker\Commerce\Products\Publication\EvidenceBindings;
use Linker\Commerce\Products\Publication\Module as PublicationModule;
use Linker\I18n\{Languages, LinkLocalizer, Twins};
use Linker\I18n\Translation\{Aligner, DeepSeekClient, Fields, HtmlTokenizer, Planner, Rules, Segmenter, State, Translator, Validator};
use Linker\I18n\Woo\Projection;
use RuntimeException;
use WP_CLI;

const LEGACY = '_tv_legacy_acf_json';
const GERMAN = '_linker_de_acf_json';
const FAQ    = '_linker_faqs';

/**
 * Source fields for each editorial change. Localized product panels read German ACF on the English object.
 *
 * @return array<int,array<string,string[]>>
 */
function plan(): array {
	$rows = array();
	$add  = static function ( array $ids, array $keys, string $rule ) use ( &$rows ): void {
		foreach ( $ids as $id ) {
			foreach ( $keys as $key ) {
				$rows[ $id ][ $key ][] = $rule;
			}
		}
	};
	$add( array( 13, 6913, 842, 6867, 826, 6869, 862, 6865, 2748, 6700 ), array( 'post_content' ), 'images' );
	$add( array( 551, 552, 553, 554, 559, 560, 9365, 6883, 6885, 6887, 6889, 6899, 6901, 9439 ), array( 'post_content' ), 'badge' );
	$add( array( 6516, 6517, 6518 ), array( LEGACY ), 'amp_article' );
	$add( array( 6588, 6586, 6585 ), array( 'post_excerpt' ), 'sts_article' );
	$add( array( 1832, 2067, 2068, 2069, 2070, 2092 ), array( LEGACY, GERMAN ), 'controller_label' );
	$add( array( 28 ), array( '_seopress_titles_title', '_seopress_social_fb_title', '_seopress_social_twitter_title' ), 'inquiries' );
	$add( array( 2093 ), array( LEGACY, 'post_excerpt' ), 'optimizer' );
	$add( array( 2092 ), array( LEGACY ), 'initialization' );
	$add( array( 3618 ), array( LEGACY, 'post_content' ), 'visualization' );
	$add( array( 2415 ), array( LEGACY ), 'optimized' );
	$add( array( 9365 ), array( 'post_content' ), 'temperature' );
	$add( array( 3585 ), array( LEGACY, FAQ ), 'temperature' );
	$add( array( 1959, 1960, 1961 ), array( FAQ ), 'cabinet_units' );
	$add( array( 6513, 3583, 6514, 6518, 6582, 6666, 6581, 6577 ), array( FAQ ), 'energy_range' );
	foreach ( array( 6628, 6627, 6752, 6751, 6838, 6837, 6589, 6811, 6810, 6809, 6588, 6587, 6586, 6585, 6584, 6654 ) as $de ) {
		$en = (int) pll_get_post( $de, 'en' );
		$add( array( $en ), array( GERMAN ), in_array( $de, array( 6628, 6627, 6752, 6751, 6838, 6837 ), true ) ? 'voltage' : 'standby' );
	}
	foreach ( array( 9339, 9341 ) as $de ) {
		$add( array( (int) pll_get_post( $de, 'en' ), $de ), array( FAQ ), 'voltage' );
	}
	return $rows;
}

/**
 * Describe the reviewed photos in each language and expose their media wrappers to screen readers.
 *
 * @param string $body Stored page HTML.
 * @param int    $id Page ID.
 * @throws RuntimeException When the markup no longer contains the expected number of photos.
 */
function image_copy( string $body, int $id ): string {
	$alts = json_decode( read_file( __DIR__ . '/sf-02-image-alt.json' ), true, 512, JSON_THROW_ON_ERROR );
	$lang = pll_get_post_language( $id );
	$en   = (int) pll_get_post( $id, 'en' );
	$html = new \WP_HTML_Tag_Processor( $body );
	$seen = array();
	while ( $html->next_tag() ) {
		if ( 826 === $en && 'true' === $html->get_attribute( 'aria-hidden' ) ) {
			foreach ( array( 'installer-hero-media', 'installer-hero-main', 'installer-hero-inset', 'lk-tool-advisor-photo', 'installer-pkg-photo' ) as $class ) {
				if ( $html->has_class( $class ) ) {
					$html->remove_attribute( 'aria-hidden' );
					break;
				}
			}
		}
		if ( 'IMG' !== $html->get_tag() ) {
			continue;
		}
		$file = basename( (string) $html->get_attribute( 'src' ) );
		if ( isset( $alts[ $file ][ $lang ] ) ) {
			if ( '' === trim( (string) $html->get_attribute( 'alt' ) ) ) {
				$html->set_attribute( 'alt', $alts[ $file ][ $lang ] );
			}
			$html->remove_attribute( 'aria-hidden' );
			$seen[ $file ] = true;
		}
	}
	$expected = array(
		13   => 1,
		826  => 6,
		842  => 5,
		862  => 2,
		2748 => 1,
	);
	if ( count( $seen ) !== $expected[ $en ] ) {
		throw new RuntimeException( esc_html( "Marketing image coverage differs on page $id." ) );
	}
	return $html->get_updated_html();
}

/**
 * Correct the redundant label only on the model row of the controller group.
 *
 * @param string $json Stored ACF data.
 * @param bool   $german German edition.
 * @throws RuntimeException When the reviewed row is missing.
 */
function controller_label( string $json, bool $german ): string {
	$label = $german ? 'Steuermodul' : 'Control module';
	$model = $german ? 'Modell' : 'Model';
	$data  = json_decode( $json, true, 512, JSON_THROW_ON_ERROR );
	foreach ( $data['spec_groups'] as &$group ) {
		if ( $label === $group['spec_group_title'] ) {
			foreach ( $group['spec_rows'] as &$row ) {
				if ( 'BC2-HV1' === $row['spec_value'] && in_array( $row['spec_label'], array( $label, $model ), true ) ) {
					if ( $row['spec_label'] === $model ) {
						return $json;
					}
					$row['spec_label'] = $model;
					return encode( $data );
				}
			}
		}
	}
	throw new RuntimeException( 'Expected the BC2-HV1 controller model row.' );
}

/**
 * Apply one copy change to its reviewed HTML, excerpt or stored JSON field.
 *
 * @param string $value Original text.
 * @param string $rule Editorial choice.
 * @param int    $id Post ID.
 * @param string $key Database field.
 * @throws \LogicException When the copy plan selects an unknown rule.
 */
function edited( string $value, string $rule, int $id, string $key ): string {
	switch ( $rule ) {
		case 'images':
			return image_copy( $value, $id );
		case 'controller_label':
			return controller_label( $value, GERMAN === $key );
		case 'badge':
			return (string) preg_replace( '~(>(?:short answer|kurzantwort)</span>)(?=\S)~iu', '$1 ', $value );
		case 'amp_article':
			return str_replace( 'a 80 A', 'an 80 A', $value );
		case 'sts_article':
			return str_replace( 'einen STS Cabinet', 'ein STS Cabinet', $value );
		case 'inquiries':
			return 'Contact Linker | Solar & Storage Inquiries';
		case 'optimizer':
			return str_replace( 'optimiser', 'optimizer', $value );
		case 'initialization':
			return str_replace( 'initialisation', 'initialization', $value );
		case 'visualization':
			return str_replace( 'visualisation', 'visualization', $value );
		case 'optimized':
			return str_replace( 'AI-optimised', 'AI-optimized', $value );
		case 'temperature':
			return str_replace( '-20°C', '-20 °C', $value );
		case 'energy_range':
			return str_replace( '5-108kWh', '5–108 kWh', $value );
		case 'standby':
			return (string) preg_replace( '~in den Standby\b(?!-Modus)~u', 'in den Standby-Modus', $value );
		case 'voltage':
			return str_replace( array( 'von 180–800 V', 'von 180–1.000 V' ), array( 'von 180 bis 800 V', 'von 180 bis 1.000 V' ), $value );
		case 'cabinet_units':
			$data = json_decode( $value, true, 512, JSON_THROW_ON_ERROR );
			foreach ( $data as &$entry ) {
				foreach ( array( 'answer', 'answer_de' ) as $field ) {
					if ( isset( $entry[ $field ] ) ) {
						$text            = (string) preg_replace( '~(?<=\d)(V|Ah|kWh)\b~', ' $1', $entry[ $field ] );
						$entry[ $field ] = (string) preg_replace( '~(V|Ah)\s*/\s*(?=\d)~', '$1 / ', $text );
					}
				}
			}
			return encode( $data );
	}
	throw new \LogicException( esc_html( "Unknown copy change: $rule." ) );
}

/**
 * Read the exact managed field, including a missing metadata row.
 *
 * @param int    $id Post ID.
 * @param string $key Native field or metadata key.
 */
function field( int $id, string $key ): mixed {
	if ( in_array( $key, array( 'post_content', 'post_excerpt' ), true ) ) {
		return get_post_field( $key, $id, 'raw' );
	}
	return metadata_exists( 'post', $id, $key ) ? get_post_meta( $id, $key, true ) : null;
}

/**
 * Capture editorial values, the translation baselines and FAQ bindings before any write.
 *
 * @return array<string,mixed>
 * @throws RuntimeException If a listed pair or the assigned categories cannot be resolved.
 */
function editorial_state(): array {
	$fields = array();
	$pairs  = array();
	foreach ( plan() as $id => $keys ) {
		$en = (int) pll_get_post( $id, 'en' );
		$de = (int) pll_get_post( $id, 'de' );
		if ( ! $en || ! $de || $en === $de || ! in_array( $id, array( $en, $de ), true ) ) {
			throw new RuntimeException( esc_html( "Missing language pair for $id." ) );
		}
		$pairs[ $en ] = $de;
		foreach ( array_keys( $keys ) as $key ) {
			$fields[ $id ][ $key ] = field( $id, $key );
		}
		if ( isset( $keys[ FAQ ] ) ) {
			$fields[ $en ][ EvidenceBindings::FAQ_META_KEY ] = field( $en, EvidenceBindings::FAQ_META_KEY );
		}
	}
	foreach ( $pairs as $en => $de ) {
		foreach ( array( State::STATUS, State::NOTE ) as $key ) {
			$fields[ $en ][ $key ] = field( $en, $key );
		}
		foreach ( array( State::SOURCE_HASH, State::UNITS ) as $key ) {
			$fields[ $de ][ $key ] = field( $de, $key );
		}
	}
	$terms = wp_get_post_categories( 9439 );
	if ( is_wp_error( $terms ) ) {
		throw new RuntimeException( esc_html( $terms->get_error_message() ) );
	}
	$terms = array_map( 'intval', $terms );
	sort( $terms );
	return array(
		'fields'     => $fields,
		'pairs'      => $pairs,
		'categories' => $terms,
	);
}

/**
 * Write changed rows and invalidate the matching native post caches.
 *
 * @param array<int,array<string,mixed>> $from Current values.
 * @param array<int,array<string,mixed>> $to Desired values.
 * @throws RuntimeException When a row cannot be written exactly.
 */
function write_fields( array $from, array $to ): void {
	global $wpdb;
	foreach ( $to as $id => $fields ) {
		foreach ( $fields as $key => $value ) {
			if ( $value === $from[ $id ][ $key ] ) {
				continue;
			}
			if ( in_array( $key, array( 'post_content', 'post_excerpt' ), true ) ) {
				if ( 1 !== $wpdb->update(
					$wpdb->posts,
					array( $key => $value ),
					array(
						'ID' => $id,
						$key => $from[ $id ][ $key ],
					)
				) ) {
					throw new RuntimeException( esc_html( "Cannot update $key for post $id." ) );
				}
				clean_post_cache( $id );
			} elseif ( null === $value ) {
				delete_post_meta( $id, $key );
			} else {
				update_post_meta( $id, $key, wp_slash( $value ) );
			}
			if ( field( $id, $key ) !== $value ) {
				throw new RuntimeException( esc_html( "Stored value differs for post $id, $key." ) );
			}
		}
	}
}

/**
 * Keep the German category on the reviewed German blog post.
 *
 * @param int[] $terms Original categories.
 * @return int[]
 * @throws RuntimeException When the German category does not exist.
 */
function german_categories( array $terms ): array {
	$german = array();
	foreach ( $terms as $id ) {
		$term = get_term( $id, 'category' );
		if ( $term instanceof \WP_Term && 'Battery Storage' === $term->name && 'en' === pll_get_term_language( $id ) ) {
			$id         = (int) pll_get_term( $id, 'de' );
			$translated = get_term( $id, 'category' );
			if ( ! $translated instanceof \WP_Term || 'Batteriespeicher' !== $translated->name ) {
				throw new RuntimeException( 'Expected the paired German battery storage category.' );
			}
		}
		$german[] = $id;
	}
	$german = array_values( array_unique( $german ) );
	sort( $german );
	return $german;
}

/**
 * Record reviewed wording using the native translation engine.
 *
 * @param array<string,mixed> $before Original paired values.
 * @param int[]               $changed_pairs English sources of the edited pairs.
 * @throws RuntimeException When the translation cannot be adopted.
 */
function adopt_copy( array $before, array $changed_pairs ): void {
	$languages = new Languages();
	$tokenizer = new HtmlTokenizer();
	$links     = new LinkLocalizer( $languages, $tokenizer );
	$rules     = Rules::load( WP_PLUGIN_DIR . '/linker-i18n/data' );
	$service   = new Translator( $languages, new Planner( new Segmenter( $tokenizer ), new Aligner() ), new Fields(), new State(), DeepSeekClient::from_environment( $rules ), new Validator( $rules ), new Twins( $languages, $links, new Projection( $languages ) ), $links );
	foreach ( $changed_pairs as $en ) {
		if ( State::SYNCED === $before['fields'][ $en ][ State::STATUS ] ) {
			if ( State::SYNCED !== $service->adopt_current( State::POST, $en ) || ! $service->current( State::POST, $en ) ) {
				throw new RuntimeException( esc_html( "Cannot record the reviewed translation of page $en." ) );
			}
		}
	}
}

/**
 * Apply the reviewed text while retaining unrelated fields and term assignments.
 *
 * @param array<string,mixed> $before Original editorial state.
 * @throws RuntimeException When post or term data does not match the reviewed operation.
 */
function apply_copy( array $before ): void {
	$next          = $before['fields'];
	$faqs          = array();
	$changed_pairs = array();
	foreach ( plan() as $id => $keys ) {
		foreach ( $keys as $key => $rules ) {
			$value = $next[ $id ][ $key ];
			foreach ( $rules as $rule ) {
				// SEOPress mirrors the document title when the social override is absent.
				if ( 'inquiries' === $rule && null === $value && str_starts_with( $key, '_seopress_social_' ) ) {
					continue;
				}
				if ( ! is_string( $value ) && 'inquiries' !== $rule ) {
					throw new RuntimeException( esc_html( "Missing $key on post $id." ) );
				}
				$value = edited( (string) $value, $rule, $id, $key );
			}
			$next[ $id ][ $key ] = $value;
			if ( $value !== $before['fields'][ $id ][ $key ] ) {
				$en                   = (int) pll_get_post( $id, 'en' );
				$changed_pairs[ $en ] = true;
				if ( FAQ === $key ) {
					$faqs[ $en ] = true;
				}
			}
		}
	}
	write_fields( $before['fields'], $next );
	foreach ( array_keys( $faqs ) as $en ) {
		EvidenceBindings::capture_faqs( $en );
	}
	set_categories( $before['categories'], german_categories( $before['categories'] ) );
	adopt_copy( $before, array_keys( $changed_pairs ) );
}

/**
 * Set and read back the category membership of the reviewed post.
 *
 * @param int[] $old Existing IDs.
 * @param int[] $new_ids Desired IDs.
 * @throws RuntimeException When a term write fails.
 */
function set_categories( array $old, array $new_ids ): void {
	if ( $old === $new_ids ) {
		return;
	}
	global $wp_filter;
	// This is an exact restore as well as a publication. Polylang would translate the original English term on write.
	$paused = array();
	foreach ( $wp_filter['set_object_terms']->callbacks[10] ?? array() as $callback ) {
		$handler = $callback['function'];
		if ( is_array( $handler ) && is_object( $handler[0] ) && in_array( get_class( $handler[0] ), array( 'PLL_CRUD_Posts', 'PLL_Sync_Tax' ), true ) && 'set_object_terms' === $handler[1] ) {
			remove_action( 'set_object_terms', $handler, 10 );
			$paused[] = $callback;
		}
	}
	try {
		$result = wp_set_post_categories( 9439, $new_ids );
	} finally {
		foreach ( $paused as $callback ) {
			add_action( 'set_object_terms', $callback['function'], 10, $callback['accepted_args'] );
		}
	}
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( esc_html( $result->get_error_message() ) );
	}
	$read = wp_get_post_categories( 9439 );
	if ( is_wp_error( $read ) ) {
		throw new RuntimeException( esc_html( $read->get_error_message() ) );
	}
	sort( $read );
	if ( $read !== $new_ids ) {
		throw new RuntimeException( 'German blog categories failed readback.' );
	}
}

/** Both evidence captures are explicit in this transaction. */
function explicit_capture(): void {
	global $wp_filter;
	foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
		foreach ( $wp_filter[ $hook ]->callbacks[10] ?? array() as $callback ) {
			$handler = $callback['function'];
			if ( is_array( $handler ) && $handler[0] instanceof PublicationModule && 'managed_documents' === $handler[1] ) {
				remove_action( $hook, $handler, 10 );
			}
		}
	}
}

/**
 * Publish a complete private recovery image by same-directory rename.
 *
 * @param string $path Destination on the local filesystem.
 * @param string $body Complete file contents.
 * @param int    $mode Permissions to preserve.
 * @throws RuntimeException When staging or publication fails.
 */
function publish( string $path, string $body, int $mode ): void {
	$tmp = tempnam( dirname( $path ), '.sf02-' );
	if ( false === $tmp ) {
		throw new RuntimeException( esc_html( "Cannot stage $path." ) );
	}
	try {
		// phpcs:ignore WordPress.WP.AlternativeFunctions -- Install by same-directory rename with the original permissions.
		if ( ! chmod( $tmp, $mode ) || strlen( $body ) !== file_put_contents( $tmp, $body ) || ! rename( $tmp, $path ) ) {
			throw new RuntimeException( esc_html( "Cannot publish $path." ) );
		}
	} finally {
		if ( is_file( $tmp ) ) {
			wp_delete_file( $tmp );
		}
	}
}

/**
 * Read the exact contents of a local recovery image or rewrite file.
 *
 * @param string $file Local path.
 * @throws RuntimeException When the file cannot be read.
 */
function read_file( string $file ): string {
	$bytes = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Exact local file bytes.
	if ( false === $bytes ) {
		throw new RuntimeException( esc_html( "Cannot read $file." ) );
	}
	return $bytes;
}

/**
 * Encode the complete preimage before publishing it.
 *
 * @param array<string,mixed> $receipt Recovery data.
 */
function encode( array $receipt ): string {
	return json_encode( $receipt, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Exact JSON or an exception.
}


/**
 * Read the exact technical rows captured by this receipt.
 *
 * @param array<int,array<string,mixed>> $figures Reviewed figure plan.
 * @return array<int,array<string,mixed>>
 */
function figure_rows( array $figures ): array {
	$rows = array();
	foreach ( array_keys( $figures ) as $id ) {
		$rows[ $id ] = Figures\read_rows( $id );
	}
	return $rows;
}

/**
 * Snapshot or transact the complete batch against one installed WordPress site.
 *
 * @param string[] $args CLI mode and snapshot path.
 * @throws RuntimeException If the installation or scoped values differ from the recovery image.
 */
function run( array $args ): void {
	require_once __DIR__ . '/sf-02-product-figures.php';
	if ( '--' === ( $args[0] ?? '' ) ) {
		array_shift( $args );
	}
	$mode = array_shift( $args );
	if ( 'snapshot' === $mode && '--out' === ( $args[0] ?? '' ) ) {
		array_shift( $args );
	}
	$file = $args[0] ?? getenv( 'HOME' ) . '/de-linker-data/acceptance/sf-batch-2/pre-migration-snapshot.json';
	if ( count( $args ) > 1 || ! in_array( $mode, array( 'snapshot', 'apply', 'restore' ), true ) ) {
		throw new RuntimeException( 'Expected snapshot [--out] <file>, apply <file> or restore <file>.' );
	}
	$site = get_option( 'home' );
	if ( 'snapshot' === $mode && ! file_exists( $file ) ) {
		$receipt = array(
			'site'    => $site,
			'copy'    => editorial_state(),
			'figures' => Figures\snapshot(),
		);
		publish( $file, encode( $receipt ), 0600 );
	}
	$receipt = json_decode( read_file( $file ), true, 512, JSON_THROW_ON_ERROR );
	if ( $site !== $receipt['site'] ) {
		throw new RuntimeException( 'The recovery image belongs to another WordPress installation.' );
	}
	if ( 'snapshot' === $mode ) {
		WP_CLI::success( 'Recovery image: ' . $file );
		return;
	}
	explicit_capture();
	$apply = 'apply' === $mode;
	try {
		$result = NativeTransaction::run(
			static function () use ( $apply, $receipt, $file ): array {
				$current = array(
					'copy'    => editorial_state(),
					'figures' => figure_rows( $receipt['figures'] ),
				);
				$origin  = array(
					'copy'    => $receipt['copy'],
					'figures' => array_map( static fn( array $f ): array => $f['before'], $receipt['figures'] ),
				);
				$after   = $receipt['published'] ?? null;
				if ( ( $apply ? $after : $origin ) === $current ) {
					return array(
						'changed'  => false,
						'captured' => 0,
					);
				}
				if ( ( $apply ? $origin : $after ) !== $current ) {
					throw new RuntimeException( 'Managed content, translation metadata, category or product evidence changed since the snapshot.' );
				}
				if ( $apply ) {
					$captured = Figures\apply( $receipt['figures'] );
					apply_copy( $receipt['copy'] );
					$read = array(
						'copy'    => editorial_state(),
						'figures' => figure_rows( $receipt['figures'] ),
					);
					if ( null !== $after && $read !== $after ) {
						throw new RuntimeException( 'Replaying the publication did not reproduce the reviewed values.' );
					}
					if ( null === $after ) {
						$receipt['published'] = $read;
						$receipt['captured']  = $captured;
						publish( $file, encode( $receipt ), 0600 );
					}
					return array(
						'changed'  => true,
						'captured' => $captured,
					);
				}
				Figures\restore( $receipt['figures'] );
				write_fields( $current['copy']['fields'], $origin['copy']['fields'] );
				set_categories( $current['copy']['categories'], $origin['copy']['categories'] );
				if ( editorial_state() !== $origin['copy'] || figure_rows( $receipt['figures'] ) !== $origin['figures'] ) {
					throw new RuntimeException( 'Restored fields or product bindings differ from the preimage.' );
				}
				return array(
					'changed'  => true,
					'captured' => 0,
				);
			}
		);
	} finally {
		foreach ( array_unique( array_merge( array_keys( $receipt['copy']['fields'] ), array_keys( $receipt['figures'] ) ) ) as $id ) {
			clean_post_cache( (int) $id );
		}
		clean_object_term_cache( 9439, 'post' );
	}
	WP_CLI::success( sprintf( '%s: %s; %d canonical products captured.', $mode, $result['changed'] ? 'changed' : 'unchanged', $result['captured'] ) );
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	run( $args ?? array() );
} elseif ( 'cli' === PHP_SAPI ) {
	( static function ( array $params ): void {
		$cmd = array( 'wp' );
		if ( getenv( 'WP_PATH' ) ) {
			$cmd[] = '--path=' . getenv( 'WP_PATH' );
		}
		if ( 'snapshot' === ( $params[0] ?? '' ) && '--out' === ( $params[1] ?? '' ) ) {
			array_splice( $params, 1, 1 );
		}
		$cmd = array_merge( $cmd, array( 'eval-file', __FILE__ ), $params );
		passthru( implode( ' ', array_map( 'escapeshellarg', $cmd ) ), $status ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_passthru -- Delegate to WP-CLI with separate quoted arguments.
		exit( (int) $status );
	} )( array_slice( $argv, 1 ) );
}

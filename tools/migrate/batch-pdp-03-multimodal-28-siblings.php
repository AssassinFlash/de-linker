<?php
/**
 * Publish or restore the bilingual product copy, cited answers and gallery photos.
 *
 * Run with wp eval-file, or php with WP_PATH set to the selected installation.
 * snapshot [--out] <file>, apply [<file>], restore <file>.
 *
 * @package Linker\Migrate
 */

namespace Linker\Commerce\Migrate\Pdp03;

use Linker\Commerce\Mail\NativeTransaction;
use Linker\Commerce\Products\{Faqs, Publication};
use Linker\Commerce\Products\Publication\{EvidenceBindings, Module as PublicationModule};
use Linker\I18n\{Languages, LinkLocalizer, Twins};
use Linker\I18n\Translation\{Aligner, DeepSeekClient, Fields, HtmlTokenizer, Planner, Rules, Segmenter, State, Translator, Validator};
use Linker\I18n\Woo\Projection;
use RuntimeException;
use WP_CLI;

const LEGACY  = '_tv_legacy_acf_json';
const GERMAN  = '_linker_de_acf_json';
const GALLERY = '_product_image_gallery';
const MANAGED = '_linker_faqs_managed';
const MONTH   = '2026/12/';
const ACF     = array( 'product_short_intro', 'value_prop', 'feature_cards', 'application_scenarios' );

/**
 * Read the approved dataset without changing its text or legacy JSON layout.
 *
 * @return list<array<string,mixed>>
 */
function dataset(): array {
	static $rows;
	if ( null === $rows ) {
		$data = json_decode( (string) file_get_contents( __DIR__ . '/data/pdp-multimodal-28-siblings-dataset.json' ), true, 512, JSON_THROW_ON_ERROR ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reviewed local release data.
		$rows = $data['skus'];
	}
	return $rows;
}

/**
 * Deduplicated source paths shared across four products.
 *
 * @return list<string>
 */
function media_names(): array {
	$names = array();
	foreach ( dataset() as $sku ) {
		foreach ( $sku['canonical_gallery_media'] ?? array() as $name ) {
			$names[ $name ] = true;
		}
	}
	ksort( $names );
	return array_keys( $names );
}

/**
 * Native fields and translation units owned or protected by this migration.
 *
 * @return array<int,array<string,mixed>>
 * @throws RuntimeException When the reviewed product or language pair differs.
 */
function product_state(): array {
	$rows = array();
	$keys = array( LEGACY, GERMAN, Faqs::META_KEY, EvidenceBindings::FAQ_META_KEY, MANAGED, '_thumbnail_id', GALLERY, '_linker_i18n_pair_json', '_linker_i18n_hash', State::STATUS, State::NOTE, State::UNITS, State::SOURCE_HASH );
	foreach ( dataset() as $sku ) {
		$en = $sku['en_id'];
		$de = $sku['de_id'];
		if ( (int) pll_get_post( $en, 'de' ) !== $de || get_post_meta( $en, '_sku', true ) !== $sku['sku'] || metadata_exists( 'post', $de, GERMAN ) ) {
			throw new RuntimeException( esc_html( "Product pair or German ACF owner differs for $en." ) );
		}
		foreach ( array( $en, $de ) as $id ) {
			$post = get_post( $id );
			if ( ! $post instanceof \WP_Post || 'product' !== $post->post_type || 'publish' !== $post->post_status ) {
				throw new RuntimeException( esc_html( "Expected published product $id." ) );
			}
			$rows[ $id ] = array(
				'excerpt' => $post->post_excerpt,
				'meta'    => array(),
			);
			foreach ( $keys as $key ) {
				$exists                      = metadata_exists( 'post', $id, $key );
				$rows[ $id ]['meta'][ $key ] = array(
					'exists' => $exists,
					'value'  => $exists ? get_post_meta( $id, $key, true ) : null,
				);
			}
		}
	}
	return $rows;
}

/**
 * Snapshot existing attachments with these basenames, including matches in other upload months.
 *
 * @return array<string,list<array<string,mixed>>>
 * @throws RuntimeException When a gallery record cannot be read.
 */
function media_state(): array {
	global $wpdb;
	$rows = array();
	foreach ( media_names() as $name ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One migration-time lookup per unique gallery original, independent of Polylang.
		$matches = $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.post_mime_type, m.meta_value AS path FROM $wpdb->posts p JOIN $wpdb->postmeta m ON m.post_id=p.ID WHERE p.post_type='attachment' AND m.meta_key='_wp_attached_file' AND SUBSTRING_INDEX(m.meta_value,'/',-1)=%s ORDER BY p.ID", $name ), ARRAY_A );
		if ( ! is_array( $matches ) || '' !== $wpdb->last_error ) {
			throw new RuntimeException( esc_html( "Cannot read gallery attachment $name." ) );
		}
		foreach ( $matches as &$row ) {
			$row['metadata'] = get_post_meta( (int) $row['ID'], '_wp_attachment_metadata', false );
			$row['alt']      = get_post_meta( (int) $row['ID'], '_wp_attachment_image_alt', false );
		}
		unset( $row );
		$rows[ $name ] = array_values( $matches );
	}
	return $rows;
}

/**
 * All touched rows use the same product locks, even when attachments are shared.
 *
 * @throws RuntimeException When a product or metadata row cannot be locked.
 */
function lock_products(): void {
	global $wpdb;
	$ids = array_merge( array_column( dataset(), 'en_id' ), array_column( dataset(), 'de_id' ) );
	sort( $ids, SORT_NUMERIC );
	$list = implode( ',', array_map( 'intval', $ids ) );
	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed integer product scope from the approved dataset.
	if ( count( $ids ) !== count( $wpdb->get_col( "SELECT ID FROM $wpdb->posts WHERE ID IN ($list) ORDER BY ID FOR UPDATE" ) ) || false === $wpdb->query( "SELECT meta_id FROM $wpdb->postmeta WHERE post_id IN ($list) FOR UPDATE" ) ) {
		throw new RuntimeException( 'Cannot lock the reviewed products and their metadata.' );
	}
	// phpcs:enable
	foreach ( $ids as $id ) {
		wp_cache_delete( $id, 'posts' );
		wp_cache_delete( $id, 'post_meta' );
	}
}

/**
 * Resolve the reviewed PDF to the actual site URL authorized for this canonical product.
 *
 * @param array<int,array<string,mixed>> $entries Reviewed bilingual answers.
 * @param int                            $id Canonical product ID.
 * @param array<int,array<string,mixed>> $documents Current native document permissions.
 * @return array<int,array<string,mixed>>
 * @throws RuntimeException When a citation has no current document.
 */
function cited_answers( array $entries, int $id, array $documents ): array {
	$allowed = array();
	foreach ( $documents as $document ) {
		if ( in_array( $id, $document['product_ids'], true ) ) {
			foreach ( $document['aliases'] as $alias ) {
				$allowed[ wp_parse_url( $alias, PHP_URL_PATH ) ] = $document['url'];
			}
		}
	}
	foreach ( $entries as &$entry ) {
		$path = wp_parse_url( $entry['citation']['url'], PHP_URL_PATH );
		if ( ! isset( $allowed[ $path ] ) ) {
			throw new RuntimeException( esc_html( "No active PDF for product $id, citation $path." ) );
		}
		$entry['citation']['url'] = $allowed[ $path ];
	}
	unset( $entry );
	return $entries;
}

/**
 * Set one metadata field in the desired image.
 *
 * @param array<string,mixed> $row Product recovery row.
 * @param string              $key Metadata key.
 * @param mixed               $value Native metadata value.
 */
function field( array &$row, string $key, mixed $value ): void {
	$row['meta'][ $key ] = array(
		'exists' => true,
		'value'  => $value,
	);
}

/**
 * Preserve non-editorial ACF fields, native gallery photos and the featured image.
 *
 * @param array<int,array<string,mixed>> $before Original product rows.
 * @param array<string,int>              $images Media IDs by approved filename.
 * @param array<int,array<string,mixed>> $documents Native document permissions.
 * @return array<int,array<string,mixed>>
 * @throws RuntimeException When an approved answer cannot be encoded.
 */
function targets( array $before, array $images, array $documents ): array {
	$next = $before;
	foreach ( dataset() as $sku ) {
		$en   = $sku['en_id'];
		$de   = $sku['de_id'];
		$keep = array_map( 'intval', $sku['preserve_existing_gallery_ids'] );
		foreach ( array(
			'en' => $en,
			'de' => $de,
		) as $lang => $id ) {
			$copy                   = $sku[ $lang ];
			$next[ $id ]['excerpt'] = $copy['post_excerpt'];
			$key                    = 'en' === $lang ? LEGACY : GERMAN;
			$raw                    = $before[ $en ]['meta'][ $key ]['value'];
			$acf                    = is_string( $raw ) && '' !== $raw ? json_decode( $raw, false, 512, JSON_THROW_ON_ERROR ) : (object) $raw;
			foreach ( ACF as $field ) {
				$acf->{$field} = $copy[ $field ];
			}
			field( $next[ $en ], $key, wp_json_encode( $acf, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );

			$thumb   = (int) $before[ $id ]['meta']['_thumbnail_id']['value'];
			$current = wp_parse_id_list( $before[ $id ]['meta'][ GALLERY ]['value'] ?? '' );
			$gallery = array_diff( array_unique( array_merge( $keep, $current ) ), array( $thumb ) );
			foreach ( $sku['canonical_gallery_media'] ?? array() as $name ) {
				$gallery[] = $images[ $name ];
			}
			$value = implode( ',', array_unique( $gallery ) );
			if ( '' !== $value || $before[ $id ]['meta'][ GALLERY ]['exists'] ) {
				field( $next[ $id ], GALLERY, $value );
			}
		}
		if ( ! empty( $sku['faqs_override'] ) ) {
			$answers = cited_answers( $sku['faqs_override'], $en, $documents );
			$json    = Faqs::encode( $answers );
			if ( count( $answers ) !== count( json_decode( $json, true, 512, JSON_THROW_ON_ERROR ) ) ) {
				throw new RuntimeException( esc_html( "Invalid FAQ dataset for $en." ) );
			}
			field( $next[ $en ], Faqs::META_KEY, $json );
			field( $next[ $de ], Faqs::META_KEY, $json );
			field( $next[ $en ], MANAGED, '1' );
		}
	}
	return $next;
}

/** Keep FAQ evidence capture explicit during both publication and restoration. */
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
 * Direct column writes avoid product-save workflows and preserve modification dates.
 *
 * @param array<int,array<string,mixed>> $old Current rows.
 * @param array<int,array<string,mixed>> $new_rows Desired rows.
 * @throws RuntimeException When a write or readback fails.
 */
function write_rows( array $old, array $new_rows ): int {
	global $wpdb;
	$count = 0;
	foreach ( $new_rows as $id => $row ) {
		if ( $old[ $id ]['excerpt'] !== $row['excerpt'] ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The excerpt alone is in scope.
			if ( 1 !== $wpdb->update( $wpdb->posts, array( 'post_excerpt' => $row['excerpt'] ), array( 'ID' => $id ) ) ) {
				throw new RuntimeException( esc_html( "Cannot set excerpt for product $id." ) );
			}
			clean_post_cache( $id );
			++$count;
		}
		foreach ( $row['meta'] as $key => $entry ) {
			if ( $entry === $old[ $id ]['meta'][ $key ] ) {
				continue;
			}
			if ( $entry['exists'] ) {
				update_post_meta( $id, $key, wp_slash( $entry['value'] ) );
			} else {
				delete_post_meta( $id, $key );
			}
			++$count;
		}
	}
	foreach ( product_state() as $id => $saved ) {
		if ( $saved['excerpt'] !== $new_rows[ $id ]['excerpt'] ) {
			throw new RuntimeException( esc_html( "Excerpt readback differs for $id." ) );
		}
		foreach ( $saved['meta'] as $key => $value ) {
			if ( $value !== $new_rows[ $id ]['meta'][ $key ] ) {
				throw new RuntimeException( esc_html( "Metadata readback differs for $id / $key." ) );
			}
		}
	}
	return $count;
}

/**
 * Bind the changed FAQ lists and adopt the reviewed bilingual material.
 *
 * @param array<string,mixed> $manifest Current native publication records.
 * @throws RuntimeException When a reviewed answer or translated pair cannot be published.
 */
function bind_copy( array $manifest ): void {
	$languages = new Languages();
	$tokenizer = new HtmlTokenizer();
	$links     = new LinkLocalizer( $languages, $tokenizer );
	$rules     = Rules::load( WP_PLUGIN_DIR . '/linker-i18n/data' );
	$service   = new Translator( $languages, new Planner( new Segmenter( $tokenizer ), new Aligner() ), new Fields(), new State(), DeepSeekClient::from_environment( $rules ), new Validator( $rules ), new Twins( $languages, $links, new Projection( $languages ) ), $links );
	foreach ( dataset() as $sku ) {
		$id = $sku['en_id'];
		if ( ! empty( $sku['faqs_override'] ) ) {
			EvidenceBindings::capture_faqs( $id );
			$expected = Faqs::normalize( cited_answers( $sku['faqs_override'], $id, $manifest['documents'] ) );
			if ( Publication::faqs_for( $id, $manifest ) !== $expected ) {
				throw new RuntimeException( esc_html( "Unpublished or mismatched answers for $id." ) );
			}
		}
		if ( count( Publication::faqs_for( $id, $manifest ) ) < 2 ) {
			throw new RuntimeException( esc_html( "Fewer than two published answers for $id." ) );
		}
		if ( State::SYNCED !== $service->adopt_current( State::POST, $id ) || ! $service->current( State::POST, $id ) ) {
			throw new RuntimeException( esc_html( "Cannot adopt reviewed product pair $id." ) );
		}
	}
}

// phpcs:disable WordPress.WP.AlternativeFunctions -- This CLI migration needs exact local file bytes, POSIX permissions and same-filesystem renames.

/**
 * Record the original and registered subsizes; allow shared native image sizes.
 *
 * @param string              $name Gallery original.
 * @param array<string,mixed> $metadata Native attachment metadata.
 * @return array<int,string>
 * @throws RuntimeException When WordPress could not generate the attachment sizes.
 */
function filenames( string $name, array $metadata ): array {
	if ( empty( $metadata['width'] ) || empty( $metadata['height'] ) || empty( $metadata['sizes'] ) ) {
		throw new RuntimeException( esc_html( "Incomplete attachment metadata for $name." ) );
	}
	return array_unique( array_merge( array( $name ), wp_list_pluck( $metadata['sizes'], 'file' ) ) );
}

/**
 * Existing attachments keep their IDs, files, metadata and manual fields.
 *
 * @param string                         $name Approved gallery filename.
 * @param array<int,array<string,mixed>> $matches Existing attachments of that name.
 * @param string                         $month Destination upload directory.
 * @throws RuntimeException When an existing attachment cannot be reused without modification.
 */
function existing_image( string $name, array $matches, string $month ): int {
	$matches = array_values( array_filter( $matches, static fn( $row ) => MONTH . $name === $row['path'] ) );
	if ( ! $matches ) {
		return 0;
	}
	$row = $matches[0];
	if ( 1 !== count( $matches ) || 'image/webp' !== $row['post_mime_type'] || '' !== ( $row['alt'][0] ?? '' ) ||
		! is_file( $month . $name ) || file_get_contents( __DIR__ . '/assets/pdp-batch-3-gallery/' . $name ) !== file_get_contents( $month . $name ) ) {
		throw new RuntimeException( esc_html( "Existing attachment conflicts with the reviewed gallery photo $name." ) );
	}
	foreach ( filenames( $name, $row['metadata'][0] ?? array() ) as $file ) {
		if ( ! is_file( $month . $file ) ) {
			throw new RuntimeException( esc_html( "Existing gallery attachment is missing $file." ) );
		}
	}
	return (int) $row['ID'];
}

/**
 * Build native images in a private directory; publish only absent originals and sizes.
 *
 * @param array<string,list<array<string,mixed>>>        $media Existing attachments.
 * @param array<string,array{id:int,files:list<string>}> $owned Owned attachment and file receipt.
 * @param string                                         $month Final upload directory.
 * @param string                                         $stage Temporary sibling directory.
 * @param array<string,string|null>                      $moves File moves to reverse on rollback.
 * @return array<string,int>
 * @throws RuntimeException When any image cannot be safely published.
 */
function import_images( array $media, array &$owned, string $month, string $stage, array &$moves ): array {
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$images = array();
	foreach ( $media as $name => $matches ) {
		$id = existing_image( $name, $matches, $month );
		if ( $id ) {
			$images[ $name ] = $id;
			continue;
		}
		$source = __DIR__ . '/assets/pdp-batch-3-gallery/' . $name;
		$file   = $stage . $name;
		if ( ! copy( $source, $file ) ) {
			throw new RuntimeException( esc_html( "Cannot stage $name." ) );
		}
		$post  = array(
			'post_mime_type' => 'image/webp',
			'post_title'     => pathinfo( $name, PATHINFO_FILENAME ),
			'guid'           => trailingslashit( wp_get_upload_dir()['baseurl'] ) . MONTH . $name,
		);
		$prior = $owned[ $name ]['id'] ?? 0;
		if ( $prior && ! get_post( $prior ) ) {
			$post['import_id'] = $prior;
		}
		$id = wp_insert_attachment( $post, $file, 0, true );
		if ( is_wp_error( $id ) ) {
			throw new RuntimeException( esc_html( "Cannot create attachment for $name." ) );
		}
		$metadata         = wp_generate_attachment_metadata( $id, $file );
		$metadata['file'] = MONTH . $name;
		$created          = array();
		foreach ( filenames( $name, $metadata ) as $filename ) {
			$from = $stage . $filename;
			$dest = $month . $filename;
			if ( ! is_file( $from ) ) {
				throw new RuntimeException( esc_html( "Missing generated photo $filename." ) );
			}
			if ( is_file( $dest ) ) {
				if ( file_get_contents( $from ) !== file_get_contents( $dest ) ) {
					throw new RuntimeException( esc_html( "Refusing to overwrite existing photo $filename." ) );
				}
				continue;
			}
			if ( ! chmod( $from, 0644 ) || ! rename( $from, $dest ) ) {
				throw new RuntimeException( esc_html( "Cannot publish gallery file $filename." ) );
			}
			$moves[ $dest ] = null;
			$created[]      = $filename;
		}
		update_attached_file( $id, $month . $name );
		wp_update_attachment_metadata( $id, $metadata );
		if ( get_post_meta( $id, '_wp_attached_file', true ) !== MONTH . $name || wp_get_attachment_metadata( $id, true ) !== $metadata || '' !== get_post_meta( $id, '_wp_attachment_image_alt', true ) ) {
			throw new RuntimeException( esc_html( "Attachment readback differs for $name." ) );
		}
		$owned[ $name ]  = array(
			'id'    => $id,
			'files' => $created,
		);
		$images[ $name ] = $id;
	}
	return $images;
}

/**
 * Retain adopted images and withdraw only files that this migration installed.
 *
 * @param array<string,array{id:int,files:list<string>}> $owned Owned attachment and file receipt.
 * @param string                                         $month Final upload directory.
 * @param string                                         $stage Temporary sibling directory.
 * @param array<string,string|null>                      $moves File moves to reverse on rollback.
 * @throws RuntimeException When an owned attachment cannot be withdrawn.
 */
function withdraw_images( array $owned, string $month, string $stage, array &$moves ): int {
	$count = 0;
	foreach ( $owned as $name => $row ) {
		$id = $row['id'];
		if ( get_post_meta( $id, '_wp_attached_file', true ) !== MONTH . $name ) {
			throw new RuntimeException( esc_html( "Owned attachment $id no longer points to $name." ) );
		}
		if ( \Linker\Commerce\Migrate\T3\media_in_use( $id ) ) {
			continue;
		}
		foreach ( $row['files'] as $file ) {
			$dest = $month . $file;
			if ( ! rename( $dest, $stage . $file ) ) {
				throw new RuntimeException( esc_html( "Cannot withdraw owned photo $file." ) );
			}
			$moves[ $dest ] = $stage . $file;
		}
		// LiteSpeed tests its optional queue with DESCRIBE. An absent queue is normal
		// on both review copies and sites without image optimization; retain that
		// boolean lookup under the transaction's strict mysqli error policy.
		global $wpdb;
		$queue = $wpdb->prefix . 'litespeed_img_optming';
		$probe = static fn( string $sql ): string => 'DESCRIBE `' . $queue . '`' === $sql ? $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $queue ) ) : $sql;
		add_filter( 'query', $probe );
		add_filter( 'wp_delete_file', '__return_empty_string', PHP_INT_MAX );
		try {
			if ( ! wp_delete_attachment( $id, true ) ) {
				throw new RuntimeException( esc_html( "Cannot delete owned gallery attachment $id." ) );
			}
		} finally {
			remove_filter( 'wp_delete_file', '__return_empty_string', PHP_INT_MAX );
			remove_filter( 'query', $probe );
		}
		++$count;
	}
	return $count;
}

/**
 * Publish the private, site-bound recovery receipt atomically.
 *
 * @param string              $file Recovery path.
 * @param array<string,mixed> $receipt Site identity, preimage and publication record.
 * @throws RuntimeException When a receipt cannot be published.
 */
function save_receipt( string $file, array $receipt ): void {
	$tmp = tempnam( dirname( $file ), '.pdp03-' );
	if ( false === $tmp ) {
		throw new RuntimeException( 'Cannot stage the recovery receipt.' );
	}
	try {
		$json = json_encode( $receipt, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( ! chmod( $tmp, 0600 ) || strlen( $json ) !== file_put_contents( $tmp, $json ) || ! rename( $tmp, $file ) ) {
			throw new RuntimeException( 'Cannot publish the private recovery receipt.' );
		}
	} finally {
		if ( is_file( $tmp ) ) {
			wp_delete_file( $tmp );
		}
	}
}

/**
 * Run one operation under product locks, compensating filesystem moves on failure.
 *
 * @param string[] $args Operation and recovery path.
 * @throws RuntimeException When the recovery state or filesystem differs.
 * @throws \Throwable When the database or image writer fails.
 */
function run( array $args ): void {
	$mode = array_shift( $args );
	if ( 'snapshot' === $mode && '--out' === ( $args[0] ?? null ) ) {
		array_shift( $args );
	}
	if ( ! in_array( $mode, array( 'snapshot', 'apply', 'restore' ), true ) || count( $args ) > 1 || ( 'apply' !== $mode && empty( $args[0] ) ) ) {
		throw new RuntimeException( 'Use snapshot [--out] <file>, apply [<file>], or restore <file>.' );
	}
	require_once __DIR__ . '/batch-t3-media.php';
	$file  = $args[0] ?? getenv( 'HOME' ) . '/de-linker-data/acceptance/pdp-batch-3/pre-migration-snapshot.json';
	$month = trailingslashit( wp_get_upload_dir()['basedir'] ) . MONTH;
	$stage = '';
	$moves = array();
	// Keep uncommitted rows out of persistent caches while other pages are read.
	global $wp_object_cache;
	$shared_cache    = $wp_object_cache;
	$wp_object_cache = clone $shared_cache; // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- This WP-CLI operation owns a private view of the native post caches.
	wp_cache_add_non_persistent_groups( array( 'posts', 'post_meta' ) );
	$changed     = false;
	$attachments = array();
	try {
		$result = NativeTransaction::run(
			static function () use ( $mode, $file, $month, &$stage, &$moves, &$changed, &$attachments ): string {
				lock_products();
				$now = array(
					'products' => product_state(),
					'media'    => media_state(),
				);
				if ( 'snapshot' === $mode && ! file_exists( $file ) ) {
					save_receipt(
						$file,
						array(
							'site'   => get_option( 'home' ),
							'before' => $now,
						)
					);
					return 'saved 56 products and existing gallery attachment records';
				}
				if ( ! is_file( $file ) ) {
					throw new RuntimeException( 'A site-specific snapshot is required.' );
				}
				$image = json_decode( (string) file_get_contents( $file ), true, 512, JSON_THROW_ON_ERROR );
				if ( get_option( 'home' ) !== $image['site'] ) {
					throw new RuntimeException( 'The recovery receipt belongs to another installation.' );
				}
				$before = $image['before'];
				$after  = $image['after'] ?? null;
				$owned  = $image['owned'] ?? array();
				if ( 'snapshot' === $mode ) {
					if ( $now !== $before ) {
						throw new RuntimeException( 'The existing snapshot differs from the current state.' );
					}
					return '0 writes';
				}
				$apply = 'apply' === $mode;
				if ( $apply && $now === $after ) {
					foreach ( $now['media'] as $name => $matches ) {
						existing_image( $name, $matches, $month );
					}
					return '0 writes';
				}
				if ( $now['products'] === $before['products'] ) {
					$protected = $now['media'];
					foreach ( $owned as $name => $row ) {
						$protected[ $name ] = array_values( array_filter( $protected[ $name ], static fn( $item ) => (int) $item['ID'] !== $row['id'] ) );
					}
					if ( $protected !== $before['media'] ) {
						throw new RuntimeException( 'Existing gallery records changed after the snapshot.' );
					}
					if ( ! $apply ) {
						return '0 writes';
					}
				} elseif ( $now !== $after || $apply ) {
					throw new RuntimeException( 'Scoped product or gallery data changed after the snapshot.' );
				}
				if ( ! wp_mkdir_p( $month ) ) {
					throw new RuntimeException( 'Cannot create the upload month.' );
				}
				$stage = $month . '.pdp03-' . bin2hex( random_bytes( 8 ) ) . '/';
				if ( ! mkdir( $stage, 0700 ) ) {
					throw new RuntimeException( 'Cannot stage gallery files.' );
				}
				$changed = true;
				explicit_capture();
				if ( ! $apply ) {
					$fields      = write_rows( $now['products'], $before['products'] );
					$attachments = array_column( $owned, 'id' );
					$count       = withdraw_images( $owned, $month, $stage, $moves );
					return "restored $fields fields and removed $count owned attachments";
				}
				$manifest    = Publication::catalog();
				$images      = import_images( $now['media'], $owned, $month, $stage, $moves );
				$attachments = array_values( $images );
				$fields      = write_rows( $now['products'], targets( $before['products'], $images, $manifest['documents'] ) );
				bind_copy( $manifest );
				$image['owned'] = $owned;
				$image['after'] = array(
					'products' => product_state(),
					'media'    => media_state(),
				);
				save_receipt( $file, $image );
				return "published $fields fields; 28 translation pairs current; " . count( $owned ) . ' owned attachments';
			}
		);
	} catch ( \Throwable $error ) {
		foreach ( array_reverse( $moves, true ) as $dest => $backup ) {
			if ( null === $backup ) {
				wp_delete_file( $dest );
			} elseif ( ! rename( $backup, $dest ) ) {
				$stage = ''; // Retain the private files if manual recovery is required.
				throw new RuntimeException( esc_html( "Recover $dest from $backup." ) );
			}
		}
		throw $error;
	} finally {
		$wp_object_cache = $shared_cache; // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- Restore the process's original cache after the transaction closes.
		if ( $changed ) {
			foreach ( dataset() as $sku ) {
				clean_post_cache( $sku['en_id'] );
				clean_post_cache( $sku['de_id'] );
			}
			foreach ( $attachments as $id ) {
				wp_cache_delete( $id, 'posts' );
				wp_cache_delete( $id, 'post_meta' );
			}
		}
		if ( '' !== $stage && is_dir( $stage ) ) {
			$files = glob( $stage . '*' );
			if ( false === $files ) {
				throw new RuntimeException( esc_html( "Cannot enumerate staged photos in $stage." ) );
			}
			foreach ( $files as $staged ) {
				wp_delete_file( $staged );
			}
			rmdir( $stage );
		}
	}
	WP_CLI::success( $mode . ': ' . $result . '.' );
}

// phpcs:enable WordPress.WP.AlternativeFunctions

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	run( $args ?? array() );
} elseif ( 'cli' === PHP_SAPI && realpath( $argv[0] ) === __FILE__ ) {
	( static function ( array $params ): void {
		$cmd = array( 'wp' );
		if ( getenv( 'WP_PATH' ) ) {
			$cmd[] = '--path=' . getenv( 'WP_PATH' );
		}
		if ( 'snapshot' === ( $params[0] ?? '' ) && '--out' === ( $params[1] ?? '' ) ) {
			array_splice( $params, 1, 1 );
		}
		$cmd = array_merge( $cmd, array( 'eval-file', __FILE__ ), $params );
		passthru( implode( ' ', array_map( 'escapeshellarg', $cmd ) ), $status ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_passthru -- Delegate to WP-CLI using individually quoted arguments.
		exit( (int) $status );
	} )( array_slice( $argv, 1 ) );
}

<?php
/**
 * Publish or restore the bilingual journal edits and the official Facebook URL.
 *
 * Run with wp eval-file or php (WP_PATH selects the WordPress installation).
 * snapshot [--out] <file>, apply [<file>], restore <file>.
 *
 * @package Linker\Migrate
 */

namespace Linker\Commerce\Migrate\Sf03;

use Linker\Commerce\Mail\NativeTransaction;
use Linker\I18n\{CoverAlt, Languages, LinkLocalizer, Twins};
use Linker\I18n\Translation\{Aligner, DeepSeekClient, Fields, HtmlTokenizer, Planner, Rules, Segmenter, State, Translator, Validator};
use Linker\I18n\Woo\Projection;
use RuntimeException;
use WP_CLI;

const PAIRS    = array(
	551  => 6883,
	557  => 6895,
	558  => 6897,
	560  => 6901,
	9365 => 9439,
);
const COVERS   = array(
	557  => 9576,
	6895 => 9576,
	558  => 9560,
	6897 => 9560,
);
const ALT      = '_linker_i18n_cover_alt';
const DE_ALT   = 'Europäische PV-Datenschicht im Vergleich zwischen 5-Minuten-Cloud-App und 1-Sekunden-RS485-Regelschleife mit Chint DTSU666 und GoodWe EzManager3000 im deutschen Zählerschrank.';
const OPTION   = 'seopress_social_option_name';
const FACEBOOK = 'seopress_social_accounts_facebook';
const DIRECT   = 'https://www.facebook.com/people/Linker-Energy-Storage/61596580037537/';

/**
 * One literal replacement in the reviewed article, including an already migrated body.
 *
 * @param string $body Current raw HTML.
 * @param string $old Original literal.
 * @param string $desired Replacement.
 * @param int    $expected Expected occurrences.
 * @throws RuntimeException When the reviewed passage no longer matches.
 */
function replace_text( string $body, string $old, string $desired, int $expected = 1 ): string {
	$output = str_replace( $old, $desired, $body, $count );
	if ( $expected === $count || ( 0 === $count && substr_count( $body, $desired ) === $expected ) ) {
		return $output;
	}
	throw new RuntimeException( esc_html( "Expected $expected occurrences of $old, found $count." ) );
}

/**
 * Preserve the original inline code tags while shortening the brand enumeration.
 *
 * @param string $body Current raw HTML.
 * @param bool   $de German article.
 * @throws RuntimeException When the original list has changed.
 */
function monitoring_list( string $body, bool $de ): string {
	$saj     = '(<code\b[^>]*>SAJ</code>)';
	$ecoflow = '<code\b[^>]*>EcoFlow</code>';
	$prefix  = '(GoodWe Lynx</code>)';
	$old     = $de ? $prefix . '-, ' . $saj . '(?:-|&#8211;|–) oder ' . $ecoflow . '-Speicher' : $prefix . ', ' . $saj . ', or ' . $ecoflow . ' stacks';
	$desired = $de ? '$1- oder $2-Speicher' : '$1, or $2 stacks';
	$output  = preg_replace( '~' . $old . '~u', $desired, $body, -1, $count );
	$done    = $de ? $prefix . '- oder ' . $saj . '-Speicher' : $prefix . ', or ' . $saj . ' stacks';
	if ( null === $output || ( 1 !== $count && ! ( 0 === $count && 1 === preg_match( '~' . $done . '~u', $body ) ) ) ) {
		throw new RuntimeException( 'Expected the reviewed monitoring equipment list.' );
	}
	return $output;
}

/**
 * Keep the site's code-tag styling on the two consumption bands and their statutory sources.
 *
 * @param string $body Original C&I guide.
 * @param bool   $de   German guide.
 * @throws RuntimeException When the reviewed metering passage is unavailable.
 */
function metering_copy( string $body, bool $de ): string {
	if ( 1 !== preg_match( '~(<code\b[^>]*>)§ ?(?:12 StromNZV|55 MsbG)</code>~u', $body, $tag ) ) {
		throw new RuntimeException( 'Expected the metering-law reference in its inline code tag.' );
	}
	$old_law  = 'href="https://www.gesetze-im-internet.de/stromnzv/__12.html"';
	$new_law  = 'href="https://www.gesetze-im-internet.de/messbg/__55.html"';
	$tariff   = '<a href="https://www.gesetze-im-internet.de/stromnev/__17.html" target="_blank" rel="noopener noreferrer">';
	$old_link = '<a ' . $old_law . ' target="_blank" rel="noopener noreferrer">';
	$new_link = '<a ' . $new_law . ' target="_blank" rel="noopener noreferrer">';

	if ( $de ) {
		$changes = array(
			'Einsparungen durch Lastspitzenkappung greifen bei <code>RLM</code>-Standorten (<code>≥ 100.000 kWh/a</code> in Deutschland gemäß <code>§ 12 StromNZV</code> / <code>§ 17 StromNEV</code>); Standard-<code>SLP</code>-Zähler rechnen ausschließlich Arbeitspreise je kWh ab.'
				=> 'Lastspitzenkappung kann das Netzentgelt senken, wenn der Tarif die gemessene Spitzenleistung bepreist. Prüfen Sie Messverfahren und Leistungspreis auf der Abrechnung (<code>§ 55 MsbG</code> / <code>§ 17 StromNEV</code>).',
			'Nach der deutschen ' . $old_link . 'Stromnetzzugangsverordnung (<code>§ 12 StromNZV</code>)</a> und der ' . $tariff . 'Stromnetzentgeltverordnung (<code>§ 17 StromNEV</code>)</a> teilt sich die Netzentgeltabrechnung nach dem Jahresverbrauch:'
				=> 'Nach dem deutschen ' . $new_link . 'Messstellenbetriebsgesetz (<code>§ 55 MsbG</code>)</a> bestimmen Jahresverbrauch und installierte Messtechnik, wie der Strombezug gemessen wird. Für die Berechnung der Netzentgelte gilt die ' . $tariff . 'Stromnetzentgeltverordnung (<code>§ 17 StromNEV</code>)</a>.',
			'<strong>Standardlastprofil <code>SLP</code> (<code>&lt; 100.000 kWh/a</code>):</strong> Reiner Arbeitspreis (<code>ct/kWh</code>) zuzüglich Grundpreis für den Messstellenbetrieb; null Euro Leistungspreis je kW.'
				=> '<strong>Jahresstromverbrauch <code>≤ 100.000 kWh/a</code>:</strong> Mit einem intelligenten Messsystem erfolgt eine Zählerstandsgangmessung oder, sofern vorhanden, eine viertelstündige registrierende Lastgangmessung. Bei anderen Anschlüssen kommt ein Standardlastprofil (<code>SLP</code>) in Betracht. Für Niederspannungsanschlüsse mit Zählerstandsgangmessung oder anderer Arbeitsmessung gilt ein Arbeitspreis je kWh, gegebenenfalls zuzüglich eines monatlichen Grundpreises.',
			'<strong>Registrierende Leistungsmessung <code>RLM</code> (<code>≥ 100.000 kWh/a</code>):</strong> Viertelstündliche Leistungsmessung mit einem jährlichen Leistungspreis (<code>Jahresleistungspreis</code>, <code>€/kW·a</code>), bemessen nach dem <strong>höchsten 15-Minuten-Mittelwert</strong> des Abrechnungsjahres <code>(Quelle: § 12 StromNZV; § 17 StromNEV)</code>.'
				=> '<strong>Jahresstromverbrauch <code>&gt; 100.000 kWh/a</code>:</strong> Der Messstellenbetreiber erfasst den Zählerstandsgang oder führt, soweit erforderlich, eine viertelstündige registrierende Lastgangmessung (<code>RLM</code>) durch. Sieht der geltende Tarif einen Jahresleistungspreis vor, ergibt sich das Leistungsentgelt aus der <strong>gemessenen Jahreshöchstleistung</strong> in kW multipliziert mit dem Preis je kW <code>(Quelle: § 55 MsbG; § 17 StromNEV)</code>.',
		);
	} else {
		$changes = array(
			'Peak-shaving savings apply to <code>RLM</code> sites (<code>≥100,000 kWh/yr</code> in Germany under <code>§12 StromNZV</code> / <code>§17 StromNEV</code>); standard <code>SLP</code> meters bill kWh alone.'
				=> 'Peak shaving can reduce the network bill when the tariff charges for measured peak demand. Check the metering method and the demand charge on the bill (<code>§55 MsbG</code> / <code>§17 StromNEV</code>).',
			'Under Germany’s ' . $old_link . 'Electricity Network Access Ordinance (<code>§12 StromNZV</code>)</a> and ' . $tariff . 'Network Charges Ordinance (<code>§17 StromNEV</code>)</a>, billing splits by annual load:'
				=> 'Under Germany’s ' . $new_link . 'Metering Point Operation Act (<code>§55 MsbG</code>)</a>, annual consumption and the installed meter determine how grid imports are measured. The ' . $tariff . 'Network Charges Ordinance (<code>§17 StromNEV</code>)</a> sets the rules for calculating network charges.',
			'<strong>Standard <code>SLP</code> (<code>&lt;100,000 kWh/yr</code>):</strong> Volumetric energy (<code>Arbeitspreis</code>, <code>ct/kWh</code>) plus base meter fee; zero kW demand charge.'
				=> '<strong>Annual consumption <code>≤100,000 kWh/yr</code>:</strong> A smart metering system records a series of meter readings (<code>Zählerstandsgangmessung</code>) or uses existing 15-minute load-profile metering. Other sites may use a standard load profile (<code>SLP</code>). Low-voltage sites billed on metered energy in this band pay a per-kWh network charge and may also pay a monthly base charge.',
			'<strong>Interval <code>RLM</code> (<code>≥100,000 kWh/yr</code>):</strong> 15-minute metering (<code>Registrierende Leistungsmessung</code>), adding an annual capacity charge (<code>Jahresleistungspreis</code>, <code>€/kW·yr</code>) set by the <strong>highest 15-minute draw</strong> of the year <code>(Source: §12 StromNZV; §17 StromNEV)</code>.'
				=> '<strong>Annual consumption <code>&gt;100,000 kWh/yr</code>:</strong> The meter operator records a series of meter readings or, where required, a 15-minute load profile (<code>RLM</code>). If the tariff includes an annual demand charge, multiply the <strong>measured annual peak</strong> in kW by the applicable price per kW <code>(Source: §55 MsbG; §17 StromNEV)</code>.',
		);
	}
	foreach ( $changes as $old => $replacement ) {
		$body = replace_text( $body, str_replace( '<code>', $tag[1], $old ), str_replace( '<code>', $tag[1], $replacement ) );
	}
	return $body;
}

/**
 * Change only the specified links, references and enumeration in raw post_content.
 *
 * @param int    $id Canonical or German post.
 * @param string $body Raw published HTML.
 */
function edited_body( int $id, string $body ): string {
	if ( in_array( $id, array( 557, 6895 ), true ) ) {
		return monitoring_list( $body, 6895 === $id );
	}
	if ( in_array( $id, array( 551, 6883, 9439 ), true ) ) {
		return replace_text( $body, 'href="https://www.bundesnetzagentur.de/DE/Beschlusskammern/BK06/BK6_83_Zug_Mess/839_Steuerbare_Verbrauchseinrichtungen/steuerbare_verbrauchseinrichtungen_node.html"', 'href="https://www.bundesnetzagentur.de/DE/Beschlusskammern/1_GZ/BK6-GZ/2022/BK6-22-300/BK6-22-300_Beschluss.html"' );
	}
	if ( in_array( $id, array( 558, 6897 ), true ) ) {
		$body = replace_text( $body, 'href="https://www.rtautomation.com/rtas-blog/multiple-masters/?share=facebook"', 'href="https://www.rtautomation.com/rtas-blog/multiple-masters/"' );
		return replace_text( $body, 'href="https://www.ledcontrols.co.uk/dm3t0600-current-transformer-600-5a.html"', 'href="https://www.ledcontrols.co.uk/energy-management/current-transformers/dm3t0600-current-transformer-600-5a/"' );
	}
	if ( in_array( $id, array( 560, 6901 ), true ) ) {
		return metering_copy( $body, 6901 === $id );
	}
	return $body;
}

/**
 * Read the SEOPress option directly so concurrent edits to its other accounts survive.
 *
 * @param bool $lock Lock this serialized option during apply or restore.
 * @return array<string,mixed>
 * @throws RuntimeException When the expected social option is unavailable.
 */
function social_option( bool $lock = false ): array {
	global $wpdb;
	$sql = $wpdb->prepare( "SELECT option_value FROM $wpdb->options WHERE option_name = %s", OPTION );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- One prepared SEOPress row, locked only inside the native transaction.
	$value = maybe_unserialize( $wpdb->get_var( $sql . ( $lock ? ' FOR UPDATE' : '' ) ) );
	if ( ! is_array( $value ) ) {
		throw new RuntimeException( 'Expected the SEOPress social accounts option.' );
	}
	return $value;
}

/** Clear WordPress's view of only the migrated objects and the social option. */
function clear_caches(): void {
	foreach ( array_merge( array_keys( PAIRS ), array_values( PAIRS ) ) as $id ) {
		clean_post_cache( $id );
	}
	wp_cache_delete( 'alloptions', 'options' );
	wp_cache_delete( OPTION, 'options' );
}

/**
 * Read managed article columns, translation metadata, and the protected cover/time values.
 *
 * @return array<string,mixed>
 * @throws RuntimeException When the reviewed post identities or cover assignments differ.
 */
function state(): array {
	$rows = array(
		'posts'     => array(),
		'meta'      => array(),
		'protected' => array(),
		'facebook'  => social_option()[ FACEBOOK ] ?? null,
	);
	foreach ( PAIRS as $en => $de ) {
		if ( (int) pll_get_post( $en, 'de' ) !== $de ) {
			throw new RuntimeException( esc_html( "Unexpected translation for post $en." ) );
		}
		foreach ( array( $en, $de ) as $id ) {
			$post = get_post( $id );
			if ( ! $post instanceof \WP_Post || 'post' !== $post->post_type || 'publish' !== $post->post_status ) {
				throw new RuntimeException( esc_html( "Expected published journal post $id." ) );
			}
			$columns = 9365 === $id ? array() : array( 'post_content' => $post->post_content );
			if ( 9365 === $en ) {
				$columns['post_date']     = $post->post_date;
				$columns['post_date_gmt'] = $post->post_date_gmt;
			}
			$rows['posts'][ $id ]     = $columns;
			$rows['protected'][ $id ] = array( $post->post_modified, $post->post_modified_gmt );
			if ( isset( COVERS[ $id ] ) ) {
				$cover = (int) get_post_meta( $id, '_thumbnail_id', true );
				if ( COVERS[ $id ] !== $cover ) {
					throw new RuntimeException( esc_html( "The assigned monitoring cover changed on post $id." ) );
				}
				$rows['protected'][ $id ][] = $cover;
			}
			$keys = $en === $id ? array( State::STATUS, State::NOTE ) : array( State::SOURCE_HASH, State::UNITS );
			if ( 6897 === $id ) {
				$keys[] = ALT;
			}
			foreach ( $keys as $key ) {
				$rows['meta'][ $id ][ $key ] = metadata_exists( 'post', $id, $key ) ? get_post_meta( $id, $key, true ) : null;
			}
		}
	}
	return $rows;
}

/**
 * Compute the approved state from the snapshot while retaining manually localized artwork.
 *
 * @param array<string,mixed> $original Snapshot state.
 * @return array<string,mixed>
 */
function targets( array $original ): array {
	$next = $original;
	foreach ( $next['posts'] as $id => $columns ) {
		if ( isset( $columns['post_content'] ) ) {
			$next['posts'][ $id ]['post_content'] = edited_body( $id, $columns['post_content'] );
		}
		if ( isset( $columns['post_date'] ) ) {
			$next['posts'][ $id ]['post_date']     = '2026-05-29 15:23:55';
			$next['posts'][ $id ]['post_date_gmt'] = '2026-05-29 13:23:55';
		}
	}
	if ( '' === trim( (string) $next['meta'][6897][ ALT ] ) ) {
		$next['meta'][6897][ ALT ] = DE_ALT;
	}
	$next['facebook'] = DIRECT;
	return $next;
}

/**
 * Persist the scoped changes without changing modification dates or triggering post-save workflows.
 *
 * @param array<string,mixed> $old Current state.
 * @param array<string,mixed> $desired Desired state.
 * @param array<string,mixed> $social Locked social option.
 * @throws RuntimeException When a write or readback fails.
 */
function write_state( array $old, array $desired, array $social ): void {
	global $wpdb;
	foreach ( $desired['posts'] as $id => $fields ) {
		$changes = array_diff_assoc( $fields, $old['posts'][ $id ] );
		if ( $changes ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Date and article changes must preserve the post_modified columns.
			if ( 1 !== $wpdb->update( $wpdb->posts, $changes, array( 'ID' => $id ) ) ) {
				throw new RuntimeException( esc_html( "Cannot update journal post $id." ) );
			}
			clean_post_cache( $id );
		}
	}
	foreach ( $desired['meta'] as $id => $fields ) {
		foreach ( $fields as $key => $value ) {
			if ( $old['meta'][ $id ][ $key ] === $value ) {
				continue;
			}
			if ( null === $value ) {
				delete_post_meta( $id, $key );
			} else {
				update_post_meta( $id, $key, wp_slash( $value ) );
			}
		}
	}
	if ( $old['facebook'] !== $desired['facebook'] ) {
		if ( null === $desired['facebook'] ) {
			unset( $social[ FACEBOOK ] );
		} else {
			$social[ FACEBOOK ] = $desired['facebook'];
		}
		update_option( OPTION, $social );
		if ( social_option() !== $social ) {
			throw new RuntimeException( 'SEOPress social option readback differs.' );
		}
	}
	if ( state() !== $desired ) {
		throw new RuntimeException( 'Journal fields, dates, cover, translation metadata or social account differ after writing.' );
	}
}

/**
 * Record these reviewed bilingual articles through the installed translator.
 *
 * @throws RuntimeException When a recorded pair or its displayed cover differs.
 */
function record_pairs(): void {
	$languages = new Languages();
	$tokenizer = new HtmlTokenizer();
	$links     = new LinkLocalizer( $languages, $tokenizer );
	$rules     = Rules::load( WP_PLUGIN_DIR . '/linker-i18n/data' );
	$service   = new Translator( $languages, new Planner( new Segmenter( $tokenizer ), new Aligner() ), new Fields(), new State(), DeepSeekClient::from_environment( $rules ), new Validator( $rules ), new Twins( $languages, $links, new Projection( $languages ) ), $links );
	foreach ( array_keys( PAIRS ) as $en ) {
		if ( State::SYNCED !== $service->adopt_current( State::POST, $en ) || ! $service->current( State::POST, $en ) ) {
			throw new RuntimeException( esc_html( "Cannot record the paired journal translation of $en." ) );
		}
	}
	if ( get_post_meta( 6897, CoverAlt::DISPLAY, true ) !== get_post_meta( 6897, ALT, true ) ) {
		throw new RuntimeException( 'The monitoring cover does not display its reviewed German alternative.' );
	}
}

/**
 * Atomically publish one private migration receipt.
 *
 * @param string              $path Snapshot file.
 * @param array<string,mixed> $data Complete receipt.
 * @throws RuntimeException When the snapshot cannot be written.
 */
function save( string $path, array $data ): void {
	$bytes = json_encode( $data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Lossless JSON or an exception.
	$tmp   = tempnam( dirname( $path ), '.sf03-' );
	if ( false === $tmp ) {
		throw new RuntimeException( 'Cannot stage the journal migration receipt.' );
	}
	try {
		// phpcs:ignore WordPress.WP.AlternativeFunctions -- Publish a complete local recovery image before committing database changes.
		if ( ! chmod( $tmp, 0600 ) || strlen( $bytes ) !== file_put_contents( $tmp, $bytes ) || ! rename( $tmp, $path ) ) {
			throw new RuntimeException( 'Cannot publish the journal migration receipt.' );
		}
	} finally {
		if ( is_file( $tmp ) ) {
			wp_delete_file( $tmp );
		}
	}
}

/**
 * Snapshot or transact the journal and social-account changes.
 *
 * @param string[] $args CLI arguments.
 * @throws RuntimeException When scope, site or snapshot does not match.
 */
function run( array $args ): void {
	global $wpdb;
	if ( '--' === ( $args[0] ?? '' ) ) {
		array_shift( $args );
	}
	$mode = array_shift( $args );
	if ( 'snapshot' === $mode && '--out' === ( $args[0] ?? '' ) ) {
		array_shift( $args );
	}
	$file = $args[0] ?? getenv( 'HOME' ) . '/de-linker-data/acceptance/sf-batch-3/pre-migration-snapshot.json';
	if ( count( $args ) > 1 || ! in_array( $mode, array( 'snapshot', 'apply', 'restore' ), true ) ) {
		throw new RuntimeException( 'Expected snapshot [--out] <file>, apply [<file>] or restore <file>.' );
	}
	$site = get_option( 'home' );
	if ( 'snapshot' === $mode && ! file_exists( $file ) ) {
		clear_caches();
		save(
			$file,
			array(
				'site'     => $site,
				'original' => state(),
			)
		);
	}
	$bytes = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read the named local recovery image.
	if ( false === $bytes ) {
		throw new RuntimeException( 'Cannot read the journal migration snapshot.' );
	}
	$receipt = json_decode( $bytes, true, 512, JSON_THROW_ON_ERROR );
	if ( $site !== $receipt['site'] ) {
		throw new RuntimeException( 'Snapshot belongs to another WordPress installation.' );
	}
	if ( 'snapshot' === $mode ) {
		WP_CLI::success( 'Recovery image: ' . $file );
		return;
	}
	try {
		$changed = NativeTransaction::run(
			static function () use ( $wpdb, $mode, $receipt, $file ): bool {
				$ids = implode( ',', array_map( 'intval', array_merge( array_keys( PAIRS ), array_values( PAIRS ) ) ) );
				// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Lock the declared article pairs and their translation/cover rows before validating the snapshot.
				$wpdb->get_col( "SELECT ID FROM $wpdb->posts WHERE ID IN ($ids) FOR UPDATE" );
				$wpdb->get_col( "SELECT meta_id FROM $wpdb->postmeta WHERE post_id IN ($ids) FOR UPDATE" );
				// phpcs:enable
				$social = social_option( true );
				clear_caches();
				$current = state();
				$before  = $receipt['original'];
				$after   = $receipt['published'] ?? null;
				$apply   = 'apply' === $mode;
				if ( ( $apply ? $after : $before ) === $current ) {
					return false;
				}
				if ( ( $apply ? $before : $after ) !== $current ) {
					throw new RuntimeException( 'Scoped article or social fields changed since the snapshot.' );
				}
				if ( $apply ) {
					write_state( $before, targets( $before ), $social );
					record_pairs();
					$read = state();
					if ( null !== $after && $after !== $read ) {
						throw new RuntimeException( 'Reapplying the journal edits did not reproduce the recorded publication.' );
					}
					if ( null === $after ) {
						$receipt['published'] = $read;
						save( $file, $receipt );
					}
				} else {
					write_state( $after, $before, $social );
				}
				return true;
			}
		);
	} finally {
		clear_caches();
	}
	WP_CLI::success( $mode . ': ' . ( $changed ? 'changed' : 'unchanged' ) . '.' );
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	try {
		run( $args ?? array() );
	} catch ( \Throwable $error ) {
		WP_CLI::error( $error->getMessage() );
	}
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
		passthru( implode( ' ', array_map( 'escapeshellarg', $cmd ) ), $status ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_passthru -- Quoted, separated WP-CLI arguments.
		exit( (int) $status );
	} )( array_slice( $argv, 1 ) );
}

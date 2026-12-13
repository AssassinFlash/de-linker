<?php
/**
 * The home SEO command writes only the reviewed pair and can restore absent fields.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Migrate;

use Linker\Commerce\Tests\TestCase;
use Linker\I18n\Translation\{Fields, State};
use Mockery;
use WP_Mock;
use function Linker\Commerce\Migrate\MonitoringM24\run;

/**
 * Exercise the WP-CLI modes with the same persisted metadata shapes as WordPress.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 * @coversNothing
 */
final class HomeSeoMetaTest extends TestCase {
	private const TITLE = '_seopress_titles_title';
	private const DESC  = '_seopress_titles_desc';

	/** Persisted WordPress metadata fixture.
	 *
	 * @var array<int,array<string,list<string>>>
	 */
	private array $meta = array(
		13   => array(
			self::TITLE => array( '' ),
			'untouched' => array( 'preserve' ),
		),
		6913 => array(
			self::TITLE => array( 'Alte Überschrift' ),
			self::DESC  => array( 'Alter Text' ),
		),
	);

	/** Private snapshot, removed when its handle is closed.
	 *
	 * @var resource
	 */
	private $snapshot;

	/** Simulates the metadata lock failing on a subsequent command.
	 *
	 * @var bool
	 */
	private bool $can_lock_meta = true;

	/** The database and the four persisted field values are the command's boundaries. */
	public function setUp(): void {
		parent::setUp();
		$loader = require dirname( __DIR__, 4 ) . '/vendor/autoload.php';
		$loader->addPsr4( 'Linker\\I18n\\', dirname( __DIR__, 5 ) . '/linker-i18n/includes' );
		require_once dirname( __DIR__, 6 ) . '/tools/migrate/m24-home-seo-meta.php';
		global $wpdb;
		$wpdb           = Mockery::mock( \wpdb::class );
		$wpdb->posts    = 'wp_posts';
		$wpdb->postmeta = 'wp_postmeta';
		$wpdb->shouldReceive( 'query' )->with( Mockery::pattern( '/^SELECT .* FROM wp_posts .*FOR UPDATE$/' ) )->andReturn( 2 );
		$wpdb->shouldReceive( 'query' )->with( Mockery::pattern( '/^SELECT .* FROM wp_postmeta .*FOR UPDATE$/' ) )->andReturnUsing( fn() => $this->can_lock_meta ? 3 : false );
		Mockery::mock( 'alias:Linker\Commerce\Mail\ConnectionFence' )->shouldReceive( 'transaction_active' )->andReturn( false );
		Mockery::mock( 'alias:Linker\Commerce\Mail\NativeTransaction' )->shouldReceive( 'run' )->andReturnUsing( static fn( callable $work ) => $work() );
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( 'https://linker.test' );
		WP_Mock::userFunction( 'get_option' )->with( 'page_on_front' )->andReturn( '13' );
		WP_Mock::userFunction( 'get_option' )->with( 'show_on_front' )->andReturn( 'page' );
		WP_Mock::userFunction( 'pll_get_post' )->with( 13, 'de' )->andReturn( 6913 );
		WP_Mock::userFunction( 'pll_get_post' )->with( 6913, 'en' )->andReturn( 13 );
		WP_Mock::userFunction( 'wp_cache_delete' )->andReturn( true );
		WP_Mock::expectFilterAdded( 'query', \Closure::class, PHP_INT_MAX );
		WP_Mock::userFunction( 'remove_filter' )->andReturn( true );
		$home   = new \WP_Post(
			(object) array(
				'ID'           => 13,
				'post_type'    => 'page',
				'post_title'   => 'English home',
				'post_content' => 'Body',
			)
		);
		$filter = WP_Mock::onFilter( 'linker_i18n_translatable_meta' )->withAnyArgs();
		$this->assertInstanceOf( WP_Mock\Filter_Responder::class, $filter );
		$filter->reply( Fields::SEO_META );
		WP_Mock::userFunction( 'get_post' )->with( 13 )->andReturn( $home );
		WP_Mock::userFunction( 'metadata_exists' )->andReturnUsing( fn( $type, $id, $key ) => isset( $this->meta[ $id ][ $key ] ) );
		WP_Mock::userFunction( 'get_post_meta' )->andReturnUsing( fn( $id, $key, $single ) => $single ? ( $this->meta[ $id ][ $key ][0] ?? '' ) : ( $this->meta[ $id ][ $key ] ?? array( 'Registered default' ) ) );
		WP_Mock::passthruFunction( 'wp_slash' );
		WP_Mock::userFunction( 'update_post_meta' )->andReturnUsing(
			function ( $id, $key, $value ) {
				$this->meta[ $id ][ $key ] = array( $value );
				return true;
			}
		);
		WP_Mock::userFunction( 'delete_post_meta' )->andReturnUsing(
			function ( $id, $key ) {
				unset( $this->meta[ $id ][ $key ] );
				return true;
			}
		);
	}

	/** Use the exact JSON that snapshot emitted as the input to the next invocation. */
	private function snapshot_path(): string {
		$this->snapshot = tmpfile();
		fwrite( $this->snapshot, run( array( 'snapshot' ) ) );
		fflush( $this->snapshot );
		$path = stream_get_meta_data( $this->snapshot )['uri'] ?? null;
		$this->assertIsString( $path );
		return $path;
	}

	/** Existing empty and absent fields must be recoverable as distinct originals. */
	public function test_snapshot_identifies_the_site_and_four_persisted_fields(): void {
		$image = json_decode( run( array( 'snapshot' ) ), true, 512, JSON_THROW_ON_ERROR );
		$this->assertSame( 'https://linker.test', $image['site'] );
		$this->assertSame(
			array(
				'exists' => false,
				'value'  => null,
			),
			$image['before'][6913][ State::UNITS ]
		);
		$this->assertSame(
			array(
				'exists' => false,
				'value'  => null,
			),
			$image['before'][6913][ State::SOURCE_HASH ]
		);
		unset( $image['before'][6913][ State::UNITS ], $image['before'][6913][ State::SOURCE_HASH ] );
		$this->assertSame(
			array(
				13   => array(
					self::TITLE => array(
						'exists' => true,
						'value'  => '',
					),
					self::DESC  => array(
						'exists' => false,
						'value'  => null,
					),
				),
				6913 => array(
					self::TITLE => array(
						'exists' => true,
						'value'  => 'Alte Überschrift',
					),
					self::DESC  => array(
						'exists' => true,
						'value'  => 'Alter Text',
					),
				),
			),
			$image['before']
		);
	}

	/** Both modes can be retried, and the original absent and empty states survive. */
	public function test_apply_and_restore_are_repeatable(): void {
		$before = $this->meta;
		$path   = $this->snapshot_path();
		$this->assertSame( 'four fields written and verified', run( array( 'apply', $path ) ) );
		$seo   = $this->meta;
		$units = json_decode( $seo[6913][ State::UNITS ][0], true, 512, JSON_THROW_ON_ERROR );
		$this->assertSame( array( 'meta:' . self::TITLE, 'meta:' . self::DESC ), array_keys( $units ) );
		unset( $seo[6913][ State::UNITS ] );
		$this->assertSame(
			array(
				13   => array(
					self::TITLE => array( 'C&I BESS 30 kW–5 MWh & LFP Solar Storage B2B | Linker' ),
					'untouched' => array( 'preserve' ),
					self::DESC  => array( 'Matched 30 kW–5 MWh C&I BESS, hybrid inverters & LFP storage (GoodWe, SAJ, Pylontech) from Barleben, Germany: VDE 4105/4110, EnWG § 14a & EPC engineering.' ),
				),
				6913 => array(
					self::TITLE => array( 'Gewerbespeicher 30 kW–5 MWh & PV-Speicher B2B | Linker' ),
					self::DESC  => array( 'Abgestimmte 30 kW–5 MWh Gewerbespeicher & Dreiphasen-PV (GoodWe, SAJ, Pylontech) aus Barleben: VDE-AR-N 4105/4110, § 14a EnWG & Projektangebot für EPCs.' ),
				),
			),
			$seo
		);
		$this->assertSame( 'four fields already current', run( array( 'apply', $path ) ) );
		$this->assertSame( 'four fields written and verified', run( array( 'restore', $path ) ) );
		$this->assertSame( $before, $this->meta );
		$this->assertSame( 'four fields already current', run( array( 'restore', $path ) ) );
	}

	/** A current page keeps a current fingerprint while other unit state stays intact. */
	public function test_synced_snapshot_replays_across_an_unrelated_homepage_edit(): void {
		$unit                                   = array(
			'src'      => array( 'previous' ),
			'out'      => array( 'manual' ),
			'conflict' => true,
		);
		$this->meta[6913][ State::UNITS ]       = array( (string) wp_json_encode( array( 'post_content' => $unit ) ) );
		$this->meta[6913][ State::SOURCE_HASH ] = array( sha1( "post_title\0English home\1post_excerpt\0\1post_content\0Body" ) );
		$before                                 = $this->meta;
		$path                                   = $this->snapshot_path();
		run( array( 'apply', $path ) );
		$units = json_decode( $this->meta[6913][ State::UNITS ][0], true, 512, JSON_THROW_ON_ERROR );
		$this->assertSame( $unit, $units['post_content'] );
		$english_home = get_post( 13 );
		$this->assertInstanceOf( \WP_Post::class, $english_home );
		$english_home->post_content = 'Edited independently after apply';
		$this->assertNotSame( $before[6913][ State::SOURCE_HASH ], $this->meta[6913][ State::SOURCE_HASH ] );
		$this->assertSame( 'four fields already current', run( array( 'apply', $path ) ) );
		run( array( 'restore', $path ) );
		$this->assertSame( $before, $this->meta );
		$this->assertSame( 'Edited independently after apply', get_post( 13 )?->post_content );
	}

	/** A malformed recorded fingerprint must not replace the German synchronization metadata. */
	public function test_rejects_a_malformed_captured_fingerprint(): void {
		$before                             = $this->meta;
		$path                               = $this->snapshot_path();
		$image                              = json_decode( (string) file_get_contents( $path ), true, 512, JSON_THROW_ON_ERROR );
		$image['source_hashes']['reviewed'] = 'invalid';
		file_put_contents( $path, wp_json_encode( $image ) );
		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( 'Invalid homepage translation fingerprint' );
		try {
			run( array( 'apply', $path ) );
		} finally {
			$this->assertSame( $before, $this->meta );
		}
	}

	/**
	 * A concurrent edit on either side of the migration survives a retry.
	 *
	 * @dataProvider write_modes
	 * @param string $mode Requested write.
	 */
	public function test_refuses_drift_before_writing_any_field( string $mode ): void {
		$path = $this->snapshot_path();
		if ( 'restore' === $mode ) {
			run( array( 'apply', $path ) );
		}
		$this->meta[6913][ self::DESC ] = array( 'Edited after snapshot' );
		$edited                         = $this->meta;
		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( 'changed since the snapshot' );
		try {
			run( array( $mode, $path ) );
		} finally {
			$this->assertSame( $edited, $this->meta );
		}
	}

	/** Writes checked against their own preimages.
	 *
	 * @return array<string,array{string}>
	 */
	public static function write_modes(): array {
		return array(
			'new copy'      => array( 'apply' ),
			'original copy' => array( 'restore' ),
		);
	}

	/** A failed row lock must stop the whole write before any metadata changes. */
	public function test_refuses_unavailable_metadata_lock(): void {
		$path                = $this->snapshot_path();
		$before              = $this->meta;
		$this->can_lock_meta = false;
		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( 'Cannot lock' );
		try {
			run( array( 'apply', $path ) );
		} finally {
			$this->assertSame( $before, $this->meta );
		}
	}
}

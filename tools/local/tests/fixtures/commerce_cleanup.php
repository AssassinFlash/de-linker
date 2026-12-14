<?php
/** Exercise the actual Commerce fixture lifecycle with process-local substitutes. */

declare( strict_types=1 );

namespace PHPUnit\Framework {
	class TestCase {
		protected function setUp(): void {}
		protected function tearDown(): void {
			++$GLOBALS['finishes'];
			if ( 'parent' === $GLOBALS['fault'] ) { throw new \RuntimeException( 'parent' ); }
		}
	}
}
namespace Linker\Commerce\Mail {
	class CapacityHealth { public const OPTION = 'capacity'; }
	class OptionBudgetLedger { public const OPTION = 'ledger'; }
	class Throttle { public const OPTION = 'throttle'; }
	class JobStore { public const POST_TYPE = 'job'; }
}
namespace Linker\Commerce\Protection {
	class IntakeStore { public const OPTION = 'intake'; }
}
namespace {
	use Linker\Commerce\Mail\TestMode;
	use Linker\Commerce\Tests\Integration\IntegrationTestCase;

	if ( 'cli' !== PHP_SAPI || defined( 'ABSPATH' ) ) { throw new LogicException( 'Offline only.' ); }
	require dirname( __DIR__, 4 ) . '/plugins/linker-commerce/includes/Mail/TestMode.php';
	require dirname( __DIR__, 4 ) . '/plugins/linker-commerce/tests/php/Integration/IntegrationTestCase.php';
	const ARRAY_A = 'ARRAY_A';

	final class Probe extends IntegrationTestCase {
		public function start(): void {
			parent::setUp();
			if ( self::TESTER !== get_option( TestMode::OPTION ) || get_option( 'ledger' ) || get_option( 'throttle' )
				|| $GLOBALS['limits'] || 2 !== count( $GLOBALS['hooks'] ) || 'original' === $_SERVER['REMOTE_ADDR'] ) {
				throw new LogicException( 'Fixture isolation was incomplete.' );
			}
			$this->later( static function (): void { ++$GLOBALS['calls']; } );
			$this->later( static function (): void { interrupt( 'cleanup' ); } );
		}
		public function finish(): void { parent::tearDown(); }
	}
	function interrupt( string $point ): void {
		if ( $GLOBALS['fault'] === $point ) { throw new RuntimeException( $point ); }
	}
	function sanitize_email( string $value ): string { return $value; }
	function is_email( string $value ): bool { return str_contains( $value, '@' ); }
	function get_option( string $name, mixed $default = false ): mixed { return $GLOBALS['options'][ $name ] ?? $default; }
	function update_option( string $name, mixed $value ): bool { $GLOBALS['options'][ $name ] = $value; return true; }
	function delete_option( string $name ): bool { unset( $GLOBALS['options'][ $name ] ); interrupt( $name ); return true; }
	function wp_cache_delete( string $name, string $group ): void {}
	function wp_set_current_user( int $id ): void { ++$GLOBALS['logouts']; }
	function get_posts( array $args ): array {
		interrupt( 1 === ++$GLOBALS['reads'] ? 'marker' : 'jobs' );
		return array();
	}
	function add_filter( string $name ): void {
		$GLOBALS['hooks'][ $name ] = true;
		if ( 'pre_http_request' === $name ) { interrupt( 'install' ); }
	}
	function remove_filter( string $name ): void {
		unset( $GLOBALS['hooks'][ $name ] );
		if ( 'pre_http_request' === $name && 'install' === $GLOBALS['fault'] ) {
			throw new RuntimeException( 'Secondary cleanup failure.' );
		}
	}
	$wpdb = new class {
		public string $options = 'fake_options';
		public string $last_error = '';
		public function prepare( string $sql, mixed ...$args ): string { return $sql; }
		public function get_row(): array { return array( 'option_value' => get_option( TestMode::OPTION ) ); }
		public function esc_like( string $value ): string { interrupt( 'address' ); return $value; }
		public function get_results(): array { return $GLOBALS['limits']; }
		public function query(): int {
			$GLOBALS['limits'] = array();
			if ( 1 === ++$GLOBALS['deletes'] ) { interrupt( 'limits' ); }
			return 1;
		}
		public function insert( string $table, array $row ): int { $GLOBALS['limits'][] = $row; return 1; }
	};

	$failures = array();
	foreach ( array( 'normal', 'marker', 'ledger', 'throttle', 'address', 'limits', 'install', 'cleanup', 'jobs', 'parent' ) as $fault ) {
		$hooks = array();
		$logouts = $finishes = $calls = $reads = $deletes = 0;
		$limits = $before_limits = array( array( 'option_name' => 'counter', 'option_value' => '9', 'autoload' => 'off' ) );
		$options = $before = array(
			TestMode::OPTION => 'original@example.test', 'ledger' => 3, 'throttle' => 5,
			'intake' => array( 'mail_capacity' => array( 'deliveries' => array( 'prior' ) ) ),
		);
		$_SERVER['REMOTE_ADDR'] = 'original';
		$probe = new Probe();
		$caught = 'normal';
		$ready = false;
		try {
			$probe->start();
			$ready = true;
			$probe->finish();
		} catch ( RuntimeException $error ) {
			$caught = $error->getMessage();
		}
		ksort( $options );
		ksort( $before );
		$restored = $options === $before && $limits === $before_limits && ! $hooks && 'original' === $_SERVER['REMOTE_ADDR'];
		$options[ TestMode::OPTION ] = 'next@example.test';
		try {
			$probe->finish(); // An already drained fixture must not run callbacks twice.
		} catch ( Throwable ) {
			$failures[] = $fault . '-repeated';
		}
		if ( $caught !== $fault || ! $restored || 'next@example.test' !== get_option( TestMode::OPTION )
			|| 1 !== $logouts || 1 !== $finishes || $calls !== (int) $ready ) {
			$failures[] = $fault;
		}
	}
	echo json_encode( $failures, JSON_THROW_ON_ERROR );
}

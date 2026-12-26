<?php
/**
 * Hooks the customer-domain association boundary into native inquiry events.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\CustomerDomain;

/** Installs the schema once and keeps all intake channels on one store. */
final class Module {
	private const SCHEMA_VERSION = '1';
	private const SCHEMA_OPTION  = 'linker_customer_domain_schema_version';

	/** Construct the customer domain module.
	 *
	 * @param EntityStore $store Shared customer domain store.
	 */
	public function __construct( private readonly EntityStore $store = new EntityStore() ) {}

	/** Register schema installation, intake hooks and the staff review API. */
	public function register(): void {
		add_action( 'init', array( $this, 'install' ), 0 );
		$this->store->register();
		add_action( 'rest_api_init', array( new ReviewController( $this->store ), 'register_routes' ) );
	}

	/** Install lazily on an existing active site, without blocking intake on a failed migration. */
	public function install(): void {
		$version = get_option( self::SCHEMA_OPTION, '' );
		if ( is_string( $version ) && self::SCHEMA_VERSION === $version ) {
			return;
		}
		try {
			Schema::ensure_tables();
			update_option( self::SCHEMA_OPTION, self::SCHEMA_VERSION, false );
		} catch ( \Throwable $error ) {
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->error( 'Customer domain schema could not be installed: ' . $error->getMessage(), array( 'source' => 'linker-customer-domain' ) );
			}
		}
	}
}

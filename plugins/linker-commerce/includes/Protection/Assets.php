<?php
/**
 * Shared first-party client; third-party verification loads only on interaction.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Protection;

/** No customer CSS or private validation key is emitted. */
final class Assets {
	public const HANDLE = 'linker-public-protection';

	/**
	 * Source file locates the one Commerce build.
	 *
	 * @param string        $file Main plugin file.
	 * @param Configuration $configuration Private current configuration.
	 */
	public function __construct( private readonly string $file, private readonly Configuration $configuration ) {}

	/** Native consumers enqueue this shared client on their own surfaces. */
	public function enqueue(): void {
		if ( is_user_logged_in() ) {
			return;
		}
		$this->enqueue_public(
			str_starts_with( determine_locale(), 'de' ) ? 'de' : 'en',
			is_page( array( 'faq-download', 'faq-dokumente' ) ) ? '' : ( new \Linker\Commerce\Settings\Options() )->team_mailbox()
		);
	}

	/**
	 * A public REST form also needs a widget on an isolated page without a WP query.
	 *
	 * @param string $language Public page language.
	 * @param string $support_email Optional customer support address.
	 */
	public function enqueue_public( string $language, string $support_email ): void {
		if ( ! Configuration::turnstile_enabled() || wp_script_is( self::HANDLE, 'enqueued' ) ) {
			return;
		}
		$path = plugin_dir_path( $this->file ) . 'build/protection.asset.php';
		if ( ! is_file( $path ) ) {
			return;
		}
		$asset = require $path;
		wp_enqueue_script( self::HANDLE, plugin_dir_url( $this->file ) . 'build/protection.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( self::HANDLE, 'linker-commerce', plugin_dir_path( $this->file ) . 'languages' );
		wp_add_inline_script(
			self::HANDLE,
			'window.linkerTurnstileConfig=' . wp_json_encode(
				array(
					'siteKey'      => $this->configuration->site_key,
					'language'     => $language,
					'supportEmail' => $support_email,
				),
				JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
			) . ';',
			'before'
		);
	}
}

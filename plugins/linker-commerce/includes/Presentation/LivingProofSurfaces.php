<?php
/**
 * Cabinet films and bilingual project tool walkthroughs.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

/** Media and destinations for the living proof sections. */
final class LivingProofSurfaces {
	private const SHORT_MEDIA      = array(
		'teardowns-v2/saj-chs3-v2',
		'teardowns-v2/goodwe-bat112-v2',
		'teardowns-v2/pylontech-l260-v2',
		'oem-v2/oem-saj-chs3-v2',
		'oem-v2/oem-goodwe-et50-v2',
	);
	private const SHORT_DIMENSIONS = array(
		array( 720, 1280 ),
		array( 720, 1280 ),
		array( 720, 1280 ),
		array( 960, 459 ),
		array( 960, 540 ),
	);

	/**
	 * Render the cabinet films.
	 *
	 * @param array<string,string>|string $atts Shortcode attributes.
	 */
	public static function shorts( $atts = array() ): string {
		$lang    = self::language();
		$copy    = self::copy( 'shorts', $lang );
		$profile = PageUrls::published_page( 'about/chester-john', $lang )['url'] ?? '';
		$scope   = PageUrls::published_page( 'about/capability', $lang )['url'] ?? '';
		if ( get_permalink( get_queried_object_id() ) === $scope ) {
			$scope = '';
		}
		$bg       = self::background( $atts );
		$portrait = self::asset( 'chester-john.webp' );
		$short    = trim( (string) get_option( 'linker_pylontech_l260_short_url', '' ) );
		$on_air   = 1 === preg_match( '~^https://www\.youtube\.com/shorts/[a-zA-Z0-9_-]+(?:[?#][^\s]*)?$~D', $short );
		$links    = array(
			'https://www.youtube.com/shorts/0V5aQY7Gh8I',
			'https://www.youtube.com/shorts/wc3IA9vePOU',
			$on_air ? $short : self::product_url( 'pylontech-optim-us-l260-omni', $lang ),
		);
		$film_ids = array(
			3 => 'HkSPdGitlEg',
			4 => 'T1gocp2tH34',
		);
		$items    = $copy['items'];
		foreach ( $items as $i => &$item ) {
			$item['media']  = self::asset( 'living-proof/' . self::SHORT_MEDIA[ $i ] );
			$item['url']    = $links[ $i ] ?? '';
			$item['film']   = $film_ids[ $i ] ?? '';
			$item['icon']   = ( 2 === $i && ! $on_air ) ? '↗' : '▶';
			$item['width']  = self::SHORT_DIMENSIONS[ $i ][0];
			$item['height'] = self::SHORT_DIMENSIONS[ $i ][1];
		}
		unset( $item );
		if ( $on_air ) {
			$items[2]['tag'] = $items[0]['tag'];
		}
		ob_start();
		require dirname( __DIR__, 2 ) . '/templates/living-proof/shorts.php';
		return (string) ob_get_clean();
	}

	/**
	 * Render a project tool and the controls for all four steps.
	 *
	 * @param array<string,string>|string $atts Shortcode attributes.
	 */
	public static function tools( $atts = array() ): string {
		$lang     = self::language();
		$copy     = self::copy( 'tools', $lang );
		$bg       = self::background( $atts );
		$portrait = self::asset( 'chester-john.webp' );
		$inquiry  = self::service_inquiry_url( $lang );
		$links    = array(
			PageUrls::translated( 'solution-configurator', $lang ),
			PageUrls::translated( 'inverter-battery-compatibility', $lang ),
			self::product_url( 'goodwe-lx-c101-10', $lang ),
			$inquiry,
		);
		$names    = array( 'step1-configurator', 'step2-pairing', 'step3-genie', 'step4-quotation' );
		$steps    = $copy['steps'];
		foreach ( $steps as $i => &$entry ) {
			$entry['url']   = $links[ $i ];
			$entry['media'] = self::asset( 'living-proof/tools-v2/' . $names[ $i ] . '-' . $lang );
		}
		unset( $entry );
		$active = is_array( $atts ) ? (int) ( $atts['default_step'] ?? 0 ) : 0;
		$active = isset( $steps[ $active ] ) ? $active : 0;
		$step   = $steps[ $active ];

		ob_start();
		require dirname( __DIR__, 2 ) . '/templates/living-proof/tools.php';
		return (string) ob_get_clean();
	}

	/**
	 * Build the service expert's project-intake URL from the real contact page.
	 *
	 * The old `inquiry` slug is not a published page. Resolving it produced an
	 * empty href on the home and service pages, so the CTA reloaded the current
	 * page. The contact page is the canonical intake for every language.
	 *
	 * @param string $lang Public edition.
	 */
	private static function service_inquiry_url( string $lang ): string {
		$contact = PageUrls::translated( 'contact', $lang );
		if ( '' === $contact ) {
			return PageUrls::page( 'contact' );
		}
		return (string) add_query_arg(
			array(
				'intent'    => 'project',
				'kind'      => 'service',
				'title'     => 'de' === $lang ? 'Linker Dienstleistungen' : 'Linker services',
				'source'    => (string) get_permalink( get_queried_object_id() ),
				'source_id' => (int) get_queried_object_id(),
			),
			$contact
		);
	}

	/**
	 * Check a guide before featuring or recommending it.
	 *
	 * @param \WP_Post $post Candidate guide.
	 */
	public static function is_clean_engineering_guide( \WP_Post $post ): bool {
		return LivingProofGuides::is_clean_engineering_guide( $post );
	}

	/** The active site's public edition. */
	private static function language(): string {
		return str_starts_with( determine_locale(), 'de' ) ? 'de' : 'en';
	}

	/**
	 * Read a module's approved bilingual text.
	 *
	 * @param string $module Copy section.
	 * @param string $lang   Edition.
	 * @return array<string,mixed>
	 */
	private static function copy( string $module, string $lang ): array {
		static $copy;
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local versioned editorial data.
		$copy ??= json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/data/living-proof-media.json' ), true, 512, JSON_THROW_ON_ERROR );
		return $copy[ $module ][ $lang ];
	}

	/**
	 * Read the section's page-specific background.
	 *
	 * @param array<string,string>|string $atts Shortcode attributes.
	 */
	private static function background( $atts ): string {
		$bg = sanitize_hex_color( is_array( $atts ) ? $atts['bg'] ?? '' : '' );
		return is_string( $bg ) && '' !== $bg ? $bg : '#ffffff';
	}

	/**
	 * URL of a published Commerce asset.
	 *
	 * @param string $path Path within the assets directory.
	 */
	private static function asset( string $path ): string {
		return plugins_url( 'assets/' . $path, dirname( __DIR__, 2 ) . '/linker-commerce.php' );
	}

	/**
	 * Localized permalink for a cabinet shown in the footage.
	 *
	 * @param string $slug English product slug.
	 * @param string $lang Current edition.
	 */
	private static function product_url( string $slug, string $lang ): string {
		$product = get_page_by_path( $slug, OBJECT, 'product' );
		if ( ! $product instanceof \WP_Post ) {
			return '';
		}
		$id = PageUrls::twin( (int) $product->ID, $lang );
		return $id > 0 ? (string) get_permalink( $id ) : '';
	}

	/**
	 * Print an inert video. The viewport observer attaches playable sources.
	 *
	 * @param string $base Media URL without its format suffix.
	 */
	public static function video( string $base ): void {
		?>
		<video muted loop playsinline webkit-playsinline disablepictureinpicture preload="none" data-poster="<?php echo esc_url( $base . '.webp' ); ?>" aria-hidden="true">
			<source data-src="<?php echo esc_url( $base . '.webm' ); ?>" type="video/webm">
			<source data-src="<?php echo esc_url( $base . '.mp4' ); ?>" type="video/mp4">
		</video>
		<?php
	}
}

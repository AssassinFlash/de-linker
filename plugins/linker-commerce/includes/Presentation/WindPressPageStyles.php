<?php
/**
 * WindPress volume styles used by individual storefront and editorial surfaces.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use WP_Post;

/** Print the current surfaces' styles in the published volume's cascade order. */
final class WindPressPageStyles {
	/**
	 * Directory of the exported stylesheets, relative to this plugin.
	 */
	private const RELATIVE_DIR = 'content/windpress';

	/** Styles that must be published on every frontend page. */
	private const GLOBAL = array( 'consent.css' );

	/** Volume imports that precede the shared account, Genie and control overrides. */
	private const BEFORE = array(
		'account.css'              => 'account',
		'auth.css'                 => 'auth',
		'inquiry-forms.css'        => 'forms',
		'faq.css'                  => 'library',
		'compatibility-matrix.css' => 'compatibility',
		'pdp.css'                  => 'product',
		'model-links.css'          => 'model_links',
		'products-mounts.css'      => 'catalogue',
		'products.css'             => 'catalogue',
		'storefront.css'           => 'storefront',
		'blog.css'                 => 'article',
		'contact-card.css'         => 'contact',
		'contact-invitation.css'   => 'article',
		'blog-category.css'        => 'category',
		'blog-index.css'           => 'blog',
		'blog-search.css'          => 'search',
	);

	/** Homepage sheets in their published cascade order. */
	public const HOME_BUNDLE = array( 'homepage-focus.css', 'homepage-readability.css', 'home-sections.css', 'home-journal.css', 'home-arch-hero.css', 'home-arch-solutions.css', 'home-arch-modules.css' );

	/** Volume imports following the shared control styles. */
	private const AFTER = array(
		'journal.css'                => 'journal',
		'service-intro.css'          => 'services',
		'marketing-rhythm.css'       => 'marketing',
		'home-bundle.css'            => 'home',
		'planner.css'                => 'planner',
		'contact-journal.css'        => 'contact',
		'planner-equipment.css'      => 'planner',
		'planner-report.css'         => 'planner',
		'planner-site-energy.css'    => 'planner',
		'home-configurator.css'      => 'showcase',
		'capability-page.css'        => 'capability_page',
		'solution-journal.css'       => 'solution_hub',
		'residential-journal.css'    => 'residential',
		'commercial-journal.css'     => 'commercial',
		'utility-journal.css'        => 'utility',
		'utility-middle.css'         => 'utility',
		'capability-cards.css'       => 'capability_cards',
		'app-details.css'            => 'app_details',
		'reference-photo-scenes.css' => 'photo_scenes',
		'about-journal.css'          => 'about',
		'mobile-photo-topics.css'    => 'about',
		'compliance-hub.css'         => 'compliance_hub',
		'expert-profile.css'         => 'expert_profile',
		'site-directory.css'         => 'site_directory',
		'solution-matrices.css'      => 'solution_matrices',
		'not-found.css'              => 'not_found',
		'roof-studio.css'            => 'planner',
		'living-proof.css'           => 'living_proof',
	);

	/**
	 * Active surfaces on this request.
	 *
	 * @var array<string,bool>|null
	 */
	private ?array $surfaces = null;

	/** All page styles published by the volume, in import order.
	 *
	 * @return list<string>
	 */
	public static function filenames(): array {
		return array_values( array_unique( array_merge( array_keys( self::BEFORE + self::AFTER ), self::HOME_BUNDLE, array( 'planner-maplibre.css' ), self::GLOBAL ) ) );
	}

	/** Enqueue global component styles from the published WindPress volume. */
	public static function enqueue_global(): void {
		$uploads = wp_get_upload_dir();
		$file    = $uploads['basedir'] . '/windpress/cache/linker/consent.css';
		if ( is_file( $file ) && is_readable( $file ) ) {
			$url     = $uploads['baseurl'] . '/windpress/cache/linker/consent.css';
			$version = self::asset_version( $file );
		} else {
			$file    = self::path() . '/consent.css';
			$url     = plugins_url( 'content/windpress/consent.css', dirname( __DIR__, 2 ) . '/linker-commerce.php' );
			$version = self::asset_version( $file );
		}
		wp_enqueue_style( 'linker-volume-consent', $url, array(), $version );
	}

	/**
	 * Versioned map styles published alongside the volume, requested when the map opens.
	 */
	public static function map_style_url(): string {
		$uploads  = wp_get_upload_dir();
		$relative = '/windpress/cache/linker/planner-maplibre.css';
		$file     = $uploads['basedir'] . $relative;
		return $uploads['baseurl'] . $relative . ( is_file( $file ) ? '?ver=' . self::asset_version( $file ) : '' );
	}

	/** Keep URLs stable when an unchanged stylesheet is republished.
	 *
	 * @param string $file Published stylesheet.
	 */
	private static function asset_version( string $file ): string {
		return AssetVersion::of( $file );
	}

	/** Both the cached frontend and LiveCanvas's live compiler use the same page styles. */
	public function register(): void {
		add_filter( 'style_loader_src', array( $this, 'stable_tailwind_cache_version' ), 20, 2 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue_global' ), 30 );
		add_shortcode( 'linker_marketing_style', array( $this, 'marketing_style' ) );
		add_action( 'a!windpress/core/runtime:enqueue_css_cache.before', array( $this, 'before_cache' ) );
		add_action( 'a!windpress/core/runtime:enqueue_css_cache.after', array( $this, 'after_cache' ) );
		add_action( 'a!windpress/core/runtime:enqueue_play_cdn.before', array( $this, 'before_cache' ) );
		add_action( 'a!windpress/core/runtime:enqueue_play_cdn.after', array( $this, 'after_cache' ) );
	}

	/**
	 * Version the compiled stylesheet by its rules across WindPress rebuilds.
	 *
	 * @param string $src    Stylesheet URL.
	 * @param string $handle WordPress style handle.
	 */
	public function stable_tailwind_cache_version( string $src, string $handle ): string {
		$relative = '/windpress/cache/tailwind.css';
		if ( 'windpress-cached' !== $handle || ! str_contains( $src, $relative ) ) {
			return $src;
		}
		$file            = wp_get_upload_dir()['basedir'] . $relative;
		static $versions = array();
		if ( ! isset( $versions[ $file ] ) ) {
			if ( ! is_file( $file ) || ! is_readable( $file ) ) {
				return $src;
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Hash the local compiled stylesheet.
			$body = file_get_contents( $file );
			if ( false === $body ) {
				return $src;
			}
			if ( preg_match( '~^(?>/\*![^\n]*?\*/)\r?\n~', $body, $header ) ) {
				$body = substr( $body, strlen( $header[0] ) );
			}
			$versions[ $file ] = substr( md5( $body ), 0, 12 );
		}
		return add_query_arg( 'ver', $versions[ $file ], remove_query_arg( 'ver', $src ) );
	}

	/**
	 * Retain cascade order on marketing pages whose own rules precede these shared rules.
	 *
	 * @param array<string,string>|string $atts Stylesheet selected in the page content.
	 */
	public function marketing_style( $atts = array() ): string {
		$name = is_array( $atts ) ? ( $atts['name'] ?? '' ) : '';
		if ( ! in_array( $name, array( 'capability-cards', 'app-details' ), true ) ) {
			return '';
		}
		$handle = 'linker-volume-' . $name;
		$styles = wp_styles();
		$asset  = $styles->registered[ $handle ] ?? null;
		if ( null === $asset || ! is_string( $asset->src ) ) {
			return '';
		}
		// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- This repeats the already-enqueued, versioned sheet at its original position in the page cascade.
		return '<link rel="stylesheet" href="' . esc_url( $styles->_css_href( $asset->src, $asset->ver, $handle ) ) . '">';
	}

	/** Before shared control overrides. */
	public function before_cache(): void {
		$this->print_styles( self::BEFORE );
	}

	/** After shared control overrides. */
	public function after_cache(): void {
		$this->print_styles( self::AFTER );
		$modules = array(
			'living_proof' => 'living-proof',
			'showcase'     => 'home-configurator',
		);
		foreach ( $modules as $surface => $module ) {
			if ( empty( $this->surfaces[ $surface ] ) ) {
				continue;
			}
			$file = 'assets/' . $module . '.js';
			wp_enqueue_script(
				'linker-' . $module,
				plugins_url( $file, dirname( __DIR__, 2 ) . '/linker-commerce.php' ),
				array(),
				self::asset_version( dirname( __DIR__, 2 ) . '/' . $file ),
				array(
					'strategy'  => 'defer',
					'in_footer' => true,
				)
			);
		}
	}

	/**
	 * Enqueue and print the active volume styles in this phase.
	 *
	 * @param array<string,string> $files Volume filenames and their surfaces.
	 */
	private function print_styles( array $files ): void {
		$this->surfaces ??= self::surfaces();
		$uploads          = wp_get_upload_dir();
		$handles          = array();
		foreach ( $files as $file => $surface ) {
			if ( ! $this->surfaces[ $surface ] ) {
				continue;
			}
			$relative = '/windpress/cache/linker/' . $file;
			$handle   = 'linker-volume-' . basename( $file, '.css' );
			$url      = $uploads['baseurl'] . $relative;
			$version  = self::asset_version( $uploads['basedir'] . $relative );
			if ( 'model-links.css' === $file ) {
				// The previous equipment grid splits current card markup into narrow columns.
				$source = self::asset_version( self::path() . '/' . $file );
				if ( '' !== $source && $source !== $version ) {
					$url     = plugins_url( 'content/windpress/' . $file, dirname( __DIR__, 2 ) . '/linker-commerce.php' );
					$version = $source;
				}
			}
			wp_enqueue_style( $handle, $url, array(), $version );
			$handles[] = $handle;
		}
		if ( array() !== $handles ) {
			wp_print_styles( $handles );
		}
	}

	/**
	 * LiveCanvas resolves its assigned template, including language twins, before wp_head.
	 * The page's own content also covers directly embedded shortcodes on ordinary pages/posts.
	 *
	 * @return array<string,bool>
	 */
	private static function surfaces(): array {
		$post     = get_queried_object();
		$content  = $post instanceof WP_Post ? $post->post_content : '';
		$content .= "\n" . ( $GLOBALS['lc_main_html'] ?? '' );
		preg_match_all( '/\bid\s*=\s*(["\'])([\w-]+)\1/i', $content, $matches );
		$ids = array_fill_keys( $matches[2], true );

		$catalogue = ( function_exists( 'is_shop' ) && ( is_shop() || is_product_taxonomy() ) ) || isset( $ids['linker-products'] ) || str_contains( $content, '[linker_products_' );
		$product   = is_singular( 'product' ) || isset( $ids['tv-storefront-pdp'] ) || str_contains( $content, '[linker_pdp_' );
		$cart      = ( function_exists( 'is_cart' ) && is_cart() ) || isset( $ids['tv-storefront-cart'] ) || str_contains( $content, '[woocommerce_cart' );
		$inquiry   = ( function_exists( 'is_checkout' ) && is_checkout() ) || isset( $ids['tv-woo-b2b-checkout'] ) || str_contains( $content, '[woocommerce_checkout' ) || str_contains( $content, '[linker_inquiry_' );
		$account   = ( function_exists( 'is_account_page' ) && is_account_page() ) || isset( $ids['container-content-account'] ) || str_contains( $content, '[woocommerce_my_account' ) || str_contains( $content, '[linker_account_' );
		$compare   = isset( $ids['linker-compare'] ) || isset( $ids['container-content-compare'] ) || str_contains( $content, '[linker_compare_' );
		$contact   = isset( $ids['tv-contact-v1'] ) || str_contains( $content, '[linker_contact_form' );
		$home      = is_front_page() || isset( $ids['home-a'] );
		$article   = is_singular( 'post' ) || isset( $ids['tv-blog-single-v1'] ) || str_contains( $content, '[linker_blog_' );
		$blog      = is_home() || isset( $ids['tv-blog-index-v1'] );
		$category  = is_category() || isset( $ids['tv-blog-category-v1'] );
		$search    = is_search() || isset( $ids['tv-blog-search-v1'] );
		$services  = isset( $ids['service-redesign'] );
		$planner   = 1 === preg_match( '/<(?:section|div)\b[^>]*\sdata-linker-planner(?=[\s=\/>])|(?<!\[)\[(?:linker_planner|linker_configurator)(?=[\s\/\]])/i', $content );

		$compatibility = isset( $ids['linker-compatibility-matrix'] ) || 1 === preg_match( '/(?<!\[)\[linker_compatibility_matrix(?=[\s\/\]])/', $content );
		$capabilities  = $home || $services || isset( $ids['tv-rs-page-v1'] ) || isset( $ids['tv-cs-page-v1'] ) || isset( $ids['tv-solution-v1'] ) || isset( $ids['installer-journal'] ) || isset( $ids['tv-solutions-developers-v1'] );
		$app_details   = $home || $services || isset( $ids['tv-solution-v1'] ) || isset( $ids['installer-journal'] ) || isset( $ids['tv-solutions-developers-v1'] ) || isset( $ids['about-journal'] );

		$surfaces                      = array(
			'capability_cards' => $capabilities,
			'app_details'      => $app_details,
			'photo_scenes'     => $home || isset( $ids['about-journal'] ),
			'account'          => $account,
			'auth'             => $account || $cart || $inquiry || str_contains( $content, 'linker-gate' ),
			'forms'            => $account || $cart || $inquiry || $contact || $planner || str_contains( $content, '[linker_form_assistant' ),
			'library'          => isset( $ids['linker-faq-page'] ) || str_contains( $content, '[linker_library_' ),
			'product'          => $product,
			'compatibility'    => $compatibility,
			'site_directory'   => isset( $ids['linker-site-directory'] ) || 1 === preg_match( '/(?<!\[)\[linker_site_directory(?=[\s\/\]])/', $content ),
			'expert_profile'   => isset( $ids['linker-expert-profile'] ) || 1 === preg_match( '/(?<!\[)\[linker_expert_profile(?=[\s\/\]])/', $content ),
			'compliance_hub'   => isset( $ids['linker-compliance-hub'] ) || 1 === preg_match( '/(?<!\[)\[linker_eu_grid_compliance_hub(?=[\s\/\]])/', $content ),
			'model_links'      => $product || $catalogue || $article || $compatibility || str_contains( $content, '[linker_solution_products' ) || str_contains( $content, '[linker_solution_matrices' ),
			'catalogue'        => $catalogue,
			'storefront'       => $catalogue || $product || $cart || $inquiry || $account || $compare,
			'article'          => $article,
			'contact'          => $contact,
			'category'         => $category,
			'blog'             => $blog,
			'search'           => $search,
			'journal'          => $blog || $category || $search,
			'services'         => $services || isset( $ids['installer-journal'] ) || isset( $ids['tv-utility-page-v1'] ),
			'marketing'        => $home || $services || array() !== array_intersect( array_keys( $ids ), array( 'installer-journal', 'about-journal', 'tv-rs-page-v1', 'tv-cs-page-v1', 'tv-cp-page-v1', 'tv-solution-v1', 'tv-solutions-developers-v1', 'tv-utility-page-v1' ) ),
			'home'             => $home,
			'showcase'         => isset( $ids['configurator-showcase'] ),
			'about'            => isset( $ids['about-journal'] ) && ! str_contains( $content, 'data-site-css="about-journal.css"' ),
			'capability_page'  => isset( $ids['tv-cp-page-v1'] ) && ! str_contains( $content, '#tv-cp-page-v1 :where(' ),
			'solution_hub'     => isset( $ids['tv-solution-v1'] ) && ! str_contains( $content, 'data-site-css="solution-journal.css"' ),
			'residential'      => isset( $ids['tv-rs-page-v1'] ) && ! str_contains( $content, 'data-site-css="residential-journal.css"' ),
			'commercial'       => isset( $ids['tv-cs-page-v1'] ) && ! str_contains( $content, 'data-site-css="commercial-journal.css"' ),
			'utility'          => isset( $ids['tv-utility-page-v1'] ) && ! str_contains( $content, 'data-site-css="utility-journal.css"' ),
			'living_proof'     => str_contains( $content, '[linker_living_shorts' ) || str_contains( $content, '[linker_tool_walkthrough' ) || str_contains( $content, '[linker_journal_spotlight' ) || str_contains( $content, 'id="living-proof-' ),
			'planner'          => $planner,
			'not_found'        => is_404() || isset( $ids['tv-404-v1'] ),
		);
		$surfaces['solution_matrices'] = $surfaces['solution_hub'] || $surfaces['residential'] || $surfaces['commercial'] || $surfaces['utility'] || str_contains( $content, '[linker_solution_matrices' );
		return $surfaces;
	}

	/**
	 * Absolute path of the exported stylesheets.
	 */
	public static function path(): string {
		return dirname( __DIR__, 2 ) . '/' . self::RELATIVE_DIR;
	}
}

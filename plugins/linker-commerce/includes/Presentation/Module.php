<?php
/**
 * Hooks of the presentation module.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use Linker\Commerce\Account\AuthTemplates;
use Linker\Commerce\Gating\CommerceState;
use Linker\Commerce\Storefront\ProductFilters;
use Linker\Commerce\Storefront\ProductView;
use Linker\Commerce\Storefront\SocialCards;

/**
 * Shortcodes, the catalogue shortcodes, the empty Proforma-request gate, the
 * comparison page, the document library page and WindPress.
 */
final class Module {

	/**
	 * Sets up the module.
	 *
	 * @param Shortcodes             $shortcodes B2B shortcodes.
	 * @param LoginGate              $gate       Empty Proforma-request page.
	 * @param WindPress              $windpress  Compile provider.
	 * @param ProductShortcodes|null $products   The replica product shortcodes; built
	 *                                           from the kept data layers when omitted.
	 * @param ComparePage            $compare    The comparison page and its chip (#66).
	 * @param LibraryPage            $library    The document library page (#66).
	 * @param AccountTemplates       $account    Account content data for LC.
	 * @param BlogShortcodes         $blog       The blog single template's data.
	 */
	public function __construct(
		private readonly Shortcodes $shortcodes,
		private readonly LoginGate $gate,
		private readonly WindPress $windpress,
		private readonly ?ProductShortcodes $products = null,
		private readonly ComparePage $compare = new ComparePage(),
		private readonly LibraryPage $library = new LibraryPage(),
		private readonly AccountTemplates $account = new AccountTemplates(),
		private readonly BlogShortcodes $blog = new BlogShortcodes()
	) {}

	/**
	 * Adds the module's hooks.
	 */
	public function register(): void {
		$this->shortcodes->register();
		add_action( 'rest_api_init', array( FamilyCardsEndpoint::class, 'register' ) );
		( new AccountLinks() )->register();
		LegalNavigation::register();
		( new SupplyBrands() )->register();
		( new SocialCards() )->register();
			( $this->products ?? new ProductShortcodes( new ProductFilters(), new ProductView() ) )->register();
		$this->gate->register();
		$this->windpress->register();
		( new WindPressPageStyles() )->register();
		$this->compare->register();
		$this->library->register();
		( new CompatibilityMatrixPage() )->register();
		( new ComplianceHubPage() )->register();
		( new ExpertProfilePage() )->register();
		ExternalAuthorityProof::register();
		add_action( 'woocommerce_after_cart_item_name', array( CatalogueLinks::class, 'draft_configurator' ) );
		add_filter( 'woocommerce_related_products', array( EquipmentNavigation::class, 'related' ), 10, 3 );
		add_shortcode( 'linker_pdp_guides', array( EquipmentNavigation::class, 'guides' ) );
		add_shortcode( 'linker_site_directory', array( SiteDirectoryPage::class, 'render' ) );
		add_shortcode( 'linker_solution_matrices', array( SolutionMatrices::class, 'render' ) );
		add_shortcode( 'linker_living_shorts', array( LivingProofSurfaces::class, 'shorts' ) );
		add_shortcode( 'linker_tool_walkthrough', array( LivingProofSurfaces::class, 'tools' ) );
		add_shortcode( 'linker_journal_spotlight', array( LivingProofGuides::class, 'render' ) );
		$this->account->register();
		$this->blog->register();
		( new BlogPostStyles() )->register();
		add_filter( 'the_content', array( $this, 'epc_stage_numbers' ), 8 );
		add_filter( 'the_content', array( $this, 'prioritize_eager_hero_image' ), 9 );
		add_filter( 'lc_modify_header_content', array( $this, 'header_menu' ) );
		add_filter( 'mod_rewrite_rules', array( $this, 'engineering_read_rules' ) );
		add_action( 'shutdown', array( $this, 'guard_aborted_shutdown_queries' ), 0 );
		add_filter( 'wp_preload_resources', array( $this, 'preload_resources' ) );
		add_filter( 'script_loader_src', array( $this, 'version_fingerprinted_scripts' ), 20, 2 );
		add_action( 'after_setup_theme', array( $this, 'disable_woo_product_gallery' ), 99 );
		add_action( 'wp', array( $this, 'position_related_price' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'trim_woo_assets' ), 31 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_product_scripts' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_account_scripts' ) );
	}

	/** Let Woo retry its batch cleanup on a later request when the public client disconnected. */
	public function guard_aborted_shutdown_queries(): void {
		if ( 0 === connection_aborted() || ( defined( 'WP_CLI' ) && WP_CLI ) || wp_doing_cron() || is_admin() ) {
			return;
		}
		foreach ( $GLOBALS['wp_filter']['shutdown']->callbacks ?? array() as $priority => $callbacks ) {
			foreach ( $callbacks as $hook ) {
				$callback = $hook['function'];
				if ( $callback instanceof \Closure && ( new \ReflectionFunction( $callback ) )->getClosureScopeClass()?->getName() === 'Automattic\WooCommerce\Internal\BatchProcessing\BatchProcessingController' ) {
					remove_action( 'shutdown', $callback, $priority );
				}
			}
		}
	}

	/**
	 * Let LiteSpeed finish public page reads before WordPress runs shutdown queries.
	 *
	 * @param string $rules WordPress front-controller rules.
	 */
	public function engineering_read_rules( string $rules ): string {
		$reads = <<<'HTACCESS'
<IfModule LiteSpeed>
RewriteCond %{REQUEST_METHOD} ^(?:GET|HEAD)$
RewriteCond %{REQUEST_URI} !^/(?:wp-admin|wp-json|wp-content|wp-includes|wp-login\.php|wp-cron\.php|xmlrpc\.php|my-account|cart|contact|proforma-request|de/(?:mein-konto|loesungsentwurf|kontakt|proforma-anfrage))(?:/|$)
RewriteCond %{QUERY_STRING} !(?:^|&)(?:rest_route|wc-ajax|wc-api|add-to-cart)=
RewriteRule ^(?!.*\.(?i:php|css|m?js|map|png|jpe?g|webp|avif|gif|svg|ico|woff2?|ttf|eot|pdf|csv|xml|txt|json|mp4|webm|vtt|zip)$) - [E=noabort:1]
</IfModule>
HTACCESS;
		return str_replace( 'RewriteEngine On', "RewriteEngine On\n" . $reads, $rules );
	}

	/**
	 * Mark up the stage numbers embedded in the saved LiveCanvas EPC tab labels.
	 *
	 * @param string $content Page content.
	 */
	public function epc_stage_numbers( string $content ): string {
		if ( ! str_contains( $content, 'id="tv-solutions-developers-v1"' ) ) {
			return $content;
		}
		return (string) preg_replace(
			'~(<button\b[^>]*\bclass="lk-desk-tab-btn"[^>]*>\s*)<span class="dot"></span>\s*(\d{2})\s*·\s*~',
			'$1<span class="lk-stage-number">$2</span> ',
			$content
		);
	}

	/**
	 * Give the first eager content image the high-priority fetch of the LCP.
	 *
	 * @param string $content Post content.
	 */
	public function prioritize_eager_hero_image( string $content ): string {
		if ( ! str_contains( $content, 'loading="eager"' ) && ! str_contains( $content, "loading='eager'" ) ) {
			return $content;
		}
		$tags = new \WP_HTML_Tag_Processor( $content );
		while ( $tags->next_tag( array( 'tag_name' => 'IMG' ) ) ) {
			$class = $tags->get_attribute( 'class' );
			if ( 'eager' !== $tags->get_attribute( 'loading' ) || ( is_string( $class ) && str_contains( ' ' . $class . ' ', ' tv-brand-logo ' ) ) ) {
				continue;
			}
			if ( null === $tags->get_attribute( 'fetchpriority' ) ) {
				$tags->set_attribute( 'fetchpriority', 'high' );
			}
			if ( null === $tags->get_attribute( 'decoding' ) ) {
				$tags->set_attribute( 'decoding', 'async' );
			}
			return $tags->get_updated_html();
		}
		return $content;
	}

	/** Keep the price and its guest account links outside the related product link. */
	public function position_related_price(): void {
		if ( is_singular( 'product' ) && remove_action( 'woocommerce_after_shop_loop_item_title', 'woocommerce_template_loop_price', 10 ) ) {
			add_action( 'woocommerce_after_shop_loop_item', 'woocommerce_template_loop_price', 6 );
		}
	}

	/**
	 * Measure navigation as the header markup arrives.
	 *
	 * @param string $header Rendered LiveCanvas header.
	 */
	public function header_menu( string $header ): string {
		if ( ! did_action( 'wp_head' ) ) {
			return $header;
		}
		ob_start();
		wp_scripts()->do_items( array( 'linker-header-menu' ), 1 );
		return $header . (string) ob_get_clean();
	}

	/**
	 * Expose Site Kit's existing file version to the static cache.
	 *
	 * @param string $src    Registered script URL.
	 * @param string $handle WordPress script handle.
	 */
	public function version_fingerprinted_scripts( string $src, string $handle ): string {
		if ( ! in_array( $handle, array( 'googlesitekit-consent-mode', 'googlesitekit-events-provider-content-events', 'googlesitekit-events-provider-woocommerce' ), true ) || str_contains( $src, 'ver=' ) ) {
			return $src;
		}
		$directory = 'google-site-kit/dist/assets/js/';
		if ( ! str_starts_with( $src, plugins_url( $directory ) ) ) {
			return $src;
		}
		$filename = basename( (string) wp_parse_url( $src, PHP_URL_PATH ) );
		if ( preg_match( '/-([a-f0-9]{12,32})\.js$/i', $filename, $match ) ) {
			return add_query_arg( 'ver', $match[1], $src );
		}
		$file = WP_PLUGIN_DIR . '/' . $directory . $filename;
		$ver  = AssetVersion::of( $file );
		return '' !== $ver ? add_query_arg( 'ver', $ver, $src ) : $src;
	}

	/**
	 * WordPress emits these hints in wp_head before the stylesheets.
	 *
	 * @param array<int,array<string,string>> $resources Existing preload hints.
	 * @return array<int,array<string,string>>
	 */
	public function preload_resources( array $resources ): array {
		$base  = plugins_url( 'assets/fonts/', dirname( __DIR__, 2 ) . '/linker-commerce.php' );
		$fonts = array( 'plus-jakarta-sans-400', 'plus-jakarta-sans-700' );
		if ( is_singular( 'post' ) ) {
			$fonts[] = 'dm-serif-display-400';
		}
		foreach ( $fonts as $font ) {
			$resources[] = array(
				'href'        => $base . $font . '.woff2',
				'as'          => 'font',
				'type'        => 'font/woff2',
				'crossorigin' => 'anonymous',
			);
		}
		if ( is_front_page() ) {
			$markup = (string) get_post_field( 'post_content', get_queried_object_id(), 'raw' );
			$tags   = new \WP_HTML_Tag_Processor( $markup );
			if ( $tags->next_tag(
				array(
					'tag_name'   => 'IMG',
					'class_name' => 'lk-hero-media',
				)
			) ) {
				return self::image_preload( $resources, $tags );
			}
			return $resources;
		}
		if ( function_exists( 'is_product' ) && is_product() ) {
			// LiveCanvas has already resolved the main gallery image and its fallbacks.
			$markup = (string) ( $GLOBALS['lc_main_html'] ?? '' );
			$tags   = new \WP_HTML_Tag_Processor( $markup );
			if ( $tags->next_tag(
				array(
					'tag_name'   => 'IMG',
					'class_name' => 'pdp-gallery-main',
				)
			) ) {
				return self::image_preload( $resources, $tags );
			}
			return $resources;
		}
		if ( ! function_exists( 'is_page' ) || ! is_page() ) {
			return $resources;
		}
		$markup = (string) get_post_field( 'post_content', get_queried_object_id(), 'raw' );
		$tags   = new \WP_HTML_Tag_Processor( $markup );
		while ( $tags->next_tag( array( 'tag_name' => 'IMG' ) ) ) {
			$class = $tags->get_attribute( 'class' );
			if ( 'eager' !== $tags->get_attribute( 'loading' ) || ( is_string( $class ) && str_contains( ' ' . $class . ' ', ' tv-brand-logo ' ) ) ) {
				continue;
			}
			$class = $tags->get_attribute( 'class' );
			if ( is_string( $class ) && str_contains( $class, 'tv-brand-logo' ) ) {
				continue;
			}
			return self::image_preload( $resources, $tags );
		}
		return $resources;
	}

	/**
	 * Append the image resource hint for the current tag, when it has a source.
	 *
	 * @param array<int,array<string,string>> $resources Existing preload hints.
	 * @param \WP_HTML_Tag_Processor          $tags      Processor positioned on the image.
	 * @return array<int,array<string,string>>
	 */
	private static function image_preload( array $resources, \WP_HTML_Tag_Processor $tags ): array {
		$src = $tags->get_attribute( 'src' );
		if ( ! is_string( $src ) || '' === $src ) {
			return $resources;
		}
		$image  = array(
			'as'            => 'image',
			'href'          => $src,
			'fetchpriority' => 'high',
		);
		$srcset = $tags->get_attribute( 'srcset' );
		if ( is_string( $srcset ) && '' !== $srcset ) {
			$image['imagesrcset'] = $srcset;
			$sizes                = $tags->get_attribute( 'sizes' );
			if ( is_string( $sizes ) && '' !== $sizes ) {
				$image['imagesizes'] = $sizes;
			}
		}
		$resources[] = $image;
		return $resources;
	}

	/** The product template supplies its own gallery, zoom and image viewer. */
	public function disable_woo_product_gallery(): void {
		remove_theme_support( 'wc-product-gallery-zoom' );
		remove_theme_support( 'wc-product-gallery-lightbox' );
		remove_theme_support( 'wc-product-gallery-slider' );
	}

	/** Keep Woo assets for draft controls and retail tracking for visitors with price access. */
	public function trim_woo_assets(): void {
		// Site Kit converts hidden Woo prices to zero in its inline retail events.
		if ( ! ( new CommerceState() )->visitor_sees_prices() ) {
			wp_dequeue_script( 'googlesitekit-events-provider-woocommerce' );
		}
		if ( did_action( 'woocommerce_add_to_cart' ) ) {
			return;
		}
		if ( function_exists( 'is_product' ) && is_product() ) {
			$this->dequeue_woo_storefront();
			foreach ( array( 'brands-styles', 'photoswipe', 'photoswipe-default-skin' ) as $handle ) {
				wp_dequeue_style( $handle );
			}
			foreach ( array( 'wc-photoswipe', 'photoswipe', 'wc-photoswipe-ui-default', 'photoswipe-ui-default', 'wc-flexslider', 'flexslider', 'wc-zoom', 'zoom', 'wc-single-product' ) as $handle ) {
				wp_dequeue_script( $handle );
			}
			remove_action( 'wp_footer', 'woocommerce_photoswipe' );
			return;
		}
		if ( function_exists( 'is_shop' ) && ( is_shop() || is_product_taxonomy() || ComparePage::is_comparison_page() ) ) {
			$this->dequeue_woo_storefront();
			return;
		}
		if ( ! function_exists( 'is_woocommerce' ) || is_woocommerce() || is_cart() || is_checkout() || is_account_page() || ComparePage::is_comparison_page() ) {
			return;
		}
		$post = get_queried_object();
		if ( $post instanceof \WP_Post ) {
			if ( str_contains( $post->post_content, '<!-- wp:woocommerce/' ) ) {
				return;
			}
			global $shortcode_tags;
			foreach ( get_shortcode_tags_in_content( $post->post_content ) as $tag ) {
				$callback = $shortcode_tags[ $tag ];
				if ( is_string( $callback ) && str_starts_with( $callback, 'WC_Shortcodes::' ) ) {
					return;
				}
			}
		}
		// Site Kit enqueues its cart/purchase event adapter at priority 30, with Woo as a dependency.
		wp_dequeue_script( 'googlesitekit-events-provider-woocommerce' );
		$this->dequeue_woo_storefront();
		remove_filter( 'body_class', 'wc_body_class' );
		remove_action( 'wp_footer', 'wc_no_js' );
	}

	/** These surfaces use WindPress styles and native links for draft actions. */
	private function dequeue_woo_storefront(): void {
		foreach ( array( 'woocommerce-layout', 'woocommerce-smallscreen', 'woocommerce-general', 'woocommerce-inline' ) as $handle ) {
			wp_dequeue_style( $handle );
		}
		wp_dequeue_script( 'wc-add-to-cart' );
		wp_dequeue_script( 'woocommerce' );
		remove_action( 'wp_head', 'wc_gallery_noscript' );
	}

	/**
	 * The account chain's interaction layer (ticket #184): the submit state,
	 * the two-field password check of the guest cards, the gates and the
	 * workspace forms, and the register card's two steps (ticket #225, which
	 * initializes WooCommerce's selectWoo on the country field). The strength
	 * meter is WooCommerce's own (wc-password-strength-meter), which Woo
	 * enqueues on the pages that carry a password field. The account chain and
	 * standalone draft load this file. selectWoo and country-select are WooCommerce's
	 * scripts: the latter also localizes the select's translations, and both
	 * must precede this file (the register script is appended after them).
	 */
	public function enqueue_account_scripts(): void {
		$checkout = function_exists( 'is_checkout' ) && is_checkout();
		$draft    = $checkout || ( function_exists( 'is_cart' ) && is_cart() );
		$is_chain = $draft || ( function_exists( 'is_account_page' ) && is_account_page() );
		if ( ! $is_chain ) {
			return;
		}
		if ( $checkout ) {
			// Native Woo draft updates replace only its form. The separate inquiry
			// form keeps the customer's message/details while quantities, remove
			// and undo follow Woo's nonce, validation, notices and readback.
			wp_enqueue_script( 'wc-cart' );
		}
		$base = plugins_url( 'assets/', dirname( __DIR__, 2 ) . '/linker-commerce.php' );
		$deps = AuthTemplates::is_register_request()
			? array( 'jquery', 'selectWoo', 'wc-country-select' )
			: array();
		if ( $draft ) {
			// Verify quantities before the account script handles navigation or marks an inquiry as sent.
			wp_enqueue_script( 'linker-draft-quantities', $base . 'draft-quantities.js', array(), AssetVersion::of( dirname( __DIR__, 2 ) . '/assets/draft-quantities.js' ), true );
			$deps[] = 'linker-draft-quantities';
		}
		wp_enqueue_script( 'linker-account-ui', $base . 'account-ui.js', $deps, AssetVersion::of( dirname( __DIR__, 2 ) . '/assets/account-ui.js' ), true );
	}

	/**
	 * The product page's interaction layer: the gallery viewer, the
	 * specification tabs. The template renders the markup these scripts read;
	 * the styles stay in the WindPress layer. The comparison selection (its
	 * controls and its floating chip) is the comparison page's own module
	 * (ComparePage), which loads on the surfaces that carry either.
	 */
	public function enqueue_product_scripts(): void {
		$base = plugins_url( 'assets/', dirname( __DIR__, 2 ) . '/linker-commerce.php' );
		wp_enqueue_script( 'linker-header-menu', $base . 'header-menu.js', array(), AssetVersion::of( dirname( __DIR__, 2 ) . '/assets/header-menu.js' ), true );
		// Every page can be switched from its own header or footer, and the
		// section a visitor is reading lives in the fragment no request
		// carries. This runs unconditionally: the guard is inside the script,
		// which only carries a hash the target page actually has.
		wp_enqueue_script( 'linker-language-hash', $base . 'language-hash.js', array(), AssetVersion::of( dirname( __DIR__, 2 ) . '/assets/language-hash.js' ), true );
		if ( is_search() ) {
			wp_enqueue_script( 'linker-search-help', $base . 'search-help.js', array(), AssetVersion::of( dirname( __DIR__, 2 ) . '/assets/search-help.js' ), true );
		}
		if ( is_front_page() ) {
			wp_enqueue_script( 'linker-home-architectural', $base . 'home-architectural.js', array(), AssetVersion::of( dirname( __DIR__, 2 ) . '/assets/home-architectural.js' ), true );
		}
		if ( function_exists( 'is_shop' ) && ( is_shop() || is_product_taxonomy() ) ) {
			// The catalogue's family cards: the model picker switches the
			// article a card shows (spec: the live shop's family grid).
			wp_enqueue_script( 'linker-product-family', $base . 'product-family.js', array(), AssetVersion::of( dirname( __DIR__, 2 ) . '/assets/product-family.js' ), true );
			// Bind before the first filter button is painted, without a blocking network request.
			$drawer_script = dirname( __DIR__, 2 ) . '/assets/catalog-ui.js';
			wp_register_script( 'linker-catalog-ui', false, array(), AssetVersion::of( $drawer_script ), false );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Bundled local script.
			wp_add_inline_script( 'linker-catalog-ui', (string) file_get_contents( $drawer_script ) );
			wp_enqueue_script( 'linker-catalog-ui' );
		}
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}
		// The one registration point for the page's script; the version follows
		// the asset file, as the sibling handles' do.
		wp_enqueue_script( 'linker-pdp-ui', $base . 'pdp-ui.js', array(), AssetVersion::of( dirname( __DIR__, 2 ) . '/assets/pdp-ui.js' ), true );
	}
}

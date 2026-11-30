<?php
/**
 * Shortcodes that feed the blog single template with its post data.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Presentation;

use Linker\Commerce\Storefront\GuideEquipmentMesh;

use Linker\Commerce\Contact\Form;
use Linker\Commerce\Products\SearchScope;
use Linker\I18n\CoverAlt;
use WP_Post;
use WP_Term;
use WP_User;

/**
 * The blog single template's author, categories, share and related articles.
 *
 * Both are the areas the closure round brought out of the template engine
 * (the live templates resolved them with Tangible loops): a loop cannot be
 * pinned by a test, and the related loop's `category="current"` fell back to
 * the newest articles when the article carried no category — the wrong-post
 * symptom on the live face. Here the selection is explicit and tested, and the
 * fragments carry semantic markup with class names only: the design lives in
 * content/livecanvas/blog_single.html and content/windpress/blog.css.
 */
final class BlogShortcodes {

	/** The public WordPress author slug for Chester John. */
	private const CHESTER_AUTHOR = 'chester-john';

	/**
	 * How many related articles the grid holds. The live face caps at three
	 * (`count="3"` on the template loop).
	 */
	public const RELATED_LIMIT = 3;

	/**
	 * The related card's date format, by language. The live face prints the
	 * English format in English and the German one in German (captures
	 * 2026-10-12/13: "May 29, 2026" against "29.05.2026"; the German twin was
	 * later re-written with the English format, so the German entry restores
	 * the captured face).
	 *
	 * @var array<string, string>
	 */
	private const DATE_FORMATS = array( 'de' => 'd.m.Y' );

	/**
	 * The date format of a language without its own entry.
	 */
	private const DEFAULT_DATE_FORMAT = 'M j, Y';

	/**
	 * The image size the related card's thumbnail is drawn at, and the sizes
	 * hint the live card carries (measured off the live HTML, 2026-10-14).
	 */
	private const CARD_IMAGE_SIZE  = 'medium_large';
	private const CARD_IMAGE_SIZES = '(max-width: 300px) 100vw, 300px';

	/**
	 * Registers the shortcodes.
	 */
	public function register(): void {
		add_action( 'init', array( JournalTitles::class, 'register' ) );
		add_filter( 'pre_get_document_title', array( $this, 'empty_search_title' ), 60 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_author_dialog' ) );
		add_action( 'template_redirect', array( $this, 'redirect_chester_archive' ), -1 );
		add_filter( 'seopress_disable_archives_redirect_url', array( $this, 'archive_destination' ) );
		add_shortcode( 'linker_blog_equipment_links', array( $this, 'equipment_links' ) );
		add_shortcode( 'linker_blog_post_categories', array( $this, 'post_categories' ) );
		add_shortcode( 'linker_blog_cover_image', array( $this, 'cover_image' ) );
		add_shortcode( 'linker_blog_related_posts', array( $this, 'related_posts' ) );
		add_shortcode( 'linker_blog_share', array( $this, 'share' ) );
		add_shortcode( 'linker_blog_verified_badge', array( $this, 'verified_badge' ) );
		add_shortcode( 'linker_blog_author', array( $this, 'author' ) );
	}

	/** Models and engineering references for the current guide. */
	public function equipment_links(): string {
		$post  = get_queried_object();
		$entry = $post instanceof WP_Post ? GuideEquipmentMesh::for_post( $post ) : array();
		if ( ! $entry ) {
			return '';
		}
		$html = '<section class="lk-blog-equipment"><h2>' . esc_html__( 'Related Systems & Compatibility', 'linker-commerce' ) . '</h2><div class="lk-solution-categories">';
		foreach ( $entry['categories'] as $category ) {
			$html .= '<a href="' . esc_url( $category['url'] ) . '">' . esc_html( $category['name'] ) . '</a>';
		}
		$html .= '</div><ul class="lk-model-links">';
		foreach ( $entry['products'] as $row ) {
			$image = get_the_post_thumbnail( $row['id'], 'woocommerce_thumbnail', array( 'alt' => '' ) );
			$html .= '<li><a href="' . esc_url( $row['url'] ) . '">';
			if ( '' !== $image ) {
				$html .= '<span class="lk-equipment-media">' . $image . '</span>';
			}
			if ( '' !== $row['brand'] ) {
				$html .= '<span class="lk-equipment-brand">' . esc_html( $row['brand'] ) . '</span> ';
			}
			$html .= '<span class="lk-equipment-model">' . esc_html( $row['name'] ) . '</span>';
			if ( '' !== $row['rating'] ) {
				$html .= ' <small>' . esc_html( $row['rating'] ) . '</small>';
			}
			$html .= '</a></li>';
		}
		$html .= '</ul>';
		$html .= '<div class="lk-solution-categories">';
		if ( '' !== $entry['matrix'] ) {
			$html .= '<a class="lk-guide-matrix" href="' . esc_url( $entry['matrix'] ) . '">' . esc_html__( 'Compatibility matrix', 'linker-commerce' ) . '</a>';
		}
		foreach ( $entry['references'] as $link ) {
			$html .= '<a href="' . esc_url( $link['url'] ) . '">' . esc_html( $link['name'] ) . '</a>';
		}
		return $html . '</div></section>';
	}

	/** Guide links shared by equipment, archives and the compatibility matrix.
	 *
	 * @param WP_Post[] $guides Published language-specific posts.
	 */
	public static function guide_links( array $guides ): string {
		if ( ! $guides ) {
			return '';
		}
		$html = '<section class="lk-guide-mesh"><h2>' . esc_html__( 'Planning & Commissioning Guides', 'linker-commerce' ) . '</h2><ul class="lk-guide-cards">';
		foreach ( $guides as $post ) {
			$badge = self::guide_category( $post );
			$html .= '<li><a href="' . esc_url( (string) get_permalink( $post ) ) . '"><span class="lk-guide-card-badge">' . esc_html( $badge ) . '</span><span class="lk-guide-card-title">' . esc_html( JournalTitles::label( $post ) ) . '</span><span class="lk-guide-card-arrow" aria-hidden="true">→</span></a></li>';
		}
		return $html . '</ul></section>';
	}

	/**
	 * The primary public category of a guide.
	 *
	 * @param WP_Post $post Native guide.
	 */
	public static function guide_category( WP_Post $post ): string {
		$terms   = self::post_terms( (int) $post->ID );
		$primary = (int) get_post_meta( $post->ID, '_seopress_robots_primary_cat', true );
		return $terms[ $primary ]->name ?? ( $terms ? reset( $terms )->name : __( 'Technical Guide', 'linker-commerce' ) );
	}

	/**
	 * Format the same site-local revision day for the byline, profile and graph.
	 *
	 * @param WP_Post $post Native guide.
	 * @param string  $format WordPress date format.
	 */
	public static function review_date( WP_Post $post, string $format ): string {
		$time = get_post_modified_time( 'U', true, $post );
		if ( false === $time ) {
			$time = get_post_time( 'U', true, $post );
		}
		return (string) wp_date( $format, (int) $time );
	}

	/** Technical verification and reviewer of Chester's own articles. */
	public function verified_badge(): string {
		if ( ! is_singular( 'post' ) ) {
			return '';
		}
		$post   = get_queried_object();
		$author = $post instanceof WP_Post ? get_userdata( (int) $post->post_author ) : false;
		if ( ! $post instanceof WP_Post || ! $author instanceof WP_User || self::CHESTER_AUTHOR !== $author->user_nicename ) {
			return '';
		}
		$format = self::DATE_FORMATS[ self::request_language() ] ?? self::DEFAULT_DATE_FORMAT;
		return '<div class="lk-guide-verified" role="note"><span class="lk-gv-dot" aria-hidden="true"></span><span>' . esc_html__( 'Technically verified:', 'linker-commerce' )
			. '</span> <time datetime="' . esc_attr( self::review_date( $post, 'Y-m-d' ) ) . '">' . esc_html( self::review_date( $post, $format ) )
			. '</time> <span class="lk-gv-sep" aria-hidden="true">·</span> <span>' . esc_html__( 'Reviewed by', 'linker-commerce' )
			. '</span> <a href="' . esc_url( PageUrls::page( 'about/chester-john' ) ) . '">Chester John</a></div>';
	}

	/** Redirect Chester's public author aliases before SEOPress disables archives at priority zero. */
	public function redirect_chester_archive(): void {
		global $wp;
		$path = $wp->request;
		if ( 'author/chester-john' !== $path && 'de/author/chester-john' !== $path ) {
			return;
		}
		$lang   = str_starts_with( $path, 'de/' ) ? 'de' : 'en';
		$target = PageUrls::translated( 'about/chester-john', $lang );
		if ( '' === $target ) {
			$target = PageUrls::translated( 'about', $lang );
		}
		if ( '' !== $target ) {
			wp_safe_redirect( $target, 301 );
			exit;
		}
	}

	/**
	 * Keep disabled archives in their language.
	 *
	 * @param string $url SEOPress's default redirect.
	 */
	public function archive_destination( string $url ): string {
		if ( is_author( self::CHESTER_AUTHOR ) ) {
			return PageUrls::page( 'about/chester-john' );
		}
		return is_author() || is_date() ? PageUrls::home() : $url;
	}

	/** Load the dialog control only on a single article by Chester. */
	public function enqueue_author_dialog(): void {
		if ( ! is_singular( 'post' ) ) {
			return;
		}
		$post   = get_queried_object();
		$author = $post instanceof WP_Post ? get_userdata( (int) $post->post_author ) : false;
		if ( $author instanceof WP_User && self::CHESTER_AUTHOR === $author->user_nicename ) {
			$root  = dirname( __DIR__, 2 );
			$asset = 'assets/blog-author-dialog.js';
			wp_enqueue_script( 'linker-blog-author-dialog', plugins_url( $asset, $root . '/linker-commerce.php' ), array(), (string) filemtime( $root . '/' . $asset ), true );
		}
	}

	/**
	 * The WordPress byline or Chester John's profile card.
	 *
	 * @param array<string, string>|string $atts Copy and placement from the article template.
	 */
	public function author( $atts = array() ): string {
		$post = get_post();
		if ( ! $post instanceof WP_Post || 'post' !== $post->post_type ) {
			return '';
		}
		$author = get_userdata( (int) $post->post_author );
		if ( ! $author instanceof WP_User ) {
			return '';
		}

		$attributes = (array) $atts;
		$is_chester = self::CHESTER_AUTHOR === $author->user_nicename;
		$name       = esc_html( $author->display_name );
		if ( 'byline' === ( $attributes['view'] ?? '' ) ) {
			return $is_chester ? '<a class="reader-author-byline" href="#tv-blog-author">' . $name . '</a>' : '<span>' . $name . '</span>';
		}
		if ( ! $is_chester ) {
			return '';
		}

		$copy     = shortcode_atts(
			array(
				'role'              => '',
				'focus'             => '',
				'perspective_label' => '',
				'perspective'       => '',
				'topic_label'       => '',
				'topic'             => '',
			),
			$attributes,
			'linker_blog_author'
		);
		$portrait = plugins_url( 'assets/chester-john.webp', dirname( __DIR__, 2 ) . '/linker-commerce.php' );
		$contact  = PageUrls::page( 'contact' );

		return '<section id="tv-blog-author" class="reader-author" aria-labelledby="tv-blog-author-name" tabindex="-1">'
			. '<div class="reader-author-identity">'
			. '<img src="' . esc_url( $portrait ) . '" alt="" width="56" height="56">'
			. '<div><h2 id="tv-blog-author-name">' . $name . '</h2>'
			. '<p class="reader-author-role">' . esc_html( $copy['role'] ) . '</p></div></div>'
			. '<p class="reader-author-focus">' . esc_html( $copy['focus'] ) . '</p>'
			. '<dl class="reader-author-facts">'
			. '<div><dt>' . esc_html( $copy['perspective_label'] ) . '</dt><dd>' . esc_html( $copy['perspective'] ) . '</dd></div>'
			. '<div><dt>' . esc_html( $copy['topic_label'] ) . '</dt><dd>' . esc_html( $copy['topic'] ) . '</dd></div>'
			. '</dl>'
			. '<a class="reader-author-cta" href="' . esc_url( $contact . '#' . Form::ANCHOR ) . '">'
			. esc_html__( 'Talk to Chester', 'linker-commerce' ) . '<span aria-hidden="true">↗</span></a>'
			. '<a class="reader-author-profile" href="' . esc_url( PageUrls::page( 'about/chester-john' ) ) . '">' . esc_html__( 'View full engineering profile →', 'linker-commerce' ) . '</a>'
			. '<div class="reader-author-contacts">' . ContactChannels::link() . '<a href="mailto:' . esc_attr( ContactChannels::DIRECT_EMAIL ) . '">' . esc_html( ContactChannels::DIRECT_EMAIL ) . '</a></div>'
			. ContactChannels::social_links( 'chester', 'reader-author-socials' )
			. '</section>'
			. $this->author_dialog( $name, $copy['role'], $portrait, $contact );
	}

	/**
	 * The personal panel and the compact Contact view it opens.
	 *
	 * @param string $name     Escaped WordPress author name.
	 * @param string $role     The role from the article template.
	 * @param string $portrait Author portrait URL.
	 * @param string $contact  Localized Contact page URL.
	 */
	private function author_dialog( string $name, string $role, string $portrait, string $contact ): string {
		$heading = esc_html__( 'What would you like to know?', 'linker-commerce' );
		$view    = add_query_arg( Form::ARTICLE_VIEW, '1', $contact );
		return '<dialog id="tv-blog-author-dialog" class="reader-author-dialog" aria-labelledby="tv-blog-author-dialog-title">'
			. '<form method="dialog" class="reader-author-dialog-close"><button type="submit" aria-label="' . esc_attr__( 'Close', 'linker-commerce' ) . '">×</button></form>'
			. '<div class="reader-author-dialog-profile">'
			. '<img src="' . esc_url( $portrait ) . '" alt="" width="72" height="72" loading="lazy">'
			. '<div><p class="reader-author-dialog-name">' . $name . '</p><p class="reader-author-dialog-role">' . esc_html( $role ) . '</p></div>'
			. '<p class="reader-author-dialog-invite">' . esc_html__( 'Ask me a question or tell me what you’re working on.', 'linker-commerce' ) . '</p>'
			. '</div>'
			. '<div class="reader-author-dialog-content">'
			. '<h2 id="tv-blog-author-dialog-title" tabindex="-1" autofocus>' . $heading . '</h2>'
			. '<p>' . esc_html__( 'We reply within one business day.', 'linker-commerce' ) . '</p>'
			. '<div class="reader-author-dialog-loading" role="status">' . esc_html__( 'Loading the form…', 'linker-commerce' ) . '</div>'
			. '<a class="reader-author-dialog-fallback" href="' . esc_url( $contact . '#' . Form::ANCHOR ) . '" hidden>' . esc_html__( 'Open the contact form', 'linker-commerce' ) . '</a>'
			. '<iframe class="reader-author-dialog-frame" title="' . esc_attr__( 'Contact form', 'linker-commerce' ) . '" data-src="' . esc_url( $view ) . '" hidden></iframe>'
			. '</div></dialog>';
	}

	/**
	 * Name a cleared search after SEOPress and the German title filter
	 * have composed the browser title. Keep its site suffix and other searches.
	 *
	 * @param string $title The composed browser title.
	 */
	public function empty_search_title( string $title ): string {
		if ( ! is_search() || '' !== get_search_query( false ) ) {
			return $title;
		}
		$type = get_query_var( 'post_type' );
		if ( 'post' === $type ) {
			$heading = __( 'All posts', 'linker-commerce' );
		} elseif ( SearchScope::POST_TYPES === $type ) {
			$heading = __( 'Search', 'linker-commerce' );
		} else {
			return $title;
		}
		$suffix = strstr( $title, '|' );
		return $heading . ( false === $suffix ? '' : ' ' . $suffix );
	}

	/**
	 * The article's share row in the request's language.
	 *
	 * Each link carries the current article permalink and a localized accessible name.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function share( $atts = array() ): string {
		$attributes = shortcode_atts( array( 'class' => 'reader-share-links' ), (array) $atts );
		$id         = (int) get_queried_object_id();
		$url        = (string) get_permalink( $id );
		if ( '' === $url ) {
			return '';
		}
		$title    = (string) get_the_title( $id );
		$networks = array(
			'linkedin' => array( 'LinkedIn', 'https://www.linkedin.com/sharing/share-offsite/?url=' . rawurlencode( $url ) ),
			'facebook' => array( 'Facebook', 'https://www.facebook.com/sharer.php?u=' . rawurlencode( $url ) ),
			'whatsapp' => array( 'WhatsApp', 'https://api.whatsapp.com/send?text=' . rawurlencode( $url ) ),
			'telegram' => array( 'Telegram', 'https://telegram.me/share/url?url=' . rawurlencode( $url ) . '&text=' . rawurlencode( $title ) ),
			'twitter'  => array( 'Twitter', 'https://twitter.com/share?url=' . rawurlencode( $url ) . '&text=' . rawurlencode( $title ) . '&via=chester_linker' ),
		);
		$html     = '<div class="lc-sharing-buttons ' . esc_attr( (string) $attributes['class'] ) . '">';
		foreach ( $networks as $network => list( $label, $href ) ) {
			/* translators: %s: social network name. */
			$text  = sprintf( __( 'Share on %s', 'linker-commerce' ), $label );
			$html .= '<a href="' . esc_url( $href ) . '" target="_blank" rel="nofollow noopener noreferrer" title="' . esc_attr( $text ) . '" aria-label="' . esc_attr( $text ) . '">' . $this->share_icon( $network ) . '</a>';
		}
		return $html . '</div>';
	}

	/**
	 * The network's icon, the set LiveCanvas printed on the live face (the
	 * brand glyphs are data; the stylesheet sizes them).
	 *
	 * @param string $network Network key.
	 */
	private function share_icon( string $network ): string {
		if ( in_array( $network, array( 'facebook', 'linkedin' ), true ) ) {
			return ContactChannels::social_icon( $network, 16 );
		}
		$paths = array(
			'whatsapp' => 'M380.9 97.1C339 55.1 283.2 32 223.9 32c-122.4 0-222 99.6-222 222 0 39.1 10.2 77.3 29.6 111L0 480l117.7-30.9c32.4 17.7 68.9 27 106.1 27h.1c122.3 0 224.1-99.6 224.1-222 0-59.3-25.2-115-67.1-157zm-157 341.6c-33.2 0-65.7-8.9-94-25.7l-6.7-4-69.8 18.3L72 359.2l-4.4-7c-18.5-29.4-28.2-63.3-28.2-98.2 0-101.7 82.8-184.5 184.6-184.5 49.3 0 95.6 19.2 130.4 54.1 34.8 34.9 56.2 81.2 56.1 130.5 0 101.8-84.9 184.6-186.6 184.6zm101.2-138.2c-5.5-2.8-32.8-16.2-37.9-18-5.1-1.9-8.8-2.8-12.5 2.8-3.7 5.6-14.3 18-17.6 21.8-3.2 3.7-6.5 4.2-12 1.4-32.6-16.3-54-29.1-75.5-66-5.7-9.8 5.7-9.1 16.3-30.3 1.8-3.7.9-6.9-.5-9.7-1.4-2.8-12.5-30.1-17.1-41.2-4.5-10.8-9.1-9.3-12.5-9.5-3.2-.2-6.9-.2-10.6-.2-3.7 0-9.7 1.4-14.8 6.9-5.1 5.6-19.4 19-19.4 46.3 0 27.3 19.9 53.7 22.6 57.4 2.8 3.7 39.1 59.7 94.8 83.8 35.2 15.2 49 16.5 66.6 13.9 10.7-1.6 32.8-13.4 37.4-26.4 4.6-13 4.6-24.1 3.2-26.4-1.3-2.5-5-3.9-10.5-6.6z',
			'telegram' => 'M446.7 98.6l-67.6 318.8c-5.1 22.5-18.4 28.1-37.3 17.5l-103-75.9-49.7 47.8c-5.5 5.5-10.1 10.1-20.7 10.1l7.4-104.9 190.9-172.5c8.3-7.4-1.8-11.5-12.9-4.1L117.8 284 16.2 252.2c-22.1-6.9-22.5-22.1 4.6-32.7L418.2 66.4c18.4-6.9 34.5 4.1 28.5 32.2z',
			'twitter'  => 'M459.37 151.716c.325 4.548.325 9.097.325 13.645 0 138.72-105.583 298.558-298.558 298.558-59.452 0-114.68-17.219-161.137-47.106 8.447.974 16.568 1.299 25.34 1.299 49.055 0 94.213-16.568 130.274-44.832-46.132-.975-84.792-31.188-98.112-72.772 6.498.974 12.995 1.624 19.818 1.624 9.421 0 18.843-1.3 27.614-3.573-48.081-9.747-84.143-51.98-84.143-102.985v-1.299c13.969 7.797 30.214 12.67 47.431 13.319-28.264-18.843-46.781-51.005-46.781-87.391 0-19.492 5.197-37.36 14.294-52.954 51.655 63.675 129.3 105.258 216.365 109.807-1.624-7.797-2.599-15.918-2.599-24.04 0-57.828 46.782-104.934 104.934-104.934 30.213 0 57.502 12.67 76.67 33.137 23.715-4.548 46.456-13.32 66.599-25.34-7.798 24.366-24.366 44.833-46.132 57.827 21.117-2.273 41.584-8.122 60.426-16.243-14.292 20.791-32.161 39.308-52.628 54.253z',
		);
		$path  = $paths[ $network ] ?? '';
		return '' === $path ? '' : '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . ( 'twitter' === $network ? '512' : '448' ) . ' 512" width="1.4em" height="1.4em" aria-hidden="true" focusable="false" fill="currentColor"><path d="' . $path . '"></path></svg>';
	}

	/**
	 * The article's categories as links to their archives.
	 *
	 * The link is the term's own URL, so an English article links
	 * `/category/<slug>/` and its German twin `/de/category/<slug>/`. A term
	 * the request's language does not carry resolves to its twin in that
	 * language; a term without a twin prints nothing, because a German page
	 * must not link an English archive.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function post_categories( $atts = array() ): string {
		unset( $atts );
		$html = '';
		foreach ( $this->current_terms() as $term ) {
			$url = get_term_link( $term );
			if ( ! \is_string( $url ) ) {
				continue;
			}
			$html .= '<a href="' . esc_url( $url ) . '">' . esc_html( $term->name ) . '</a>';
		}
		return $html;
	}

	/**
	 * The related articles: the posts that share a category with the article
	 * on display, newest first, at most RELATED_LIMIT.
	 *
	 * An article without a category has nothing to share and prints no grid —
	 * not a fallback to the newest articles, which is what the live face's
	 * loop did while the article-to-category relations were missing.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function related_posts( $atts = array() ): string {
		unset( $atts );
		$id = (int) get_the_ID();
		if ( $id <= 0 ) {
			return '';
		}
		$categories = array();
		foreach ( $this->current_terms() as $term ) {
			$categories[] = (int) $term->term_id;
		}
		if ( array() === $categories ) {
			return '';
		}
		$posts = get_posts(
			array(
				'post_type'           => 'post',
				'post_status'         => 'publish',
				'category__in'        => $categories,
				'post__not_in'        => array( $id ),
				'posts_per_page'      => -1,
				'has_password'        => false,
				'lang'                => self::request_language(),
				'suppress_filters'    => false,
				'orderby'             => 'date',
				'order'               => 'DESC',
				'ignore_sticky_posts' => true,
				'no_found_rows'       => true,
			)
		);
		$cards = array();
		foreach ( $posts as $post ) {
			if ( LivingProofSurfaces::is_clean_engineering_guide( $post ) ) {
				$cards[] = $this->card( $post );
				if ( self::RELATED_LIMIT === count( $cards ) ) {
					break;
				}
			}
		}
		return implode( '', $cards );
	}

	/**
	 * One related card: the live card's own anatomy, class names and image
	 * attributes, so the stylesheet reaches it unchanged.
	 *
	 * The live card's meta line is the date and a separator; the empty category
	 * slot it carried (the template's category field resolved to nothing) is
	 * not printed — the face shows no category there.
	 *
	 * @param WP_Post $post The related article.
	 */
	private function card( WP_Post $post ): string {
		$permalink = (string) get_permalink( $post );
		$html      = '<article class="lc-block">';
		$html     .= '<a href="' . esc_url( $permalink ) . '" class="tv-blog-single-related-card">';
		$html     .= '<div class="tv-blog-single-related-img">';
		$html     .= $this->card_image( $post );
		$html     .= '</div>';
		$html     .= '<div class="tv-blog-single-related-body">';
		$html     .= '<div class="tv-blog-single-related-meta">';
		$html     .= '<time datetime="' . esc_attr( (string) get_the_date( 'c', $post ) ) . '">' . esc_html( $this->card_date( $post ) ) . '</time>';
		$html     .= '<span aria-hidden="true">&middot;</span>';
		$html     .= '</div>';
		$html     .= '<h3 class="tv-blog-single-related-card-title">' . esc_html( JournalTitles::label( $post ) ) . '</h3>';
		$html     .= '<div class="tv-blog-single-related-excerpt">' . esc_html( get_the_excerpt( $post ) ) . '</div>';
		$html     .= '<span class="tv-blog-single-related-arrow">' . esc_html__( 'Read the post', 'linker-commerce' );
		$html     .= '<svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">';
		$html     .= '<path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-6-6 6 6-6 6" />';
		$html     .= '</svg></span>';
		$html     .= '</div></a></article>';
		return $html;
	}

	/**
	 * Localized text for the featured image shared between language editions.
	 *
	 * @param int $post_id Current post.
	 * @param int $image_id Its featured attachment.
	 */
	public static function cover_alt( int $post_id, int $image_id ): string {
		$alt = trim( (string) get_post_meta( $post_id, CoverAlt::DISPLAY, true ) );
		if ( '' === $alt ) {
			$alt = trim( (string) get_post_meta( $image_id, '_wp_attachment_image_alt', true ) );
		}
		return '' !== $alt ? $alt : wp_strip_all_tags( get_the_title( $post_id ) );
	}

	/**
	 * The exact cover in the current LiveCanvas post loop.
	 *
	 * @param array<string,string>|string $attributes Loop item, image size and priority.
	 */
	public function cover_image( $attributes = array() ): string {
		$atts     = shortcode_atts(
			array(
				'post'           => '',
				'size'           => 'medium_large',
				'sizes'          => self::CARD_IMAGE_SIZES,
				'eager'          => '',
				'fetchpriority'  => '',
				'fallback_class' => 'journal-image-fallback',
			),
			is_array( $attributes ) ? $attributes : array()
		);
		$post_id  = '' !== $atts['post'] ? (int) $atts['post'] : (int) get_the_ID();
		$image_id = (int) get_post_thumbnail_id( $post_id );
		$src      = $image_id ? wp_get_attachment_image_src( $image_id, $atts['size'] ) : false;
		if ( ! $src ) {
			return '<span class="' . esc_attr( $atts['fallback_class'] ) . '" aria-hidden="true"></span>';
		}
		$srcset = wp_get_attachment_image_srcset( $image_id, $atts['size'] );
		return '<img src="' . esc_url( $src[0] ) . '" width="' . (int) $src[1] . '" height="' . (int) $src[2] . '" alt="' . esc_attr( self::cover_alt( $post_id, $image_id ) ) . '" decoding="async" loading="' . ( '1' === $atts['eager'] ? 'eager' : 'lazy' ) . '"'
			. ( $srcset ? ' srcset="' . esc_attr( $srcset ) . '" sizes="' . esc_attr( $atts['sizes'] ) . '"' : '' )
			. ( 'high' === $atts['fetchpriority'] ? ' fetchpriority="high"' : '' ) . '>';
	}

	/**
	 * The card's thumbnail, or the live card's fallback figure when the
	 * article has none.
	 *
	 * @param WP_Post $post The related article.
	 */
	private function card_image( WP_Post $post ): string {
		$image_id = (int) get_post_thumbnail_id( $post );
		$src      = $image_id > 0 ? wp_get_attachment_image_src( $image_id, self::CARD_IMAGE_SIZE ) : false;
		if ( ! $src ) {
			return '<div class="tv-blog-single-img-fallback">'
				. '<svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1">'
				. '<path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 0 0 6 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 0 1 6 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 0 1 6-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0 0 18 18a8.967 8.967 0 0 0-6 2.292m0-14.25v14.25" />'
				. '</svg></div>';
		}
		$srcset = wp_get_attachment_image_srcset( $image_id, self::CARD_IMAGE_SIZE );
		$html   = '<img src="' . esc_url( $src[0] ) . '"';
		if ( \is_string( $srcset ) && '' !== $srcset ) {
			$html .= ' srcset="' . esc_attr( $srcset ) . '"';
		}
		// The linked card already names the article in its heading; the thumbnail is decorative.
		$html .= ' sizes="' . esc_attr( self::CARD_IMAGE_SIZES ) . '" loading="lazy" alt="" width="' . (int) $src[1] . '" height="' . (int) $src[2] . '" decoding="async">';
		return $html;
	}

	/**
	 * The card's date, in the page's language.
	 *
	 * @param WP_Post $post The related article.
	 */
	private function card_date( WP_Post $post ): string {
		$language = self::request_language();
		$format   = self::DATE_FORMATS[ $language ] ?? self::DEFAULT_DATE_FORMAT;
		return (string) get_the_date( $format, $post );
	}

	/**
	 * The current article's categories, in the request's language.
	 *
	 * @return list<WP_Term>
	 */
	private function current_terms(): array {
		return array_values( self::post_terms( (int) get_the_ID() ) );
	}

	/**
	 * Resolve each assigned category in the visitor's language.
	 *
	 * @param int $id Article ID.
	 * @return array<int,WP_Term> Localized terms keyed by the assigned category ID.
	 */
	private static function post_terms( int $id ): array {
		if ( $id <= 0 ) {
			return array();
		}
		$terms = get_the_terms( $id, 'category' );
		if ( ! \is_array( $terms ) ) {
			return array();
		}
		$in_language = array();
		foreach ( $terms as $term ) {
			$resolved = self::in_request_language( $term );
			if ( null !== $resolved ) {
				$in_language[ $term->term_id ] = $resolved;
			}
		}
		return $in_language;
	}

	/**
	 * A term as the request's language carries it: itself when it already is
	 * that language's, its twin when it has one, nothing when it has not.
	 *
	 * @param WP_Term $term The term the article carries.
	 */
	private static function in_request_language( WP_Term $term ): ?WP_Term {
		$language = self::request_language();
		if ( '' === $language || ! function_exists( 'pll_get_term' ) || ! function_exists( 'pll_get_term_language' ) ) {
			return $term;
		}
		if ( pll_get_term_language( $term->term_id ) === $language ) {
			return $term;
		}
		$twin = (int) pll_get_term( $term->term_id, $language );
		if ( $twin <= 0 ) {
			return null;
		}
		$twin_term = get_term( $twin, 'category' );
		return $twin_term instanceof WP_Term ? $twin_term : null;
	}

	/**
	 * The request's language, or an empty string without a language layer.
	 */
	private static function request_language(): string {
		if ( ! function_exists( 'pll_current_language' ) ) {
			return '';
		}
		$language = pll_current_language();
		return \is_string( $language ) ? $language : '';
	}
}

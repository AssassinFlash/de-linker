<?php
/**
 * Staff handoff for the customer's optional project upload.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Landing;

/** The team notice links to a review, never directly to the private file. */
final class AttachmentReview {
	private const PAGE   = 'linker-lp-attachment';
	private const ACTION = 'linker_lp_attachment';

	/**
	 * Print only the selected model and the public description of an optional file.
	 *
	 * @param array<string,string|int> $row Saved inquiry.
	 */
	public static function notice( array $row ): string {
		$html = '';
		if ( '' !== $row['attached_blueprint'] ) {
			$html = '<p><strong>' . esc_html__( 'Product selection', 'linker-commerce' ) . '</strong><br>' . esc_html( (string) $row['attached_blueprint'] ) . '</p>';
		}
		$file = InquiryUpload::metadata( (string) $row['attachment_meta'] );
		if ( null !== $file ) {
			$url   = admin_url( 'admin.php?page=' . self::PAGE . '&ref=' . rawurlencode( (string) $row['reference_code'] ) );
			$html .= '<p><strong>' . esc_html__( 'Document', 'linker-commerce' ) . '</strong><br>' . esc_html( self::label( $file ) ) . '<br><a href="' . esc_url( $url ) . '">' . esc_html__( 'Inquiry details', 'linker-commerce' ) . '</a></p>';
		}
		return $html;
	}

	/**
	 * Name and human-readable file size for the notification and review page.
	 *
	 * @param array{name:string,size:int} $file Validated upload metadata.
	 */
	private static function label( array $file ): string {
		return $file['name'] . ' (' . size_format( $file['size'], 1 ) . ')';
	}

	/**
	 * Use the native private directory unless a fixture supplies its own.
	 *
	 * @param string|null $base Parent of the private directory.
	 */
	public function __construct( private readonly ?string $base = null ) {}

	/** Staff enter from an inquiry's reference, not a public file URL. */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'download' ) );
	}

	/** This contextual page requires a specific inquiry. */
	public function menu(): void {
		$title = __( 'Project inquiry', 'linker-commerce' );
		add_submenu_page( '', $title, $title, 'manage_woocommerce', self::PAGE, array( $this, 'render' ) );
	}

	/** Show the order reference and file before allowing a separate download. */
	public function render(): void {
		self::require_staff();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only staff page. The download requires its own nonce.
		$ref = isset( $_GET['ref'] ) && is_string( $_GET['ref'] ) ? sanitize_text_field( wp_unslash( $_GET['ref'] ) ) : '';
		$row = $this->read( $ref );
		echo '<div class="wrap" id="linker-lp-attachment"><h1>' . esc_html__( 'Project inquiry', 'linker-commerce' ) . '</h1>';
		echo '<div class="card" style="overflow-wrap:anywhere"><h2>' . esc_html__( 'Inquiry details', 'linker-commerce' ) . '</h2>';
		echo '<p><strong>' . esc_html__( 'Inquiry number', 'linker-commerce' ) . '</strong><br><bdi>' . esc_html( $ref ) . '</bdi></p>';
		if ( '' !== $row['selection'] ) {
			echo '<p><strong>' . esc_html__( 'Product selection', 'linker-commerce' ) . '</strong><br>' . esc_html( $row['selection'] ) . '</p>';
		}
		if ( null !== $row['file'] ) {
			echo '<p><strong>' . esc_html__( 'Document', 'linker-commerce' ) . '</strong><br>' . esc_html( self::label( $row['file'] ) ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="ref" value="' . esc_attr( $ref ) . '">';
			echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
			wp_nonce_field( self::ACTION . '_' . $ref, '_wpnonce', false );
			echo '<p class="submit"><button type="submit" class="button button-primary button-hero" data-lp-download>' . esc_html__( 'Download', 'linker-commerce' ) . '</button></p></form>';
		} elseif ( $row['attached'] ) {
			echo '<p>' . esc_html__( 'This document is not available.', 'linker-commerce' ) . '</p>';
		} else {
			echo '<p><strong>' . esc_html__( 'Document', 'linker-commerce' ) . '</strong><br>—</p>';
		}
		echo '</div></div>';
	}

	/** Recheck the same native record at download time. */
	public function download(): void {
		self::require_staff();
		$ref = isset( $_POST['ref'] ) && is_string( $_POST['ref'] ) ? sanitize_text_field( wp_unslash( $_POST['ref'] ) ) : '';
		check_admin_referer( self::ACTION . '_' . $ref );
		$file = $this->read( $ref )['file'];
		if ( null === $file ) {
			wp_die( esc_html__( 'This document is not available.', 'linker-commerce' ), '', array( 'response' => 404 ) );
		}
		nocache_headers();
		header( 'Content-Type: application/octet-stream' );
		header( 'Content-Disposition: attachment; filename="' . $file['name'] . '"' );
		header( 'Content-Length: ' . $file['size'] );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $file['path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Staff-only local file, bounded at intake and verified above.
		exit;
	}

	/** Require the same WooCommerce capability for both entry points. */
	private static function require_staff(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Read only the fields needed by the staff page.
	 *
	 * @param string $ref LP reference printed on the receipt.
	 * @return array{selection:string,attached:bool,file:array{name:string,size:int,path:string}|null}
	 */
	private function read( string $ref ): array {
		global $wpdb;
		$row = null;
		if ( preg_match( '/\ADLK-LP-[0-9]{8}-[A-Z0-9]{4}\z/', $ref ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One private inquiry by its unique reference. Never cache file availability.
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, reference_code, attached_blueprint, attachment_meta FROM %i WHERE reference_code = %s', $wpdb->prefix . 'linker_lp_inquiries', $ref ) );
		}
		if ( ! $row instanceof \stdClass || $row->reference_code !== $ref ) {
			wp_die( esc_html__( 'This document is not available.', 'linker-commerce' ), '', array( 'response' => 404 ) );
		}
		return array(
			'selection' => (string) $row->attached_blueprint,
			'attached'  => '' !== (string) $row->attachment_meta,
			'file'      => InquiryUpload::file( (int) $row->id, (string) $row->attachment_meta, $this->base ),
		);
	}
}

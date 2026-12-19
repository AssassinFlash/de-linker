<?php
/**
 * First-party project intake for the paid-search landing pages.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Landing;

use InvalidArgumentException;
use Linker\Commerce\Cache\DynamicHtml;
use Linker\Commerce\Consent\BasicMode;
use Linker\Commerce\Contact\SessionEndpoint;
use Linker\Commerce\Inquiry\Assessment\Lock;
use Linker\Commerce\Inquiry\PublicGuard;
use Linker\Commerce\Mail\JobStore;
use Linker\Commerce\Mail\Message;
use Linker\Commerce\Mail\NativeOrigin;
use Linker\Commerce\Mail\NativeTransaction;
use Linker\Commerce\Protection\Turnstile;
use Linker\Commerce\Settings\Options;
use RuntimeException;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use ZipArchive;

/** The lead, its daily counter and its internal outbox job commit together. */
final class InquiryEndpoint {
	private const QUICK = array( 'exit_modal', 'side_card', 'concierge_popover' );

	/** Attach the public intake on WordPress REST initialization. */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		( new AttachmentReview() )->register();
	}

	/** Register the JSON and multipart submission route. */
	public function register_routes(): void {
		register_rest_route(
			'linker/v1',
			'/lp-inquiry',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'submit' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/** Handle one visitor's voluntary submission.
	 *
	 * @param WP_REST_Request $request Browser request.
	 */
	public function submit( WP_REST_Request $request ): WP_REST_Response {
		DynamicHtml::forbid( 'lp inquiry submit' );
		if ( ! SessionEndpoint::same_origin( $request ) ) {
			return self::failure( 'invalid_origin', 403 );
		}
		$input = $request->is_json_content_type() ? $request->get_json_params() : $request->get_body_params();
		try {
			$row      = self::fields( (array) $input );
			$verified = Turnstile::check( 'lp_inquiry', (array) $input );
			if ( $verified instanceof WP_Error ) {
				$code = (string) $verified->get_error_code();
				return ArrivalEndpoint::response(
					array(
						'ok'      => false,
						'code'    => $code,
						'message' => $verified->get_error_message(),
					),
					'linker_admission_proof' === $code ? 400 : 503
				);
			}
			$upload    = self::upload( $request->get_file_params() );
			$reference = InquiryReceipt::submit(
				(array) $input,
				$row,
				$upload,
				fn ( array $columns ): ?string => self::admit() ? $this->persist( $columns, $upload )['reference'] : null
			);
			if ( null === $reference ) {
				return self::failure( 'rate_limit', 429 );
			}
			return ArrivalEndpoint::response(
				array(
					'ok'        => true,
					'reference' => $reference,
					'surface'   => $row['surface'],
				),
				200
			);
		} catch ( InvalidArgumentException $error ) {
			return self::failure( 'invalid_input', 422 );
		} catch ( \Throwable $error ) {
			return self::failure( 'intake_unavailable', 503 );
		}
	}

	/** Validate before reserving capacity, opening a transaction or writing a file.
	 *
	 * @param array<string,mixed> $input Submitted fields.
	 * @return array<string,string|int> Inquiry column values.
	 * @throws InvalidArgumentException Invalid field.
	 */
	public static function fields( array $input ): array {
		$surface = $input['surface'] ?? '';
		$slot    = $input['source_slot'] ?? '';
		$email   = $input['work_email'] ?? '';
		$gdpr    = $input['gdpr'] ?? false;
		$scale   = $input['scale'] ?? '';
		$country = $input['country'] ?? '';
		$quick   = in_array( $slot, self::QUICK, true );
		if ( ! PublicGuard::allows( $input ) || ! in_array( $surface, Schema::SURFACES, true ) || ( ! $quick && ! in_array( $slot, array( 'desk_form', 'drawer_form' ), true ) )
			|| ! is_string( $email ) || strlen( $email ) > 190 || ! is_email( $email ) || ! in_array( $gdpr, array( '1', true ), true )
			|| ! in_array( $scale, array( '', '30-135kw', '135-500kw', '500kw-5mwh' ), true ) || ! in_array( $country, array( '', 'DE', 'AT', 'NL', 'BE', 'CH', 'OTHER' ), true ) ) {
			throw new InvalidArgumentException( 'invalid_input' );
		}
		$name = $input['name_company'] ?? '';
		if ( ! is_string( $name ) ) {
			throw new InvalidArgumentException( 'invalid_input' );
		}
		$name = sanitize_text_field( $name );
		if ( '' === $name && $quick ) {
			$name = explode( '@', $email, 2 )[0] . ' [Quick Popup Intake]';
		}
		$notes     = $input['notes'] ?? '';
		$blueprint = $input['attached_blueprint'] ?? '';
		if ( '' === $name || mb_strlen( $name ) > 190 || ! is_string( $notes ) || strlen( $notes ) > 65535 || ! is_string( $blueprint ) || mb_strlen( $blueprint ) > 500 ) {
			throw new InvalidArgumentException( 'invalid_input' );
		}
		$analytics = BasicMode::statistics_allowed();
		return array(
			'created_at_gmt'      => gmdate( 'Y-m-d H:i:s' ),
			'surface'             => $surface,
			'source_slot'         => $slot,
			'scale'               => $scale,
			'country'             => $country,
			'name_company'        => $name,
			'work_email'          => $email,
			'notes'               => sanitize_textarea_field( $notes ),
			'attached_blueprint'  => sanitize_text_field( $blueprint ),
			'attachment_meta'     => '',
			'landing_path'        => SolutionLandingPage::PATHS[ $surface ],
			'analytics_consented' => (int) $analytics,
			'ads_consented'       => (int) BasicMode::ads_attribution_allowed(),
		) + Schema::attribution( $input );
	}

	/** A shared office keeps 30 verified submissions per rolling hour under an expiring digest. */
	private static function admit(): bool {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Use only the direct peer as HMAC input; never record or print it.
		$peer = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ? wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '';
		if ( '' === $peer ) {
			return false;
		}
		$key     = 'linker_lp_' . hash_hmac( 'sha256', $peer, wp_salt( 'nonce' ) );
		$allowed = false;
		Lock::run(
			$key,
			static function () use ( $key, &$allowed ): void {
				$now     = time();
				$history = get_transient( $key );
				$recent  = is_array( $history ) ? array_values( array_filter( $history, static fn( $at ): bool => is_int( $at ) && $at > $now - HOUR_IN_SECONDS ) ) : array();
				if ( count( $recent ) < 30 ) {
					$recent[] = $now;
					$allowed  = set_transient( $key, $recent, HOUR_IN_SECONDS );
				}
			},
			1
		);
		return $allowed;
	}

	/** Validate exactly one PHP upload, before writing visitor data anywhere.
	 *
	 * @param array<string,mixed> $files Uploaded files from WP_REST_Request.
	 * @return array{name:string,size:int,tmp:string}|null Validated local upload.
	 * @throws InvalidArgumentException Invalid file, shape, upload, length or format.
	 */
	private static function upload( array $files ): ?array {
		if ( array() === $files || ( array( 'attachment' ) === array_keys( $files ) && UPLOAD_ERR_NO_FILE === ( $files['attachment']['error'] ?? null ) ) ) {
			return null;
		}
		$file = $files['attachment'] ?? null;
		if ( 1 !== count( $files ) || ! is_array( $file ) || UPLOAD_ERR_OK !== ( $file['error'] ?? null ) || ! is_string( $file['name'] ?? null ) || ! is_string( $file['tmp_name'] ?? null ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			throw new InvalidArgumentException( 'invalid_attachment' );
		}
		$name = sanitize_file_name( wp_basename( $file['name'] ) );
		$size = filesize( $file['tmp_name'] );
		if ( ! is_int( $size ) || $size < 1 || $size > 10 * 1024 * 1024 || preg_match( '/\.(?:php\d*|phtml|phar|html?|svg|js|exe)(?:\.|$)/i', $file['name'] ) || ! self::matches_file( $name, $file['tmp_name'] ) ) {
			throw new InvalidArgumentException( 'invalid_attachment' );
		}
		return array(
			'name' => $name,
			'size' => $size,
			'tmp'  => $file['tmp_name'],
		);
	}

	/** Verify the extension against the actual file, including shared container formats.
	 *
	 * @param string $name Sanitized visitor file name.
	 * @param string $path Local file.
	 */
	public static function matches_file( string $name, string $path ): bool {
		$extension = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		$mime      = ( new \finfo( FILEINFO_MIME_TYPE ) )->file( $path );
		switch ( $extension ) {
			case 'pdf':
				return 'application/pdf' === $mime;
			case 'jpg':
			case 'jpeg':
			case 'png':
				return ( 'png' === $extension ? 'image/png' : 'image/jpeg' ) === $mime && false !== wp_getimagesize( $path );
			case 'xlsx':
				if ( ! in_array( $mime, array( 'application/zip', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' ), true ) || ! class_exists( ZipArchive::class ) ) {
					return false;
				}
				$zip = new ZipArchive();
				if ( true !== $zip->open( $path, ZipArchive::RDONLY ) ) {
					return false;
				}
				$content = $zip->getFromName( '[Content_Types].xml', 65536 );
				$is_xlsx = is_string( $content ) && str_contains( $content, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml' ) && false !== $zip->locateName( 'xl/workbook.xml' );
				$zip->close();
				return $is_xlsx;
			case 'xls':
				if ( 'application/vnd.ms-excel' === $mime ) {
					return true;
				}
				if ( ! in_array( $mime, array( 'application/x-ole-storage', 'application/CDFV2', 'application/x-cdf' ), true ) ) {
					return false;
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file is bounded to 10 MiB before inspection.
				$ole = (string) file_get_contents( $path );
				return str_starts_with( $ole, "\xd0\xcf\x11\xe0\xa1\xb1\x1a\xe1" ) && ( str_contains( $ole, "W\0o\0r\0k\0b\0o\0o\0k\0\0\0" ) || str_contains( $ole, "B\0o\0o\0k\0\0\0" ) );
			case 'dwg':
			case 'dxf':
			case 'csv':
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Inspect a local bounded header; never trust the browser's MIME declaration.
				$head = (string) file_get_contents( $path, false, null, 0, 8192 );
				if ( 'dwg' === $extension ) {
					return in_array( $mime, array( 'image/vnd.dwg', 'image/x-dwg', 'application/acad', 'application/octet-stream' ), true ) && 1 === preg_match( '/\AAC10[0-9]{2}/', $head );
				}
				if ( 'dxf' === $extension ) {
					return in_array( $mime, array( 'image/vnd.dxf', 'image/x-dxf', 'application/dxf', 'application/octet-stream', 'text/plain' ), true ) && ( str_starts_with( $head, "AutoCAD Binary DXF\r\n\x1a\0" ) || 1 === preg_match( '/(?:\A|\n)\s*0\s*\r?\nSECTION\s*\r?\n/i', $head ) );
				}
				return in_array( $mime, array( 'text/csv', 'text/plain', 'application/csv' ), true ) && ! str_contains( $head, "\0" ) && 0 === preg_match( '/<\?(?:php|=)|<\/?(?:html|script|svg)\b/i', $head ) && 1 === preg_match( '/[,;\t\r\n]/', $head );
		}
		return false;
	}

	/** Persist a verified form and either enqueue its mail or inspect it inside the CLI rollback.
	 *
	 * @param array<string,string|int>                    $row     Validated fields.
	 * @param array{name:string,size:int,tmp:string}|null $upload  Optional attachment.
	 * @param callable(Message):void|null                 $inspect CLI mail inspection in place of enqueueing.
	 * @return array{reference:string,id:int} Stored inquiry identity.
	 * @throws \Throwable Native transaction or attachment persistence failure.
	 */
	public function persist( array $row, ?array $upload, ?callable $inspect = null ): array {
		global $wpdb;
		$table    = $wpdb->prefix . 'linker_lp_inquiries';
		$storage  = InquiryUpload::storage();
		$relative = '';
		$id       = 0;
		try {
			$result = NativeTransaction::run(
				static function () use ( $wpdb, $table, $row, $storage, $upload, &$relative, &$id, $inspect ): array {
					for ( $attempt = 0; $attempt < 3; ++$attempt ) {
						$row['reference_code'] = 'DLK-LP-' . str_replace( '-', '', Schema::day() ) . '-' . strtoupper( wp_generate_password( 4, false ) );
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Independent first-party record; unique reference is enforced by InnoDB.
						if ( false !== $wpdb->insert( $table, $row ) ) {
							$id = (int) $wpdb->insert_id;
							break;
						}
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Retry only the collision on this randomly generated reference.
						if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE reference_code = %s', $table, $row['reference_code'] ) ) ) {
							break;
						}
					}
					if ( $id < 1 ) {
						throw new RuntimeException( 'inquiry_write_failed' );
					}
					if ( null !== $upload ) {
						$relative               = $storage->store_upload( $id, $upload['tmp'] );
						$row['attachment_meta'] = (string) wp_json_encode(
							array(
								'name' => $upload['name'],
								'size' => $upload['size'],
								'path' => $storage->path( $relative ),
							),
							JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
						);
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Update the same uncommitted inquiry with its private file metadata.
						if ( 1 !== $wpdb->update( $table, array( 'attachment_meta' => $row['attachment_meta'] ), array( 'id' => $id ) ) ) {
							throw new RuntimeException( 'attachment_write_failed' );
						}
					}
					if ( ! Schema::increment( 'inquiries', (string) $row['surface'], Schema::click_kind( $row ), false ) ) {
						throw new RuntimeException( 'inquiry_counter_failed' );
					}
					// The native store verifies the job and scheduled consumer in this
					// transaction. Only that consumer starts LP delivery.
					$mail = self::notification( $row, $id );
					if ( null !== $inspect ) {
						$inspect( $mail );
					} elseif ( ( new JobStore() )->create( $mail ) < 1 ) {
						throw new RuntimeException( 'inquiry_mail_queue_failed' );
					}
					return array(
						'reference' => $row['reference_code'],
						'id'        => $id,
					);
				}
			);
			/**
			 * A committed landing intake enters the customer entity association ledger.
			 *
			 * @since 0.2.0
			 */
			try {
				/** A committed intake is enriched outside the receipt transaction.
				 *
				 * @since 0.2.0
				 */
				do_action(
					'linker_commerce_landing_inquiry_persisted',
					$result['id'],
					$row + array( 'user_id' => get_current_user_id() )
				);
			} catch ( \Throwable $error ) {
				if ( function_exists( 'wc_get_logger' ) ) {
					wc_get_logger()->error( 'Customer-domain enrichment was queued after the landing intake, but the queue failed: ' . $error->getMessage(), array( 'source' => 'linker-customer-domain' ) );
				}
			}
			return $result;
		} catch ( \Throwable $error ) {
			if ( '' !== $relative ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Delete only a confirmed orphan after rollback; retain the file if commit status is unknown.
				$retained = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id = %d', $table, $id ) );
				if ( null === $retained && '' === $wpdb->last_error ) {
					$storage->delete( $relative );
				}
			}
			throw $error;
		}
	}

	/** Build the internal notification from the same fields stored in the transaction.
	 *
	 * @param array<string,string|int> $row Stored inquiry and its reference.
	 * @param int                      $id  Server-generated LP inquiry ID.
	 */
	private static function notification( array $row, int $id ): Message {
		$options = new Options();
		$sender  = $options->notify_sender();
		$headers = array( 'Content-Type: text/html; charset=UTF-8', 'From: ' . $sender->name . ' <' . $sender->email . '>', 'Reply-To: ' . $row['work_email'] );
		foreach ( $options->notify_bcc() as $bcc ) {
			$headers[] = 'Bcc: ' . $bcc;
		}
		$attribution = array_merge( Schema::TAGS, array( 'analytics_consented', 'ads_consented' ) );
		$overview    = array( 'reference_code', 'created_at_gmt', 'surface', 'landing_path', 'source_slot', 'scale', 'country', 'name_company', 'work_email', 'notes' );
		$body        = '';
		foreach ( array(
			'Project inquiry' => $overview,
			'[First-Party Google Ads & Campaign Attribution]' => $attribution,
		) as $heading => $keys ) {
			$body .= '<h2>' . esc_html( $heading ) . '</h2><table>';
			foreach ( $keys as $key ) {
				$body .= '<tr><th scope="row">' . esc_html( $key ) . '</th><td>' . nl2br( esc_html( (string) $row[ $key ] ) ) . '</td></tr>';
			}
			$body .= '</table>';
		}
		$body .= AttachmentReview::notice( $row );
		// A queued native notification needs a signed producer. Bind its internal
		// recipients, complete body and saved record to the ordinary mail budget.
		return NativeOrigin::seal(
			new Message(
				array( $options->notify_to() ),
				sprintf( '[Track A B2B LP · %s] %s — %s (%s) — %s', strtoupper( (string) $row['surface'] ), $row['reference_code'], $row['scale'], $row['country'], $row['name_company'] ),
				$body,
				Message::mark_internal( $headers ),
				array(),
				false,
				Message::STANDARD,
				array(
					'kind'      => 'transaction',
					'producer'  => 'linker_lp_team_notice',
					'record'    => $id,
					'reference' => $row['reference_code'],
				)
			)
		);
	}

	/** The client shows a localized explanation for this stable error code.
	 *
	 * @param string $code   Public classification.
	 * @param int    $status HTTP status.
	 */
	private static function failure( string $code, int $status ): WP_REST_Response {
		$message = match ( $code ) {
			'invalid_input'  => 'Please check the form fields and attachment.',
			'rate_limit'     => 'Please try again later.',
			'invalid_origin' => 'Invalid origin.',
			default          => 'Project intake is temporarily unavailable.',
		};
		return ArrivalEndpoint::response(
			array(
				'ok'      => false,
				'code'    => $code,
				'message' => $message,
			),
			$status
		);
	}
}

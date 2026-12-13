<?php
/**
 * Render native registration mail from the original registered identity.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Registration;

use Linker\Commerce\Settings\Options;
use Linker\Commerce\Mail\ConnectionFence;
use Linker\Commerce\Mail\Message;
use Linker\Commerce\Mail\Producer;
use Linker\Commerce\Mail\NativeOrigin;
use Linker\Commerce\Protection\Identity;
use Linker\Commerce\Protection\RegistrationSlots;
use WC_Email;
use WP_Error;
use WP_User;

/**
 * Arbitrary settings/filters are captured once; customer prose is never replaced.
 */
final class RegistrationMessage {
	public const META        = '_linker_registration_notices';
	public const OWNER       = '_linker_registration_notice_owner';
	public const POLICY      = \Linker\Commerce\Mail\EmailPolicy::REGISTRATION;
	private const ACK_POLICY = 'registration-native-ack-v1';

	/**
	 * Store just the original registration fields on the new native account.
	 *
	 * @param WP_User              $user Created account.
	 * @param array<string,string> $values Validated business fields.
	 * @param string               $locale Original language.
	 * @param string               $operation Native registration identifier.
	 * @param string               $slot Native account marker.
	 * @return array<string,mixed> Pending notices for the two native producers.
	 */
	public static function pending( WP_User $user, array $values, string $locale, string $operation, string $slot ): array {
		$original = array(
			'ID'              => $user->ID,
			'user_email'      => $user->user_email,
			'user_login'      => $user->user_login,
			'display_name'    => $user->display_name,
			'user_registered' => $user->user_registered,
		);
		$plans    = array();
		foreach ( array( 'team', 'received' ) as $kind ) {
			$plan            = array(
				'state'       => 'pending',
				'reservation' => '',
				'binding'     => array(
					'policy'    => self::POLICY,
					'operation' => $operation,
					'owner'     => Identity::recipient( $user->user_email ),
					'kind'      => $kind,
					'account'   => $user->ID,
					'slot'      => $slot,
					'stage'     => 'bound',
				),
				'source'      => array(
					'user'   => $original,
					'values' => 'team' === $kind ? $values : array(),
					'locale' => $locale,
				),
			);
			$plan['witness'] = self::signature( $plan );
			$plans[ $kind ]  = $plan;
		}
		return $plans;
	}

	/**
	 * Render from the stored original account, even if its address has since changed.
	 *
	 * @param array<string,mixed>           $pending Authenticated pending source.
	 * @param RegistrationTemplate&WC_Email $producer Configured native email.
	 * @return array<string,mixed>|WP_Error Rendered, identity-bound mail plan.
	 */
	public static function render( array $pending, RegistrationTemplate&WC_Email $producer ): array|WP_Error {
		if ( ! self::valid( $pending ) || 'bound' !== $pending['binding']['stage']
			|| ! isset( $pending['source'] ) || $pending['binding']['kind'] !== $producer->registration_kind() ) {
			return self::problem();
		}
		$binding = $pending['binding'];
		$source  = $pending['source'];
		$plan    = self::prepare( $producer, new WP_User( (object) $source['user'] ), $source['values'], $source['locale'], $binding['operation'] );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		if ( $plan['binding']['kind'] !== $binding['kind'] || $plan['binding']['owner'] !== $binding['owner'] ) {
			return self::problem();
		}
		$plan['binding'] = $binding;
		$plan['witness'] = self::signature( $plan );
		return $plan;
	}

	/**
	 * Capture the actual configured native notification without user/VIES/mail writes.
	 *
	 * @param  RegistrationTemplate&WC_Email $email  Native producer.
	 * @param  WP_User                       $user   Password-free prospective user.
	 * @param  array<string,string>          $values Native business values.
	 * @param  string                        $locale Native customer locale.
	 * @param string                        $operation Native admitted operation UUID.
	 * @return array<string,mixed>|WP_Error Frozen native message and complete JSON bound.
	 */
	public static function prepare( RegistrationTemplate&WC_Email $email, WP_User $user, array $values, string $locale, string $operation ): array|WP_Error {
		if ( ! wp_is_uuid( $operation, 4 ) ) {
			return self::problem(); }
		$binding = array(
			'policy'    => self::POLICY,
			'operation' => $operation,
			'owner'     => Identity::recipient( $user->user_email ),
			'kind'      => $email->registration_kind(),
			'account'   => 0,
			'slot'      => '',
			'stage'     => 'prepared',
		);
		if ( ! $email->is_enabled() ) {
			return self::bounded_source(
				array(
					'state'   => 'skipped',
					'reason'  => 'disabled',
					'binding' => $binding,
				),
				0
			);
		}
		$nonce   = bin2hex( random_bytes( 32 ) );
		$tokens  = array(
			'account_url' => 'https://registration.invalid/' . $nonce,
			'vat'         => 'linker_registration_vat_' . $nonce,
		);
		$message = Producer::critical(
			static fn (): ?Message => $email->registration_preview( $user, $values, $locale, $tokens )
		);
		if ( ! $message instanceof Message || array() === $message->to || ! NativeOrigin::valid( $message ) ) {
			return self::problem();
		}
		$plan                       = array(
			'state'       => 'pending',
			'message'     => $message->to_array(),
			'parts'       => array( array( 'text' => $message->body ) ),
			'account_url' => AccountReviewLink::url(),
			'vat_labels'  => array(),
		);
		$plan['binding']            = $binding;
		$plan['reservation']        = '';
		$plan['attachments_sha256'] = array();
		foreach ( $message->attachments as $path ) {
			$digest = is_file( $path ) ? hash_file( 'sha256', $path ) : false;
			if ( ! is_string( $digest ) ) {
				return self::problem(); }
			$plan['attachments_sha256'][] = $digest;
		}
		$plan['message']['origin'] = array(
			'kind'        => 'transaction',
			'producer'    => $email->id,
			'policy'      => self::POLICY,
			'operation'   => $operation,
			'purpose'     => $plan['binding']['kind'],
			'account'     => 0,
			'reservation' => str_repeat( 'f', 64 ),
			'seal'        => str_repeat( 'f', 64 ),
		);
		if ( 'team' === $binding['kind'] ) {
			$plan = RegistrationLayout::freeze_team( $plan, $tokens );
			if ( null === $plan ) {
				return self::problem();
			}
		}
		// The only future URL variation is a positive native PHP integer: at most
		// strlen(PHP_INT_MAX) decimal digits. VAT is one of these frozen labels.
		$maximum  = 0;
		$statuses = array_keys( $plan['vat_labels'] );
		foreach ( array() === $statuses ? array( '' ) : $statuses as $status ) {
			$built = RegistrationLayout::build( $plan, PHP_INT_MAX, (string) $status );
			if ( null === $built ) {
				return self::problem();
			}
			$encoded = wp_json_encode( $built->to_array() );
			if ( ! is_string( $encoded ) ) {
				return self::problem();
			}
			$maximum = max( $maximum, strlen( $encoded ) );
		}
		// The bounded native pending source stores one body copy, not a second queue.
		$plan['message']['body'] = '';
		return self::bounded_source( $plan, $maximum );
	}

	/** Complete pending source shape, including MAC, bound identity and reservation.
	 *
	 * @param array<string,mixed> $plan Authenticated native preview or disabled notice.
	 * @param int                 $message_maximum Complete final Message bound, zero when no message exists.
	 * @return array<string,mixed>|WP_Error Complete native source bound.
	 */
	private static function bounded_source( array $plan, int $message_maximum ): array|WP_Error {
		// PHP's positive account ID has at most strlen(PHP_INT_MAX) digits;
		// SHA256/MAC/slot/reservation fields have exactly 64 ASCII bytes.
		// Prepared/reserved are the longest stage values (eight ASCII bytes).
		$plan['reservation']        = str_repeat( 'f', 64 );
		$plan['binding']['account'] = PHP_INT_MAX;
		$plan['binding']['slot']    = str_repeat( 'f', 64 );
		$plan['binding']['stage']   = 'reserved';
		$plan['witness']            = str_repeat( 'f', 64 );
		$plan['max_bytes']          = PHP_INT_MAX;
		$source                     = wp_json_encode( $plan );
		if ( ! is_string( $source ) ) {
			return self::problem(); }
		// A final native ACK retains no body, but includes its exact job and full Message hash.
		$ack                        = array(
			'state'          => 'accepted',
			'job'            => PHP_INT_MAX,
			'message_sha256' => str_repeat( 'f', 64 ),
			'witness'        => str_repeat( 'f', 64 ),
		);
		$plan['max_bytes']          = max( $message_maximum, strlen( $source ), strlen( (string) wp_json_encode( $ack ) ) );
		$plan['reservation']        = '';
		$plan['binding']['account'] = 0;
		$plan['binding']['slot']    = '';
		$plan['binding']['stage']   = 'prepared';
		$plan['witness']            = self::signature( $plan );
		return $plan;
	}

	/**
	 * Materialize only the two typed template fields; no re-render or global replace.
	 *
	 * @param array<string,mixed> $plan Frozen native producer.
	 * @param int                 $id   Existing native user ID.
	 * @param string              $vat  Native verdict.
	 */
	public static function complete( array $plan, int $id, string $vat ): ?Message {
		if ( ! self::owned( $plan, $id ) ) {
			return null; }
		$message = RegistrationLayout::build( $plan, $id, $vat );
		if ( null === $message ) {
			return null; }
		$message = NativeOrigin::seal( $message );
		return strlen( (string) wp_json_encode( $message->to_array() ) ) <= (int) $plan['max_bytes'] ? $message : null;
	}

	/**
	 * Cache-free native readback; a rolled-back callback cannot leave false success.
	 *
	 * @param  int $id Native user.
	 * @return array<string,mixed>|null Native durable notice states.
	 * @throws \RuntimeException A failed native read is never absence.
	 */
	public static function read( int $id ): ?array {
		return ConnectionFence::run( static fn (): ?array => self::read_owned( $id ) );
	}

	/** A failed or malformed native source is never an absent record.
	 *
	 * @param int $id Native owner.
	 * @return array<string,mixed>|null Exact native source.
	 * @throws \RuntimeException Failed or malformed private source cannot mean absence.
	 */
	private static function read_owned( int $id ): ?array {
		wp_cache_delete( $id, 'user_meta' );
		$state = get_user_meta( $id, self::META, true );
		global $wpdb;
		if ( '' !== $wpdb->last_error ) {
			throw new \RuntimeException( 'registration_notice_read_failed' );
		}
		if ( is_array( $state ) && self::source_shape( $state, $id ) ) {
			return $state; }
		if ( '' !== $state || metadata_exists( 'user', $id, self::META ) ) {
			throw new \RuntimeException( 'registration_notice_source_invalid' );
		}
		return null;
	}

	/** Exactly two bounded native notice kinds, with known terminal and accepted shapes.
	 *
	 * @param array<string,mixed> $state Native metadata, possibly corrupt.
	 * @param int                 $id Actual account authenticated by each terminal ACK.
	 */
	private static function source_shape( array $state, int $id ): bool {
		if ( count( $state ) !== 2 || array() !== array_diff( array( 'team', 'received' ), array_keys( $state ) ) ) {
			return false;
		}
		$jobs = array();
		foreach ( $state as $kind => $plan ) {
			if ( ! is_array( $plan ) ) {
				return false;
			}
			$status = $plan['state'] ?? '';
			if ( 'pending' === $status || ( 'skipped' === $status && isset( $plan['reservation'] ) ) ) {
				continue; // Authentication of the full frozen plan precedes every side effect.
			}
			if ( ! self::acknowledged( $plan, $id, $kind ) ) {
				return false;
			}
			if ( 'accepted' === $status ) {
				if ( in_array( $plan['job'], $jobs, true ) ) {
					return false;
				}
				$jobs[] = $plan['job'];
			}
		}
		return true;
	}

	/** Authenticate the complete frozen plan before any optional quota side effect.
	 *
	 * @param array<string,mixed> $plan Private typed native plan.
	 * @param int                 $id Actual created native owner.
	 */
	public static function owned( array $plan, int $id ): bool {
		clean_user_cache( $id );
		if ( ! self::valid( $plan ) || 'bound' !== $plan['binding']['stage'] || $plan['binding']['account'] !== $id || ! get_userdata( $id ) ) {
			return false; }
		wp_cache_delete( $id, 'user_meta' );
		if ( get_user_meta( $id, RegistrationSlots::META, true ) !== $plan['binding']['slot'] || get_user_meta( $id, self::OWNER, true ) !== $plan['binding']['owner'] ) {
			return false; }
		$stored = self::read( $id );
		if ( ! is_array( $stored ) || ( $stored[ $plan['binding']['kind'] ] ?? null ) !== $plan ) {
			return false; }
		$attachments = $plan['message']['attachments'] ?? array();
		foreach ( $attachments as $index => $path ) {
			if ( ! is_string( $path ) || ! is_file( $path ) || hash_file( 'sha256', $path ) !== ( $plan['attachments_sha256'][ $index ] ?? null ) ) {
				return false; }
		}
		return true;
	}

	/**
	 * Attach a mail slot once the registered customer's notice is ready for delivery.
	 *
	 * @param array<string,mixed> $plan Stored notice.
	 * @param int                 $id Registered account.
	 * @param string              $reservation Native mail reservation.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function reserve_delivery( array $plan, int $id, string $reservation ): array|WP_Error {
		if ( ! self::owned( $plan, $id ) || '' !== $plan['reservation'] || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $reservation ) ) {
			return self::problem();
		}
		$plan['reservation'] = $reservation;
		$plan['witness']     = self::signature( $plan );
		return $plan;
	}

	/** An explicit native policy skip keeps a verifiable owner until its scope cancellation ACK.
	 *
	 * @param array<string,mixed> $plan Verified bound pending plan.
	 * @param string              $reason Native fixed skip reason.
	 * @return array<string,mixed>|WP_Error Authenticated bounded cancellation source.
	 */
	public static function skipped( array $plan, string $reason ): array|WP_Error {
		if ( ! self::valid( $plan ) || 'bound' !== $plan['binding']['stage'] || ! in_array( $reason, array( 'disabled', 'daily_cap', 'target_cap' ), true ) ) {
			return self::problem(); }
		$next            = array(
			'state'       => 'skipped',
			'reason'      => $reason,
			'reservation' => $plan['reservation'],
			'binding'     => $plan['binding'],
			'max_bytes'   => $plan['max_bytes'],
		);
		$next['witness'] = self::signature( $next );
		return strlen( (string) wp_json_encode( $next ) ) <= $plan['max_bytes'] ? $next : self::problem();
	}

	/** A real native handoff binds its exact immutable job, never a delivery claim.
	 *
	 * @param array<string,mixed> $plan Current authenticated native source.
	 * @param int                 $id Actual account.
	 * @param int                 $job Actual durably read-back job.
	 * @param Message             $message Exact native Message.
	 * @return array<string,mixed> Bounded authenticated source acknowledgement.
	 * @throws \RuntimeException An unverified handoff cannot mint an ACK.
	 */
	public static function accepted( array $plan, int $id, int $job, Message $message ): array {
		$kind = $plan['binding']['kind'] ?? '';
		if ( ! self::owned( $plan, $id ) || $job < 1 || ! NativeOrigin::valid( $message ) || ( $message->origin['account'] ?? null ) !== $id || ( $message->origin['purpose'] ?? '' ) !== $kind ) {
			throw new \RuntimeException( 'registration_notice_handoff_invalid' );
		}
		$stored = ( new \Linker\Commerce\Mail\JobStore() )->load( $job );
		if ( null === $stored || $stored['message']->to_array() !== $message->to_array() || (int) get_post_meta( $job, '_linker_registration_user', true ) !== $id ) {
			throw new \RuntimeException( 'registration_notice_native_handoff_unconfirmed' );
		}

		$ack            = array(
			'state'          => 'accepted',
			'job'            => $job,
			'message_sha256' => hash( 'sha256', (string) wp_json_encode( $message->to_array() ) ),
		);
		$ack['witness'] = self::ack_signature( $ack, $id, $kind );
		if ( strlen( (string) wp_json_encode( $ack ) ) > $plan['max_bytes'] ) {
			throw new \RuntimeException( 'registration_notice_ack_bound_failed' );
		}
		return $ack;
	}

	/** A terminal acknowledgement has no customer content and cannot be forged from a status string.
	 *
	 * @param array<string,mixed> $plan Verified original source or native ACK.
	 * @param int                 $id Actual account.
	 * @param string              $kind One native purpose.
	 * @param string              $state Explicit erased or completed policy skip.
	 * @return array<string,mixed> Authenticated terminal state.
	 * @throws \RuntimeException Unknown source cannot become a successful terminal state.
	 */
	public static function terminal( array $plan, int $id, string $kind, string $state ): array {
		$native = ( $plan['binding']['kind'] ?? '' ) === $kind && self::owned( $plan, $id );
		if ( ! in_array( $state, array( 'erased', 'skipped' ), true ) || ( ! $native && ! self::acknowledged( $plan, $id, $kind ) ) || ( 'skipped' === $state && ( ! $native || 'skipped' !== $plan['state'] ) ) ) {
			throw new \RuntimeException( 'registration_notice_terminal_invalid' );
		}
		$ack = array( 'state' => $state );
		if ( 'skipped' === $state ) {
			$ack['reason'] = $plan['reason'];
		}
		$ack['witness'] = self::ack_signature( $ack, $id, $kind );
		return $ack;
	}

	/** Authenticate a complete, purpose-specific native ACK without retaining email or body.
	 *
	 * @param array<string,mixed> $ack Native accepted or terminal state.
	 * @param int                 $id Actual owner.
	 * @param string              $kind Exact source purpose.
	 */
	public static function acknowledged( array $ack, int $id, string $kind ): bool {
		if ( $id < 1 || ! in_array( $kind, array( 'team', 'received' ), true ) || ! is_string( $ack['witness'] ?? null ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $ack['witness'] ) ) {
			return false;
		}
		$status = $ack['state'] ?? '';
		if ( 'accepted' === $status ) {
			$valid = count( $ack ) === 4 && is_int( $ack['job'] ?? null ) && $ack['job'] > 0 && is_string( $ack['message_sha256'] ?? null ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $ack['message_sha256'] );
		} elseif ( 'skipped' === $status ) {
			$valid = count( $ack ) === 3 && in_array( $ack['reason'] ?? '', array( 'disabled', 'daily_cap', 'target_cap' ), true );
		} else {
			$valid = 'erased' === $status && count( $ack ) === 2;
		}
		return $valid && hash_equals( self::ack_signature( $ack, $id, $kind ), $ack['witness'] );
	}

	/** Version/account/purpose domain separation survives original email deletion.
	 *
	 * @param array<string,mixed> $ack Native ACK without secret data.
	 * @param int                 $id Actual owner.
	 * @param string              $kind Exact purpose.
	 */
	private static function ack_signature( array $ack, int $id, string $kind ): string {
		unset( $ack['witness'] );
		return hash_hmac( 'sha256', self::ACK_POLICY . '|' . $id . '|' . $kind . '|' . (string) wp_json_encode( $ack ), wp_salt( 'auth' ) );
	}

	/** Authenticated typed plan, never a browser-origin/category permission.
	 *
	 * @param array<string,mixed> $plan Frozen source.
	 */
	private static function valid( array $plan ): bool {
		$binding = $plan['binding'] ?? null;
		return is_array( $binding ) && ( $binding['policy'] ?? '' ) === self::POLICY && in_array( $binding['kind'] ?? '', array( 'team', 'received' ), true ) && is_string( $plan['witness'] ?? null ) && strlen( $plan['witness'] ) === 64 && hash_equals( self::signature( $plan ), $plan['witness'] );
	}

	/** Purpose/version domain separation; the salt and password never enter storage.
	 *
	 * @param array<string,mixed> $plan Frozen source without caller-owned secrets.
	 */
	private static function signature( array $plan ): string {
		unset( $plan['witness'] );
		$json = wp_json_encode( $plan );
		return is_string( $json ) ? hash_hmac( 'sha256', self::POLICY . '|' . $json, wp_salt( 'auth' ) ) : '';
	}

	/**
	 * A template override that cannot preserve typed holes cannot be pre-reserved.
	 */
	private static function problem(): WP_Error {
		/* translators: %s: public team email address. */
		return new WP_Error( 'linker_registration_capacity', sprintf( __( 'Registration is currently unavailable. Your account has not been created. Please try again later or email %s.', 'linker-commerce' ), ( new Options() )->team_mailbox() ) );
	}
}

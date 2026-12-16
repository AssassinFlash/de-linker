<?php
/**
 * The last calendar date printed on one quotation and its exclusive cutoff.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Quotation;

use DateTimeImmutable;
use DateTimeZone;
use Linker\Commerce\Vocabulary\LocaleFormat;
use WC_Order;

/** Keep the issued calendar day intact across timezone or policy changes. */
final class Validity {
	/**
	 * Bind the printed date to its cutoff.
	 *
	 * @param DateTimeImmutable $day Calendar date represented in UTC for display.
	 * @param int               $cutoff First instant after the last valid day.
	 */
	private function __construct( private readonly DateTimeImmutable $day, private readonly int $cutoff ) {}

	/**
	 * Freeze the date and cutoff on issuance.
	 *
	 * @param DateTimeImmutable $issued The same local instant used to render the PDF.
	 * @return array{valid_until:string,expires_at:int}
	 */
	public static function capture( DateTimeImmutable $issued ): array {
		$last = Document::valid_until( $issued );
		return array(
			'valid_until' => $last->format( 'Y-m-d' ),
			'expires_at'  => $last->modify( '+1 day' )->setTime( 0, 0 )->getTimestamp(),
		);
	}

	/**
	 * Read the period bound to the issued revision.
	 *
	 * @param WC_Order $order Inquiry whose signed terms belong to the current PDF.
	 */
	public static function read( WC_Order $order ): ?self {
		return self::from_terms( IssuedTerms::read( $order ) ?? array() );
	}

	/**
	 * Missing or inconsistent fields leave the PDF as the authority.
	 *
	 * @param array<string,mixed> $terms Already bound to a single issued document.
	 */
	public static function from_terms( array $terms ): ?self {
		$value  = $terms['valid_until'] ?? null;
		$cutoff = $terms['expires_at'] ?? null;
		if ( ! is_string( $value ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $value )
			|| ! is_int( $cutoff ) || $cutoff <= (int) ( $terms['issued'] ?? 0 ) ) {
			return null;
		}
		$day = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, new DateTimeZone( 'UTC' ) );
		if ( ! $day || $value !== $day->format( 'Y-m-d' ) ) {
			return null;
		}
		// The stored cutoff must be the next local midnight in a real UTC offset.
		$offset = $day->modify( '+1 day' )->getTimestamp() - $cutoff;
		return $offset >= -43200 && $offset <= 50400 && 0 === $offset % 900 ? new self( $day, $cutoff ) : null;
	}

	/**
	 * The last valid date includes the full day.
	 *
	 * @param int|null $now Unix timestamp at read time.
	 */
	public function expired( ?int $now = null ): bool {
		return ( $now ?? time() ) >= $this->cutoff;
	}

	/** Localize the calendar date without shifting it to a different day. */
	public function date(): string {
		$date = wp_date( LocaleFormat::date_format(), $this->day->getTimestamp(), $this->day->getTimezone() );
		return false === $date ? $this->day->format( 'Y-m-d' ) : $date;
	}

	/**
	 * Summarize the period without extending or inferring old terms.
	 *
	 * @param WC_Order $order Inquiry associated with a quotation.
	 */
	public static function label( WC_Order $order ): string {
		$validity = self::read( $order );
		if ( ! $validity ) {
			return __( 'Check the PDF for the validity period.', 'linker-commerce' );
		}
		if ( $validity->expired() ) {
			/* translators: %s: last valid date printed on the quotation. */
			return sprintf( __( 'Quotation expired · Valid until %s', 'linker-commerce' ), $validity->date() );
		}
		/* translators: %s: last valid date printed on the quotation. */
		return sprintf( __( 'Valid until %s', 'linker-commerce' ), $validity->date() );
	}
}

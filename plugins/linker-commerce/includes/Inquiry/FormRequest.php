<?php
/**
 * Bind the form and its submission to one reviewed project revision.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Inquiry;

use Linker\Commerce\Planning\InquiryTransfer;

/** Bind the form and its submission to one reviewed project revision. */
final class FormRequest {

	public const NONCE  = 'linker_inquiry_nonce';
	public const ACTION = 'linker_inquiry';

	/** Bind preliminary forms to the reviewed revision. Older handlers reject this nonce.
	 *
	 * @param string               $project Project reference, empty for ordinary and legacy forms.
	 * @param InquiryTransfer|null $transfer Exact report draft shown with this form.
	 */
	public static function nonce_action( string $project, ?InquiryTransfer $transfer = null ): string {
		if ( '' === $project ) {
			return self::ACTION;
		}
		return self::ACTION . ':' . $project . ( null === $transfer ? '' : ':' . $transfer->value() );
	}
}

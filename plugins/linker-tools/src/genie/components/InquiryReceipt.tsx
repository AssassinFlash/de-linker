import { __, sprintf } from '@wordpress/i18n';
import type { SentInquiry } from '../api/inquiry';
import { siteLink } from '../transport';

export function InquiryLink( { url }: { url?: string } ) {
	const href = siteLink( url );
	return href ? (
		<a className="linker-genie-inquiry__link" href={ href }>
			{ __( 'View your inquiry', 'linker-tools' ) }
		</a>
	) : null;
}

/**
 * The four inquiry statuses, in the page's language (the slugs are the record's
 * own; AGENTS.md §3 fixes the German words).
 *
 * @param status WooCommerce status without the `wc-` prefix.
 * @param issued Whether the inquiry has an issued document.
 */
function statusLabel( status: string, issued = false ): string {
	switch ( status ) {
		case 'inquiry-received':
			return __( 'Inquiry received', 'linker-tools' );
		case 'quotation-issued':
			return issued
				? __( 'Quotation issued', 'linker-tools' )
				: __( 'Quotation in preparation', 'linker-tools' );
		case 'completed':
			return __( 'Completed', 'linker-tools' );
		case 'cancelled':
			return __( 'Cancelled', 'linker-tools' );
		case 'pending':
			return __( 'Not sent', 'linker-tools' );
		default:
			return '';
	}
}

/**
 * The sent inquiry: the card's own confirmation, and the record of an inquiry
 * the conversation keeps after later turns and a reload.
 *
 * @param props         The sent inquiry.
 * @param props.inquiry The record's number, status and address.
 */
export function InquirySent( { inquiry }: { inquiry: SentInquiry } ) {
	const label = statusLabel( inquiry.status, inquiry.issued );
	return (
		<section className="linker-genie-inquiry linker-genie-inquiry--sent">
			<p className="linker-genie-inquiry__title">
				{ __( 'Your inquiry is with the Linker team', 'linker-tools' ) }
			</p>
			<p className="linker-genie-inquiry__status">
				{ label
					? sprintf(
							/* translators: 1: inquiry number, 2: the inquiry's status. */
							__( 'Inquiry #%1$s · %2$s', 'linker-tools' ),
							inquiry.number,
							label
						)
					: sprintf(
							/* translators: %s: inquiry number. */
							__( 'Inquiry #%s', 'linker-tools' ),
							inquiry.number
						) }
			</p>
			<p className="linker-genie-inquiry__text">
				{ __(
					'The team replies within one business day.',
					'linker-tools'
				) }
			</p>
			{ inquiry.receipt !== false ? null : (
				<p className="linker-genie-inquiry__text">
					{ __(
						'We have not sent a confirmation email.',
						'linker-tools'
					) }
				</p>
			) }
			<p className="linker-genie-inquiry__text">
				{ __(
					'Genie keeps answering your questions in the meantime.',
					'linker-tools'
				) }
			</p>
			<InquiryLink url={ inquiry.url } />
		</section>
	);
}

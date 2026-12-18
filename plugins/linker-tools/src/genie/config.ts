import type { Locale } from './types';
import type { PageContext } from './api/turn';

export interface GenieConfig {
	surface: 'dock' | 'workspace';
	locale: Locale;
	pageType: string;
	productId: number;
	conversationsUrl: string;
	restUrl: string;
	restNonce: string;
	disclosure: string;
	accountUrl: string;
	registerUrl?: string;
	workspaceUrl: string;
	prompts: string[];
	/** The page context the turn carries; the proxy checks it key by key. */
	page: PageContext;
	signedIn: boolean;
	retentionDays: number;
	/** The inquiry confirmation card's route (#250). */
	inquiryUrl: string;
	requestPageUrl?: string;
	whatsappUrl?: string;
	supportPhone?: string;
	projectSupply?: string;
	supplyRequest?: string;
}

function readPage(
	raw: string | undefined,
	pageType: string,
	productId: number
): PageContext {
	const fallback: PageContext = {
		type: pageType,
		...( productId > 0 ? { product_id: productId } : {} ),
	};
	if ( ! raw ) {
		return fallback;
	}
	try {
		const parsed: unknown = JSON.parse( raw );
		return parsed && typeof parsed === 'object' && 'type' in parsed
			? ( parsed as PageContext )
			: fallback;
	} catch {
		return fallback;
	}
}

export function readConfig( element: HTMLElement ): GenieConfig {
	const data = element.dataset;
	const pageType = data.pageType ?? 'other';
	const productId = Number( data.productId ) || 0;
	return {
		surface: data.surface === 'workspace' ? 'workspace' : 'dock',
		locale: data.locale === 'de' ? 'de' : 'en',
		pageType,
		productId,
		conversationsUrl:
			data.conversationsUrl ??
			'/wp-json/linker-ai/v1/genie/conversations',
		restUrl: ( data.restUrl ?? '/wp-json/' ).replace( /\/?$/, '/' ),
		restNonce: data.restNonce ?? '',
		disclosure: data.disclosure ?? '',
		accountUrl: data.accountUrl ?? '',
		registerUrl: data.registerUrl,
		workspaceUrl: data.workspaceUrl ?? '/genie/',
		prompts: data.prompts ? JSON.parse( data.prompts ) : [],
		page: {
			...readPage( data.page, pageType, productId ),
			...( Number( data.solutionId ) > 0
				? { solution_id: Number( data.solutionId ) }
				: {} ),
		},
		signedIn: data.signedIn === '1',
		// Only the page names the days (Retention::RETENTION_DAYS); a
		// mount without them names none, and the note stays away.
		retentionDays: Number( data.retentionDays ) || 0,
		whatsappUrl: data.whatsappUrl,
		supportPhone: data.supportPhone,
		requestPageUrl: data.requestPageUrl,
		inquiryUrl: data.inquiryUrl ?? '/wp-json/linker-ai/v1/genie/inquiry',
	};
}

// The marketing launcher reads only the shared entry configuration.
export function readConversationConfig( host: HTMLElement ): GenieConfig {
	return {
		...readConfig( host ),
		projectSupply: host.dataset.projectSupply,
		supplyRequest: host.dataset.supplyRequest,
	};
}

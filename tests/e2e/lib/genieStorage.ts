import type { BrowserContext } from '@playwright/test';
import { instance } from './instance';

/** Persistence journeys explicitly opt in. Keep analytics requests in the test browser. */
export async function allowGenieStorage(context: BrowserContext) {
	const url = instance().url;
	await context.route(
		/^https:\/\/(?:[^/]+\.)?(?:google-analytics\.com|googletagmanager\.com|analytics\.google\.com|clarity\.ms)\//,
		(route) => route.fulfill({ status: 204 })
	);
	await context.addCookies([
		{
			name: 'cookieyes-consent',
			value: 'consentid:e2e,consent:yes,action:yes,necessary:yes,analytics:yes,advertisement:no',
			url,
		},
		{ name: 'wp_consent_statistics', value: 'allow', url },
	]);
}

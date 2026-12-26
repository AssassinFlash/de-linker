/** Basic mode on the real CMP, Consent API, Site Kit and WooCommerce. */
import { writeFileSync, unlinkSync, existsSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { expect, test, type Page } from '@playwright/test';
import { instance, instanceName, wp } from '../lib/instance';

const target = instance(instanceName());
const keys = [
	'googlesitekit_active_modules',
	'googlesitekit_analytics-4_settings',
] as const;
const saved = new Map<string, string>();
const measurementId = 'G-TEST201123';
const fixturePath = join(
	target.dir,
	'wordpress/wp-content/mu-plugins/linker-consent-fixture.php'
);
const google =
	/https:\/\/[^/]*(?:googletagmanager\.com|google-analytics\.com|doubleclick\.net)\//;
const fixtureMark =
	'Local-only fixture: Site Kit normally suppresses all tags in local environments.';

function fixtureSource(): string {
	return `<?php
// ${fixtureMark}
add_filter('googlesitekit_allowed_tag_environment_types', function ($types) {
 if (wp_get_environment_type() === 'local' && (get_option('googlesitekit_analytics-4_settings', [])['measurementID'] ?? '') === 'G-TEST201123') { $types[] = 'local'; }
 return $types;
});
`;
}

/** A crashed run leaves this file and used to abort the next one. */
function clearOwnedFixture(): void {
	if (!existsSync(fixturePath)) return;
	const body = readFileSync(fixturePath, 'utf8');
	if (!body.includes(fixtureMark)) {
		throw new Error(
			`Refusing to replace an mu-plugin that is not the consent fixture: ${fixturePath}`
		);
	}
	unlinkSync(fixturePath);
}

test.use({ bypassCSP: true });

test.beforeAll(() => {
	clearOwnedFixture();
	writeFileSync(fixturePath, fixtureSource());
	for (const key of keys) {
		saved.set(
			key,
			wp(['eval', `echo wp_json_encode(get_option('${key}', null));`])
		);
	}
	const active = JSON.parse(saved.get(keys[0])!) || [];
	wp([
		'option',
		'update',
		keys[0],
		JSON.stringify([...new Set([...active, 'analytics-4'])]),
		'--format=json',
	]);
	const analytics = JSON.parse(saved.get(keys[1])!);
	wp([
		'option',
		'update',
		keys[1],
		JSON.stringify({
			...analytics,
			accountID: '1234',
			propertyID: '1234',
			webDataStreamID: '1234',
			measurementID: measurementId,
			googleTagID: measurementId,
			useSnippet: true,
			trackingDisabled: [],
		}),
		'--format=json',
	]);
});

test.afterAll(() => {
	clearOwnedFixture();
	for (const [key, value] of saved) {
		if (value === 'null') wp(['option', 'delete', key]);
		else wp(['option', 'update', key, value, '--format=json']);
	}
});

async function observe(page: Page): Promise<string[]> {
	const requests: string[] = [];
	page.on('request', (request) => {
		if (google.test(request.url())) requests.push(request.url());
	});
	// The real gtag library runs; measurement transmissions are intercepted.
	// No local fixture data enters the production Analytics property.
	await page.route(google, async (route) => {
		if (route.request().url().includes('/gtag/js')) await route.continue();
		else await route.fulfill({ status: 204, body: '' });
	});
	return requests;
}

async function trackingCookies(page: Page): Promise<string[]> {
	return (await page.context().cookies())
		.filter((cookie) =>
			/^(_ga(?:_|$)|_gcl_|sbjs_|lk_ft$|lk_attr_consent$|lk_ads_consent$)/.test(
				cookie.name
			)
		)
		.map((cookie) => cookie.name);
}

async function expectHeldAfterReload(page: Page): Promise<void> {
	const response = await page.reload();
	expect(await response!.text()).toMatch(
		/<script\b(?=[^>]*id="google_gtagjs-js")(?=[^>]*type="text\/plain")(?=[^>]*data-cookieyes="cookieyes-analytics")[^>]*>/
	);
	// CookieYes can remove the parser-inert placeholder from the live DOM.
	await expect(
		page.locator(
			'script[src*="googletagmanager.com/gtag/js"]:not([type="text/plain"]):not([type="javascript/blocked"])'
		)
	).toHaveCount(0);
}

for (const lang of ['en', 'de'] as const) {
	for (const width of [1440, 390]) {
		test(`${lang} ${width}: first visit and rejection never measure`, async ({
			page,
		}) => {
			await page.setViewportSize({ width, height: 960 });
			const requests = await observe(page);
			await page.goto(`${target.url}${lang === 'de' ? '/de/' : '/'}`);
			await expect(page.locator('.cky-consent-container')).toBeVisible();
			await expect(
				page.locator('[data-cky-tag="accept-button"]')
			).toHaveText(lang === 'de' ? 'Alle akzeptieren' : 'Accept all');
			await page.waitForTimeout(900);
			expect(requests).toEqual([]);
			expect(await trackingCookies(page)).toEqual([]);
			await page.locator('[data-cky-tag="reject-button"]').click();
			await page.reload();
			await page.waitForTimeout(900);
			expect(requests).toEqual([]);
			expect(await trackingCookies(page)).toEqual([]);
		});
	}
}

for (const lang of ['en', 'de'] as const) {
	test(`${lang}: the notice leaves the Genie dock clear and the full text readable`, async ({
		page,
	}) => {
		const path =
			lang === 'de'
				? '/de/produkt/goodwe-gw80k-etr-g10-80-kw-dreiphasiger-hybridwechselrichter/'
				: '/product/goodwe-gw80k-etr-g10-80-kw-three-phase-hybrid-inverter/';
		await page.goto(target.url + path);
		const notice = page.locator('.cky-consent-container');
		const dock = page.locator('.linker-genie > .linker-genie-open');
		await expect(notice).toBeVisible();
		const purposes = notice.locator('[data-cky-tag="settings-button"]');
		const reject = notice.locator('[data-cky-tag="reject-button"]');
		const accept = notice.locator('[data-cky-tag="accept-button"]');
		const reader = notice.locator('.cky-notice-des');
		for (const width of [1440, 1280, 320, 390]) {
			await page.setViewportSize({
				width,
				height:
					width === 320
						? 568
						: width === 390
							? 844
							: width === 1280
								? 800
								: 900,
			});
			await expect(dock).toHaveCSS('visibility', 'hidden');
			await expect(reader).toHaveCSS('font-size', '13px');
			await expect(reader).toHaveCSS('line-height', '20.15px');
			const word = reader.locator('.lk-cky-tok').first();
			await expect(word).toHaveCSS('font-size', '13px');
			await expect(word).toHaveCSS('line-height', '20.15px');
			const [r, a, p] = await Promise.all([
				reject.boundingBox(),
				accept.boundingBox(),
				purposes.boundingBox(),
			]);
			expect(r!.y).toBe(a!.y);
			expect(r!.x).toBeLessThan(a!.x);
			if (width <= 390) {
				expect(r!.width).toBeCloseTo(a!.width, 1);
				expect(r!.height).toBe(a!.height);
				expect(r!.height).toBeGreaterThanOrEqual(44);
				expect(p!.height).toBeGreaterThanOrEqual(44);
				expect(p!.y).toBeGreaterThanOrEqual(a!.y + a!.height);
			} else {
				expect(p!.y).toBe(a!.y);
				expect(p!.x).toBeLessThan(r!.x);
			}
			if (width === 320) {
				await expect(reader).toHaveAttribute('tabindex', '0');
				await reader.focus();
				await page.keyboard.press('End');
				await expect
					.poll(() =>
						reader.evaluate(
							(el) =>
								el.scrollHeight - el.scrollTop - el.clientHeight
						)
					)
					.toBeLessThan(1);
			} else {
				await expect(reader).not.toHaveAttribute('tabindex', '0');
				await expect
					.poll(() =>
						reader.evaluate(
							(el) => el.scrollHeight - el.clientHeight
						)
					)
					.toBeLessThanOrEqual(1);
			}
			await expect(reader).toHaveCSS('mask-image', 'none');
		}
		const revisit = page.locator('#tv-footer-v2 .cky-banner-element');
		await revisit.scrollIntoViewIfNeeded();
		await expect(dock).toBeHidden();
		await reject.click();
		await expect(dock).toBeVisible();
		await dock.click();
		await expect(page.locator('.g-shell--dock .g-comp-in')).toBeVisible();
		await page.keyboard.press('Escape');
		await expect(page.locator('.g-shell--dock')).toBeHidden();
		await revisit.click();
		await expect(page.locator('#ckyPreferenceCenter')).toBeVisible();
		// An open consent modal owns focus. Restore the launcher on dismissal.
		await expect(dock).toBeHidden();
		await page.locator('[data-cky-tag="detail-reject-button"]').click();
		await expect(page.locator('#ckyPreferenceCenter')).toBeHidden();
		await expect(dock).toBeVisible();
	});
}

for (const lang of ['en', 'de'] as const) {
	test(`${lang}: analytics discloses the first visit source and its retention`, async ({
		page,
	}) => {
		await page.goto(target.url + (lang === 'de' ? '/de/' : '/'));
		await page.locator('[data-cky-tag="settings-button"]').click();
		const analytics = page.locator('#ckyDetailCategoryanalytics');
		const description = analytics.locator(
			'[data-cky-tag="detail-category-description"]'
		);
		await expect(description).toContainText('lk_ft');
		await expect(description).toContainText('localStorage');
		await expect(description).toContainText('sbjs_*');
		await expect(description).toContainText(
			lang === 'de' ? '180 Tage' : '180 days'
		);
		await expect(page.locator('#ckyDetailCategorynecessary')).toContainText(
			'lk_attr_consent'
		);
		await analytics
			.locator('[data-cky-tag="detail-category-title"]')
			.click();
		const table = analytics.locator('[data-cky-tag="audit-table"]');
		for (const name of ['_ga', '_ga_*', 'sbjs_*', 'lk_ft']) {
			await expect(table.getByText(name, { exact: true })).toBeVisible();
		}
		const necessary = page.locator('#ckyDetailCategorynecessary');
		await necessary
			.locator('[data-cky-tag="detail-category-title"]')
			.click();
		await expect(
			necessary.getByText('lk_attr_consent', { exact: true })
		).toBeVisible();
		const adSwitch = page.locator('#ckySwitchadvertisement');
		await expect(adSwitch).toHaveCount(1);
		await expect(adSwitch).not.toBeChecked();
		const ads = page.locator('#ckyDetailCategoryadvertisement');
		await expect(ads).toContainText('ad_personalization = denied');
		await ads.locator('[data-cky-tag="detail-category-title"]').click();
		for (const cookie of ['_gcl_au', '_gcl_aw']) {
			await expect(ads.getByText(cookie, { exact: true })).toBeVisible();
		}
	});
}

test('analytics grants site measurement and visit-source attribution together', async ({
	page,
}) => {
	const requests = await observe(page);
	await page.goto(
		`${target.url}/?utm_source=consent-fixture&utm_medium=acceptance&gclid=no-ad-consent`
	);
	await page.locator('[data-cky-tag="settings-button"]').click();
	await page.locator('#ckySwitchanalytics').check();
	await page.locator('[data-cky-tag="detail-save-button"]').click();

	await expect
		.poll(() => requests.some((url) => url.includes('/g/collect')))
		.toBe(true);
	const collect = requests.find((url) => url.includes('/g/collect'))!;
	const analyticsHit = new URL(collect).searchParams;
	expect(analyticsHit.get('gcs')).toBe('G101');
	expect(analyticsHit.get('dl')).not.toContain('no-ad-consent');
	await expect
		.poll(async () =>
			(await page.context().cookies()).some(
				(cookie) =>
					cookie.name === 'sbjs_current' &&
					cookie.value.includes('consent-fixture')
			)
		)
		.toBe(true);
	const cookies = await page.context().cookies();
	expect(
		cookies.find((cookie) => cookie.name === 'lk_attr_consent')?.value
	).toBe('1');
	expect(cookies.some((cookie) => cookie.name === '_ga')).toBe(true);
	await test.info().attach('cookie-expiry-evidence', {
		body: JSON.stringify({
			observedAt: Date.now() / 1000,
			cookies: cookies.filter((cookie) =>
				/^(_ga(?:_|$)|sbjs_|lk_ft$|lk_attr_consent$|cookieyes-consent$)/.test(
					cookie.name
				)
			),
		}),
		contentType: 'application/json',
	});
	await test.info().attach('google-requests', {
		body: JSON.stringify(requests),
		contentType: 'application/json',
	});

	await page.goto(`${target.url}/de/`);
	await expect(page.locator('.cky-consent-container')).not.toBeVisible();
	await page.locator('.cky-banner-element').first().click();
	const before = requests.length;
	await page.locator('[data-cky-tag="detail-reject-button"]').click();
	await page.waitForTimeout(1200);
	await page.goto(`${target.url}/`);
	await page.waitForTimeout(900);
	expect(requests.slice(before)).toEqual([]);
	expect(await trackingCookies(page)).toEqual([]);
});

test('accepting both purposes preserves the click ID and keeps ad personalization denied', async ({
	page,
}) => {
	const requests = await observe(page);
	const click = 'EAIaIQobChMI_TEST_LP';
	await page.goto(target.url + '/de/gewerbespeicher-systeme/?gclid=' + click);
	await page.locator('[data-cky-tag="accept-button"]').click();
	await expect
		.poll(() => requests.some((url) => url.includes('/g/collect')))
		.toBe(true);
	const hit = new URL(requests.find((url) => url.includes('/g/collect'))!)
		.searchParams;
	expect(hit.get('gcs')).toBe('G111');
	// Fourth Consent Mode v2 field: denied by default, either unchanged (p)
	// or explicitly updated to denied (q).
	expect(hit.get('gcd')).toMatch(/^\d+[a-z]\d+[a-z]\d+[a-z]\d+[pq](?:\d|$)/);
	expect(new URL(hit.get('dl')!).searchParams.get('gclid')).toBe(click);
	await expect
		.poll(async () =>
			(await page.context().cookies()).some(
				(c) => c.name === 'lk_ads_consent' && c.value === '1'
			)
		)
		.toBe(true);
	// The local GA fixture has no Ads destination, so also exercise cleanup
	// when the conversion linker has previously stored both cookies.
	await page.context().addCookies(
		['_gcl_au', '_gcl_aw'].map((name) => ({
			name,
			value: 'test',
			url: target.url,
		}))
	);
	await page
		.getByRole('button', { name: 'Cookie-Einstellungen', exact: true })
		.last()
		.click();
	const before = requests.length;
	await page.locator('[data-cky-tag="detail-reject-button"]').click();
	await expect.poll(() => trackingCookies(page)).toEqual([]);
	await expectHeldAfterReload(page);
	expect(requests.slice(before)).toEqual([]);
});

test('choosing advertising alone keeps the Google tag inert', async ({
	page,
}) => {
	const requests = await observe(page);
	await page.goto(target.url + '/?gclid=ads-without-statistics');
	await page.locator('[data-cky-tag="settings-button"]').click();
	await page.locator('#ckySwitchadvertisement').check();
	await page.locator('[data-cky-tag="detail-save-button"]').click();
	await expectHeldAfterReload(page);
	expect(requests).toEqual([]);
	expect(await trackingCookies(page)).toEqual([]);
});

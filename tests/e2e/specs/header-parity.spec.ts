/**
 * #229: the full primary navigation and contact button share the English
 * desktop breakpoint. Run against a snapshot instance, without services:
 * LINKER_E2E_SKIP_SERVICES=1 just e2e c229 header-parity.spec.ts
 */

/**
 * External dependencies
 */
import { expect, test, type Locator } from '@playwright/test';

/**
 * Internal dependencies
 */
import { instance } from '../lib/instance';

// The sweep loads both localized homepages from the snapshot before measuring.
test.describe.configure({ timeout: 120_000 });

test.afterEach(async ({ page }, info) => {
	if (process.env.LINKER_HEADER_CAPTURE && page.url() !== 'about:blank') {
		await page.screenshot({
			path: `${process.env.LINKER_HEADER_CAPTURE}/${info.project.name}/${info.title.replace(/[^\w-]+/g, '-')}.png`,
			fullPage: false,
			animations: 'disabled',
		});
	}
});

// 900px is the viewport height fixed by the original #229 live/local captures
// and the reviewer's boundary probe; changing it would change the baseline.
const viewportHeight = 900;
const navKeys = ['products', 'solutions', 'ai', 'partners', 'about'] as const;
type Menu = (typeof navKeys)[number];

// The review snapshot publishes four brands. Test both copies of every
// destination, including the compatibility shortcut in two different menus.
const routes = {
	products: [
		[
			'/product-category/home-storage/',
			'/de/produkt-kategorie/heimspeicher/',
		],
		[
			'/product-category/commercial-storage/',
			'/de/produkt-kategorie/gewerbespeicher/',
		],
		[
			'/product-category/commercial-storage/all-in-one-systems/',
			'/de/produkt-kategorie/gewerbespeicher/komplettsysteme/',
		],
		[
			'/product-category/commercial-storage/battery-systems/',
			'/de/produkt-kategorie/gewerbespeicher/batteriesysteme/',
		],
		[
			'/product-category/inverters/',
			'/de/produkt-kategorie/wechselrichter/',
		],
		[
			'/product-category/ems-monitoring/',
			'/de/produkt-kategorie/ems-ueberwachung/',
		],
		[
			'/product-category/ev-chargers/',
			'/de/produkt-kategorie/ladestationen/',
		],
		[
			'/product-category/accessories/meters-current-transformers/',
			'/de/produkt-kategorie/zubehoer/energiezaehler-stromwandler/',
		],
		[
			'/product-category/accessories/backup-power/',
			'/de/produkt-kategorie/zubehoer/notstrom/',
		],
		['/product-category/accessories/', '/de/produkt-kategorie/zubehoer/'],
		['/brand/goodwe/', '/de/marke/goodwe/'],
		['/brand/saj/', '/de/marke/saj/'],
		['/brand/pylontech/', '/de/marke/pylontech/'],
		['/brand/chint/', '/de/marke/chint/'],
		['/products/', '/de/produkte/'],
		[
			'/inverter-battery-compatibility/',
			'/de/wechselrichter-speicher-kompatibilitaet/',
		],
	],
	solutions: [
		['/solution/residential-storage/', '/de/loesung/heimspeicher/'],
		['/solution/commercial-storage/', '/de/loesung/gewerbespeicher/'],
		['/solution/utility-storage/', '/de/loesung/grossspeicher/'],
		['/solution/', '/de/loesung/'],
		['/eu-grid-compliance/', '/de/eu-netzkonformitaet/'],
		[
			'/eu-grid-compliance/vde-ar-n-4105-vs-4110/',
			'/de/eu-netzkonformitaet/vde-ar-n-4105-vs-4110/',
		],
		[
			'/eu-grid-compliance/enwg-14a-solarspitzengesetz/',
			'/de/eu-netzkonformitaet/enwg-14a-solarspitzengesetz/',
		],
		[
			'/eu-grid-compliance/zerez-id-nelev/',
			'/de/eu-netzkonformitaet/zerez-id-nelev/',
		],
		[
			'/eu-grid-compliance/de-at-ch-dk-boundaries/',
			'/de/eu-netzkonformitaet/de-at-ch-dk-abgrenzung/',
		],
	],
	ai: [
		['/genie/', '/de/genie/'],
		['/solution-configurator/', '/de/loesungskonfigurator/'],
		[
			'/inverter-battery-compatibility/',
			'/de/wechselrichter-speicher-kompatibilitaet/',
		],
		['/compare-products/', '/de/produkte-vergleichen/'],
	],
	partners: [
		['/for-installer/', '/de/fuer-installateur/'],
		['/for-epc/', '/de/fuer-epc/'],
		['/services-support/', '/de/kundendienst/'],
		['/my-account/', '/de/mein-konto/'],
	],
	about: [
		['/about/', '/de/ueber-uns/'],
		['/about/capability/', '/de/ueber-uns/leistungsfaehigkeit/'],
		['/about/chester-john/', '/de/ueber-uns/chester-john/'],
		['/faq-download/', '/de/faq-dokumente/'],
		['/blog/', '/de/blog/'],
		['/contact/', '/de/kontakt/'],
	],
} as const;

const viewports = [
	[1280, true],
	[1366, true],
	[1440, true],
	[1920, true],
	[1279, false],
	[1280, true],
	[390, false],
	[320, false],
] as const;

test('German desktop retains cross-engine safety headroom', async ({
	page,
}, info) => {
	await page.goto(`${instance().url}/de/`);
	await page.evaluate(() => document.fonts.ready);
	const spacing = [];
	// Round 2 measured worst-engine width + inter-engine spread + 1px per
	// padding side on six links. Bounds preserve usable spacing after that
	// reserve: docs/acceptance/2026-10-18/229/round2/layout-metrics.json.
	// 1940 is the sweep's upper endpoint.
	for (const [width, minimum] of [
		[1288, 3.9],
		[1300, 4.9],
		[1366, 10.2],
		[1440, 12.2],
		[1920, 11.8],
		[1940, 11.8],
	]) {
		await page.setViewportSize({ width: width!, height: viewportHeight });
		const header = page.locator('#tv-header-v2');
		await expect(header.locator('.tv-desktop-nav')).toBeVisible();
		const padding = await header
			.locator('.tv-nav-link')
			.first()
			.evaluate((link) => parseFloat(getComputedStyle(link).paddingLeft));
		expect(padding).toBeGreaterThanOrEqual(minimum!);
		expect(padding).toBeLessThanOrEqual(14);
		spacing.push({ width, padding });
		// Add 12px of real layout pressure (1px on each padding side), rather
		// than duplicating the stylesheet's fit formula in the assertion.
		const probe = await page.addStyleTag({
			content: `html[lang^="de"] #tv-header-v2 .tv-nav-link{padding-inline:${padding + 1}px!important}`,
		});
		await page.evaluate(() => window.dispatchEvent(new Event('resize')));
		// A visible row before the scheduled fit() is not pressure-test proof.
		await page.evaluate(
			() =>
				new Promise<void>((resolve) => {
					requestAnimationFrame(() =>
						requestAnimationFrame(() => resolve())
					);
				})
		);
		await expect(header.locator('.tv-desktop-nav')).toBeVisible();
		await expect(header).not.toHaveAttribute('data-tv-nav-folded', 'true');
		await expect(
			header.locator('.tv-header-cta:not(.tv-mobile-cta)')
		).toBeVisible();
		await expect(
			header.locator('.tv-primary-ctas .tv-header-genie-btn')
		).toBeVisible();
		await probe.evaluate((style) => (style as HTMLStyleElement).remove());
		await page.evaluate(() => window.dispatchEvent(new Event('resize')));
		if (process.env.LINKER_HEADER_CAPTURE) {
			await page.screenshot({
				path: `${process.env.LINKER_HEADER_CAPTURE}/${info.project.name}/de-${width}-spacing.png`,
				animations: 'disabled',
			});
		}
	}
	await info.attach('header-spacing.json', {
		body: JSON.stringify(spacing, null, 2),
		contentType: 'application/json',
	});
});

test('EN/DE follow the ruled header fold boundaries', async ({
	browser,
}, info) => {
	const en = await browser.newPage();
	const de = await browser.newPage();
	const widths = [
		320,
		359,
		360,
		389,
		390,
		391,
		439,
		440,
		1275,
		1301,
		1366,
		...Array.from({ length: 25 }, (_, index) => 1276 + index),
		...Array.from({ length: 64 }, (_, index) => 1310 + index * 10),
	];
	const rows = [];
	try {
		await Promise.all([
			en.goto(`${instance().url}/`),
			de.goto(`${instance().url}/de/`),
		]);
		await Promise.all(
			[en, de].map((page) => page.evaluate(() => document.fonts.ready))
		);
		for (const width of widths) {
			const states = await Promise.all(
				[en, de].map(async (page) => {
					await page.setViewportSize({
						width,
						height: viewportHeight,
					});
					// ResizeObserver schedules fit() for the following animation frame.
					await page.evaluate(
						() =>
							new Promise<void>((resolve) => {
								requestAnimationFrame(() =>
									requestAnimationFrame(() => resolve())
								);
							})
					);
					return page.locator('#tv-header-v2').evaluate((header) => {
						// Firefox reports a viewport-aligned right edge as
						// 1283.0000305175781: observed noise is 1/32768px.
						// Allow 32x that noise, still below a 1/64px layout step.
						// Source: docs/acceptance/2026-10-18/229/round2/firefox-rects.jsonl.
						// The independent RGB pixel gate has zero tolerance.
						const rectangleEpsilon = 1 / 1024;
						const nav = header.querySelector('.tv-desktop-nav')!;
						const cta = header.querySelector(
							'.tv-header-cta:not(.tv-mobile-cta)'
						)!;
						const toggle =
							header.querySelector('#tv-mobile-toggle')!;
						// A hidden ancestor can leave a child with display: flex.
						const visible = (el: Element) =>
							el.getClientRects().length > 0 &&
							getComputedStyle(el).visibility === 'visible';
						const desktop = visible(nav);
						const tools = header.querySelector('.tv-topbar')!;
						const frame = header.querySelector('.tv-nav-frame')!;
						const parts = [...frame.children].filter(visible);
						const boxes = parts.map((part) =>
							part.getBoundingClientRect()
						);
						// Inspect controls inside each group too. Container widths
						// alone cannot catch overlapping actions or wrapped rows.
						const collides = (rects: DOMRect[]) =>
							rects.some(
								(box, index) =>
									box.left < -rectangleEpsilon ||
									box.right > innerWidth + rectangleEpsilon ||
									(index > 0 &&
										box.left <
											rects[index - 1]!.right -
												rectangleEpsilon)
							);
						const top = [
							...tools.querySelectorAll(
								'.tv-topbar-contacts a, [data-tv-header-search], .tv-header-cart-link, .lnk-lang-toggle--desktop, .tv-b2b-acct-btn'
							),
						]
							.filter(visible)
							.map((el) => el.getBoundingClientRect());
						const primary = [
							...frame.querySelectorAll(
								'.tv-brand, .tv-nav-link, .tv-primary-ctas > a'
							),
						]
							.filter(visible)
							.map((el) => el.getBoundingClientRect());
						const frameStyle = getComputedStyle(frame);
						const available = Math.floor(
							frame.clientWidth -
								parseFloat(frameStyle.paddingLeft) -
								parseFloat(frameStyle.paddingRight)
						);
						const required =
							parts.reduce(
								(sum, part, index) =>
									sum +
									boxes[index]!.width +
									(parseFloat(
										getComputedStyle(part).marginRight
									) || 0),
								0
							) +
							(parts.length - 1) *
								(parseFloat(frameStyle.columnGap) || 0);
						return {
							folded:
								header.getAttribute('data-tv-nav-folded') ===
								'true',
							desktop,
							cta: visible(cta),
							toggle: visible(toggle),
							genie: visible(
								frame.querySelector(
									'.tv-primary-ctas .tv-header-genie-btn'
								)!
							),
							tools: top.length,
							height: header.closest<HTMLElement>('#lc-header')!
								.offsetHeight,
							links: nav.querySelectorAll('.tv-nav-link').length,
							registration: [
								...header.querySelectorAll(
									'.tv-b2b-acct-menu>.linker-create-account, .tv-mobile-utility-row>.linker-create-account'
								),
							].map(
								(link) => (link as HTMLAnchorElement).pathname
							),
							padding: getComputedStyle(
								header.querySelector('.tv-nav-link')!
							).paddingLeft,
							headroom: desktop ? available - required : null,
							// Painted boxes verify usable layout independently of fit().
							overlap:
								collides(boxes) ||
								collides(top) ||
								collides(primary) ||
								(desktop &&
									tools.getBoundingClientRect().bottom >
										frame.getBoundingClientRect().top +
											rectangleEpsilon),
						};
					});
				})
			);
			const [english, german] = states;
			expect
				.soft(english!.registration, `${width}px: EN guest entries`)
				.toEqual(['/my-account/register/', '/my-account/register/']);
			expect
				.soft(german!.registration, `${width}px: DE guest entries`)
				.toEqual([
					'/de/mein-konto/registrieren/',
					'/de/mein-konto/registrieren/',
				]);
			rows.push({ width, en: english, de: german });
			if (width >= 1280) {
				// Independent measured spread + six links' 12px pressure reserve;
				// round2/safety-margin.json records the precise source calculation.
				expect
					.soft(german!.headroom, `${width}px: sourced DE reserve`)
					.toBeGreaterThanOrEqual(12.35);
			}
			for (const state of states) {
				expect
					.soft(state.desktop, `${width}px: desktop navigation`)
					.toBe(width >= 1280);
				expect
					.soft(state.folded, `${width}px: no overflow fallback`)
					.toBe(false);
				expect
					.soft(
						state.cta,
						`${width}px: contact follows primary navigation`
					)
					.toBe(state.desktop);
				expect
					.soft(state.toggle, `${width}px: menu remains reachable`)
					.toBe(!state.desktop);
				expect
					.soft(state.genie, `${width}px: Genie beside contact`)
					.toBe(state.desktop);
				expect
					.soft(state.tools, `${width}px: six desktop tools`)
					.toBe(state.desktop ? 6 : 0);
				expect
					.soft(state.height, `${width}px: sticky offset`)
					.toBe(state.desktop ? 120 : 64);
				expect
					.soft(
						state.links,
						`${width}px: all six primary entries remain`
					)
					.toBe(6);
				expect
					.soft(state.overlap, `${width}px: no painted boxes overlap`)
					.toBe(false);
			}
		}
		console.log(
			'| Width | EN folded | DE folded | EN desktop | DE desktop | DE padding | DE headroom |'
		);
		console.log('|---:|---|---|---|---|---:|---:|');
		for (const row of rows) {
			console.log(
				`| ${row.width} | ${row.en!.folded} | ${row.de!.folded} | ${row.en!.desktop} | ${row.de!.desktop} | ${row.de!.padding} | ${row.de!.headroom} |`
			);
		}
		await info.attach('header-boundary-sweep.json', {
			body: JSON.stringify(rows, null, 2),
			contentType: 'application/json',
		});
	} finally {
		await en.close();
		await de.close();
	}
});

async function checkCards(
	menu: Locator,
	key: Menu,
	locale: 'en' | 'de',
	desktop: boolean,
	capture?: string
) {
	const expected = routes[key]
		.map((pair) => pair[locale === 'de' ? 1 : 0])
		.sort();
	const cards = menu.locator('a:not(.tv-direct-contacts a)');
	await expect(cards).toHaveCount(expected.length);
	const tabs = menu.locator('button[data-mega-subtab]');
	const groups = desktop
		? { products: 3, solutions: 2, ai: 0, partners: 0, about: 0 }[key]
		: 0;
	await expect(tabs).toHaveCount(groups);
	const visited = new Set<string>();
	for (let index = 0; index < Math.max(1, groups); index++) {
		if (groups) {
			const active = tabs.nth(index);
			if (index) await tabs.nth(index - 1).press('ArrowRight');
			await expect(active).toHaveAttribute('aria-selected', 'true');
			await expect(
				menu.locator('[role="tabpanel"]:visible')
			).toHaveAttribute(
				'id',
				(await active.getAttribute('aria-controls'))!
			);
			await active.press('ArrowDown');
			await expect(
				menu.locator('a.tv-mega-photo-card:visible:focus')
			).toHaveCount(1);
		}

		// Only opened groups can trigger native image loading. The two
		// product shortcuts remain available across tab switches.
		const shown = menu.locator('a.tv-mega-photo-card:visible');
		const photos = new Set<string>();
		for (const card of await shown.all()) {
			await card.scrollIntoViewIfNeeded();
			const img = card.locator('img');
			await expect(img).toBeVisible();
			await expect(img).toBeInViewport({ ratio: 0.95 });
			const href = await card.evaluate((a: HTMLAnchorElement) =>
				a.origin === location.origin
					? a.pathname + a.search + a.hash
					: a.href
			);
			const source = await img.evaluate(
				async (image: HTMLImageElement) => {
					await image.decode();
					return image.naturalWidth > 0 && image.alt.trim()
						? image.currentSrc
						: '';
				}
			);
			expect(source, href).toContain('/wp-content/uploads/');
			expect(photos.has(source), `duplicate thumbnail at ${href}`).toBe(
				false
			);
			photos.add(source);
			visited.add(href);
		}
		if (capture) {
			if (!desktop) {
				await menu.locator('summary').evaluate((el) =>
					el.scrollIntoView({
						block: 'start',
						behavior: 'instant',
					})
				);
			}
			await menu.page().screenshot({
				path: `${capture}-${key}${index ? '-group-' + (index + 1) : ''}.png`,
				animations: 'disabled',
			});
		}
	}
	expect(
		[...visited].sort(),
		`${locale}: photographed ${key} destinations`
	).toEqual(expected);
	if (key === 'ai') {
		await expect(cards.first()).toHaveAttribute(
			'href',
			locale === 'de' ? '/de/genie/' : '/genie/'
		);
		await expect(cards.first()).toHaveAttribute('rel', 'nofollow');
	}
}

for (const locale of ['en', 'de'] as const) {
	const path = locale === 'de' ? '/de/' : '/';
	for (const width of [1440, 390, 320]) {
		test(`${locale}-${width}: navigation disclosures remain usable`, async ({
			page,
		}, info) => {
			await page.setViewportSize({
				width,
				height: width === 320 ? 568 : viewportHeight,
			});
			await page.goto(`${instance().url}${path}`);
			await page.evaluate(() => document.fonts.ready);
			const header = page.locator('#tv-header-v2');
			const capture = process.env.LINKER_HEADER_CAPTURE
				? `${process.env.LINKER_HEADER_CAPTURE}/${info.project.name}/${locale}-${width}`
				: undefined;
			await expect(
				header.locator(
					'a[href*="/commercial-energy-storage/"], a[href*="/de/gewerbespeicher-systeme/"], a[href*="/lp/"]'
				)
			).toHaveCount(0);
			const search = header.locator('[data-tv-header-search]:visible');
			const dialog = header.locator('#tv-site-search');
			await expect(dialog).toHaveCount(1);
			await search.click();
			await expect(dialog).toBeVisible();
			await expect(dialog.locator('input[type="search"]')).toBeFocused();
			await page.keyboard.press('Escape');
			await expect(dialog).toBeHidden();
			await expect(search).toBeFocused();
			const genie = header.locator('.tv-header-genie-btn:visible');
			if (width === 1440) {
				const top = header.locator('.tv-topbar');
				await expect(top).toBeVisible();
				await expect(top).not.toContainText(
					/39179|Barleben|VDE|ZEREZ|185 PDFs/i
				);
				await expect(top.locator('a[href^="tel:"]')).toBeVisible();
				await expect(top.locator('.tv-header-whatsapp')).toBeVisible();
				await expect(
					top.locator('[data-cart-count-url]')
				).toBeVisible();
				await expect(
					top.locator('.lnk-lang-toggle--desktop')
				).toBeVisible();
				for (const key of navKeys) {
					const item = header.locator(
						`.tv-nav-item[data-tv-nav-primary="${key}"]`
					);
					const button = item.locator('.tv-nav-link');
					await button.press('ArrowDown');
					await expect(button).toHaveAttribute(
						'aria-expanded',
						'true'
					);
					const menu = item.locator('.tv-mega-menu');
					await expect(menu).toBeVisible();
					await expect(menu.locator('a:visible:focus')).toHaveCount(
						1
					);
					await checkCards(menu, key, locale, true, capture);
					await page.keyboard.press('Escape');
					await expect(button).toBeFocused();
					await expect(button).toHaveAttribute(
						'aria-expanded',
						'false'
					);
				}
				const account = header.locator('.tv-b2b-acct-btn');
				await expect(account).toHaveAccessibleName(
					locale === 'de' ? 'Konto' : 'Account'
				);
				if (locale === 'en')
					await expect(header).toHaveAttribute(
						'data-tv-actions-compact',
						'false'
					);
				await account.press('End');
				await expect(
					header.locator('.tv-b2b-acct-menu>.linker-create-account')
				).toBeFocused();
				await account.press('Escape');
				await expect(account).toBeFocused();
			} else {
				await header.locator('#tv-mobile-toggle').click();
				const panel = header.locator('#tv-mobile-panel');
				await expect(panel).toBeVisible();
				const actions = panel.locator('.tv-mobile-ctas');
				await expect(actions.locator('.tv-mobile-cta')).toBeInViewport({
					ratio: 0.99,
				});
				await expect(genie).toBeInViewport({ ratio: 0.99 });
				await expect(
					header.locator(
						'.tv-mobile-utility-row>.linker-create-account'
					)
				).toBeVisible();
				for (const key of navKeys) {
					const section = header.locator(
						`details[data-tv-mobile-primary="${key}"]`
					);
					await section.locator('summary').click();
					await expect(section).toHaveAttribute('open', '');
					const start = await actions.boundingBox();
					await checkCards(section, key, locale, false, capture);
					if (key === 'products') {
						const last = panel
							.locator('.tv-direct-contacts a')
							.last();
						await last.click({ trial: true });
						await expect(last).toBeInViewport({ ratio: 0.95 });
						const end = await actions.boundingBox();
						expect(end!.y).toBeCloseTo(start!.y, 0);
						const rect = await last.boundingBox();
						expect(rect!.y + rect!.height).toBeLessThanOrEqual(
							end!.y
						);
					}
					await section.locator('summary').click();
				}
			}
			const service = header.locator(
				'a[data-tv-nav-primary="services"]:visible, [data-tv-mobile-primary="services"] a:visible'
			);
			await expect(service).toHaveAttribute(
				'href',
				locale === 'de' ? '/de/kundendienst/' : '/services-support/'
			);
			await expect(genie).toHaveAttribute('href', path + 'genie/');
			await expect(genie).toHaveAttribute('rel', 'nofollow');
			if (width < 1280) {
				await page.keyboard.press('Escape');
				await expect(header.locator('#tv-mobile-panel')).toBeHidden();
				await expect(header.locator('#tv-mobile-toggle')).toBeFocused();
			}
		});
	}
	test(`${locale}: resizing restores the correct navigation`, async ({
		page,
	}) => {
		await page.goto(`${instance().url}${path}`);
		await page.evaluate(() => document.fonts.ready);
		for (const [width, desktop] of [...viewports, [1440, true] as const]) {
			await page.setViewportSize({ width, height: viewportHeight });
			await expect(page.locator('.tv-desktop-nav')).toBeVisible({
				visible: desktop,
			});
			await expect(page.locator('#tv-mobile-toggle')).toBeVisible({
				visible: !desktop,
			});
		}
	});
}

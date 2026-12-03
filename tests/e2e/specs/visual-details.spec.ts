/** Owner's 2026-10-21 review: affordances, spacing and keyboard destinations. */
import { expect, test } from '@playwright/test';
import { instance } from '../lib/instance';
import type { Page } from '@playwright/test';

test.setTimeout(45_000);

async function dismissConsent(page: Page) {
	const reject = page.getByRole('button', {
		name: /^(Reject all|Alle ablehnen)$/,
	});
	if (await reject.isVisible()) {
		await reject.click();
	}
}

for (const locale of ['en', 'de'] as const) {
	for (const width of [390, 1440]) {
		test(`${locale} ${width}: product actions keep complete labels and reach documents`, async ({
			page,
		}) => {
			await page.setViewportSize({ width, height: 900 });
			await page.goto(
				`${instance().url}${locale === 'en' ? '/product/goodwe-gw30k-sts-g10/' : '/de/produkt/goodwe-gw30k-sts-g10/'}`
			);
			await dismissConsent(page);
			const actions = page.locator('.pdp-product-tools .pdp-tool');
			await expect(actions).toHaveText(
				locale === 'de'
					? ['Vergleichen', 'Dokumente']
					: ['Compare', 'Documents']
			);
			const compare = page.locator(
				'.pdp-product-tools [data-compare-product]'
			);
			const tick = compare.locator('.compare-selected-mark');
			await expect(tick).toBeHidden();
			await compare.click();
			await expect(compare).toHaveAttribute('aria-pressed', 'true');
			await expect(tick).toBeVisible();
			await expect(compare.locator('svg:visible')).toHaveCount(1);
			await compare.click();
			const lines = await actions.evaluateAll((nodes) =>
				nodes.map((node) => {
					const walker = document.createTreeWalker(
						node,
						NodeFilter.SHOW_TEXT
					);
					let label: Node | null = null;
					while (walker.nextNode()) {
						if (walker.currentNode.textContent?.trim())
							label = walker.currentNode;
					}
					const range = document.createRange();
					range.selectNodeContents(label!);
					return {
						top: node.getBoundingClientRect().top,
						width: node.getBoundingClientRect().width,
						height: range.getBoundingClientRect().height,
						line: parseFloat(getComputedStyle(node).lineHeight),
					};
				})
			);
			expect(lines[0]!.top).toBe(lines[1]!.top);
			expect(Math.abs(lines[0]!.width - lines[1]!.width)).toBeLessThan(1);
			for (const label of lines)
				expect(label.height).toBeLessThanOrEqual(label.line + 1);
			await page
				.locator('.pdp-product-tools a[href="#downloads"]')
				.click();
			await expect(page).toHaveURL(/#downloads$/);
			await expect(page.locator('#downloads h2')).toBeVisible();
		});

		// The project form keeps native choices and a readable label/control gap.
		test(`${locale} ${width}: choice labels breathe and the controls stay native`, async ({
			page,
		}) => {
			await page.setViewportSize({ width, height: 900 });
			await page.goto(
				`${instance().url}${locale === 'en' ? '/solution-configurator/' : '/de/loesungskonfigurator/'}`
			);
			await dismissConsent(page);
			if (
				!(await page.locator('select[name="system_scope"]').isVisible())
			) {
				await page
					.getByRole('button', {
						name:
							locale === 'en'
								? 'Enter project details'
								: 'Projektdaten eingeben',
					})
					.first()
					.click();
			}
			const grid = page
				.locator('label')
				.filter({ has: page.locator('select[name="system_scope"]') });
			await expect(grid).toBeVisible();
			const select = grid.getByRole('combobox');
			expect(await select.locator('option').count()).toBeGreaterThan(1);
			const gap = await grid.evaluate((node) => {
				const label = node
					.querySelector('span')!
					.getBoundingClientRect();
				const control = node
					.querySelector('select')!
					.getBoundingClientRect();
				return control.top - label.bottom;
			});
			expect(gap).toBeGreaterThanOrEqual(8);
			await select.selectOption('storage_only');
			await expect(
				page.locator('input[name="project_title"]')
			).toBeVisible();
			await expect(page.locator('.sc-roof-start')).toHaveCount(0);
		});

		test(`${locale} ${width}: footer links, current language and keyboard panel agree`, async ({
			page,
		}) => {
			await page.setViewportSize({ width, height: 900 });
			const home = locale === 'en' ? '/' : '/de/';
			const paths =
				locale === 'en'
					? ['/products/', '/about/capability/', '/services-support/']
					: [
							'/de/produkte/',
							'/de/ueber-uns/leistungsfaehigkeit/',
							'/de/kundendienst/',
						];
			await page.goto(`${instance().url}${home}`);
			await dismissConsent(page);
			const current = page.locator(
				'.tv-footer-lang-seg [aria-current="true"]'
			);
			await expect(current).toHaveCount(1);
			await expect(current).toHaveAttribute('lang', locale);
			for (const [i, path] of paths.entries()) {
				const link = page.locator('.footer-identity-node').nth(i);
				const label = await link.locator('span').evaluate((node) => ({
					height: node.getBoundingClientRect().height,
					line: parseFloat(getComputedStyle(node).lineHeight),
				}));
				expect(label.height).toBeLessThanOrEqual(label.line + 1);
				await expect(link).toHaveAttribute('href', path);
				expect(
					(await link.boundingBox())!.height
				).toBeGreaterThanOrEqual(44);
				await link.click();
				await expect(page).toHaveURL(`${instance().url}${path}`);
			}
			const tab = page.locator('#footer-tab-services');
			if (width === 390) {
				const tabs = page.locator('.footer-tab');
				await expect(tabs).toHaveCount(6);
				const positions = await tabs.evaluateAll((nodes) =>
					nodes.map((node) => ({
						top: node.getBoundingClientRect().top,
						font: parseFloat(getComputedStyle(node).fontSize),
					}))
				);
				for (const position of positions)
					expect(position.font).toBeGreaterThanOrEqual(12);
				expect(positions[0]!.top).toBe(positions[2]!.top);
				expect(positions[3]!.top).toBe(positions[4]!.top);
				expect(positions[3]!.top).toBeGreaterThan(positions[2]!.top);
				const labels = await page
					.locator('.footer-tab > span')
					.evaluateAll((nodes) =>
						nodes.map((node) => {
							const text = node.firstChild!;
							return node
								.textContent!.split(/\s+/)
								.map((word) => {
									const range = document.createRange();
									const start =
										node.textContent!.indexOf(word);
									range.setStart(text, start);
									range.setEnd(text, start + word.length);
									return {
										height: range.getBoundingClientRect()
											.height,
										line: parseFloat(
											getComputedStyle(node).lineHeight
										),
									};
								});
						})
					);
				// Words stay whole; multi-word labels may occupy separate lines.
				for (const label of labels.flat())
					expect(label.height).toBeLessThanOrEqual(label.line + 1);
			}
			await tab.click();
			await tab.press('Tab');
			await expect(page.locator('#footer-panel-services')).toBeFocused();
			await page.keyboard.press('Tab');
			await expect(
				page.locator('#footer-panel-services a').first()
			).toBeFocused();
		});

		test(`${locale} ${width}: footer service topics open their own section`, async ({
			page,
		}) => {
			await page.setViewportSize({ width, height: 900 });
			const home = locale === 'en' ? '/' : '/de/';
			const services =
				locale === 'en' ? '/services-support/' : '/de/kundendienst/';
			for (const [index, id] of [
				'services',
				'mt-service-topic-2',
				'mt-service-topic-3',
			].entries()) {
				await page.goto(instance().url + home);
				await dismissConsent(page);
				await page.locator('#footer-tab-services').click();
				const link = page
					.locator('#footer-panel-services a')
					.nth(index);
				await link.click();
				await expect(page).toHaveURL(
					instance().url + services + '#' + id
				);
				await expect(page.locator('#' + id)).toBeInViewport();
			}
		});

		test(`${locale} ${width}: service status bar and inline behaviours survive WordPress`, async ({
			page,
		}) => {
			const errors: string[] = [];
			page.on('pageerror', (error) => errors.push(error.message));
			await page.setViewportSize({ width, height: 900 });
			await page.goto(
				`${instance().url}${locale === 'en' ? '/services-support/' : '/de/kundendienst/'}`
			);
			await dismissConsent(page);
			await expect(page.locator('.lk-topbar br')).toHaveCount(0);
			const status = page.locator('.lk-topbar');
			await expect(status.locator('a')).toHaveCount(6);
			await expect(status.locator('a[href^="mailto:"]')).toHaveCount(2);
			await expect(status.locator('a[href^="tel:"]')).toHaveCount(2);
			await expect(
				status.getByRole('link', { name: 'WhatsApp' })
			).toHaveAttribute('href', /^https:\/\/wa\.me\//);
			await expect(
				status.getByRole('link', {
					name: locale === 'de' ? 'Partnerportal' : 'Partner Portal',
				})
			).toHaveAttribute(
				'href',
				locale === 'de' ? '/de/mein-konto/' : '/my-account/'
			);
			for (let stage = 2; stage <= 5; stage++) {
				await page.locator(`#service-stage-tab-${stage}`).click();
				await expect(
					page.locator(`#service-stage-${stage}`)
				).toBeVisible();
				await expect(
					page.locator(`#service-stage-tab-${stage}`)
				).toHaveAttribute('aria-selected', 'true');
			}
			await page.locator('#service-role-tab-2').click();
			await expect(page.locator('#service-role-2')).toBeVisible();
			expect(errors).toEqual([]);
		});

		test(`${locale} ${width}: privacy processing records retain readable measure`, async ({
			page,
		}) => {
			await page.setViewportSize({ width, height: 900 });
			await page.goto(
				`${instance().url}${locale === 'en' ? '/privacy-policy/' : '/de/datenschutz/'}`
			);
			await dismissConsent(page);
			const records = page.locator(
				'[data-doc="privacy"] #section-2 tbody tr'
			);
			await expect(records).toHaveCount(7);
			const measurements = await records.evaluateAll((rows) =>
				rows.map((row) => {
					const title = row
						.querySelector('th')!
						.getBoundingClientRect();
					const prose = row
						.querySelector('td')!
						.getBoundingClientRect();
					return {
						separated: prose.top > title.bottom,
						width: prose.width,
						available: row.getBoundingClientRect().width - 42,
					};
				})
			);
			for (const record of measurements) {
				expect(record.separated).toBe(true);
				expect(record.width).toBeGreaterThanOrEqual(
					record.available - 1
				);
			}
			await page.emulateMedia({ media: 'print' });
			await expect(page.locator('#section-2 table')).toHaveCSS(
				'display',
				'table'
			);
			await expect(records.first().locator('th')).toHaveCSS(
				'display',
				'table-cell'
			);
		});

		test(`${locale} ${width}: generated legal navigation retains language and chapter`, async ({
			page,
		}) => {
			await page.setViewportSize({ width, height: 900 });
			const path =
				locale === 'en' ? '/privacy-policy/' : '/de/datenschutz/';
			await page.goto(`${instance().url}${path}#section-4`);
			await dismissConsent(page);
			const expected =
				locale === 'en'
					? [
							'/imprint/',
							'/privacy-policy/',
							'/terms-of-sale/',
							'/refund-returns/',
						]
					: [
							'/de/impressum/',
							'/de/datenschutz/',
							'/de/verkaufsbedingungen/',
							'/de/rueckgabe-erstattung/',
						];
			const routes = await page
				.locator('.lga-docs-link')
				.evaluateAll((links) =>
					links.map(
						(link) =>
							new URL((link as HTMLAnchorElement).href).pathname
					)
				);
			expect(routes).toEqual([...expected, ...expected]);
			const other = locale === 'en' ? 'de' : 'en';
			await page
				.locator(`.lnk-lang-half[lang="${other}"]:visible`)
				.click();
			await expect(page).toHaveURL(
				`${instance().url}${locale === 'en' ? '/de/datenschutz/' : '/privacy-policy/'}#section-4`
			);
			await expect(page.locator('#section-4 h2')).toBeVisible();
		});

		test(`${locale} ${width}: utility platform titles fit and details open`, async ({
			page,
		}) => {
			const errors: string[] = [];
			page.on('pageerror', (error) => errors.push(error.message));
			await page.setViewportSize({ width, height: 900 });
			await page.goto(
				`${instance().url}${locale === 'en' ? '/solution/utility-storage/' : '/de/loesung/grossspeicher/'}`
			);
			await dismissConsent(page);
			const fit = await page.evaluate(
				() =>
					document.documentElement.scrollWidth <=
					document.documentElement.clientWidth
			);
			expect(fit).toBe(true);
			if (width === 390) {
				const card = page
					.locator('.us-platform-mobile .us-platform')
					.nth(1);
				const title = card.locator('summary > h3');
				expect((await title.boundingBox())!.width).toBeGreaterThan(150);
				await card.locator('summary').click();
				await expect(card).toHaveAttribute('open', '');
				await expect(card.locator('.lk-runway-detail')).toBeVisible();
			}
			for (let stage = 2; stage <= 4; stage++) {
				await page.locator(`#us-stage-tab-${stage}`).click();
				await expect(
					page.locator(`#us-stage-tab-${stage}`)
				).toHaveAttribute('aria-selected', 'true');
			}
			expect(errors).toEqual([]);
		});
	}
}

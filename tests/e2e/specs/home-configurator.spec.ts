import { expect, type Page } from '@playwright/test';
import { ownedPlannerTest as test } from '../lib/configurator-site';
import { instance } from '../lib/instance';
import { openHomeComparison } from '../lib/home-configurator';
import { expectPlannerLayout } from '../lib/planner-layout';

const routes = {
	en: '/solution-configurator/',
	de: '/de/loesungskonfigurator/',
};

for (const language of ['en', 'de'] as const) {
	for (const width of [1440, 390]) {
		test(`${language} ${width}: compare from the homepage and reach inquiry review`, async ({
			page,
			baseURL,
		}) => {
			const origin = baseURL ?? instance().url;
			const home = new URL(language === 'de' ? '/de/' : '/', origin);
			const target = new URL(
				routes[language] + '?compare=preliminary',
				origin
			);
			await page.setViewportSize({
				width,
				height: width === 390 ? 844 : 900,
			});
			const premature: string[] = [];
			page.on('request', (request) => {
				const path = new URL(request.url()).pathname;
				if (
					page.url() === home.href &&
					/(?:\/planner\.js|\/projects\/list)\/?$/.test(path)
				)
					premature.push(path);
			});
			await page.goto(home.href);
			await expect(
				page.locator(
					'script[src*="/home-configurator.js"], link[href*="/home-configurator.css"]'
				)
			).toHaveCount(0);
			await expect(page.locator('[data-linker-planner]')).toHaveCount(0);
			await expect(
				page.locator('[data-lk-launchbar] a.lk-launch-secondary')
			).toHaveAttribute(
				'href',
				new RegExp(routes[language] + '\\?compare=preliminary(?:&|$)')
			);
			await openHomeComparison(page);
			await expect(page).toHaveURL(
				(url) =>
					url.origin === target.origin &&
					url.pathname === target.pathname &&
					url.searchParams.get('compare') === 'preliminary'
			);
			await expect(page.locator('html')).toHaveAttribute(
				'lang',
				new RegExp('^' + language)
			);
			expect(premature).toEqual([]);
			const workspace = page.locator('[data-linker-planner]');
			const first = workspace
				.locator('.sc-direction-comparison tbody tr')
				.first();
			await first.getByRole('button').click();
			const form = page.locator('form.linker-inquiry-form:visible');
			await expect(form).toBeVisible({ timeout: 45000 });
			await expect(form.getByRole('textbox').first()).toBeEditable();
			expect(
				await page.evaluate(() => document.documentElement.scrollWidth)
			).toBe(width);
		});
	}
}

async function startStorageComparison(page: Page, language: 'en' | 'de') {
	const de = language === 'de';
	await page.setViewportSize(
		de ? { width: 390, height: 844 } : { width: 1440, height: 900 }
	);
	await page.goto(instance().url + (de ? '/de/' : '/'));
	const reject = page.getByRole('button', {
		name: /^(Reject all|Alle ablehnen)$/i,
	});
	if (await reject.isVisible()) await reject.click();
	const bar = page.locator('[data-lk-launchbar]');
	await bar
		.locator('[data-lk-launch-app]')
		.selectOption('Utility-Scale Storage (1-5 MWh+)');
	await bar.locator('[data-lk-launch-size]').selectOption('100 - 522 kWh');
	await bar.locator('[data-lk-launch-country]').selectOption('DK');
	await bar.locator('.lk-launch-secondary').click();
	await expect(page).toHaveURL(
		(url) => url.searchParams.get('home_selection') === 'utility.100-522.DK'
	);
	const note =
		(de ? 'Großspeicher' : 'Utility-scale storage') + ' · 100 – 522 kWh';
	const workspace = page.locator('[data-linker-planner]');
	const facts = workspace.locator('.sc-project-summary');
	await expect(facts).toContainText(note);
	const enter = workspace.getByRole('button', {
		name: de ? 'Projektdaten eingeben' : 'Enter project details',
		exact: true,
	});
	return { enter, workspace, facts, note };
}

for (const language of ['en', 'de'] as const) {
	test(`${language}: homepage storage range survives the comparison and project details`, async ({
		page,
	}) => {
		const { enter, workspace, facts, note } = await startStorageComparison(
			page,
			language
		);
		await enter.click();
		const form = workspace.locator('.sc-comparison-intake');
		await expect(form.locator('select[name=country]')).toHaveValue('DK');
		await expect(facts).toContainText(note);
		const gap = await form.locator('[name=grid_phase]').evaluate((el) => {
			const fields = el.closest('.sc-fields')!;
			return (
				fields.getBoundingClientRect().top -
				fields.previousElementSibling!.getBoundingClientRect().bottom
			);
		});
		expect(gap).toBeGreaterThanOrEqual(16);
		expect(
			await page.evaluate(
				() => document.documentElement.scrollWidth - innerWidth
			)
		).toBe(0);
	});

	test(`${language}: retry project details in place after a failed first session`, async ({
		page,
	}) => {
		const { enter, workspace, facts, note } = await startStorageComparison(
			page,
			language
		);
		// Focusing a field starts the session. Fail it only after the visitor
		// requests the details, then let the retry use the real session.
		let fail!: () => void;
		const pending = new Promise<void>((resolve) => {
			fail = resolve;
		});
		await page.route(
			'**/planner/bootstrap',
			async (route) => {
				await pending;
				await route.fulfill({ status: 503, json: {} });
			},
			{ times: 1 }
		);
		const project = 'Aarhus Storage';
		await workspace.locator('[name=project_name]').fill(project);
		await enter.click();
		fail();
		const retry = workspace.getByRole('button', {
			name: language === 'de' ? 'Erneut versuchen' : 'Try again',
			exact: true,
		});
		await expect(retry).toHaveCount(1);
		await expect(retry).toBeInViewport({ ratio: 1 });
		await expectPlannerLayout(page, 'entry');
		const target = await retry.boundingBox();
		expect(target?.height).toBeGreaterThanOrEqual(44);
		expect(target?.width).toBeGreaterThanOrEqual(44);
		await retry.click();
		const form = workspace.locator('.sc-comparison-intake');
		await expect(form.locator('[name=project_title]')).toHaveValue(project);
		await expect(form.locator('[name=country]')).toHaveValue('DK');
		await expect(facts).toContainText(note);
		await expect(retry).toHaveCount(0);
	});
}

import { expect } from '@playwright/test';
import { ownedPlannerTest as test } from '../lib/configurator-site';
import { instance } from '../lib/instance';
import { openHomeComparison } from '../lib/home-configurator';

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

import { expect, test, type Page } from '@playwright/test';
import { instance } from '../lib/instance';

async function compareProject(page: Page, consent: 'accept' | 'reject') {
	page.setDefaultTimeout(15_000);
	const { url } = instance();
	// Exercise the actual banner without sending measurements from this test.
	await page.route('**/*', (route) =>
		new URL(route.request().url()).origin === new URL(url).origin
			? route.continue()
			: route.abort()
	);
	await page.goto(url + '/');
	await page.locator(`[data-cky-tag="${consent}-button"]`).click();
	await expect
		.poll(() =>
			page.evaluate(() =>
				sessionStorage.getItem('linker-comparison-draft')
			)
		)
		.toBeNull();
	const entry = page.locator('[data-linker-planner-entry="home-hero"] a');
	await entry.click();
	await page
		.getByRole('button', { name: 'Enter project details', exact: true })
		.click();
	await page.locator('input[name="location_label"]').fill('Utrecht');
	await page.locator('input[name="annual_load_kwh"]').fill('6412');
	await page
		.getByRole('button', { name: 'Compare options', exact: true })
		.click();
	const facts = page.locator('.sc-preliminary-layout .sc-project-facts');
	await expect(facts).toContainText('Utrecht');
	await expect(facts).toContainText('6412 kWh');
	return { url, entry, facts };
}

test('declining storage keeps the current comparison open at language change', async ({
	page,
}) => {
	const { facts } = await compareProject(page, 'reject');
	await page
		.locator('header')
		.getByRole('link', { name: 'DE', exact: true })
		.click();
	await expect(
		page.getByRole('link', { name: 'Open the other language in a new tab' })
	).toHaveAttribute('target', '_blank');
	await expect(facts).toContainText('Utrecht');
	await expect(facts).toContainText('6412 kWh');
	expect(
		await page.evaluate(() =>
			sessionStorage.getItem('linker-comparison-draft')
		)
	).toBeNull();
});

test('the same guest comparison keeps entered details across reload and language change', async ({
	page,
}) => {
	const { url, entry, facts } = await compareProject(page, 'accept');
	await expect
		.poll(() =>
			page.evaluate(() =>
				sessionStorage.getItem('linker-comparison-draft')
			)
		)
		.toContain('Utrecht');
	await page.reload();
	await expect(facts).toContainText('Utrecht');
	await expect(facts).toContainText('6412 kWh');
	await page
		.locator('header')
		.getByRole('link', { name: 'DE', exact: true })
		.click();
	await expect(page).toHaveURL(/\/de\/.+#sc-preliminary-options$/);
	await expect(
		page.getByRole('heading', { name: 'Projektbeschreibung', exact: true })
	).toBeVisible();
	await expect(facts).toContainText('Utrecht');
	await expect(facts).toContainText('6412 kWh');
	expect(page.url()).not.toMatch(/Utrecht|6412/);
	await page.goto(url + '/');
	await entry.click();
	await expect(
		page.getByRole('table', { name: 'Compare system options' })
	).toBeVisible();
	await expect(facts).toHaveCount(0);
	const linked = new URL(page.url());
	linked.searchParams.set('annual_kwh', '8927');
	await page.goto(linked.href);
	await expect(facts).toContainText('8927 kWh');
	await expect(facts).not.toContainText('Utrecht');
});

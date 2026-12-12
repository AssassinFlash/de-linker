/**
 * A commercial project keeps its adopted equipment through the published
 * planner's report generation and downloads the resulting revision's PDF.
 */
import { expect, test } from '@playwright/test';
import { seedConsentCookies } from '../lib/consent';
import { instance } from '../lib/instance';
import { launchHomepageConfigurator } from '../lib/home-configurator';

test.beforeEach(async ({ context }) => {
	await seedConsentCookies(context);
});

test('a commercial quick start downloads its planning report PDF', async ({
	page,
}) => {
	test.setTimeout(420_000);
	await page.setViewportSize({ width: 1440, height: 900 });

	await page.goto(instance().url);
	const form = await launchHomepageConfigurator(page, 'en');
	await form
		.getByRole('combobox', { name: 'Site use', exact: true })
		.selectOption('commercial');
	await form.locator('select[name=country]').selectOption('DE');
	await form
		.getByLabel('Town or site', { exact: true })
		.fill('80331 München');
	await form
		.locator('select[name=system_scope]')
		.selectOption('new_pv_storage');
	await form.locator('select[name=project_purpose]').selectOption('peak');
	await form
		.getByRole('textbox', { name: 'PV array kWp', exact: true })
		.fill('100');
	await form.locator('[name=annual_load_kwh]').fill('250000');
	await form.locator('[name=annual_load_basis]').selectOption('bill_total');
	await form
		.getByRole('combobox', { name: 'Grid connection', exact: true })
		.selectOption('3');
	await form
		.getByRole('button', { name: 'Compare systems', exact: true })
		.click();

	const choose = page
		.locator('.sc-system-options')
		.getByRole('button', { name: 'Use this configuration', exact: true })
		.first();
	await expect(choose).toBeEnabled({ timeout: 150_000 });
	const reported = page.waitForResponse(
		(response) =>
			response.request().method() === 'POST' &&
			new URL(response.url()).pathname.endsWith('/runs/report'),
		{ timeout: 150_000 }
	);
	await choose.click();
	const report = await reported;
	expect(report.ok()).toBe(true);
	expect(report.request().postDataJSON()).toMatchObject({
		project_id: new URL(page.url()).searchParams.get('project'),
		expected_revision: expect.any(Number),
	});

	// The PDF the customer downloads: bytes, page count, and a 200.
	const downloadButton = page.getByRole('button', {
		name: 'Download PDF',
		exact: true,
	});
	await expect(downloadButton).toBeEnabled({ timeout: 120_000 });
	const download = page.waitForEvent('download', { timeout: 120_000 });
	await downloadButton.click();
	const file = await download;
	const path = await file.path();
	expect(path, 'the browser saved the report').toBeTruthy();

	const { readFileSync } = await import('node:fs');
	const bytes = readFileSync(path!);
	expect(bytes.subarray(0, 5).toString('latin1'), 'a PDF header').toBe(
		'%PDF-'
	);
	expect(bytes.length).toBeGreaterThan(2000);
	// Pages are declared in the page tree; counting them proves the document is
	// a finished report rather than an empty container.
	const pages = (bytes.toString('latin1').match(/\/Type\s*\/Page[^s]/g) ?? [])
		.length;
	expect(pages, 'the report has pages').toBeGreaterThan(0);
	expect(file.suggestedFilename()).toMatch(
		/^linker-planning-[a-f0-9]{32}-r\d+-en\.pdf$/
	);

	// The selected project and report travel through the real loader even on a cold open.
	await page.evaluate(() => {
		window.addEventListener('linker-genie-planning-context', (event) => {
			const detail = (event as CustomEvent).detail;
			if (detail?.page?.planning_run_ids?.length) {
				document.documentElement.dataset.observedRun =
					detail.page.planning_run_ids[0];
				document.documentElement.dataset.observedProject =
					detail.page.planning_project_id;
			}
		});
	});
	const ask = page.locator('#sc-review [data-linker-genie-planning]').first();
	const run = await ask.getAttribute('data-linker-genie-planning');
	expect(run).toMatch(/^[a-f0-9]{32}$/);
	await ask.click();
	await expect(
		page
			.locator('[data-linker-genie-mount] .linker-genie-app__input')
			.first()
	).toBeVisible();
	await expect(page.locator('html')).toHaveAttribute(
		'data-observed-run',
		run!
	);
	await expect(page.locator('html')).toHaveAttribute(
		'data-observed-project',
		new URL(page.url()).searchParams.get('project')!
	);
	expect(
		await page.evaluate(() => [localStorage.length, sessionStorage.length])
	).toEqual([0, 0]);
});
